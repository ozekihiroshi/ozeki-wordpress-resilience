<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/SaveFailure.php';

/** Core successful-comment callbacks, immutable complete records, shared history order. */
final class CommentHistory
{
    public const PENDING='ozeki_resilience_m1_comment_pending';
    private array $statusOperations=[];
    private array $completedElsewhere=[];
    public function boot(): void {
        // New recording owns source operations; legacy records remain readable.
        if(class_exists(ConstructionMode::class)&&ConstructionMode::enabled())return;
        // These core operations write transition metadata after changing status.
        // CoreStateHistory freezes the completed operation, not this intermediate row.
        foreach(['trash_comment','untrash_comment','spam_comment','unspam_comment'] as $hook)add_action($hook,function($id){$this->completedElsewhere[(int)$id]=true;},PHP_INT_MIN,1);
        foreach(['trashed_comment','untrashed_comment','spammed_comment','unspammed_comment'] as $hook)add_action($hook,function($id){unset($this->completedElsewhere[(int)$id]);},PHP_INT_MAX,1);
        // Freeze the successful operation payload, never re-fetch the comment by ID.
        add_action('wp_insert_comment',fn($id,$comment)=>$this->capture((array)$comment),PHP_INT_MIN,2);
        add_action('edit_comment',fn($id,$data)=>$this->capture(['comment_ID'=>$id]+$data),PHP_INT_MIN,2);
        // The status hook itself supplies only an ID. Core already holds the result
        // object and passes it to transition_comment_status; consume that snapshot.
        add_action('wp_set_comment_status',function($id,$status){if($status!=='delete')$this->statusOperations[(int)$id]=true;},PHP_INT_MIN,2);
        add_action('transition_comment_status',function($new,$old,$comment){
            $id=(int)$comment->comment_ID;
            if(!isset($this->statusOperations[$id]))return; // edit_comment already captured edits.
            if(isset($this->completedElsewhere[$id])){unset($this->statusOperations[$id]);return;}
            unset($this->statusOperations[$id]);$this->capture((array)$comment);
        },PHP_INT_MIN,3);
        add_action('deleted_comment',fn($id,$old)=>$this->capture((array)$old,true),PHP_INT_MIN,2);
        add_action('admin_notices',function(){if(current_user_can('manage_options')&&get_option(self::PENDING))echo '<div class="notice notice-warning"><p>Resilience: comment/form/member/table/article-detail/ACF changes are awaiting S3 formal history. They are not yet recovery candidates. Use Resume history in Tools → Resilience.</p></div>';});
    }
    private function lock(): string {
        global $wpdb;$name='ozeki-resilience-'.$wpdb->prefix;
        if((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 30)',$name))!==1)throw new \RuntimeException('Comment history is busy; inspect pending history.');
        return $name;
    }
    private function unlock(string $name): void {global $wpdb;$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));}
    public function capture(array $operation,bool $deleted=false): void {
        SaveFailure::run('Comment capture',fn()=>$this->captureOperation($operation,$deleted));
    }
    private function captureOperation(array $operation,bool $deleted=false): void {
        $plugin=new Plugin();if(empty($plugin->config()['protect']))return;
        $id=(int)$operation['comment_ID'];
        // Strings make an immutable value copy before invoking storage or other hooks.
        $data=[];foreach(['comment_ID','comment_post_ID','comment_author','comment_author_email','comment_author_url','comment_author_IP','comment_date','comment_date_gmt','comment_content','comment_karma','comment_approved','comment_agent','comment_type','comment_parent','user_id'] as $k)$data[$k]=(string)$operation[$k];
        $post=get_post((int)$data['comment_post_ID']);
        if(!$post||!in_array($post->post_type,['post','page','ozmd_document'],true)||($post->post_status!=='publish'&&!get_post_meta($post->ID,'_ozeki_resilience_m1_asset',true)))return;
        $source=Store::json(['schema'=>'owr-comment-1','deleted'=>$deleted,'comment'=>$data]);
        $attrs=['post_type'=>'owr_comment','content_format'=>'comment-json','origin_id'=>$id,'origin_url'=>get_permalink($post),'title'=>'Comment #'.$id.' — '.$post->post_title,'status'=>$deleted?'deleted':$data['comment_approved'],'post_id'=>(int)$post->ID];
        $this->enqueue('comment-'.$id,$source,$attrs);
    }
    /** Shared durable queue for successful comment and form operations. */
    public function enqueue(string $asset,string $source,array $attrs,array $resources=[]): void {
        SaveFailure::run('Shared queue registration',fn()=>$this->enqueueOperation($asset,$source,$attrs,$resources));
    }
    /** Read current shared definitions under the same lock that orders their history. */
    public function enqueueCurrent(string $asset,callable $capture,array $attrs): void {
        SaveFailure::run('Shared queue current-state registration',fn()=>$this->enqueueOperation($asset,'',$attrs,[],$capture));
    }
    public function enqueueOnce(string $asset,string $source,array $attrs,string $operation): void {
        if(!preg_match('/^[a-f0-9-]{36}$/D',$operation)||($attrs['post_type']??'')!=='owr_form_input')throw new \RuntimeException('Invalid receipt operation.');
        $this->enqueueOperation($asset,$source,$attrs,[],null,$operation);
    }
    private function enqueueOperation(string $asset,string $source,array $attrs,array $resources=[],?callable $capture=null,?string $fixed=null): void {
        if(strlen($source)>5*1024*1024)throw new \RuntimeException('Operation record exceeds 5 MiB; not confirmed.');
        if($resources && !in_array($attrs['post_type']??'',['owr_native','owr_attachment','post','page','ozmd_document'],true))throw new \RuntimeException('Unexpected operation resources.');
        if(strlen(Store::json($resources))>128*1024*1024)throw new \RuntimeException('Operation resources exceed 128 MiB encoded.');
        $name=$this->lock();$operation=$fixed??wp_generate_uuid4();
        try {
            if($capture!==null)$source=$capture();
            if(strlen($source)>5*1024*1024)throw new \RuntimeException('Operation record exceeds 5 MiB; not confirmed.');
            $queue=(array)get_option(self::PENDING,[]);
            // Native state can be emitted by both REST and legacy meta-box requests.
            // Compare against S3 authority under the writer lock, never a local cache.
            if(!$queue && !get_option('ozeki_resilience_m1_pending') && in_array($attrs['post_type']??'',['owr_native','owr_acf','owr_media_access','owr_attachment','owr_core'],true)){
                try {
                    $state=(new Plugin())->store()->latestState();
                    if(self::sameNativeState($state['assets'][$asset]??null,$source,$attrs,$resources))return;
                } catch (\Throwable $e) {
                    // Equality is unknown: persist the completed operation below.
                    // A failed optimization must never lose the pending payload.
                }
            }
            $entry=['asset'=>$asset,'operation'=>$operation,'source'=>$source,'attributes'=>$attrs,'resources'=>$resources];
            if($fixed!==null){
                if(isset($queue[$operation])){
                    if($queue[$operation]['source']!==$source||$queue[$operation]['attributes']!==$attrs)throw new \RuntimeException('Receipt retry changed immutable input.');
                    try{$this->flushLocked();}catch(\Throwable $e){update_option('ozeki_resilience_m1_comment_error',$e->getMessage(),false);}return;
                }
                $state=(new Plugin())->store()->latestState();$existing=$state['assets'][$asset]??null;
                if($existing){
                    if((new Plugin())->store()->originalSource($existing['original'])!==$source)throw new \RuntimeException('Receipt operation collision.');
                    ReceiptInputs::committed($entry);return;
                }
            }
            $queue[$operation]=$entry;
            if(!update_option(self::PENDING,$queue,false))throw new \RuntimeException('Cannot persist comment history pending state.');
            try{$this->flushLocked();}catch(\Throwable $e){update_option('ozeki_resilience_m1_comment_error',$e->getMessage(),false);}
        } finally {$this->unlock($name);}
    }
    public static function sameNativeState(?array $row,string $source,array $attrs,array $resources): bool {
        if(!$row || ($row['original']['source_sha256']??$row['original']['source']['sha256']??'')!==hash('sha256',$source))return false;
        $old=$row['attributes']??[];$wanted=$attrs;
        foreach($wanted['media']??[] as $i=>$media)foreach($media['files']??[] as $path=>$ref){
            if(isset($resources[$path])){
                $bytes=base64_decode($resources[$path]['body'],true);if($bytes===false)return false;
                $wanted['media'][$i]['files'][$path]=hash('sha256',$bytes);
            }else $wanted['media'][$i]['files'][$path]=$ref['sha256']??null;
        }
        foreach($old['media']??[] as $i=>$media)foreach($media['files']??[] as $path=>$ref)$old['media'][$i]['files'][$path]=$ref['sha256']??null;
        return Store::json($old)===Store::json($wanted);
    }
    public function resume(): void {$name=$this->lock();try{$this->flushLocked();}finally{$this->unlock($name);}}
    private function flushLocked(): void {
        if(get_option('ozeki_resilience_m1_pending'))throw new \RuntimeException('Resume pending article history first.');
        $queue=(array)get_option(self::PENDING,[]);if(!$queue)return;
        $store=(new Plugin())->store();
        foreach($queue as $key=>$entry){
            if(!isset($entry['record'])){
                foreach($entry['resources']??[] as $path=>$resource){
                    SiteSnapshot::safePath($path);$body=base64_decode($resource['body'],true);if($body===false||strlen($body)>32*1024*1024)throw new \RuntimeException('Invalid frozen image.');
                    $ref=$store->put('originals/'.$entry['asset'].'/'.$entry['operation'].'/media/'.hash('sha256',$path),$body,$resource['type']);
                    foreach($entry['attributes']['media'] as &$media)if(array_key_exists($path,$media['files']))$media['files'][$path]=$ref;unset($media);
                }
                $original=$store->prepare($entry['asset'],$entry['operation'],$entry['source'],$entry['attributes']);
                $entry['record']=['schema'=>'owr-md-history-1','sequence'=>$store->latestState()['through']+1,'original'=>$original,'attributes'=>$entry['attributes'],'confirmed_at'=>gmdate('c')];
                $queue[$key]=$entry;if(!update_option(self::PENDING,$queue,false))throw new \RuntimeException('Cannot persist comment confirmation.');
            }
            $store->commit($entry['record']);
            if(($entry['attributes']['post_type']??'')==='owr_form_input')ReceiptInputs::committed($entry);
            unset($queue[$key]);
            if($queue)update_option(self::PENDING,$queue,false);else delete_option(self::PENDING);
        }
        delete_option('ozeki_resilience_m1_comment_error');
    }
    public static function replay(array &$data,string $source,array $attributes): void {
        $v=json_decode($source,true,512,JSON_THROW_ON_ERROR);$c=$v['comment']??[];
        if(($v['schema']??'')!=='owr-comment-1'||!is_bool($v['deleted']??null)||(int)($c['comment_ID']??0)!==(int)$attributes['origin_id']||(int)($c['comment_post_ID']??0)!==(int)$attributes['post_id'])throw new \RuntimeException('Invalid comment history.');
        if((int)$c['comment_ID']<=0||!in_array((string)($c['comment_approved']??''),['0','1','spam','trash','post-trashed'],true)||array_diff(array_keys($c),['comment_ID','comment_post_ID','comment_author','comment_author_email','comment_author_url','comment_author_IP','comment_date','comment_date_gmt','comment_content','comment_karma','comment_approved','comment_agent','comment_type','comment_parent','user_id']))throw new \RuntimeException('Invalid comment fields or state.');
        $id=(string)$c['comment_ID'];$parent=(string)$c['comment_post_ID'];$found=false;
        foreach($data['tables']['posts'] as $p)if((string)$p['ID']===$parent)$found=true;
        if(!$found)throw new \RuntimeException('Comment parent article is absent from recovery state.');
        $data['tables']['comments']=array_values(array_filter($data['tables']['comments'],fn($r)=>(string)$r['comment_ID']!==$id));
        if(!$v['deleted'])$data['tables']['comments'][]=$c;
        else {
            $data['tables']['commentmeta']=array_values(array_filter($data['tables']['commentmeta'],fn($r)=>(string)$r['comment_id']!==$id));
            foreach($data['tables']['comments'] as &$r)if((string)$r['comment_parent']===$id)$r['comment_parent']=$c['comment_parent'];unset($r);
        }
        foreach($data['tables']['posts'] as &$p)if((string)$p['ID']===$parent)$p['comment_count']=(string)count(array_filter($data['tables']['comments'],fn($r)=>(string)$r['comment_post_ID']===$parent&&(string)$r['comment_approved']==='1'));unset($p);
    }
}

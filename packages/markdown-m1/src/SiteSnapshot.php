<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/AssetFormat.php';
require_once __DIR__.'/AcfHistory.php';
require_once __DIR__.'/RecoveryRules.php';
require_once __DIR__.'/GfsPolicy.php';
require_once __DIR__.'/ReferenceContext.php';
require_once __DIR__.'/RecoveryPreparation.php';
require_once __DIR__.'/FileScope.php';
require_once __DIR__.'/MediaAccess.php';
require_once __DIR__.'/AttachmentHistory.php';
require_once __DIR__.'/RecoverySettings.php';
require_once __DIR__.'/RecoveryTemplates.php';
require_once __DIR__.'/UpdateContract.php';
require_once __DIR__.'/CoreStateHistory.php';
require_once __DIR__.'/ReceiptInputs.php';

require_once __DIR__.'/BaselineMaterials.php';

/** Legacy snapshot replay; retained temporarily while its callers are removed. */
final class SiteSnapshot extends BaselineMaterials
{
    private static function decode(string $s): mixed {
        return is_serialized($s)?unserialize($s,['allowed_classes'=>false]):$s;
    }
    public static function relocate(mixed $v,string $from,string $to,?string $fromUploads=null,?string $toUploads=null): mixed {
        if (is_array($v)) {foreach($v as &$x)$x=self::relocate($x,$from,$to,$fromUploads,$toUploads);return $v;}
        if (is_object($v)) throw new \RuntimeException('Object-valued settings are not portable.');
        if (!is_string($v)) return $v;
        if($fromUploads && $toUploads)$v=self::relocate($v,$fromUploads,$toUploads);
        // Boundary prevents rewriting another host with a similar name.
        return preg_replace('~'.preg_quote(rtrim($from,'/'),'~').'(?=/|[\s"\'<>)]|$)~',rtrim($to,'/'),$v);
    }
    /** Checkpoint copies the trusted complete baseline and overlays confirmed content history. */
    public function checkpoint(array $ref,?array $slot=null): array {
        [$m,$files]=$this->load($ref);[$m,$files]=$this->replay($m,$files);return $this->save($files,$m,$slot);
    }
    private function replay(array $m,array $files,?int $target=null): array {
        $d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        $through=(int)$m['through'];
        if($target!==null && $target<$through)throw new \RuntimeException('Recovery end must not precede the selected Checkpoint.');
        $rows=$this->store->history($through,$target);
        // Freeze the observed boundary once, before fetching or installing resources.
        $target??=$rows?(int)$rows[count($rows)-1]['sequence']:$through;
        foreach($rows as $r){
            if($r['sequence']!==++$through)throw new \RuntimeException('History gap.');
            if(($r['attributes']['post_type']??'')==='owr_core'){
                CoreStateHistory::replay($d,$this->store->originalSource($r['original']));continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_attachment'){
                AttachmentHistory::replay($d,$files,$this->store->originalSource($r['original']),$r['attributes'],$this->store);continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_media_access'){
                MediaAccess::replay($d,$this->store->originalSource($r['original']));continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_acf'){
                $this->store->get($r['original']['metadata']);
                AcfHistory::replay($d,$this->store->originalSource($r['original']),$r['attributes']);continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_native'){
                $this->store->get($r['original']['metadata']);
                self::applyMedia($d,$files,$r['attributes']['media']??[],$this->store);
                NativeHistory::replay($d,$files,$this->store->originalSource($r['original']),$r['attributes']);continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_table'){
                $this->store->get($r['original']['metadata']);
                TableHistory::replay($d,$this->store->originalSource($r['original']),$r['attributes']);
                $m['required_tablepress_version']=$r['attributes']['tablepress_version'];continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_member'){
                $this->store->get($r['original']['metadata']);
                MemberHistory::replay($d,$this->store->originalSource($r['original']),$r['attributes']);continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_form_input'){
                $this->store->get($r['original']['metadata']);
                ReceiptInputs::replay($d,$this->store->originalSource($r['original']),$r['attributes']);
                $m['required_form_plugins']=$r['attributes']['dependencies'];continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_form'){
                $this->store->get($r['original']['metadata']);
                FormHistory::replay($d,$this->store->originalSource($r['original']),$r['attributes']);
                $m['required_form_plugins']=$r['attributes']['dependencies'];continue;
            }
            if(($r['attributes']['post_type']??'')==='owr_comment'){
                $this->store->get($r['original']['metadata']);
                CommentHistory::replay($d,$this->store->originalSource($r['original']),$r['attributes']);continue;
            }
            $a=$r['attributes'];$id=(string)$a['origin_id'];$type=$a['post_type']??'ozmd_document';$found=false;
            if(isset($a['reference_origins']))$m['reference_origins']=ReferenceContext::merge($m['reference_origins']??[],$a['reference_origins']);
            if(!in_array($type,['ozmd_document','page','post'],true)||!in_array($a['status'],['publish','private','draft','pending','trash','future'],true))throw new \RuntimeException('Unsupported history type or state.');
            $raw=$this->store->originalSource($r['original']);$this->store->get($r['original']['metadata']);
            if(!isset($a['update_contract']))$m['legacy_incomplete_article_conditions']=true;
            self::applyMedia($d,$files,$a['media']??[],$this->store);
            $values=['post_title'=>$a['title'],'post_name'=>$a['slug'],'post_status'=>$a['status'],'post_date'=>$a['date'],'post_date_gmt'=>$a['date_gmt']];
            if($type!=='ozmd_document')$values['post_content']=$raw;
            $values+=UpdateContract::apply($a,$d);
            foreach($d['tables']['posts'] as &$p)if((string)$p['ID']===$id){if($p['post_type']!==$type)throw new \RuntimeException('History identity conflicts with baseline.');$p=array_replace($p,$values);$found=true;}unset($p);
            if(!$found){
                $d['tables']['posts'][]=array_replace(['ID'=>$id,'post_author'=>'0','post_date'=>$a['date'],'post_date_gmt'=>$a['date_gmt'],'post_content'=>'','post_title'=>$a['title'],'post_excerpt'=>'','post_status'=>$a['status'],'comment_status'=>'closed','ping_status'=>'closed','post_password'=>'','post_name'=>$a['slug'],'to_ping'=>'','pinged'=>'','post_modified'=>$a['date'],'post_modified_gmt'=>$a['date_gmt'],'post_content_filtered'=>'','post_parent'=>'0','guid'=>$a['origin_url'],'menu_order'=>'0','post_type'=>$type,'post_mime_type'=>'','comment_count'=>'0'],$values);
                $next=max(array_merge([0],array_map('intval',array_column($d['tables']['postmeta'],'meta_id'))))+1;
                foreach(($type==='ozmd_document'?['_ozmd_source'=>'']:[])+['_ozeki_resilience_m1_asset'=>$r['original']['asset']] as $k=>$v)$d['tables']['postmeta'][]=['meta_id'=>(string)$next++,'post_id'=>$id,'meta_key'=>$k,'meta_value'=>$v];
            }
            // Baseline articles may only have become protected in the daily tail.
            // Carry that identity even when the article already existed in Baseline.
            $d['tables']['postmeta']=array_values(array_filter($d['tables']['postmeta'],fn($p)=>!((string)$p['post_id']===$id&&$p['meta_key']==='_ozeki_resilience_m1_asset')));
            $next=max(array_merge([0],array_map('intval',array_column($d['tables']['postmeta'],'meta_id'))))+1;
            $d['tables']['postmeta'][]=['meta_id'=>(string)$next,'post_id'=>$id,'meta_key'=>'_ozeki_resilience_m1_asset','meta_value'=>$r['original']['asset']];
            if($type==='ozmd_document'){
                $files['markdown/'.$id.'.md']=$raw;
                foreach($d['tables']['postmeta'] as &$meta)if((string)$meta['post_id']===$id && $meta['meta_key']==='_ozmd_source')$meta['meta_value']=$raw;unset($meta);
            }else $files['posts/'.$id.'.html']=$raw;
        }
        if($through!==$target)throw new \RuntimeException('Requested formal history is missing; refusing partial recovery.');
        $files['content.json']=Store::json($d);$m['through']=$through;$m['origin']='confirmed_s3';return [$m,$files];
    }
    public static function applyMedia(array &$d,array &$files,array $mediaRecords,Store $store,bool $attachmentBundle=false): void {
            foreach($mediaRecords as $media){
                if($attachmentBundle)AttachmentHistory::validate($media);
                $attachment=$media['post'];$aid=(string)$attachment['ID'];
                if($attachment['post_type']!=='attachment'||(!$attachmentBundle&&!str_starts_with($attachment['post_mime_type'],'image/')))throw new \RuntimeException('Invalid image record.');
                foreach($media['files'] as $path=>$ref){self::safePath($path);if(!str_starts_with($path,'uploads/')||($attachmentBundle?!self::isInformationFile($path):!preg_match('/\.(jpe?g|png|gif|webp|avif)$/i',$path)))throw new \RuntimeException('Invalid attachment path.');$files[$path]=$store->get($ref);}
                $rules=MediaAccess::effective($media['access']??[],$media['files']);
                $d['media_access']=array_replace($d['media_access']??[],$rules);
                $exists=false;foreach($d['tables']['posts'] as &$ap)if((string)$ap['ID']===$aid){if($ap['post_type']!=='attachment')throw new \RuntimeException('Image identity conflict.');$ap=$attachment;$exists=true;}unset($ap);
                if(!$exists)$d['tables']['posts'][]=$attachment;
                foreach($media['meta'] as $key=>$value){
                    if(!in_array($key,['_wp_attached_file','_wp_attachment_metadata','_wp_attachment_image_alt'],true))throw new \RuntimeException('Unexpected image metadata.');
                    $value=is_array($value)?serialize($value):$value;$exists=false;
                    foreach($d['tables']['postmeta'] as &$am)if((string)$am['post_id']===$aid&&$am['meta_key']===$key){$am['meta_value']=$value;$exists=true;}unset($am);
                    if(!$exists){$next=max(array_merge([0],array_map('intval',array_column($d['tables']['postmeta'],'meta_id'))))+1;$d['tables']['postmeta'][]=['meta_id'=>(string)$next,'post_id'=>$aid,'meta_key'=>$key,'meta_value'=>$value];}
                }
            }
    }
    /** Verify persisted values directly: update_option false can also mean unchanged. */
    public static function writeOption(string $key,mixed $value,?bool $autoload=null): void {
        global $wpdb;
        $wpdb->last_error='';update_option($key,$value,$autoload);$error=$wpdb->last_error;
        $row=$wpdb->get_row($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key),ARRAY_A);
        // update_option can short-circuit when an absent option has the same default (false).
        if($error===''&&$wpdb->last_error===''&&$row===null){
            add_option($key,$value,'',$autoload);$error=$wpdb->last_error;
            $row=$wpdb->get_row($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",$key),ARRAY_A);
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        if($error!==''||$wpdb->last_error!==''||!is_array($row)||$row['option_value']!==(string)maybe_serialize($value))throw new \RuntimeException('Cannot persist recovery option: '.$key.($error!==''?' — '.$error:''));
    }
    private static function writeMeta(int $id,string $key,string $value): void {
        global $wpdb;
        $wpdb->last_error='';update_post_meta($id,$key,$value);$error=$wpdb->last_error;
        $rows=$wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s",$id,$key));
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        if($error!==''||$wpdb->last_error!==''||!$rows||array_filter($rows,fn($v)=>$v!==$value))throw new \RuntimeException('Cannot persist recovery metadata: '.$id.' / '.$key);
    }
    private static function transaction(string $sql): void {
        global $wpdb;
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it. Private transaction helper receives only literal START TRANSACTION or COMMIT from this class; no input interpolation.
        if($wpdb->query($sql)===false)throw new \RuntimeException('Recovery database '.$sql.' failed: '.$wpdb->last_error);
    }
    /** Material selection is independent of the destination writer and transport. */
    public function reconstructionMaterials(array $ref,?int $targetThrough=null): array {
        [$m,$files]=$this->load($ref,true);
        return $this->replay($m,$files,$targetThrough);
    }
    /** Read-only inputs for normal Markdown import/editor HTTP operations. */
    public function markdownRegistrationPlan(array $ref,?int $targetThrough=null): array {
        require_once __DIR__.'/MarkdownReconstruction.php';
        [$manifest,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return MarkdownReconstruction::plan($manifest,$files);
    }
    /** Read-only inputs for TablePress's ordinary JSON import and editor. */
    public function tablepressRegistrationPlan(array $ref,?int $targetThrough=null): array {
        require_once __DIR__.'/TableReconstruction.php';
        [$manifest,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return TableReconstruction::plan($manifest,$files);
    }
    /** Read-only inputs for Contact Form 7's normal registration API. */
    public function contactFormRegistrationPlan(array $ref,?int $targetThrough=null): array {
        require_once __DIR__.'/ContactFormReconstruction.php';
        [$manifest,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return ContactFormReconstruction::plan($manifest,$files);
    }
    /** Select inbound originals for Flamingo's existing add() interface. */
    public function flamingoRegistrationPlan(array $ref,?int $targetThrough=null): array {
        require_once __DIR__.'/FlamingoReconstruction.php';
        [$manifest,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return FlamingoReconstruction::plan($manifest,$files);
    }
    /** Read-only material selection for WP-Members' normal administrator forms. */
    public function memberRegistrationPlan(array $ref,?int $targetThrough=null): array {
        require_once __DIR__.'/MemberReconstruction.php';
        [$manifest,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return MemberReconstruction::plan($manifest,$files);
    }
    /** Select ACF material through the installed plugin's ordinary export preparation. */
    public function acfRegistrationPlan(array $ref,?int $targetThrough=null): array {
        require_once __DIR__.'/AcfReconstruction.php';
        [$manifest,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return AcfReconstruction::plan($manifest,$files);
    }
    /** Explicit native registration entry; never falls back to database replacement. */
    public function reconstructNative(array $ref,array $destination,?int $targetThrough=null): array {
        require_once __DIR__.'/NativeReconstruction.php';
        [$m,$files]=$this->reconstructionMaterials($ref,$targetThrough);
        return (new NativeReconstruction())->run($m,$files,$destination);
    }
    /** Load and replay without changing destination content or S3. Also works with existing originals. */
    public function recoveryPreparation(array $ref,?int $targetThrough=null): array {
        [$m,$files]=$this->load($ref,true);[$m,$files]=$this->replay($m,$files,$targetThrough);
        if(!empty($m['legacy_incomplete_article_conditions']))UpdateContract::requireArticleConditions([]);
        $data=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        return ['requirements'=>array_intersect_key($m,array_flip(['wordpress','plugins','software_inventory','source_url','required_form_plugins','required_tablepress_version'])),'language'=>$data['options']['WPLANG']??'','through'=>$m['through']];
    }
    public function restore(array $ref,bool $replace,string $work,?int $targetThrough=null): array {
        require_once __DIR__.'/RecoveryWorkspace.php';
        $workspace=new RecoveryWorkspace($work);
        try {return $this->restoreInWorkspace($ref,$replace,$workspace->path(),$targetThrough);}
        catch(RecoveryRollbackIncomplete $e){$workspace->retain();throw $e;}
        finally {$workspace->finish();}
    }
    private function restoreInWorkspace(array $ref,bool $replace,string $work,?int $targetThrough=null): array {
        global $wpdb;
        if(!$replace)throw new \RuntimeException('Explicit replacement of destination content required.');
        if(!empty((new Plugin())->config()['protect'])||get_option('ozeki_resilience_m1_pending'))throw new \RuntimeException('Use a recovery destination with writing protection disabled and no pending history.');
        [$m,$files]=$this->load($ref,true);$base=(int)$m['through'];[$m,$files]=$this->replay($m,$files,$targetThrough);$to=home_url();$from=$m['source_url'];
        if(!empty($m['legacy_incomplete_article_conditions']))UpdateContract::requireArticleConditions([]);
        RecoveryPreparation::requireReady($m,json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR));
        if(rtrim($from,'/')===rtrim($to,'/'))throw new \RuntimeException('Refusing to replace the source site.');
        foreach($m['required_form_plugins']??[] as $plugin=>$version){
            FormHistory::checkDependency($plugin,$version);
            if(!in_array($plugin,$m['plugins'],true))$m['plugins'][]=$plugin;
        }
        $runtime=$GLOBALS['wp_version'];
        if(implode('.',array_slice(explode('.',$m['wordpress']),0,2))!==implode('.',array_slice(explode('.',$runtime),0,2))||version_compare($runtime,$m['wordpress'],'<'))throw new \RuntimeException('Use the recorded WordPress release line with the same or a newer maintenance patch.');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
        RecoveryWorkspace::requirePrivateParent($work);
        $d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        $origins=ReferenceContext::merge($m['reference_origins']??[],[['site'=>$from,'uploads'=>$m['source_upload_url']??$from.'/wp-content/uploads']]);
        AcfHistory::check($d);
        $mediaRules=MediaAccess::effective($d['media_access']??[],$files);
        $allowedFiles=FileScope::paths($d,true);
        foreach($allowedFiles as $path=>$_)if(($mediaRules[$path]['state']??'unknown')!=='public')unset($allowedFiles[$path]);
        foreach($m['excluded_files']??[] as $excludedFile)unset($allowedFiles[$excludedFile['item']]);
        if(($d['options']['WPLANG']??null)===false)$d['options']['WPLANG']='';
        $application=RecoveryRules::project($d,self::OPTIONS);
        UpdateContract::referenceOptions($application['data'],$application['report']['not_applied']);
        require_once __DIR__.'/RecoveryContent.php';
        $d=RecoveryContent::project($application['data'],$application['report']['not_applied']);
        $application['report']['missing_originals']=AttachmentHistory::missing($d,$files);
        $application['report']['attachment_complete']=!$application['report']['missing_originals'];
        $memberPlan=isset($d['membership'])?MemberHistory::plan($d['membership'],$from):[];
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        foreach(self::TABLES as $t){if(!isset($d['tables'][$t]))throw new \RuntimeException('Missing table '.$t);$engine=$wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name=%s',$wpdb->$t));if(strtolower($engine->Engine??'')!=='innodb')throw new \RuntimeException('Transactional tables required.');}
        // Software is supplied and activated by the administrator, never imported from S3.
        foreach($m['plugins']??[] as $plugin){
            self::safePath($plugin);
            if(!in_array($plugin,(array)get_option('active_plugins'),true))
                throw new \RuntimeException('Install and activate the recorded dependency from a trusted source before recovery: '.esc_html($plugin));
            $expected=$m['software_inventory']['plugins'][$plugin]['version']??null;
            $header=get_file_data(WP_PLUGIN_DIR.'/'.$plugin,['Version'=>'Version']);
            if($expected!==null&&$header['Version']!==$expected)
                throw new \RuntimeException('Install the recorded dependency version before recovery: '.esc_html($plugin).' '.esc_html($expected));
        }
        if(isset($m['required_tablepress_version'])&&(!TableHistory::enabled()||\TablePress::version!==$m['required_tablepress_version']))
            throw new \RuntimeException('Activate the recorded TablePress version before recovery.');
        // Keep destination software and build a read-only settings plan before replacing content.
        foreach(['template','stylesheet'] as $key)unset($d['options'][$key]);
        $destination=$this->data();$prepared=$destination['options'];
        $templates=RecoveryTemplates::plan($d['tables'],$destination['tables'],get_stylesheet());
        $d['tables']=$templates['tables'];
        // Keep source values distinct from prepared destination settings.
        // These recognized options contain labels, formats, IDs and theme choices,
        // not an arbitrary collection of relocatable URLs.
        $savedOptions=$d['options'];
        $settingsPlan=RecoverySettings::plan($savedOptions,$prepared,$d['tables'],$destination['tables'],get_stylesheet());
        $d['options']=$settingsPlan['options'];
        $application['report']['prepared_destination']=[];
        foreach(array_merge($settingsPlan['report'],$templates['report']) as $item){
            if($item['origin']==='destination')$application['report']['prepared_destination'][]=$item;
            else $application['report']['not_applied'][]=$item;
        }
        $install=[];foreach($files as $p=>$body)if(str_starts_with($p,'uploads/')){
            if(!isset($allowedFiles[$p])){$application['report']['not_applied'][]=['item'=>$p,'reason'=>FileScope::REASON];continue;}
            self::validateUpload($p,$body);$install[$p]=$body;
        }
        $application['report']['count']=count($application['report']['not_applied']);
        $uploads=wp_upload_dir();
        if(!empty($uploads['error']))throw new \RuntimeException('Destination uploads directory is unavailable.');
        $uploadRoot=$uploads['basedir'];$fromUploads=$m['source_upload_url']??rtrim($from,'/').'/wp-content/uploads';$toUploads=$uploads['baseurl'];
        AttachmentHistory::assertDeletedPathsAbsent($d,$uploadRoot,$install);
        foreach($mediaRules as $path=>&$rule)if(!isset($allowedFiles[$path])&&$rule['state']==='public')$rule=['state'=>'held'];unset($rule);
        $heldMedia=MediaAccess::hold($mediaRules,$files);
        foreach($heldMedia['files'] as $path=>$_)if(file_exists($uploadRoot.'/'.substr($path,8)))throw new \RuntimeException('A held media path already exists at the destination. Use a clean uploads directory before recovery.');
        if(!is_dir($uploadRoot)&&!wp_mkdir_p($uploadRoot))throw new \RuntimeException('Cannot create uploads directory.');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
        RecoveryWorkspace::writeBackup($work,'before-content.json',Store::json($this->data()));
        $backups=[];
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it. Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
        foreach($install as $p=>$body){$target=$uploadRoot.'/'.substr($p,8);$parent=dirname($target);if(!is_dir($parent)&&!wp_mkdir_p($parent))throw new \RuntimeException('Cannot create resource directory.');if(is_link($target)||!str_starts_with(realpath($parent).'/',realpath($uploadRoot).'/'))throw new \RuntimeException('Resource escapes destination.');$before=is_file($target)?file_get_contents($target):null;if($before===$body){unset($install[$p]);continue;}if(!is_writable($parent))throw new \RuntimeException('Destination resource directory is not writable: '.$p);$backups[$target]=$before;}
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
        RecoveryWorkspace::writeBackup($work,'before-files.json',Store::json(array_map(fn($v)=>$v===null?null:base64_encode($v),$backups)));
        $oldOptions=[];foreach($d['options'] as $k=>$v)$oldOptions[$k]=get_option($k);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
        RecoveryWorkspace::writeBackup($work,'before-options.json',Store::json($oldOptions));
        $touched=[];
        try {
        // phpcs:ignore PluginCheck.CodeAnalysis.WriteFile.PluginDirectoryWrite, WordPress.WP.AlternativeFunctions.rename_rename -- Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
            foreach($install as $p=>$body){$target=$uploadRoot.'/'.substr($p,8);$touched[]=$target;if(file_put_contents($target.'.owr-tmp',$body)!==strlen($body)||!rename($target.'.owr-tmp',$target))throw new \RuntimeException('Resource installation failed.');}
            // Imported authors have no login identity from the lost system and no capabilities.
            $authors=[];foreach($d['authors'] as $id=>$a)$authors[(string)$id]=UpdateContract::authorId($from,(int)$id,$a);
            self::transaction('START TRANSACTION');
            if(isset($d['membership']))$authors=MemberHistory::install($d['membership'],$memberPlan,$from,$to)+$authors;
            foreach(array_reverse(self::TABLES) as $t)if($wpdb->query('DELETE FROM `'.$wpdb->$t.'`')===false)throw new \RuntimeException('Cannot replace destination content.');
            foreach(self::TABLES as $t)foreach($d['tables'][$t] as $row){
                if($t==='posts'&&!in_array((int)$row['ID'],$templates['ids'],true))$row['post_author']=$authors[(string)$row['post_author']]??0;
                if($t==='comments')$row['user_id']=$authors[(string)$row['user_id']]??0;
                // Preserve scalar/serialized plugin values and definitions verbatim.
                // Article links already use the provenance-aware presentation filter.
                $urlKeys=$t==='posts'?['guid']:($t==='comments'?['comment_author_url']:[]);
                if($t==='postmeta'&&($row['meta_key']??'')==='_menu_item_url')$urlKeys=['meta_value'];
                foreach($urlKeys as $key)if(isset($row[$key])&&is_string($row[$key]))$row[$key]=ReferenceContext::url($row[$key],[['site'=>$from,'uploads'=>$fromUploads]],$to,$toUploads);
                if($wpdb->insert($wpdb->$t,$row)===false)throw new \RuntimeException('Content import failed: '.$t.' '.$wpdb->last_error);
            }
            // These records came from the prepared destination, not the archive. Keep their authors.
            foreach($settingsPlan['local_posts'] as $row)if($wpdb->insert($wpdb->posts,$row)===false)throw new \RuntimeException('Cannot preserve prepared theme CSS.');
            foreach($settingsPlan['local_postmeta'] as $row)if($wpdb->insert($wpdb->postmeta,$row)===false)throw new \RuntimeException('Cannot preserve prepared theme CSS metadata.');
            AcfHistory::install($d['acf_restore_groups']??[]);
            // Existing origin metadata also identifies articles whose presentation
            // must retain the recovery execution boundary after ordinary editing.
            foreach($d['tables']['posts'] as $row)if(!in_array((int)$row['ID'],$templates['ids'],true)&&in_array($row['post_type'],array_merge(['post','page','attachment','tablepress_table'],RecoveryContent::EDITED_BLOCK_TYPES),true))self::writeMeta((int)$row['ID'],'_ozeki_resilience_m1_origin_url',$from.'/?p='.(int)$row['ID']);
            foreach($d['options'] as $k=>$v){if(!in_array($k,self::OPTIONS,true)&&!in_array($k,TableHistory::OPTIONS,true)&&!str_starts_with($k,'widget_')&&!str_starts_with($k,'theme_mods_'))throw new \RuntimeException('Disallowed option.');self::writeOption($k,$v);}
            // Re-render sources with the recorded installed Markdown implementation.
            wp_cache_flush();foreach($files as $p=>$raw)if(preg_match('~^markdown/([0-9]+)\.md$~D',$p,$match)&&get_post_type((int)$match[1])==='ozmd_document'){
                (new \OzekiMarkdownDocuments\Content\MarkdownSource())->store((int)$match[1],$raw);
                self::writeMeta((int)$match[1],'_ozeki_resilience_m1_origin_url',$from.'/?ozmd_document='.get_post((int)$match[1])->post_name);
            }
            self::writeOption(ReferenceContext::OPTION,$origins,false);
            self::writeOption(MediaAccess::OPTION,$heldMedia,false);
            self::writeOption(AttachmentHistory::DELETED,$d['deleted_media']??[],false);
            self::transaction('COMMIT');wp_cache_flush();delete_option('rewrite_rules');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Recovery uses private local staging, restrictive OS permissions and same-filesystem replacement/rollback; paths are validated. These are restored resources, not plugin operational data.
        }catch(\Throwable $e){
            $rolledBack=$wpdb->query('ROLLBACK')!==false;
            foreach($touched as $p){
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Rollback requires a checked deletion result for validated local recovery paths.
                if(is_file($p.'.owr-tmp')&&!unlink($p.'.owr-tmp'))$rolledBack=false;
                // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Rollback requires a checked deletion result for validated local recovery paths.
                $body=$backups[$p];if($body===null){if(is_file($p)&&!unlink($p))$rolledBack=false;}
                elseif(file_put_contents($p,$body)!==strlen($body))$rolledBack=false;
            }
            wp_cache_flush();
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic data and exception chaining; UI renderers escape the message.
            if(!$rolledBack)throw new RecoveryRollbackIncomplete('Recovery rollback incomplete; private evidence retained at '.$work,0,$e);
            throw $e;
        }
        // Raw Markdown stays byte-identical; URLs in rendered output are rebased, not originals.
        self::writeOption('ozeki_resilience_site_origin_url',$from,false);
        self::writeOption('ozeki_resilience_origin_upload_url',$fromUploads,false);
        $result=['manifest'=>$ref,'checkpoint_through'=>$base,'requested_through'=>$targetThrough??$m['through'],'through'=>$m['through'],'at'=>gmdate('c'),'posts'=>count($d['tables']['posts']),'files'=>count($install),'source_url'=>$from,'application_report'=>$application['report'],'capture_excluded_files'=>$m['excluded_files']??[]];
        self::writeOption('ozeki_resilience_site_restore_result',$result,false);
        return $result;
    }
}

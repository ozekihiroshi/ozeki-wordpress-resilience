<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
require_once __DIR__.'/RecordingState.php';
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/ReceiptMaterials.php';

/** Normal CF7 channel registration and Flamingo inbound add(); no private writes. */
final class FlamingoReconstruction {
    /** Initial state is not a missing operation log. Register the saved receipt
     * values through Flamingo's normal API, then compare that saved state. */
    public static function initialPlan(array $manifest,array $files): array {
        $d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);$meta=[];$posts=[];$channels=[];
        foreach($d['tables']['posts']??[] as $p)$posts[(int)$p['ID']]=$p;
        foreach($d['tables']['postmeta']??[] as $m){
            // Match get_metadata(single=true): raw SQL NULL falls through to
            // the empty-string default. This is storage decoding, not a repair.
            $v=$m['meta_value'];$value=is_serialized($v)?unserialize($v,['allowed_classes'=>false]):$v;
            $meta[(int)$m['post_id']][$m['meta_key']]=$value===null?'':$value;
        }
        foreach($posts as $id=>$p)if($p['post_type']==='wpcf7_contact_form'&&isset($meta[$id]['_flamingo']['channel']))$channels[(int)$meta[$id]['_flamingo']['channel']][]=$id;
        $tax=[];foreach($d['tables']['term_taxonomy']??[] as $t)if($t['taxonomy']==='flamingo_inbound_channel')$tax[(int)$t['term_taxonomy_id']]=(int)$t['term_id'];
        $terms=[];foreach($d['tables']['terms']??[] as $t)$terms[(int)$t['term_id']]=$t['slug'];
        $dependencies=[];foreach(['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php'] as $file){
            $version=$manifest['software_inventory']['plugins'][$file]['version']??null;
            if(is_string($version))$dependencies[$file]=$version;
        }
        $out=['schema'=>'owr-normal-flamingo-registration-2','source_url'=>$manifest['source_url']??'','through'=>$manifest['through']??0,'receipts'=>[],'held'=>[]];
        foreach($posts as $id=>$p){
            if($p['post_type']!=='flamingo_inbound')continue;
            try{
                if(!in_array($p['post_status'],['publish','flamingo-spam'],true))throw new \RuntimeException('Initial receipt lifecycle not supported');
                if(count($dependencies)!==2)throw new \RuntimeException('Saved receipt dependency versions missing');
                $m=$meta[$id]??[];
                foreach(['_fields','_subject','_from','_from_name','_from_email','_submission_status','_meta','_akismet','_recaptcha','_spam_log','_consent','_hash'] as $key)if(!array_key_exists($key,$m))throw new \RuntimeException('Initial receipt material missing: '.$key);
                if(!is_array($m['_fields']))throw new \RuntimeException('Invalid saved field map');
                $fields=[];$seen=[];
                foreach($m['_fields'] as $key=>$unused){
                    $mk=sanitize_key('_field_'.$key);
                    if(isset($seen[$mk])||!array_key_exists($mk,$m))throw new \RuntimeException('Missing or ambiguous saved receipt field');
                    $seen[$mk]=true;$fields[$key]=$m[$mk];
                }
                $linked=[];foreach($d['tables']['term_relationships'] as $rel)if((int)$rel['object_id']===$id&&isset($tax[(int)$rel['term_taxonomy_id']]))$linked[]=$tax[(int)$rel['term_taxonomy_id']];
                if(count($linked)!==1||!isset($terms[$linked[0]]))throw new \RuntimeException('Initial receipt channel missing or ambiguous');
                $candidates=$channels[$linked[0]]??[];
                $relations=$d['flamingo_relationships']??[];
                if(array_key_exists((string)$id,$relations['receipts']??[])){
                    $r=$relations['receipts'][(string)$id];
                    if(($relations['schema']??'')!==ReceiptMaterials::RELATION_SCHEMA||!is_array($r)||($r['receipt_id']??null)!==$id||($r['channel_id']??null)!==$linked[0]||!is_int($r['form_id']??null)||($posts[$r['form_id']]['post_type']??'')!=='wpcf7_contact_form')throw new \RuntimeException('Invalid saved receipt relationship');
                    if($candidates&&$candidates!==[$r['form_id']])throw new \RuntimeException('Conflicting saved receipt relationship');
                    $candidates=[$r['form_id']];
                }
                if(count($candidates)!==1)throw new \RuntimeException('Initial receipt CF7 channel relationship missing or ambiguous');
                $fid=$candidates[0];$timestamp=strtotime($p['post_date_gmt'].' UTC');
                if($timestamp===false||gmdate('Y-m-d H:i:s',$timestamp)!==$p['post_date_gmt'])throw new \RuntimeException('Invalid saved receipt timestamp');
                $a=['channel'=>$terms[$linked[0]],'status'=>$m['_submission_status'],'subject'=>$m['_subject'],'from'=>$m['_from'],'from_name'=>$m['_from_name'],'from_email'=>$m['_from_email'],'fields'=>$fields,'timestamp'=>$timestamp,'posted_data_hash'=>$m['_hash'],'spam'=>$p['post_status']==='flamingo-spam'];
                foreach(['meta','akismet','recaptcha','spam_log','consent'] as $key)$a[$key]=$m['_'.$key];
                self::plain($a);
                $expected=[];foreach(['subject','from','from_name','from_email','fields','meta','akismet','recaptcha','spam_log','consent','spam','channel'] as $key)$expected[$key]=$a[$key];
                $expected['submission_status']=$a['status'];$expected['received_gmt']=$p['post_date_gmt'];$expected['posted_data_hash']=$m['_hash'];
                $raw=wp_json_encode($a);
                $out['receipts'][]=['registration_basis'=>'initial-state','origin_id'=>$id,'form_origin_id'=>$fid,'input'=>$a,'input_json'=>$raw,'input_sha256'=>hash('sha256',$raw),'expected'=>$expected,'dependencies'=>$dependencies];
            }catch(\Throwable $e){$out['held'][(string)$id]=$e->getMessage();}
        }
        return $out;
    }
    /** Bridge from an operation captured during CF7 registration; no form resubmission. */
    public static function recorded(array $entry,string $source,int $newForm,string $journal,bool $isolated=false): array {
        if(($entry['operation']??'')!=='flamingo-add'||($entry['state']??'')!=='registered')throw new \RuntimeException('A confirmed registration input is required');
        if(hash('sha256',wp_json_encode($entry['input']))!==($entry['input_sha256']??''))throw new \RuntimeException('Recorded receipt input changed');
        $input=$entry['input'];$result=$entry['result'];$raw=wp_json_encode($input['arguments']);
        $plan=['schema'=>'owr-normal-flamingo-registration-2','source_url'=>$source,'through'=>$entry['sequence'],'held'=>[],
            'receipts'=>[['origin_id'=>$result['id'],'form_origin_id'=>$input['form_id'],'input'=>$input['arguments'],'input_json'=>$raw,
                'input_sha256'=>hash('sha256',$raw),'expected'=>$result['receipt'],'dependencies'=>$input['dependencies']]]];
        return self::run($plan,[(string)$input['form_id']=>$newForm],$journal,$isolated);
    }
    private static function plain(mixed $v): void {
        if(is_array($v)){foreach($v as $child)self::plain($child);return;}
        if(!is_scalar($v)&&$v!==null)throw new \RuntimeException('Unsupported object in receipt');
    }
    public static function plan(array $manifest,array $files): array {
        return self::initialPlan($manifest,$files);
    }
    /** Explicit recorded-input validation, not the initial snapshot route. */
    public static function recordedInputPlan(array $manifest,array $files): array {
        $d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        $meta=[];foreach($d['tables']['postmeta'] as $m)$meta[(int)$m['post_id']][$m['meta_key']][]=$m['meta_value'];
        $out=['schema'=>'owr-normal-flamingo-registration-2','source_url'=>$manifest['source_url'],'through'=>$manifest['through'],'receipts'=>[],'held'=>[]];
        foreach($d['tables']['posts'] as $p){
            if($p['post_type']!=='flamingo_inbound')continue;$id=(int)$p['ID'];
            try {
                if(!in_array($p['post_status'],['publish','flamingo-spam'],true))throw new \RuntimeException('Receipt lifecycle is not a new registration; held.');
                $r=$d['flamingo_inputs'][(string)$id]??null;
                if(!$r)throw new \RuntimeException('Legacy stored output only: original registration input is unavailable; not inferred.');
                ReceiptMaterials::validate($r);
                if($r['receipt_origin_id']!==$id)throw new \RuntimeException('Input identity mismatch.');
                if(($p['post_status']==='flamingo-spam')!==$r['result']['spam'])throw new \RuntimeException('Receipt status changed after registration; original input cannot reproduce that later operation.');
                $frozen=[];foreach($r['items'] as $item)if((int)$item['post']['ID']===$id)foreach($item['meta'] as $m)$frozen[$m['meta_key']][]=$m['meta_value'];
                $stored=$meta[$id]??[];ksort($stored);ksort($frozen);
                if($stored!==$frozen)throw new \RuntimeException('Receipt metadata changed after recorded registration; later input is unavailable and is not inferred.');
                $a=json_decode($r['input_json'],true,512,JSON_THROW_ON_ERROR);self::plain($a);
                $out['receipts'][]=['origin_id'=>$id,'form_origin_id'=>$r['form_origin_id'],'input'=>$a,'input_json'=>$r['input_json'],'input_sha256'=>$r['input_sha256'],'expected'=>$r['result'],'dependencies'=>$r['dependencies']];
            }catch(\Throwable $e){$out['held'][(string)$id]=$e->getMessage();}
        }
        return $out;
    }
    public static function run(array $plan,array $formMap,string $journal,bool $isolated=false): array {
        if(!$isolated||($plan['schema']??'')!=='owr-normal-flamingo-registration-2'||untrailingslashit($plan['source_url'])===untrailingslashit(home_url()))throw new \RuntimeException('Isolated destination and valid plan required');
        if(!current_user_can('flamingo_edit_inbound_messages')||!current_user_can('wpcf7_edit_contact_forms'))throw new \RuntimeException('Prepared administrator permissions required');
        if(!class_exists('Flamingo_Inbound_Message')||!function_exists('wpcf7_flamingo_add_channel'))throw new \RuntimeException('Prepare CF7 and Flamingo before reconstruction');
        $s=['state'=>'registering','through'=>$plan['through'],'receipts'=>[],'channels'=>[],'verified'=>[],'held'=>$plan['held'],'failed'=>[]];
        $identity=hash('sha256',wp_json_encode([$plan,$formMap,home_url()]));
        $f=fopen($journal,'c+');if(!$f||!flock($f,LOCK_EX|LOCK_NB))throw new \RuntimeException('Private registration journal is busy');chmod($journal,0600); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private worker journal needs an open stream and exclusive flock; WP_Filesystem cannot preserve this locking contract.
        try {
        $previous=stream_get_contents($f);
        if($previous!==''){$s=json_decode($previous,true,512,JSON_THROW_ON_ERROR);if(($s['identity']??'')!==$identity)throw new \RuntimeException('Different reconstruction attempt; journal unchanged');}
        else {$s['identity']=$identity;$s['attempting']=[];}
        $record=static function()use(&$s,$f){$raw=wp_json_encode($s);rewind($f);if(fwrite($f,$raw)!==strlen($raw)||!ftruncate($f,strlen($raw))||!fflush($f))throw new \RuntimeException('Cannot persist registration journal');};$record(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Private worker journal needs an open stream and exclusive flock; WP_Filesystem cannot preserve this locking contract.
        foreach($plan['receipts'] as $item){
            $old=(string)$item['origin_id'];$new=null;
            if(isset($s['attempting'][$old])&&!isset($s['receipts'][$old])){$s['held'][$old]='Interrupted registration: outcome unknown; not registered again automatically';$record();continue;}
            try {
                $fid=(int)($formMap[(string)$item['form_origin_id']]??0);$form=$fid?wpcf7_contact_form($fid):null;
                if(!$form){$s['held'][$old]='Prepared new CF7 form mapping missing';$record();continue;}
                // Same channel choice as normal CF7 submission; do not write _flamingo ourselves.
                foreach($item['dependencies'] as $plugin=>$version)FormMaterials::checkDependency($plugin,$version);
                $pointer=get_post_meta($fid,'_flamingo',true);
                $tid=isset($pointer['channel'])?(int)$pointer['channel']:wpcf7_flamingo_add_channel($form->name(),$form->title());
                $term=$tid?get_term($tid,\Flamingo_Inbound_Message::channel_taxonomy):null;
                if(!$term||is_wp_error($term))throw new \RuntimeException('Normal channel registration failed');
                if(hash('sha256',$item['input_json'])!==$item['input_sha256']||json_decode($item['input_json'],true,512,JSON_THROW_ON_ERROR)!==$item['input'])throw new \RuntimeException('Immutable input mismatch.');
                $a=$item['input'];self::plain($a);$a['channel']=$term->slug;
                // A baseline contains already-stored values. Prepare the normal
                // WordPress API escaping once; never repair stored output.
                if(($item['registration_basis']??'')==='initial-state')$a=wp_slash($a);
                // Captured later-operation inputs are replayed unchanged except
                // for the registered channel identity; no output repair.
                if(isset($s['receipts'][$old]))$new=(int)$s['receipts'][$old];
                else {
                    $s['attempting'][$old]=true;$record();
                    $capture=null;
                    if(RecordingState::recording()){
                        require_once __DIR__.'/ConstructionOperations.php';
                        $capture=ConstructionOperations::begin('flamingo-add',['form_id'=>$fid,'arguments'=>$a,'dependencies'=>$item['dependencies']]);
                    }
                    $message=\Flamingo_Inbound_Message::add($a);$new=$message->id();
                    if($capture!==null&&$new)ConstructionOperations::finish($capture,['id'=>$new,'receipt'=>ReceiptMaterials::result($new)]);
                }
                if(!$new)throw new \RuntimeException('Normal inbound registration failed');
                $s['receipts'][$old]=$new;$s['channels'][(string)$item['form_origin_id']]=['form_id'=>$fid,'term_id'=>$term->term_id,'slug'=>$term->slug];$record();
                $read=ReceiptMaterials::result($new);$expected=$item['expected'];$expected['channel']=$term->slug;
                // When no timestamp was supplied, normal registration chooses now.
                if(!isset($a['timestamp']))unset($read['received_gmt'],$expected['received_gmt']);
                if($read!==$expected)throw new \RuntimeException('Normal registration result differs from source registration; no repair attempted');
                ReceiptMaterials::relate($new,$fid,(int)$term->term_id);
                unset($s['failed'][$old]);if(!in_array($old,$s['verified'],true))$s['verified'][]=$old;$record();
            }catch(\Throwable $e){$s['failed'][$old]=['created_id'=>$new,'reason'=>$e->getMessage()];$record();}
        }
        $s['state']=$s['failed']?'completed_with_failures':($s['held']?'completed_with_holds':'completed');$record();return $s;
        } finally {flock($f,LOCK_UN);fclose($f);} // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Private worker journal needs an open stream and exclusive flock; WP_Filesystem cannot preserve this locking contract.
    }
}

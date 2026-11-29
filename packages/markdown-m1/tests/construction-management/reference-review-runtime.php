<?php
if(!defined('WP_CLI')||!WP_CLI||!current_user_can('manage_options')||home_url()!=='https://backup-web.community-energy.jp')throw new RuntimeException('Existing private dm only');
$src='/tmp/owr-reference-review/src';
foreach(['Store','SiteSnapshot','ConstructionTransfer','ConstructionFollow'] as $n)require_once $src.'/'.$n.'.php';
use OzekiResilience\M1\{Store,ConstructionOperations as O,ConstructionMode as M,ConstructionInitialReferences as I,ConstructionContract as C,ConstructionTransfer as T,ConstructionFollow as F};
class LocalReviewTransport {
 public array $objects=[];
 function putObject($a){if(isset($this->objects[$a['Key']]))throw new RuntimeException('exists');return $this->objects[$a['Key']]=['Body'=>$a['Body'],'VersionId'=>hash('sha256',$a['Body'])];}
 function getObject($a){$v=$this->objects[$a['Key']]??throw new RuntimeException('missing',404);if(isset($a['VersionId'])&&$a['VersionId']!==$v['VersionId'])throw new RuntimeException('version');return $v;}
}
$empty=static fn()=>['schema'=>O::SCHEMA,'source'=>home_url(),'entries'=>[]];$off=static fn()=>'disabled';
add_filter('pre_option_'.O::KEY,$empty);add_filter('pre_option_'.M::KEY,$off);
$made=[];$start=microtime(true);
try{
 $dest=wp_insert_post(['post_type'=>'page','post_status'=>'private','post_title'=>'Reference review target','post_content'=>'Synthetic target'],true);if(is_wp_error($dest))throw new RuntimeException('Target registration failed');$made[]=$dest;
 $raw='<a href="'.get_permalink($dest).'#section">Synthetic original</a>';
 $source=wp_insert_post(['post_type'=>'page','post_status'=>'private','post_title'=>'Reference review source','post_content'=>$raw],true);if(is_wp_error($source))throw new RuntimeException('Source registration failed');$made[]=$source;
 $files=['content.json'=>wp_json_encode(['tables'=>['posts'=>[get_post($source,ARRAY_A),get_post($dest,ARRAY_A)],'postmeta'=>[]]])];
 $files=I::capture($files);$r=json_decode($files[I::PATH],true);
 if(count($r['contents'][(string)$source]['contract']['spans'])!==1)throw new RuntimeException('Live initial reference not captured');
 // Controlled omission BEFORE preservation, testing the independent capture check.
 $r['contents'][(string)$source]['contract']['spans']=[];$r['contents'][(string)$source]['contract_sha256']=C::hash($r['contents'][(string)$source]['contract']);$files[I::PATH]=wp_json_encode($r);
 $packet=O::initialSave(fn()=>[['source_url'=>home_url()],$files]);$memory=new LocalReviewTransport();$store=new Store($memory,['bucket'=>'memory-only','prefix'=>'reference-check/']);$transfer=new T($store);
 $kit=$transfer->load($transfer->flush($packet,$empty()));
 if($kit['files']!==$files||$kit['reference_review']['state']!=='complete'||count($kit['reference_review']['additions'])!==1)throw new RuntimeException('Save/check/add/recheck failed');
 $new=wp_insert_post(['post_type'=>'page','post_status'=>'private','post_title'=>'Reconstructed reference target','post_content'=>'Synthetic target'],true);if(is_wp_error($new))throw new RuntimeException('Normal target failed');$made[]=$new;
 $prepared=F::initial($kit['effective_initial_references']['contents'][(string)$source],['post-url:'.$dest=>get_permalink($new)]);
 $page=wp_insert_post(wp_slash(['post_type'=>'page','post_status'=>'private','post_title'=>'Reconstructed source','post_content'=>$prepared['arguments']['content']]),true);if(is_wp_error($page))throw new RuntimeException('Normal source failed');$made[]=$page;
 if(get_post($page)->post_content!==$prepared['arguments']['content']||!str_contains(apply_filters('the_content',get_post($page)->post_content),get_permalink($new)))throw new RuntimeException('Normal use differs');
 wp_update_post(wp_slash(['ID'=>$page,'post_content'=>$prepared['arguments']['content'].'<p>Edited</p>']));
 $again=I::capture(['content.json'=>wp_json_encode(['tables'=>['posts'=>[get_post($page,ARRAY_A),get_post($new,ARRAY_A)],'postmeta'=>[]]])]);
 $againKit=$transfer->load($transfer->flush(O::initialSave(fn()=>[['source_url'=>home_url()],$again]),$empty()));
 if($againKit['reference_review']['state']!=='complete')throw new RuntimeException('Resave check failed');
 echo wp_json_encode(['save_check_add_recheck'=>true,'source_and_destination_ids_differ'=>true,'normal_registration_render_and_resave'=>true,'original_bytes_unchanged'=>true,'acquisition_method'=>$kit['reference_review']['additions'][0]['method'],'seconds'=>round(microtime(true)-$start,3),'transport'=>'production Store/Transfer with in-memory S3 transport; no real S3 writes','created_ids'=>$made]);
}finally{foreach(array_reverse($made) as $id)wp_delete_post($id,true);remove_filter('pre_option_'.O::KEY,$empty);remove_filter('pre_option_'.M::KEY,$off);}

<?php
require __DIR__.'/construction-operations.php';
use OzekiResilience\M1\{ConstructionOperations as O,ConstructionInitialReferences as I,ConstructionContract as K,ConstructionReferenceReview as R,ConstructionCapture as Capture};
require_once __DIR__.'/../src/ConstructionReferenceReview.php';
function sanitize_text_field($v){return trim(strip_tags($v));}
$options=[];recording_fixture();
foreach(['[download id="121" template="button"]','[dlm_no_access]','[another_plugin url="https://fixture.invalid/private-object/" id="123"]','[future]Text[/future]'] as $raw){
 foreach(['page','ozmd_document'] as $type){
  $p=['post_type'=>$type,'post_content'=>$raw,'post_excerpt'=>''];
  $m=I::material($p,$type==='ozmd_document'?$raw:null,'',['media'=>[],'links'=>[],'offline'=>true]);
  check($m['contract']['coverage']==='complete'&&reset($m['input'])===$raw&&!$m['contract']['spans'],'Opaque original was held, changed or reinterpreted');
 }
}
foreach(['[table id="not recorded" unsupported="yes"]','[ozeki_markdown_document id="unknown"]','<a href="https://fixture.invalid/missing/">Missing</a>'] as $raw){
 $m=I::material(['post_type'=>'page','post_content'=>$raw,'post_excerpt'=>''],null,'',['media'=>[],'links'=>[],'offline'=>true]);
 check($m['contract']['coverage']==='incomplete','Supported reference deficit was hidden');
}
// A failed attempt remains an audit event, not a successful registration.
$packet=O::initialSave(fn()=>[['source_url'=>home_url()],['content.json'=>'unchanged']]);
$n=O::begin('rest',['route'=>'/wp/v2/posts','body'=>['content'=>'[unknown]']]);
O::finish($n,['error'=>'ordinary handler refused'],false);
$row=O::read()['entries'][0];check($row['state']==='rejected'&&!$row['outputs'],'Failure registered');
$n=O::begin('rest',['route'=>'/wp/v2/posts','body'=>['content'=>'[unknown]']]);
check(rejects(fn()=>O::afterInitialSave($packet['construction_anchor'],$packet['manifest'],$packet['files'],O::read())),'Unknown outcome finalized');
// Admin success/redirect alone is insufficient if Markdown source was refused.
function admin_url($path=''){return 'https://fixture.invalid/wp-admin/'.$path;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function get_post($id){return (object)['ID'=>$id,'post_type'=>'ozmd_document'];}
function metadata_exists($type,$id,$name){return true;}
function get_post_type($id){return 'ozmd_document';}
function get_permalink($id){return home_url().'/document/'.$id.'/';}
function get_post_meta($id,$key,$single){return $GLOBALS['storedMarkdown'];}
$storedMarkdown='Accepted before attempt';$options=[];recording_fixture();
$observer=new Capture();$_SERVER=['REQUEST_METHOD'=>'POST','SCRIPT_NAME'=>'/wp-admin/post.php'];$_GET=[];$_FILES=[];
if(!function_exists('wp_unslash')){function wp_unslash($v){return $v;}}
function sanitize_key($v){return $v;}
function wp_verify_nonce($v,$action){return $v==='valid'&&$action==='ozmd_save_markdown_source';}
$_POST=['action'=>'editpost','post_ID'=>77,'post_type'=>'ozmd_document','ozmd_source'=>'Rejected source','ozmd_source_nonce'=>'valid'];
$observer->adminBefore('update-post_77',1);
foreach(['savedPosts'=>[77=>get_post(77)],'effects'=>[['type'=>'post','id'=>77,'post_type'=>'ozmd_document']],'redirect'=>true] as $key=>$value)(new ReflectionProperty($observer,$key))->setValue($observer,$value);
$observer->shutdown();
check(O::read()['entries'][0]['state']==='attempting'&&!isset(O::read()['entries'][0]['completion_sha256']),'Rejected Markdown declared successful');
$options=[];recording_fixture();$observer=new Capture();$_POST['ozmd_source']='[download id="121"]';$storedMarkdown=$_POST['ozmd_source'];$observer->adminBefore('update-post_77',1);
foreach(['savedPosts'=>[77=>get_post(77)],'effects'=>[['type'=>'post','id'=>77,'post_type'=>'ozmd_document']],'redirect'=>true] as $key=>$value)(new ReflectionProperty($observer,$key))->setValue($observer,$value);
foreach([false,true] as $done)(new ReflectionMethod($observer,'observeMeta'))->invoke($observer,'post',77,'_ozmd_source',$storedMarkdown,'update',$done);
$storedMarkdown='Other operation';
$observer->shutdown();check(O::read()['entries'][0]['input']['body']['ozmd_source']==='[download id="121"]' && O::read()['entries'][0]['state']==='registered','Accepted opaque Markdown was not registered');
foreach(['rest','admin'] as $kind){
 $options=[];recording_fixture();$observer=new Capture();$n=O::begin('rest',['route'=>'/wp/v2/posts','body'=>['content'=>'unchanged']]);
 foreach(['active'=>$n,'kind'=>$kind] as $key=>$value)(new ReflectionProperty($observer,$key))->setValue($observer,$value);
 $observer->beforeSaveRejected();$observer->shutdown();
 check(O::read()['entries'][0]['state']==='rejected','Pre-write rejection left unknown');
 $next=O::begin('rest',['route'=>'/wp/v2/posts','body'=>['content'=>'retry']]);
 foreach(['active'=>$next,'kind'=>$kind,'effects'=>[['type'=>'post','id'=>77]]] as $key=>$value)(new ReflectionProperty($observer,$key))->setValue($observer,$value);
 $observer->beforeSaveRejected();
 check(O::read()['entries'][1]['state']==='attempting','Partial write incorrectly rejected');
}
foreach([true,false] as $matches){
 $options=[];recording_fixture();$observer=new Capture();$n=O::begin('admin',['path'=>'options-general.php','query'=>['page'=>'wpmem-settings'],'body'=>['wpmem_admin_a'=>'update_settings']]);
 foreach(['active'=>$n,'kind'=>'admin'] as $key=>$value)(new ReflectionProperty($observer,$key))->setValue($observer,$value);
 $value=['block'=>['page'=>0]];$options['wpmembers_settings']=$matches?['block'=>['page'=>1]]:$value;
 $old=$matches?$value:['block'=>['page'=>1]];
 check($observer->optionBefore($value,'wpmembers_settings',$old)===$value,'Observer changed option');
 $observer->shutdown();check(O::read()['entries'][0]['state']===($matches?'registered':'attempting'),'Later option value changed write-time decision');
}
echo "PASS opaque originals, supported reference deficits, rejected/unknown outcomes, Markdown read-back before completion, pre-write rejection and unchanged settings\n";

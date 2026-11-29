<?php
/** No WordPress writes, network, or S3. Source APIs expose controlled facts. */
define('ABSPATH',__DIR__.'/');define('ARRAY_A','ARRAY_A');
function home_url(){return $GLOBALS['home'];}
function wp_parse_url($v,$c=-1){return parse_url($v,$c);}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_post($id,$format){return $GLOBALS['live'][$id]??null;}
function get_permalink($id){return $GLOBALS['urls'][$id]??false;}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$id][$key]??'';}
function check($v,$why){if(!$v)throw new RuntimeException($why);}
function rejects($f){try{$f();return false;}catch(RuntimeException $e){return true;}}
require_once __DIR__.'/../src/ConstructionContract.php';
require_once __DIR__.'/../src/ConstructionReferenceReview.php';
use OzekiResilience\M1\{ConstructionContract as C,ConstructionInitialReferences as I,ConstructionReferenceReview as R};
$home='https://source.invalid';$raw='<a href="https://source.invalid/manual/">Manual</a>';
$posts=[['ID'=>1,'post_type'=>'page','post_status'=>'publish','post_name'=>'page','post_content'=>$raw,'post_excerpt'=>''],['ID'=>2,'post_type'=>'ozmd_document','post_status'=>'publish','post_name'=>'manual','post_content'=>'','post_excerpt'=>'']];
$a=I::material($posts[0],null,'',['links'=>[],'media'=>[],'offline'=>true]);
$a['contract']['reasons'][]='No source attribute contract: group.backgroundColor';
$a['contract']['reasons'][]='safety:manual_review';$a['contract']['reasons'][]='future_unknown_reason';$a['contract_sha256']=C::hash($a['contract']);
$b=I::material($posts[1],'Original Markdown','',['links'=>[],'media'=>[],'offline'=>true]);unset($b['contract']['registration']);$b['contract_sha256']=C::hash($b['contract']);
$files=['content.json'=>wp_json_encode(['tables'=>['posts'=>$posts]]),I::PATH=>wp_json_encode(['schema'=>'owr-construction-initial-references-2','media'=>[],'contents'=>['1'=>$a,'2'=>$b]])];
$packet=['files'=>$files,'manifest'=>['source_url'=>$home],'construction_anchor'=>['through'=>0]];$journal=['entries'=>[]];
$live=[1=>$posts[0],2=>$posts[1]];$urls=[1=>$home.'/page/',2=>$home.'/manual/'];$meta=[2=>['_ozmd_source'=>'Original Markdown']];
$before=C::hash([$packet,$journal]);$review=R::run($packet,$journal);
check($review['after']['content:1']===['safety:manual_review','future_unknown_reason'],'Parser refresh erased a non-parser hold or left stale syntax');
check($review['initial']['2']['contract']['registration']===['method'=>'markdown.editor'],'Source registration route not observed');
$kit=['anchor'=>$packet['construction_anchor'],'journal'=>$journal,'files'=>$files,'tail'=>[]];$effective=R::effective($kit,$review);
check($effective['initial']['contents']['2']['contract']['registration']['method']==='markdown.editor','Reader did not use recorded route');
check($effective['initial']['contents']['1']['contract']['spans'][0]['id']===2,'Recorded source permalink not used');
$live[2]['post_name']='changed';$held=R::run($packet,$journal);check(!isset($held['initial']['2']['registration_observation'])&&count($held['after']['content:1'])>2,'Changed source repaired historical input');$live[2]=$posts[1];
$meta[2]['_ozmd_source']='Changed';check(!R::observeSource($packet)['registrations'],'Different source original accepted');$meta[2]['_ozmd_source']='Original Markdown';
$home='https://destination.invalid';check(!R::observeSource($packet)['links'],'Destination looked up source identities');$home='https://source.invalid';
$bad=$review;$bad['initial']['2']['registration_observation']['input_sha256']='changed';check(rejects(fn()=>R::effective($kit,$bad)),'Changed route evidence accepted');
$bad=R::observeSource($packet);$bad['registrations']['2']['value']=['method'=>'markdown.import','filename'=>'original.md','extra'=>'not-a-route-field'];check(rejects(fn()=>R::run($packet,$journal,$bad)),'Extra registration semantics accepted');
$bad=R::observeSource($packet);$bad['initial_sha256']='changed';check(rejects(fn()=>R::run($packet,$journal,$bad)),'Detached source observation accepted');
$unknown=$packet;$r=json_decode($files[I::PATH],true);$r['contents']['1']=I::material($posts[0]+[],null,'',['links'=>[],'media'=>[],'offline'=>true]);$unknown['files'][I::PATH]=wp_json_encode($r);$urls=[];
check(R::run($unknown,$journal)['after']['content:1'],'Unobserved reference silently accepted');
check(C::hash([$packet,$journal])===$before,'Original changed');
echo "initial recheck: source acquisition, stale reasons, safety/unknown holds, changed source, destination isolation, binding and unchanged originals PASS\n";

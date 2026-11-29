<?php
/** Offline review only. Optional private fixture is never committed to this repository. */
define('ABSPATH',__DIR__.'/');
function home_url(){return $GLOBALS['source_url'];}
function wp_parse_url($s,$component=-1){return parse_url($s,$component);}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
require_once __DIR__.'/../src/ConstructionContract.php';
require_once __DIR__.'/../src/ConstructionReferenceReview.php';
use OzekiResilience\M1\{ConstructionContract as C,ConstructionReferenceReview as R,ConstructionInitialReferences as I};
function check($v,$why){if(!$v)throw new RuntimeException($why);}
if(isset($argv[1])){
    $f=json_decode(ltrim(file_get_contents($argv[1]),"\xEF\xBB\xBF"),true,512,JSON_THROW_ON_ERROR);
}else{
    $url='https://fixture.invalid';$raw='[Article]('.$url.'/article/) [Contact]('.$url.'/contact/)';
    $spans=[];foreach(['/article/'=>15,'/contact/'=>90] as $path=>$id){$literal=$url.$path;$spans[]=['path'=>['body','ozmd_source'],'offset'=>strpos($raw,$literal),'length'=>strlen($literal),'literal'=>$literal,'type'=>'post-url','id'=>$id];}
    $c=['schema'=>C::SCHEMA,'endpoint'=>'wordpress.edit','coverage'=>'complete','reasons'=>[],'target'=>['type'=>'post','id'=>151],'arguments'=>['body'=>['ozmd_source'=>$raw]],'references'=>[],'spans'=>$spans,'output_type'=>'post'];
    $import=$c;$import['endpoint']='markdown.import';$import['target']=null;$import['arguments']=[];$import['spans']=[];
    $entry=static fn($n,$contract)=>['sequence'=>$n,'state'=>'registered','contract'=>$contract,'outputs'=>[['type'=>'post','id'=>151]],'result'=>['effects'=>[['type'=>'post','id'=>151,'post_type'=>'ozmd_document']]]];
    $f=['packet'=>['manifest'=>['source_url'=>$url],'construction_anchor'=>['through'=>0],'files'=>['content.json'=>wp_json_encode(['tables'=>['posts'=>[['ID'=>15,'post_type'=>'post','post_status'=>'publish'],['ID'=>90,'post_type'=>'page','post_status'=>'publish']]]]),I::PATH=>wp_json_encode(['schema'=>'owr-construction-initial-references-2','media'=>[],'contents'=>[]])]],'journal'=>['source'=>$url,'entries'=>[$entry(2,$import),$entry(3,$c)]]];
}
$GLOBALS['source_url']=$f['journal']['source'];$start=microtime(true);$before=C::hash($f);
$p=$f['packet'];$j=$f['journal'];$index=array_search(3,array_column($j['entries'],'sequence'),true);check($index!==false,'Operation 3 absent');
$entry=$j['entries'][$index];$links=array_values(array_filter($entry['contract']['spans'],static fn($s)=>$s['type']==='post-url'));check(count($links)>=2,'Recorded link evidence absent');
$r=R::run($p,$j);check($r['after']['operation:3']===[],'Valid recorded operation was held: '.implode(';',$r['after']['operation:3']));
check(C::hash($f)===$before,'Original input mutated');
$missing=$p;$data=json_decode($missing['files']['content.json'],true);$id=$links[0]['id'];$data['tables']['posts']=array_values(array_filter($data['tables']['posts'],static fn($v)=>(int)$v['ID']!==$id));$missing['files']['content.json']=wp_json_encode($data);
check(in_array('reference_material_not_recorded:post:'.$id,R::run($missing,$j)['after']['operation:3'],true),'Missing target accepted');
$noRef=$j;$noRef['entries'][$index]['contract']['spans']=array_values(array_filter($entry['contract']['spans'],static fn($s)=>$s['type']!=='post-url'));
$held=R::run($p,$noRef)['after']['operation:3'];check((bool)array_filter($held,static fn($s)=>str_starts_with($s,'Unclassified local URL context:')),'Unrecorded link guessed');check(!in_array('registration_identity_conflict',$held,true),'Incomplete content mislabeled as an ID conflict');
$bad=$j;foreach($bad['entries'][$index]['contract']['spans'] as &$span)if($span['type']==='post-url'){$span['literal']='not-the-preserved-text';break;}unset($span);
check(in_array('reference_evidence_conflict',R::run($p,$bad)['after']['operation:3'],true),'Bad span literal accepted');
$conflict=$p;$refs=json_decode($conflict['files'][I::PATH],true);$refs['links'][$links[0]['literal']]=['type'=>'post-url','id'=>$links[1]['id']];$conflict['files'][I::PATH]=wp_json_encode($refs);
check(in_array('reference_evidence_conflict',R::run($conflict,$j)['after']['operation:3'],true),'Conflicting inventories accepted');
$badResult=$j;foreach($badResult['entries'][$index]['result']['effects'] as &$effect)if($effect['type']==='post'&&($effect['post_type']??'')!=='revision')$effect['id']=999999;unset($effect);
check(in_array('registration_identity_conflict',R::run($p,$badResult)['after']['operation:3'],true),'Different actual result ID accepted');
$badOutput=$j;$badOutput['entries'][$index]['outputs'][0]['id']=999999;
check(in_array('registration_identity_conflict',R::run($p,$badOutput)['after']['operation:3'],true),'Different recorded output ID accepted');
echo wp_json_encode(['private_real_record'=>isset($argv[1]),'cases'=>7,'originals_unchanged'=>C::hash($f)===$before,'seconds'=>round(microtime(true)-$start,4)])."\n";

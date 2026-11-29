<?php
// Read-only real WordPress parser/HTML-policy check. No site writes or S3 calls.
if(!defined('WP_CLI')||!WP_CLI||home_url()!=='https://backup-web.community-energy.jp')throw new RuntimeException('Existing dm isolation only');
$base='/tmp/owr-initial-recheck-20261129';
require_once $base.'/src/ConstructionContract.php';
require_once $base.'/src/ConstructionReferenceReview.php';
use OzekiResilience\M1\{ConstructionContract as C,ConstructionReferenceReview as R,ConstructionInitialReferences as I};
$f=json_decode(file_get_contents($base.'/private-review-fixture.json'),true,512,JSON_THROW_ON_ERROR);
$e=json_decode(file_get_contents($base.'/source-observation.json'),true,512,JSON_THROW_ON_ERROR);
$before=C::hash($f);
// Source URL is a parsing context only; observation was obtained at the source.
add_filter('home_url',static fn()=>$f['packet']['manifest']['source_url']);
// Disable network acquisition in this replay by supplying frozen evidence.
$r=R::run($f['packet'],$f['journal'],$e);
$kit=['files'=>$f['packet']['files'],'anchor'=>$f['packet']['construction_anchor'],'journal'=>$f['journal'],'tail'=>[]];
$effective=R::effective($kit,$r);
$ids=[6,37,9,39,11,45,46,88,90,109,115,10,38,15,58,62,119];$out=[];
foreach($ids as $id){$c=$effective['initial']['contents'][$id]['contract'];$out[$id]=['reasons'=>$r['after']['content:'.$id],'coverage'=>$c['coverage'],'spans'=>count($c['spans']),'registration'=>$c['registration']??null];}
foreach($ids as $id){
 $held=false; // Unknown plugin text does not reject ordinary content.
 if((bool)$out[$id]['reasons']!==$held)throw new RuntimeException('Unexpected hold state: '.$id);
}
if($out[62]['registration']!==['method'=>'markdown.editor'])throw new RuntimeException('Editor route missing');
// Unknown executable content and missing references must still be held using
// the same real WordPress checker, without deleting any supplied input.
$negative=[];
foreach(['unsafe'=>'<script>alert(1)</script>','missing'=>'<a href="https://www.community-energy.jp/no-recorded-target/">Missing</a>','supported_reference_missing'=>'[ozeki_markdown_document id="unknown"]'] as $name=>$raw){
 $p=['post_type'=>'page','post_content'=>$raw,'post_excerpt'=>''];
 $m=I::material($p,null,'',['media'=>[],'links'=>[],'offline'=>true]);
 $c=OzekiResilience\M1\ConstructionSourceAssessment::operation($m['contract']);
 if($c['coverage']==='complete'||$c['arguments']['content']!==$raw)throw new RuntimeException('Negative control passed/changed: '.$name);
 $negative[$name]=$c['reasons'];
}
if(C::hash($f)!==$before)throw new RuntimeException('Original changed');
echo wp_json_encode(['items'=>$out,'negative_controls'=>$negative,'source_observed_links'=>count($e['links']),'source_observed_registrations'=>array_keys($e['registrations']),'originals_unchanged'=>true,'additions'=>$r['additions']],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);

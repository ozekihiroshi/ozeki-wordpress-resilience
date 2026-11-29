<?php
if(!defined('WP_CLI')||!WP_CLI||home_url()!=='https://backup-web.community-energy.jp')throw new RuntimeException('Existing recovery only');
$base='/tmp/owr-community-full-20261129';
spl_autoload_register(static function($class)use($base){$prefix='OzekiResilience\\M1\\';if(str_starts_with($class,$prefix)){$name=substr($class,strlen($prefix));if(preg_match('/^[A-Za-z0-9_]+$/D',$name)&&is_file($base.'/src/'.$name.'.php'))require_once $base.'/src/'.$name.'.php';}});
require_once $base.'/src/ConstructionJob.php';
use OzekiResilience\M1\{ConstructionReferenceReview as R,ConstructionBundle as B,ConstructionContract as C,ConstructionSafety as S};
$data=json_decode(file_get_contents($base.'/private-full-preserved-kit.json'),true,512,JSON_THROW_ON_ERROR);$kit=$data['kit'];
foreach($kit['files'] as &$bytes)$bytes=base64_decode($bytes,true);unset($bytes);
$hash=C::hash($data);$e=json_decode(file_get_contents($base.'/source-observation.json'),true,512,JSON_THROW_ON_ERROR);
add_filter('home_url',static fn()=>$kit['manifest']['source_url']);
$packet=['manifest'=>$kit['manifest'],'files'=>$kit['files'],'construction_anchor'=>$kit['anchor']];
$review=R::run($packet,$kit['journal'],$e);$effective=R::effective($kit,$review);
$kit['reference_review']=$review;$kit['effective_initial_references']=$effective['initial'];$kit['effective_tail']=$effective['tail'];
$plan=B::plan($kit);$safety=S::inspect($plan);
if(C::hash($data)!==$hash)throw new RuntimeException('Original changed');
$out=['files'=>count($kit['files']),'operations'=>count($kit['journal']['entries']),'posts'=>count($plan['posts']),'review_state'=>$review['state'],'held'=>$plan['held'],'safety'=>$safety,'table_holds'=>$plan['tables']['held'],'form_holds'=>$plan['forms']['held']??[],'member_holds'=>$plan['members']['held']??[],'acf_holds'=>$plan['acf']['held']??[],'original_unchanged'=>true];
file_put_contents($base.'/private-plan.json',wp_json_encode($plan,JSON_THROW_ON_ERROR));
echo wp_json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);

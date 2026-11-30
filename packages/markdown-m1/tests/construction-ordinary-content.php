<?php
// Regression patterns from the 2026-11-30 ordinary-content attack game.
require __DIR__.'/construction-operations.php';
require_once __DIR__.'/../src/ConstructionFollow.php';
use OzekiResilience\M1\{ConstructionContract as C,ConstructionEmbeds as E,ConstructionFollow as F};
function get_permalink($id){return 'https://fixture.invalid/?page_id='.$id;}
function url_to_postid($url){parse_str(parse_url($url,PHP_URL_QUERY)??'',$q);return (int)($q['page_id']??0);}
function material($c,$input){return ['contract'=>$c,'contract_sha256'=>C::hash($c),'input'=>$input,'input_sha256'=>C::hash($input)];}
$url='https://fixture.invalid/?page_id=12&view=full#step-2';
$input=['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>'<p><a href="'.$url.'">手順</a></p>']];
$c=C::describe('rest',$input);check($c['coverage']==='complete','Query link was not captured');
foreach(['https://target.invalid/guide/','https://target.invalid/?page_id=99'] as $target){
 $q=F::initial(material($c,$input),['user:7'=>9,'post-url:12'=>$target]);
 $expected=$target.(str_contains($target,'?')?'&':'?').'view=full#step-2';
 check(html_entity_decode($q['arguments']['content'])==='<p><a href="'.$expected.'">手順</a></p>','Query/fragment changed across permalink styles');
}
check($c['arguments']['content']===$input['body']['content'],'Original link changed');
$raw="# 手順\n\n[手順][guide]\n\n[guide]: https://fixture.invalid/?page_id=12#top\n\n```text\n[table id=999 /]\n```\n";
$input=['path'=>'admin-post.php','nonce_fields'=>['_wpnonce'],'body'=>['action'=>'ozmd_import_document'],'files'=>['ozmd_file'=>['name'=>'guide.md','base64'=>base64_encode($raw)]]];
$c=C::describe('admin',$input);check($c['coverage']==='complete','Markdown reference definition was not captured: '.json_encode($c['reasons']));
$q=F::initial(material($c,$input),['post-url:12'=>'https://target.invalid/guide/']);
check(base64_decode($q['arguments']['files']['ozmd_file']['base64'])===str_replace('https://fixture.invalid/?page_id=12','https://target.invalid/guide/',$raw),'Markdown source or literal code changed');
check(base64_decode($input['files']['ozmd_file']['base64'])===$raw,'Original Markdown changed');
$t=['name'=>'表','description'=>'','data'=>[['0','','C:\\PLC','<strong>要確認</strong>','<a href="'.$url.'">資料</a>']],'options'=>[],'visibility'=>['rows'=>[1],'columns'=>[1,1,1,1,1]]];
$input=['path'=>'admin-post.php','nonce_fields'=>['_wpnonce'],'body'=>['action'=>'tablepress_import','import'=>['source'=>'form-field','type'=>'add','form-field'=>json_encode($t)]]];
$c=C::describe('admin',$input);check($c['coverage']==='complete','Normal table decoration rejected');
$q=F::initial(material($c,$input),['post-url:12'=>'https://target.invalid/guide/']);$got=json_decode($q['arguments']['body']['import']['form-field'],true);
check(array_slice($got['data'][0],0,4)===array_slice($t['data'][0],0,4),'Structured cells changed');
check(html_entity_decode($got['data'][0][4])==='<a href="https://target.invalid/guide/?view=full#step-2">資料</a>','Cell reference not rebound');
check(rejects(fn()=>F::initial(material($c,$input),[])),'Missing cell target was guessed');
$legacy=C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Legacy']]);$legacy['schema']='owr-construction-contract-5';
check(F::initial(material($legacy,[]),['user:7'=>9])['arguments']['title']==='Legacy','Legacy contract read rejected');
check(C::SCHEMA!=='owr-construction-contract-5','Old reader must reject new contracts');
echo "PASS ordinary query links, Markdown reference definitions, decorated structured cells, missing references and legacy reading\n";

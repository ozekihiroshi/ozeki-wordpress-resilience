<?php
// Inputs are ordinary editor examples, not generated from the implementation allowlist.
require __DIR__.'/construction-media.php';
use OzekiResilience\M1\{ConstructionContract as C,ConstructionEmbeds as E,ConstructionFollow as F};
$options=[];$count=0;
$examples=[
 '<!-- wp:group {"backgroundColor":"base","layout":{"type":"constrained"}} --><div class="wp-block-group"><p>Text</p></div><!-- /wp:group -->',
 '<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>A &amp; B</td><td>12</td></tr></tbody></table></figure><!-- /wp:table -->',
 '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link" href="https://outside.invalid/">Read</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
 '<!-- wp:separator {"className":"is-style-wide"} --><hr class="wp-block-separator is-style-wide"/><!-- /wp:separator -->',
];
foreach($examples as $text){$c=C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>$text]]);check($c['coverage']==='complete','Ordinary editor pattern held: '.json_encode($c['reasons']));check($c['arguments']['content']===$text,'Original changed');$count+=2;}
foreach([12,401] as $id){
 $url='https://fixture.invalid/uploads/photo-'.$id.'-150.png';
 E::withSourceContext(['media'=>[(string)$id=>['image-url:thumbnail'=>$url]],'links'=>['https://fixture.invalid/manual/'=>['type'=>'post-url','id'=>70]]],function()use($url,$id,&$count){
  foreach(['<img class="wp-image-'.$id.'" src="'.$url.'"/><a href="https://fixture.invalid/manual/#setup">Manual</a>', '<!-- wp:image {"id":'.$id.',"url":"'.$url.'"} --><img src="'.$url.'"/><!-- /wp:image -->'] as $text){
   $c=C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>$text]]);
   check($c['coverage']==='complete','Observed baseline size/link missing: '.json_encode($c['reasons']));
   $c['endpoint']='initial-content';$m=['input'=>$c['arguments'],'input_sha256'=>C::hash($c['arguments']),'contract'=>$c,'contract_sha256'=>C::hash($c)];
   $r=F::initial($m,['user:7'=>8,'post:'.$id=>999,'image-url:thumbnail:'.$id=>'https://target.invalid/new-small.png','post-url:70'=>'https://target.invalid/new/']);
   check(str_contains($r['arguments']['content'],'https://target.invalid/new-small.png'),'Recorded size not followed');
   if(str_contains($text,'href'))check(str_contains($r['arguments']['content'],'https://target.invalid/new/#setup'),'Link fragment lost');
   $count+=2;
  }
  $text="`![sample](https://fixture.invalid/not-real.png)`\n![real](".$url.")";
  $c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture($text,['source_text'],$c,'markdown');
  check(!$c['reasons']&&count($c['spans'])===1,'Markdown code and image confused');$count++;
  foreach(["~~~\n![example](https://fixture.invalid/not-real.png)\n~~~~\n![real](".$url.")", "```\n![example](https://fixture.invalid/not-real.png)"] as $literal){
   $c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture($literal,['source_text'],$c,'markdown');
   check(!$c['reasons']&&count($c['spans'])===(str_contains($literal,'![real]')?1:0),'Fenced code interpreted as live reference');$count++;
  }
 });
}
foreach(['<!-- wp:unknown {"id":12} /-->','<!-- wp:group {"metadata":{"bindings":{}}} /-->','<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->'] as $text){check(C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>$text]])['coverage']==='incomplete','Unsafe/unknown context silently accepted');$count++;}
echo json_encode(['ordinary_source_pattern_checks'=>$count])."\n";
$c=C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>'<!-- wp:query {"query":{"postType":"post","taxQuery":{"category":[3]}}} /-->']]);
check($c['coverage']==='complete','Normal taxonomy query not recorded');$c['endpoint']='initial-content';
$m=['input'=>$c['arguments'],'input_sha256'=>C::hash($c['arguments']),'contract'=>$c,'contract_sha256'=>C::hash($c)];
$q=F::initial($m,['user:7'=>8,'category:3'=>93]);check(str_contains($q['arguments']['content'],'[93]'),'Taxonomy reference treated as post ID');
E::withSourceContext(['media'=>[],'links'=>['https://fixture.invalid/guide/'=>['type'=>'post-url','id'=>7]]],function(){
 foreach(['[Read the guide (Japanese) →]','[説明を見る →]'] as $label){$c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture($label.'(https://fixture.invalid/guide/)',['source_text'],$c,'markdown');check(!$c['reasons']&&count($c['spans'])===1,'Link label language changed classification');}
});
echo "PASS taxonomy identity and bilingual Markdown link labels\n";
foreach(['https://outside.invalid/manual/','#section'] as $url){$c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture('[Read the guide]('.$url.')',['source_text'],$c,'markdown');check(!$c['reasons']&&!$c['spans'],'External/fragment link label treated as command');}
use OzekiResilience\M1\ConstructionSourceAssessment as A;
check(A::markdownImportFilename('manual.md')&&!A::markdownImportFilename('')&&!A::markdownImportFilename('../manual.md'),'Import filename absence/invalidity hidden');
require_once __DIR__.'/../src/ConstructionInitialReferences.php';
$files=['content.json'=>json_encode(['tables'=>['posts'=>[['ID'=>58,'post_type'=>'page','post_status'=>'publish'],['ID'=>62,'post_type'=>'ozmd_document','post_status'=>'publish']],'postmeta'=>[]]]),'construction/initial-references.json'=>json_encode(['schema'=>'owr-construction-initial-references-3','media'=>[],'contents'=>['58'=>['contract'=>['coverage'=>'complete','reasons'=>[],'spans'=>[['type'=>'post','id'=>62]]]],'62'=>['contract'=>['coverage'=>'complete','reasons'=>[]]]]])];
$scope=A::inspect($files);check($scope['items']['content:62']['state']==='missing'&&$scope['items']['content:58']['state']==='missing','Missing normal import input not propagated to embedding page');
echo "PASS missing normal Markdown import input and dependent page held at capture\n";
$r=json_decode($files['construction/initial-references.json'],true);
$r['contents']['62']['contract']['registration']=['method'=>'markdown.editor'];
$files['construction/initial-references.json']=json_encode($r);
$files['markdown/62.md']="# Original\n";
$scope=A::inspect($files);
check($scope['items']['content:62']['state']==='supported'&&$scope['items']['content:58']['state']==='supported','Source-recorded editor route incorrectly requires a filename');
unset($files['markdown/62.md']);$scope=A::inspect($files);
check($scope['items']['content:62']['state']==='missing'&&$scope['items']['content:58']['state']==='missing','Editor route hid a missing original');
echo "PASS source-recorded editor route requires original, not invented filename\n";
if(!function_exists('wp_parse_url')){function wp_parse_url($url,$component=-1){return parse_url($url,$component);}}
if(!function_exists('wp_safe_remote_head')){
 function wp_safe_remote_head($url,$args){
  check($args['redirection']===0&&$args['timeout']===2,'Redirect observation unbounded');
  $GLOBALS['observed_heads'][]=$url;return $GLOBALS['head_responses'][$url]??new RuntimeException('timeout');
 }
 function wp_remote_retrieve_response_code($r){return $r['code'];}
 function wp_remote_retrieve_header($r,$h){return $r[$h]??'';}
}
$GLOBALS['observed_heads']=[];$GLOBALS['head_responses']=[
 'https://fixture.invalid/archives/3815'=>['code'=>301,'location'=>'https://fixture.invalid/column/'],
 'https://fixture.invalid/temporary'=>['code'=>302,'location'=>'https://fixture.invalid/column/'],
 'https://fixture.invalid/outside'=>['code'=>301,'location'=>'https://outside.invalid/column/'],
];
$context=['media'=>[],'links'=>['https://fixture.invalid/column/'=>['type'=>'post-url','id'=>15]],'observe_redirects'=>true];
E::withSourceContext($context,function(){
 $text='<a href="https://fixture.invalid/archives/3815#section">Column</a>';$c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture($text,['content'],$c);
 check(!$c['reasons']&&$c['spans'][0]['id']===15&&$c['spans'][0]['source_redirect']['status']===301,'Permanent source redirect not recorded');
 $c+=['schema'=>C::SCHEMA,'coverage'=>'complete','endpoint'=>'initial-content','target'=>null,'arguments'=>['content'=>$text]];
 $m=['input'=>$c['arguments'],'input_sha256'=>C::hash($c['arguments']),'contract'=>$c,'contract_sha256'=>C::hash($c)];
 $r=F::initial($m,['post-url:15'=>'https://target.invalid/new/']);check(str_contains($r['arguments']['content'],'new/#section'),'Recorded alias not followed');
 foreach(['temporary','outside','unknown','wp-admin/admin.php','unsafe?command=1'] as $path){$c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture('<a href="https://fixture.invalid/'.$path.'">Link</a>',['content'],$c);check((bool)$c['reasons'],'Unverified redirect accepted');}
});
check(count($GLOBALS['observed_heads'])===4,'Privileged/query URL was requested');
E::withSourceContext(['media'=>[],'links'=>[]],function(){$c=['spans'=>[],'references'=>[],'reasons'=>[]];E::capture('<a href="https://fixture.invalid/archives/3815">Link</a>',['content'],$c);check((bool)$c['reasons'],'Explicit offline source context used destination observations');});
echo "PASS source-only bounded permanent redirect evidence; unknown/off-site/temporary links held\n";

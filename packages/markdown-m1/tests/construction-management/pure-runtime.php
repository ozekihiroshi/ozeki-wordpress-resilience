<?php
// Read-only diagnostics in the synthetic WordPress; never edits plugin or site data.
use OzekiResilience\M1\{ReferenceState as S,PureReferenceClassifier as C,ConstructionReferenceReview as R};
$url=home_url();$image=$url.'/synthetic-image.png';
$s=new S($url,[26=>['image-url:full'=>$image]],[$url.'/manual/'=>['type'=>'post-url','id'=>8]]);
$delete=['sequence'=>20,'state'=>'registered','contract'=>['endpoint'=>'wordpress.media-delete','target'=>['type'=>'post','id'=>26]],'result'=>['response'=>['deleted'=>true]]];
$next=$s->applyOperation($delete);$out=[];
foreach(['image'=>'<!-- wp:image {"id":26,"url":"'.$image.'"} --><img src="'.$image.'" class="wp-image-26"/><!-- /wp:image -->','gallery'=>'<!-- wp:gallery {"ids":[26]} /-->','markdown'=>'![image]('.$image.')','relative-link'=>'[manual](/manual/#part)'] as $name=>$text){
 $format=in_array($name,['markdown','relative-link'],true)?'markdown':'html';
 $a=C::classify($text,['content'],$s,$format);$after=C::classify($text,['content'],$next,$format);$again=C::classify($text,['content'],$s,$format);
 if($a!==$again||$a['reasons']||$after['reasons'])throw new RuntimeException('Timeline classification failed: '.$name);
 $out[$name]=['stable_before'=>true,'before'=>$a,'after'=>$after];
}
$good='<!-- wp:html --><p>Hello</p><!-- /wp:html -->';$bad='<!-- wp:html --><script>alert(1)</script><!-- /wp:html -->';
$out['real_wordpress_html']=['ordinary_reasons'=>C::classify($good,['content'],$s)['reasons'],'script_reasons'=>C::classify($bad,['content'],$s)['reasons']];
if($out['real_wordpress_html']['ordinary_reasons']||!$out['real_wordpress_html']['script_reasons'])throw new RuntimeException('Unexpected WordPress HTML policy');
$calls=[];$lookup=static function($kind,$key)use(&$calls){$calls[]=[$kind,$key];return $kind==='link'?['type'=>'post-url','id'=>88]:null;};
$text='<a href="'.$url.'/observed/">Observed</a>';
$observed=C::classify($text,['content'],$s,'html',$lookup);
$recorded=C::classify($text,['content'],$s->withLinks($s->links+[$url.'/observed/'=>['type'=>'post-url','id'=>88]]));
if($observed!==$recorded||count($calls)!==1)throw new RuntimeException('Explicit observation/fact boundary differs');
$out['explicit_observation_equals_recorded_facts']=true;
$queries=0;$http=0;
$query=static function($sql)use(&$queries){$queries++;return $sql;};
$request=static function($pre)use(&$http){$http++;return $pre;};
add_filter('query',$query);add_filter('pre_http_request',$request);
try{$repeat=C::classify($text,['content'],$s->withLinks($s->links+[$url.'/observed/'=>['type'=>'post-url','id'=>88]]));}
finally{remove_filter('query',$query);remove_filter('pre_http_request',$request);}
if($queries||$http||$repeat!==$recorded)throw new RuntimeException('Fact-only evaluation observed live state');
$out['recorded_facts_no_db_or_http']=true;
foreach(['attempting','rejected','failed'] as $status){$failed=$delete;$failed['state']=$status;if($s->applyOperation($failed)!==$s)throw new RuntimeException('Unconfirmed operation changed state');}
$out['unconfirmed_operations_leave_state_unchanged']=true;
$custom='<!-- wp:html --><owr-diagnostic>Hello</owr-diagnostic><!-- /wp:html -->';
$before=C::classify($custom,['content'],$s)['reasons'];
$allow=static function($tags,$context){if($context==='post')$tags['owr-diagnostic']=[];return $tags;};
add_filter('wp_kses_allowed_html',$allow,10,2);
try{$during=C::classify($custom,['content'],$s)['reasons'];}finally{remove_filter('wp_kses_allowed_html',$allow,10);}
$after=C::classify($custom,['content'],$s)['reasons'];
if(!$before||$during||$before!==$after)throw new RuntimeException('HTML policy boundary diagnostic differs');
$out['wordpress_html_policy_is_explicit_dependency']=['before'=>$before,'allowed'=>$during,'restored'=>$after];
// Current observations must not be replayed as if they were an old baseline.
$historical=['state'=>'registered','contract'=>['endpoint'=>'wordpress.media-upload'],'result'=>['response'=>['id'=>26],'reference_values'=>['image-url:full'=>$url.'/previous.png']]];
[$current]=OzekiResilience\M1\ConstructionEmbeds::buildEvaluationContext(['source_url'=>$url,'media'=>[26=>['image-url:full'=>$url.'/current.png']],'recorded_operations'=>[$historical]]);
if(!$current->findImageByUrl($url.'/current.png')||$current->findImageByUrl($url.'/previous.png'))throw new RuntimeException('Current observation overwritten by history');
$out['current_observation_not_overwritten_by_history']=true;
$out['scope']='Read-only real-WordPress classifier diagnostics; temporal state, standard HTML policy and explicit observation. No new content or original records were edited.';
echo wp_json_encode($out);

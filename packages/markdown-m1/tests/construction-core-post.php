<?php
define('ABSPATH','/');require __DIR__.'/../src/ConstructionCorePost.php';
use OzekiResilience\M1\ConstructionCorePost as P;
function get_post($id){return $GLOBALS['post'];}
function current_user_can($cap,$id){return $GLOBALS['allowed'];}
function wp_slash($v){return $v;}
function wp_update_post($a,$error){$GLOBALS['writes'][]=$a;return $a['ID'];}
function is_wp_error($v){return false;}
function check($v){if(!$v)throw new RuntimeException('Core registration assertion failed');}
$GLOBALS['post']=(object)['post_type'=>'post','post_status'=>'draft'];$GLOBALS['allowed']=true;$GLOBALS['writes']=[];
$input=['content'=>'<p>Technical C:\\manual</p>','date'=>'2026-11-28T12:00:00','date_gmt'=>'2026-11-28T12:00:00','status'=>'publish'];
check(P::register(23,'post',$input)===23);$saved=$GLOBALS['writes'][0];
check($saved['post_date']==='2026-11-28 12:00:00'&&$saved['post_date_gmt']==='2026-11-28 12:00:00'&&$saved['post_content']===$input['content']);
check($saved['edit_date']===true);
foreach(['unknown','published','unauthorized','wrong-type'] as $case){
 $GLOBALS['post']->post_status=$case==='published'?'publish':'draft';$GLOBALS['allowed']=$case!=='unauthorized';$bad=$input;if($case==='unknown')$bad['meta_input']=['unsafe'=>'value'];
 try{P::register(23,$case==='wrong-type'?'plugin_type':'post',$bad);throw new LogicException('Unexpected acceptance');}catch(RuntimeException $e){}
}
check(count($GLOBALS['writes'])===1);echo "PASS preserved core date inputs; unknown fields, published owner and unauthorized calls denied\n";

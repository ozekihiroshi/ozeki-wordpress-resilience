<?php
require __DIR__.'/construction-input-boundary.php';
use OzekiResilience\M1\{ConstructionInput as I,AdminControl as A};
check(class_exists(A::class,false),'ConstructionCapture must load its AdminControl dependency');
if(!function_exists('sanitize_text_field')){function sanitize_text_field($v){return trim(preg_replace('/[\r\n\t ]+/',' ',preg_replace('/%[a-f0-9]{2}/i','',strip_tags($v))));}}
check(I::tableId(str_repeat('A',100).'_-9')===str_repeat('A',100).'_-9','Valid long TablePress ID lost');
foreach(['','0','a.b','a%41','<b>a</b>',"a'",'a b',[]] as $id)check(rejects(fn()=>I::tableId($id)),'Invalid table ID accepted');
$json=json_encode($ref,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
check(A::commitReference($json)===$ref,'Pretty JSON changed reference');
foreach(['<b>'.$json.'</b>',str_replace('v+','v%41+',$json),str_replace('v+','v  +',$json),str_repeat(' ',4097),'{"key":[]}'] as $bad)check(rejects(fn()=>A::commitReference($bad)),'Malformed JSON normalized into reference');
$material=['action'=>'editpost','post_ID'=>'77','post_name'=>'%e6%97%a5','post_title'=>"Title & \\ <x>",'post_password'=>' a \\ b ','content'=>$raw,'ozmd_source'=>$raw];
$slash=static function($v)use(&$slash){return is_array($v)?array_map($slash,$v):(is_string($v)?addslashes($v):$v);};
$_POST=$slash($material+['unexpected_secret'=>new stdClass()]);
[$controls,$selected]=I::intent('editpost',[]);
check(!isset($selected['unexpected_secret']) && $controls===['action'=>'editpost','post_ID'=>'77'],'Raw asset reached controls');
check(I::body($material+['unexpected_secret'=>new stdClass()],'editpost',[])===$material,'Selected raw assets changed or unselected secret inspected');
$member=['action'=>'createuser','department'=>"Line1\nLine2 \\ %20"];
check(I::body($member,'createuser',['department'=>['type'=>'textarea']])===$member,'Member textarea changed');
$seen=[];function acf_get_field($key){$GLOBALS['seen'][]=$key;return ['key'=>$key,'name'=>'review_caption','type'=>'text'];}
$_POST=['action'=>'editpost','acf'=>['<b>field_bad</b>'=>'value']];
check(rejects(fn()=>I::intent('editpost',[])),'Malformed ACF key accepted');
check($seen===[],'Malformed ACF key reached owner lookup');
$acf=['action'=>'editpost','acf'=>['field_review037'=>['text'=>$raw,'items'=>['%20',"a\nb"]]]];
check(I::body($acf,'editpost',[])===$acf&&$seen===['field_review037'],'Valid ACF structure changed');
$table=['action'=>'tablepress_save_table','tablepress'=>['id'=>'Table_9','name'=>"Table & \\ value",'description'=>"Line1\nLine2",'data'=>'[["<strong>A</strong>","%20"]]']];
check(I::body($table,'tablepress_save_table',[])===$table,'TablePress original values changed');
$options=[];recording_fixture();$_SERVER['SCRIPT_NAME']='/wp-admin/admin-ajax.php';$_POST=['action'=>'tablepress_save_table','tablepress'=>['id'=>'invalid%41']];
$observer=new OzekiResilience\M1\ConstructionCapture();
$guard=(new ReflectionMethod($observer,'guarded'))->invoke($observer,'adminBefore');
$guard('edit-invalid%41',1);
$gap=get_option(OzekiResilience\M1\ConstructionJournal::key().'_gap');
check($gap&&$gap['reason']==='recording_failed','Rejected capture did not retain failure');
check(OzekiResilience\M1\ConstructionOperations::read()['entries']===[],'Rejected capture registered');
$_SERVER['SCRIPT_NAME']='/wp-admin/admin-post.php';$_POST=['action'=>'ozmd_import_document'];
$guard('ozmd_import_document',1);
check(count(OzekiResilience\M1\ConstructionOperations::read()['entries'])===1&&get_option(OzekiResilience\M1\ConstructionJournal::key().'_gap')===$gap,'Prior failure blocked next capture or erased diagnostic');
echo "PASS review 037 reference JSON, TablePress ID contract, selected original inputs, member textarea, ACF lookup boundary\n";

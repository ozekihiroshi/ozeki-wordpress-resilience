<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\{ConstructionCapture as Capture,ConstructionOperations as O,ConstructionJournal as J,ConstructionTransfer as T};
function wp_unslash($v){return is_array($v)?array_map('wp_unslash',$v):(is_string($v)?stripslashes($v):$v);}
function admin_url($path=''){return 'https://fixture.invalid/wp-admin/'.$path;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function sanitize_email($v){return filter_var($v,FILTER_SANITIZE_EMAIL);}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function sanitize_url($v){return filter_var($v,FILTER_SANITIZE_URL);}
function sanitize_key($v){return strtolower(preg_replace('/[^a-zA-Z0-9_-]/','',$v));}
function sanitize_file_name($v){return preg_replace('/[^a-zA-Z0-9_.-]/','',$v);}
function sanitize_text_field($v){return trim(preg_replace('/[\r\n\t ]+/',' ',preg_replace('/%[a-f0-9]{2}/i','',strip_tags($v))));}
function wp_verify_nonce($v,$action){return $v==='valid'&&in_array($action,['ozmd_save_markdown_source','post'],true);}
$options=[];recording_fixture();$_SERVER=['REQUEST_METHOD'=>'POST','SCRIPT_NAME'=>'/wp-admin/admin-post.php'];
$_POST=['action'=>'ozmd_import_document','unexpected_secret'=>'must-not-persist'];$_GET=['page'=>'other','extra'=>'must-not-persist'];$_FILES=[];
$c=new Capture();$c->adminBefore();
check(O::read()['entries']===[],'Unauthenticated request persisted');
$c->adminBefore('ozmd_import_document',false);
check(O::read()['entries']===[],'Failed owner nonce persisted');
$c->adminBefore('unrelated-valid-action',1);
check(O::read()['entries']===[],'Unrelated valid nonce authorized capture');
$c->adminBefore('ozmd_import_document',1);
$e=O::read()['entries'][0];
check($e['input']['body']===['action'=>'ozmd_import_document']&&!isset($e['input']['query'])&&!isset($e['input']['files']),'Undeclared request values persisted');
$c->shutdown();check(O::read()['entries'][0]['state']==='attempting','No owner result claimed success');
foreach([
 ['key'=>'unrelated','version'=>'v','sha256'=>str_repeat('a',64)],
 ['key'=>'construction-experiment/'.str_repeat('a',64).'/commits/'.str_repeat('b',64).'.json','version'=>'','sha256'=>str_repeat('c',64)],
] as $ref)check(rejects(fn()=>T::reference($ref)),'Malformed commit accepted');
$ref=['key'=>'construction-experiment/'.str_repeat('a',64).'/commits/'.str_repeat('b',64).'.json','version'=>'v+/_=-.1','sha256'=>str_repeat('c',64)];
check(T::reference($ref)===$ref,'Valid commit changed');
check(rejects(fn()=>T::reference($ref+['extra'=>'must-not-persist'])),'Extra commit fields accepted');
check(rejects(fn()=>T::reference(['key'=>[],'version'=>'v','sha256'=>str_repeat('c',64)])),'Array key accepted');
$raw="## Raw\n<script>literal()</script> [download id=4] \\path & value";
$selected=OzekiResilience\M1\ConstructionInput::rest(['content'=>$raw,'password'=>'content-password','extra_secret'=>'not-an-asset'],'/wp/v2/pages/9');
check($selected===['content'=>$raw,'password'=>'content-password'],'Original or content access password changed');
check(OzekiResilience\M1\ConstructionInput::rest(['name'=>'Category','parent'=>4,'secret'=>'omit'],'/wp/v2/categories')===['name'=>'Category','parent'=>4],'Category input lost');
check(rejects(fn()=>OzekiResilience\M1\ConstructionInput::select(['content'=>"bad\0text"],['content'])),'NUL accepted');
check(rejects(fn()=>OzekiResilience\M1\ConstructionInput::select(['content'=>new stdClass()],['content'])),'Object accepted');
$_POST=['action'=>'editpost','pass1'=>'secret','user_pass'=>'hash','_wpnonce'=>'nonce','post_password'=>'page-access','content'=>'Unchanged'];
[$controls,$selected]=OzekiResilience\M1\ConstructionInput::intent('editpost',[]);
check($controls===['action'=>'editpost'] && !array_intersect(['pass1','user_pass','_wpnonce'],array_keys($selected)) && isset($selected['post_password'],$selected['content']),'Credential/content access distinction lost');
$member=OzekiResilience\M1\ConstructionInput::body(['action'=>'createuser','email'=>'member@example.test','pass1'=>'private','custom_pass'=>'private','department'=>'Power'],'createuser',['pass1'=>['type'=>'text'],'custom_pass'=>['type'=>'password'],'department'=>['type'=>'text']]);
check($member===['action'=>'createuser','email'=>'member@example.test','department'=>'Power'],'Member password recorded or ordinary field lost');
$options=[];recording_fixture();$_SERVER['SCRIPT_NAME']='/wp-admin/post.php';$_POST=['action'=>'editpost','post_ID'=>77,'ozmd_source'=>$raw,'ozmd_source_nonce'=>'invalid'];
(new Capture())->adminBefore('update-post_77',1);check(O::read()['entries']===[],'Core nonce authorized invalid metabox nonce');
$_POST=['action'=>'editpost','post_ID'=>[]];(new Capture())->adminBefore('update-post_77',1);check(O::read()['entries']===[],'Malformed route captured');
// The owner computes its nonce from the unslashed table ID, before capture.
class TablePress {public static function nonce($action,$id=null){return $action.'-'.$id;}}
$options=[];recording_fixture();$_SERVER['SCRIPT_NAME']='/wp-admin/admin-ajax.php';$_GET=[];$_FILES=[];
$_POST=['action'=>'tablepress_save_table','tablepress'=>['id'=>'Table_9-abc','name'=>'Submitted table','data'=>'[["cell"]]']];
(new Capture())->adminBefore('edit-Table_9-abc',1);
$rows=O::read()['entries'];check(count($rows)===1&&$rows[0]['input']['body']['tablepress']['id']==='Table_9-abc','TablePress owner nonce and stored input disagree');
check($rows[0]['input']['body']['tablepress']===['id'=>'Table_9-abc'],'Table content persisted at start');
echo "PASS owner/metabox nonce boundary, minimal input, raw source/access password, category input, malformed input, unknown outcome, exact commit reference\n";

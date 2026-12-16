<?php
declare(strict_types=1);
// Offline reproducer. The owner callbacks below are fixtures, not evidence of live WP behavior.
require __DIR__.'/construction-input-boundary.php';
use OzekiResilience\M1\{ConstructionCapture as Capture,ConstructionOperations as Ops};

function acf_get_field($key) { return ['key'=>$key,'type'=>'text','name'=>'caption']; }
function prop(Capture $c,string $key, mixed ...$value) {
    $p=new ReflectionProperty($c,$key);
    if ($value) $p->setValue($c,$value[0]);
    return $p->getValue($c);
}
function editFixture(array $extra,string $type='page'): Capture {
    global $options;
    $options=[]; recording_fixture();
    $_SERVER=['REQUEST_METHOD'=>'POST','SCRIPT_NAME'=>'/wp-admin/post.php'];
    $_GET=$_FILES=[];
    $_POST=['action'=>'editpost','post_ID'=>'77','post_title'=>'edited','content'=>'new body']+$extra;
    $c=new Capture();
    $c->adminBefore('update-post_77',1);
    check(count(Ops::read()['entries'])===1,'Fixture failed to start');
    $post=(object)['ID'=>77,'post_type'=>$type,'post_status'=>'publish'];
    prop($c,'savedPosts',[77=>$post]);
    (new ReflectionMethod($c,'postInput'))->invoke($c,['post_type'=>$type,'post_title'=>'edited','post_content'=>'new body'],77);
    (new ReflectionMethod($c,'effect'))->invoke($c,'post',['id'=>77]);
    prop($c,'redirect',true);
    return $c;
}
function get_metadata_raw($type,$id,$key,$single) {return $GLOBALS['old'][$key]??null;}
function get_post_type($id) {return 'page';}
function deleted(Capture $c,string $key): void {
    foreach ([false,true] as $done)
        (new ReflectionMethod($c,'observeMeta'))->invoke($c,'post',77,$key,'','delete',$done);
}
$acf=['acf'=>['field_caption'=>'sentinel-acf'],'_acf_nonce'=>'valid'];
// Only field names and typed controls may enter request-local intent.
foreach ([
    ['editpost',['action'=>'editpost','post_ID'=>'77','ozmd_source'=>'sentinel','acf'=>['field_caption'=>'sentinel'],'post_password'=>'sentinel']],
    ['update',['action'=>'update','user_id'=>'77','email'=>'sentinel','description'=>'sentinel','company'=>'sentinel']],
    ['tablepress_save_table',['action'=>'tablepress_save_table','tablepress'=>['id'=>'T1','data'=>'sentinel']]],
    ['tablepress_import',['action'=>'tablepress_import','import'=>['form-field'=>'sentinel']]],
    ['add_field',['wpmem_admin_a'=>'add_field','add_option'=>'company','add_name'=>'sentinel']],
    ['update_settings',['wpmem_admin_a'=>'update_settings','wpmem_autoex_page_text'=>'sentinel']],
] as [$operation,$post]) {
    $_POST=$post+['private_unlisted'=>'sentinel'];
    $intent=OzekiResilience\M1\ConstructionInput::intent($operation,['company'=>['type'=>'text']]);
    check(!str_contains(json_encode($intent),'sentinel') && !isset($intent[1]['private_unlisted']),'Intent copied raw values');
}
$_POST=['action'=>'editpost','post_ID'=>'77','acf'=>['bad key'=>1]];
try { OzekiResilience\M1\ConstructionInput::intent('editpost',[]); throw new LogicException('Invalid key accepted'); }
catch (RuntimeException $e) { check($e->getMessage()==='Invalid ACF field key','Unexpected field error'); }
// Positive controls ensure the fixture can actually finalize both kinds of edit.
foreach (['page','ozmd_document'] as $type) {
    $c=editFixture($type==='page'?$acf:['ozmd_source'=>'changed','ozmd_source_nonce'=>'valid'],$type);
    foreach ([false,true] as $done) {
        if ($type==='page') {
            (new ReflectionMethod($c,'observeMeta'))->invoke($c,'post',77,'caption','accepted','update',$done);
        } else {
            (new ReflectionMethod($c,'observeMeta'))->invoke($c,'post',77,'_ozmd_source','changed','update',$done);
        }
    }
    $c->shutdown();
    $entry=Ops::read()['entries'][0];
    $material=$entry['input']['body'];
    check($entry['state']==='registered' && $material['content']==='new body' && $material['post_title']==='edited','Broken positive control');
    check($type==='page'?$material['acf']['field_caption']==='accepted':$material['ozmd_source']==='changed','Owner value missing');
    echo "PASS changed $type\n";
}
$c=editFixture($acf);
check(!str_contains(json_encode(Ops::read()),'sentinel-acf'),'Unexpected raw ACF in start journal');
$pending=prop($c,'pendingInput');
$results=['M1'=>!str_contains(json_encode($pending),'sentinel-acf') && !str_contains(json_encode($pending),'new body')];
foreach (['M2-same','M2-delete','M3'] as $case) {
    $c=$case==='M3'?editFixture(['ozmd_source'=>'unchanged','ozmd_source_nonce'=>'valid'],'ozmd_document'):editFixture($acf);
    if ($case==='M2-delete') deleted($c,'caption');
    else {
        $key=$case==='M3'?'_ozmd_source':'caption';
        $value=$case==='M3'?'unchanged':'sentinel-acf';
        $old=[$key=>[$value]];
        check($c->beforeMeta(null,77,$key,$value,'')===null,'Owner filter was changed');
        $old=[$key=>['later unrelated value']];
    }
    try {
        $c->shutdown();
        $entry=Ops::read()['entries'][0];
        echo "$case ".$entry['state']."\n";
        $results[$case]=$entry['state']==='registered' && ($entry['input']['body']['post_title']??null)==='edited'
            && ($entry['input']['body']['content']??null)==='new body'
            && !isset($entry['input']['body']['ozmd_source'])
            && ($case==='M2-delete'?($entry['input']['body']['acf']['field_caption']??null)==='':!isset($entry['input']['body']['acf']));
    } catch (RuntimeException $e) {
        if ($e->getMessage()!=='No confirmed ACF value') throw $e;
        echo "$case ".$e->getMessage()."\n";
        $results[$case]=false;
    }
}
// Isolate the material builder after authorization. The same observed deletion
// must not yield different material solely because of the original control.
// No evidence and another object's notification are not proof of equality.
$c=editFixture($acf);
$old=['caption'=>['sentinel-acf']];
$c->beforeMeta(null,78,'caption','sentinel-acf','');
try { $c->shutdown(); throw new LogicException('Missing evidence accepted'); }
catch (RuntimeException $e) { check($e->getMessage()==='No confirmed ACF value','Unexpected error'); }
$wpmem=(object)['block'=>['page'=>1]];
$observed=[];
foreach (['0','1'] as $control) {
    $c=editFixture([]);
    prop($c,'selected',prop($c,'selected')+['wpmem_block'=>true]);
    $input=prop($c,'pendingInput');
    $input['body']['wpmem_block']=$control;
    prop($c,'pendingInput',$input);
    deleted($c,'_wpmem_block');
    $body=(new ReflectionMethod($c,'acceptedPost'))->invoke($c,77)['body'];
    $observed[]=$body['wpmem_block']??null;
}
echo 'M4 deletion controls '.json_encode($observed)."\n";
$results['M4']=$observed===['1','1'];
// Same-value proof must belong to one user and one field at the owner decision.
foreach ([[77,['Ada'],'Ada','unchanged'],[78,['Ada'],'Ada','unknown'],[77,['Other'],'Ada','unknown'],[77,['Ada','Ada'],'Ada','unknown']] as [$uid,$oldValues,$candidate,$expected]) {
    $c=new Capture();
    prop($c,'active',1);prop($c,'kind','admin');
    prop($c,'pendingInput',['body'=>['action'=>'update','user_id'=>'77']]);
    prop($c,'selected',['nickname'=>true]);
    $GLOBALS['old']=['nickname'=>$oldValues];
    check($c->beforeUserMeta(null,$uid,'nickname',$candidate,'')===null,'Changed owner filter');
    $state=(new ReflectionMethod($c,'outcome'))->invoke($c,"user:$uid:nickname");
    check($state===$expected,'Unproven member equality');
}
foreach ($results as $case=>$ok) echo ($ok?'PASS ':'FAIL ').$case."\n";
exit(in_array(false,$results,true)?1:0);

<?php
require __DIR__.'/review-037-boundary.php';
use OzekiResilience\M1\{ConstructionCapture as Capture,ConstructionOperations as Ops,ConstructionInput as Input};
// The owner hook's outcomes, not a successful HTTP status, finalize an import.
foreach(['complete','partial','duplicate','malformed'] as $case){
    $options=[];recording_fixture();$capture=new Capture();
    $groups=[['key'=>'group_a'],['key'=>$case==='duplicate'?'group_a':'group_b']];
    if($case==='malformed')$groups=[null];
    $n=Ops::begin('admin',['path'=>'edit.php','query'=>['page'=>'acf-tools'],'body'=>['import_type'=>'json'],'files'=>['acf_import_file'=>['name'=>'groups.json','base64'=>base64_encode(json_encode($groups))]]]);
    (new ReflectionProperty($capture,'active'))->setValue($capture,$n);
    (new ReflectionProperty($capture,'kind'))->setValue($capture,'admin');
    $capture->acfImported(['ID'=>11,'key'=>'group_a']);
    if($case==='complete')$capture->acfImported(['ID'=>12,'key'=>'group_b']);
    $capture->shutdown();
    if ($case==='accepted') check(Ops::read()['entries'][0]['input']['body']['title']==='Owner accepted','Request title persisted instead of accepted title');
    check(Ops::read()['entries'][0]['state']===($case==='complete'?'registered':'attempting'),'Incorrect multi-group completion: '.$case);
}
// Record only declared inputs; preserve legitimate original-field values.
$raw=" A & B \\ %20\nSecond line ";
foreach([
    ['post.php','',['action'=>'editpost','post_ID'=>'9','post_name'=>'%e6%97%a5','post_title'=>$raw,'post_password'=>$raw,'post_status'=>'private']],
    ['user-edit.php','',['action'=>'update','user_id'=>'9','email'=>'USER@example.test','url'=>'https://example.test/a?b=1&c=2','description'=>$raw,'display_name'=>$raw]],
    ['options-general.php','wpmem-settings',['wpmem_admin_a'=>'add_field','add_type'=>'textarea','add_name'=>$raw,'add_rows'=>'0','add_cols'=>'80','add_pattern'=>'[A-Z]+','add_terms_check_href'=>'https://example.test/?a=1&b=2']],
] as [$path,$page,$input]){
    check(Input::body($input+['secret'=>'exclude'],Input::operation($path,$page,$input['action']??null,$input['wpmem_admin_a']??null,null),[])===$input,'Declared field material altered');
}
// REST owner failure after no writes vs after observed writes remain distinct.
function get_post($id){return (object)['ID'=>$id,'post_type'=>'page','post_title'=>'Later unrelated title'];}
class FollowupResponse {function __construct(private $status,private $data=[]){}function get_status(){return $this->status;}function get_data(){return $this->data;}}
function rest_ensure_response($r){return $r;}
foreach(['rejected','partial','accepted'] as $case){
    $options=[];recording_fixture();$capture=new Capture();
    $request=new class extends FixtureJsonRequest {function get_method(){return 'POST';}function get_route(){return '/wp/v2/pages/9';}function get_json_params(){return ['title'=>'Original'];}};
    $capture->restBefore(null,null,$request);
    if($case==='partial')(new ReflectionMethod($capture,'effect'))->invoke($capture,'post',['id'=>9]);
    if ($case==='accepted') (new ReflectionMethod($capture,'postInput'))->invoke($capture,['post_type'=>'page','post_title'=>'Owner accepted'],9);
    if ($case==='accepted') (new ReflectionProperty($capture,'savedPosts'))->setValue($capture,[9=>get_post(9)]);
    $response=new FollowupResponse($case==='accepted'?200:400,['id'=>9]);
    check($capture->restAfter($response,null,$request)===$response,'Observer altered normal response');
    if ($case==='accepted') check(Ops::read()['entries'][0]['input']['body']['title']==='Owner accepted','Request title persisted instead of accepted title');
    check(Ops::read()['entries'][0]['state']===match($case){'rejected'=>'rejected','partial'=>'attempting','accepted'=>'registered'},'Owner outcome misclassified');
}
echo "PASS multi-group import completion, exact declared fields, REST rejection/partial write/success\n";

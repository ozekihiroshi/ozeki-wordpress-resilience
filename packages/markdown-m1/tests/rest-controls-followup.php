<?php
require __DIR__.'/capture-completion-followup.php';
use OzekiResilience\M1\{ConstructionInput as Input,ConstructionOperations as Ops,ConstructionCapture as Capture};
$options=[];
recording_fixture();
$capture=new Capture();
$dispatch=(new ReflectionMethod($capture,'guarded'))->invoke($capture,'restDispatch');
$request=new class {
    public array $body=['mail'=>['use_html'=>['bad']]];
    function get_method(){return 'POST';}
    function get_route(){return '/contact-form-7/v1/contact-forms';}
    function get_params(){return $this->body;}
    function get_param($key){return $this->body[$key]??null;}
};
check($dispatch(null,$request,null,[])===null,'Recording failure blocked owner');
check(Ops::read()['entries']===[],'Invalid mail switch journaled');
check(in_array('incomplete',$options,true),'Recording failure not notified');
$request->body=['mail'=>['use_html'=>'false','exclude_blank'=>false,'active'=>1,'body'=>"A %20\nB"],'context'=>'save'];
$dispatch(null,$request,null,[]);
check(!isset(Ops::read()['entries'][0]['input']['body']['mail']),'CF7 material persisted before save');
(new ReflectionMethod($capture,'effect'))->invoke($capture,'post',['id'=>41,'post_type'=>'wpcf7_contact_form']);
$accepted=['use_html'=>true,'exclude_blank'=>false,'active'=>true,'body'=>"Accepted %20\nB"];
$form=new class($accepted) {
    public int $key=0;
    function __construct(private array $mail){}
    function get_properties(){return ['mail'=>$this->mail];}
    function id(){return $this->key;}
    function hash(){return 'abc1234';}
};
$capture->formBefore($form,[],'save');
$form->key=41;
$capture->formAfter($form);
$capture->restAfter(new FollowupResponse(200,['id'=>41,'properties'=>['mail'=>['body'=>'Unrelated response']]]),null,$request);
$entries=Ops::read()['entries'];
check(count($entries)===1 && $entries[0]['state']==='registered' && $entries[0]['input']['body']===['mail'=>$accepted,'context'=>'save'],'Next normal entry or original CF7 values lost');
echo "PASS rejected CF7 structure, persistent notice, successful following entry and owner-accepted values\n";
$_SERVER=['REQUEST_METHOD'=>'POST','SCRIPT_NAME'=>'/wp-admin/options-general.php'];
$_POST=['wpmem_admin_a'=>'update_settings','wpmem_settings_moderate'=>'1'];
foreach (['WPMEM-SETTINGS','wpmem-settings!',['wpmem-settings'],'wpmem-settings'] as $page) {
    $options=[];recording_fixture();
    $_GET=['page'=>$page];
    (new Capture())->adminBefore('wpmem-update-settings',1);
    check(count(Ops::read()['entries'])===($page==='wpmem-settings'?1:0),'Preparation of screen key changed the route');
}
$keys=['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready'];
foreach ([null,['1'],'<b>1</b>',' 1','1'] as $flag) {
    $_POST=array_fill_keys($keys,'1');
    if ($flag===null) unset($_POST['private_gate']); else $_POST['private_gate']=$flag;
    $checks=[];
    foreach ($keys as $key) $checks[$key]=OzekiResilience\M1\AdminControl::read($key);
    check(rejects(fn()=>OzekiResilience\M1\ConstructionPreparation::confirm($checks))===($flag!=='1'),'Unexpected operator confirmation result');
}
echo "PASS literal screen selection and five preparation checks\n";

// Inactive excerpt lengths are empty in the native editor, even though
// WP-Members saves an empty length as zero. Enabled zero is a distinct case.
foreach ([0,1] as $enabled) {
    $settings=['user_pages'=>['profile'=>12,'login'=>15,'register'=>'']];
    foreach (['post','page'] as $type) {
        foreach (['block','show_login','show_reg'] as $key) $settings[$key][$type]=1;
        $settings['autoex'][$type]=['enabled'=>$enabled,'length'=>0,'text'=>''];
    }
    $options=[];recording_fixture();
    $_GET=['page'=>'wpmem-settings'];
    $_SERVER=['REQUEST_METHOD'=>'POST','SCRIPT_NAME'=>'/wp-admin/options-general.php'];
    $_POST=['wpmem_admin_a'=>'update_settings','wpmem_autoex_post_len'=>'','wpmem_settings_logpage'=>'11'];
    $capture=new Capture();
    $capture->adminBefore('wpmem-update-settings',1);
    check(Ops::read()['entries'][0]['input']['body']===['wpmem_admin_a'=>'update_settings'],'Early settings material');
    $options['wpmembers_settings']=$settings;
    $capture->optionBefore($settings,'wpmembers_settings',[]);
    $capture->optionDone('wpmembers_settings',$settings);
    $capture->shutdown();
    $saved=Ops::read()['entries'][0]['input']['body'];
    check($saved['wpmem_settings_logpage']==='15' && $saved['wpmem_autoex_post_len']===($enabled?'0':''),'Incorrect accepted member settings');
}

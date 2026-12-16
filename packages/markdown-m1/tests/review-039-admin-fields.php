<?php
require __DIR__.'/review-037-boundary.php';
use OzekiResilience\M1\ConstructionInput as Input;
function sanitize_user($input,$strict){return preg_replace('/[^A-Za-z0-9_.@ -]/','',$input);}

// Independent inventory: adding a production field requires an explicit example.
$post=['action'=>'editpost','post_ID'=>'9','post_type'=>'post','post_title'=>$raw,'post_name'=>'%e6%97%a5','post_status'=>'private','post_password'=>'','post_author_override'=>'2','post_parent'=>'0','content'=>$raw,'post_content'=>$raw,'excerpt'=>$raw,'comment_status'=>'open','ping_status'=>'closed','user_ID'=>'3','original_post_status'=>'draft','edit_date'=>'true','aa'=>'2026','mm'=>'04','jj'=>'09','hh'=>'00','mn'=>'03','ss'=>'00','ozmd_source'=>$raw,'acf'=>['field_review037'=>['content'=>$raw]],'_acf_screen'=>'post','_acf_post_id'=>'9','wpmem_block'=>'1'];
$user=['action'=>'createuser','from'=>'profile','checkuser_id'=>'1','admin_color'=>'fresh','admin_bar_front'=>'true','locale'=>'','user_login'=>'User_1','role'=>'subscriber','first_name'=>$raw,'last_name'=>$raw,'nickname'=>$raw,'display_name'=>$raw,'email'=>'U@example.test','url'=>'https://example.test/?a=1&b=2','description'=>$raw,'user_id'=>'9','pw_weak'=>'on'];
$field=['wpmem_admin_a'=>'edit_field','add_name'=>$raw,'add_option'=>'Field_9','add_type'=>'number','add_placeholder'=>$raw,'add_pattern'=>'[0-9]+','add_title'=>$raw,'add_timestamp_display'=>'Y-m-d','add_min'=>'-3','add_max'=>'','add_rows'=>'0','add_cols'=>'80','add_file_value'=>$raw,'add_checkbox_label'=>$raw,'add_checked_value'=>$raw,'add_delimiter_value'=>'|','add_dropdown_value'=>$raw,'add_radio_value'=>$raw,'add_hidden_value'=>$raw,'add_terms_check_href'=>'','add_order_id'=>'1','add_display'=>'on','add_required'=>'1','add_profile'=>'1','add_checked_default'=>'','field_arr'=>'Field_9'];
foreach([[Input::POST,$post],[Input::USER,$user],[Input::FIELD,$field]] as [$allowed,$sample]) {
    check(!array_diff($allowed,array_keys($sample))&&!array_diff(array_keys($sample),$allowed),'Field inventory drift');
}
$settings=['wpmem_admin_a'=>'update_settings'];
foreach(['post','page'] as $type){
    foreach(['block','show_login','show_reg'] as $control)$settings["wpmem_{$control}_{$type}"]='1';
    foreach([''=>'1','_len'=>'0','_text'=>$raw] as $suffix=>$value)$settings["wpmem_autoex_{$type}{$suffix}"]=$value;
}
foreach(['captcha','logpage','logurl','regpage','regurl','mspage','msurl','cssurl','moderate','act_link','products'] as $key)$settings['wpmem_settings_'.$key]=str_ends_with($key,'url')?'':(str_ends_with($key,'page')?'use_custom':'1');
$types=[];$custom=[];
foreach(['text','textarea','number','email','url','select','radio','checkbox'] as $type){
    $types['member_'.$type]=['type'=>$type];
    $custom['member_'.$type]=match($type){'number'=>'-0.50','email'=>'U@example.test','url'=>'https://example.test/',default=>$raw};
}
$table=['id'=>'Table_1','name'=>$raw,'description'=>$raw,'data'=>json_encode([[$raw]]),'options'=>'{}','visibility'=>'{"rows":[1],"columns":[1]}','number'=>['rows'=>'1','columns'=>'1']];
$import=['source'=>'form-field','type'=>'add','format'=>'json','table_id'=>'','file-upload'=>'','url'=>'','server'=>'','form-field'=>$raw];
foreach (Input::NESTED as $group=>$names) {
    $example=match($group){'import'=>$import,'tablepress'=>$table};
    check(!array_diff($names,array_keys($example))&&!array_diff(array_keys($example),$names),'Nested inventory drift');
}
$cases=[
 ['post.php','',$post],['user-new.php','',$user+$custom],['user-edit.php','',['action'=>'update']+$user],
 ['admin-post.php','',['action'=>'ozmd_import_document']],['admin-post.php','',['action'=>'tablepress_import','import'=>$import]],
 ['admin-ajax.php','',['action'=>'tablepress_save_table','tablepress'=>$table]],
 ['options-general.php','wpmem-settings',$settings],['options-general.php','wpmem-settings',$field],
 ['options-general.php','wpmem-settings',['wpmem_admin_a'=>'add_field']+array_diff_key($field,['field_arr'=>true])],
 ['edit.php','acf-tools',['import_type'=>'json']],
];
$total=0;
foreach($cases as [$path,$page,$sample]){
    $op=Input::operation($path,$page,$sample['action']??null,$sample['wpmem_admin_a']??null,$sample['import_type']??null);
    check($op!=='','Missing operation');
    $_POST=$slash($sample);
    [$controls,$selected]=Input::intent($op,$types);
    check(!array_diff_key($sample,$selected),'Selection lost for '.$op);
    check(Input::body($sample,$op,$types)===$sample,'Value changed for '.$op);
    foreach($sample as $key=>$value){
        $nested=in_array($key,['import','tablepress'],true)?array_keys($value):[null];
        foreach($nested as $sub){
            $invalid=$sample;
            if($sub===null)$invalid[$key]=$key==='acf'?'wrong shape':['unexpected'=>'shape'];
            else $invalid[$key][$sub]=$sub==='number'?'wrong shape':['unexpected'=>'shape'];
            check(rejects(fn()=>Input::body($invalid,$op,$types)),'Wrong type accepted for '.$op.'.'.$key.'.'.$sub);
            $total++;
        }
    }
}
foreach (['acf','import','tablepress','import_type','wpmem_admin_a'] as $name) {
    $sample=[$name=>$raw];
    check(Input::body($sample,'update',[$name=>['type'=>'textarea']])===$sample,'Owner field collision: '.$name);
}
foreach (['acf','tablepress','import'] as $name) {
    $op=match($name){'acf'=>'editpost','tablepress'=>'tablepress_save_table','import'=>'tablepress_import'};
    check(rejects(fn()=>Input::body([$name=>null],$op,[])),'Null container accepted');
}
foreach(['/wp-admin/../options-general.php','../post.php','/other/wp-admin/post.php'] as $bad)check(Input::adminScript($bad,'/wp-admin/')==='','Invalid path');
check(Input::adminScript('/site/wp-admin/post.php','/site/wp-admin/')==='post.php','Subdirectory route lost');
check(Input::operation('post.php','wpmem-settings','editpost','add_field',null)==='','Route disagreement');
echo "PASS ".count($cases)." supported operations, $total operation/field type cases and exact values\n";

use OzekiResilience\M1\{ConstructionCapture as Capture,ConstructionOperations as O};
$_GET=[];$_FILES=[];
foreach ([
    ['user-new.php','create-user',['action'=>'createuser','email'=>'reader@example.test','user_login'=>'reader']],
    ['user-edit.php','update-user_9',['action'=>'update','user_id'=>'9','display_name'=>'Submitted name']],
    ['post.php','update-post_9',['action'=>'editpost','post_ID'=>'9','acf'=>['field_example'=>'Submitted field'],'_acf_nonce'=>'valid']],
] as [$path,$nonce,$form]) {
    $options=[];recording_fixture();$_SERVER['SCRIPT_NAME']='/wp-admin/'.$path;$_POST=$form;
    (new Capture())->adminBefore($nonce,1);
    $rows=O::read()['entries'];
    check(count($rows)===1&&$rows[0]['input']['body']===array_intersect_key($form,array_flip(['action','post_ID','user_id'])),'Unexpected starting material: '.$path);
}

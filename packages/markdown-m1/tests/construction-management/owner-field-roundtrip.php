<?php
// Compare the owner's normal registration with replay of the recorded arguments.
use OzekiResilience\M1\ConstructionInput as Input;
if (!defined('WP_CLI') || !getenv('OWR_REVIEW_SOURCE') || !in_array(wp_parse_url(home_url(),PHP_URL_HOST),['backup-web.community-energy.jp','test-web.community-energy.jp'],true)) throw new RuntimeException('Isolated review only');
require_once getenv('OWR_REVIEW_SOURCE').'/src/ConstructionInput.php';
require_once ABSPATH.'wp-admin/includes/user.php';
require_once ABSPATH.'wp-admin/includes/post.php';
require_once WP_PLUGIN_DIR.'/wp-members/includes/admin/api.php';
require_once WP_PLUGIN_DIR.'/wp-members/includes/admin/tabs/class-wp-members-admin-tab-fields.php';
global $wpdb;
foreach($wpdb->get_results('SHOW TABLE STATUS') as $t) if(str_starts_with($t->Name,$wpdb->prefix)&&$t->Engine!=='InnoDB') throw new RuntimeException('Transactional tables required');
add_filter('pre_http_request',fn()=>new WP_Error('offline'));
add_filter('pre_wp_mail',fn()=>false);
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
$wpdb->query('START TRANSACTION');
register_shutdown_function(static function() use ($wpdb){$wpdb->query('ROLLBACK');});
global $out;$out=[];
function pairResults($key,$raw,$captured,$save) {
    global $wpdb,$out;
    $values=[];
    foreach([$raw,$captured] as $input){
        $wpdb->query('SAVEPOINT fixture');
        try {$values[]=$save($input);}
        finally {$wpdb->query('ROLLBACK TO SAVEPOINT fixture');wp_cache_flush();}
    }
    if ($values[0]!==$values[1]) throw new RuntimeException('Mismatch '.$key);
    $out[$key]=true;
}
try {
 $uid=get_current_user_id();$user=wp_get_current_user();
 $profile=['action'=>'update','user_id'=>(string)$uid,'nickname'=>'roundtrip','email'=>$user->user_email,'url'=>'example.invalid/guide'];
 pairResults('user_url',$profile,Input::admin($profile,'user-edit.php','',[]),function($form)use($uid){
    $_POST=wp_slash($form);$r=edit_user($uid);if(is_wp_error($r)) throw new RuntimeException('Profile rejected');
    $u=get_userdata($uid);if($u->user_url!=='http://example.invalid/guide') throw new RuntimeException('Unexpected accepted URL');
    return [$u->user_url,$u->user_email];
 });
 $id=wp_insert_post(['post_type'=>'post','post_title'=>'Date fixture','post_status'=>'draft']);
 $post=['action'=>'editpost','post_ID'=>(string)$id,'post_type'=>'post','post_title'=>'Date comparison','post_status'=>'private','edit_date'=>'1','aa'=>'2021','mm'=>'03','jj'=>'05','hh'=>'09','mn'=>'04','ss'=>'00'];
 pairResults('classic_date_status',$post,Input::admin($post,'post.php','',[]),function($form)use($id){
    $_POST=wp_slash($form);$r=edit_post($_POST);if(is_wp_error($r)) throw new RuntimeException('Post rejected');
    $p=get_post($id);if($p->post_status!=='private'||$p->post_date!=='2021-03-05 09:04:00')throw new RuntimeException('Date or status not applied: '.$p->post_date.' '.$p->post_status);
    return [$p->post_date,$p->post_status];
 });
 // ACF validates the editor request before the core post update.
 $group=acf_update_field_group(['key'=>'group_owr_review_eleven','title'=>'Review fixture','location'=>[]]);
 $field=acf_update_field(['key'=>'field_owr_review_eleven','name'=>'owr_review_eleven','label'=>'Required number','type'=>'number','parent'=>$group['ID'],'required'=>1,'min'=>1,'max'=>10]);
 $key=$field['key'];
 $beforeValue=get_field($key,$id,false);
 if(acf_validate_value('12',$field,'acf['.$key.']')!==false || get_field($key,$id,false)!==$beforeValue)throw new RuntimeException('Rejected ACF value advanced');
 acf_reset_validation_errors();
 $form=['action'=>'editpost','post_ID'=>(string)$id,'acf'=>[$key=>'7']];
 pairResults('acf_rejected_then_registered',$form,Input::admin($form,'post.php','',[]),function($input)use($id,$key,$field){
    $v=$input['acf'][$key];
    if(!acf_validate_value($v,$field,'acf['.$key.']'))throw new RuntimeException('ACF valid value rejected');
    acf_save_post($id,$input['acf']);
    $saved=get_post_meta($id,$field['name'],true);
    if((string)$saved!=='7')throw new RuntimeException('ACF normal save differs');
    return $saved;
 });
 foreach(['textarea'=>['add_rows'=>'0','add_cols'=>''],'text'=>['add_pattern'=>'[A-Z]+','add_title'=>'Code','add_terms_check_href'=>'https://example.invalid/guide'],'select'=>['add_dropdown_value'=>'First|a, Second|b']] as $type=>$extra){
    $raw=['wpmem_admin_a'=>'add_field','add_type'=>$type,'add_name'=>'Roundtrip','add_option'=>'owr_roundtrip_'.$type,'add_order_id'=>'0']+$extra;
    pairResults('member_'.$type,$raw,Input::body($raw,'add_field',[],false),function($form)use($type){
      $_GET=['page'=>'wpmem-settings','tab'=>'fields'];$_POST=wp_slash($form);$_POST['_wpnonce']=wp_create_nonce('wpmem_add_field');$_REQUEST=$_GET+$_POST;
      WP_Members_Admin_Tab_Fields::update();
      foreach(get_option('wpmembers_fields') as $field)if($field[2]===$form['add_option']){
        if($type==='textarea'&&((string)$field['rows']!=='0'||$field['cols']!==''))throw new RuntimeException('Dimensions lost');
        if($type==='text'&&(($field['pattern']??'')!=='[A-Z]+'||!in_array('https://example.invalid/guide',$field,true)))throw new RuntimeException('Text definition lost');
        if($type==='select'&&$field[7]!==['First|a','Second|b'])throw new RuntimeException('Options lost');
        return $field;
      }throw new RuntimeException('Owner did not register field');
    });
 }
} finally {$wpdb->query('ROLLBACK');wp_cache_flush();echo wp_json_encode($out)."\n";}

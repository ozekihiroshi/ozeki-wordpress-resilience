<?php
use OzekiResilience\M1\ConstructionInput as Input;

if (!defined('WP_CLI') || (get_option('ozeki_resilience_m1_config',[])['bucket']??'') !== 'synthetic') {
    throw new RuntimeException('Synthetic fixture only');
}
// Runs in the existing synthetic source before protection starts.
$expect = static function ($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
};
$reject = static function ($call) {
    try { $call(); } catch (RuntimeException $error) { return true; }
    return false;
};
$server = rest_get_server();
$routes = $server->get_routes();
foreach ($routes['/wp/v2/pages'] as $handler) {
    if (isset($handler['methods']['POST'])) { $args = $handler['args']; break; }
}
$expect(isset($args['menu_order']), 'Missing installed page schema');
$body = ['title'=>'技術資料 %20', 'menu_order'=>-3, 'status'=>'draft'];
$expect(Input::rest($body,'/wp/v2/pages',$args)===$body, 'Page controls or title changed');
$expect($reject(fn()=>Input::rest(['menu_order'=>['bad']],'/wp/v2/pages',$args)), 'Array accepted as page order');
foreach ([false,'false','0',true,'true','1'] as $value) {
    Input::validateRestControl('force',$value,['type'=>'boolean']);
}
$expect($reject(fn()=>Input::validateRestControl('force','perhaps',['type'=>'boolean'])), 'Invalid force accepted');
$name='attachment; filename="資料%20A.png"';
$expect(Input::uploadHeader($name)===$name, 'Attachment name changed');
$expect($reject(fn()=>Input::uploadHeader("image/png\r\nX-Extra: value")), 'Invalid header recorded');
foreach ([false,'false','0',1] as $flag) {
    $mail=['active'=>$flag,'body'=>"Form %20\nLine two",'use_html'=>false];
    $capture=Input::rest(['mail'=>$mail],'/contact-form-7/v1/contact-forms');
    $expect($capture['mail']===$mail && wpcf7_sanitize_mail($mail)===wpcf7_sanitize_mail($capture['mail']), 'CF7 switch or message changed');
}
global $wpdb;
$wpdb->query('START TRANSACTION');
try {
    $request = new WP_REST_Request('POST','/wp/v2/pages');
    $request->set_header('content-type','application/json');
    $request->set_body(wp_json_encode($body));
    $response = rest_do_request($request);
    $expect($response->get_status()===201,'Normal registration failed after rejected control');
    $page=get_post($response->get_data()['id']);
    $expect((int)$page->menu_order===-3 && $page->post_title===$body['title'],'Owner registration mismatch');
    require_once ABSPATH.'wp-admin/includes/user.php';
    $before=$_POST;
    try {
        $input=['action'=>'update','user_id'=>(string)get_current_user_id(),'email'=>wp_get_current_user()->user_email,'nickname'=>'Fixture','display_name'=>"Name %20 A"];
        $captured=Input::admin($input,'user-edit.php','',[]);
        foreach ([$input,$captured] as $registration) {
            $_POST=wp_slash($registration);
            $result=edit_user(get_current_user_id());
            if (is_wp_error($result)) throw new RuntimeException('Profile edit: '.implode(',', $result->get_error_codes()));
            $names[]=get_userdata(get_current_user_id())->display_name;
        }
        $expect($names[0]===$names[1] && $names[0]!==$input['display_name'],'Owner normalization mismatch');
    } finally { $_POST=$before; }
} finally { $wpdb->query('ROLLBACK'); }
echo wp_json_encode(['signed_order'=>true,'rejection_followed_by_registration'=>true,'force'=>true,'headers'=>true,'profile_normalization'=>true]);

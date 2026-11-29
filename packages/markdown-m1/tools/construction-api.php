<?php
use OzekiResilience\M1\{ConstructionTransfer,ConstructionAuthors,ConstructionBundle,FlamingoReconstruction,ConstructionFollow};
// Prepared local CLI bridge; use the same explicit mode as the job entry point.
if(!class_exists(OzekiResilience\M1\ConstructionMode::class))require_once __DIR__.'/../src/ConstructionMode.php';
if(!defined('WP_CLI')||!WP_CLI||!OzekiResilience\M1\ConstructionMode::enabled())throw new RuntimeException('Enabled construction mode and local CLI required');
if(!current_user_can('manage_options'))throw new RuntimeException('Select a prepared destination administrator with WP-CLI --user');
$input=json_decode(file_get_contents($args[0]),true,512,JSON_THROW_ON_ERROR);
switch($input['operation']){
case 'register-initial-post':
    if(!class_exists(OzekiResilience\M1\ConstructionCorePost::class))require_once __DIR__.'/../src/ConstructionCorePost.php';
    $out=OzekiResilience\M1\ConstructionCorePost::register((int)$input['id'],$input['type'],$input['arguments']);break;
case 'post-url':
    $out=get_permalink((int)$input['id']);if(!$out)throw new RuntimeException('Registered post URL unavailable');break;
case 'prepare-initial-content':
    $out=ConstructionFollow::initial($input['material'],$input['identities']);break;
case 'accept-operation':
    $out=ConstructionFollow::accept($input['entry'],$input['returned'],$input['identities']);break;
case 'prepare-operation':
    $out=ConstructionFollow::prepare($input['entry'],$input['through'],$input['identities'],get_current_user_id());break;
case 'follow':
    $out=ConstructionFollow::run($input['entries'],$input['through'],$input['identities'],function($endpoint,$id,$body){
        $r=new WP_REST_Request('POST',$endpoint.($id===null?'':'/'.$id));$r->set_header('Content-Type','application/json');$r->set_body(wp_json_encode($body));
        $response=rest_do_request($r);if($response->get_status()>=400)throw new RuntimeException(wp_json_encode($response->get_data()));
        return (int)($response->get_data()['id']??0);
    });break;
case 'verify-post':
    $post=get_post((int)$input['id']);if(!$post)throw new RuntimeException('Registered post missing');
    $allowed=['post_title','post_name','post_status','post_password','post_author','post_parent','post_content','post_excerpt','post_date','post_date_gmt','comment_status','ping_status','post_type'];
    foreach($input['expected'] as $key=>$value){
        if(!in_array($key,$allowed,true))throw new RuntimeException('No post comparison field: '.$key);
        if((string)$post->$key!==(string)$value)throw new RuntimeException('Registered post field differs: '.$key);
    }
    $out=true;break;
case 'read-member-definitions':
    if(!function_exists('wpmem_fields'))throw new RuntimeException('Prepared member field API unavailable');
    $out=wpmem_fields('all');break;
case 'verify-authors':
    if(array_diff_key($input['expected'],$input['map'])||array_diff_key($input['map'],$input['expected']))throw new RuntimeException('Author result inventory differs');
    foreach($input['expected'] as $old=>$fields){
        $user=get_userdata((int)$input['map'][$old]);if(!$user)throw new RuntimeException('Registered author missing');
        foreach($fields as $key=>$value){
            if(!in_array($key,['user_login','user_email','user_nicename','display_name'],true))throw new RuntimeException('No author comparison field');
            if((string)$user->$key!==$value)throw new RuntimeException('Author information differs: '.$key);
        }
        if($user->roles)throw new RuntimeException('Author unexpectedly has privileges');
    }
    $out=true;break;
case 'verify-menu':
    $term=wp_get_nav_menu_object((int)$input['id']);if(!$term||$term->name!==$input['name'])throw new RuntimeException('Menu name differs');$out=true;break;
case 'verify-menu-item':
    $items=wp_get_nav_menu_items((int)$input['menu']);$matches=array_values(array_filter($items?:[],fn($x)=>(int)$x->ID===(int)$input['id']));
    if(count($matches)!==1)throw new RuntimeException('Menu item/ownership missing');$item=$matches[0];
    foreach(['menu-item-object-id'=>'object_id','menu-item-object'=>'object','menu-item-type'=>'type','menu-item-status'=>'post_status','menu-item-title'=>'post_title','menu-item-position'=>'menu_order'] as $key=>$field)if((string)$input['expected'][$key] !== (string)$item->$field)throw new RuntimeException('Menu relationship differs: '.$key);
    $out=true;break;
case 'menu':
    $id=wp_create_nav_menu($input['name']);if(is_wp_error($id))throw new RuntimeException($id->get_error_message());$out=['id'=>$id];break;
case 'menu-item':
    $id=wp_update_nav_menu_item($input['menu'],0,$input['item']);if(is_wp_error($id))throw new RuntimeException($id->get_error_message());$out=['id'=>$id];break;
case 'receipt':
    $out=FlamingoReconstruction::recorded($input['entry'],$input['source'],$input['form'],$input['journal'],true);break;
case 'initial-receipt':
    if(($input['item']['registration_basis']??'')!=='initial-state')throw new RuntimeException('Initial receipt basis required');
    $plan=['schema'=>'owr-normal-flamingo-registration-2','source_url'=>$input['source'],'through'=>0,'held'=>[],'receipts'=>[$input['item']]];
    $out=FlamingoReconstruction::run($plan,[(string)$input['item']['form_origin_id']=>$input['form']],$input['journal'],true);break;
default:throw new RuntimeException('Unsupported normal API operation');
}
echo wp_json_encode($out);

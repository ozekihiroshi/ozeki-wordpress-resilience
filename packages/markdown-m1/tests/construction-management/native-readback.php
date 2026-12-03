<?php
// Synthetic isolated checks of the real read-only WordPress bridge.
if(!defined('WP_CLI')||(get_option('ozeki_resilience_m1_config',[])['bucket']??'')!=='synthetic')throw new RuntimeException('Synthetic fixture only');
function checked_read(array $input): mixed {
    $path=tempnam(sys_get_temp_dir(),'native-readback-');
    try{
        file_put_contents($path,wp_json_encode($input));$args=[$path];
        ob_start();try{include __DIR__.'/../../tools/construction-api.php';$text=ob_get_clean();}catch(Throwable $e){ob_end_clean();throw $e;}
        return json_decode($text,true,512,JSON_THROW_ON_ERROR);
    }finally{unlink($path);}
}
function refused_read(array $input): void {try{checked_read($input);}catch(RuntimeException $e){return;}throw new RuntimeException('Mismatch accepted');}
$id=wp_insert_post(['post_title'=>'Readback fixture','post_content'=>'001 PLC','post_type'=>'page','post_status'=>'publish'],true);
if(is_wp_error($id))throw new RuntimeException($id->get_error_message());
checked_read(['operation'=>'verify-post','id'=>$id,'expected'=>['post_title'=>'Readback fixture','post_content'=>'001 PLC','post_parent'=>0]]);
refused_read(['operation'=>'verify-post','id'=>$id,'expected'=>['post_content'=>'different']]);
$menu=wp_create_nav_menu('Readback '.wp_generate_uuid4());if(is_wp_error($menu))throw new RuntimeException($menu->get_error_message());
$name=wp_get_nav_menu_object($menu)->name;checked_read(['operation'=>'verify-menu','id'=>$menu,'name'=>$name]);
refused_read(['operation'=>'verify-menu','id'=>$menu,'name'=>'wrong']);
$item=['menu-item-object-id'=>$id,'menu-item-object'=>'page','menu-item-type'=>'post_type','menu-item-status'=>'publish','menu-item-title'=>'','menu-item-position'=>1];
$mid=wp_update_nav_menu_item($menu,0,$item);if(is_wp_error($mid))throw new RuntimeException($mid->get_error_message());
checked_read(['operation'=>'verify-menu-item','id'=>$mid,'menu'=>$menu,'expected'=>$item]);
$item['menu-item-object-id']=$id+10000;refused_read(['operation'=>'verify-menu-item','id'=>$mid,'menu'=>$menu,'expected'=>$item]);
$fields=checked_read(['operation'=>'read-member-definitions']);if(!isset($fields['username']))throw new RuntimeException('Public field API unavailable');
echo wp_json_encode(['normal_post_readback'=>true,'menu_label_and_reference'=>true,'missing_or_changed_values_rejected'=>true,'public_member_fields'=>true]);

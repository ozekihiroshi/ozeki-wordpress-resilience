<?php
if(!defined('WP_CLI')||!WP_CLI||home_url()!=='https://backup-web.community-energy.jp')throw new RuntimeException('Existing dm only');
$base='/tmp/owr-opaque-source-20261129';
require_once $base.'/src/ConstructionContract.php';
require_once $base.'/src/ConstructionReferenceReview.php';
use OzekiResilience\M1\{ConstructionInitialReferences as I,ConstructionContract as C,ConstructionReferenceReview as R};
function opaque_check($v,$why){if(!$v)throw new RuntimeException($why);}
$admins=get_users(['role'=>'administrator','number'=>1,'fields'=>'ID']);wp_set_current_user((int)$admins[0]);
$made=[];$originalPost=$_POST;$start=microtime(true);
$raw="# Normal source\n\n[download id=\"121\" template=\"button\"]\n\n[dlm_no_access]\n\n[future_plugin id=\"99\"]\n";
$save=function(int $id,string $source,string $nonce='valid')use(&$made){
 $_POST=wp_slash(['ozmd_source'=>$source,'ozmd_source_nonce'=>$nonce==='valid'?wp_create_nonce('ozmd_save_markdown_source'):'invalid']);
 $args=['post_type'=>'ozmd_document','post_status'=>'private','post_title'=>'Resilience opaque-source isolation'];
 if($id)$args['ID']=$id;
 $result=wp_insert_post(wp_slash($args),true);if(is_wp_error($result))throw new RuntimeException($result->get_error_message());
 if(!$id)$made[]=$result;
 return $result;
};
try{
 $first=$save(0,$raw);
 opaque_check(get_post_meta($first,'_ozmd_source',true)===$raw,'Normal source save changed original');
 $material=I::material(get_post($first,ARRAY_A),get_post_meta($first,'_ozmd_source',true),'',['media'=>[],'links'=>[],'offline'=>true]);
 opaque_check($material['contract']['coverage']==='complete','Opaque original rejected');
 // Registration repeats the normal editor save hook, with a new WordPress ID.
 $second=$save(0,$material['input']['source_text']);
 opaque_check($second!==$first&&get_post_meta($second,'_ozmd_source',true)===$raw,'Normal re-registration differs');
 $html=do_shortcode('[ozeki_markdown_document id="'.$second.'"]');
 opaque_check(str_contains($html,'download')&&str_contains($html,'future_plugin'),'Ordinary display lost opaque text');
 $edited=$raw."\nNormal edit.\n";$save($second,$edited);
 opaque_check(get_post_meta($second,'_ozmd_source',true)===$edited,'Normal editing changed original');
 $save($second,"Invalid\0Markdown");
 opaque_check(get_post_meta($second,'_ozmd_source',true)===$edited,'Normal handler accepted invalid Markdown');
 $save($second,'Not authorized source','invalid');
 opaque_check(get_post_meta($second,'_ozmd_source',true)===$edited,'Invalid nonce saved source');
 // Core rejects a wholly empty post rather than producing a registered ID.
 $error=wp_insert_post(['post_type'=>'post','post_title'=>'','post_content'=>'','post_excerpt'=>''],true);
 if(is_int($error)&&$error>0)$made[]=$error;
 opaque_check(is_wp_error($error),'Expected core registration rejection');
 echo wp_json_encode(['normal_editor_hooks'=>true,'source_exact'=>true,'new_id'=>true,'display_edit_resave'=>true,'invalid_source_and_nonce_refused'=>true,'core_registration_rejected'=>true,'seconds'=>round(microtime(true)-$start,4)])."\n";
}finally{
 $_POST=[];foreach($made as $id)wp_delete_post($id,true);delete_transient('ozmd_source_notice_'.get_current_user_id());$_POST=$originalPost;
}

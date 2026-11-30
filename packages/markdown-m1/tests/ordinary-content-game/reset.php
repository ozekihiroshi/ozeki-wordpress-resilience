<?php
// Lab administration only. Not a product recovery path.
if (!defined('WP_CLI') || !WP_CLI) exit;
$sites=['https://test-web.community-energy.jp'=>['wordpress_test','ozeki_test'], 'https://backup-web.community-energy.jp'=>['community_recovery','ozeki_recovery']];
$site=$sites[home_url()]??null;
if (!$site || DB_NAME!==$site[0] || class_exists('OzekiResilience\\M1\\Plugin', false)) throw new RuntimeException('Wrong lab or Resilience must be skipped during reset');
$admin=get_user_by('login',$site[1]); if (!$admin || !user_can($admin,'manage_options')) throw new RuntimeException('Prepared admin missing');
global $wpdb;
$before=['site'=>home_url(),'posts'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}"),'users'=>count(get_users())];
$authorKeys=$wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'owr\\_construction\\_authors\\_%'");
$before['prior_author_registration']=[];
foreach($authorKeys as $key)$before['prior_author_registration'][$key]=get_option($key);
if (class_exists('TablePress')) TablePress::$model_table->delete_all();
foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} ORDER BY ID DESC") as $id) {
    if (get_post_type($id)==='attachment') wp_delete_attachment((int)$id,true); else wp_delete_post((int)$id,true);
}
require_once ABSPATH.'wp-admin/includes/user.php';
foreach (get_users() as $user) if ($user->ID!==$admin->ID && !wp_delete_user($user->ID)) throw new RuntimeException('Trial user delete failed');
// A clean lab destination must not retain the deleted trial users' idempotency
// records. This is fixture reset only; the product never clears job claims.
foreach($authorKeys as $key)delete_option($key);
foreach (['category','post_tag','nav_menu','flamingo_inbound_channel'] as $tax) if (taxonomy_exists($tax)) foreach (get_terms(['taxonomy'=>$tax,'hide_empty'=>false]) as $term) wp_delete_term($term->term_id,$tax);
// The prior execution records were retained by the driver. No S3 calls here.
foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'ozeki\\_resilience\\_%'") as $key) {
    if (in_array($key,['ozeki_resilience_m1_config','ozeki_resilience_construction_mode'],true)) continue;
    delete_option($key);
}
$c=get_option('ozeki_resilience_m1_config',[]);$c['protect']=false;$c['gfs']=[];$c['checkpoint_interval_days']=0;$c['cleanup_enabled']=false;update_option('ozeki_resilience_m1_config',$c);
update_option('page_on_front',0);update_option('page_for_posts',0);update_option('show_on_front','posts');update_option('blog_public',0);
wp_clear_scheduled_hook('ozeki_resilience_m1_checkpoint');wp_clear_scheduled_hook('ozeki_resilience_m1_checkpoint_daily');
wp_cache_flush();
echo wp_json_encode($before+['remaining_posts'=>(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}"),'remaining_users'=>count(get_users()),'software_retained'=>true,'s3_untouched'=>true]);

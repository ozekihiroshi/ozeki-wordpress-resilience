<?php
// wp eval-file, disposable existing site, --skip-plugins=ozeki-resilience.
// Roll back all DB changes; outbound HTTP/mail are blocked. No S3 calls.
if(!defined('WP_CLI')||!WP_CLI||!getenv('OWR_REVIEW_SOURCE'))throw new RuntimeException('Isolated CLI only');
if(!in_array(wp_parse_url(home_url(),PHP_URL_HOST),['test-web.community-energy.jp','backup-web.community-energy.jp'],true))throw new RuntimeException('Not an authorized test site');
global $wpdb;
$tables=$wpdb->get_results('SHOW TABLE STATUS',ARRAY_A);
foreach($tables as $table)if(str_starts_with($table['Name'],$wpdb->prefix)&&$table['Engine']!=='InnoDB')throw new RuntimeException('Transactional tables required');
add_filter('pre_http_request',fn()=>new WP_Error('isolated','Network disabled'),PHP_INT_MAX);
add_filter('pre_wp_mail',fn()=>false,PHP_INT_MAX);
add_filter('wp_die_handler',fn()=>static function(){throw new RuntimeException('Owner rejected request');});
$wpdb->query('START TRANSACTION');register_shutdown_function(static function()use($wpdb){$wpdb->query('ROLLBACK');});
$before=$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}");
try{
 $admins=get_users(['role'=>'administrator','number'=>1]);if(!$admins)throw new RuntimeException('Prepared administrator missing');wp_set_current_user($admins[0]->ID);
 require getenv('OWR_REVIEW_SOURCE').'/src/Plugin.php';
 if(!OzekiResilience\M1\RecordingState::recording())throw new RuntimeException('Use an already prepared, explicitly protected isolated source');
 $class='OzekiResilience\\M1\\ConstructionOperations';
 $post=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Transactional boundary fixture','post_content'=>'Before']);if(is_wp_error($post)||!$post)throw new RuntimeException('Fixture failed');
 $observer=new OzekiResilience\M1\ConstructionCapture();$observer->boot();
 $start=count($class::read()['entries']);
 $_SERVER['REQUEST_METHOD']='POST';$_SERVER['SCRIPT_NAME']='/wp-admin/post.php';$_GET=[];$_FILES=[];
 $_POST=['action'=>'editpost','post_ID'=>$post,'post_type'=>'post','post_title'=>'Ordinary edit','content'=>'<p>Raw normal content &amp; [unknown]</p>','_wpnonce'=>'invalid','extra_secret'=>'synthetic-not-a-credential'];$_REQUEST=$_POST;
 try{check_admin_referer('update-post_'.$post);throw new LogicException('Invalid nonce accepted');}catch(RuntimeException $e){}
 if(count($class::read()['entries'])!==$start)throw new RuntimeException('Invalid request persisted');
 $_POST['_wpnonce']=wp_create_nonce('update-post_'.$post);$_REQUEST=$_POST;
 check_admin_referer('update-post_'.$post);
 $saved=wp_update_post(['ID'=>$post,'post_title'=>$_POST['post_title'],'post_content'=>wp_slash($_POST['content'])],true);if(is_wp_error($saved))throw new RuntimeException('Normal update failed');
 apply_filters('wp_redirect',admin_url('post.php?post='.$post.'&action=edit'),302);$observer->shutdown();
 $rows=$class::read()['entries'];$row=end($rows);
 if(count($rows)!==$start+1||$row['state']!=='registered'||$row['input']['body']['content']!==$_POST['content']||isset($row['input']['body']['extra_secret']))throw new RuntimeException('Normal source record differs');
 // WordPress itself runs permission_callback before rest_dispatch_request.
 add_action('rest_api_init',static function(){register_rest_route('wp/v2','/pages/987654321',['methods'=>'POST','permission_callback'=>fn()=>new WP_Error('denied','Denied',['status'=>403]),'callback'=>fn()=>['id'=>987654321]],true);});
 $request=new WP_REST_Request('POST','/wp/v2/pages/987654321');$request->set_body_params(['title'=>'Denied']);rest_do_request($request);
 if(count($class::read()['entries'])!==$start+1)throw new RuntimeException('Denied REST request persisted');
 wp_set_current_user(0);$_POST=['action'=>'editpost','post_ID'=>$post,'content'=>'Unauthorized'];$_REQUEST=$_POST;
 $_REQUEST['_wpnonce']=wp_create_nonce('update-post_'.$post);check_admin_referer('update-post_'.$post);
 if(count($class::read()['entries'])!==$start+1)throw new RuntimeException('Nonce bypassed capability check');
 echo "PASS real WordPress nonce failure/acceptance, capability denial, ordinary post update, unchanged raw content, omitted secret, REST permission denial; rollback follows\n";
}finally{$wpdb->query('ROLLBACK');wp_cache_flush();}
if($wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts}")!==$before)throw new RuntimeException('Rollback post count differs');
echo "PASS transaction rolled back; no S3/network/mail\n";

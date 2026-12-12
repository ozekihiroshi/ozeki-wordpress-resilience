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
 // Render the installed owners' actual forms and read their submission URLs.
 require_once WP_PLUGIN_DIR.'/wp-members/includes/admin/tabs/class-wp-members-admin-tab-fields.php';
 global $pagenow,$plugin_page;
 $pagenow='options-general.php';$plugin_page='wpmem-settings';
 ob_start();
 try{WP_Members_Admin_Tab_Fields::build_field_edit('add',[],null);}finally{$markup=ob_get_clean();}
 $form=new WP_HTML_Tag_Processor($markup);
 if(!$form->next_tag('FORM')||strtolower($form->get_attribute('method'))!=='post')throw new RuntimeException('Missing member form');
 $memberUrl=$form->get_attribute('action');
 if(wp_parse_url($memberUrl,PHP_URL_PATH)!==wp_parse_url(admin_url('options-general.php'),PHP_URL_PATH))throw new RuntimeException('Unexpected member form target');
 parse_str(wp_parse_url($memberUrl,PHP_URL_QUERY),$query);
 if(($query['page']??null)!=='wpmem-settings')throw new RuntimeException('Wrong member page');
 $pagenow='edit.php';$plugin_page='acf-tools';
 require_once WP_PLUGIN_DIR.'/advanced-custom-fields/includes/admin/admin-tools.php';
 $tools=acf()->admin_tools;
 if(!$tools->get_tool('import'))$tools->include_tools();
 ob_start();
 try{$tools->metabox_html(null,['args'=>['tool'=>'import']]);}finally{$markup=ob_get_clean();}
 $form=new WP_HTML_Tag_Processor($markup);
 if(!$form->next_tag('FORM')||strtolower($form->get_attribute('method'))!=='post')throw new RuntimeException('Missing ACF form');
 $acfUrl=$form->get_attribute('action')?:acf_get_admin_tool_url('import');
 if(wp_parse_url($acfUrl,PHP_URL_PATH)!==wp_parse_url(admin_url('edit.php'),PHP_URL_PATH))throw new RuntimeException('Unexpected ACF target');
 parse_str(wp_parse_url($acfUrl,PHP_URL_QUERY),$query);
 if(($query['page']??null)!=='acf-tools')throw new RuntimeException('Wrong ACF page');
 $url='example.org/style.css';
 $args=OzekiResilience\M1\ConstructionInput::body(['wpmem_settings_cssurl'=>$url],'update_settings',[],false);
 if($args['wpmem_settings_cssurl']!==$url||esc_url_raw($args['wpmem_settings_cssurl'])!=='http://'.$url)throw new RuntimeException('Owner URL normalization differs');
 echo 'PASS installed WP-Members and ACF '.acf_get_setting('version').' form targets and scheme-less CSS URL normalization'.PHP_EOL;
 // Real WordPress sanitizer, plus the installed owner's ID implementation.
 $reference=['key'=>'construction-experiment/'.str_repeat('a',64).'/commits/'.str_repeat('b',64).'.json','version'=>'v+/_=.-1','sha256'=>str_repeat('c',64)];
 $json=wp_json_encode($reference,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
 if(OzekiResilience\M1\AdminControl::commitReference($json)!==$reference)throw new RuntimeException('Pretty reference changed');
 foreach(['<b>'.$json.'</b>',str_replace('v+','v%41+',$json),str_replace('v+','v  +',$json),str_replace('v+',"v\xFF+",$json)] as $bad){
  $rejected=false;try{OzekiResilience\M1\AdminControl::commitReference($bad);}catch(Throwable $e){$rejected=true;}
  if(!$rejected)throw new RuntimeException('Invalid reference normalized into acceptance');
 }
 if(!class_exists('TablePress')||TablePress::version!=='3.4.1')throw new RuntimeException('Expected TablePress 3.4.1');
 $table=TablePress::$model_table->get_table_template();$table['name']='Transactional ID contract';$table['data']=[['<strong>Value & \\ path</strong>']];
 $tid=TablePress::$model_table->add($table);if(is_wp_error($tid))throw new RuntimeException('Owner table registration failed');
 $longId='Review037_'.str_repeat('A',100).'-9';
 $changed=TablePress::$model_table->change_table_id($tid,$longId);if(is_wp_error($changed)||OzekiResilience\M1\ConstructionInput::tableId($longId)!==$longId)throw new RuntimeException('Owner long ID mismatch');
 foreach(['0',"table'quoted",'a.b'] as $bad)if(!is_wp_error(TablePress::$model_table->change_table_id($longId,$bad)))throw new RuntimeException('Owner invalid ID expectation differs');
 echo "PASS real sanitizer JSON boundary and TablePress 3.4.1 long/invalid ID contract\n";
 if(!OzekiResilience\M1\RecordingState::recording())throw new RuntimeException('Use an already prepared, explicitly protected isolated source');
 $class='OzekiResilience\\M1\\ConstructionOperations';
 $post=wp_insert_post(['post_type'=>'post','post_status'=>'publish','post_title'=>'Transactional boundary fixture','post_content'=>'Before']);if(is_wp_error($post)||!$post)throw new RuntimeException('Fixture failed');
 $observer=new OzekiResilience\M1\ConstructionCapture();$observer->boot();
 $start=count($class::read()['entries']);
 $_SERVER['REQUEST_METHOD']='POST';$_SERVER['SCRIPT_NAME']='/wp-admin/post.php';$_GET=[];$_FILES=[];
 $_POST=['action'=>'editpost','post_ID'=>$post,'post_type'=>'post','post_title'=>'Ordinary edit','content'=>wp_slash("1行目 &amp; [unknown]\n2行目 \\ %20"),'_wpnonce'=>'invalid','extra_secret'=>'synthetic-not-a-credential'];$_REQUEST=$_POST;
 try{check_admin_referer('update-post_'.$post);throw new LogicException('Invalid nonce accepted');}catch(RuntimeException $e){}
 if(count($class::read()['entries'])!==$start)throw new RuntimeException('Invalid request persisted');
 $_POST['post_parent']=['invalid'];
 $_POST['_wpnonce']=wp_create_nonce('update-post_'.$post);$_REQUEST=$_POST;
 check_admin_referer('update-post_'.$post);
 $gapKey=OzekiResilience\M1\ConstructionJournal::key().'_gap';
 $gap=get_option($gapKey);
 if (($gap['reason']??'')!=='recording_failed' || count($class::read()['entries'])!==$start) throw new RuntimeException('Invalid capture outcome');
 unset($_POST['post_parent']);
 $_POST['_wpnonce']=wp_create_nonce('update-post_'.$post);$_REQUEST=$_POST;
 check_admin_referer('update-post_'.$post);
 $saved=wp_update_post(['ID'=>$post,'post_title'=>$_POST['post_title'],'post_content'=>$_POST['content']],true);if(is_wp_error($saved))throw new RuntimeException('Normal update failed');
 apply_filters('wp_redirect',admin_url('post.php?post='.$post.'&action=edit'),302);$observer->shutdown();
 $rows=$class::read()['entries'];$row=end($rows);
 if(count($rows)!==$start+1||$row['state']!=='registered'||$row['input']['body']['content']!==wp_unslash($_POST['content'])||isset($row['input']['body']['extra_secret']))throw new RuntimeException('Normal source record differs');
 $body=$row['input']['body'];
 $copy=wp_insert_post(wp_slash(['post_type'=>$body['post_type'],'post_title'=>$body['post_title'],'post_content'=>$body['content'],'post_status'=>'draft']),true);
 if(is_wp_error($copy)||$copy===$post||get_post_field('post_content',$copy,'raw')!==$body['content']||get_post_field('post_content',$copy,'raw')!==get_post_field('post_content',$post,'raw')||get_option($gapKey)!==$gap)throw new RuntimeException('Read-back or retained diagnostic differs');
 echo "PASS recorded post re-registered under a new ID after capture failure; exact content and diagnostic retained\n";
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

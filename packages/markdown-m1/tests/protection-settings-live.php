<?php
// Existing isolated WordPress only. Exercise real actions/options/SDK with a
// controlled SDK transport, then roll back. Never send S3 requests or email.
if(!defined('WP_CLI')||!WP_CLI||!getenv('OWR_REVIEW_SOURCE'))throw new RuntimeException('Isolated CLI only');
if(wp_parse_url(home_url(),PHP_URL_HOST)!=='test-web.community-energy.jp')throw new RuntimeException('Use the existing protected test source');
global $wpdb;
foreach($wpdb->get_results('SHOW TABLE STATUS',ARRAY_A) as $table)if(str_starts_with($table['Name'],$wpdb->prefix)&&$table['Engine']!=='InnoDB')throw new RuntimeException('Transactional tables required');
require_once getenv('OWR_REVIEW_SOURCE').'/vendor/autoload.php';
require_once getenv('OWR_REVIEW_SOURCE').'/src/Plugin.php';
use OzekiResilience\M1\{Plugin,RecordingState as R,ConstructionAdmin as A,ConstructionPreservation as P};
class SettingsRedirect extends RuntimeException {}
function ensureSettings($v,$m){if(!$v)throw new RuntimeException($m);}
$wpdb->query('START TRANSACTION');register_shutdown_function(static function()use($wpdb){$wpdb->query('ROLLBACK');});
add_filter('pre_http_request',fn()=>new WP_Error('isolated','Network disabled'),PHP_INT_MAX);
add_filter('pre_wp_mail',fn()=>false,PHP_INT_MAX);
add_filter('wp_redirect',fn()=>throw new SettingsRedirect('Action returned'),PHP_INT_MIN);
try{
 $admins=get_users(['role'=>'administrator','number'=>1]);ensureSettings((bool)$admins,'No prepared admin');wp_set_current_user($admins[0]->ID);
 ensureSettings(R::recording(),'Existing source must already be protected');
 $original=get_option(Plugin::CONFIG);$marker=get_option(R::KEY);$mode='fail';$calls=0;
 add_filter('ozeki_resilience_m1_s3_options',function($options)use(&$mode,&$calls,$original){
  $options['credentials']=['key'=>'isolated','secret'=>'isolated'];
  $options['handler']=function($command)use(&$mode,&$calls,$original){
   ++$calls;ensureSettings(R::recording()&&get_option(Plugin::CONFIG)===$original,'S3 check exposed changed protection/settings');
   if($mode==='fail')return \GuzzleHttp\Promise\Create::rejectionFor(new RuntimeException('Controlled S3 outage'));
   return \GuzzleHttp\Promise\Create::promiseFor(new \Aws\Result($command->getName()==='GetBucketVersioning'?['Status'=>'Enabled']:[]));
  };return $options;
 });
 $input=array_intersect_key($original,array_flip(['bucket','region','prefix','owner','setup_role']));
 $input+=['owner'=>'','operation'=>'configure','protect'=>'1','confirm_terms'=>'1','retention_days'=>'7'];
 $invoke=function($input){$_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash($input+['_wpnonce'=>wp_create_nonce('ozeki_resilience_settings')]);$_REQUEST=$_POST;try{(new Plugin())->action();}catch(SettingsRedirect $e){return;}throw new RuntimeException('No action redirect');};
 $invoke($input);ensureSettings($calls>0&&R::recording()&&get_option(Plugin::CONFIG)===$original&&get_option(R::KEY)===$marker&&get_option('ozeki_resilience_settings_notice')==='incomplete','S3 failure changed protection');
 $mode='success';$failWrite=static fn($value,$old)=>$old;add_filter('pre_update_option_'.Plugin::CONFIG,$failWrite,10,2);
 $invoke($input);remove_filter('pre_update_option_'.Plugin::CONFIG,$failWrite,10);
 ensureSettings(R::recording()&&get_option(Plugin::CONFIG)===$original&&get_option(R::KEY)===$marker&&get_option('ozeki_resilience_settings_notice')==='incomplete','DB write failure changed protection');
 foreach([' configure','<b>configure</b>', ['configure']] as $bad){$badInput=$input;$badInput['operation']=$bad;$invoke($badInput);ensureSettings(get_option(Plugin::CONFIG)===$original&&R::recording(),'Malformed action changed settings');}
 foreach([['1'],null] as $bad){$badInput=$input;$badInput['protect']=$bad;$invoke($badInput);ensureSettings(R::recording()&&get_option(Plugin::CONFIG)===$original,'Malformed checkbox paused protection');}
 foreach(['en_US','ja'] as $locale){
  $localeFilter=static fn()=>$locale;add_filter('pre_determine_locale',$localeFilter);ob_start();(new Plugin())->page();$html=ob_get_clean();
  ensureSettings(str_contains($html,$locale==='ja'?'既存の保護をオフにしません':'does not turn off existing protection'),'Localized failure guidance missing');
  ensureSettings(str_contains($html,'docs/user-guide'.($locale==='ja'?'-ja':'').'.md'),'Guide link mismatch');remove_filter('pre_determine_locale',$localeFilter);
 }
 $_POST=['operation'=>'new_stream','trust_initial'=>'1','_wpnonce'=>wp_create_nonce('ozeki_resilience_construction')];$_REQUEST=$_POST;
 try{A::action();}catch(SettingsRedirect $e){}
 ensureSettings(get_option(P::key().'_reason')==='pause'&&R::recording(),'New stream pause prerequisite has wrong guidance/state');
 foreach(['en_US','ja'] as $locale){$localeFilter=static fn()=>$locale;add_filter('pre_determine_locale',$localeFilter);ob_start();A::page();$html=ob_get_clean();ensureSettings(str_contains($html,$locale==='ja'?'「保存先と保護」で保護をオフ':'turn off protection in Storage and protection'),'Localized pause guidance missing');remove_filter('pre_determine_locale',$localeFilter);}
 $invoke($input);ensureSettings(R::recording()&&(int)get_option(Plugin::CONFIG)['retention_days']===7&&get_option(R::KEY)===$marker&&get_option('ozeki_resilience_settings_notice')==='saved','Successful re-save failed');
 update_option(R::KEY,[]);$inconsistent=get_option(Plugin::CONFIG);$invoke($input);
 ensureSettings(!R::recording()&&get_option(Plugin::CONFIG)===$inconsistent&&get_option(R::KEY)===[]&&get_option('ozeki_resilience_settings_notice')==='protection_state','Stale on-flag activated protection');
 foreach(['en_US','ja'] as $locale){$localeFilter=static fn()=>$locale;add_filter('pre_determine_locale',$localeFilter);ob_start();(new Plugin())->page();$html=ob_get_clean();ensureSettings(str_contains($html,$locale==='ja'?'既存の保護設定に不整合':'Existing protection settings are inconsistent'),'Inconsistent-state guidance missing');remove_filter('pre_determine_locale',$localeFilter);}
 $input['protect']='0';$invoke($input);ensureSettings(!R::recording(),'Explicit pause failed');
 echo "PASS actual settings actions: SDK outage, DB write rejection, malformed controls, uninterrupted protection, successful settings save and explicit pause; en/ja notices, guide links and pause prerequisite\n";
}finally{$wpdb->query('ROLLBACK');wp_cache_flush();}
ensureSettings(get_option(Plugin::CONFIG)===$original&&get_option(R::KEY)===$marker&&R::recording(),'Rollback did not restore source');
echo "PASS rolled back; no S3/network/mail or original/history mutations\n";

<?php
require __DIR__.'/construction-preparation.php';
use OzekiResilience\M1\{ConstructionPreflight as F,ConstructionPreparation as P};
define('WP_PLUGIN_DIR','/isolated/plugins');
function username_exists($name){return $name==='conflict';}
function email_exists($email){return false;}
function get_posts($args){return $args['name']==='conflict'?[91]:[];}
function get_file_data($file,$headers){return ['Version'=>'2.0'];}
function wp_upload_dir($time=null,$create=true){return ['basedir'=>__DIR__,'error'=>false];}
function wp_is_writable($path){return $GLOBALS['uploads_writable']??true;}
update_option('ozeki_resilience_m1_config',['setup_role'=>'recovery','protect'=>false]);
P::confirm(array_fill_keys(['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready'],'1'));
update_option('active_plugins',['present/plugin.php']);
$kit=['manifest'=>['software_inventory'=>['plugins'=>['missing/plugin.php'=>['version'=>'1.0'],'present/plugin.php'=>['version'=>'1.0']]]]];
$plan=['authors'=>[3=>['user_login'=>'conflict','user_email'=>'x@example.test']],'posts'=>[['ID'=>7,'post_type'=>'page','post_name'=>'conflict']]];
$before=$options;$r=F::inspect($kit,$plan);
check($r['state']==='ready'&&count($r['notices'])===4&&!$r['issues'],'Non-global deficiencies blocked independent registration');
check($options===$before,'Preflight wrote site state');
check(array_column($r['notices'],'reason')===['plugin_inactive','plugin_version_differs','account_conflict','slug_conflict'],'Unexpected preflight conditions');
$kit['manifest']['software_inventory']['plugins']=['present/plugin.php'=>['version'=>'2.0']];$plan=['authors'=>[],'posts'=>[]];
check(F::inspect($kit,$plan)['state']==='ready','Preparation could not be rechecked');
$GLOBALS['uploads_writable']=false;$checkUploads=F::inspect($kit,$plan);
check($checkUploads['state']==='ready'&&$checkUploads['notices'][0]['reason']==='uploads_not_writable','Upload warning lost or globally blocking');
echo "PASS read-only aggregated preparation, actionable findings, corrected recheck\n";

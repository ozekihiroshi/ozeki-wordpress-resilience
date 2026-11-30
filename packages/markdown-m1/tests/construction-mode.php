<?php
define('ABSPATH',__DIR__);
$options=[];$allowed=true;$nonce=true;$hooks=[];
function get_option($k,$default=false){global $options;return $options[$k]??$default;}
function update_option($k,$v,$autoload=false){global $options;$options[$k]=$v;return true;}
function add_option($k,$v,$deprecated='',$autoload=false){global $options;if(isset($options[$k]))return false;$options[$k]=$v;return true;}
function current_user_can($cap){global $allowed;return $allowed;}
function check_admin_referer($action){global $nonce;if(!$nonce)throw new RuntimeException('nonce');}
function wp_die($message,...$unused){throw new RuntimeException($message);}
function admin_url($p){return $p;}
function wp_safe_redirect($url){throw new LogicException('redirect');}
function add_action($hook,$callback){global $hooks;$hooks[$hook]=$callback;}
require __DIR__.'/../src/ConstructionMode.php';
require __DIR__.'/../src/ConstructionJournal.php';
use OzekiResilience\M1\ConstructionMode as M;
function attempt(){try{M::save();}catch(LogicException $e){return;}throw new RuntimeException('No redirect');}
function check($ok){if(!$ok)throw new RuntimeException('Check failed');}
check(!M::enabled());M::boot();check(isset($hooks['admin_post_ozeki_construction_mode']));
$_POST=['enable'=>'1'];$allowed=false;try{attempt();throw new LogicException('permission bypass');}catch(RuntimeException $e){}check(!M::enabled());
$allowed=true;$nonce=false;try{attempt();throw new LogicException('nonce bypass');}catch(RuntimeException $e){}check(!M::enabled());
$nonce=true;$options['ozeki_resilience_m1_config']=['protect'=>true,'prefix'=>'unchanged/'];attempt();check(M::enabled());check(OzekiResilience\M1\ConstructionJournal::enabled());
$options['ozeki_resilience_construction_preservation_v1']=['commit'=>'retained'];$_POST=[];attempt();check(!M::enabled());check(get_option('ozeki_resilience_construction_local_v1_gap')['reason']==='recording_disabled');
$_POST=['enable'=>'1'];attempt();check(M::enabled());check(get_option('ozeki_resilience_construction_local_v1_gap')['reason']==='recording_disabled');check(get_option('ozeki_resilience_construction_preservation_v1')['commit']==='retained');check(get_option('ozeki_resilience_m1_config')===['protect'=>true,'prefix'=>'unchanged/']);
echo "mode: default off, permission/nonce, enable, disable gap, re-enable retains gap, existing settings retained OK\n";

require __DIR__.'/../src/Plugin.php';
$options['ozeki_resilience_m1_pending']=['old'=>'retained'];
$plugin=new OzekiResilience\M1\Plugin();$input=['post_type'=>'page','post_status'=>'publish','post_title'=>'Ordinary update'];
check($plugin->before($input,[],[],false)===$input);
check($plugin->protectUpload(['tmp_name'=>'not-needed-by-legacy'])===['tmp_name'=>'not-needed-by-legacy']);
$beforeHooks=$hooks;
foreach(['CommentHistory','FormHistory','MemberHistory','TableHistory','NativeHistory','CoreStateHistory','AcfHistory','AttachmentHistory','MediaAccess'] as $name){
    require_once __DIR__.'/../src/'.$name.'.php';$class='OzekiResilience\\M1\\'.$name;(new $class())->boot();
}
check($hooks===$beforeHooks);check(get_option('ozeki_resilience_m1_pending')===['old'=>'retained']);
echo "PASS selected recording mode isolates legacy save interceptors and retains old pending data\n";

<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\{ConstructionCapture as Capture,ConstructionPreservation as Preservation,ConstructionJournal as Journal};
$hooks=[];
function add_action($name,$fn,$priority=10,$args=1){$GLOBALS['hooks'][$name][]=$fn;}
function add_filter($name,$fn,$priority=10,$args=1){$GLOBALS['hooks'][$name][]=$fn;}
$options=[];update_option('ozeki_resilience_m1_config',['setup_role'=>'source','protect'=>true]);update_option(Preservation::KEY,['prepared'=>true]);
(new Capture())->boot();
$insert=$hooks['wp_after_insert_post'][0];$delete=$hooks['deleted_post'][0];
foreach(['flamingo_contact','wp_global_styles','wp_navigation'] as $type){
 $p=(object)['post_type'=>$type,'post_status'=>'publish'];$insert(99,$p,true,$p);$delete(99,$p);
 check(get_option(Journal::KEY.'_gap',null)===null,'Excluded derived state stopped inbound preservation');
}
$p=(object)['post_type'=>'flamingo_inbound','post_status'=>'publish'];$insert(100,$p,true,$p);
check(get_option(Journal::KEY.'_gap',null)!==null,'Unrecorded inbound change was hidden');
check(rejects(fn()=>Journal::assertContinuous()),'Existing gap silently cleared');
echo "PASS derived address book excluded; missing inbound operation still holds; existing gap retained\n";

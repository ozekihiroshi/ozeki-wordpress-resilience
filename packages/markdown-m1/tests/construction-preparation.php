<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\{ConstructionPreparation as P,ConstructionJob as J,ConstructionAdmin as A};
$options=[];
check(!P::ready(),'Missing confirmation accepted');
check(rejects(fn()=>(new J($store,'isolated'))->queue([])),'Unprepared queue accepted');
check(rejects(fn()=>(new J($store,'isolated'))->claim()),'Unprepared worker accepted');
check(rejects(fn()=>P::confirm([])),'Incomplete confirmation accepted');
$checks=array_fill_keys(['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready'],'1');
update_option('ozeki_resilience_m1_config',['setup_role'=>'recovery','protect'=>false]);P::confirm($checks);
check(P::ready(),'Valid operator confirmation refused');
$valid=get_option(P::KEY);$changed=$valid;$changed['actor']=999;update_option(P::KEY,$changed);check(!P::ready(),'Other operator accepted');
$changed=$valid;$changed['destination']='elsewhere';update_option(P::KEY,$changed);check(!P::ready(),'Other destination accepted');update_option(P::KEY,$valid);
$s=get_option(P::KEY);$s['confirmed_at']=time()-86401;update_option(P::KEY,$s);check(!P::ready(),'Expired confirmation accepted');
P::confirm($checks);update_option('ozeki_resilience_m1_config',['setup_role'=>'recovery','protect'=>true]);check(!P::ready(),'Protection enabled on destination');
update_option(J::KEY,['state'=>'running','heartbeat_at'=>time()-301,'result_targets'=>['post:1'=>[]]]);
check(J::summary()['state']==='worker_contact_lost','Stale worker displayed as running');
check(J::summary()['items'][0]['registration']==='not_reported','Unknown result fabricated');
$s=get_option(J::KEY);$s['heartbeat_at']=time();update_option(J::KEY,$s);check(J::summary()['state']==='running','Live worker lost');
add_option(J::KEY.'_claim','retain');$s['state']='queued';update_option(J::KEY,$s);check(J::summary()['state']==='claim_outcome_unknown','Claim interruption hidden');
check(get_option(J::KEY.'_claim')==='retain','Claim released');
foreach(['ja','en_US'] as $locale){
    $GLOBALS['test_locale']=$locale;
    foreach(['worker_contact_lost','interrupted'] as $state)check(str_contains(A::stateText($state),'--resume'),'Missing translated continuation');
    $guidance=A::recoveryGuidance();
    check(str_contains($guidance,'--resume'),'Common guidance contradicts continuation');
    check(str_contains($guidance,$locale==='ja'?'最初からやり直す場合':'To start over'),'Restart not distinguished');
    check(str_contains($guidance,$locale==='ja'?'結果不明の登録の繰返しは行いません':'Do not clear claims or repeat registrations with unknown outcomes'),'Duplicate protection lost');
}
echo "PASS preparation expiry/role/protection, stale contact, missing results, retained claims, bilingual labels\n";

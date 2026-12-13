<?php
// Deterministic isolated option-store failures, no WordPress/network required.
require __DIR__.'/construction-operations.php';
define('OWR_CONSTRUCTION_PERSISTENT',true);
use OzekiResilience\M1\{ConstructionJournal as J,ConstructionOperations as O};
$legacy=$options;check(O::read()['entries']!==[],'Persistent journal unavailable');
$options=[];recording_fixture();
$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/posts','body'=>['title'=>'Original']]);
$input=$options[J::key().'_input_1'];
check(O::read()['entries'][0]['state']==='attempting','Pending input missing');
O::finish($n,['response'=>['id'=>31]]);
check($options[J::key().'_input_1']===$input,'Completion rewrote original input');
check(J::status()['state']==='transfer_pending','Local registration called protected');
$first=O::read();$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/posts/31','body'=>['title'=>'Edited']]);
O::finish($n,['response'=>['id'=>31]]);
check(O::read()['entries'][0]===$first['entries'][0],'Later operation changed earlier input/result');
$clean=$options;J::gap('unrecorded_change',['type'=>'post','id'=>31]);$gap=get_option(J::key().'_gap');
J::gap('another_change',['type'=>'post','id'=>32]);
check(get_option(J::key().'_gap')===$gap,'First interruption lost');
check(rejects(fn()=>O::stable()),'Gap allowed a complete baseline');
check(J::status()['state']==='gap','Gap hidden after read/restart');
$options=$clean;add_option(O::KEY.'_lock','other-owner');
check(rejects(fn()=>O::begin('rest',[])),'Concurrent writer accepted');
check(get_option(O::KEY.'_lock')==='other-owner','Other writer lock removed');delete_option(O::KEY.'_lock');
// If recording is temporarily unavailable, the observer reports the gap but
// does not replace WordPress's normal response with a preservation exception.
add_option(O::KEY.'_lock','other-owner');
$observer=new OzekiResilience\M1\ConstructionCapture();
$guard=(new ReflectionMethod($observer,'guarded'))->invoke($observer,'restBefore');
$request=new class extends FixtureJsonRequest {
    function get_method(){return 'POST';}
    function get_route(){return '/wp/v2/pages';}
    function get_json_params(){return ['title'=>'Normal handler must run'];}
};
check($guard(null,null,$request)===null,'Recorder rejected the normal handler');
check(get_option(J::key().'_gap')['reason']==='recording_failed','Recording failure hidden');
$options=$clean;
$options[J::key().'_input_3']=['orphan'=>'uncertain write'];
check(rejects(fn()=>O::read()),'Interrupted head update silently ignored');
$options=$clean;unset($options[J::key().'_input_1']);
check(rejects(fn()=>O::read()),'Missing input silently ignored');
$options=$clean;$options[J::key().'_result_1']['result']['response']['id']=999;
check(rejects(fn()=>O::read()),'Changed completion accepted');
$options=$clean;

// A lost response must not prevent subsequent ordinary requests from saving.
$pending=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/posts/31','body'=>['title'=>'Uncertain']]);
$uncertain=O::read()['entries'][$pending-1];
$observer=new OzekiResilience\M1\ConstructionCapture();
$request=new class extends FixtureJsonRequest {
    function get_method(){return 'POST';}
    function get_route(){return '/wp/v2/posts/32';}
    function get_json_params(){return ['title'=>'Independent update'];}
};
$observer->restBefore(null,null,$request);
$later=count(O::read()['entries']);
check($later===$pending+1,'Later ordinary request not recorded');
O::finish($later,['response'=>['id'=>32]]);
check(O::read()['entries'][$pending-1]===$uncertain,'Unknown outcome changed by later success');
check(O::read()['entries'][$later-1]['state']==='registered','Later completion missing');
check(J::status()['pending']===1,'Unknown outcome hidden');
check(rejects(fn()=>O::stable()),'Incomplete history called fully confirmed');
// A late, actual response completes its own sequence, not the newest request.
O::finish($pending,['response'=>['id'=>31]]);
check(O::stable()['entries'][$later-1]['result']['response']['id']===32,'Late response changed later result');
$options=$clean;
echo "PASS segmented immutable input/result, legacy refusal, sticky gap, lock ownership, orphan/missing/tampered record refusal\n";

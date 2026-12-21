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
check(J::status()['state']==='recorded','Local registration called protected');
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
O::finish($later,['response'=>['id'=>32]],true,['actor'=>7,'method'=>'POST','route'=>'/wp/v2/posts/32','body'=>['title'=>'Independent update']]);
check(O::read()['entries'][$pending-1]===$uncertain,'Unknown outcome changed by later success');
check(O::read()['entries'][$later-1]['state']==='registered','Later completion missing');
check(J::status()['pending']===1,'Unknown outcome hidden');
check(rejects(fn()=>O::stable()),'Incomplete history called fully confirmed');
// A late, actual response completes its own sequence, not the newest request.
O::finish($pending,['response'=>['id'=>31]]);
check(O::stable()['entries'][$later-1]['result']['response']['id']===32,'Late response changed later result');
$options=$clean;
echo "PASS segmented immutable input/result, legacy refusal, sticky gap, lock ownership, orphan/missing/tampered record refusal\n";

$options=[];recording_fixture();
$start=['actor'=>7,'route'=>'/wp/v2/pages','method'=>'POST','body'=>[]];
$accepted=$start;
$accepted['body']=['title'=>'Accepted only'];
$missing=O::start('rest',$start);
$n=O::start('rest',$start);
check(!str_contains(json_encode($options),'Accepted only'),'Early material persisted');
$other=$accepted;
$other['body']['post_ID']='123';
check(rejects(fn()=>O::finish($n,[],true,$other)),'Changed material identity accepted');
O::finish($n,['response'=>['id'=>32]],true,$accepted);
$rows=O::read()['entries'];
check($rows[0]['state']==='attempting' && $rows[1]['input']===$accepted,'Interrupted predecessor blocked accepted material');
check(!str_contains(json_encode($options[J::key().'_input_2']),'Accepted only'),'Start rewritten');
$complete=$options;
unset($options[J::key().'_result_2']);
check(O::read()['entries'][1]['state']==='attempting','Material alone committed');
$options=$complete;
unset($options[J::key().'_material_2']);
check(rejects(fn()=>O::read()),'Missing material accepted');
$options=$complete;
echo "PASS immutable start, accepted material and separate completion\n";

$options=$clean;

// A later operation can finish independently. Full reads still reject corruption.
$journal=O::read();
$anchor=['source'=>'https://example.org/','label'=>'原文'];
foreach([$journal,array_replace($journal,['entries'=>[]]),array_replace($journal,['entries'=>[1=>'gap']]),
         array_replace($journal,['entries'=>[1=>'last',0=>'first']]),array_replace($journal,['entries'=>['key'=>'value']])] as $view){
    $class=\OzekiResilience\M1\ConstructionContract::class;
    check($class::journalHash($view)===$class::hash($view),'Journal digest changed');
    check($class::journalHash($view,$anchor)===$class::hash(['anchor'=>$anchor,'journal'=>$view]),'Binding changed');
}
unset($options[J::key().'_input_1']);
$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/posts','body'=>['title'=>'Independent']]);
O::finish($n,['response'=>['id'=>132]]);
check(J::entry($n)['state']==='registered'&&rejects(fn()=>O::read()),'Old corruption hidden or new save blocked');
$options=$clean;

$upload=['base64'=>base64_encode('synthetic'),'content_type'=>'image/png','content_disposition'=>'attachment; filename="diagram.png"'];
$n=O::begin('rest',['route'=>'/wp/v2/media','body'=>[],'upload'=>$upload]);
O::finish($n,['response'=>['id'=>12],'reference_values'=>['image-url:full'=>'https://fixture.invalid/uploads/diagram.png']]);
$local=$options[J::key().'_input_'.$n];
check($local['media_arguments_from_input']===true&&$local['contract']['arguments']===null,'Small upload duplicated');
check(J::entry($n)['contract']['arguments']===$upload,'Media arguments changed');
$m=O::begin('rest',['method'=>'DELETE','route'=>'/wp/v2/media/12','body'=>[],'query'=>['force'=>'true']]);
O::finish($m,['response'=>['deleted'=>true,'previous'=>['id'=>12]]]);
$past=J::mediaHistory('https://fixture.invalid');
check(isset($past->deletedMedia[12])&&$past->media[12]['image-url:full']==='https://fixture.invalid/uploads/diagram.png','Missing deleted media identity');
echo "PASS operation isolation, compatible digests and media history\n";
$options=$clean;

// Each critical section needs a live acquisition. A failed attempt must never release another writer's lock.
if(!defined('DB_NAME'))define('DB_NAME','fixture');
$previousDb=$wpdb??null;
$wpdb=new class {
    public string $options='fixture_options';
    public array $calls=[];
    public array $answers=['1','1','0','1','1'];
    public function prepare($sql,$name){return [$sql,$name];}
    public function get_var($query){$this->calls[]=$query;return array_shift($this->answers);}
};
try{
    check(rejects(fn()=>J::exclusive(static function(){throw new RuntimeException('worker failure');})),'Exception lost');
    check(rejects(fn()=>J::exclusive(static fn()=>true)),'Busy writer admitted');
    check(J::exclusive(static fn()=>42)===42,'Later writer blocked');
    $acquire='SELECT GET_LOCK(%s, 2)';$release='SELECT RELEASE_LOCK(%s)';
    check(array_column($wpdb->calls,0)===[$acquire,$release,$acquire,$acquire,$release],'Unexpected lock sequence');
    check(count(array_unique(array_column($wpdb->calls,1)))===1,'Lock ownership key changed');
}finally{$wpdb=$previousDb;}
echo "PASS live acquisition, bounded contention, exception release and retry\n";

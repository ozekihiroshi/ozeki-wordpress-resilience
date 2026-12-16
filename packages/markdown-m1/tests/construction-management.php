<?php
require __DIR__.'/construction-persistence.php';
// This transport fixture has no WordPress users. Author selection itself is
// exercised by construction-initial-authors.php, including an empty baseline.
function get_users($args){return [];}
define('OWR_CONSTRUCTION_ISOLATED',true);
require_once __DIR__.'/../src/Store.php';
require_once __DIR__.'/../src/BaselineMaterials.php';
require_once __DIR__.'/../src/ConstructionAdmin.php';
use OzekiResilience\M1\{ConstructionPreservation as P,ConstructionJournal as J,ConstructionOperations as O,ConstructionCapture,ConstructionAdmin,Store};
class ConstructionMemory {
    public array $objects=[];public bool $fail=false;
    function putObject($a){if($this->fail)throw new RuntimeException('offline');if(isset($this->objects[$a['Key']]))throw new RuntimeException('exists');return $this->objects[$a['Key']]=['Body'=>$a['Body'],'VersionId'=>hash('sha256',$a['Body'])];}
    function getObject($a){$v=$this->objects[$a['Key']]??throw new RuntimeException('missing',404);if(isset($a['VersionId'])&&$a['VersionId']!==$v['VersionId'])throw new RuntimeException('version');return $v;}
}
$options=[];$memory=new ConstructionMemory();$store=new Store($memory,['bucket'=>'isolated','prefix'=>'new-stream/']);$s=new P($store,'storage-A');
$files=['content.json'=>json_encode(['tables'=>['posts'=>[]]])];$manifest=['source_url'=>home_url()];
check($s->status()['transfer']==='initial_required','Missing baseline hidden');
update_option(P::key().'_lock','initial-test');
check($s->status()['transfer']==='transfer_running','Initial transfer shown as missing');
delete_option(P::key().'_lock');
$first=$s->initial(fn()=>[$manifest,$files]);$originals=$memory->objects;
check($s->status()['transfer']==='confirmed','Read-back not acknowledged');
check(rejects(fn()=>$s->initial(fn()=>[$manifest,$files])),'Baseline replaced');
$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/posts','body'=>['title'=>'New']]);O::finish($n,['response'=>['id'=>19]]);
check($s->status()['transfer']==='pending','Unsaved operation called confirmed');
$memory->fail=true;check(rejects(fn()=>$s->flush()),'Outage accepted');
check(get_option(P::key())===$first,'Outage advanced confirmed boundary');
$memory->fail=false;$second=$s->flush();$after=$memory->objects;$again=$s->flush();
check($again['commit']===$second['commit']&&$memory->objects===$after,'Retry duplicated or changed objects');
foreach($originals as $key=>$body)check($memory->objects[$key]===$body,'Original overwritten');
check((new P($store,'storage-B'))->status()['transfer']==='destination_changed','Storage change hidden');
$status=$s->status();
check($status['state']==='recorded' && $status['transfer']==='confirmed','Local journal still reports pending after storage confirmation');
check($status['confirmed_through']===1 && $status['commit']===$second['commit'],'Confirmed reference missing');
check(!isset((new P($store,'storage-B'))->status()['commit']),'Foreign reference displayed');
foreach (['through'=>2,'journal_sha256'=>str_repeat('0',64)] as $field=>$value) {
    update_option(P::key(),[$field=>$value]+$second);
    $bad=$s->status();
    check($bad['transfer']==='record_error'&&!isset($bad['commit']),'Unverified reference shown as confirmed');
}
update_option(P::key(),$second);
$observer=new ConstructionCapture();(new ReflectionMethod($observer,'effect'))->invoke($observer,'post',['id'=>19]);
check($s->status()['state']==='gap','Unrecorded change hidden');
$gapCommit=$s->flush();
check($s->status()['state']==='gap' && $s->status()['transfer']==='confirmed','Transfer masked gap');
check((new OzekiResilience\M1\ConstructionTransfer($store))->load($gapCommit['commit'])['interruptions']!==null,'Transfer hid preservation interruption');
$before=$options;ConstructionAdmin::authorize();check($before===$options,'Authorization changed state');
echo "PASS initial and daily confirmation through real Store with memory transport, outage/no acknowledgment, idempotent retry, original preservation, destination binding, unrecorded-change hold\n";
$scheduled=[];
function wp_next_scheduled($name){global $scheduled;return $scheduled[$name]??false;}
function wp_schedule_single_event($when,$name){global $scheduled;$scheduled[$name]=$when;return true;}
function determine_locale(){return $GLOBALS['test_locale']??'en_US';}
update_option('ozeki_resilience_m1_config',['protect'=>false,'setup_role'=>'source']);ConstructionAdmin::scheduleTransfer();
check($scheduled===[],'Protection-off scheduled a transfer');
recording_fixture();ConstructionAdmin::scheduleTransfer();$once=$scheduled;ConstructionAdmin::scheduleTransfer();
check(count($scheduled)===1&&$once===$scheduled,'Duplicate transfer scheduled');
$scheduled=[];update_option('ozeki_resilience_m1_config',['protect'=>true,'setup_role'=>'recovery']);ConstructionAdmin::scheduleTransfer();
check($scheduled===[],'Recovery reader scheduled a write');
$GLOBALS['test_locale']='ja';check(str_contains(ConstructionAdmin::stateText('gap'),'未記録'),'Japanese gap text missing');
$GLOBALS['test_locale']='en_US';check(str_contains(ConstructionAdmin::stateText('gap'),'Unrecorded'),'English gap text missing');
echo "PASS event-driven single transfer, protection-off/recovery refusal, Japanese and English state labels\n";
$options=[];$memory=new ConstructionMemory();$store=new Store($memory,['bucket'=>'isolated','prefix'=>'scope-check/']);$s=new P($store,'scope-A');
$files=['content.json'=>json_encode(['tables'=>['posts'=>[['ID'=>80,'post_type'=>'flamingo_inbound','post_status'=>'publish']],'postmeta'=>[]]])];
$s->initial(fn()=>[$manifest,$files]);$status=$s->status();
check($status['transfer']==='confirmed'&&$status['material_assessment']['state']==='incomplete','Transport success hid incomplete materials');
check($status['material_assessment']['items']['receipt:80']['state']==='missing','Missing initial receipt materials hidden');
$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>'[unknown_command]']]);O::finish($n,['response'=>['id'=>21]]);$s->flush();
check(!$s->status()['operation_contracts_complete'],'Incomplete daily contract called complete preservation');
check($s->status()['material_assessment']['state']==='incomplete','Daily save erased initial limitation');
echo "PASS transport acknowledgment separated from initial/daily material completeness; missing initial materials persist\n";

$options=[];$memory=new ConstructionMemory();$store=new Store($memory,['bucket'=>'isolated','prefix'=>'late-material/']);$s=new P($store,'late-material');
$s->initial(fn()=>[$manifest,$files]);
$identity=['actor'=>7,'route'=>'/wp/v2/posts','method'=>'POST','body'=>[]];
$n=O::start('rest',$identity);
$prior=$s->flush();$snapshot=$memory->objects;
check($s->status()['state']==='outcome_unknown' && $s->status()['transfer']==='confirmed','Transferred pending outcome reported as registered');
$identity['body']=['title'=>'Confirmed after transfer'];
O::finish($n,['response'=>['id'=>51]],true,$identity);
check($s->status()['transfer']!=='confirmed','Late completion incorrectly included in earlier confirmation');
$next=$s->flush();
check($next['commit']!==$prior['commit'] && $s->status()['transfer']==='confirmed','Late owner material not transferred');
foreach($snapshot as $key=>$body)check($memory->objects[$key]===$body,'Pending original overwritten');
echo "PASS accepted material after initial pending transfer\n";

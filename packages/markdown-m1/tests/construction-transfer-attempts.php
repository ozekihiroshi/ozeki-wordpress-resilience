<?php
require __DIR__.'/construction-management.php';
require_once __DIR__.'/../src/Plugin.php';
use OzekiResilience\M1\{ConstructionAdmin as A,ConstructionPreservation as P,ConstructionOperations as O,ConstructionTransferAttempts as T,SetupReadiness,Store};
function add_filter(...$args){}
function add_action(...$args){}
function check_admin_referer($action){}
function wp_unslash($v){return $v;}
function sanitize_text_field($v){return trim(strip_tags($v));}
function admin_url($v=''){return 'https://fixture.invalid/wp-admin/'.$v;}
function wp_safe_redirect($v){throw new LogicException('redirect');}
$wpdb=new class {
 public $options='options';
 function esc_like($v){return $v;}
 function prepare($q,...$args){return $q;}
 function get_col($q){global $options;return array_slice(array_reverse(array_values(array_filter(array_keys($options),fn($k)=>str_starts_with($k,T::KEY.'_start_')))),0,20);}
};
$options=[];$memory=new ConstructionMemory();$config=['bucket'=>'isolated','region'=>'ap-northeast-1','prefix'=>'attempts/','protect'=>true,'setup_role'=>'source','terms_version'=>'2026-10-28'];
update_option('ozeki_resilience_m1_config',$config);$store=new Store($memory,$config);$s=new P($store,SetupReadiness::identity($config));
$s->initial(fn()=>[['source_url'=>home_url()],['content.json'=>json_encode(['tables'=>['posts'=>[]]])]]);A::boot($store);
OzekiResilience\M1\RecordingState::start($config);
$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Ordinary save']]);O::finish($n,['response'=>['id'=>21]]);
$originals=$memory->objects;
update_option(P::key().'_lock','other-worker');A::flushPending();
$busy=T::recent()[0];check($busy['state']==='busy'&&$busy['reason']==='transfer_running','Busy was treated as failure');
check(get_option(P::key().'_lock')==='other-worker','Other transfer unlocked');
// Recording later ordinary requests is independent of the transfer lock.
$next=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Later save']]);O::finish($next,['response'=>['id'=>22]]);
delete_option(P::key().'_lock');$memory->fail=true;A::flushPending();
$failed=T::recent()[0];check($failed['state']==='failed'&&$failed['stage']==='transfer','Failure stage missing');
check(!str_contains(json_encode($failed),'offline'),'Raw exception leaked');
check($s->status()['transfer']==='pending','Failed attempt must leave changes unconfirmed');
$memory->fail=false;A::flushPending();
check(T::recent()[0]['state']==='succeeded','Success missing');
check($s->status()['transfer']==='confirmed','Current storage not confirmed');
check(in_array($failed,T::recent(),true)&&in_array($busy,T::recent(),true),'Prior reasons erased');
// An older notification arriving after success cannot rewrite current state.
$late=T::begin('scheduled',0,1);T::finish($late,'failed','transfer','storage_error');
check($s->status()['transfer']==='confirmed','Delayed failure downgraded confirmed storage');
check(in_array('failed',array_column(T::recent(),'state'),true),'Delayed failure hidden');
foreach($originals as $key=>$value)check($memory->objects[$key]===$value,'Original changed');
foreach(['ja','en_US'] as $locale){$GLOBALS['test_locale']=$locale;check(T::label('busy')!=='busy'&&T::label('storage_error')!=='storage_error','Translation missing');}
foreach(['ja','en_US'] as $locale){
 $GLOBALS['test_locale']=$locale;$text=A::preservationText($s->status());
 $gapText=A::preservationText(['state'=>'gap','transfer'=>'confirmed']);
 check(str_contains($gapText,$locale==='ja'?'未記録の変更':'Changes are missing')&&str_contains($gapText,$locale==='ja'?'新しい初回保存':'new initial save'),'Gap or recovery instruction missing');
 check(!str_contains($gapText,$locale==='ja'?'現在の記録範囲は保存先で確定':'Current recorded range is confirmed'),'Gap shown as complete');
 check(!str_contains($text,$locale==='ja'?'転送待ち':'pending'),'Confirmed range also shown as pending');
 ob_start();T::render(T::recent());$html=ob_get_clean();
 check(str_contains($text,$locale==='ja'?'現在の記録範囲は保存先で確定':'Current recorded range is confirmed'),'Current state absent');
 check(str_contains($html,$locale==='ja'?'今回の転送試行は失敗':'This transfer attempt failed'),'Historical reason absent');
}
$_POST=['operation'=>'flush'];try{A::action();}catch(LogicException $e){check($e->getMessage()==='redirect','Unexpected redirect');}
check(T::recent()[0]['trigger']==='manual'&&T::recent()[0]['state']==='succeeded','Manual entry bypassed recording');
// REST normalizes an angle to float. The stored JSON represents 90.0 as 90.
$same=new ReflectionMethod(P::class,'sameObservation');
foreach([91,90.5,'90',null,false] as $different)check(!$same->invoke(null,['angle'=>90.0],['angle'=>$different]),'Changed angle accepted');
$angle=['src'=>'https://fixture.invalid/x.png','modifiers'=>[['type'=>'rotate','args'=>['angle'=>90.0]]]];
$edit=O::begin('rest',['method'=>'POST','route'=>'/wp/v2/media/12/edit','body'=>$angle]);
O::finish($edit,['response'=>['id'=>31],'reference_values'=>['image-url:full'=>'https://fixture.invalid/edited.png']]);
$s->flush();
$follow=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'After image edit']]);
O::finish($follow,['response'=>['id'=>32]]);
check($s->flush()['through']===$follow,'Integral REST number blocked next transfer');
check(O::read()['entries'][$edit-1]['input']['body']===$angle,'REST input rewritten');
// Real nested calls reproduce cron/manual overlap without threads or S3.
$nested=new class extends ConstructionMemory {
 public bool $inject=false;
 public bool $corrupt=false;private ?string $newCommit=null;
 function putObject($a){
  if($this->inject){$this->inject=false;check($GLOBALS['s']->status()['transfer']==='transfer_running','Active attempt not visible');A::flushPending();check(T::recent()[0]['state']==='busy','Nested transfer not classified');}
  if($this->corrupt&&str_contains($a['Key'],'/commits/'))$this->newCommit=$a['Key'];
  return parent::putObject($a);
 }
 function getObject($a){$r=parent::getObject($a);if($this->corrupt&&$a['Key']===$this->newCommit)$r['Body']='corrupted transport response';return $r;}
};
$nested->objects=$memory->objects;$nestedStore=new Store($nested,$config);A::boot($nestedStore);
$id=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Overlap']]);O::finish($id,['response'=>['id'=>23]]);
$nested->inject=true;A::flushPending();
check($s->status()['transfer']==='confirmed','Concurrent contender stopped active transfer');
check(T::recent()[0]['state']==='busy'&&T::recent()[1]['state']==='succeeded','Attempt outcomes lost');
// A start without an end survives a later request; it is not invented success.
$unfinished=T::begin('scheduled',3,3);check(T::recent()[0]['state']==='result_unknown','Missing end hidden');
check($s->status()['transfer']==='confirmed','Historical missing end downgraded confirmed range');
$n=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Read-back case']]);O::finish($n,['response'=>['id'=>24]]);
$previous=get_option(P::key());$nested->corrupt=true;A::flushPending();$difference=T::recent()[0];
check($difference['state']==='failed'&&$difference['reason']==='readback_mismatch','Read-back mismatch not distinguished');
check(get_option(P::key())===$previous,'Mismatching bytes advanced confirmation');
$nested->corrupt=false;A::flushPending();check($s->status()['transfer']==='confirmed','Retry did not confirm');
check(in_array($difference,T::recent(),true),'Retry erased read-back cause');
echo "PASS transfer busy/failure/success history, stale notice, continued ordinary saves, immutable originals, bilingual labels\n";

<?php
define('ABSPATH',__DIR__.'/');
$options=[];$failKey=null;
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$v,$autoload=false){if($GLOBALS['failKey']===$k)return false;$GLOBALS['options'][$k]=$v;return true;}
require __DIR__.'/../src/RecordingState.php';
require __DIR__.'/../src/ConstructionPreservation.php';
require __DIR__.'/../src/SetupReadiness.php';
use OzekiResilience\M1\{RecordingState as R,ConstructionPreservation as P,ConstructionJournal as J,ConstructionStream as S};
function verify($v,$message){if(!$v)throw new RuntimeException($message);}
function fails($fn){try{$fn();}catch(RuntimeException $e){return;}throw new RuntimeException('Expected failure');}
$key='ozeki_resilience_m1_config';
$c=['bucket'=>'fixture','region'=>'ap-northeast-1','prefix'=>'trial/','owner'=>'','setup_role'=>'source','protect'=>true,'terms_version'=>'2026-10-28'];
$options[$key]=$c;$options[R::KEY]=['stream'=>S::id(),'binding'=>R::binding($c),'at'=>'original-start'];
$options[P::key()]=['binding'=>R::binding($c),'commit'=>['fixture'=>true]];
$original=$options;$candidate=$c+['retention_days'=>7];
fails(fn()=>R::saveSettings($candidate,function()use($original){verify(R::recording()&&$GLOBALS['options']===$original,'Protection changed during S3 check');throw new RuntimeException('S3 offline');}));
verify($options===$original&&R::recording(),'S3 failure changed protection');
$failKey=$key;fails(fn()=>R::saveSettings($candidate,fn()=>verify(R::recording(),'Protection lost during settings save')));
verify($options===$original&&R::recording(),'Settings write failure changed protection or start marker');
$failKey=null;
R::saveSettings($candidate,fn()=>verify(R::recording(),'Protection lost during successful check'));
verify(R::recording()&&$options[$key]===$candidate&&$options[R::KEY]===$original[R::KEY],'Protected re-save failed');
$changed=$candidate;$changed['prefix']='other/';$before=$options;
fails(fn()=>R::saveSettings($changed,fn()=>throw new RuntimeException('Must reject before S3')));
verify($options===$before&&R::recording(),'Mismatched baseline changed protection');
fails(fn()=>R::saveSettings($candidate,function()use($key){$GLOBALS['options'][$key]['retention_days']=12;}));
verify($options[$key]['retention_days']===12&&R::recording(),'Concurrent settings were overwritten');
$paused=$options[$key];$paused['protect']=false;R::saveSettings($paused,fn()=>throw new RuntimeException('Explicit pause must not require S3'));
verify(!R::recording(),'Explicit pause ignored');
$options[J::key().'_gap']=['at'=>'preserved-gap'];$before=$options;
fails(fn()=>R::saveSettings($candidate,fn()=>null));verify($options===$before,'Failed restart erased gap');
unset($options[J::key().'_gap']);$before=$options;$failKey=R::KEY;
fails(fn()=>R::saveSettings($candidate,fn()=>null));verify($options===$before&&!R::recording(),'Failed start enabled protection');
$failKey=null;R::saveSettings($candidate,fn()=>null);verify(R::recording(),'Explicit start failed');
$options[R::KEY]=[];$before=$options;
fails(fn()=>R::saveSettings($candidate,fn()=>throw new RuntimeException('No S3 access for inconsistent state')));
verify($options===$before&&!R::recording(),'Stale on-flag became active before settings commit');
echo "PASS S3 failure, settings-write failure, uninterrupted protected re-save, baseline mismatch, concurrent settings, explicit pause, gap retention, failed/successful start\n";

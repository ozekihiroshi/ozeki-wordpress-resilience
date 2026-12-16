<?php
/** Fast material-contract regression. No WordPress, S3 or destination writes. */
define('ABSPATH',__DIR__.'/');
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}
function is_serialized($x){return is_string($x)&&preg_match('/^(a|s|b|i|d|N|O):/',$x);}
function sanitize_key($s){return preg_replace('/[^a-z0-9_\-]/','',strtolower($s));}
function wp_kses_post($s){if($s!=='')throw new RuntimeException('HTML is outside this material test');return '';}
function must($x,$why){if(!$x)throw new RuntimeException($why);}
require_once __DIR__.'/../src/FlamingoReconstruction.php';
use OzekiResilience\M1\FlamingoReconstruction as F;
$manifest=['source_url'=>'https://source.invalid','through'=>8,'software_inventory'=>['plugins'=>[
 'contact-form-7/wp-contact-form-7.php'=>['version'=>'6.2.5'],'flamingo/flamingo.php'=>['version'=>'2.6.4']]]];
$values=['_fields'=>['details'=>'','zero'=>''],'_field_details'=>"C:\\docs\\x\n日本語", '_field_zero'=>'0',
 '_subject'=>'Inquiry','_from'=>'Test <a@example.invalid>','_from_name'=>'Test','_from_email'=>'a@example.invalid',
 '_submission_status'=>'mail_sent','_meta'=>['post_id'=>75],'_akismet'=>null,'_recaptcha'=>null,'_spam_log'=>[],
 '_consent'=>['accepted'=>true],'_hash'=>hash('sha256','receipt')];
$d=['tables'=>['posts'=>[
 ['ID'=>75,'post_type'=>'wpcf7_contact_form','post_status'=>'publish'],
 ['ID'=>80,'post_type'=>'flamingo_inbound','post_status'=>'publish','post_date_gmt'=>'2026-11-20 01:02:03']],
 'postmeta'=>[['post_id'=>75,'meta_key'=>'_flamingo','meta_value'=>serialize(['channel'=>7])]],
 'terms'=>[['term_id'=>7,'slug'=>'technical']], 'term_taxonomy'=>[['term_taxonomy_id'=>9,'term_id'=>7,'taxonomy'=>'flamingo_inbound_channel']],
 'term_relationships'=>[['object_id'=>80,'term_taxonomy_id'=>9]]]];
foreach($values as $k=>$v)$d['tables']['postmeta'][]=['post_id'=>80,'meta_key'=>$k,'meta_value'=>is_array($v)?serialize($v):$v];
$files=['content.json'=>wp_json_encode($d)];$before=$files;
$p=F::initialPlan($manifest,$files);$r=$p['receipts'][0];
must(!$p['held']&&count($p['receipts'])===1,'Initial state incorrectly requires later inputs');
must($files===$before,'Original changed');
must($r['registration_basis']==='initial-state'&&$r['form_origin_id']===75,'Initial basis/channel lost');
must($r['expected']['fields']['details']===$values['_field_details']&&$r['expected']['fields']['zero']==='0','Saved value changed');
must($r['expected']['akismet']===''&&$r['expected']['recaptcha']==='','WP null default differs');
must($r['expected']['received_gmt']==='2026-11-20 01:02:03'&&$r['expected']['posted_data_hash']===$values['_hash'],'Timestamp/hash lost');
must(hash('sha256',$r['input_json'])===$r['input_sha256'],'Prepared arguments lack integrity');
foreach(['_field_details','_hash'] as $missing){
 $bad=$d;$bad['tables']['postmeta']=array_values(array_filter($bad['tables']['postmeta'],fn($m)=>$m['meta_key']!==$missing));
 must(isset(F::initialPlan($manifest,['content.json'=>wp_json_encode($bad)])['held'][80]),'Missing '.$missing.' accepted');
}
$bad=$d;$bad['tables']['term_relationships']=[];
must(isset(F::initialPlan($manifest,['content.json'=>wp_json_encode($bad)])['held'][80]),'Missing channel guessed');
$bad=$manifest;unset($bad['software_inventory']);
must(isset(F::initialPlan($bad,$files)['held'][80]),'Dependency evidence missing but accepted');
try{F::recorded(['operation'=>'flamingo-add','state'=>'rejected'],'https://source.invalid',1,'unused',true);throw new LogicException('Rejected operation accepted');}catch(RuntimeException $e){}
require_once __DIR__.'/../src/ConstructionSourceAssessment.php';
require_once __DIR__.'/../src/ConstructionInitialReferences.php';
$a=OzekiResilience\M1\ConstructionSourceAssessment::inspect($files,[],$manifest);
must($a['items']['receipt:80']['state']==='supported','Save-time assessment still requires operation log');
echo "PASS initial saved values, timestamp, channel, hash, unchanged material; missing fields/channel/dependencies held; rejected operation refused; initial assessment separated\n";

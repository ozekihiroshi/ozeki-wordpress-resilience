<?php
// Exercise the real transfer -> queue -> plan -> preflight boundary, not a premade plan.
require __DIR__.'/construction-preflight.php';
use OzekiResilience\M1\{ConstructionJob as Job,ConstructionOperations as Ops,ConstructionTransfer as Transfer,AcfMaterials,CoreMaterials,ConstructionInitialReferences};
function is_serialized($v){return false;}
function wp_kses_post($v){return $v;}
function wp_strip_all_tags($v){return strip_tags($v);}
$mode=$argv[1]??'normal';
if($mode!=='missing'){function acf_get_field_groups(){return [];}}
if($mode==='pro')define('ACF_PRO',true);
function acf_get_setting($key){return $GLOBALS['acf_version']??'2.0';}
function acf_prepare_internal_post_type_for_export($group,$type){$GLOBALS['exports']++;return $group;}
require_once __DIR__.'/../src/AcfMaterials.php';
require_once __DIR__.'/../src/CoreMaterials.php';
$options=[];$GLOBALS['uploads_writable']=true;$GLOBALS['exports']=0;
$memory=new ConstructionMemory();$store=new OzekiResilience\M1\Store($memory,['bucket'=>'isolated','prefix'=>'acf-preparation/']);
$post=['ID'=>10,'post_type'=>'page','post_status'=>'publish','post_author'=>0,'post_name'=>'independent','post_title'=>'Independent page','post_content'=>'Text','post_excerpt'=>''];
$post+=['post_parent'=>0,'post_password'=>'','post_date'=>'2026-12-07 00:00:00','post_date_gmt'=>'2026-12-06 15:00:00','comment_status'=>'closed','ping_status'=>'closed'];
$group=['key'=>'group_example','location'=>[[['param'=>'post_type','operator'=>'==','value'=>'page']]],'fields'=>[['key'=>'field_example','name'=>'example','type'=>'text']]];
$data=['update_contract'=>CoreMaterials::SCHEMA,'tables'=>['posts'=>[$post],'postmeta'=>[],'terms'=>[],'term_taxonomy'=>[],'term_relationships'=>[]],'options'=>[], 'acf'=>['version'=>'2.0','acf_definitions'=>[$group],'posts'=>[]]];
$material=ConstructionInitialReferences::material($post,null,'',['media'=>[],'links'=>[],'navigation'=>[]]);
$files=['content.json'=>json_encode($data),ConstructionInitialReferences::PATH=>json_encode(['schema'=>'owr-construction-initial-references-3','media'=>[],'contents'=>[10=>$material]])];
$manifest=['source_url'=>'https://source.invalid','source_upload_url'=>'https://source.invalid/uploads','through'=>0,'software_inventory'=>['plugins'=>[AcfMaterials::PLUGIN=>['version'=>'2.0']]]];
$packet=Ops::initialSave(fn()=>[$manifest,$files]);
$ref=(new Transfer($store))->flush($packet,Ops::stable());
$originals=$memory->objects;
foreach($mode==='normal'?['inactive','version-differs','ready']:[$mode] as $case){
    delete_option(Job::KEY);delete_option(Job::KEY.'_claim');
    update_option('ozeki_resilience_m1_config',['setup_role'=>'recovery','protect'=>false]);
    OzekiResilience\M1\ConstructionPreparation::confirm(array_fill_keys(['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready'],'1'));
    update_option('active_plugins',$case==='inactive'?[]:[AcfMaterials::PLUGIN]);
    $GLOBALS['acf_version']=$case==='version-differs'?'3.0':'2.0';
    $before=$GLOBALS['exports'];$job=new Job($store,'acf-preparation');
    check($job->queue($ref)['state']==='queued','ACF preparation blocked independent queue: '.$case);
    $preview=$job->preview();$claimed=$job->claim();$plan=$claimed['plan'];
    check(isset($plan['result_targets']['publish:10'])&&!isset($plan['deferred']['publish:10']),'Independent page lost: '.$case);
    if($case==='ready')check($GLOBALS['exports']>$before&&!isset($plan['deferred']['acf'])&&$plan['acf']['groups']===[$group],'Prepared exporter not used');
    else check($GLOBALS['exports']===$before&&isset($plan['deferred']['acf'])&&$preview['material_findings']['acf'],'Unprepared exporter invoked or ACF hold hidden');
    check($memory->objects===$originals,'Queue changed originals');
}
echo "PASS real queue/preview/claim with ACF inactive, mismatched and prepared; independent page retained, original bytes unchanged\n";
if(in_array('--plan',$argv,true))echo 'PLAN '.json_encode($plan)."\n";

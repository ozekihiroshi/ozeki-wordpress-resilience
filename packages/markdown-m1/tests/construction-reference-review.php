<?php
require __DIR__.'/construction-management.php';
require_once __DIR__.'/../src/ConstructionFollow.php';
use OzekiResilience\M1\{ConstructionInitialReferences as I,ConstructionReferenceReview as R,ConstructionContract as C,ConstructionTransfer as T,ConstructionOperations as Ops,ConstructionFollow as F,Store as ReviewStore};
$options=[];$start=microtime(true);
$raw='<a href="https://fixture.invalid/manual/#section">Original</a>';
$posts=[['ID'=>1,'post_type'=>'page','post_status'=>'publish','post_content'=>$raw,'post_excerpt'=>''],['ID'=>2,'post_type'=>'page','post_status'=>'publish','post_content'=>'Manual','post_excerpt'=>'']];
$context=['media'=>[],'links'=>['https://fixture.invalid/manual/'=>['type'=>'post-url','id'=>2]],'offline'=>true];
$m=I::material($posts[0],null,'',$context);$m['contract']['spans']=[];$m['contract_sha256']=C::hash($m['contract']);
$m2=I::material($posts[1],null,'',$context);
$files=['content.json'=>wp_json_encode(['tables'=>['posts'=>$posts,'users'=>[['ID'=>7]],'postmeta'=>[]]]),I::PATH=>wp_json_encode(['schema'=>'owr-construction-initial-references-3','media'=>[],'links'=>$context['links'],'contents'=>['1'=>$m,'2'=>$m2]])];
$packet=Ops::initialSave(fn()=>[['source_url'=>home_url()],$files]);$j=Ops::read();
$memory=new ConstructionMemory();$store=new ReviewStore($memory,['bucket'=>'isolated','prefix'=>'review-loop/']);$transfer=new T($store);
$ref=$transfer->flush($packet,$j);$kit=$transfer->load($ref);$review=$kit['reference_review'];
check($review['state']==='complete'&&$review['before']['content:1']===['reference_capture_incomplete'],'Missing reference not acquired and rechecked');
check(count($review['additions'])===1&&$review['additions'][0]['method']==='known-syntax-and-preserved-reference-inventory-v1','Acquisition provenance missing');
check($kit['files']===$files&&$kit['journal']===$j,'Original changed during enrichment');
foreach (['contents','links','navigation'] as $section) {
    $invalidPacket=$packet;
    $index=json_decode($files[I::PATH],true);
    foreach (['damaged', $section==='contents' ? ['1'=>'damaged','2'=>$m2] : ['invalid'=>'damaged']] as $damaged) {
    $index[$section]=$damaged;
    $invalidPacket['files'][I::PATH]=wp_json_encode($index);
    $before=$invalidPacket;
    $diagnostic=R::run($invalidPacket,$j);
    check($diagnostic['state']==='incomplete' && $diagnostic['after']['initial:'.$section]===['invalid_initial_reference_section'],'Missing section diagnostic');
    if ($section==='contents') check((bool)$diagnostic['after']['content:1'],'Missing affected page');
    else check($diagnostic['after']['content:2']===[],'Independent page held');
    check($before===$invalidPacket && R::run($packet,$j)['state']==='complete','Damaged section changed original or blocked next review');
    }
}
$prepared=F::initial($kit['effective_initial_references']['contents']['1'],['post-url:2'=>'https://target.invalid/new/']);
check($prepared['arguments']['content']==='<a href="https://target.invalid/new/#section">Original</a>','Reader did not follow saved supplement');
$beforeObjects=$memory->objects;check($transfer->flush($packet,$j)===$ref&&$beforeObjects===$memory->objects,'Retry changed preserved records');
// Daily preservation passes the same pipeline. No live lookup is provided.
$n=Ops::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages/1','body'=>['content'=>$raw]]);Ops::finish($n,['response'=>['id'=>1]]);
$daily=Ops::read();$dailyRef=$transfer->flush($packet,$daily);$dailyKit=$transfer->load($dailyRef);
check($dailyKit['reference_review']['state']==='complete','Daily missing reference unresolved');
check($dailyKit['journal']===$daily,'Daily original changed');
$q=F::prepare($dailyKit['effective_tail'][0],0,['post:1'=>101,'post-url:2'=>'https://target.invalid/new/']);
check(str_contains($q['arguments']['content'],'new/#section'),'Daily supplement unused');
foreach($beforeObjects as $k=>$v)check($memory->objects[$k]===$v,'Earlier preservation overwritten');
// Unknown acquisition remains explicit; do not invent an ID or skip the item.
$n=Ops::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages/1','body'=>['content'=>'<a href="https://fixture.invalid/unknown/">Unknown</a>']]);Ops::finish($n,['response'=>['id'=>1]]);
$held=$transfer->load($transfer->flush($packet,Ops::read()));check($held['reference_review']['state']==='incomplete'&&$held['reference_review']['after']['operation:2'],'Unknown reference declared complete');
// Later metadata cannot repair a reference before its recorded registration.
$n=Ops::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Later']]);Ops::finish($n,['response'=>['id'=>88],'reference_values'=>['post-url'=>'https://fixture.invalid/unknown/']]);
$ordered=$transfer->load($transfer->flush($packet,Ops::read()));check($ordered['reference_review']['after']['operation:2'],'Future registration used retroactively');
$tampered=$dailyKit['reference_review'];$tampered['binding']='changed';check(rejects(fn()=>R::effective($dailyKit,$tampered)),'Detached supplement accepted');
$oldCommit=json_decode($store->get($ref),true);$oldCommit['schema']='owr-construction-commit-experiment-1';unset($oldCommit['reference_review']);
$legacyKey=dirname($ref['key']).'/'.hash('sha256',ReviewStore::json($oldCommit)).'.json';
$legacy=$transfer->load($store->put($legacyKey,ReviewStore::json($oldCommit),'application/json'));check(!isset($legacy['reference_review']),'Old record silently enriched on read');
check(json_decode($store->get($ref),true)['schema']==='owr-construction-commit-experiment-3','Old reader would silently ignore unknown-outcome observations');
class FailedReviewTransport extends ConstructionMemory {
 function putObject($args){if(str_contains($args['Key'],'/reference-reviews/'))throw new RuntimeException('Review upload interrupted');return parent::putObject($args);}
}
$failed=new FailedReviewTransport();$failedTransfer=new T(new ReviewStore($failed,['bucket'=>'isolated','prefix'=>'failed-review/']));
check(rejects(fn()=>$failedTransfer->flush($packet,$j)),'Review upload failure acknowledged');
check((bool)$failed->objects&&!array_filter(array_keys($failed->objects),static fn($k)=>str_contains($k,'/commits/')),'Originals lost or commit created after review failure');
$missing=$packet;$missing['files'][I::PATH]=wp_json_encode(['schema'=>'owr-construction-initial-references-3','media'=>[],'contents'=>[]]);
check(R::run($missing,$j)['state']==='incomplete','Absent contracts declared complete');
$hashFiles=$files;$hashRefs=json_decode($files[I::PATH],true);$hashPost=$posts[0];$hashPost['post_content']='[contact-form-7 id="abc1234"]';
$hashMaterial=I::material($hashPost,null,'',$context+['form_hashes'=>['abc1234'=>2]]);
$hashRefs['contents']['1']=$hashMaterial;$hashFiles[I::PATH]=wp_json_encode($hashRefs);$hashPacket=$packet;$hashPacket['files']=$hashFiles;
check(R::run($hashPacket,$j)['state']==='complete','Recorded CF7 hash required a live lookup');
$conflict=$m;$conflict['contract']['spans']=[['path'=>['content'],'offset'=>9,'length'=>31,'literal'=>'wrong','type'=>'post-url','id'=>999]];
$conflict['contract_sha256']=C::hash($conflict['contract']);$hashRefs['contents']['1']=$conflict;$hashPacket['files'][I::PATH]=wp_json_encode($hashRefs);
check(R::run($hashPacket,$j)['state']==='incomplete','Conflicting evidence accepted');
echo wp_json_encode(['save_check_add_recheck'=>true,'initial_and_daily'=>true,'originals_unchanged'=>true,'unknown_and_future_reference_held'=>true,'provenance_recorded'=>true,'seconds'=>round(microtime(true)-$start,4)])."\n";

// Ordinary WordPress sample-page navigation is not a missing content object.
function admin_url(){return $GLOBALS['navigation_admin']??'https://fixture.invalid/wp/wp-admin/';}
$raw='<a href="https://fixture.invalid/wp/wp-admin/#start">Dashboard</a>';
$p=['ID'=>3,'post_type'=>'page','post_status'=>'publish','post_content'=>$raw,'post_excerpt'=>''];
$nav=I::material($p,null,'',['media'=>[],'links'=>[]]);
check($nav['contract']['coverage']==='complete'&&$nav['input']['content']===$raw,'Navigation changed original or held');
check($nav['contract']['spans'][0]['type']==='wordpress-url','Navigation not typed at source');
$GLOBALS['navigation_admin']='https://target.invalid/core/wp-admin/';
$q=F::initial($nav,[]);
check($q['arguments']['content']==='<a href="https://target.invalid/core/wp-admin/#start">Dashboard</a>','Recorded navigation not resolved through core');
$GLOBALS['navigation_admin']='https://fixture.invalid/wp/wp-admin/';
foreach(['https://fixture.invalid/wp/wp-admin/?action=delete','https://fixture.invalid/wp/wp-admin-extra/','https://fixture.invalid/wp-admin/','https://fixture.invalid/wp/wp-admin/edit.php'] as $url){
 $p['post_content']='<a href="'.$url.'">Link</a>';
 check(I::material($p,null,'',['media'=>[],'links'=>[]])['contract']['coverage']==='incomplete','Similar/action URL admitted');
}
$p['post_content']='<a href="https://fixture.invalid.attacker.invalid/wp/wp-admin/">Outside</a>';
$outside=I::material($p,null,'',['media'=>[],'links'=>[]]);check(!$outside['contract']['spans'],'External origin treated as local navigation');
$p['post_content']=$raw;
$old=I::material($p,null,'',['media'=>[],'links'=>[],'offline'=>true]);check($old['contract']['coverage']==='incomplete','Offline review guessed navigation');
$navFiles=['content.json'=>wp_json_encode(['tables'=>['posts'=>[$p],'users'=>[],'postmeta'=>[]]]),I::PATH=>wp_json_encode(['schema'=>'owr-construction-initial-references-3','media'=>[],'contents'=>['3'=>$old]])];
$navPacket=['manifest'=>['source_url'=>home_url()],'files'=>$navFiles,'construction_anchor'=>$packet['construction_anchor']];
$review=R::run($navPacket,$j);
check($review['state']==='complete'&&$review['additions'][0]['added'][0]['type']==='wordpress-url','Source review did not record navigation supplement');
check($navPacket['files']===$navFiles,'Source acquisition changed originals');
$navPacket['manifest']['source_url']='https://other.invalid';check(R::run($navPacket,$j)['state']==='incomplete','Different source used current admin URL');
echo "PASS source navigation, unchanged original, exact boundary and destination core URL\n";
require_once __DIR__.'/../src/ConstructionReadiness.php';
$navPacket['manifest']['source_url']=home_url();
$p['post_author']='0';$navPacket['files']['content.json']=wp_json_encode(['tables'=>['posts'=>[$p],'users'=>[],'postmeta'=>[]]]);
$navPacket['files'][OzekiResilience\M1\ConstructionSourceAssessment::PATH]=wp_json_encode(OzekiResilience\M1\ConstructionSourceAssessment::inspect($navPacket['files']));
$options=[];$navPacket=Ops::initialSave(fn()=>[$navPacket['manifest'],$navPacket['files']]);
$navKit=$transfer->load($transfer->flush($navPacket,Ops::read()));
check(OzekiResilience\M1\ConstructionReadiness::inspect($navKit)['blocking']===[],'Preparation ignored source-written supplement');
unset($navKit['effective_initial_references']);
check((bool)OzekiResilience\M1\ConstructionReadiness::inspect($navKit)['blocking'],'Preparation invented supplement when absent');
echo "PASS preparation consumes verified saved supplement; absence remains held\n";
$n=Ops::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages/3','body'=>['content'=>$raw]]);Ops::finish($n,['response'=>['id'=>3]]);
$entry=Ops::read()['entries'][0];check($entry['contract']['coverage']==='complete','Daily navigation not recorded');
$GLOBALS['navigation_admin']='https://target.invalid/core/wp-admin/';
$followed=F::prepare($entry,0,['post:3'=>103]);
check($followed['arguments']['content']==='<a href="https://target.invalid/core/wp-admin/#start">Dashboard</a>','Daily navigation not followed');
echo "PASS initial and daily navigation use the same saved reference kind\n";

// Recheck only captured source input. Never suppress another incomplete reason.
use OzekiResilience\M1\ReferenceState;
foreach(['','new API key',null,[],0] as $value){
    $c=['endpoint'=>'members.profile','arguments'=>['body'=>['new_application_password_name'=>$value]],'coverage'=>'incomplete','reasons'=>['Unclassified input field: new_application_password_name']];
    $next=R::extendWithState($c,new ReferenceState(home_url()));
    check(($next['coverage']==='complete')===($value===''),'Application credential boundary widened');
    check($next['arguments']===$c['arguments'],'Profile source input altered');
}
$c['arguments']['body']['new_application_password_name']='';$c['reasons'][]='Unclassified input field: custom';
check(R::extendWithState($c,new ReferenceState(home_url()))['coverage']==='incomplete','Other profile input silently accepted');
$c=['endpoint'=>'/contact-form-7/v1/contact-forms','arguments'=>['additional_settings'=>'flamingo_subject: "Technical inquiry"'],'coverage'=>'incomplete','reasons'=>['safety:form_setting_requires_review']];
$next=R::extendWithState($c,new ReferenceState(home_url()));check($next['coverage']==='complete'&&$next['arguments']===$c['arguments'],'Literal form input not rechecked unchanged');
echo "PASS unchanged input review, empty profile control and nonempty credential refusal\n";
$url='https://fixture.invalid/?page_id=8';
$c=['endpoint'=>'members.settings','arguments'=>['body'=>['wpmem_admin_a'=>'update_settings','wpmem_settings_logpage'=>'8','wpmem_settings_logurl'=>$url]],'spans'=>[],'coverage'=>'incomplete','reasons'=>['Member URL requires a source URL contract: logurl']];
foreach([['type'=>'post-url','id'=>8],['type'=>'post-url','id'=>9],null] as $ref){
 $next=R::extendWithState($c,new ReferenceState(home_url(),links:$ref?[$url=>$ref]:[]));
 check(($next['coverage']==='complete')===($ref!==null&&$ref['id']===8),'Member page URL reference inferred or mismatched');
 check($next['arguments']===$c['arguments'],'Member settings input changed');
 if($next['coverage']==='complete')check($next['spans'][0]['literal']===$url&&$next['spans'][0]['id']===8,'Paired URL not recorded');
}
echo "PASS paired member page URLs require exact preceding source reference; original unchanged\n";
$next=R::extendWithState($c,new ReferenceState(home_url(),links:[$url=>['type'=>'post-url','id'=>8]]));
$next['target']=null;$next['references']=[['path'=>['body','wpmem_settings_logpage'],'type'=>'post','id'=>8]];
$args=(new ReflectionMethod(F::class,'arguments'))->invoke(null,$next,['post:8'=>108,'post-url:8'=>'https://target.invalid/?page_id=108'],0);
check($args['arguments']['body']['wpmem_settings_logpage']===108&&$args['arguments']['body']['wpmem_settings_logurl']==='https://target.invalid/?page_id=108','Generic recorded reference following differs');
echo "PASS member selector and URL follow normal returned identities through existing resolver\n";

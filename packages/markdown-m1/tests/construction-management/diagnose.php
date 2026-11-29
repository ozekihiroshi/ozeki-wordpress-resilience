<?php
// Read-only isolated diagnostic, never applies a plan or edits the journal.
use OzekiResilience\M1\{ConstructionAdmin,ConstructionTransfer,ConstructionReadiness,ConstructionBundle,ConstructionSafety};
try {
 $ref=json_decode(file_get_contents($args[0]),true,512,JSON_THROW_ON_ERROR);
 $kit=(new ConstructionTransfer(ConstructionAdmin::store()))->load($ref);
 $plan=ConstructionBundle::plan($kit);
 try{OzekiResilience\M1\ConstructionJob::requirePreparedSoftware($kit);$dependencies='ready';}catch(Throwable $e){$dependencies=$e->getMessage();}
 echo wp_json_encode(['dependencies'=>$dependencies,'readiness'=>ConstructionReadiness::inspect($kit),'holds'=>$plan['held'],'table_holds'=>$plan['tables']['held'],'form_holds'=>$plan['forms']['held'],'acf_holds'=>$plan['acf']['held']??[],'member_holds'=>$plan['members']['held']??[],'safety'=>ConstructionSafety::inspect($plan)]);
}catch(Throwable $e){echo wp_json_encode(['error'=>$e->getMessage()]);}

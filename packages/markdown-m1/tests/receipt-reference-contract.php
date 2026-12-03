<?php
use OzekiResilience\M1\FlamingoReconstruction as F;
require __DIR__.'/flamingo-initial-contract.php';
$next=$d;$next['tables']['postmeta']=array_values(array_filter($next['tables']['postmeta'],fn($m)=>$m['meta_key']!=='_flamingo'));
$next['flamingo_relationships']=['schema'=>'owr-flamingo-relationships-1','receipts'=>['80'=>['receipt_id'=>80,'form_id'=>75,'channel_id'=>7]]];
$raw=wp_json_encode($next);$plan=F::initialPlan($manifest,['content.json'=>$raw]);
must(!$plan['held']&&$plan['receipts'][0]['form_origin_id']===75,'Explicit normal registration relationship not consumed');
must(wp_json_encode($next)===$raw,'Original changed');
foreach(['form_id'=>999,'channel_id'=>999,'receipt_id'=>999] as $key=>$bad){$broken=$next;$broken['flamingo_relationships']['receipts']['80'][$key]=$bad;must(isset(F::initialPlan($manifest,['content.json'=>wp_json_encode($broken)])['held'][80]),'Broken relationship accepted: '.$key);}
$conflict=$d;$conflict['flamingo_relationships']=$next['flamingo_relationships'];$conflict['flamingo_relationships']['receipts']['80']['form_id']=999;
must(isset(F::initialPlan($manifest,['content.json'=>wp_json_encode($conflict)])['held'][80]),'Conflicting relationship ignored');
echo "PASS explicit receipt relation, missing and conflicting references, old material compatibility\n";

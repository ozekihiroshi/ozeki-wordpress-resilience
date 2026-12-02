<?php
// Reuse the established lossless materials fixture, without a second dataset.
require __DIR__.'/separated-assets.php';
use OzekiResilience\M1\BaselineMaterials;

$s3->fail=null;
$baseline=new BaselineMaterials($store);
$before=$s3->objects;
$point=$baseline->save($files,$manifest);
[$baselineManifest,$baselineFiles]=$baseline->load($point['manifest']);
check($baselineFiles===$files,'Extracted baseline changed original material or structure');
foreach($before as $key=>$value)check($s3->objects[$key]===$value,'Baseline overwrote existing evidence');
[$legacyManifest,$legacyFiles]=$site->load($point['manifest']);
check($legacyManifest===$baselineManifest&&$legacyFiles===$baselineFiles,'Readers disagree on the same saved materials');
foreach(['restore','checkpoint','reconstructNative','reconstructionMaterials'] as $method)
    check(!method_exists($baseline,$method),'Material reader owns a reconstruction entry');
$resource=reset($baselineManifest['resources']);
$saved=$s3->objects;
$s3->objects['trial/'.$resource['key']]['Body']='corrupted';
reject(fn()=>$baseline->load($point['manifest']));
$s3->objects=$saved;
echo "PASS extracted baseline: same original bytes/structure, matching readers, preserved evidence, corruption rejection, no reconstruction entry\n";

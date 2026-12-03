<?php
use OzekiResilience\M1\ConstructionReferenceReview as R;
require __DIR__.'/construction-reference-review.php';
$memberFiles=$files;$data=json_decode($memberFiles['content.json'],true);
$data['tables']['users']=[];$data['membership']=['users'=>['7'=>['user'=>['ID'=>'7','user_login'=>'reader','user_email'=>'reader@example.invalid'],'meta'=>[]]]];
$memberFiles['content.json']=wp_json_encode($data);$memberPacket=$packet;$memberPacket['files']=$memberFiles;
unset($memberPacket['files']['construction/authors.json']);
$memberJournal=$daily;$memberJournal['entries']=[$daily['entries'][0]];
$memberJournal['entries'][0]['contract']['arguments']['author']=7;
$memberJournal['entries'][0]['contract']['references'][]=['path'=>['author'],'type'=>'user','id'=>7];
$memberReview=R::run($memberPacket,$memberJournal);
check($memberReview['state']==='complete','Saved membership ignored by reference inventory');
unset($data['membership']['users']['7']);$memberPacket['files']['content.json']=wp_json_encode($data);
check(R::run($memberPacket,$memberJournal)['state']==='incomplete','Actually missing user accepted');
echo "PASS preserved member reference and genuinely missing member\n";

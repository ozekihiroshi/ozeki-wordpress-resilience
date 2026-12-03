<?php
require __DIR__.'/construction-reference-review.php';
$n=OzekiResilience\M1\ConstructionOperations::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Historical']]);
OzekiResilience\M1\ConstructionOperations::finish($n,['response'=>['id'=>26],'reference_values'=>['image-url:full'=>'https://fixture.invalid/old.png']]);
$entry=['state'=>'registered','contract'=>['endpoint'=>'wordpress.media-upload'],'result'=>['response'=>['id'=>26],'reference_values'=>['image-url:full'=>'https://fixture.invalid/old.png']]];
[$current]=OzekiResilience\M1\ConstructionEmbeds::buildEvaluationContext(['source_url'=>home_url(),'media'=>[26=>['image-url:full'=>'https://fixture.invalid/new.png']],'recorded_operations'=>[$entry]]);
check($current->findImageByUrl('https://fixture.invalid/new.png')!==null&&$current->findImageByUrl('https://fixture.invalid/old.png')===null,'Current inventory overwritten by history');
[$past]=OzekiResilience\M1\ConstructionEmbeds::buildEvaluationContext(['source_url'=>home_url(),'offline'=>true,'media'=>[],'recorded_operations'=>[$entry]]);
check($past->findImageByUrl('https://fixture.invalid/old.png')!==null&&$past->findImageByUrl('https://fixture.invalid/new.png')===null,'Historical evaluation observed current facts');
echo "PASS distinct current snapshot and initial-plus-history evaluation\n";

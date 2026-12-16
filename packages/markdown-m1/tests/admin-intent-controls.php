<?php
declare(strict_types=1);
require __DIR__.'/construction-input-boundary.php';
use OzekiResilience\M1\{ConstructionInput as Input, ConstructionCapture as Capture};

function get_post_type($id){return 'page';}
$failures=[];
foreach (['string'=>'bad','null'=>null,'object'=>(object)[],'nested'=>['type'=>[]],
          'null child'=>['type'=>null],'changed'=>['type'=>'<b>add</b>']] as $name=>$value) {
    $_POST=['action'=>'tablepress_import','import'=>$value];
    try { Input::intent('tablepress_import',[]); $failures[]=$name; }
    catch (RuntimeException $expected) {}
}
$_POST=['action'=>'tablepress_import','import'=>['type'=>'add','source'=>'form-field','form-field'=>'<strong>raw</strong>']];
[$controls]=Input::intent('tablepress_import',[]);
check($controls['import']===['source'=>'form-field','type'=>'add'],'Wrong import controls');
foreach ([['post_ID'=>['77']],['post_ID'=>'77 '],['post_ID'=>true],['post_ID'=>'7%208']] as $invalid) {
    $_POST=['action'=>'editpost']+$invalid;
    try { Input::intent('editpost',[]); $failures[]='invalid ID'; }
    catch (RuntimeException $expected) {}
}
$_POST=['action'=>'editpost','post_ID'=>77,'post_title'=>'<em>original</em>'];
[$controls]=Input::intent('editpost',[]);
check((string)$controls['post_ID']==='77' && !isset($controls['post_title']),'Integer owner ID lost');
foreach ([null,new stdClass(),'bad',false,['page'=>0],['page'=>1]] as $block) {
    $wpmem=$block===null?null:(object)['block'=>$block];
    $c=new Capture();
    foreach (['active'=>1,'kind'=>'admin','pendingInput'=>['body'=>['action'=>'editpost']]] as $key=>$v)
        (new ReflectionProperty($c,$key))->setValue($c,$v);
    try {
        (new ReflectionMethod($c,'observeMeta'))->invoke($c,'post',77,'_wpmem_block','','delete',false);
        $defaults=(new ReflectionProperty($c,'defaults'))->getValue($c);
        check(($defaults[77]??null)===(is_array($block)?$block['page']:null),'Invalid fallback');
    } catch (Error $e) { $failures[]=$e->getMessage(); }
}
check(!$failures,implode(', ',$failures));
echo "PASS typed controls, owner text excluded, member defaults\n";

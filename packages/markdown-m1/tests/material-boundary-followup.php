<?php
declare(strict_types=1);
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\{AcfMaterials as A,ConstructionInitialReferences as I,MediaMaterials as M,ReceiptMaterials as R,BaselineMaterials as B};
require_once __DIR__.'/../src/AcfMaterials.php';
function readerRejects($fn){try{$fn();}catch(Throwable $e){return true;}return false;}
$data=['tables'=>['posts'=>[['ID'=>9,'post_type'=>'page']]]];
$definitions=['schema'=>A::DEFINITIONS_SCHEMA,'version'=>'1','acf_definitions'=>[]];
A::replay($data,json_encode($definitions),['origin_id'=>0]);
$value=['schema'=>'owr-acf-1','id'=>9,'type'=>'page','version'=>'1','acf_values'=>['text'=>["A\nB \\ %20"]],'acf_definitions'=>[],'acf_references'=>[],'raw_meta'=>[]];
A::replay($data,json_encode($value),['origin_id'=>9]);
check($data['acf']['posts'][9]===$value,'ACF value changed');
foreach([array_replace($value,['id'=>8]),array_replace($value,['schema'=>'unknown']),array_replace($value,['version'=>'2']),array_replace($value,['acf_values'=>null])] as $bad){
    $before=$data;check(rejects(function()use(&$data,$bad){A::replay($data,json_encode($bad),['origin_id'=>9]);}),'Invalid ACF material accepted');check($data===$before,'Failed reader modified material');
}
foreach(['owr-construction-initial-references-1','owr-construction-initial-references-2','owr-construction-initial-references-3'] as $schema)check(I::read([I::PATH=>json_encode(['schema'=>$schema,'media'=>[]])])['contents']===[],'Supported reference schema rejected');
foreach(['{','{"schema":"unknown","media":[]}','{"schema":"owr-construction-initial-references-3","media":"bad"}'] as $bad)check(readerRejects(fn()=>I::read([I::PATH=>$bad])),'Broken reference header accepted');
$input='{"fields":{"message":"Original"}}';$registration='{"recorded":"original contract"}';
$r=['schema'=>R::SCHEMA,'input_json'=>$input,'input_sha256'=>hash('sha256',$input),'result'=>[],'items'=>[],'receipt_origin_id'=>1,'form_origin_id'=>2,'registration_json'=>$registration,'registration_sha256'=>hash('sha256',$registration),'dependencies'=>[]];
R::validate($r);
foreach (['receipt_origin_id','form_origin_id'] as $key) {
    foreach (['2','002',PHP_INT_MAX] as $valid) R::validate(array_replace($r,[$key=>$valid]));
    foreach ([true,1.5,[1],'2bad','1e2','0',(string)PHP_INT_MAX.'0'] as $invalid) {
        check(rejects(fn()=>R::validate(array_replace($r,[$key=>$invalid]))),'Invalid origin ID accepted');
    }
}
foreach(['input_sha256'=>'wrong','registration_sha256'=>'wrong','schema'=>'unknown','form_origin_id'=>0,'input_json'=>'null'] as $key=>$bad)check(rejects(fn()=>R::validate(array_replace($r,[$key=>$bad]))),'Invalid receipt envelope accepted');
// Actual files under a disposable local directory, not the test websites.
$root=sys_get_temp_dir().'/owr-boundary-'.bin2hex(random_bytes(6));mkdir($root,0700);$GLOBALS['boundary_uploads']=$root;
function wp_upload_dir(){return ['basedir'=>$GLOBALS['boundary_uploads']];}
$media=['tables'=>['posts'=>[['ID'=>1,'post_type'=>'attachment','post_status'=>'inherit','post_password'=>'']],'postmeta'=>[['post_id'=>1,'meta_key'=>'_wp_attached_file','meta_value'=>'file.txt']]]];
try{
    file_put_contents($root.'/file.txt','original');
    check(M::current($media)['uploads/file.txt']['state']==='public','Ordinary media held');
    foreach(['.htaccess','web.config'] as $guard){file_put_contents($root.'/'.$guard,'guard');check(M::current($media)['uploads/file.txt']['state']==='held','Guard ignored');unlink($root.'/'.$guard);}
    update_option(M::OPTION,['rules'=>['uploads/file.txt'=>['state'=>'unknown']]]);check(M::current($media)['uploads/file.txt']['state']==='unknown','Inherited condition lost');delete_option(M::OPTION);
    mkdir($root.'/original-dir');symlink($root.'/original-dir',$root.'/2026');
    try {
        $nested=$media;$nested['tables']['postmeta'][0]['meta_value']='2026/12/file.txt';
        check(M::current($nested)['uploads/2026/12/file.txt']['state']==='held','Parent symlink treated as public');
    } finally {unlink($root.'/2026');rmdir($root.'/original-dir');}
    if (!defined('ARRAY_A')) define('ARRAY_A','ARRAY_A');
    $previousDb=$GLOBALS['wpdb']??null;
    try {
        foreach ([1,2] as $failedQuery) {
            $GLOBALS['wpdb']=new class($failedQuery) {
                public string $posts='posts',$postmeta='postmeta',$last_error='';
                public int $queries=0;
                public function __construct(private int $failedQuery) {}
                public function get_results($sql,$format): array {
                    $this->last_error=(++$this->queries===$this->failedQuery)?'fixture read failed':'';
                    return [];
                }
            };
            check(rejects(fn()=>M::current()),'Media DB failure lost');
            check(M::current()===[],'Next independent observation failed');
        }
    } finally {$GLOBALS['wpdb']=$previousDb;}
    $out=[];$excluded=[];$baseline=new B($store);$method=new ReflectionMethod($baseline,'files');
    $method->invokeArgs($baseline,[$root,'uploads',&$out,['uploads/file.txt'=>true],&$excluded]);check($out===['uploads/file.txt'=>'original'],'File bytes changed');
    symlink($root.'/file.txt',$root.'/link.txt');
    check(rejects(function()use($method,$baseline,$root){$out=[];$excluded=[];$method->invokeArgs($baseline,[$root,'uploads',&$out,['uploads/link.txt'=>true],&$excluded]);}),'Symlink copied');
    // A failed read cannot become a successful preservation artifact.
    check(readerRejects(fn()=>B::validateUpload('uploads/file.txt',false)),'Failed read accepted as bytes');
}finally{foreach(['file.txt','link.txt','.htaccess','web.config'] as $file)if(file_exists($root.'/'.$file)||is_link($root.'/'.$file))unlink($root.'/'.$file);rmdir($root);}
echo "PASS ACF/receipt/reference reader envelopes, actual file guards and preserved bytes\n";

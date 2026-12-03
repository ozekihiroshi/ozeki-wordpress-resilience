<?php
define('ABSPATH',__DIR__.'/');
function get_option($key,$default=false){return $default;}
require __DIR__.'/../src/Store.php';
require __DIR__.'/../src/BaselineMaterials.php';
use OzekiResilience\M1\{Store,BaselineMaterials};
function check($ok,$why){if(!$ok)throw new RuntimeException($why);}
function rejects($fn){try{$fn();}catch(RuntimeException $e){return true;}return false;}
class BaselineTransport {
    public array $objects=[];public ?string $fail=null;
    function putObject($a){if($this->fail&&str_contains($a['Key'],$this->fail))throw new RuntimeException('offline');if(isset($this->objects[$a['Key']]))throw new RuntimeException('exists');return $this->objects[$a['Key']]=['Body'=>$a['Body'],'VersionId'=>hash('sha256',$a['Body'])];}
    function getObject($a){$r=$this->objects[$a['Key']]??throw new RuntimeException('missing');if(isset($a['VersionId'])&&$a['VersionId']!==$r['VersionId'])throw new RuntimeException('wrong version');return $r;}
}
$memory=new BaselineTransport();$store=new Store($memory,['bucket'=>'fixture','prefix'=>'trial/']);$baseline=new BaselineMaterials($store);
$md="# 原文\n[download id=19]\n<script>literal()</script>\nC:\\path\\name\n";
$data=['tables'=>['posts'=>[['ID'=>'1','post_type'=>'page','post_content'=>'<p>企業案内</p>'],['ID'=>'2','post_type'=>'tablepress_table','post_content'=>'[["001","<strong>値</strong>"],["02","value"]]'],['ID'=>'3','post_type'=>'flamingo_inbound','post_content'=>'受信本文']], 'postmeta'=>[['post_id'=>'4','meta_key'=>'_ozmd_source','meta_value'=>$md],['post_id'=>'3','meta_key'=>'_fields','meta_value'=>serialize(['your-name'=>'試験者','message'=>"質問\n二行目"])]], 'comments'=>[['comment_content'=>'コメント']]],'media_access'=>['uploads/photo.png'=>['state'=>'held']],'options'=>['page_on_front'=>1],'unknown'=>['value'=>'preserved']];
$files=['content.json'=>Store::json($data),'markdown/4.md'=>$md,'uploads/photo.png'=>'unchanged image bytes'];ksort($files);
$manifest=['schema'=>'owr-site-snapshot-1','origin'=>'administrator_initial','through'=>0,'source_url'=>'https://source.invalid'];
$point=$baseline->save($files,$manifest);[$saved,$loaded]=$baseline->load($point['manifest']);
check($loaded===$files,'Original, definition, relationship or viewing condition changed');
check(!isset($saved['resources']['content.json'])&&isset($saved['resources']['assets/metadata.json']),'Original and metadata partition lost');
$before=$memory->objects;$again=$baseline->save($files,$manifest);
foreach($before as $key=>$value)check($memory->objects[$key]===$value,'Earlier original overwritten');
foreach(['restore','checkpoint','reconstructNative','reconstructionMaterials','relocate'] as $method)check(!method_exists($baseline,$method),'Material reader owns reconstruction');
$ref=reset($saved['resources']);$clean=$memory->objects;$memory->objects['trial/'.$ref['key']]['Body']='corrupt';
check(rejects(fn()=>$baseline->load($point['manifest'])),'Corrupt material accepted');$memory->objects=$clean;
$memory->fail='assets/metadata.json';$count=count(array_filter(array_keys($memory->objects),fn($key)=>str_ends_with($key,'/manifest.json')));
check(rejects(fn()=>$baseline->save($files,$manifest)),'Partial transfer accepted');
check(count(array_filter(array_keys($memory->objects),fn($key)=>str_ends_with($key,'/manifest.json')))===$count,'Incomplete baseline made discoverable');
echo "PASS original Markdown/HTML/table/inquiry values, references/access, partition/read-back, immutable prior objects, corruption/partial writes, no replacement entry\n";

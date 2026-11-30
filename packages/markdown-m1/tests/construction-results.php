<?php
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function wp_strip_all_tags($s){return strip_tags($s);}
define('ABSPATH',__DIR__.'/');
require __DIR__.'/../src/ConstructionResults.php';
use OzekiResilience\M1\ConstructionResults as R;
use OzekiResilience\M1\ConstructionPolicy as P;
function rejected(callable $f){try{$f();}catch(RuntimeException $e){return;}throw new RuntimeException('Invalid proof accepted');}
$p=['taxonomies'=>[],'posts'=>[['ID'=>7,'post_type'=>'page']],'tables'=>['tables'=>[]],'forms'=>['forms'=>[]],'members'=>null,'acf'=>null,'receipts'=>[],'tail'=>[]];
$t=R::targets($p);
if(array_keys($t)!==['authors','shell:7','publish:7'])throw new RuntimeException('Fixed operation inventory differs');
$l=['schema'=>'owr-construction-results-1','policy_sha256'=>P::fingerprint(),'unit'=>'operation','items'=>[]];
foreach($t as $key=>$target)$l['items'][$key]=['comparison'=>$target['comparison'],'registration'=>'pending','verification'=>'pending'];
if(R::summarize($l,$t)['total']!==3)throw new RuntimeException('Denominator changed');
$bad=$l;unset($bad['items']['publish:7']);rejected(fn()=>R::summarize($bad,$t));
$bad=$l;$bad['items']['authors']['verification']='matched';rejected(fn()=>R::summarize($bad,$t));
$bad=$l;$bad['policy_sha256']='old';rejected(fn()=>R::summarize($bad,$t));
P::referenceValue('post',12);P::referenceValue('table','new-7');P::referenceValue('image-url:full','https://example.invalid/x.png');
rejected(fn()=>P::referenceValue('post','12'));rejected(fn()=>P::referenceValue('unknown',12));rejected(fn()=>P::referenceValue('cf7-hash',''));
echo "PASS fixed inventory, missing target refusal, policy binding, typed references, no false verification\n";

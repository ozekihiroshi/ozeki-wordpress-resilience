<?php
require __DIR__.'/construction-operations.php';
use OzekiResilience\M1\ConstructionContract as C;
$text='<!-- wp:image {"style":{"border":{"radius":"8px"}}} --><figure><img src="https://external.invalid/diagram.png" style="border-radius:8px"/></figure><!-- /wp:image -->';
$c=C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>$text]]);
check($c['coverage']==='complete','Ordinary radius must be recorded');
check($c['arguments']['content']===$text,'Do not rewrite original style');
$bad=str_replace('"radius":"8px"','"radius":"url(https://external.invalid/a)"',$text);
$c=C::describe('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['content'=>$bad]]);
check($c['coverage']==='incomplete','Unknown style semantics must remain item-local incomplete');
echo "PASS rounded image contract and unsupported style boundary\n";

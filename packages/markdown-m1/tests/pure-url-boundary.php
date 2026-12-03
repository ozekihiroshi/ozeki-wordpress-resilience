<?php
define('ABSPATH',__DIR__.'/');
require_once __DIR__.'/../src/ReferenceState.php';
use OzekiResilience\M1\ReferenceState;
// A loaded WordPress helper must not change recorded-state evaluation.
function wp_parse_url($url,$component=-1){throw new RuntimeException('Pure state consulted WordPress');}
$state=new ReferenceState(sourceUrl:'https://example.test:8443');
$cases=['/a?x=%5C#section'=>'https://example.test:8443/a?x=%5C#section','//example.test:8443/a'=>'https://example.test:8443/a','https://other.test/a'=>'https://other.test/a','relative/a'=>null,'?only=1'=>null,'#only'=>null];
foreach($cases as $input=>$expected)if($state->absoluteUrl($input)!==$expected)throw new RuntimeException('URL bytes or resolution changed');
if(!$state->isLocalUrl('https://example.test:8443/a?x=1#b')||$state->isLocalUrl('https://example.test/a')||$state->isLocalUrl('https://example.test:99999/a'))throw new RuntimeException('Origin/invalid port classification changed');
$ref=['type'=>'post-url','id'=>4];
foreach([
 ['https://example.test','http://example.test:443/a',false],
 ['http://example.test','ftp://example.test/a',false],
 ['','/a',false],['relative','/a',false],
 ['HTTPS://EXAMPLE.TEST','https://example.test:443/a',true],
 ['http://example.test','HTTP://EXAMPLE.TEST:80/a',true],
] as [$source,$candidate,$expected])if((new ReferenceState(sourceUrl:$source))->isLocalUrl($candidate)!==$expected)throw new RuntimeException('Invalid origin boundary');
if($state->absoluteUrl('HTTPS://Other.test/a?x=%5C')!=='HTTPS://Other.test/a?x=%5C'||$state->absoluteUrl('https:///broken')!==null||(new ReferenceState(sourceUrl:'ftp://example.test'))->absoluteUrl('/a')!==null)throw new RuntimeException('Absolute URL protocol/byte boundary');
if(ReferenceState::pageQuery('https://example.test/?p=4&x=%5C','https://example.test/?p=4',$ref)!==$ref+['url_query'=>'x=%5C'])throw new RuntimeException('Query bytes changed');
echo "PASS pure URL evaluation independent of WordPress helper; absolute/relative/query/fragment/port and original bytes\n";

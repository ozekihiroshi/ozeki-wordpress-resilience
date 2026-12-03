<?php
define('ABSPATH',__DIR__.'/');
require __DIR__.'/../src/AdminControl.php';
use OzekiResilience\M1\AdminControl as A;
function wp_unslash($v){return is_string($v)?stripslashes($v):$v;}
function sanitize_text_field($v){return trim(preg_replace('/%[a-f0-9]{2}/i','',strip_tags($v)));}
foreach(['configure','source','1','sites/test/','121426368082'] as $value){$_POST=['v'=>$value];if(A::read('v')!==$value)throw new RuntimeException('Valid control changed');}
foreach([' configure','<b>configure</b>','confi%67ure',['configure'],null] as $value){$_POST=['v'=>$value];if(A::read('v','0')!==null)throw new RuntimeException('Malformed control normalized to valid');}
$_POST=[];if(A::read('v','0')!=='0'||A::read('v')!==null)throw new RuntimeException('Absent control default');
echo "PASS fixed controls use sanitizer without accepting normalized malformed values; array/absent handled\n";

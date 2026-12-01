<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\ConstructionAuthors as A;
function sanitize_user($s,$strict){return $s;}
function is_email($s){return filter_var($s,FILTER_VALIDATE_EMAIL);}
function get_userdata($id){return $id===91?(object)$GLOBALS['author']:false;}
function username_exists($s){return 91;}
function email_exists($s){return 91;}
function wp_insert_user($r){throw new RuntimeException('Must not register a duplicate author');}
$author=['user_login'=>'author','user_email'=>'author@example.test','user_nicename'=>'author','display_name'=>'Author'];
$kit=['anchor'=>['test'=>1],'files'=>[A::PATH=>wp_json_encode(['schema'=>A::SCHEMA,'users'=>[7=>$author]])]];
$suffix=hash('sha256',wp_json_encode([$kit['anchor'],[7=>$author]]));
$old='owr_construction_authors_'.$suffix;$new='ozeki_resilience_construction_authors_'.$suffix;
foreach(['complete','registering'] as $state){
 $options=[];$value=['state'=>$state,'map'=>[7=>91]];update_option($old,$value);
 if($state==='complete')check(A::register($kit)===[7=>91],'Existing author mapping lost');
 else check(rejects(fn()=>A::register($kit)),'Unknown registration retried');
 check(get_option($old)===$value&&get_option($new)===$value,'Migration changed prior state');
 if($state==='complete')check(A::register($kit)===[7=>91],'Repeated migration changed mapping');
}
echo "PASS author key migration retains complete and uncertain states; no duplicate users\n";

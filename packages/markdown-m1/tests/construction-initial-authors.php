<?php
define('ABSPATH',__DIR__.'/');
function get_users($args){if($args!==['capability'=>'edit_posts','fields'=>'ID'])throw new RuntimeException('Wrong initial author selection');return [7];}
function get_userdata($id){return (object)['user_login'=>'writer'.$id,'user_email'=>'writer'.$id.'@example.com','user_nicename'=>'writer'.$id,'display_name'=>'Writer '.$id,'user_pass'=>'must-not-be-preserved','roles'=>['administrator']];}
function wp_json_encode($v){return json_encode($v);}
function sanitize_user($v,$strict){return $v;}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
require __DIR__.'/../src/ConstructionAuthors.php';
use OzekiResilience\M1\ConstructionAuthors as A;
$files=['content.json'=>json_encode(['tables'=>['posts'=>[]]])];
$result=A::capture($files);$users=A::read($result);
if($result['content.json']!==$files['content.json']||array_keys($users)!==[7]||isset($users[7]['user_pass'])||isset($users[7]['roles']))throw new RuntimeException('Empty-site author material mismatch');
$files['content.json']=json_encode(['tables'=>['posts'=>[['post_status'=>'publish','post_type'=>'page','post_author'=>9],['post_status'=>'publish','post_type'=>'page','post_author'=>0]]]]);
if(array_keys(A::read(A::capture($files)))!==[7,9])throw new RuntimeException('Existing author or zero handling changed');
echo "PASS empty-site future authors, existing authors, no passwords/roles, unchanged original\n";

<?php
define('ABSPATH',__DIR__.'/');define('WP_PLUGIN_DIR','/prepared/plugins');
function esc_html($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function get_option($key){return $GLOBALS['active'];}
function get_file_data($file,$fields){return ['Version'=>$GLOBALS['versions'][substr($file,strlen(WP_PLUGIN_DIR)+1)]??''];}
require __DIR__.'/../src/ConstructionPreflight.php';
use OzekiResilience\M1\ConstructionPreflight as J;
$inventory=[];$GLOBALS['active']=[];$GLOBALS['versions']=[];
foreach(['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php','ozeki-markdown-documents/ozeki-markdown-documents.php','wp-members/wp-members.php','tablepress/tablepress.php','advanced-custom-fields/acf.php'] as $file){$inventory[$file]=['version'=>'1.2.3'];$GLOBALS['active'][]=$file;$GLOBALS['versions'][$file]='1.2.3';}
$kit=['manifest'=>['software_inventory'=>['plugins'=>$inventory]]];

function current_user_can($cap){return true;}
function get_posts($args){return $args['name']==='hello-world'?[1]:[];}
require_once __DIR__.'/../src/ConstructionPreparation.php';
function notices($kit,$expected,$posts=[]){
    $report=J::inspect($kit,['authors'=>[],'posts'=>$posts]);
    if (array_column($report['notices'],'reason')!==$expected || array_diff(array_column($report['issues'],'reason'),['preparation_incomplete'])) throw new LogicException('Unexpected preflight result');
}
notices($kit,[]);
array_pop($GLOBALS['active']);notices($kit,['plugin_inactive']);
$GLOBALS['active']=array_keys($inventory);$GLOBALS['versions']['tablepress/tablepress.php']='2.0';
notices($kit,['plugin_version_differs','slug_conflict'],[['ID'=>4,'post_type'=>'post','post_name'=>'hello-world']]);
echo "PASS six dependencies and nonblocking preflight notices\n";

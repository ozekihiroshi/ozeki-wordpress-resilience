<?php
define('ABSPATH',__DIR__.'/');define('WP_PLUGIN_DIR','/prepared/plugins');
function esc_html($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function get_option($key){return $GLOBALS['active'];}
function get_file_data($file,$fields){return ['Version'=>$GLOBALS['versions'][substr($file,strlen(WP_PLUGIN_DIR)+1)]??''];}
require __DIR__.'/../src/ConstructionJob.php';
use OzekiResilience\M1\ConstructionJob as J;
$inventory=[];$GLOBALS['active']=[];$GLOBALS['versions']=[];
foreach(['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php','ozeki-markdown-documents/ozeki-markdown-documents.php','wp-members/wp-members.php','tablepress/tablepress.php','advanced-custom-fields/acf.php'] as $file){$inventory[$file]=['version'=>'1.2.3'];$GLOBALS['active'][]=$file;$GLOBALS['versions'][$file]='1.2.3';}
$kit=['manifest'=>['software_inventory'=>['plugins'=>$inventory]]];
J::requirePreparedSoftware($kit);
array_pop($GLOBALS['active']);try{J::requirePreparedSoftware($kit);throw new LogicException('Inactive software accepted');}catch(RuntimeException $e){}
$GLOBALS['active']=array_keys($inventory);$GLOBALS['versions']['tablepress/tablepress.php']='2.0';
try{J::requirePreparedSoftware($kit);throw new LogicException('Different version accepted');}catch(RuntimeException $e){}
echo "PASS all six prepared plugin dependencies; inactive/version mismatch refused without installation\n";

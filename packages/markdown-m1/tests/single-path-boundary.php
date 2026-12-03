<?php
// Fail closed if retired runtime entry points re-enter the distributable source.
$root=dirname(__DIR__);$src=$root.'/src/';
foreach(['SiteSnapshot','Startup','Identifiers','ConstructionMode','RecoveryWorkspace','RecoveryContent','RecoverySettings','NativeReconstruction','CheckpointSchedule','GfsPolicy','SaveFailure','AttachmentHistory','MemberHistory','FormHistory'] as $name){
    if(is_file($src.$name.'.php'))throw new RuntimeException('Retired runtime returned: '.$name);
}
$entry=file_get_contents($root.'/ozeki-wordpress-resilience.php');
if(!str_contains($entry,"/src/Plugin.php")||str_contains($entry,'Startup'))throw new RuntimeException('Wrong runtime entry');
$plugin=file_get_contents($src.'Plugin.php');
if(!str_contains($plugin,"check_admin_referer('ozeki_resilience_settings')")||!str_contains($plugin,"current_user_can('manage_options')"))throw new RuntimeException('Settings boundary missing');
$capture=file_get_contents($src.'ConstructionCapture.php');
if(str_contains($capture,'AttachmentHistory')||str_contains($capture,'MediaAccess::'))throw new RuntimeException('Retired per-save media traversal returned');
$worker=file_get_contents($root.'/tools/construction-worker.py');
if(!str_contains($worker,'private-work-parent'))throw new RuntimeException('Private workspace preparation missing');
foreach(glob($src.'*.php') as $f){
    $text=file_get_contents($f);
    preg_match_all('~require_once __DIR__\s*\.\s*[\'"]/([A-Za-z0-9_]+)\.php[\'"]~',$text,$matches);
    foreach($matches[1] as $name)if(!is_file($src.$name.'.php'))throw new RuntimeException('Missing source dependency: '.$f.' -> '.$name);
}
echo "PASS single runtime, standard settings security, retired lifecycle absent, external private workspace\n";

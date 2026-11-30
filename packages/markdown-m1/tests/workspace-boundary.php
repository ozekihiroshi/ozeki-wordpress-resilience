<?php
$base=sys_get_temp_dir().'/owr-path-'.bin2hex(random_bytes(8));mkdir($base,0700);mkdir($base.'/wp');mkdir($base.'/wp-child',0700);mkdir($base.'/wp/internal');define('ABSPATH',$base.'/wp/');
require __DIR__.'/../src/RecoveryWorkspace.php';
use OzekiResilience\M1\RecoveryWorkspace;
try {
    RecoveryWorkspace::requirePrivateParent($base.'/wp-child');
    $w=new RecoveryWorkspace($base.'/wp-child');RecoveryWorkspace::requirePrivateParent($w->path());$w->finish();
    $_SERVER['DOCUMENT_ROOT']=$base;
    try{RecoveryWorkspace::requirePrivateParent($base.'/wp-child');throw new LogicException('Public sibling accepted');}catch(RuntimeException $e){}
    unset($_SERVER['DOCUMENT_ROOT']);
    putenv('OWR_PRIVATE_WORK_ROOT='.$base.'/missing');
    try{RecoveryWorkspace::parent();throw new LogicException('Missing directory accepted');}catch(RuntimeException $e){}
    putenv('OWR_PRIVATE_WORK_ROOT='.$base.'/wp-child');
    if(RecoveryWorkspace::parent()!==realpath($base.'/wp-child'))throw new LogicException('Configured parent ignored');
    putenv('OWR_PRIVATE_WORK_ROOT');
    foreach([$base.'/wp',$base.'/wp/internal'] as $bad){$rejected=false;try{RecoveryWorkspace::requirePrivateParent($bad);}catch(RuntimeException $e){$rejected=true;}if(!$rejected)throw new RuntimeException('Internal path accepted');}
    if(symlink($base.'/wp/internal',$base.'/linked')){try{RecoveryWorkspace::requirePrivateParent($base.'/linked');throw new LogicException('Symlink accepted');}catch(RuntimeException $e){}unlink($base.'/linked');}
    echo "Directory boundary PASS\n";
}finally{rmdir($base.'/wp/internal');rmdir($base.'/wp');rmdir($base.'/wp-child');rmdir($base);}

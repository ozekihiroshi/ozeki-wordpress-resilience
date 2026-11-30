<?php
// Disposable deployment prerequisite, not a replacement for workspace validation.
$privateFixture=sys_get_temp_dir().'/owr-private-fixture-'.bin2hex(random_bytes(8));
mkdir($privateFixture,0700);
$priorPrivateRoot=getenv('OWR_PRIVATE_WORK_ROOT');
putenv('OWR_PRIVATE_WORK_ROOT='.$privateFixture);
register_shutdown_function(static function()use($privateFixture,$priorPrivateRoot){
    putenv($priorPrivateRoot===false?'OWR_PRIVATE_WORK_ROOT':'OWR_PRIVATE_WORK_ROOT='.$priorPrivateRoot);
    rmdir($privateFixture);
});

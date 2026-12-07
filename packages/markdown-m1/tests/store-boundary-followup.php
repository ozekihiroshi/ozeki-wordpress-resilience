<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\Store;
class BoundaryStorage {
    public array $calls=[];public array $ret=[];public string $status='Enabled';public string $fail='';public bool $ignoreWrite=false;
    private function call($name,$args){$this->calls[]=[$name,$args];if($this->fail===$name)throw new RuntimeException('PRIVATE SDK DETAIL');}
    function getBucketVersioning($a){$this->call(__FUNCTION__,$a);return ['Status'=>$this->status];}
    function listObjectsV2($a){$this->call(__FUNCTION__,$a);return [];}
    function getObjectRetention($a){$this->call(__FUNCTION__,$a);return ['Retention'=>$this->ret];}
    function putObjectRetention($a){$this->call(__FUNCTION__,$a);if(!$this->ignoreWrite)$this->ret=$a['Retention'];}
}
$sdk=new BoundaryStorage();$s=new Store($sdk,['bucket'=>'fixture','prefix'=>'only/','owner'=>'123']);
foreach(['en_US','ja'] as $locale){
    $GLOBALS['test_locale']=$locale;
    foreach(['getBucketVersioning','listObjectsV2'] as $failure){
        $sdk->fail=$failure;
        try{$s->checkSetupStorage();throw new LogicException('SDK failure accepted');}
        catch(RuntimeException $e){check(!str_contains($e->getMessage(),'PRIVATE SDK DETAIL'),'SDK details exposed');}
    }
    $sdk->fail='';$sdk->status='Suspended';check(rejects(fn()=>$s->checkSetupStorage()),'Disabled versioning accepted');
    $sdk->status='Enabled';$s->checkSetupStorage();
}
foreach($sdk->calls as [$name,$args]){check(in_array($name,['getBucketVersioning','listObjectsV2'],true),'Setup wrote data');check($args['ExpectedBucketOwner']==='123','Owner check lost');if($name==='listObjectsV2')check($args['Prefix']==='only/','Prefix broadened');}
$ref=['key'=>'file','version'=>'fixed-version'];$until=gmdate('c',time()+86400);
$sdk->calls=[];$s->ensureRetention($ref,null);check(!$sdk->calls,'Disabled retention used SDK');
$s->ensureRetention($ref,$until);check($sdk->ret['Mode']==='GOVERNANCE','Default retention mode changed');
foreach($sdk->calls as [$name,$args])check($args['VersionId']==='fixed-version'&&$args['Key']==='only/file'&&!isset($args['BypassGovernanceRetention']),'Retention broadened');
$sdk->ret=['Mode'=>'COMPLIANCE','RetainUntilDate'=>new DateTimeImmutable('+3 days')];$sdk->calls=[];$s->ensureRetention($ref,$until);check(count($sdk->calls)===1,'Longer retention shortened');
$sdk->ret=['Mode'=>'COMPLIANCE','RetainUntilDate'=>new DateTimeImmutable('+1 hour')];$s->ensureRetention($ref,$until);check($sdk->ret['Mode']==='COMPLIANCE','Mode altered');
foreach(['getObjectRetention','putObjectRetention'] as $failure){$sdk->ret=[];$sdk->fail=$failure;check(rejects(fn()=>$s->ensureRetention($ref,$until)),'Retention failure accepted');}
$sdk->fail='';$sdk->ignoreWrite=true;$sdk->ret=[];check(rejects(fn()=>$s->ensureRetention($ref,$until)),'Failed readback accepted');
check(rejects(fn()=>(new Store($sdk,['setup_role'=>'recovery']))->ensureRetention($ref,$until)),'Reader changed retention');
echo "PASS current Store read-only setup failures and retention fixed-version extension/readback\n";

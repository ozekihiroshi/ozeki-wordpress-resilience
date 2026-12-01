<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionTransfer.php';
require_once __DIR__.'/ConstructionBundle.php';
require_once __DIR__.'/ConstructionReadiness.php';
require_once __DIR__.'/ConstructionAuthors.php';
require_once __DIR__.'/ConstructionInitialReferences.php';
require_once __DIR__.'/TableReconstruction.php';
require_once __DIR__.'/ContactFormReconstruction.php';
require_once __DIR__.'/MemberReconstruction.php';
require_once __DIR__.'/AcfReconstruction.php';
require_once __DIR__.'/ConstructionSafety.php';
require_once __DIR__.'/ConstructionPreparation.php';
require_once __DIR__.'/ConstructionPreflight.php';

/** Durable destination job; a prepared worker performs only ordinary registration. */
final class ConstructionJob {
    public const KEY='ozeki_resilience_construction_job_v1';
    public function __construct(private Store $store,private string $binding){}
    private function destination(): string {return hash('sha256',home_url());}
    public static function requirePreparedSoftware(array $kit): void {
        foreach($kit['manifest']['software_inventory']['plugins']??[] as $file=>$header){
            if(!is_string($file)||!preg_match('~^[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+\.php$~D',$file)||!is_string($header['version']??null))throw new \RuntimeException('Invalid prepared plugin requirement');
            if(!in_array($file,(array)get_option('active_plugins'),true))throw new \RuntimeException(esc_html('Prepare and activate the recorded plugin before reconstruction: '.$file));
            $data=get_file_data(WP_PLUGIN_DIR.'/'.$file,['Version'=>'Version']);
            if(($data['Version']??'')!==$header['version'])throw new \RuntimeException(esc_html('Prepared plugin version differs: '.$file));
        }
    }
    private function read(): array {
        $s=get_option(self::KEY,null);
        if(!is_array($s)||($s['binding']??'')!==$this->binding||($s['destination']??'')!==$this->destination())throw new \RuntimeException('Reconstruction job destination/storage differs');
        return $s;
    }
    public function queue(array $ref): array {
        $ref=ConstructionTransfer::reference($ref);
        ConstructionPreparation::requireReady();
        if(get_option(self::KEY,null)!==null)throw new \RuntimeException('Existing reconstruction job must not be replaced');
        $kit=(new ConstructionTransfer($this->store))->load($ref,true);
        if(rtrim($kit['manifest']['source_url'],'/')===rtrim(home_url(),'/'))throw new \RuntimeException('Cannot reconstruct over the source site');
        $ready=ConstructionReadiness::inspect($kit);$plan=ConstructionBundle::plan($kit);
        $assetHolds=array_filter(array_keys($plan['tables']['held']??[]),fn($key)=>str_starts_with((string)$key,'table:'));
        $assetHolds=array_merge($assetHolds,array_filter(array_keys($plan['forms']['held']??[]),fn($key)=>str_starts_with((string)$key,'form:')));
        // Material holds are carried to their fixed result targets. They do not
        // prevent independent normal registrations on the private destination.
        $preflight=ConstructionPreflight::inspect($kit,$plan);update_option(ConstructionPreflight::KEY,$preflight,false);
        if($preflight['issues'])return $preflight;
        $s=['state'=>'queued','binding'=>$this->binding,'destination'=>$this->destination(),'commit'=>$ref,'plan_sha256'=>ConstructionContract::hash($plan),'result_targets'=>$plan['result_targets'],'policy_sha256'=>$plan['policy_sha256'],'actor'=>get_current_user_id(),'created_at'=>gmdate('c')];
        if(!add_option(self::KEY,$s,'',false)||get_option(self::KEY)!==$s)throw new \RuntimeException('Cannot persist reconstruction request');
        return $s;
    }
    public function claim(): array {
        ConstructionPreparation::requireReady();
        $s=$this->read();
        if($s['state']!=='queued'||$s['actor']!==get_current_user_id())throw new \RuntimeException('Reconstruction outcome unresolved or operator differs');
        $kit=(new ConstructionTransfer($this->store))->load($s['commit'],true);$plan=ConstructionBundle::plan($kit);
        $preflight=ConstructionPreflight::inspect($kit,$plan);update_option(ConstructionPreflight::KEY,$preflight,false);
        if($preflight['issues'])return $preflight;
        if(ConstructionContract::hash($plan)!==$s['plan_sha256'])throw new \RuntimeException('Reconstruction plan changed');
        // Acquire only after all read-only preparation checks succeeded.
        if(!add_option(self::KEY.'_claim',wp_generate_uuid4(),'',false))throw new \RuntimeException('Reconstruction worker already claimed');
        $s['state']='running';$s['heartbeat_at']=time();
        if(!update_option(self::KEY,$s,false)||get_option(self::KEY)!==$s)throw new \RuntimeException('Cannot persist reconstruction start');
        return ['plan'=>$plan,'plan_sha256'=>$s['plan_sha256'],'kit'=>$kit,'url'=>home_url(),'actor'=>$s['actor']];
    }
    public function preview(): array {
        ConstructionPreparation::requireReady();$s=$this->read();
        if($s['state']!=='queued'||$s['actor']!==get_current_user_id())throw new \RuntimeException('No owned queued job');
        $kit=(new ConstructionTransfer($this->store))->load($s['commit'],true);$plan=ConstructionBundle::plan($kit);
        $r=ConstructionPreflight::inspect($kit,$plan);update_option(ConstructionPreflight::KEY,$r,false);
        return $r+['url'=>home_url(),'actor'=>$s['actor'],'plan'=>$plan];
    }
    /** Explicit continuation under the worker's OS lock; no claim is erased. */
    public function resume(string $planHash): array {
        ConstructionPreparation::requireReady();$s=$this->read();
        if($s['actor']!==get_current_user_id()||!in_array($s['state'],['running','outcome_unknown','partial','interrupted'],true)||!hash_equals($s['plan_sha256'],$planHash))throw new \RuntimeException('Resume identity differs');
        $s['state']='running';$s['heartbeat_at']=time();update_option(self::KEY,$s,false);
        return ['resumed'=>true];
    }
    public function finish(array $result): void {
        $s=$this->read();if($s['state']!=='running'||$s['actor']!==get_current_user_id())throw new \RuntimeException('No owned running reconstruction');
        if(!is_array($result['operations']??null))throw new \RuntimeException('Reconstruction result missing');
        if(($s['policy_sha256']??'')!==ConstructionPolicy::fingerprint())throw new \RuntimeException('Queued execution policy changed');
        $counts=ConstructionResults::summarize($result['result_ledger']??[],$s['result_targets']);
        // Count from fixed inventory, never trust worker-supplied success totals.
        $result['result_summary']=$counts;
        $registered=($result['state']??'')==='registered_pending_remaining_scope_review'&&$counts['registered']+$counts['skipped']===$counts['total']&&!$counts['outcome_unknown']&&!$counts['mismatch']&&!$counts['verification_error'];
        $s['state']=$registered?($counts['verification_pending']?'registered_pending_verification':'registered_pending_use_check'):($counts['registered']?'partial':'held');
        if(($result['state']??'')==='interrupted')$s['state']='interrupted';
        $s['result']=$result;$s['finished_at']=gmdate('c');
        if(!update_option(self::KEY,$s,false)||get_option(self::KEY)!==$s)throw new \RuntimeException('Cannot persist reconstruction outcome');
    }
    public function heartbeat(): void {
        $s=$this->read();
        if($s['state']!=='running'||$s['actor']!==get_current_user_id())throw new \RuntimeException('No owned running job');
        $s['heartbeat_at']=time();update_option(self::KEY,$s,false);
        if(get_option(self::KEY)!==$s)throw new \RuntimeException('Cannot persist worker heartbeat');
    }
    public function uncertain(): void {
        $s=$this->read();
        if($s['actor']!==get_current_user_id()||!in_array($s['state'],['running','queued'],true))return;
        $s['state']='outcome_unknown';$s['finished_at']=gmdate('c');update_option(self::KEY,$s,false);
        if(get_option(self::KEY)!==$s)throw new \RuntimeException('Cannot persist uncertain outcome');
        // Permanent claim remains. Never infer that side effects did not happen.
    }
    public static function summary(): array {
        $s=get_option(self::KEY,null);if(!is_array($s))return ['state'=>'not_requested'];
        if(($s['state']??'')==='queued'&&get_option(self::KEY.'_claim',null)!==null)$s['state']='claim_outcome_unknown';
        if(($s['state']??'')==='running'&&($s['heartbeat_at']??0)<time()-300)$s['state']='worker_contact_lost';
        $out=array_intersect_key($s,array_flip(['state','created_at','finished_at']));
        if(isset($s['result']['result_summary']))$out['counts']=$s['result']['result_summary'];
        $out['items']=[];
        foreach($s['result_targets']??[] as $label=>$target){
            $row=$s['result']['result_ledger']['items'][$label]??[];
            $out['items'][]=['target'=>$label,'title'=>$target['title']??'','registration'=>$row['registration']??'not_reported','verification'=>$row['verification']??'pending','reason'=>$row['reason']??'','next_action'=>$row['next_action']??''];
        }
        return $out;
    }
}

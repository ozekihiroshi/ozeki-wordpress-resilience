<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionOperations.php';
require_once __DIR__.'/ConstructionTransfer.php';
require_once __DIR__.'/ConstructionAuthors.php';
require_once __DIR__.'/ConstructionInitialReferences.php';
require_once __DIR__.'/ConstructionTransferAttempts.php';

/** Confirmed construction stream. Original snapshots and old history stay untouched. */
final class ConstructionPreservation {
    public const KEY='ozeki_resilience_construction_preservation_v2';
    public static function key(): string {return ConstructionStream::key(self::KEY);}
    public function __construct(private Store $store,private string $binding){}
    private function state(): ?array {
        $s=get_option(self::key(),null);
        if($s!==null&&($s['binding']??'')!==$this->binding)throw new \RuntimeException('Construction storage destination changed');
        return $s;
    }
    private function locked(callable $fn): mixed {
        $key=self::key().'_lock';$owner=wp_generate_uuid4();
        if(!add_option($key,$owner,'',false))throw new \RuntimeException('Construction transfer already running; inspect unresolved work');
        try{return $fn();}finally{if(get_option($key)===$owner)delete_option($key);}
    }
    private function acknowledge(array $ref,array $journal,?array $assessment=null,?array $review=null): array {
        $s=['binding'=>$this->binding,'commit'=>$ref,'through'=>count($journal['entries']),'journal_sha256'=>ConstructionContract::journalHash($journal),'confirmed_at'=>gmdate('c')];
        $s['material_assessment']=$assessment??['state'=>'unassessed','items'=>[]];
        $s['operation_contracts_complete']=!array_filter($journal['entries'],static fn($e)=>$e['state']==='registered'&&($e['contract']['coverage']??'')!=='complete');
        $s['reference_review']=$review??['state'=>'unassessed'];
        if($review!==null)$s['operation_contracts_complete']=$review['state']==='complete';
        $s['unknown_operations']=array_values(array_map(static fn($e)=>$e['sequence'],array_filter($journal['entries'],static fn($e)=>$e['state']==='attempting')));
        if($s['unknown_operations']||ConstructionJournal::fresh(ConstructionJournal::key().'_gap')!==null)$s['operation_contracts_complete']=false;
        if(get_option(self::key())!==$s&&!update_option(self::key(),$s,false))throw new \RuntimeException('Cannot persist transfer acknowledgment');
        if(get_option(self::key())!==$s)throw new \RuntimeException('Transfer acknowledgment read-back differs');
        return $s;
    }
    /** Compare in the exact representation used by the immutable store.
     * REST numeric values like 90.0 round-trip as 90, never as the string "90". */
    private static function sameObservation(array $a,array $b): bool {
        return $a===$b || Store::json($a)===Store::json($b);
    }
    public function initial(callable $capture): array {
        return $this->locked(function()use($capture){
            if($this->state()!==null)throw new \RuntimeException('Initial construction save already exists; do not replace its history');
            $owner=wp_generate_uuid4();$key=self::key().'_capture';
            if(!add_option($key,$owner,'',false))throw new \RuntimeException('Initial capture already active or interrupted');
            try {
                $packet=ConstructionOperations::initialSaveWithAuthors($capture);
                $journal=ConstructionOperations::stable();
                $ref=(new ConstructionTransfer($this->store))->flush($packet,$journal,$confirmed);
                ConstructionJournal::assertContinuous();
                $assessment=$this->assessment($confirmed);
                $review=$confirmed['reference_review']??null;
                return ConstructionJournal::exclusive(function()use($ref,$journal,$assessment,$review){
                    ConstructionJournal::assertContinuous();
                    if(ConstructionJournal::head()['count']!==count($journal['entries']))throw new \RuntimeException('Construction changed during initial transfer');
                    return $this->acknowledge($ref,$journal,$assessment,$review);
                });
            }finally{if(get_option($key)===$owner)delete_option($key);}
        });
    }
    public function flush(string $trigger='service'): array {
        $saved=get_option(self::key(),[]);$head=get_option(ConstructionJournal::key(),[]);
        $attempt=ConstructionTransferAttempts::begin($trigger,(int)($saved['through']??0),(int)($head['count']??0));
        $key=self::key().'_lock';$acquired=false;$stage='lock';
        try {
            if(!add_option($key,$attempt,'',false))throw new \RuntimeException('Construction transfer already running; inspect unresolved work');
            $acquired=true;$stage='preparation';
            $s=$this->state();if($s===null)throw new \RuntimeException('Create the construction initial save first');
            $stage='read_source';
            $t=new ConstructionTransfer($this->store);$kit=$t->load($s['commit']);$j=ConstructionOperations::read();
            $stage='validate';
            // A server-side acknowledgment is meaningful only for its exact prefix.
            $prefix=$j;$prefix['entries']=array_slice($j['entries'],0,$s['through']);
            foreach($kit['journal']['entries'] as $i=>$old){
                $now=$prefix['entries'][$i]??null;
                if(is_array($now)&&self::sameObservation($old,$now))continue;
                // Only an actual completion of the same retained input can
                // extend an unknown observation. Completed records stay fixed.
                if(!$now||$old['state']!=='attempting'||!in_array($now['state'],['registered','rejected'],true))throw new \RuntimeException('Confirmed local construction prefix changed');
                $base=$now;foreach(['result','outputs','completion_sha256'] as $k)unset($base[$k]);$base['state']='attempting';
                // The journal authenticates the separate material against its
                // immutable start. Require the transferred start itself as well.
                if (!empty($old['input']['material_pending']) && $now['state']==='registered') {
                    $material=array_intersect_key($base,array_flip(['input','input_sha256','contract','contract_sha256']));
                    $start=get_option(ConstructionJournal::key().'_input_'.($i+1),null);
                    if (self::sameObservation(array_replace($old,$material),$base)
                        && is_array($start)&&self::sameObservation($start,$old)
                        && ($now['result']['material_digest']??null)===ConstructionContract::hash([$old['input_sha256'],$material])) continue;
                }
                if(!self::sameObservation($base,$old))throw new \RuntimeException('Preserved construction input changed');
            }
            $packet=['manifest'=>$kit['manifest'],'files'=>$kit['files'],'construction_anchor'=>$kit['anchor']];
            unset($kit,$prefix,$old,$now,$base);
            $stage='transfer';$ref=$t->flush($packet,$j,$confirmed);
            $stage='acknowledgment';$result=$this->acknowledge($ref,$j,$this->assessment($confirmed),$confirmed['reference_review']??null);
            ConstructionTransferAttempts::finish($attempt,'succeeded',$stage,'confirmed');return $result;
        }catch(\Throwable $e){
            $reason=ConstructionTransferAttempts::failureReason($e,$stage);
            ConstructionTransferAttempts::finish($attempt,$acquired?'failed':'busy',$stage,$reason);throw $e;
        }finally{if($acquired&&get_option($key)===$attempt)delete_option($key);}
    }
    private function assessment(array $kit): array {
        $files=$kit['files'];
        if(isset($kit['effective_initial_references']))$files[ConstructionInitialReferences::PATH]=wp_json_encode($kit['effective_initial_references']);
        return ConstructionSourceAssessment::inspect($files,$kit['journal'],$kit['manifest']);
    }
    /** One journal snapshot for both local counts and the acknowledged prefix. */
    public function status(): array {
        try{$journal=ConstructionOperations::read();}
        catch(\Throwable $e){
            return ['state'=>'record_error','count'=>null,'gap'=>ConstructionJournal::fresh(ConstructionJournal::key().'_gap'),'transfer'=>'record_error'];
        }
        $status=ConstructionJournal::status($journal);
        try{$saved=$this->state();}
        catch(\Throwable $e){return $status+['transfer'=>'destination_changed'];}
        $busy=get_option(self::key().'_lock',null)!==null;
        if($saved===null)return $status+['transfer'=>$busy?'transfer_running':'initial_required'];
        $through=$saved['through']??null;
        if(!is_int($through)||$through<0||$through>$status['count']||empty($saved['commit'])){
            return $status+['transfer'=>'record_error'];
        }
        $prefix=$journal;
        $prefix['entries']=array_slice($journal['entries'],0,$through);
        if(ConstructionContract::journalHash($prefix)!==($saved['journal_sha256']??null)){
            return $status+['transfer'=>'record_error'];
        }
        return $status+[
            'transfer'=>$busy?'transfer_running':($through===$status['count']?'confirmed':'pending'),
            'commit'=>$saved['commit'],'confirmed_through'=>$through,'confirmed_at'=>$saved['confirmed_at']??null,
            'material_assessment'=>$saved['material_assessment']??['state'=>'unassessed','items'=>[]],
            'reference_review'=>$saved['reference_review']??['state'=>'unassessed'],
            'operation_contracts_complete'=>empty($status['gap'])&&($saved['operation_contracts_complete']??false),
        ];
    }
}

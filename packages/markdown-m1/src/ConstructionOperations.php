<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/ConstructionContract.php';
require_once __DIR__.'/ConstructionJournal.php';
require_once __DIR__.'/ConstructionSourceAssessment.php';

/** Immutable local operation journal. Transfer confirmation is recorded separately. */
final class ConstructionOperations {
    public const KEY='ozeki_resilience_operation_writer';
    public const SCHEMA='owr-observed-construction-experiment-5';
    public static function read(): array {return ConstructionJournal::read();}
    public static function begin(string $operation,array $input): int {
        $contract=ConstructionSourceAssessment::operation(ConstructionContract::describe($operation,$input));
        return ConstructionJournal::exclusive(function()use($operation,$input,$contract){
            $head=ConstructionJournal::head();
            // A previous response may be unknown. It is not the journal write
            // lock and must not prevent recording a later ordinary request.
            $n=$head['count']+1;
            $entry=['sequence'=>$n,'previous'=>$n-1,'operation'=>$operation,'input'=>$input,'input_sha256'=>hash('sha256',wp_json_encode($input)),'contract'=>$contract,'contract_sha256'=>ConstructionContract::hash($contract),'state'=>'attempting'];
            ConstructionJournal::append($head,$entry);return $n;
        });
    }
    public static function start(string $operation,array $identity): int {
        $identity['material_pending']=true;
        $identity['started_gmt']=gmdate('c');
        return self::begin($operation,$identity);
    }
    public static function finish(int $n,array $result,bool $accepted=true,?array $material=null): void {
        ConstructionJournal::fresh(ConstructionJournal::key().'_result_'.$n);
        $before=$e=ConstructionJournal::entry($n);
        if(!$e || $e['state']!=='attempting')throw new \RuntimeException('Unexpected construction completion');
        $pending=!empty($e['input']['material_pending']);
        if (($pending && $accepted)!==($material!==null)) throw new \RuntimeException('Unexpected material state');
        if ($material!==null) {
            foreach (['actor','route','method','path'] as $key) {
                if (($material[$key]??null)!==($e['input'][$key]??null)) throw new \RuntimeException('Material identity changed');
            }
            foreach (['action','post_ID','user_id','import_type','wpmem_admin_a','field_arr'] as $key) {
                if (($material['body'][$key]??null)!==($e['input']['body'][$key]??null)) throw new \RuntimeException('Material target changed');
            }
            if (($material['body']['tablepress']['id']??null)!==($e['input']['body']['tablepress']['id']??null)) throw new \RuntimeException('Material table changed');
            $contract=ConstructionSourceAssessment::operation(ConstructionContract::describe($e['operation'],$material));
            $e['input']=$material;
            $e['input_sha256']=hash('sha256',wp_json_encode($material));
            $e['contract']=$contract;
            $e['contract_sha256']=ConstructionContract::hash($contract);
            $fields=array_intersect_key($e,array_flip(['input','input_sha256','contract','contract_sha256']));
            $result['material_digest']=ConstructionContract::hash([$before['input_sha256'],$fields]);
        }
        ConstructionJournal::exclusive(function()use($n,$before,$e,$result,$accepted){
            $head=ConstructionJournal::head();
            if($n<1||$n>$head['count'])throw new \RuntimeException('Unknown construction operation');
            ConstructionJournal::fresh(ConstructionJournal::key().'_result_'.$n);
            if(ConstructionJournal::entry($n)!==$before)throw new \RuntimeException('Construction input or result changed');
            if (isset($result['write_order'])) $result['write_order']['overlap_through']=$head['count'];
            $row=$e;$row['result']=$result;$row['outputs']=ConstructionContract::outputs($e['contract'],$result,$accepted);$row['state']=$accepted?'registered':'rejected';$row['completion_sha256']=ConstructionContract::hash([$row['state'],$row['result'],$row['outputs']]);ConstructionJournal::complete($n,$before,$row);
        });
        if(ConstructionJournal::enabled()&&class_exists(ConstructionAdmin::class))ConstructionAdmin::scheduleTransfer();
    }
    public static function stable(): array {
        if(ConstructionJournal::enabled())ConstructionJournal::assertContinuous();
        $s=self::read();foreach($s['entries'] as $e)if($e['state']==='attempting')throw new \RuntimeException('Pending construction cannot seed an initial save');return $s;
    }
    /** A new sidecar; never alters the existing manifest/files or fabricates old operations. */
    public static function initialSaveWithAuthors(callable $capture): array {
        return self::initialSave(function()use($capture){
            [$manifest,$files]=$capture();
            $files=ConstructionInitialReferences::capture(ConstructionAuthors::capture($files));
            return [$manifest,ConstructionSourceAssessment::capture($files,self::stable(),$manifest)];
        });
    }
    public static function initialSave(callable $capture): array {
        $before=self::stable();[$manifest,$files]=$capture();$after=self::stable();
        if($before!==$after)throw new \RuntimeException('Construction changed during initial save; no anchor assigned');
        $hashes=[];foreach($files as $name=>$bytes)$hashes[$name]=hash('sha256',$bytes);ksort($hashes);
        return ['manifest'=>$manifest,'files'=>$files,'construction_anchor'=>[
            'schema'=>'owr-construction-anchor-experiment-5','manifest_sha256'=>hash('sha256',wp_json_encode($manifest)),
            'files_sha256'=>$hashes,'through'=>count($after['entries']),'prefix_sha256'=>ConstructionContract::journalHash($after),'source'=>$after['source']]];
    }
    public static function afterInitialSave(array $anchor,array $manifest,array $files,array $journal,bool $allowUnknown=false,array $unavailableAssetHashes=[]): array {
        if(($anchor['schema']??'')!=='owr-construction-anchor-experiment-5'||($journal['schema']??'')!==self::SCHEMA)throw new \RuntimeException('Old initial save has no current operation contract; do not infer one');
        $hashes=[];foreach($files as $name=>$bytes)$hashes[$name]=hash('sha256',$bytes);
        foreach($unavailableAssetHashes as $name=>$hash){
            if(isset($files[$name])||!preg_match('~^(uploads/|markdown/)~',$name)||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \RuntimeException('Invalid unavailable asset reference');
            $hashes[$name]=$hash;
        }
        ksort($hashes);
        if(hash('sha256',wp_json_encode($manifest))!==$anchor['manifest_sha256'] || $hashes!==$anchor['files_sha256'] || $journal['source']!==$anchor['source'])throw new \RuntimeException('Initial save identity changed');
        $prefix=$journal;$prefix['entries']=array_slice($journal['entries'],0,$anchor['through']);
        if(ConstructionContract::journalHash($prefix)!==$anchor['prefix_sha256'])throw new \RuntimeException('Initial save operation prefix changed');
        foreach($journal['entries'] as $i=>$e)if($e['sequence']!==$i+1 || (!$allowUnknown&&$e['state']==='attempting') || hash('sha256',wp_json_encode($e['input']))!==$e['input_sha256'])throw new \RuntimeException('Unconfirmed or inconsistent operation chain');
        return array_slice($journal['entries'],$anchor['through']);
    }
}

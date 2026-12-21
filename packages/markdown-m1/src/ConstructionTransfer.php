<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionOperations.php';
require_once __DIR__.'/ConstructionReferenceReview.php';

/** Confirmed construction stream: earlier originals and history are never changed. */
final class ConstructionTransfer {
    public function __construct(private Store $store){}
    /** A queue input is an exact commit reference, not arbitrary S3 arguments. */
    public static function reference(mixed $ref): array {
        if(!is_array($ref)||count($ref)!==3||!isset($ref['key'],$ref['version'],$ref['sha256'])
            ||!is_string($ref['key'])||!preg_match('~^construction-experiment/[a-f0-9]{64}/commits/[a-f0-9]{64}\.json$~D',$ref['key'])
            ||!is_string($ref['version'])||$ref['version']==='null'||!preg_match('~^[A-Za-z0-9+/_=.-]{1,1024}$~D',$ref['version'])
            ||!is_string($ref['sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$ref['sha256']))throw new \RuntimeException('Invalid construction commit reference');
        return ['key'=>$ref['key'],'version'=>$ref['version'],'sha256'=>$ref['sha256']];
    }
    public function flush(array $packet,array $journal,?array &$verified=null): array {
        ConstructionOperations::afterInitialSave($packet['construction_anchor'],$packet['manifest'],$packet['files'],$journal,true);
        $base='construction-experiment/'.hash('sha256',Store::json($packet['construction_anchor'])).'/';
        $files=[];
        foreach($packet['files'] as $name=>$body){
            BaselineMaterials::safePath($name);
            $files[$name]=$this->store->put($base.'initial/files/'.hash('sha256',$name),$body,'application/octet-stream');
            if($this->store->get($files[$name])!==$body)throw new \RuntimeException('Initial material read-back differs');
        }
        $initial=['schema'=>'owr-construction-initial-experiment-1','manifest'=>$packet['manifest'],'files'=>$files,'anchor'=>$packet['construction_anchor']];
        $initialRef=$this->store->put($base.'initial.json',Store::json($initial),'application/json');
        $this->store->get($initialRef);$refs=[];
        foreach($journal['entries'] as $e){
            if(!in_array($e['state'],['registered','rejected','attempting'],true))throw new \RuntimeException('Unknown operation state');
            // Outcome observations are immutable snapshots. A later actual
            // completion gets a new address; it never overwrites the unknown.
            $observation=hash('sha256',Store::json($e));
            $original=$this->store->put($base.'observations/'.$observation.'.json',Store::json($e),'application/json');
            $this->store->get($original);
            $row=['schema'=>'owr-construction-history-experiment-1','sequence'=>$e['sequence'],'source'=>$journal['source'],'original'=>$original];
            $refs[]=$this->store->put($base.'observed-history/'.hash('sha256',Store::json($row)).'.json',Store::json($row),'application/json');
            $this->store->get(end($refs));
        }
        // Preserve first, then check/enrich/recheck, then bind the separate report.
        // Failure here leaves originals intact but does not acknowledge a commit.
        $review=ConstructionReferenceReview::run($packet,$journal);
        $reviewRef=$this->store->put($base.'reference-reviews/'.hash('sha256',Store::json($review)).'.json',Store::json($review),'application/json');
        if($this->store->get($reviewRef)!==Store::json($review))throw new \RuntimeException('Reference review read-back differs');
        $commit=['schema'=>'owr-construction-commit-experiment-3','initial'=>$initialRef,'operations'=>$refs,'source'=>$journal['source'],'reference_review'=>$reviewRef,'interruptions'=>ConstructionJournal::fresh(ConstructionJournal::key().'_gap')];
        $ref=$this->store->put($base.'commits/'.hash('sha256',Store::json($commit)).'.json',Store::json($commit),'application/json');
        $verified=$this->load($ref);return $ref;
    }
    public function load(array $ref,bool $allowUnavailableAssets=false): array {
        $ref=self::reference($ref);
        $c=json_decode($this->store->get($ref),true,512,JSON_THROW_ON_ERROR);
        if(!in_array($c['schema']??'',['owr-construction-commit-experiment-1','owr-construction-commit-experiment-2','owr-construction-commit-experiment-3'],true))throw new \RuntimeException('Unknown construction commit');
        $i=json_decode($this->store->get($c['initial']),true,512,JSON_THROW_ON_ERROR);
        if(($i['schema']??'')!=='owr-construction-initial-experiment-1')throw new \RuntimeException('Unknown initial material');
        $files=[];$unavailable=[];$assetHashes=[];$assetFindings=[];
        foreach($i['files'] as $name=>$file){
            try{BaselineMaterials::safePath($name);$files[$name]=$this->store->get($file);}
            catch(\Throwable $e){
                $finding=['target'=>$name,'reason'=>'saved_material_unavailable','next_action'=>'check_reader_access_and_saved_object'];
                if($allowUnavailableAssets&&preg_match('~^(uploads/|markdown/)~',$name)&&isset($file['sha256'])){$assetHashes[$name]=$file['sha256'];$assetFindings[]=$finding;}
                else $unavailable[]=$finding;
            }
        }
        $j=['schema'=>ConstructionOperations::SCHEMA,'source'=>$c['source'],'entries'=>[]];
        foreach($c['operations'] as $index=>$op){
            try{
            $row=json_decode($this->store->get($op),true,512,JSON_THROW_ON_ERROR);
            if(($row['schema']??'')!=='owr-construction-history-experiment-1'||$row['sequence']!==$index+1||$row['source']!==$c['source'])throw new \RuntimeException('Operation history gap');
            $e=json_decode($this->store->get($row['original']),true,512,JSON_THROW_ON_ERROR);
            // Share identical decoded values without altering stored bytes.
            if(($e['contract']['endpoint']??null)==='wordpress.media-upload'&&isset($e['input']['upload']['base64'])
                && $e['contract']['arguments']===$e['input']['upload'])$e['contract']['arguments']=$e['input']['upload'];
            if($e['sequence']!==$row['sequence'])throw new \RuntimeException('Operation identity mismatch');$j['entries'][]=$e;
            }catch(\Throwable $e){$unavailable[]=['target'=>'operation:'.($index+1),'reason'=>'saved_operation_unavailable','next_action'=>'check_reader_access_and_saved_object'];}
        }
        if($unavailable){
            update_option('ozeki_resilience_construction_preflight_v1',['state'=>'not_started','issues'=>$unavailable,'checked_at'=>gmdate('c')],false);
            throw new \RuntimeException('Saved material preparation incomplete; inspect all preflight findings');
        }
        $tail=ConstructionOperations::afterInitialSave($i['anchor'],$i['manifest'],$files,$j,$c['schema']==='owr-construction-commit-experiment-3',$assetHashes);
        $kit=['manifest'=>$i['manifest'],'files'=>$files,'anchor'=>$i['anchor'],'journal'=>$j,'tail'=>$tail];
        $kit['interruptions']=$c['interruptions']??null;
        $kit['unavailable_assets']=$assetFindings;
        if(in_array($c['schema'],['owr-construction-commit-experiment-2','owr-construction-commit-experiment-3'],true)){
            if(!is_array($c['reference_review']??null))throw new \RuntimeException('Required reference review absent');
            $review=json_decode($this->store->get($c['reference_review']),true,512,JSON_THROW_ON_ERROR);
            $effective=ConstructionReferenceReview::effective($kit,$review);
            $kit['reference_review']=$review;$kit['effective_initial_references']=$effective['initial'];$kit['effective_tail']=$effective['tail'];
        }
        return $kit;
    }
}

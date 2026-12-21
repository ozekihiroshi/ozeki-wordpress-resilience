<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
require_once __DIR__.'/ConstructionStream.php';
if(!defined('ABSPATH'))exit;

/** Local immutable journal; wire format identifiers are retained unchanged. */
final class ConstructionJournal {
    public const KEY='ozeki_resilience_construction_local_v2';
    public static function enabled(): bool {return true;}
    public static function key(): string {return ConstructionStream::key(self::KEY);}
    private static function immutable(string $key,array $value): void {
        $raw=wp_json_encode($value,JSON_UNESCAPED_SLASHES);
        if($raw===false||strlen($raw)>8*1024*1024)throw new \RuntimeException('Construction record exceeds current local limit');
        $old=get_option($key,null);
        if($old!==null){if($old!==$value)throw new \RuntimeException('Construction record already differs');return;}
        if(!add_option($key,$value,'',false)||get_option($key,null)!==$value)throw new \RuntimeException('Construction durable write failed');
    }
    // Options can be negatively cached for the entire request, even after
    // another process has committed. Refresh only at coordination boundaries.
    public static function fresh(string $key): mixed {
        if(function_exists('wp_cache_delete')){
            wp_cache_delete($key,'options');
            wp_cache_delete('notoptions','options');
        }
        return get_option($key,null);
    }
    public static function exclusive(callable $fn): mixed {
        global $wpdb;
        $legacy=ConstructionOperations::KEY.'_lock';
        if(!isset($wpdb->options) || !method_exists($wpdb,'get_var')){
            // Standalone option stores without a database session.
            $owner=wp_generate_uuid4();
            if(!add_option($legacy,$owner,'',false))throw new \RuntimeException('Construction journal busy');
            try{return $fn();}finally{if(get_option($legacy)===$owner)delete_option($legacy);}
        }
        // One lock per site's options table. Connection loss releases it.
        $name='ozeki_resilience_'.substr(hash('sha256',DB_NAME.'/'.$wpdb->options),0,40);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only a live GET_LOCK on this DB connection can acquire ownership; a cached success would admit concurrent writers.
        if((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)',$name))!=='1'){
            throw new \RuntimeException('Construction writer unavailable');
        }
        try{return $fn();}
        finally{
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- RELEASE_LOCK must execute on the owning connection for every acquisition, including exceptional exits.
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));
        }
    }
    public static function gap(string $reason,array $identity=[]): void {
        $record=static function()use($reason,$identity){
            self::fresh(self::key().'_gap');
            self::markGap($reason,$identity);
        };
        try{self::exclusive($record);}
        catch(\Throwable $e){$record();} // A busy writer must not suppress a gap.
    }
    private static function markGap(string $reason,array $identity): void {
        // First cause survives subsequent requests, retries and plugin reactivation.
        $key=self::key().'_gap';
        if(get_option($key,null)!==null)return;
        $value=['reason'=>$reason,'identity'=>$identity,'at'=>gmdate('c')];
        if(!add_option($key,$value,'',false)&&get_option($key,null)===null)throw new \RuntimeException('Cannot persist construction interruption');
    }
    public static function assertContinuous(): void {
        if(self::fresh(self::key().'_gap')!==null)throw new \RuntimeException('Construction preservation gap; explicit resolution required');
    }
    public static function head(): array {
        $head=self::fresh(self::key());
        if($head===null)$head=['schema'=>ConstructionOperations::SCHEMA,'source'=>home_url(),'count'=>0];
        if(($head['schema']??'')!==ConstructionOperations::SCHEMA||!is_int($head['count']??null)||$head['count']<0||!is_string($head['source']??null))throw new \RuntimeException('Invalid construction head');
        if(self::fresh(self::key().'_input_'.($head['count']+1))!==null)throw new \RuntimeException('Construction head update interrupted; no inferred retry');
        return $head;
    }
    /** Replay only the result fields used for media tombstones. Never load
     * previous uploads to classify a new page. Full verification stays in read(). */
    public static function mediaHistory(string $source): ReferenceState {
        $state=new ReferenceState($source);
        $count=self::head()['count'];
        for($n=1;$n<=$count;$n++){
            $r=self::result($n);
            if(($r['state']??null)!=='registered')continue;
            if(!empty($r['result']['response']['deleted'])){
                $state=$state->applyOperation(self::entry($n));
            }elseif(!empty($r['result']['reference_values'])){
                $state=$state->applyOperation($r);
            }
        }
        return $state;
    }
    private static function result(int $n): ?array {
        $r=get_option(self::key().'_result_'.$n,null);
        if($r!==null){
            if(!is_array($r)||array_diff(array_keys($r),['state','result','outputs','completion_sha256'])||!in_array($r['state']??'',['registered','rejected'],true)||ConstructionContract::hash([$r['state'],$r['result']??null,$r['outputs']??null])!==($r['completion_sha256']??''))throw new \RuntimeException('Changed construction completion');
        }
        return $r;
    }
    public static function entry(int $n): array {
        $e=get_option(self::key().'_input_'.$n,null);
        if (is_array($e) && array_key_exists('media_arguments_from_input',$e)) {
            if ($e['media_arguments_from_input']!==true || ($e['contract']['endpoint']??'')!=='wordpress.media-upload'
                || !array_key_exists('arguments',$e['contract']) || $e['contract']['arguments']!==null || !is_array($e['input']['upload']??null)) {
                throw new \RuntimeException('Invalid local media argument reference');
            }
            $e['contract']['arguments']=$e['input']['upload'];
            unset($e['media_arguments_from_input']);
        }
        if(!is_array($e)||($e['sequence']??0)!==$n||($e['previous']??-1)!==$n-1||($e['state']??'')!=='attempting'||ConstructionContract::hash($e['contract']??[])!==($e['contract_sha256']??'')||hash('sha256',wp_json_encode($e['input']??null))!==($e['input_sha256']??''))throw new \RuntimeException('Missing or changed construction input');
        $r=self::result($n);
        if($r!==null){
            if (!empty($e['input']['material_pending']) && $r['state']==='registered') {
                $material=get_option(self::key().'_material_'.$n,null);
                if (!is_array($material) || array_keys($material)!==['input','input_sha256','contract','contract_sha256']
                    || ($r['result']['material_digest']??null)!==ConstructionContract::hash([$e['input_sha256'],$material])
                    || hash('sha256',wp_json_encode($material['input']))!==$material['input_sha256']
                    || ConstructionContract::hash($material['contract'])!==$material['contract_sha256']) {
                    throw new \RuntimeException('Missing or changed accepted material');
                }
                $e=array_replace($e,$material);
            }
            $e=array_replace($e,$r);
        }
        return $e;
    }
    public static function read(): array {
        $head=self::head();
        $out=['schema'=>$head['schema'],'source'=>$head['source'],'entries'=>[]];
        for($n=1;$n<=$head['count'];$n++)$out['entries'][]=self::entry($n);
        return $out;
    }
    public static function append(array $head,array $entry): void {
        $newCount=$head['count']+1;
        if($entry['sequence']!==$newCount || $entry['previous']!==$head['count'])throw new \RuntimeException('Construction sequence changed');
        if (($entry['contract']['endpoint']??'')==='wordpress.media-upload'
            && isset($entry['input']['upload']['base64']) && $entry['contract']['arguments']===$entry['input']['upload']) {
            $entry['media_arguments_from_input']=true;
            $entry['contract']['arguments']=null;
        }
        self::immutable(self::key().'_input_'.$newCount,$entry);
        $head['count']=$newCount;
        if(!update_option(self::key(),$head,false)||get_option(self::key(),null)!==$head)throw new \RuntimeException('Construction head write failed');
    }
    public static function complete(int $n,array $before,array $after): void {
        $base=$after;
        foreach(['result','outputs','completion_sha256'] as $k)unset($base[$k]);
        $base['state']='attempting';
        if($before['state']!=='attempting'||$before['sequence']!==$n||!in_array($after['state'],['registered','rejected'],true))throw new \RuntimeException('Unexpected construction completion');
        if(!empty($before['input']['material_pending']) && $after['state']==='registered'){
            $material=array_intersect_key($base,array_flip(['input','input_sha256','contract','contract_sha256']));
            if(array_replace($before,$material)!==$base || ($after['result']['material_digest']??null)!==ConstructionContract::hash([$before['input_sha256'],$material]))throw new \RuntimeException('Invalid accepted material');
            self::immutable(self::key().'_material_'.$n,$material);
        }elseif($base!==$before)throw new \RuntimeException('Construction input/result overwrite refused');
        self::immutable(self::key().'_result_'.$n,array_intersect_key($after,array_flip(['state','result','outputs','completion_sha256'])));
    }
    public static function status(?array $j=null): array {
        $gap=get_option(self::key().'_gap',null);
        try{$j??=self::read();}catch(\Throwable $e){return ['state'=>'record_error','count'=>null,'gap'=>$gap];}
        $pending=0;$unsupported=0;
        foreach($j['entries'] as $e){$pending+=(int)($e['state']==='attempting');$unsupported+=(int)($e['state']!=='rejected'&&($e['contract']['coverage']??'')!=='complete');}
        $locked=get_option(ConstructionOperations::KEY.'_lock',null)!==null && !isset($GLOBALS['wpdb']->options);
        return ['state'=>$gap?'gap':($locked?'writer_busy_or_interrupted':($pending?'outcome_unknown':($unsupported?'unsupported':(count($j['entries'])?'recorded':'not_started')))),'count'=>count($j['entries']),'pending'=>$pending,'unsupported'=>$unsupported,'gap'=>$gap];
    }
}

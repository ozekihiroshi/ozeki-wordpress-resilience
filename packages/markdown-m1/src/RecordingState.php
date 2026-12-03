<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionStream.php';

/** Protection is an explicit source-site decision, never a mode or activation side effect. */
final class RecordingState {
    public const KEY='ozeki_resilience_recording_started';
    public static function recording(): bool {
        $c=(array)get_option('ozeki_resilience_m1_config',[]);
        $start=get_option(self::KEY,[]);
        $saved=get_option(ConstructionStream::key('ozeki_resilience_construction_preservation_v2'),[]);
        return !empty($c['protect'])&&($c['setup_role']??'source')==='source'&&
            !empty($c['bucket'])&&!empty($c['region'])&&!empty($c['prefix'])&&
            ($c['terms_version']??'')==='2026-10-28'&&
            ($start['stream']??null)===ConstructionStream::id()&&
            ($start['binding']??null)===self::binding($c)&&
            ($saved['binding']??null)===self::binding($c)&&!empty($saved['commit']);
    }
    public static function binding(array $c): string {
        return hash('sha256',json_encode(array_map(static fn($k)=>(string)($c[$k]??''),['bucket','region','prefix','owner']),JSON_THROW_ON_ERROR));
    }
    public static function checkStart(array $c): void {
        $saved=get_option(ConstructionPreservation::key(),[]);
        if(($c['setup_role']??'source')!=='source'||!SetupReadiness::accepted($c)||($saved['binding']??null)!==self::binding($c)||empty($saved['commit']))throw new \RuntimeException('Confirm the initial save for this source storage before protection starts');
        if(get_option(ConstructionJournal::key().'_gap',null)!==null)throw new \RuntimeException('Changes occurred outside protection; create a new initial save before restarting');
    }
    public static function start(array $c): void {
        self::checkStart($c);
        // Re-saving protected settings must not replace the live start marker.
        if(self::recording()&&self::binding((array)get_option('ozeki_resilience_m1_config',[]))===self::binding($c))return;
        $value=['stream'=>ConstructionStream::id(),'binding'=>self::binding($c),'at'=>gmdate('c')];
        if(get_option(self::KEY)!==$value&&!update_option(self::KEY,$value,false))throw new \RuntimeException('Cannot persist explicit protection start');
        if(get_option(self::KEY)!==$value)throw new \RuntimeException('Protection start read-back differs');
    }
    /** Validate a candidate without exposing intermediate protection-off settings. */
    public static function saveSettings(array $candidate, callable $checkStorage): void {
        $key='ozeki_resilience_m1_config';$before=get_option($key,[]);
        if(!empty($candidate['protect'])){
            // A stale on-flag must not become effective merely by preparing a
            // marker before the final settings write. Resolve it explicitly.
            if(!empty($before['protect'])&&!self::recording())throw new \RuntimeException('Existing protection state is inconsistent');
            self::checkStart($candidate);
            $checkStorage($candidate);
        }
        if(get_option($key,[])!==$before)throw new \RuntimeException('Settings changed during validation; reload before retrying');
        if(!empty($candidate['protect']))self::start($candidate);
        // Only this final write changes the effective settings/protection flag.
        if(get_option($key)!==$candidate&&!update_option($key,$candidate,false))throw new \RuntimeException('Settings write failed');
        if(get_option($key)!==$candidate)throw new \RuntimeException('Settings read-back failed');
    }
    public static function phase(): string {
        if(get_option(ConstructionStream::key('ozeki_resilience_construction_preservation_v2').'_capture',null)!==null)return 'capturing';
        if(self::recording())return 'protecting';
        $c=(array)get_option('ozeki_resilience_m1_config',[]);
        $s=get_option(ConstructionStream::key('ozeki_resilience_construction_preservation_v2'),[]);
        return !empty($s['commit'])&&($s['binding']??null)===self::binding($c)?'paused':'preparing';
    }
}

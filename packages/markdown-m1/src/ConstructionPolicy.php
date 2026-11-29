<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Shared executable policy. Preserved input/contracts are never rewritten. */
final class ConstructionPolicy {
    public static function all(): array {
        static $policy=null;
        if($policy===null){
            $policy=json_decode((string)file_get_contents(__DIR__.'/construction-policy.json'),true,512,JSON_THROW_ON_ERROR);
            if(($policy['schema']??'')!=='owr-construction-policy-1')throw new \RuntimeException('Unknown construction policy');
        }
        return $policy;
    }
    public static function fingerprint(): string {return hash_file('sha256',__DIR__.'/construction-policy.json');}
    public static function endpoint(string $endpoint): array {
        $p=self::all()['endpoints'][$endpoint]??null;
        if(!is_array($p))throw new \RuntimeException('Unrecognized registration entry');
        return $p;
    }
    public static function complete(array $contract): array {
        if(!is_string($contract['endpoint']??null))return $contract;
        $p=self::endpoint($contract['endpoint']);
        $contract['output_type']=$p['output_type'];
        if($p['completion']!==null)$contract['completion']=$p['completion'];
        return $contract;
    }
    public static function check(array $contract): void {
        $p=self::endpoint($contract['endpoint']??'');
        if(($contract['output_type']??null)!==$p['output_type']||($contract['completion']??null)!==$p['completion'])throw new \RuntimeException('Recorded result contract differs from execution policy');
    }
    public static function fields(string $endpoint): ?array {return self::endpoint($endpoint)['fields'];}
    public static function referenceValue(string $type,mixed $value): void {
        $p=self::all();$rule=$p['reference_types'][$type]??null;
        foreach($p['reference_prefixes'] as $prefix=>$candidate)if(str_starts_with($type,$prefix)&&strlen($type)>strlen($prefix))$rule=$candidate;
        $ok=match($rule){
            'positive-id'=>is_int($value)&&$value>0,
            'table-id'=>is_string($value)&&preg_match('/^[A-Za-z0-9_-]+$/D',$value),
            'nonempty-text'=>is_string($value)&&$value!=='',
            default=>false,
        };
        if(!$ok)throw new \RuntimeException(esc_html('Invalid normal registration reference: '.$type));
    }
}

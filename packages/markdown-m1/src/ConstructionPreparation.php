<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
/** Operator attestations are not an automated firewall certificate. No gate is removed. */
final class ConstructionPreparation {
    public const KEY='ozeki_resilience_construction_preparation_v1';
    public static function confirm(array $input): void {
        if(!current_user_can('manage_options'))throw new \RuntimeException('Not authorized');
        foreach(['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready'] as $k)
            if(($input[$k]??'')!=='1')throw new \RuntimeException('Preparation confirmation incomplete');
        $s=['destination'=>hash('sha256',home_url()),'actor'=>get_current_user_id(),'confirmed_at'=>time(),'kind'=>'operator_attestation'];
        update_option(self::KEY,$s,false);
        if(get_option(self::KEY)!==$s)throw new \RuntimeException('Cannot persist preparation confirmation');
    }
    public static function ready(): bool {
        $s=get_option(self::KEY,[]);$c=(array)get_option('ozeki_resilience_m1_config',[]);
        return ($c['setup_role']??'')==='recovery'&&empty($c['protect'])&&
            ($s['kind']??'')==='operator_attestation'&&($s['destination']??'')===hash('sha256',home_url())&&
            ($s['actor']??0)===get_current_user_id()&&($s['confirmed_at']??0)<=time()&&($s['confirmed_at']??0)>=time()-86400;
    }
    public static function requireReady(): void {
        if(!self::ready())throw new \RuntimeException('Confirm destination isolation, read-only storage and prepared worker before registration');
    }
}

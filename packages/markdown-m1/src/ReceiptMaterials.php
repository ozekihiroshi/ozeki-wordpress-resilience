<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** Immutable CF7 registration input, separately from its normal Flamingo result. */
final class ReceiptMaterials {
    public const SCHEMA='owr-flamingo-input-1';
    public const SNAPSHOT_FORMAT='owr-separated-assets-flamingo-input-1';
    public const PREFIX='ozeki_resilience_receipt_input_';
    public const RELATION_PREFIX='ozeki_resilience_receipt_relation_';
    public const RELATION_SCHEMA='owr-flamingo-relationships-1';
    private ?string $active=null;





    public static function result(int $id): array {
        $m=new \Flamingo_Inbound_Message($id);$r=[];
        foreach(['subject','from','from_name','from_email','fields','meta','akismet','recaptcha','spam_log','consent','spam','channel','submission_status'] as $k)$r[$k]=$m->$k;
        $r['received_gmt']=get_post($id)->post_date_gmt;$r['posted_data_hash']=get_post_meta($id,'_hash',true);return $r;
    }



    public static function all(): array {
        global $wpdb;$out=[];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only inventory of fixed tables/keys; a fresh preservation/diagnostic snapshot must not use a stale query cache.
        $keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",$wpdb->esc_like(self::PREFIX).'%'));
        foreach($keys as $k){$r=get_option($k);if(is_array($r))$out[]=$r;}return $out;
    }


    /** Record normal registration outputs in our own ledger, never CF7 metadata. */
    public static function relate(int $receipt,int $form,int $channel): void {
        if(min($receipt,$form,$channel)<=0)throw new \RuntimeException('Invalid receipt relationship');
        $value=['receipt_id'=>$receipt,'form_id'=>$form,'channel_id'=>$channel];
        $key=self::RELATION_PREFIX.$receipt;
        add_option($key,$value,'',false);
        if(get_option($key)!==$value)throw new \RuntimeException('Receipt relationship could not be recorded or conflicts');
    }
    public static function baseline(array &$data): void {
        $data['flamingo_inputs']=[];
        foreach(self::all() as $r){
            if($r['state']!=='confirmed')throw new \RuntimeException('Resolve unconfirmed receipt inputs before a new initial save.');
            $payload=$r;unset($payload['state'],$payload['observed']);$payload['schema']=self::SCHEMA;
            $data['flamingo_inputs'][(string)$r['receipt_origin_id']]=$payload;
        }
        $data['flamingo_relationships']=['schema'=>self::RELATION_SCHEMA,'receipts'=>[]];
        foreach($data['tables']['posts']??[] as $post){
            if(($post['post_type']??'')!=='flamingo_inbound')continue;
            $relation=get_option(self::RELATION_PREFIX.$post['ID'],null);
            if($relation!==null)$data['flamingo_relationships']['receipts'][(string)$post['ID']]=$relation;
        }
    }
    private static function validOriginId(mixed $id): bool {
        if (is_int($id)) return $id > 0;
        if (!is_string($id) || !ctype_digit($id)) return false;
        $digits = ltrim($id, '0');
        return $digits !== '' && (string)(int)$digits === $digits;
    }

    public static function validate(array $r): void {
        if(($r['schema']??'')!==self::SCHEMA||!is_string($r['input_json']??null)||hash('sha256',$r['input_json'])!==($r['input_sha256']??null)||!is_array($r['result']??null)||!is_array($r['items']??null)||!self::validOriginId($r['receipt_origin_id']??null)||!self::validOriginId($r['form_origin_id']??null))throw new \RuntimeException('Invalid immutable receipt input.');
        $a=json_decode($r['input_json'],true,512,JSON_THROW_ON_ERROR);if(!is_array($a))throw new \RuntimeException('Invalid receipt argument map.');
        if(!is_string($r['registration_json']??null)||hash('sha256',$r['registration_json'])!==($r['registration_sha256']??null)||!is_array($r['dependencies']??null))throw new \RuntimeException('Missing observed registration contract.');
    }

}

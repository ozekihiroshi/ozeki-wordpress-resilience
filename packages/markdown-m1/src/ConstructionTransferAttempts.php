<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Local diagnostic events, independent of originals and the confirmed boundary. */
final class ConstructionTransferAttempts {
    public const KEY='ozeki_resilience_transfer_attempt_v1';
    private static function retain(string $key,array $value): void {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Last-resort fixed diagnostic when the durable failure record cannot be written; no input, credential or exception text is logged.
        try{if(!add_option($key,$value,'',false)&&get_option($key)!==$value)error_log('Ozeki Resilience: transfer diagnostic could not be retained');}
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Last-resort fixed diagnostic when the durable failure record cannot be written; no input, credential or exception text is logged.
        catch(\Throwable $e){error_log('Ozeki Resilience: transfer diagnostic could not be retained');}
    }
    public static function begin(string $trigger,int $from,int $through): string {
        $id=wp_generate_uuid4();
        self::retain(self::KEY.'_start_'.$id,['id'=>$id,'trigger'=>$trigger,'from'=>$from,'through'=>$through,'started_at'=>gmdate('c')]);
        return $id;
    }
    public static function finish(string $id,string $state,string $stage,string $reason): void {
        self::retain(self::KEY.'_end_'.$id,['state'=>$state,'stage'=>$stage,'reason'=>$reason,'finished_at'=>gmdate('c')]);
    }
    public static function recent(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only inventory of fixed tables/keys; a fresh preservation/diagnostic snapshot must not use a stale query cache.
        $keys=$wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 20",$wpdb->esc_like(self::KEY.'_start_').'%'));
        $out=[];
        foreach($keys as $key){
            $start=get_option($key);if(!is_array($start)||empty($start['id']))continue;
            $end=get_option(self::KEY.'_end_'.$start['id'],null);
            $running=get_option(ConstructionPreservation::key().'_lock',null)===$start['id'];
            $out[]=$start+(is_array($end)?$end:['state'=>$running?'running':'result_unknown','stage'=>'unknown','reason'=>$running?'transfer_running':'inspect_attempt']);
        }
        return $out;
    }
    public static function current(): array {
        if(get_option(ConstructionPreservation::key().'_lock',null)!==null)return ['state'=>'running'];
        $saved=get_option(ConstructionPreservation::key(),null);
        if($saved===null)return ['state'=>'initial_required'];
        try{
            $journal=ConstructionOperations::read();
            if(count($journal['entries'])===$saved['through']&&ConstructionContract::hash($journal)===$saved['journal_sha256'])return ['state'=>'confirmed'];
        }catch(\Throwable $e){return ['state'=>'record_error'];}
        return ['state'=>'pending'];
    }
    public static function failureReason(\Throwable $error,string $stage): string {
        if(in_array($error->getMessage(),['S3 content mismatch.','Initial material read-back differs','Reference review read-back differs','Transfer acknowledgment read-back differs'],true))return 'readback_mismatch';
        if($error->getMessage()==='S3 write failed or key conflict.')return 'object_conflict';
        if($error->getMessage()==='S3 versioning must be enabled.')return 'versioning_required';
        if($error instanceof \Aws\Exception\AwsException){
            if(in_array($error->getAwsErrorCode(),['AccessDenied','InvalidAccessKeyId','SignatureDoesNotMatch','ExpiredToken'],true))return 'access_denied';
            if($error->isConnectionError())return 'connection_error';
        }
        return match($stage){'lock'=>'transfer_running','preparation'=>'preparation_error','validate'=>'record_error','acknowledgment'=>'acknowledgment_error',default=>'storage_error'};
    }
    public static function label(string $key): string {
        $pairs=[
            'running'=>['Transfer in progress; wait for its result.','転送実行中です。結果をお待ちください。'],
            'busy'=>['Not started: another transfer is running.','別の転送が実行中のため、今回の要求は開始していません。'],
            'failed'=>['This transfer attempt failed; saved originals remain.','今回の転送試行は失敗しました。保存済み原本は保持されています。'],
            'succeeded'=>['Transfer confirmed. Earlier findings remain below.','転送が確定しました。以前の判定は下に保持されています。'],
            'result_unknown'=>['No completion record; inspect this attempt before retrying.','完了記録がありません。再試行前にこの試行を確認してください。'],
            'transfer_running'=>['Wait for the active transfer; do not clear its lock.','実行中の転送を待ってください。ロックを消去しないでください。'],
            'storage_error'=>['Check storage access and connectivity, then retry the unconfirmed range.','保存先へのアクセス・通信状態を確認し、未確定の範囲を再転送してください。'],
            'readback_mismatch'=>['Read-back differs. Inspect the saved reference and integrity before retrying.','読み戻しが一致しません。再試行前に保存参照と整合性を確認してください。'],
            'object_conflict'=>['Saved key content differs; retain both evidence and originals for review.','保存キーの内容が異なります。証跡と原本を保持して確認してください。'],
            'versioning_required'=>['Enable bucket versioning before retrying.','再試行前にバケットのバージョニングを有効にしてください。'],
            'access_denied'=>['Storage credentials or permissions were rejected. Check the assigned role.','保存先の認証・権限が拒否されました。割り当てたロールを確認してください。'],
            'connection_error'=>['Storage connection failed. Check connectivity before retrying.','保存先への接続に失敗しました。再試行前に通信状態を確認してください。'],
            'record_error'=>['Check saved inputs and references; do not alter originals to force confirmation.','保存入力・参照を確認してください。確定のために原本を改変しないでください。'],
            'acknowledgment_error'=>['Check storage and the local confirmation record before retrying.','再試行前に保存先とローカルの確定記録を確認してください。'],
            'inspect_attempt'=>['Inspect the private execution record; no success is inferred.','非公開の実行記録を確認してください。成功とは推定しません。'],
            'preparation_error'=>['Review source storage settings and consent.','保存元の保存先設定と利用条件の確認を見直してください。'],
            'confirmed'=>['Current recorded range is confirmed in storage.','現在の記録範囲は保存先で確定しています。'],
            'pending'=>['Recorded changes await storage confirmation.','記録済みの変更は保存先での確定待ちです。'],
            'initial_required'=>['Create initial preservation first.','先に初回保存を作成してください。'],
            'scheduled'=>['Automatic transfer','自動転送'],'manual'=>['Administrator request','管理者の要求'],'service'=>['Transfer service','転送処理'],
            'lock'=>['Concurrent execution check','同時実行の確認'],'read_source'=>['Read saved material','保存素材の読取り'],'validate'=>['Validate recorded inputs','記録入力の確認'],
            'transfer'=>['Store and verify resources','保存・資源の照合'],'readback'=>['Read back the confirmed reference','確定参照の読み戻し'],'acknowledgment'=>['Record local confirmation','ローカル確定の記録'],'preparation'=>['Storage preparation','保存先の準備'],'unknown'=>['Stage unknown','工程不明'],
        ];
        return isset($pairs[$key])?SetupReadiness::text(...$pairs[$key]):$key;
    }
    public static function render(array $attempts): void {
        if(!$attempts)return;
        echo '<h2>'.esc_html(SetupReadiness::text('Transfer attempts','転送の試行記録')).'</h2><p>'.esc_html(self::label(self::current()['state'])).'</p>';
        echo '<p>'.esc_html(SetupReadiness::text('Latest 20 requests shown (UTC). Earlier records are retained; success does not erase earlier findings.','直近20要求をUTC時刻で表示します。以前の記録も保持され、成功後も以前の判定は消えません。')).'</p>';
        foreach($attempts as $a)echo '<p>'.esc_html($a['id'].' / '.$a['started_at'].' / '.self::label($a['trigger']).' / '.$a['from'].' → '.$a['through'].' / '.self::label($a['state']).' / '.self::label($a['reason']).' / '.self::label($a['stage']).' / '.($a['finished_at']??'')).'</p>';
    }
}

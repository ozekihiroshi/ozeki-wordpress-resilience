<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/RecordingState.php';
final class SetupReadiness {
    public const TERMS='2026-10-28';
    public static function text(string $en,string $ja): string {return str_starts_with((string)determine_locale(),'ja')?$ja:$en;}
    public static function identity(array $c): string {return RecordingState::binding($c);}
    public static function configured(array $c): bool {return !empty($c['bucket'])&&!empty($c['region'])&&!empty($c['prefix']);}
    public static function accepted(array $c): bool {return self::configured($c)&&($c['terms_version']??'')===self::TERMS;}
    public static function render(array $c): void {
        $t=[self::class,'text'];
        $labels=['preparing'=>['Preparing (including unconfigured)','開始準備中（未設定を含む）'],'capturing'=>['Initial save in progress','初回保存取得中'],'paused'=>['Initial save confirmed; protection off','初回保存確定・保護停止'],'protecting'=>['Protection explicitly enabled','明示的な保護中']];
        echo '<h2>'.esc_html($t(...$labels[RecordingState::phase()])).'</h2>';
        echo '<p>'.esc_html($t('Prepare storage → confirm the initial save → explicitly start protection. Recorded operations and S3 confirmation have separate results.','保存先の準備 → 初回保存の確定 → 明示的な保護開始。操作の記録とS3への確定結果は別々に確認します。')).'</p>';
        echo '<p><strong>'.esc_html($t('Reconstruct only in a private environment. The prepared external worker owns a private workspace outside web serving. Rebuilding does not authorize publication.','再構築は非公開環境でのみ行ってください。準備済みの外部実行器がWeb配信対象外の専用作業領域を管理します。再構築の完了は公開許可を意味しません。')).'</strong></p>';
        $r=(array)get_option('ozeki_resilience_setup_storage',[]);
        echo '<p>'.esc_html(($r['identity']??null)===self::identity($c)&&!empty($r['ok'])?$t('Storage connection confirmed.','保存先への接続を確認済みです。'):$t('Save the destination and confirm storage access.','保存先を設定して接続を確認してください。')).'</p>';
        $suffix=str_starts_with(determine_locale(),'ja')?'-ja':'';
        echo '<p><a href="'.esc_url('https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/construction-operation-guide'.$suffix.'.md').'">'.esc_html($t('Preparation, preservation and reconstruction guide','準備・保全・再構築ガイド')).'</a></p>';
    }
}

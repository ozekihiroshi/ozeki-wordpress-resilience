<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Explicit administrator opt-in; upgrading alone does not start recording. */
final class ConstructionMode {
    public const KEY='ozeki_resilience_construction_mode';
    public static function selected(): bool {return function_exists('get_option')&&get_option(self::KEY,'')==='enabled';}
    public static function enabled(): bool {return self::selected()||(defined('OWR_CONSTRUCTION_ISOLATED')&&OWR_CONSTRUCTION_ISOLATED===true&&defined('OWR_CONSTRUCTION_PERSISTENT')&&OWR_CONSTRUCTION_PERSISTENT===true);}
    private static function text(string $en,string $ja): string {return str_starts_with(function_exists('determine_locale')?determine_locale():'en_US','ja')?$ja:$en;}
    public static function boot(): void {
        add_action('admin_menu',static function(){add_management_page(self::text('Resilience recording mode','Resilience 記録方式'),self::text('Resilience recording mode','Resilience 記録方式'),'manage_options','ozeki-construction-mode',[self::class,'page']);});
        add_action('admin_post_ozeki_construction_mode',[self::class,'save']);
    }
    public static function save(): void {
        if(!current_user_can('manage_options'))wp_die('Not authorized','',['response'=>403]);
        check_admin_referer('ozeki_construction_mode');
        $enable=isset($_POST['enable'])&&$_POST['enable']==='1';
        $job=get_option('ozeki_resilience_construction_job_v1',[]);
        if(!$enable&&in_array($job['state']??'',['queued','running','outcome_unknown'],true))wp_die(esc_html(self::text('Inspect the pending reconstruction before changing modes.','未完了の再構築を確認してから方式を変更してください。')));
        if(!$enable&&self::selected()&&get_option('ozeki_resilience_construction_preservation_v1',null)!==null){
            // Do not silently resume a journal after recording was disabled.
            $key='ozeki_resilience_construction_local_v1_gap';
            if(get_option($key,null)===null&&!add_option($key,['reason'=>'recording_disabled','at'=>gmdate('c')],'',false))wp_die(esc_html(self::text('Could not record the interruption.','中断記録を保存できませんでした。')));
        }
        update_option(self::KEY,$enable?'enabled':'disabled',false);
        if(self::selected()!==$enable)wp_die(esc_html(self::text('Setting was not saved.','設定を保存できませんでした。')));
        wp_safe_redirect(admin_url('tools.php?page='.($enable?'ozeki-construction':'ozeki-construction-mode')));exit;
    }
    public static function page(): void {
        if(!current_user_can('manage_options'))wp_die('Not authorized','',['response'=>403]);
        echo '<div class="wrap"><h1>'.esc_html(self::text('Resilience recording mode','Resilience 記録方式')).'</h1><p>'.esc_html(self::text('Enable the new recording and normal-registration reconstruction path. Existing storage settings and old originals/history are retained. Create a new initial preservation point; old history is not converted.','新しい操作記録・通常登録による再構築を有効にします。既存の保存先設定と旧原本・履歴は保持します。新しい初回保存が必要です。旧履歴は変換しません。')).'</p><p>'.esc_html(self::text('The new mode records source operations without legacy save interception. Existing legacy originals/history remain readable. Judge the new path by its transferred records and per-operation outcomes. Disabling after initial preservation records a gap; re-enabling does not clear it.','新方式では旧方式の保存介入を行いません。既存の旧原本・履歴は読取り可能なまま保持します。新方式の成否は転送記録と各操作の結果で判断してください。初回保存後に無効化すると中断を記録し、再有効化しても消去しません。')).'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ozeki_construction_mode');
        echo '<input type="hidden" name="action" value="ozeki_construction_mode"><label><input type="checkbox" name="enable" value="1" '.checked(self::selected(),true,false).'> '.esc_html(self::text('Enable new recording','新方式の記録を有効にする')).'</label>';
        submit_button(self::text('Save mode','方式を保存'));echo '</form></div>';
    }
}

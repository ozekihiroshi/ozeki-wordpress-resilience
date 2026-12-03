<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/Store.php';
require_once __DIR__.'/SetupReadiness.php';
require_once __DIR__.'/ConstructionAdmin.php';

/** One public entry: baseline, observed operations and the prepared external worker. */
final class Plugin {
    public const CONFIG='ozeki_resilience_m1_config';
    public function boot(): void {
        ConstructionAdmin::boot();
        add_action('admin_menu',function(){add_management_page('Resilience','Resilience','manage_options','ozeki-resilience',[$this,'page']);});
        add_action('admin_post_ozeki_resilience_settings',[$this,'action']);
    }
    public function config(): array {return (array)get_option(self::CONFIG,[]);}
    public function store(): Store {
        $c=$this->config();
        if(!SetupReadiness::accepted($c))throw new \RuntimeException('Save storage settings and confirm the terms first');
        return $this->storeForSetup($c);
    }
    private function storeForSetup(array $c): Store {
        $options=apply_filters('ozeki_resilience_m1_s3_options',['version'=>'latest','region'=>$c['region'],'http'=>['connect_timeout'=>5,'timeout'=>30],'retries'=>1]);
        return new Store(new \Aws\S3\S3Client($options),$c);
    }
    public function action(): void {
        if(!current_user_can('manage_options'))wp_die('Forbidden','',['response'=>403]);
        check_admin_referer('ozeki_resilience_settings');
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Control value is checked by strict equality, an explicit allow-list or anchored format/range validation below; no content sanitization or coercion.
        $operation=$_POST['operation']??null;
        try {
            if($operation==='configure'){
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Control value is checked by strict equality, an explicit allow-list or anchored format/range validation below; no content sanitization or coercion.
                if(($_POST['confirm_terms']??null)!=='1')throw new \RuntimeException('Confirm the terms');
                $c=$this->config();
                foreach(['bucket'=>'/^[a-z0-9][a-z0-9.-]{1,61}[a-z0-9]$/D','region'=>'/^[a-z0-9-]+$/D','prefix'=>'~^[a-zA-Z0-9/_-]+/$~D','owner'=>'/^(?:[0-9]{12})?$/D'] as $key=>$pattern){
                    if(!is_string($_POST[$key]??null))throw new \RuntimeException('Invalid storage setting');
                    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Control value is checked by strict equality, an explicit allow-list or anchored format/range validation below; no content sanitization or coercion.
                    $value=wp_unslash($_POST[$key]);
                    if(!preg_match($pattern,$value))throw new \RuntimeException('Invalid storage setting');
                    $c[$key]=$value;
                }
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Control value is checked by strict equality, an explicit allow-list or anchored format/range validation below; no content sanitization or coercion.
                $role=$_POST['setup_role']??null;
                if(!in_array($role,['source','recovery'],true))throw new \RuntimeException('Invalid site role');
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Control value is checked by strict equality, an explicit allow-list or anchored format/range validation below; no content sanitization or coercion.
                $requested=($_POST['protect']??null)==='1';
                if($requested&&$role!=='source')throw new \RuntimeException('Recovery destinations do not record source operations');
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Control value is checked by strict equality, an explicit allow-list or anchored format/range validation below; no content sanitization or coercion.
                $days=$_POST['retention_days']??'0';
                if(!is_string($days)||!ctype_digit($days)||(int)$days>3650)throw new \RuntimeException('Invalid retention period');
                $c['setup_role']=$role;$c['terms_version']=SetupReadiness::TERMS;$c['setup_version']=2;
                $c['terms_confirmed_at']=gmdate('c');$c['terms_confirmed_by']=get_current_user_id();
                $c['retention_days']=$role==='source'?(int)$days:0;$c['protect']=false;
                if(get_option(self::CONFIG)!==$c&&!update_option(self::CONFIG,$c,false))throw new \RuntimeException('Settings write failed');
                if(get_option(self::CONFIG)!==$c)throw new \RuntimeException('Settings read-back failed');
                if($requested){
                    $this->storeForSetup($c)->checkSetupStorage();
                    RecordingState::start($c);$c['protect']=true;
                    if(!update_option(self::CONFIG,$c,false)||get_option(self::CONFIG)!==$c)throw new \RuntimeException('Protection write failed');
                }
            }elseif($operation==='setup_check'){
                $c=$this->config();$this->store()->checkSetupStorage();
                update_option('ozeki_resilience_setup_storage',['identity'=>SetupReadiness::identity($c),'ok'=>true,'at'=>gmdate('c')],false);
            }else throw new \RuntimeException('Unknown settings operation');
            update_option('ozeki_resilience_settings_notice','saved',false);
        }catch(\Throwable $e){
            // Fixed user guidance; SDK messages and request values are not exposed.
            update_option('ozeki_resilience_settings_notice','incomplete',false);
        }
        wp_safe_redirect(admin_url('tools.php?page=ozeki-resilience'));exit;
    }
    private function form(string $operation): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('ozeki_resilience_settings');
        echo '<input type="hidden" name="action" value="ozeki_resilience_settings"><input type="hidden" name="operation" value="'.esc_attr($operation).'">';
    }
    public function page(): void {
        if(!current_user_can('manage_options'))return;
        $t=[SetupReadiness::class,'text'];$c=$this->config();
        echo '<div class="wrap"><h1>Ozeki Resilience</h1>';
        SetupReadiness::render($c);
        if(get_option('ozeki_resilience_settings_notice')==='incomplete')echo '<p role="alert">'.esc_html($t('Settings or protection start was not completed. Check the destination, consent, initial-save result and interruption notices. If changes occurred while paused, create a new initial save. Normal WordPress editing remains available.','設定または保護開始が未完了です。保存先・同意・初回保存の結果・中断通知を確認してください。停止中に変更があった場合は新しい初回保存が必要です。WordPressの通常編集は継続できます。')).'</p>';
        echo '<h2>'.esc_html($t('Storage and protection','保存先と保護')).'</h2>';$this->form('configure');
        echo '<p><label>'.esc_html($t('Site role','サイトの用途')).' <select name="setup_role">';
        foreach(['source'=>['Protect this site','このサイトを保護'],'recovery'=>['Reconstruct another site','別サイトを再構築']] as $role=>$label)echo '<option value="'.esc_attr($role).'" '.selected($c['setup_role']??'source',$role,false).'>'.esc_html($t(...$label)).'</option>';
        echo '</select></label></p>';
        foreach(['bucket'=>['Bucket','バケット'],'region'=>['Region','リージョン'],'prefix'=>['Dedicated prefix (ending in /)','専用prefix（末尾は /）'],'owner'=>['Owner account ID (optional)','所有者アカウントID（任意）']] as $key=>$label)echo '<p><label>'.esc_html($t(...$label)).' <input name="'.esc_attr($key).'" size="63" style="max-width:100%" value="'.esc_attr((string)($c[$key]??'')).'"></label></p>';
        echo '<p><label><input type="checkbox" name="protect" value="1" '.checked(RecordingState::recording(),true,false).'> '.esc_html($t('Start protection after the initial save is confirmed','初回保存の確定後に保護を開始する')).'</label></p>';
        echo '<p>'.esc_html($t('Keep this off during preparation. Pause editing from the initial save until explicit protection starts. A recovery destination remains off.','準備中はオフにしてください。初回保存から明示的な保護開始まで編集を止めてください。復旧先はオフのままにします。')).'</p>';
        echo '<p><label>'.esc_html($t('Optional S3 retention days (0: no requested lock)','任意のS3保持日数（0：ロックを要求しない）')).' <input name="retention_days" type="number" min="0" max="3650" value="'.(int)($c['retention_days']??0).'"></label></p>';
        echo '<p>'.esc_html($t('Existing bucket retention still applies. This product does not schedule checkpoints or delete saved resources.','既存のバケット保持条件は引き続き適用されます。この製品は定期Checkpointや保存資源の自動削除を行いません。')).'</p>';
        $suffix=str_starts_with(determine_locale(),'ja')?'-ja':'';
        echo '<p><a href="'.esc_url('https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/terms-of-use'.$suffix.'.md').'">'.esc_html($t('Terms and saved content','利用条件と保存対象')).'</a></p>';
        echo '<p><label><input type="checkbox" name="confirm_terms" value="1" required> '.esc_html($t('I approve access to this Amazon S3 storage for preservation or reconstruction. AWS charges apply.','保全・再構築のため、このAmazon S3保存先への接続を了承します。AWSの利用料金が発生します。')).'</label></p>';
        submit_button($t('Save settings','設定を保存'));echo '</form>';
        $this->form('setup_check');submit_button($t('Check storage (read-only)','保存先を確認（読取りのみ）'));echo '</form>';
        echo '<p><a href="'.esc_url(admin_url('tools.php?page=ozeki-construction')).'">'.esc_html($t('Initial save, recorded operations and reconstruction results','初回保存・操作記録・再構築結果')).'</a></p></div>';
    }
}

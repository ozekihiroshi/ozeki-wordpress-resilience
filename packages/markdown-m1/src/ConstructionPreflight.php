<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Read-only destination checks. Collect all findings before any registration. */
final class ConstructionPreflight {
    public const KEY='ozeki_resilience_construction_preflight_v1';
    public static function message(string $key): string {
        $labels=[
            'uploads_not_writable'=>['Upload directory is not writable','アップロード先に書き込めません'],
            'prepare_upload_directory'=>['Prepare a writable upload directory, then check again','書込み可能なアップロード先を用意し、再確認してください'],
            'invalid_plugin_requirement'=>['Recorded plugin requirement is invalid','記録されたプラグインの準備条件が不正です'],
            'review_saved_inventory'=>['Review the recorded software inventory','記録されたソフトウェア一覧を確認してください'],
            'preparation_incomplete'=>['Destination preparation incomplete','復旧先の準備確認が未完了'],
            'confirm_private_destination'=>['Confirm isolation and reader-only storage, then check again','非公開・読取り専用の準備を確認し、再確認してください'],
            'permission_missing'=>['Administrator permission missing','管理者の権限が不足'],
            'prepare_administrator'=>['Prepare the required administrator permissions','必要な管理者権限を用意してください'],
            'plugin_inactive'=>['Required plugin is not active','必要なプラグインが有効ではありません'],
            'plugin_version_differs'=>['Plugin version differs from the recorded version','記録されたプラグインとバージョンが異なります'],
            'install_and_activate_recorded_version'=>['Install and activate the recorded version, then check again','記録された版を導入・有効化し、再確認してください'],
            'prepare_recorded_version'=>['Prepare the recorded version, then check again','記録された版を用意し、再確認してください'],
            'account_conflict'=>['An account already uses this login or email','ログイン名またはメールアドレスが既存の会員と競合'],
            'slug_conflict'=>['An existing page or post uses this slug','ページまたは投稿のスラッグが競合'],
            'prepare_clean_destination'=>['Resolve the conflict on the recovery site before starting','開始前に復旧先の競合を解消してください'],
            'saved_material_unavailable'=>['Saved material could not be read','保存素材を読み取れません'],
            'saved_operation_unavailable'=>['Saved operation could not be read','保存した操作を読み取れません'],
            'check_reader_access_and_saved_object'=>['Check read access and the listed saved object, then check again','読取り権限と該当の保存オブジェクトを確認し、再確認してください'],
        ];
        return isset($labels[$key])?SetupReadiness::text(...$labels[$key]):$key;
    }
    public static function inspect(array $kit,array $plan): array {
        $issues=[];$notices=[];
        $add=static function($target,$reason,$next)use(&$issues,&$notices){
            $row=['target'=>$target,'reason'=>$reason,'next_action'=>$next];
            if($reason==='preparation_incomplete')$issues[]=$row;
            else $notices[]=$row;
        };
        if(!ConstructionPreparation::ready())$add('destination','preparation_incomplete','confirm_private_destination');
        foreach(['edit_posts','edit_pages','upload_files','create_users'] as $cap)if(!current_user_can($cap))$add('permission:'.$cap,'permission_missing','prepare_administrator');
        if(function_exists('wp_upload_dir')){
            $uploads=wp_upload_dir(null,false);
            if(!empty($uploads['error'])||!is_dir($uploads['basedir'])||!wp_is_writable($uploads['basedir']))$add('uploads','uploads_not_writable','prepare_upload_directory');
        }
        foreach($kit['manifest']['software_inventory']['plugins']??[] as $file=>$header){
            if(!is_string($file)||!preg_match('~^[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+\.php$~D',$file)){$add('software','invalid_plugin_requirement','review_saved_inventory');continue;}
            if(!in_array($file,(array)get_option('active_plugins'),true)){$add($file,'plugin_inactive','install_and_activate_recorded_version');continue;}
            if((get_file_data(WP_PLUGIN_DIR.'/'.$file,['Version'=>'Version'])['Version']??'')!==($header['version']??null))$add($file,'plugin_version_differs','prepare_recorded_version');
        }
        foreach($plan['authors'] as $id=>$r)if(username_exists($r['user_login'])||email_exists($r['user_email']))$add('author:'.$id,'account_conflict','prepare_clean_destination');
        foreach($plan['posts'] as $p)if(in_array($p['post_type'],['post','page'],true)&&$p['post_name']!==''){
            if(get_posts(['post_type'=>$p['post_type'],'post_status'=>'any','name'=>$p['post_name'],'numberposts'=>1,'fields'=>'ids']))$add('post:'.$p['ID'],'slug_conflict','prepare_clean_destination');
        }
        return ['state'=>$issues?'not_started':'ready','issues'=>$issues,'notices'=>$notices,'checked_at'=>gmdate('c'),'material_findings'=>$plan['deferred']??[]];
    }
}

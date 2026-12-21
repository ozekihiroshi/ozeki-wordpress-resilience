<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
require_once __DIR__.'/RecordingState.php';
require_once __DIR__.'/AdminControl.php';
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionPreservation.php';
require_once __DIR__.'/BaselineMaterials.php';
require_once __DIR__.'/ConstructionCapture.php';
require_once __DIR__.'/ConstructionJob.php';
require_once __DIR__.'/SetupReadiness.php';
require_once __DIR__.'/ConstructionFollow.php';
require_once __DIR__.'/FlamingoReconstruction.php';

/** Management entry; recording requires explicit protection start. */
final class ConstructionAdmin {
    private static ?Store $isolatedStore=null;
    public static function enabled(): bool {return true;}
    public static function boot(?Store $isolatedStore=null): void {
        if(!self::enabled())return;
        self::$isolatedStore=$isolatedStore;
        (new ConstructionCapture())->boot();
        add_action('admin_menu',static fn()=>add_management_page(SetupReadiness::text('Construction preservation','構築記録の保全'),SetupReadiness::text('Construction preservation','構築記録の保全'),'manage_options','ozeki-construction',[self::class,'page']));
        add_action('admin_post_ozeki_resilience_construction',[self::class,'action']);
        add_action('ozeki_resilience_construction_flush',[self::class,'flushPending']);
    }
    public static function store(): Store {self::authorize();return self::$isolatedStore??(new Plugin())->store();}
    public static function scheduleTransfer(): void {
        if(!self::enabled())return;
        $c=(array)get_option('ozeki_resilience_m1_config',[]);
        if(!RecordingState::recording())return;
        if(!wp_next_scheduled('ozeki_resilience_construction_flush'))wp_schedule_single_event(time()+10,'ozeki_resilience_construction_flush');
    }
    public static function flushPending(): void {
        if(!self::enabled())return;
        $p=new Plugin();$c=$p->config();
        if(!RecordingState::recording())return;
        self::transfer('scheduled');
        // No retry loop, periodic backup, or deletion scheduling is added.
    }
    private static function transfer(string $trigger): void {
        $service=null;
        try{
            $p=new Plugin();$c=$p->config();
            if(($c['setup_role']??'source')!=='source'||!SetupReadiness::accepted($c))throw new \RuntimeException('Prepared source storage and consent required');
            $service=new ConstructionPreservation(self::$isolatedStore??$p->store(),SetupReadiness::identity($c));$service->flush($trigger);
        }
        catch(\Throwable $e){
            // The service retains its own attempt. Only pre-service failures
            // need a separate event. Never overwrite a shared latest notice.
            if($service===null){$id=ConstructionTransferAttempts::begin($trigger,0,0);ConstructionTransferAttempts::finish($id,'failed','preparation','preparation_error');}
        }
    }
    private static function service(): ConstructionPreservation {
        $p=new Plugin();$c=$p->config();
        if(($c['setup_role']??'source')!=='source'||!SetupReadiness::accepted($c))throw new \RuntimeException('Prepared source storage and consent required');
        return new ConstructionPreservation(self::store(),SetupReadiness::identity($c));
    }
    public static function authorize(): void {
        if(!self::enabled()||!current_user_can('manage_options'))throw new \RuntimeException('Construction administration not authorized');
    }
    public static function stateText(string $state): string {
        $labels=[
            'interrupted'=>['Execution interrupted; continue with --resume and the same private worker directory','実行が中断しました。同じ非公開の作業ディレクトリを指定し --resume で継続してください'],
            'partial'=>['Reconstruction partly completed. Available content can be reviewed; unfinished items are listed below.','一部の再構築が完了しました。戻った資料は確認・利用できます。未完了の対象を下に表示します。'],
            'registered_pending_verification'=>['Registered; information verification remains incomplete','登録済み・情報の照合は未完了'],
            'not_started'=>['No recorded operations','操作記録なし'], 'recorded'=>['Operations recorded locally','操作記録あり'],
            'transfer_running'=>['Transfer in progress or interrupted. Check the active transfer before retrying.','転送処理中または中断。再試行前に実行状況を確認してください。'],
            'gap'=>['Unrecorded change detected; preservation is incomplete','未記録の変更を検出・保全未完了'], 'outcome_unknown'=>['Operation outcome is unknown','操作結果が不明'],
            'unsupported'=>['An operation requires an additional recording contract','記録の契約が不足している操作あり'], 'record_error'=>['Record integrity could not be confirmed','記録の整合性を確認できません'],
            'writer_busy_or_interrupted'=>['Recording is running or was interrupted','記録処理が実行中、または中断しています'],
            'initial_required'=>['Initial preservation required','初回保存が必要'], 'pending'=>['Transfer pending','転送待ち'], 'confirmed'=>['Current recorded range is confirmed in storage.','現在の記録範囲は保存先で確定しています。'],
            'destination_changed'=>['Storage destination differs','保存先が変更されています'], 'storage_not_ready'=>['Storage preparation required','保存先の準備が必要'],
            'not_requested'=>['Reconstruction not requested','再構築は未要求'], 'queued'=>['Waiting for the prepared local worker','準備済みローカル実行器の開始待ち'],
            'worker_contact_lost'=>['Worker contact lost. Continue unattempted work with --resume and the private worker directory. Unknown registrations are not repeated.','実行器との連絡が途絶えています。非公開の作業ディレクトリを指定し、--resume で未処理分を継続してください。結果不明の登録は繰り返しません。'],
            'running'=>['Reconstruction running; do not start another worker','再構築中・別の実行器を開始しないでください'],
            'claim_outcome_unknown'=>['Worker start is uncertain; do not retry automatically','実行器の開始結果が不明・自動再試行不可'],
            'registered_pending_use_check'=>['Registration finished; usage checks remain','通常登録が終了・利用確認待ち'], 'held'=>['Reconstruction held; inspect the private result','再構築を保留・非公開の結果記録を確認してください'],
        ];
        $pair=$labels[$state]??['Unknown state; no completion claimed','状態不明・完了として扱いません'];return SetupReadiness::text(...$pair);
    }
    public static function recoveryGuidance(): string {
        return SetupReadiness::text(
            'Retain originals and private worker evidence. For interrupted execution or lost worker contact, first confirm that the old worker has stopped, then use --resume with the same private worker directory to continue unattempted work. Do not clear claims or repeat registrations with unknown outcomes. To start over, prepare a new private destination and use the same confirmed original reference. Do not automatically publish, roll back, or overwrite prepared settings.',
            '原本と非公開の実行証跡を保持してください。実行中断・実行器との連絡断の場合は、旧実行器の停止を確認してから、同じ非公開の作業ディレクトリで --resume を使い未試行分を継続します。ロック解除や結果不明の登録の繰返しは行いません。最初からやり直す場合は、新しい非公開の復旧先で同じ確定原本を使います。自動公開・自動巻戻し・準備済み設定の上書きは行いません。'
        );
    }
    public static function action(): void {
        if(!self::enabled()||!current_user_can('manage_options'))wp_die(esc_html(SetupReadiness::text('Not authorized.','権限がありません。')),'',['response'=>403]);
        self::authorize();check_admin_referer('ozeki_resilience_construction');
        $op=AdminControl::read('operation');
        if($op==='flush'){
            self::transfer('manual');wp_safe_redirect(admin_url('tools.php?page=ozeki-construction'));return;
        }
        try {
            if($op==='prepare'){
                $checks = [];
                foreach (['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready'] as $key) {
                    $checks[$key] = AdminControl::read($key);
                }
                ConstructionPreparation::confirm($checks);
            }elseif($op==='queue'){
                $p=new Plugin();$c=$p->config();
                if(($c['setup_role']??'')!=='recovery')throw new \RuntimeException('Prepare a separate recovery destination');
                if(!is_string($_POST['commit']??null))throw new \RuntimeException('Commit reference missing');
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- commitReference applies the standard sanitizer with normalization rejection, then exact schema/type/format validation.
                $json=wp_unslash($_POST['commit']);
                $ref=AdminControl::commitReference($json);
                $result=(new ConstructionJob(self::store(),SetupReadiness::identity($c)))->queue($ref);
                if(($result['state']??'')==='not_started'){
                    update_option(ConstructionPreservation::key().'_notice','not_started',false);
                    wp_safe_redirect(admin_url('tools.php?page=ozeki-construction'));exit;
                }
            }elseif($op==='new_stream'){
                if(AdminControl::read('trust_initial')!=='1')throw new \RuntimeException('Confirm editing is paused');
                ConstructionStream::restart();
            }elseif($op==='initial'){
                $s=self::service();
                if(AdminControl::read('trust_initial')!=='1')throw new \RuntimeException('Confirm the initial site and pause editing');
                $s->initial(static function(){ $snapshot=new BaselineMaterials(self::store());$ref=$snapshot->capture(true,[]);return $snapshot->load($ref['manifest'],true); });
            }
            else throw new \RuntimeException('Unknown construction action');
            delete_option(ConstructionPreservation::key().'_reason');
            update_option(ConstructionPreservation::key().'_notice','confirmed',false);
        }catch(\Throwable $e){
            $reason=match(true){
                str_starts_with($e->getMessage(),'Pause protection before')=>'pause',
                str_starts_with($e->getMessage(),'Prepare and activate'),str_starts_with($e->getMessage(),'Prepared plugin version')=>'software',
                str_starts_with($e->getMessage(),'Confirm destination'),str_starts_with($e->getMessage(),'Preparation confirmation')=>'preparation',
                str_starts_with($e->getMessage(),'Existing reconstruction')=>'existing',
                str_starts_with($e->getMessage(),'Reconstruction material')=>'material',
                default=>'inspect',
            };
            update_option(ConstructionPreservation::key().'_reason',$reason,false);
            // Never expose input bodies, AWS errors, credentials, or exception paths.
            update_option(ConstructionPreservation::key().'_notice','incomplete',false);
        }
        wp_safe_redirect(admin_url('tools.php?page=ozeki-construction'));exit;
    }
    /** The activity log never decides the current storage status. */
    public static function preservationText(array $status): string {
        if($status['state']==='gap'&&$status['transfer']==='confirmed'){
            return SetupReadiness::text('Recorded items transferred. Changes are missing. Pause edits and start a new initial save.','記録済みの分は転送済みですが、未記録の変更があります。編集を一時中断し、新しい初回保存を開始してください。');
        }
        return SetupReadiness::text('Local journal: ','操作記録：').self::stateText($status['state'])
            .' / '.SetupReadiness::text('Storage: ','保存先：').self::stateText($status['transfer']);
    }
    public static function page(): void {
        self::authorize();$t=static fn($en,$ja)=>SetupReadiness::text($en,$ja);
        echo '<div class="wrap"><h1>'.esc_html($t('Construction preservation','構築記録の保全')).'</h1>';
        $source=((new Plugin())->config()['setup_role']??'source')==='source';
        $preflight=$source?[]:get_option(ConstructionPreflight::KEY,[]);
        if(!empty($preflight['notices'])){
            echo '<h3>'.esc_html(SetupReadiness::text('Preparation notices — independent resources can continue','準備に関する通知 — 独立した対象は続行できます')).'</h3>';
            foreach($preflight['notices'] as $issue)echo '<p>'.esc_html($issue['target'].' — '.ConstructionPreflight::message($issue['reason']).' / '.ConstructionPreflight::message($issue['next_action'])).'</p>';
        }
        if(($preflight['state']??'')==='not_started'){
            echo '<h2>'.esc_html($t('Not started — prepare these conditions and check again','未開始 — 以下を準備して再確認してください')).'</h2>';
            foreach($preflight['issues'] as $issue)echo '<p>'.esc_html($issue['target'].' — '.ConstructionPreflight::message($issue['reason']).' / '.ConstructionPreflight::message($issue['next_action'])).'</p>';
        }
        if($source){
            echo '<p>'.esc_html($t('Local registration is not a confirmed preservation point. Unknown or unrecorded changes remain on hold.','通常登録の成功は保全の確定ではありません。結果不明・記録のない変更は保留します。')).'</p>';
            try{$status=self::service()->status();}catch(\Throwable $e){$status=ConstructionJournal::status()+['transfer'=>'storage_not_ready'];}
            echo '<p>'.esc_html(self::preservationText($status)).'</p>';
            echo '<p>'.esc_html($t('Storage confirmation is not proof of reconstructability. Check material scope and missing references below.','保存先での確定は再構築可能性の証明ではありません。素材の対象区分と参照不足を確認してください。')).'</p>';
            echo '<p>'.esc_html(RecordingState::recording()?$t('Protection is on.','保護は有効です。'):$t('Protection is off.','保護は無効です。')).'</p>';
            if(isset($status['confirmed_through'])){
                echo '<h3>'.esc_html($t('Checks at the last confirmed point','直近の確定時点での確認結果')).'</h3>';
                $assessment=$status['material_assessment']??['state'=>'unassessed','items'=>[]];
                $review=$status['reference_review']??['state'=>'unassessed'];
                echo '<p>'.esc_html($t('Save-time reference check / additions / recheck: ','保存時の参照チェック・追加・再チェック： ').$review['state']).'</p>';
                foreach($review['after']??[] as $target=>$reasons)if($reasons)echo '<p>'.esc_html($target.' — '.implode('; ',$reasons)).'</p>';
                if(!empty($review['additions'])){
                    echo '<details><summary>'.esc_html($t('References acquired during preservation','保存時に追加取得した参照')).'</summary>';
                    foreach($review['additions'] as $addition)echo '<p>'.esc_html($addition['target'].' — '.$addition['method']).'</p>';
                    echo '</details>';
                }
                $labels=['supported'=>['Material present; normal registration still needs verification','素材あり・通常登録の確認は別途必要'],'missing'=>['Required material or reference missing','必要素材・参照が不足'],'excluded'=>['Outside automatic application scope','自動適用の対象外'],'legacy_unavailable'=>['Legacy receipt: original registration input unavailable','旧受信記録：通常登録の入力原本なし'],'safety_review'=>['Application requires safety review','適用前の安全確認が必要']];
                echo '<p>'.esc_html($assessment['state']==='complete'&&!empty($status['operation_contracts_complete'])?$t('Checks complete for the listed material types only; other adapters and successful reconstruction still require verification.','記載した対象種類の素材確認が完了しました。他のアダプターと再構築の成功は別途確認が必要です。'):$t('Material checks incomplete or not performed. Do not treat this as complete preservation for reconstruction.','素材確認が未完了または未実施です。再構築に必要な完全保存として扱わないでください。')).'</p>';
                echo '<p>'.esc_html($t('Assessment scope: posts, pages, Markdown, attachments, Flamingo input availability, and CF7 settings.','今回の素材判定範囲：投稿・固定ページ・Markdown・添付・Flamingo入力の有無・CF7設定。')).'</p>';
                foreach($assessment['items'] as $target=>$item)if($item['state']!=='supported')echo '<p>'.esc_html($target.' — '.$t(...($labels[$item['state']]??['Unknown','不明']))).' <code>'.esc_html(wp_json_encode($item['reasons']??[$item['reason']??''])).'</code></p>';
            }
            echo '<p>'.esc_html($t('Recorded operations / transferred through: ','記録した操作数／保存先へ転送済み番号： ')).esc_html((string)($status['count']??'?').' / '.(string)($status['confirmed_through']??'—')).'</p>';
            echo '<p>'.esc_html($t('Transferred records may include unknown outcomes. Transfer does not turn them into successful registrations.','転送済みの記録にも結果不明の操作を含む場合があります。転送によって登録成功に変わることはありません。')).'</p>';
        }
        $job=ConstructionJob::summary();
        if(!$source||$job['state']!=='not_requested')echo '<p>'.esc_html(self::stateText($job['state'])).'</p>';
        if(isset($job['counts'])){
            $n=$job['counts'];
            echo '<p>'.esc_html(sprintf(SetupReadiness::text('Operations: %d total / %d registered / %d verified / %d verification pending / %d outcome unknown / %d mismatches / %d verification errors','操作数：対象 %d / 登録済み %d / 照合一致 %d / 照合待ち %d / 結果不明 %d / 不一致 %d / 照合エラー %d'),$n['total'],$n['registered'],$n['verified'],$n['verification_pending'],$n['outcome_unknown'],$n['mismatch'],$n['verification_error'])).'</p>';
        }
        if(!empty($job['items'])){
            echo '<details><summary>'.esc_html($t('Operation results (not document counts)','操作別の結果（文書件数ではありません）')).'</summary><table><thead><tr><th>'.esc_html($t('Target','対象')).'</th><th>'.esc_html($t('Registration','登録')).'</th><th>'.esc_html($t('Verification','照合')).'</th></tr></thead><tbody>';
            $labels=['pending'=>['Not completed','未完了'],'not_reported'=>['No result received; inspect private worker evidence','結果未受信・非公開の実行証跡を確認'],'attempting'=>['Outcome unknown','結果不明'],'outcome_unknown'=>['Outcome unknown','結果不明'],'registered'=>['Registered','登録済み'],'matched'=>['Matched','一致'],'mismatch'=>['Mismatch; inspect the target in private evidence','不一致・非公開の証跡で対象を確認'],'error'=>['Verification failed','照合失敗'],'skipped'=>['Source operation rejected','保存元で拒否'],'not-applicable'=>['Not applicable','適用対象外']];
            foreach($job['items'] as $item){echo '<tr><td>'.esc_html($item['target'].(!empty($item['title'])?' — '.$item['title']:'')).'</td>';foreach(['registration','verification'] as $k)echo '<td>'.esc_html($t(...($labels[$item[$k]]??['Unknown','不明']))).'</td>';echo '</tr>';
                if(!empty($item['next_action'])){
                    $reviewRegistered=['Registration returned an identity. Review the content difference before publication; subsequent independent work has continued.','登録先のIDは取得できています。公開前に内容の差異を確認してください。続行可能な後続処理は継続しています。'];
                    $actions=['review_material'=>['Original retained. Review this item’s saved input and normal registration requirements; repair it manually or prepare the private destination again after resolving the cause.','原本は保持されています。この対象の保存入力・通常登録の条件を確認し、手動で修復するか、原因を解消して非公開の復旧先を準備し直してください。'],'resolve_dependency'=>['A required earlier item is incomplete. Resolve that item first; unrelated recovered content remains available.','参照する先行対象が未完了です。その対象を先に解決してください。関係のない復旧済み資料は利用できます。'],'inspect_unknown'=>['The registration outcome is unknown. Check the actual result and confirm the worker has stopped before retrying; do not duplicate the operation.','登録結果が不明です。実際の登録結果と実行器の停止を確認してからやり直してください。操作を重複実行しないでください。']];
                    $why=match($item['next_action']){'resolve_dependency'=>$t('A referenced item is incomplete.','参照先の対象が未完了です。'),'inspect_unknown'=>$t('The registration request did not return a confirmed result.','登録要求の結果を確認できていません。'),default=>$t('This item needs review of its saved registration procedure, inputs or read-back result.','この対象の保存された登録手順・入力、または登録後の照合結果を確認する必要があります。')};
                    $actions['review_registered_content']=$reviewRegistered;
                    echo '<tr><td colspan="3">'.esc_html($t('Reason: ','理由：').$why).'<br>'.esc_html($t('Next action: ','次の操作：').$t(...($actions[$item['next_action']]??$actions['review_material']))).'<details><summary>'.esc_html($t('Technical details','詳細情報')).'</summary>'.esc_html($item['reason']??'').'</details></td></tr>';
                }
            }
            echo '</tbody></table></details>';
            if($job['state']==='partial')echo '<p>'.esc_html($t('Keep server access controls in place. Review recovered pages in WordPress, then resolve unfinished items. If starting again, retain this result and select the same confirmed point on a prepared private destination. No automatic publication or duplicate retry is performed.','サーバーの非公開制限を維持し、戻ったページをWordPressで確認してから未完了の対象を解決してください。やり直す場合はこの結果を控え、準備済みの非公開復旧先で同じ確定点を選びます。自動公開や重複再試行は行いません。')).'</p>';
        }
        if($source&&isset($status['commit']))echo '<p>'.esc_html($t('Confirmed reference (use only on a prepared separate destination):','確定記録の参照（準備した別の復旧先で使用）')).'</p><pre>'.esc_html(wp_json_encode($status['commit'])).'</pre>';
        $notice=get_option(ConstructionPreservation::key().'_notice');
        $attempts=ConstructionTransferAttempts::recent();
        ConstructionTransferAttempts::render($attempts);
        if($notice==='incomplete')echo '<p>'.esc_html($t('An earlier request was incomplete. Check the current status before retrying.','以前の要求に未完了通知があります。再試行前に現在の状態を確認してください。')).'</p>';
        if($source)foreach(['initial'=>$t('Create initial preservation point','初回保存を作成'),'flush'=>$t('Confirm pending records in storage','未転送の記録を保存先で確定'),'new_stream'=>$t('Prepare a new initial save; retain earlier records','以前の記録を保全して、新しい初回保存を準備')] as $op=>$label){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ozeki_resilience_construction');
            echo '<input type="hidden" name="action" value="ozeki_resilience_construction"><input type="hidden" name="operation" value="'.esc_attr($op).'">';
            if(in_array($op,['initial','new_stream'],true))echo '<label><input type="checkbox" name="trust_initial" value="1" required> '.esc_html($t('I trust this initial site and have paused editing.','初回保存の内容を確認し、編集を停止しました。')).'</label> ';
            submit_button($label,'secondary','submit',false);echo '</form>';
        }
        $reason=get_option(ConstructionPreservation::key().'_reason','');
        $reasons=['pause'=>['Pause editing and turn off protection in Storage and protection before preparing a new initial save. Existing records remain available.','新しい初回保存を準備する前に編集を止め、「保存先と保護」で保護をオフにしてください。既存の記録は保持されます。'],'software'=>['Install and activate the recorded supported plugin version separately, then retry preparation.','記録された対応プラグインの版を別途導入・有効化し、準備確認をやり直してください。'],'preparation'=>['Complete the destination preparation checklist before queueing.','予約前に復旧先の準備確認を完了してください。'],'existing'=>['A job already exists. Keep its evidence; use a new private destination to retry.','既存ジョブがあります。証跡を保持し、新しい非公開の復旧先でやり直してください。'],'material'=>['Material or application conditions are incomplete. Inspect the private preparation report; do not invent missing data.','素材または適用条件が不足しています。非公開の準備記録を確認し、不足を推測で補わないでください。'],'inspect'=>['Inspect private worker evidence and the selected original reference. No completion is claimed.','非公開の実行証跡と選択した原本参照を確認してください。完了として扱いません。']];
        if(isset($reasons[$reason]))echo '<p>'.esc_html($t(...$reasons[$reason])).'</p>';
        if($source){
            echo '<p>'.esc_html($t('Request reconstruction on a separate private site configured for recovery.','再構築は復旧用に設定した別の非公開サイトから要求してください。')).'</p></div>';
            return;
        }
        echo '<h2>'.esc_html($t('Destination preparation','復旧先の準備確認')).'</h2><p>'.esc_html($t('These are administrator confirmations, not an automatic firewall or IAM test. Confirm again after changes and within 24 hours before starting. The plugin never removes server access controls.','これは管理者による確認記録であり、ファイアウォールやIAMの自動検査ではありません。設定変更後、および開始前24時間以内に再確認してください。プラグインはサーバーのアクセス制限を解除しません。')).'</p>';
        echo '<p>'.esc_html(ConstructionPreparation::ready()?$t('Preparation confirmed for this administrator and destination.','この管理者と復旧先の準備確認は有効です。'):$t('Preparation incomplete, expired, or not a recovery-only destination.','準備未完了・期限切れ、または復旧専用の設定ではありません。')).'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ozeki_resilience_construction');
        echo '<input type="hidden" name="action" value="ozeki_resilience_construction"><input type="hidden" name="operation" value="prepare">';
        foreach(['private_gate'=>['Server access control covers the entire destination, including media and REST; I will retain it until review.','メディア・RESTを含む復旧先全体にサーバーのアクセス制限を設定し、確認完了まで維持します。'],'anonymous_checks'=>['From an untrusted connection, page, REST and a test attachment are denied without credentials.','許可していない接続元から、ページ・REST・確認用添付への認証なしアクセスが拒否されました。'],'outbound_blocked'=>['Mail and outbound integrations are contained; no live notifications will be sent.','メールと外部連携を停止または試験内に収容し、実際の通知を送信しません。'],'reader_only'=>['Source storage uses read-only credentials; protection and deletion are off on this destination.','原本保存先には読取り専用権限で接続し、この復旧先の保護開始・削除はオフです。'],'worker_ready'=>['Python, WP-CLI, supported software and private evidence storage are prepared.','Python・WP-CLI・対応ソフトウェアと公開領域外の証跡保存先を準備しました。']] as $key=>$pair)echo '<p><label><input type="checkbox" name="'.esc_attr($key).'" value="1" required> '.esc_html($t(...$pair)).'</label></p>';
        submit_button($t('Record preparation confirmation','準備確認を記録'),'secondary','submit',false);echo '</form>';
        echo '<h2>'.esc_html($t('If reconstruction is incomplete','未完了の場合')).'</h2><p>'.esc_html(self::recoveryGuidance()).'</p><p>'.esc_html($t('Registration and verification are not publication approval. Review administrator/member/guest access before manually changing server access controls. A reconstructed site needs separate storage and a new initial preservation point before protection starts.','登録・照合完了は公開承認ではありません。管理者・会員・非会員の利用を確認してから、サーバーの制限解除を別途判断してください。再構築先を保全する場合は別の保存領域と新しい初回保存が必要です。')).'</p>';
        echo '<h2>'.esc_html($t('Request normal registration on this destination','この復旧先で通常登録を要求')).'</h2><p>'.esc_html($t('A prepared local worker is required. This page does not install software or start a shell. Uncertain jobs are never retried automatically.','準備済みのローカル実行器が必要です。この画面はソフトウェアの導入やシェルの起動を行いません。結果不明の作業は自動再実行しません。')).'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('ozeki_resilience_construction');
        echo '<input type="hidden" name="action" value="ozeki_resilience_construction"><input type="hidden" name="operation" value="queue"><textarea name="commit" rows="4" cols="80" required aria-label="'.esc_attr($t('Confirmed commit reference','確定記録の参照')).'"></textarea>';
        submit_button($t('Queue reconstruction','再構築を予約'),'secondary','submit',false);echo '</form>';
        echo '</div>';
    }
}

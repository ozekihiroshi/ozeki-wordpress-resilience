# Private deployment candidate: update and reconstruction

This candidate can replace the installed `ozeki-resilience` plugin through WordPress's normal ZIP upload. It is not a WordPress.org submission. Uploading alone does not enable the new recording path.

1. Keep the previous plugin ZIP and the previous value of `ozeki_resilience_construction_mode`. Do not change S3 destination, protection, retention, or deletion settings.
2. Upload the candidate under Plugins > Add New > Upload Plugin and choose replacement of the installed plugin.
3. Under Tools > Resilience recording mode, enable new recording. No wp-config.php edit is required. Existing legacy preservation remains active as well; its success is not evidence of success of the new path.
4. Briefly pause editing, then use Tools > Construction preservation to create a new initial preservation point. Resume editing after confirmation. Existing originals/history are not converted or deleted. Make one ordinary edit to the existing test page, and confirm the new operation in storage. Retain the new confirmed reference.
5. On dm, use the existing private recovery WordPress with the same candidate and matching Python/WP-CLI worker. Keep source S3 access read-only, external notifications contained, and server access controls enabled. Confirm destination preparation, queue the new reference, and run the worker. A nonempty destination must be inspected and reset deliberately before reuse; never silently overwrite prepared settings or unrelated data. No new containers or servers are required.
6. Compare registered/verified counts and unresolved items; check administrator/member/guest use. A failed or incomplete result is evidence to diagnose, not a reason to invent missing input or mark completion.

To switch back, disable new recording in Tools and upload the previous ZIP over this plugin. Disabling after initial preservation records a gap; re-enabling does not erase that gap. Preserve the new journal and S3 objects for diagnosis. Never roll the entire WordPress DB back: posts and inquiries received since replacement must remain. If the administration UI cannot load, replace only this plugin directory using the retained old archive. Old code cannot consume the new reconstruction reference; its existing history remains separate.

## 日本語

このZIPはWordPress標準のアップロード・置換で更新できます。更新だけでは新方式を開始しません。「ツール → Resilience 記録方式」で有効にします。設定ファイルの手編集は不要です。新方式有効時は旧方式の保存介入と復旧入口を使用しません。既存の原本・履歴は保持し、新方式の成否は「構築記録の保全」に表示される確定番号と参照で判定します。

communityの既存WordPressで、編集を短時間止めて新方式の初回保存を作成します。確定後、既存の確認用ページを通常編集・保存し、新しい操作記録をS3へ確定します。保存先設定・保護設定・定期保存・自動削除は変更しません。旧原本・旧履歴の変換や削除もしません。

dmの既存復旧WordPressで同じ候補と対応する既存の外部実行器を使い、今回の確定参照から再構築します。現在の復旧先が空でなければ、残すべきものを確認したうえで明示的に再利用の準備をします。勝手に既存データへ上書きしません。非公開・原本読取り専用・通知抑止を維持し、登録・照合と管理者／会員／非会員の利用を確認します。環境は追加しません。

切戻しは新方式を画面で無効化し、旧ZIPをアップロードして置き換えます。新方式の記録とS3原本は残します。初回保存後の無効化は中断として記録され、再有効化しても消えません。入替え後の投稿や問い合わせを失うため、DB全体を戻す方法は使いません。管理画面が動かない場合だけ、旧アーカイブからこのプラグインのディレクトリを戻します。

test-webの通常操作から実S3への21操作の確定、backup-webでの30操作の登録・内容照合、HTTP経由の会員利用・通常再保存を確認しました。実ブラウザでは管理者の編集・保存と表示を確認しましたが、会員ログイン・会員としての資料閲覧は未確認です。復旧先からのS3再保存・再々構築は今回の確認に含みません。この候補のcommunityへの導入は未実施です。申請・メール返信は保留です。

The connected test-web/backup-web run confirmed 21 source operations in S3 and 30 registered and verified reconstruction operations. HTTP member use and normal saves were checked. Browser administrator editing, saving and rendering were checked; actual member browser login/viewing remains unverified. This run did not cover destination S3 re-preservation or another reconstruction. This candidate has not been deployed to community.

The matching worker is a separate administrator-managed artifact, not a WordPress plugin upload. Its ACF notification handling is part of this update. Keep the corresponding worker source together with the plugin ZIP; uploading the plugin alone does not update the worker.

対応する外部実行器は管理者が別途管理する成果物です。WordPressへアップロードするZIPではありません。今回のACF通知判定修正も含むため、対応する実行器ソースをZIPと一緒に保持してください。プラグイン更新だけでは実行器は更新されません。

## Scope notes / 対応範囲の注意

Download Monitor is not supported by the normal-registration reconstruction path. Its download/access commands remain unapplied; their original text is preserved. Links pointing to those pages do not establish that downloads or access rules have been reconstructed.

Download Monitorは通常登録による再構築の対象外です。ダウンロード・アクセス制御の命令は未適用として明示し、原文を保持します。リンク元の本文が登録できても、リンク先の配信や閲覧制限まで再構築できたとは扱いません。

Markdown documents created in the editor do not require an import filename. New preservation records the ordinary editor registration route explicitly; an old preservation point is not silently upgraded to that route. Imported files retain their actual filenames.

編集画面で作成したMarkdown文書には、取込み用のファイル名は不要です。新しい保存で通常編集による登録経路を明示し、旧保存点の登録方法を復旧先で推測して切り替えません。ファイル取込み由来の場合は実際のファイル名を保持します。

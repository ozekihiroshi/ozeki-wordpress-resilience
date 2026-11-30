# Updating the normal-registration path / 通常登録方式の更新

[English setup](user-guide.md) · [日本語の導入](user-guide-ja.md)

## English

Use the plugin ZIP and matching external worker identified in the [README](../README.md). The current 0.3.5 submission is awaiting review, not approved. Source-document corrections do not replace that submitted archive.

1. Record the installed plugin/worker versions, recording-mode selection, storage identity, protection setting and current confirmed-reference JSON. Retain the previous plugin ZIP. Inspect pending transfers, unknown operations and any active reconstruction; do not erase them for an update.
2. Pause editing for the replacement. Use **Plugins → Add New Plugin → Upload Plugin** and replace the installed **ozeki-resilience** plugin. Do not activate a second old prerelease copy. Do not restore the whole WordPress database to change a plugin version.
3. Deploy the corresponding complete worker archive separately. The plugin upload does not update the worker. Keep its private workspace and evidence intact; do not replace an active worker mid-job.
4. Check the retained settings and recording mode. For **first adoption** of the normal-registration mode, enable it under **Tools → Resilience recording mode**, then create its initial preservation point using [setup step 3](user-guide.md#3-select-the-recording-mode-and-create-the-initial-save). Earlier history is retained, not converted.
5. If this mode **already has an initial save**, keep it and its operation journal. Do not create another initial save, toggle the mode or delete options to reset it. Check the current storage confirmation and reference assessment instead. Keep GFS and automatic deletion off; new-mode automatic operation transfer is separate from those earlier schedules.
6. Resume ordinary editing, check a supported operation and its storage confirmation in **Construction preservation**, and retain the new complete reference. A successful WordPress save alone is not S3 confirmation. Existing warnings remain diagnostic records, not proof that a later independent save failed.
7. Reconstruct using a prepared private destination and the [matching-worker procedure](construction-operation-guide.md). Source storage stays read-only there; use the same operator account for queueing and worker login.

The selected new mode replaces earlier save interception and replacement recovery entry points; it does not run both paths in parallel. Transfer format 3 requires its matching reader/worker. Earlier formats are readable only as supported; prerelease compatibility is not guaranteed. Updating cannot recover information that was never captured.

### If an update cannot be used

Retain the error, journal and confirmed reference. Check for running or unknown reconstruction before changing modes. A plugin-file rollback is separate from data compatibility: old code must not write to or process new-format records. Do not blindly resume old protection or cleanup. Disabling the recording mode after its initial save records an interruption; re-enabling does not clear it. If a migration/recording gap is reported, follow the cause and seek a supported recovery plan rather than deleting markers or repeatedly creating an initial save. The current construction initial save is not an overwrite/reset function.

## 日本語

[README](../RAADME-jp.md)に示すプラグインZIPと対応実行器を使います。0.3.5は申請の回答待ちで、公開未承認です。ソース文書を直しても提出済みアーカイブは置き換わりません。

1. 現在のプラグイン・実行器の版、記録方式、保存先、保護設定、確定参照JSONを控え、旧プラグインZIPを残します。転送待ち・結果不明・実行中の再構築を確認し、更新のために消去しません。
2. 入替え中は編集を止め、**プラグイン → 新規プラグインを追加 → プラグインのアップロード** で既存の **ozeki-resilience** を置換します。旧試験版を二重有効化せず、プラグインの版を戻すためDB全体を戻しません。
3. 対応実行器のアーカイブ全体を別途配備します。プラグイン更新だけでは実行器は更新されません。非公開作業領域・証跡は保持し、実行中に実行器を入れ替えません。
4. 設定・記録方式の保持を確認します。通常登録方式を **初めて採用する場合** は **ツール → Resilience 記録方式** で有効化し、[導入手順3](user-guide-ja.md#3-記録方式を選び初回保存を作る)で専用の初回保存を作ります。以前の履歴は保持し、変換しません。
5. この方式で **初回保存済みの場合** は、初回保存と操作記録を維持します。初回保存の再作成、方式の切替、設定削除によるリセットは行いません。保存先での確定・参照判定を確認します。GFSと自動削除はオフです。新方式の操作記録の自動転送は旧定期保存とは別です。
6. 通常編集を再開し、対応操作とS3での確定を **構築記録の保全** で確認して、最新の参照JSON全体を控えます。WordPress保存成功だけではS3確定ではありません。残る通知は診断記録であり、後続の独立した保存まで失敗した証拠ではありません。
7. 非公開復旧先と[対応実行器の手順](construction-operation-guide-ja.md)で再構築します。原本保存先は読取り専用、予約と実行器ログインは同じ操作者を使います。

新方式選択中は、旧方式の保存介入・置換復旧入口を並行実行しません。転送形式3には対応読取り側・実行器が必要です。以前の形式は対応範囲で読取り可能ですが、公開前候補間の互換性は保証しません。未取得の情報を更新で補えるわけではありません。

### 更新版を使えない場合

エラー、操作記録、確定参照を保持します。方式変更前に実行中・結果不明の再構築を確認します。プラグインファイルの切戻しとデータ互換性は別です。旧版で新形式へ書き込んだり処理したりせず、旧保護・削除を無条件に再開しません。初回保存後の無効化は中断として残り、再有効化しても消えません。移行・記録の空白が通知された場合、原因を確認して対応可能な再開方法を確認します。判定を消したり初回保存を繰り返したりしません。現行の初回保存は上書き・リセット機能ではありません。

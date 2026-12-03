# Updating the single normal-registration implementation / 単一方式の更新

## English

1. Identify the exact plugin ZIP and matching worker using the candidate manifest. Retain the old ZIP, current settings and confirmed reference. Inspect active/unknown jobs and transfers. Do not delete records to update.
2. Pause editing, then replace the plugin through WordPress **Plugins → Add New Plugin → Upload Plugin**. Do not install a second legacy copy. Updating alone does not start protection.
3. Replace the external worker separately when no worker job is running. Retain its private work directories and results.
4. Confirm storage settings, source/recovery role, protection state, operation records and notices. This implementation has no recording-mode selection. A source with a current confirmed baseline and explicit protection start keeps that state. An earlier prerelease lacking that state must follow [initial save and protection](user-guide.md#3-create-the-initial-save-and-start-protection); do not infer protection from an old mode option.
5. Resume normal editing after protection is confirmed. Check the operation result and S3 confirmation. A recovery destination stays private with protection off.

Do not create a new stream solely because files were updated. If changes occurred without protection, preserve the interruption and use the [new-stream procedure](user-guide.md#5-pausing-gaps-and-a-new-recording-stream) when needed. Earlier records remain. File rollback is not data-format rollback: do not let old code write current records or resume cleanup. Inspect compatibility and retain evidence before changing software again. This development candidate is not WordPress.org approval.

## 日本語

1. 候補manifestでプラグインZIPと対応実行器を識別し、旧ZIP・現在設定・確定参照を控えます。実行中・結果不明のジョブと転送を確認し、更新のために記録を削除しません。
2. 編集を止め、WordPressの**プラグイン → 新規追加 → アップロード**で置換します。旧版を二重有効化しません。更新だけでは保護を開始しません。
3. ワーカーが動いていないことを確認して、対応実行器を別途置換します。非公開作業領域と結果は残します。
4. 保存先・役割・保護状態・操作記録・通知の保持を確認します。記録方式の選択はありません。現行の初回保存と明示的な保護開始がある保存元は状態を維持します。それを持たない以前の候補は[初回保存と保護開始](user-guide-ja.md#3-初回保存と保護開始)を行います。旧mode設定だけで保護中と判断しません。
5. 保護確認後に編集を再開し、操作結果とS3確定を確認します。復旧先は非公開・保護オフを維持します。

更新だけを理由に新しい記録系列へ進みません。保護されていない変更があった場合は通知を保持し、必要に応じ[新系列の手順](user-guide-ja.md#5-保護の停止空白新しい記録系列)を使います。以前の記録は残ります。ファイルの切戻しと形式互換性は別です。旧コードで現行記録へ書き込んだり削除を再開したりせず、互換性と証跡を確認してください。この開発候補はWordPress.orgの公開承認を意味しません。

# Confirm pending transfers / 未転送の記録を確定する

## English

This is source-to-S3 transfer, not destination reconstruction. Use **Tools → Construction preservation** in the selected recording mode.

1. Inspect current transfer status, individual operation outcomes and transfer attempts. Distinguish running work, a competing request that did not start, a failed transfer and confirmed storage.
2. If a transfer is active, let it finish; do not repeatedly click. For a failure, resolve the recorded storage/access cause while retaining local inputs/results and earlier notices.
3. Select **Confirm pending records in storage**. If the request times out, inspect the current confirmation and attempts before retrying; timeout alone does not establish transfer failure.
4. Check **Confirmed in storage**, the confirmed reference, material assessment and remaining reference issues. Retain the complete updated reference JSON privately. Earlier failure reasons remain after successful transfer.
5. Unknown/rejected operations remain distinguishable from registered operations. A later independent save can confirm without erasing them. An unrecorded change is not repaired by transferring a record that does not exist; inspect the actual content and capture failure before deciding on another normal operation.

Do not use the earlier **Resume history**/individual recovery buttons for this path. Do not clear locks or gap markers. If transfer remains busy after suspected interruption, confirm the process state and request guidance rather than deleting ownership records. [Main guide](user-guide.md) · [Destination resume](construction-operation-guide.md#interruption-and-retry).

## 日本語

これは保存元からS3への転送であり、復旧先の再構築ではありません。記録方式を選択した状態で **ツール → Construction preservation（構築記録の保全）** を開きます。

1. 現在の転送状態、個別の操作結果、転送の実行記録を確認します。実行中、競合で開始しなかった要求、転送失敗、保存先での確定を区別します。
2. 転送中なら終了を待ち、連打しません。失敗なら記録された保存先・権限等の原因を直し、その間もローカル入力・結果・以前の通知を残します。
3. **未転送の記録を保存先で確定** を押します。応答が途切れたら、再操作の前に現在の確定状態と実行記録を確認します。タイムアウトだけで転送失敗と断定しません。
4. **保存先で確定済み**、確定参照、素材の判定、残る参照不足を確認します。更新されたJSON全体を非公開で控えます。成功後も以前の失敗理由は残ります。
5. 結果不明・拒否された操作を登録成功と区別します。それらを消さずに後続の独立した保存を確定できます。記録されなかった変更は転送だけでは補えないため、実際の内容と取得失敗を確認してから次の通常操作を判断します。

旧 **未完了の保存を再開**・個別復旧のボタンは使いません。ロックや空白の記録を削除しません。中断が疑われるのに転送中のままなら、所有情報を消さずプロセス状況を確認して対応方法を確認します。[導入ガイド](user-guide-ja.md)・[復旧先の再開](construction-operation-guide-ja.md#interruption-and-retry)。

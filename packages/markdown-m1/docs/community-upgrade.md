# Update and reconstruction / 更新と再構築

This entry point uses the same procedure as the general update guide; it is not a separate community/dm-only workflow. 0.3.5 is submitted and awaiting review, not approved. Existing submitted ZIPs remain unchanged.

- [Update an existing installation](install-update.md#english)
- [First installation and initial preservation](user-guide.md)
- [Worker preparation, reconstruction and retry](construction-operation-guide.md)
- [Preservation and normal registration principles](preservation-and-normal-registration.md)

Updating alone does not select the recording mode. Enable it through **Resilience recording mode** for first adoption; then create its initial save. If already enabled with an initial save, preserve that save and the journal. The selected mode does not run legacy save interception in parallel. Deploy the matching worker separately, use a private destination with read-only original storage, and review operation results and actual use before publication.

## 日本語

この入口も一般の更新ガイドと同じ手順を使います。community・dmだけの特別な操作ではありません。0.3.5は提出済み・回答待ちで、公開未承認です。提出済みZIPは変更していません。

- [既存環境の更新](install-update.md#日本語)
- [初めての導入と初回保存](user-guide-ja.md)
- [実行器の準備・再構築・やり直し](construction-operation-guide-ja.md)
- [保全と通常登録の原則](preservation-and-normal-registration.md)

更新だけでは方式を選択しません。初めて採用する場合は **Resilience 記録方式** で有効化して初回保存を作ります。有効化・初回保存済みならその保存と操作記録を保持します。新方式選択中に旧保存介入を並行実行しません。対応実行器を別配備し、非公開の復旧先・原本読取り専用で再構築して、操作結果と実際の利用を確認後に公開を判断します。

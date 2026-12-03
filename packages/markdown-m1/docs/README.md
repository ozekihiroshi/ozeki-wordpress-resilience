# Documentation / 文書案内

## Current normal-registration workflow / 現行の通常登録方式

Follow preparation → initial preservation → recorded changes → private reconstruction → result review. 準備 → 初回保存 → 通常変更の記録 → 非公開で再構築 → 結果確認の順に進みます。

| Purpose / 用途 | 日本語 | English |
| --- | --- | --- |
| Vision and principles / 目的と原則 | [README](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/RAADME-jp.md) | [README](../README.md) |
| End-to-end operation / 導入から結果確認 | [導入・復旧ガイド](user-guide-ja.md) | [Setup and recovery](user-guide.md) |
| Worker, interruption and retry / 実行器・中断・再開 | [実行担当者向け](construction-operation-guide-ja.md) | [Operator guide](construction-operation-guide.md) |
| Updates / 更新 | [更新手順](install-update.md#日本語) | [Updating](install-update.md#english) |
| Pending transfer / 転送の再試行 | [保存の再開](save-resume.md#日本語) | [Transfer retry](save-resume.md#english) |
| Preservation principles / 素材と手順 | [保存の原則](preservation-and-normal-registration.md) | [Preservation principles](preservation-and-normal-registration.md) |
| S3 and IAM / 保存先と権限 | [AWSの準備](aws-setup-ja.md) | [AWS setup](aws-setup.md) |
| Terms / 利用条件 | [利用条件](terms-of-use-ja.md) | [Terms](terms-of-use.md) |


The guides on main describe the current workflow. Documentation edits do not replace previously submitted ZIPs or their bundled guides. mainの案内を現行の手順として参照してください。文書の更新によって提出済みZIPやその同梱ガイドは置き換わりません。

## Supporting records / 補足記録

[Release and review records / 申請・確認記録](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/tree/main/docs/releases) describe particular builds and environments, not additional installation steps. Other older design notes in this repository are not part of the current operating procedure. Use the guides above for preparation, transfer and reconstruction.

申請・確認記録は特定の版と環境の証拠であり、追加の導入手順ではありません。リポジトリに残る以前の設計資料を現行手順へ混ぜず、準備・転送・再構築は上記の案内を使用してください。

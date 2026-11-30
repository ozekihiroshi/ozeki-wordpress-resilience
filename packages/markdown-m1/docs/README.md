# Documentation / 文書案内

## Current normal-registration workflow / 現行の通常登録方式

Follow preparation → initial preservation → recorded changes → private reconstruction → result review. 準備 → 初回保存 → 通常変更の記録 → 非公開で再構築 → 結果確認の順に進みます。

| Purpose / 用途 | 日本語 | English |
| --- | --- | --- |
| Vision and principles / 目的と原則 | [README](../RAADME-jp.md) | [README](../README.md) |
| End-to-end operation / 導入から結果確認 | [導入・復旧ガイド](user-guide-ja.md) | [Setup and recovery](user-guide.md) |
| Worker, interruption and retry / 実行器・中断・再開 | [実行担当者向け](construction-operation-guide-ja.md) | [Operator guide](construction-operation-guide.md) |
| S3 and IAM / 保存先と権限 | [AWSの準備](aws-setup-ja.md) | [AWS setup](aws-setup.md) |
| Terms / 利用条件 | [利用条件](terms-of-use-ja.md) | [Terms](terms-of-use.md) |

[0.3.5 plugin ZIP and matching worker / 提出ZIPと対応実行器](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.5) · [Submission status and verification scope / 申請状況と確認範囲](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/docs/releases/wordpress-org-035.md)

The guides on main describe the current workflow. Documentation edits do not replace previously submitted ZIPs or their bundled guides. mainの案内を現行の手順として参照してください。文書の更新によって提出済みZIPやその同梱ガイドは置き換わりません。

## Earlier paths and supporting records / 以前の経路と補足記録

Older [update notes](install-update.md), [save-resumption instructions](save-resume.md), [operating notes](start-here.md) / [運用案内](start-here-ja.md), [recovery FAQ](recovery-faq.md) / [復旧FAQ](recovery-faq-ja.md), and [GFS retention notes](gfs-checkpoints.md) / [世代管理](gfs-checkpoints-ja.md) contain version-specific or replacement-path instructions. Do not combine their history-number, replacement, schedule or retry steps with the current construction workflow. Use the current guides above for execution.

以前の更新・保存再開・運用・復旧FAQ・GFS文書には、特定版や置換方式の説明が残っています。その履歴番号・置換・定期保存・再試行の手順を現行方式へ混ぜないでください。実行には上記の現行ガイドを使います。

[Release and review records / 申請・確認記録](../../../docs/releases/) retain the evidence for particular builds and environments; they are not an additional installation procedure.

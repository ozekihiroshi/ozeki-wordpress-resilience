# 0.3.5 documentation-only correction

2026-11-30 (JST). **Accepted for review; reply sent in the original review thread. Awaiting the review team's response, NOT approved for publication.**

WordPress.org displayed “New version of Ozeki Resilience uploaded for review” and listed `ozeki-resilience-0.3.5-docs.1.zip`, version 0.3.5, above the retained earlier submissions. Gmail confirmed “メッセージを送信しました” for the reply to plugins@wordpress.org in the original review thread.

## Package comparison

- Original ZIP SHA-256: `fceeb11c2560185911e6c0c2725dfd8bbdecf907864aabe53f07cc64ea9f9ea9`.
- Corrected ZIP SHA-256: `996a229f18b2071eefad37b000c70b74168d188a0beb6082e98f5497a1b81208`.
- Same version 0.3.5. 3,867 entries: 13 documentation files changed, 3 documentation files added, 3,851 files byte-identical, none removed.
- All executable files, vendor dependencies, configuration examples and recording contracts are unchanged. The matching worker is unchanged: SHA-256 `f070121b0438294c5909f969fafc6cee6f3043187728913becc7d4828c7299b2`.
- Created by copying the submitted archive, substituting only an explicit documentation allowlist; entry-by-entry SHA-256 comparison rejected any other change. No runtime rebuild or dependency installation.

Changed: readme.txt, README.md, RAADME-jp.md; English/Japanese user-guide, aws-setup and terms-of-use; community-upgrade, install-update, preservation-and-normal-registration and save-resume. Added: docs/README.md and English/Japanese construction-operation-guide.

Documentation source: main `e346284ae377e21d4aa6fb50381d7ef7da76f26d`, plus the two readme.txt statements identifying this documentation-corrected package. Submission status notes added to the repository afterwards are not claimed to be inside the immutable ZIP.

## Corrected instructions and verification limits

The English/Japanese guides consistently explain recording-mode selection, first adoption versus an existing initial save, storage confirmation, the separately prepared Python/PHP/WP-CLI worker, non-public destination and workspace preparation, reconstruction queue, result review and retry/resume. Obsolete replacement-workflow and no-worker-required instructions were removed. Required linked guides are now bundled. License and liability provisions are unchanged.

The preceding documentation check resolved 106 local file/anchor references across the 16 current documents. The final ZIP comparison confirms those document files are included. Plugin Check and runtime/end-to-end tests were not rerun for this documentation-only correction. The [previous result](wordpress-org-035.md), 0 errors / 156 documented warnings, describes the unchanged executable code; it is not a new check of this ZIP.

The upload explanation and email explicitly stated the documentation-only scope, unchanged runtime, comparison counts, hash and test limits. This is not a new functional fix or reviewer approval.

Production, S3 originals/history, existing ZIPs, worker and tags were not modified. The corrected ZIP is a separate asset on the existing [0.3.5 prerelease](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.5); the tag and previous assets remain intact.

日本語: 文書訂正版の受付・審査メール返信の送信を確認しました。公開承認済みではありません。実行コードは完全一致し、既存の提出物と本番は変更していません。

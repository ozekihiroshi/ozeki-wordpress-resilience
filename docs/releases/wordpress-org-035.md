# Ozeki Resilience 0.3.5 — submission record

Date: 2026-11-30 (JST). **Awaiting the review team's response; publication has NOT been approved.**

Later the same day, a separate [documentation-only corrected ZIP](wordpress-org-035-docs1.md) was accepted and the original review thread was replied to. The artifacts and runtime results below remain preserved; executable files and the worker did not change.

The existing WordPress.org application accepted `ozeki-resilience-0.3.5.zip` and displayed “New version of Ozeki Resilience uploaded for review.” The submitted-file list showed version 0.3.5 and retained the earlier 0.3.4 submission. The original review email was replied to at `plugins@wordpress.org`; Gmail displayed “メッセージを送信しました”. This confirms upload acceptance and sending, not approval or a reviewer response.

## Immutable artifacts

Source: `2abd1d65fe327fdd4f239a001a55d54b00bc4238` (main, after integration and verification records).

| Artifact | SHA-256 |
| --- | --- |
| ozeki-resilience-0.3.5.zip | fceeb11c2560185911e6c0c2725dfd8bbdecf907864aabe53f07cc64ea9f9ea9 |
| reconstruction-worker-0.3.5.zip | f070121b0438294c5909f969fafc6cee6f3043187728913becc7d4828c7299b2 |

[GitHub prerelease](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.5). Existing ZIPs and tags were not replaced. Production, originals and confirmed histories were not modified.

## Explanation submitted

- Earlier unresolved operations no longer block subsequent ordinary saves. Their unresolved records and warnings remain.
- Independent reconstruction continues after individual failures; incomplete items remain reported. Preparation, privacy and integrity conditions remain.
- Transfer diagnostics distinguish running, contention, failure and confirmation. Reasons survive successful retry; late notifications cannot downgrade confirmed state.
- A deployment-owned non-web workspace and private recovery destination remain required. Completion does not publish the reconstructed site.
- Unchanged Markdown source is preserved separately from escaped editor output and filtered rendered HTML. The reply requests identification of any remaining problematic output boundary, without claiming reviewer acceptance of this explanation.
- Normal registration uses separately prepared software; recovery does not install or initialize third-party plugins.
- Format-3 transfers require the matching updated reader/worker. Existing originals/history are not rewritten.

## Evidence and limits

[Preparation report](../review/wordpress-org-035-preparation-20261130.md) and [active-plugin ordering check](../review/active-plugins-035-20261130.md).

- Plugin Check 2.2.0: **0 errors, 156 documented warnings**; warnings are not described as resolved.
- The exact ZIP passed installation/update checks on existing isolated WordPress sites. All 3,864 installed files matched; content and Resilience settings were retained. The seven active plugins were unchanged; standard activation sorted their order.
- Main PHP 8.1/8.3 contracts passed: [run 46416600885](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/actions/runs/46416600885).
- The submission and reply explicitly distinguish these results from earlier production and real-S3 tests. **No new full S3/browser/member-login cycle is claimed for this exact ZIP.**

日本語: 0.3.5の更新受付と審査メール返信の送信を確認しました。審査担当者の回答待ちで、公開承認済みではありません。今回の提出作業では本番・既存の原本と履歴・ZIP・タグを変更していません。

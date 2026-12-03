# Ozeki Resilience 0.3.7 — submission candidate

2026-12-03 (JST). **Submitted; awaiting the reviewers' response. NOT approved for publication.** The submitted 0.3.6 ZIP and all earlier tags/artifacts remain unchanged.

This candidate consolidates baseline-and-recorded-operation reconstruction into one normal-registration path. Historical reference evaluation uses recorded state, while live observation remains outside that evaluation. The prepared external worker uses a non-web workspace; WordPress does not install or initialize third-party software during reconstruction.

The follow-up review fixes preserve existing protection when settings validation, S3 connection checks or settings writes fail. Fixed administrative controls use standard validation without modifying original document/structured content. English/Japanese guides and the preparation notices now describe the actual entry points. See [the review response](../review/2026-12-03-protection-settings-review.md).

## Candidate artifacts

Private staging directory: `D:/workspace/wp-rescue/release-readiness/wordpress-org-037-candidate/final/`.

- Plugin: `ozeki-resilience-0.3.7.zip`; SHA-256 `347c44ca9721ccc7c7df425f7f795cbdae2a0d1a1f18cf7918cc36a3559f54d2`.
- Matching worker: `reconstruction-worker-0.3.7.zip`; SHA-256 `96194b1cec33ac13ec9f9699dbea0e5fa66b30b18b0ea58fe1ccdf8ab61e7536`.
- Version, Stable tag and Changelog identify 0.3.7. These are separate immutable files, not replacements for submitted ZIPs.
- No public GitHub release or tag has been created for this candidate. Use the matching pair; do not substitute a GitHub source archive.

## Verification status

- Candidate Plugin Check: 0 errors, 0 warnings.
- Standard update on existing test-web and fresh plugin installation/activation on existing backup-web: successful. Settings, content and recording state were preserved at the installation boundary.
- All 3,854 installed plugin files and 71 worker files matched the exact candidate archives.
- Existing test-web -> real S3 -> existing backup-web: 20 recorded operations plus 4 baseline registrations; 24/24 registered and verified, with no unattempted, unknown, pending or mismatched results.
- Normal HTTP/REST use, password reset/member login, access restrictions, administration edits and re-saves passed. Anonymous access remained blocked.
- End-to-end 463.99 seconds; reconstruction itself 177.01 seconds. This is not a JavaScript browser test or a third-generation S3 reconstruction from the reader destination.
- The first ZIP failed the cycle because a CF7 JSON runtime contract was omitted. It remains preserved as rejected evidence outside `final/`. The canonical builder and actual-built-ZIP regression test were corrected, then the cycle was restarted using the final pair above. [Cause, evidence and scope](../review/2026-12-03-final-candidate-simulation.md).

The private destination remains access-controlled. Publication requires a separate administrator decision after checking reconstructed content and access conditions. A passed test is not WordPress.org approval.

## Submission receipt — December 3, 2026

- Updated the existing WordPress.org application for `ozeki-resilience` with the exact plugin ZIP and hash above. The application displayed “New version of Ozeki Resilience uploaded for review” and listed version 0.3.7, file `ozeki-resilience-0.3.7.zip`, dated December 3, 2026.
- Replied to the original `Re: [WordPress Plugin Directory] Review in Progress: Ozeki Resilience` review email at `plugins@wordpress.org`. Gmail displayed its message-sent confirmation. The reply describes the normal-registration path, recorded-state evaluation, protection-state preservation, private workspace, unchanged Markdown originals, and verification scope/limitations.
- README links and English/Japanese status now point to this record. Actions [#287](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/actions/runs/47055830183) verified the merged product and [#288](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/actions/runs/47056666798) passed after the README link correction.
- This records receipt and sending, not approval. No production deployment, S3 original/history modification, or replacement of existing archives/tags was performed. The submitted ZIP remains the verified immutable artifact; status updates are in repository documents.

日本語：0.3.7の導入更新・Plugin Check・既存dmの実S3一巡と利用確認を完了し、2026年12月3日に既存申請のZIP更新受付と元の審査メールへの返信送信を確認しました。現在は審査担当者の回答待ちで、公開承認済みではありません。本番・既存原本と履歴・提出済みZIP・タグは保全しています。

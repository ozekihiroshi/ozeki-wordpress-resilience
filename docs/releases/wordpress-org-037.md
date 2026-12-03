# Ozeki Resilience 0.3.7 — submission candidate

2026-12-03 (JST). **Candidate verification completed; NOT submitted and NOT approved for publication.** The submitted 0.3.6 ZIP and all earlier tags/artifacts remain unchanged.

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

日本語：0.3.7の最終候補を別ZIPとして作成し、導入更新・Plugin Check・既存dmの実S3一巡と利用確認を完了しました。本番・既存原本と履歴・提出済みZIP・タグは保全し、申請と審査メール返信は未実施です。

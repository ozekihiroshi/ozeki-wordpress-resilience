# Ozeki Resilience 0.3.6 — review update

2026-12-01 (JST). **Submitted and awaiting the review team's response. Publication has NOT been approved.**

The changes address capture before owner authentication, unnecessary HTTP request capture, import filename and commit-reference validation, and the author-registration option prefix. Original source text and normal registration remain the design. See the [implementation and verification record](../review/2026-12-01-input-boundaries.md).

The existing non-web workspace requirement and Markdown original-preservation boundary are explained separately in the review reply; acceptance of those explanations is not assumed. No web-content fallback, third-party installation/initialization or destination metadata repair was added.

## Verification

- 21 focused PHP entry points and source syntax checks passed.
- Actual WordPress nonce, capability and REST rejection checks passed with transaction rollback.
- The runtime candidate installed/updated on existing test-web and backup-web; settings, content, mode and gap state retained; all 3,868 installed files matched.
- 12 actual authenticated HTTP operations across Markdown, TablePress, ACF, WP-Members and CF7 were registered with complete contracts; normal exports/forms confirmed content.
- Plugin Check: 0 errors, 163 documented warnings. No claim that warnings were removed.
- The final archive differs from the HTTP-tested runtime candidate only in two README links to this release record. The final archive also passed Plugin Check and installation/update matching of all 3,868 files on both existing isolated sites.
- No new full real-S3/browser reconstruction cycle is claimed for this version.

Production, original/history objects, previous ZIPs/tags and research-side uncommitted changes remain preserved. The submitted ZIP and existing tags were not rebuilt or changed when updating this status.

## Final artifacts and submission evidence

- Plugin: `ozeki-resilience-0.3.6.zip`, SHA-256 `bf8499ee5479d0d306c7b87f032ea66ea0af30610e5724e250ac1d40e1bc468d`.
- Matching worker: `reconstruction-worker-0.3.6.zip`, SHA-256 `b6926944b2ef9b13b8800babda8a8cb978265d6e7a1b88cb1f1cba76b32c759d`.
- [PR #67](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/pull/67) merged as `4093049afce2fad42557c8770b54e4f39badab69`.
- [Main Actions](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/actions/runs/46556181741) passed on PHP 8.1 and 8.3.
- The first upload returned HTTP 502. A subsequent attempt returned "Your previous upload is still being processed." The later retry on December 1, 2026 was accepted: the page displayed "New version of Ozeki Resilience uploaded for review" and listed `ozeki-resilience-0.3.6.zip`, version 0.3.6, upload date December 1, 2026.
- Replied to the original review email about 0.3.5-docs.1 and observed Gmail's sent confirmation. The reply explains the input-boundary fixes and the private workspace/original Markdown boundaries. Reviewer agreement with those explanations is not assumed.

日本語: 0.3.6のアップロード受付と元の審査メールへの返信送信を確認しました。審査担当者の回答待ちであり、公開未承認です。今回の確認は入力境界の修正と通常HTTP操作・導入更新に関するものです。本番には導入していません。

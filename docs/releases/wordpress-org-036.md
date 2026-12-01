# Ozeki Resilience 0.3.6 — review update

2026-12-01 (JST). **Prepared for the existing application. Not yet submitted; publication has NOT been approved.**

The changes address capture before owner authentication, unnecessary HTTP request capture, import filename and commit-reference validation, and the author-registration option prefix. Original source text and normal registration remain the design. See the [implementation and verification record](../review/2026-12-01-input-boundaries.md).

The existing non-web workspace requirement and Markdown original-preservation boundary are explained separately in the review reply; acceptance of those explanations is not assumed. No web-content fallback, third-party installation/initialization or destination metadata repair was added.

## Verification

- 21 focused PHP entry points and source syntax checks passed.
- Actual WordPress nonce, capability and REST rejection checks passed with transaction rollback.
- The runtime candidate installed/updated on existing test-web and backup-web; settings, content, mode and gap state retained; all 3,868 installed files matched.
- 12 actual authenticated HTTP operations across Markdown, TablePress, ACF, WP-Members and CF7 were registered with complete contracts; normal exports/forms confirmed content.
- Plugin Check: 0 errors, 163 documented warnings. No claim that warnings were removed.
- The final archive differs from the HTTP-tested runtime candidate only in two README links to this release record. Final artifact hashes and Actions results will be recorded before submission.
- No new full real-S3/browser reconstruction cycle is claimed for this version.

Production, original/history objects, previous ZIPs/tags and research-side uncommitted changes remain preserved. Candidate ZIPs are separate artifacts. Upload acceptance and email sending must be observed before marking this record as awaiting a review response.

日本語: 既存申請の更新準備中です。未提出・公開未承認です。今回の確認は入力境界の修正と通常HTTP操作・導入更新に関するものです。本番には導入していません。

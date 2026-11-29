# Opaque source registration — 2026-11-29

Principle: [Preservation and normal registration](../../packages/markdown-m1/docs/preservation-and-normal-registration.md).

This supersedes the unknown-shortcode hold decision for pages 45, 46 and 119 in the earlier initial-reference review. Unsupported plugin tokens are preserved as original text; no Download Monitor special case, installation, internal repair, or ID inference is added.

Changes:

- Mask opaque tokens only in the temporary reference-parser view. Keep original bytes unchanged. Supported malformed references and missing supported target information still fail.
- Remove generic unknown-tag/encoded-bracket suspicion. Unsupported plugin functionality remains outside the reconstruction promise.
- Confirm Markdown editor operations only when the normal handler stored the submitted source. A core post effect/redirect with rejected Markdown remains unresolved.
- Rejected attempts remain audit records and are skipped by the follower. Unknown outcomes block confirmation of a continuous point.

Validation:

- Lightweight construction-opaque-source.php: opaque post/Markdown text and local-URL arguments, supported reference deficits, rejected/unknown outcomes and source read-back before confirmation.
- Existing dm WordPress and unchanged Markdown Documents: ordinary core registration/editor save hooks with nonce and permissions, new-ID re-registration, ordinary Markdown embed display, edit/re-save, invalid NUL source refusal, invalid nonce refusal and empty-core-post refusal. Source bytes equal. 0.1424 seconds.
- Runtime uses ordinary registration and installed plugin hooks in admin CLI context, not HTTP/browser automation. CLI admin-menu warnings occurred. The first display assertion lacked a main-query context; the ordinary embed entry point was then used. An incorrect negative-control assumption about unknown post types was replaced by empty-post rejection; its test object 39 was identified and deleted. Other created documents were cleaned in finally.
- Existing persistence/reference-review tests cover transfer confirmation and interruption. No actual S3 writes in this task.
- Rechecked all 17 preserved initial items with the frozen source observation and real dm WordPress parser: 17 contracts clear, including 45/46/119 without deleting their original tokens. Supported-reference deficits and existing explicit HTML checks remain negative controls. This is not a claim of complete 17-item reconstruction.
- New lightweight test added to Actions workflow; no push or Actions execution.

Production, originals/history and existing release ZIPs/tags are unchanged. No environment added. Submission and review email remain on hold.

Limit: broader existing HTML safety policy was not rewritten. Do not claim all content-validation responsibility has already moved to normal registration; this change addresses unknown tokens and observed registration outcomes.

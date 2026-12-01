# Review response: standard verification and preserved source

Status: implemented and checked on the existing isolated sites; not deployed to production. See the [0.3.6 release record](../releases/wordpress-org-036.md) for submission status.

## Principle / 原則

Use WordPress standard safeguards correctly. Do not rebuild the security machinery of WordPress or the owning plugins inside Resilience. Preserve supported information assets and the inputs needed for normal registration, rather than the surrounding HTTP request. Preserve original text; validate its container and identifiers separately. Recording an input is not proof that registration succeeded.

WordPress標準の安全対策を正しく利用し、各プラグインのセキュリティ機構をResilienceが独自に作り直さない。保全対象は情報資産と通常登録に必要な入力であり、HTTPリクエスト全体ではない。原文を保持し、型・識別子・参照形式を別に検証する。入力の記録と登録成功の確定を区別する。

Prevent avoidable intrusions with standard defenses. Resilience also prepares for those defenses failing by retaining originals and reconstruction opportunities. It neither certifies source content as harmless nor substitutes for the owning plugin's registration/display rules. Reconstruction remains private until an administrator reviews the result.

防げる侵害には標準的な防御を施し、その対策が破られる場合にも重要な情報資産と再建の機会を残す。原文の安全性を認定したり、各プラグインの登録・表示規則を代替したりしない。再構築先は管理者の確認まで非公開に維持する。

## Changes / 変更

| Boundary | Implementation | Preservation |
|---|---|---|
| Admin operations | Observe successful `check_admin_referer` / `check_ajax_referer` notifications for the expected operation; check capabilities using WordPress. No capture on `init`. | No nonce values or entire query/request are stored. |
| REST | Capture at `rest_dispatch_request`, after WordPress runs the endpoint permission callback. | The owner's callback is not invoked a second time. Completion still depends on its response/effects. |
| Post metaboxes | Use `wp_verify_nonce` for the participating Markdown, ACF and membership inputs, in addition to the core post nonce. | A core nonce alone does not authorize another form's values. |
| ACF import | Observe the public `acf/prepare_field_group_for_import` filter after the admin import tool has consumed its valid nonce. | Do not call ACF's nonce helper again or initialize ACF. This connection depends on the observed ACF admin import lifecycle. |
| Input scope | `ConstructionInput` selects declared registration fields; core/member lists are shared with `ConstructionPluginContract`, REST lists use `ConstructionPolicy`. Values are checked for encodable types, UTF-8, NUL, nesting and size. | Markdown/HTML text and structured values are not run through HTML sanitizers. Account password controls are omitted; the supported content-access password remains. |
| Upload metadata | Only the two supported import fields are captured, with successful upload status, `is_uploaded_file`, size and filename checks using WordPress filename functions. | Uploaded source bytes are unchanged. Filename normalization is separate from source text. |
| Reconstruction reference | Validate exactly `key`, `version`, `sha256` at the admin, queue and load boundaries, before S3 reads. Limit JSON size/depth. | Existing configured bucket/prefix enforcement and hash verification remain. |
| Author registration key | Use `ozeki_resilience_construction_authors_`; retain existing completed/uncertain state from the previous key. | No original/history changes and no duplicate user registration on migration. |

管理画面の記録開始を所有側の標準nonce確認後へ、RESTを権限確認後へ移した。対応する入力項目だけを選び、認証情報や無関係なPOST・GET値を保存しない。アップロード名と再構築予約の参照情報を検証し、投稿者対応表の接頭辞を変更した。旧対応表は不確定状態も含め引き継ぎ、元の記録を削除しない。

The record schema is unchanged. Previously stored request data is not rewritten or cleaned automatically. New field selection defines what this capture path records; it does not claim to preserve arbitrary extension fields. A newly supported field needs an explicit capture/registration contract. Declared content fields can themselves contain sensitive information: the selection is not a content-level secret detector.

記録形式の変更はない。過去の記録内容を自動で書き換えない。今回の項目選択は任意の拡張項目まで保全できるという保証ではない。新たに対応する項目は保存・登録契約へ明示的に追加する。定義済み本文・項目の中の機密情報を自動判別する機能ではない。

Capture exceptions retain the existing interruption notice and do not reject the normal WordPress save. Rejected registration is not confirmed as successful; an unknown outcome remains unknown. No global-stop rule was added.

記録側で例外が生じても通常保存を拒否せず、既存の中断通知を残す。登録拒否を成功とせず、結果不明を成功へ変換しない。全体停止条件は追加していない。

## Verification / 確認

2026-12-01: source staged only in `/tmp/ozeki-review-input-20261201` of the existing `dm-test-web` container. No installed plugin replacement, new environment, S3 operation or outbound email.

New `construction-input-boundary.php` failed before the fix because an unauthenticated request was persisted. It now passes: missing/failed/unrelated nonce, metabox nonce, selected fields, unchanged source/content password, member password omission, malformed inputs, unresolved result, and exact commit-reference checks.

`construction-author-key.php` passes for completed and uncertain legacy registration states without duplicate registration. Both tests are added to the existing PHP 8.1 / 8.3 Actions job; remote Actions have not been run for this unpushed branch.

21 PHP entry points passed: input-boundary, author-key, opaque-source, management, core-post, recording-boundary, safety, transfer-attempts, preparation, preflight, continuation, results, dependencies, partial-targets, bootstrap, ordinary-content, reference-review, recorded-reference-review, no-software-install, workspace-boundary, review-workspace (all under `packages/markdown-m1/tests`, with the `construction-` prefix where applicable). All package source PHP files passed syntax checks.

Two fixture corrections were needed: the legacy commit test now uses the actual generated commit-key shape, and the partial-target test provides an empty `tail` array required by the existing plan contract. No production behavior was changed to accommodate these fixtures.

`construction-live-input-boundary.php` ran inside existing WordPress via WP-CLI with the installed Resilience plugin skipped and the candidate capture code loaded. It used real WordPress nonce/capability checks and REST dispatch. Invalid nonce, insufficient capability and a denied REST endpoint produced no captured operation. A normal `wp_update_post` after successful nonce verification produced a registered record with identical content and no extraneous secret field. The transaction rolled back, including the journal; the final post count matched. HTTP and mail were blocked during this check.

WP-CLI emitted its expected redirect-filter diagnostic when the fixture exercised the redirect notification. This was not a browser/JavaScript test or a full HTTP plugin import. It must not be reported as such.

The subsequent 0.3.6 candidate passed installation/update on both existing isolated sites. Content, settings, mode and interruption state were unchanged, and all 3,868 installed files matched the ZIP. A real authenticated HTTP check then exercised Markdown import/save, TablePress import/AJAX save, ACF JSON import/value save, member creation/profile/access restriction, and CF7 REST creation/save. All 12 new operations (sequences 10–21 in this test journal) were registered with complete contracts. Ordinary exports/edit forms confirmed source text, table cells, ACF values, profile and form data. No direct internal-data correction was used. The temporary mail guard was removed after the check.

Plugin Check reported 0 errors and 163 warnings. Categories: 49 direct-query, 45 no-cache, 41 meta-query, 6 error-log, 1 extra Markdown file, and 21 input/nonce warnings. The latter include hook-based nonce confirmation not recognized by the static checker, exact control/identifier comparisons, JSON validated by the reference validator, and source values validated without HTML rewriting. They are documented, not claimed eliminated or suppressed. Read-only snapshots, transfer coordination and structured metadata queries account for the database warnings. Review acceptance is still required.

追加確認では、既存の2試験サイトへ候補ZIPを導入し、通常HTTP操作12件の記録と内容照合まで確認した。JavaScriptを使う実ブラウザの総合操作や、この版での新しい実S3再構築一巡は実施していない。以前の往復確認と今回の入力境界確認を混同しない。

## Review explanation draft (not sent)

Thank you for identifying the input-capture boundaries. We have moved capture away from `init` and from the pre-permission REST hook. Administrative capture observes the owning handler's successful standard nonce checks, with WordPress capability checks; REST capture occurs after the endpoint's permission callback. We now select supported registration fields rather than preserve the surrounding POST/GET request. Import filenames and queued commit references are validated separately from source content. The author-state option prefix is now plugin-specific, with existing state retained.

Markdown source remains an information asset, not HTML output. We preserve its bytes and use the owning plugin's normal registration/display path. We do not claim that preserved text is intrinsically harmless. Our workspace continues to require an administrator-provided, non-web-accessible directory; there is no fallback into web content. Known web-root paths are rejected, but server aliases cannot be proven absent by PHP alone. We would appreciate clarification of any specific remaining exposure or execution path under these preparation requirements.

This is a draft only. It is not evidence of review acceptance, a submitted ZIP, or completed release verification.

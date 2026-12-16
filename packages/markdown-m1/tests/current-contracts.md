# Current single-path contracts

Run `python3 -B packages/markdown-m1/tests/run-current-contracts.py` from the repository root. The explicit command manifest is `current-contracts.json`; any failure fails CI. PHP 8.1 and 8.3 run the same manifest. This does not build release ZIPs, use S3, or mutate a WordPress site.

The old tests still present in this directory are historical fixtures, not additional runnable tests of the current runtime. In particular, running every `*.php` is not a valid test command: many files are fixture libraries or tests of removed APIs. Git history retains the retired implementation.

## Properties preserved when retiring APIs

| Former tests / implementation | Current evidence / gate | Scope |
| --- | --- | --- |
| checkpoint, GFS, retention, scheduled-capture | `single-path-boundary.php`, `recording-state.php`, `baseline-materials.php` | Those scheduling/deletion/replacement APIs are removed, not silently disabled. Baseline → explicit protection → confirmed operation stream remains. |
| startup-boundary / Identifiers migration | `recording-state.php`, `construction-persistence.php`, `construction-transfer-attempts.php` | No legacy migration on activation. Recording requires a confirmed baseline and explicit start; interrupted records and late transfer results remain distinguishable. |
| workspace-boundary, review-workspace, review-backup-write / RecoveryWorkspace | `test_worker_workspace.py`, `single-path-boundary.php`, `construction-preparation.php`, `construction-preflight.php` | PHP replacement workspace is absent. The external worker validates a private parent, permissions, published roots and preparation. Legacy `.htaccess` fallback failure injection no longer describes this implementation. |
| editor-nonce and save-status / SaveFailure | `construction-input-boundary.php`, `construction-core-post.php`, `construction-receipt-boundary.php`, `construction-shipping.py` | Standard owning authentication boundary, permitted typed inputs, unchanged original text, confirmed versus rejected/unknown outcomes. |
| review-media-cost / MediaAccess enqueue | `single-path-boundary.php`, `construction-media.php`, `pure-reference-evaluation.php` | The old enqueue/reconcile hooks are removed. Current references are observed separately from historical folds. This does not claim a universal performance bound; recorded integration timings remain representative measurements. |
| prepared-settings, member-prepared-settings / direct replacement | `no-software-install.php`, `construction-normal-dispatch.py`, `construction-readback.py`, `construction-dependencies.php`, `construction-preparation.php` | Prepared software is used via normal registration; no installer/initialization calls. Real prepared-state behavior is also checked by the management roundtrip and fixed-site S3 cycle. |
| recovery-result/errors, partial replacement | `construction-results.php/.py`, `construction-continuation.php/.py`, `construction-partial.py`, `construction-partial-targets.php`, `construction-stop-boundaries.py` | Independent work continues, missing/failed/unknown items remain explicit, results are not relabelled as success. |
| separated-assets, old format readers and reference-context | `baseline-materials.php`, `construction-initial-content.php`, `construction-reference-review.php`, `construction-initial-recheck.php` | Current baseline content/reference/access values, immutable older objects, corruption detection, incomplete transfer not committed. No claim of replay compatibility for all pre-publication formats. |
| Missing member/receipt relations and current/history mixing | `member-reference-contract.php`, `receipt-reference-contract.php`, `current-reference-contract.php`, `pure-reference-evaluation.php` | Positive cases plus genuine missing/conflicting references and earlier-state stability. |

The 39 existing construction checks remain in the manifest. The additions cover recording state, pure evaluation, the three discovered regressions, the single-entry boundary, software lifecycle prohibition and the external workspace. Root research tests retain their separate CI step unchanged.

## Review-boundary follow-up (2026-12-07)

The current manifest now runs 61 commands. Six added invocations cover the actual transfer/queue/plan/preflight connection (including missing and PRO ACF), current Store failure/retention branches, multi-group capture completion, and material readers/files. `construction-continuation.py` also passes a real PHP-produced plan into the coordinator to check empty associative arrays and independent page registration while ACF is deferred. These isolated fixtures do not replace real owner-plugin upload/normalization checks; remaining evidence gaps are listed in `docs/review/boundary-followup-results-20261207.md` at the repository root.

## Integration evidence

`pure-url-boundary.php` also checks that recorded-state URL evaluation never calls a loaded WordPress URL helper. It covers absolute/root-relative/protocol-relative URLs, query and fragment preservation, ports and invalid ports. Live redirect observation continues to use the WordPress URL API.

`protection-settings.php` exercises connection/write failures without clearing existing protection, explicit pause/start, baseline mismatch and a settings change observed during validation. `admin-controls.php` rejects malformed fixed controls instead of silently sanitizing them into valid actions; original content remains outside this helper. Both are in the current CI manifest. `construction-input-boundary.php` also verifies TablePress owner nonce/input unslashing.

The separate `protection-settings-live.php` runs through actual settings actions in an already protected, existing isolated WordPress, with a controlled SDK transport and transactional rollback. It is not an offline CI command or a new S3 roundtrip. See [the review response](../../../docs/review/2026-12-03-protection-settings-review.md) for exact evidence and limits.

- `docs/proposals/pure-reference-dm-evaluation-20261203.md`: isolated Docker management roundtrip, 40/40 then 37/37, including member use and resave.
- `docs/proposals/single-path-fixed-sites-s3-20261203.md`: existing test-web → actual S3 → existing backup-web, 20 confirmed source operations, 24/24 registrations and comparisons, normal member use/admin resave.

Neither entry is a claim of comprehensive browser-JavaScript or version-matrix coverage. Optional partial-result diagnostics in the simulation never turn an incomplete main scenario into a pass. Main-branch merge is not publication approval.

## Current entry points after the 0.3.11 review

- For administrative requests, test routing with `operation()` and pass the slashed form to `intent()`. Only controls and selected field names belong there. Exercise `body()` separately with unslashed registration material. A field validation test alone does not demonstrate capture. The managed simulation covers the actual owner callbacks and journal.
- `save-outcome-repro.php` covers same-value evidence for an exact user ID, field and single prior value. Duplicate rows, different values and another account cannot establish equality. No later DB read supplies the recorded value.
- `construction-dependencies.php` checks active versions and conflicting slugs through `ConstructionPreflight::inspect()`. These findings are notices. A missing private destination attestation remains a preparation issue.
- `construction-reference-review.php` passes explicit historical state to `extendWithState()`. `flamingo-initial-contract.php` calls `initialPlan()` and checks that an unsuccessful recorded operation cannot be applied. Keep the separate CF7 receipt input path.

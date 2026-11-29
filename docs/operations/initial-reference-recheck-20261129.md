# Initial reference recheck — 2026-11-29

Scope: the 17 held initial-content items from the community dev12 record. Development changes only; no production plugin/configuration/content changes, original/history writes, release ZIP/tag changes, submission or email. Existing unrelated worktree changes remain intact.

## Cause and implementation

`ConstructionReferenceReview` previously retained most parser reasons while adding newly discovered references. A repaired reference could therefore coexist with an obsolete rejection. Refresh only the enumerated reasons owned by the parser that is actually rerun. Preserve unknown reasons, safety decisions and evidence/identity conflicts. Reparse unchanged input; never remove body text or executable commands to pass the check.

Source-side `observeSource()` obtains canonical permalinks and missing Markdown registration routes through WordPress getters. It requires the source origin and the saved/live type, status, slug, available timestamps and original input to match. Changed/deleted source objects cannot repair an older baseline. No route is invented at the destination. Missing Markdown original files remain subject to the existing material assessment.

For a saved historical link, the existing bounded observer accepts only an explicit same-origin permanent 301/308 redirect to a known, unchanged source object's canonical permalink. No numeric URL guessing, redirect following or destination lookup. The observation retains status, location, target ID and source-input hash. Existing bounds are eight observations and two seconds per request; unknown/temporary/external targets remain held.

Original files and journal are unchanged. Separate review records contain the observations, parser result, acquired spans, registration-route evidence and hash binding. The reader permits only a missing Markdown route with matching input hash and a recognized editor/import shape; unrelated registration semantics cannot change. Older readers that reject registration supplements remain incompatible with such new supplements; deploy matching writer/reader code together. No ZIP was produced here.

## Existing-record result

The source was read only, using normal getters with Resilience skipped. A frozen source observation was replayed with the actual saved fixture in the existing `dm-community-recovery-php` WordPress environment. This run used no S3 calls, HTTP acquisition, new environment, DB/content mutations or destination identity lookups. Actual WordPress HTML checking was used, not an identity sanitizer stub.

| IDs | Result | Evidence / remaining condition |
| --- | --- | --- |
| 6, 37 | Complete contract | Background-color warning refreshed |
| 9, 39 | Complete contract | Table block warning refreshed |
| 11 | Complete contract | Query blocks and category reference recorded |
| 88, 90 | Complete contract | Layout width and separator warnings refreshed |
| 109, 115 | Complete contract | Original Markdown, image/link references, observed import filenames |
| 10, 38 | Complete contract | Their document dependencies 109/115 now complete |
| 15 | Complete contract | All 15 image URL/class identities agree; `/archives/3815` explicitly redirects to this page's canonical URL |
| 58 | Complete contract | Observed canonical URLs connect documents/pages already in saved material |
| 62 | Complete contract | Unchanged original plus source metadata identifies normal editor registration; no filename invented |
| 45, 46 | Held | `[download id="121" template="button"]` / `[download id="125" template="button"]` require unsupported Download Monitor |
| 119 | Held | Unsupported `[dlm_no_access]` |

Total: **14 contracts cleared, 3 intentionally held**. This is a source-contract/review result, **not a claim that full site reconstruction, normal use or a second reconstruction was performed in this task**. The safety-held pages were not edited or partially declared successful.

The frozen observation contains 23 links (22 canonical links plus one observed permanent redirect) and three Markdown route observations (62, 109, 115). Objects whose source state differs are excluded from acquisition. Additional information and acquisition methods remain inspectable in the review record for later engineering evaluation; no self-modifying rules are introduced.

## Validation

- Real WordPress 17-item check, effective supplement loading and negative controls: 1.365 seconds in the existing dm container. Unsafe HTML, a genuinely unrecorded target and an unsupported shortcode remained held; inputs unchanged.
- `construction-initial-recheck.php`: stale reason replacement, safety/unknown holds, source acquisition, changed source/input refusal, destination isolation, detached/tampered evidence refusal, immutable originals.
- Existing `construction-recorded-reference-review.php`, `construction-reference-review.php`, `construction-source-patterns.php`, `construction-results.php`: passed. The seven-case recorded-reference test also passed against the private actual record.
- The new lightweight test is added to `contracts.yml`; GitHub Actions has **not** run, because this task did not push.
- `git diff --check`: passed (an existing unrelated CRLF warning remains).
- Existing dev12 ZIP SHA-256 remains `5955fa8c00b10c1f78aa4cf057226feeba16ee2fd27502574a09fa1d4a397a41`.

Private evidence stays outside the repository under `release-readiness/community-dev12-english-column-20261129`: `private-review-fixture.json`, `private-initial-source-facts.json`, `source-observation.json`, `initial-recheck-result.json`. Do not commit these private source records.

Remaining: review/deploy a candidate separately when authorized; the three Download Monitor-dependent pages cannot be claimed supported without a product-scope decision. Production remains on its existing installed version, so its displayed review state has not yet changed.

# Rounded images and useful partial reconstruction — 2026-11-30

## Cause and change

The preceding availability game recorded ordinary image `style.border.radius`
without losing the input, but the source contract did not classify that attribute.
Two incomplete operations then prevented the entire queue from starting. A
second all-or-nothing check existed in the registration coordinator. The result
was zero reconstructed pages even though independent material was available.

- Capture now recognizes scalar/corner border-radius presentation values and
  preserves their original input. It does not remove content, links or styling
  to obtain a passing result. Other unclassified style semantics stay incomplete.
- Preparation carries material holds into fixed, named result targets instead
  of cancelling the whole queue. Normal registration continues for independent
  units. Only source-recorded bindings are consulted for dependencies; missing
  destination identities are not invented or read from a test-provided map.
- A failed unit retains its reason and next action. Unknown request outcomes
  remain unknown, are not retried, and are not exposed as usable identities.
  Source operation order is inspected through to the end; completed operations
  are recorded separately from that inspection position.
- Results distinguish partial reconstruction from complete registration/use
  review. Japanese and English screens show target names, reasons and next
  actions. Counts remain operation counts, not document counts. Server access
  controls remain in place for administrator review and repair.
- Integrity, prepared destination/software, job ownership and permanent claims
  remain global requirements. This is not an instruction to continue through
  corrupt originals or an unknown execution environment.

The first live run exposed an error in the new target accounting: TablePress/CF7
standalone page projections say that membership/parent relations need combined
registration. Those advisories were counted as two unfinished materials even
though combined registration had succeeded. Only actual table/form asset holds
now feed the inventory from those projections. Combined page contracts own page
completion. A focused regression records this distinction.

The clean-result retry also exposed PHP's empty-map JSON representation (`[]`)
at the Python boundary. The coordinator now accepts that empty representation;
a regression runs a minimal normal registration plan with no deferred items.
Both defects were found and fixed before treating the final retry as passing.

## Scope and compatibility

Saved originals, confirmed histories and their formats are unchanged. Newly
captured rounded-image operations receive a complete source contract. Previously
saved incomplete contracts are not silently rewritten or reclassified.

The plan/result adds item-local deferrals, display titles/reasons/actions and a
`partial` state. Deploy the matching plugin and worker together. An older worker
is not claimed to support partial continuation. Account registration, ACF and
membership retain their existing group-sized units; this change does not promise
per-field failure isolation or discover dependency relationships absent from the
saved contract.

## Evidence and boundaries

Final results (`recheck4`, same confirmed S3 points as the first runs) are in
[`partial-reconstruction-20261130.json`](partial-reconstruction-20261130.json).

| Case | Registration / matching verification | Unfinished | Actual use check | Reconstruction time |
| --- | --- | --- | --- | --- |
| 8: rounded image reused twice in a gallery and once on another page | 26 / 26 operations | 0 | All four pages displayed, edited and saved; three image occurrences served with radius retained | 197.81 s |
| 11: unsupported details block plus a dependent link | 23 / 25 operations | 2 | Independent pages before and after the unsupported operation displayed, edited and saved | 178.17 s |

Case 11 deliberately retains `recorded:2` (the details page) and `recorded:3`
(its dependent link) as unfinished. The latest confirmed point is used without
deleting either operation or falling back to an earlier checkpoint. Their input
content remains unchanged on the source. The destination job is `partial`, not
complete. Actual Japanese and English admin HTTP responses include the target
titles, reasons and next actions; the temporary administrator locale is restored.

Independent-page use checks took 23.02 s for case 8 and 17.21 s for case 11;
screen inspection took 10.48 s and 11.10 s respectively. The trial source remains
protected for ordinary change recording; destination protection, periodic
checkpoints and automatic cleanup are off. Unauthenticated destination page,
REST and a reconstructed attachment URL all return HTTP 401. Case 11 remains
available in the existing sites for inspection.

The existing test-web and backup-web Docker sites and their existing worker were
used. The only new storage was trial data under the established test prefix.
No server, container, IAM role or ZIP was created. Both trial plugin source and
worker files were checked before/after deployment against a hash manifest.
The header still identifies the existing candidate; these are development-source
checks, not a claim that an existing ZIP contains this patch.

Focused regressions were added to the existing contract Actions workflow:
`construction-rounded-style.php`, `construction-partial.py` and
`construction-partial-targets.php`. The workflow's 94 lightweight commands passed
locally. One command needed the existing research checkout's Composer autoloader
because this worktree has no root `vendor`; no research file was changed. The
subsequently extended Python tests also passed (four tests total).
These local results are separate from the GitHub Actions check on the pushed
commit. Run `Offline recovery contracts` on the development branch with
`build_distributions=false`; this verification must not create a candidate ZIP.

Live evidence is retained privately under
`/srv/dm-test-web/admin/partial-recovery-20261130/`; the matching local evidence
directory is `D:/workspace/wp-rescue/release-readiness/partial-recovery-20261130/`.
The first runs, incorrect count detection, and a retry setup error (selecting a
prior case while the destination still used the next case's prefix) are retained,
not converted to passing results. Final retries use the same original confirmed
references after configuring the corresponding destination prefix.

Reusing the exact same point also revealed a fixture-reset omission: trial users
were deleted but their `owr_construction_authors_*` idempotency records remained.
The product correctly refused the stale registered-user mapping. The guarded
lab reset now includes those records in its reset evidence before clearing them
along with the disposable users. No product claim-clearing or post-registration
DB correction was added.

The checks use ordinary HTTP forms/REST, returned page HTML and read-back after
editing. They do not claim JavaScript editor interaction, member login, or a
second-generation S3 reconstruction in this task. Production was not accessed;
existing originals/history and ZIPs/tags were not modified. Submission and review
email remain on hold.

# Preparation before starting; item outcomes after starting

## Cause and acceptance criteria

The submitted production update exposed an older `attempting` input. The source
journal refused every later `begin()`. The earlier partial-reconstruction change
covered the coordinator's item blocks, not this source gate or S3 transfer.
The old operation test explicitly expected that refusal. Passing it did not
establish the product requirement.

Preparation is read-only and precedes registration: destination isolation,
operator permissions, readable saved objects, active recorded plugin versions,
account and slug conflicts, HTTP login, private workspace and a lower-bound
free-space check. Collect actionable deficiencies rather than discovering them
one at a time after registration starts. Material/contract findings are separate
from infrastructure preparation and remain per-target findings.

After registration starts, a failed or unknown item must not cancel independent
later items. Record it, continue, return the fixed inventory and results. Do not
reinterpret a lost response as either success or rejection. Dependencies without
usable identities remain explicit, not replaced with guessed IDs or internal DB
correction. A killed process cannot execute while dead; its retained journal is
used to continue unattempted work without repeating uncertain registrations.

## Implementation

- Later ordinary requests can append their own immutable inputs/results while
  an earlier operation remains unknown. Observer failures record a preservation
  gap and return the normal handler's input/response, rather than vetoing it.
- Selected new recording mode does not run legacy save interceptors alongside
  the new observer. Existing legacy originals, histories and pending data are
  retained. This removes another independent source of cross-operation vetoes.
  It is not a claim that all legacy operation types have new recording contracts.
- Commit format **3** stores immutable, content-addressed outcome observations.
  Unknown inputs can be transferred with later completed operations. A real late
  completion produces new observations/commit references; older observations
  remain unchanged. Formats 1/2 remain readable; older readers reject format 3.
  Transfer acknowledgment is not a statement that every source operation worked.
- Preparation collects all plugin/account/slug findings, and material loading
  collects unreadable files/operations before registration. The admin screen
  presents not-started findings and next steps in Japanese/English. Queue/claim
  do not register content when these prerequisites are incomplete.
- HTTP authentication and workspace checks occur before the worker claim.
  Authors are registered independently instead of one failed author cancelling
  allocation of every other author.
- Coordinator item failures continue through the final inventory. Heartbeat
  delivery failure does not prevent the normal registration call. A final
  delivery failure leaves the local result and reports its location.
- `--resume` uses the existing private worker directory and an OS process lock.
  Previously attempted registrations are not repeated; cached successful return
  values reconnect later operations. Unknown outcomes remain review items.
  A pending atomic-write file is retained separately under the process lock.

## Checks performed

The existing Actions-equivalent 98 lightweight commands passed. Added tests cover:

1. Unknown source operation, later ordinary request, Store transfer/readback,
   actual late completion, and byte-for-byte preservation of earlier objects.
2. Recording-lock failure does not replace the owning handler's response.
3. Aggregated preparation deficiencies, no destination writes, corrected recheck.
4. Full coordinator run with a middle-page timeout, later-page success and every
   target represented in the result. This is not just a test of `unit()` itself.
5. Process interruption followed by resumption: earlier/unknown registrations
   are not repeated and the last page is processed.
6. New-mode isolation from legacy pending-data refusal, retaining old options.

Existing **test-web** and **backup-web** were used; no server/container/IAM role
was added. Source trial data used its existing trial S3 prefix. Production was
not accessed. Existing S3 originals/history and ZIPs/tags were not rewritten.

The live source retained unknown operation 5 and successfully saved three normal
HTTP-created pages, transferring through operation 8. A later ordinary edit with
a simulated legacy pending flag also succeeded and transferred through operation
9, leaving the unknown record intact.

On backup-web, TablePress was temporarily deactivated. Queue returned
`not_started`, listed `tablepress/tablepress.php` with its preparation action,
and created no reconstruction job. Re-activation and recheck allowed the job.

A temporary lab-only WordPress REST filter then rejected the middle test page.
The same saved point was processed through its last operation:

| Result | Operations |
| --- | ---: |
| Registered and verified | 25 |
| Unattempted with recorded reason | 3 |
| Unknown registration outcome | 1 |
| Total inventory | 29 |

`execution_completed` was true; the aggregate result was `partial`. The three
unattempted operations were existing unsupported/dependent content and the
source-side unknown operation. The injected registration failure was retained
conservatively as unknown. Both the preceding and following test page were
displayed, edited through ordinary HTTP REST and saved/read back. The worker
took **174.73 seconds**. This is not a performance benchmark.

The first live fault-injection attempt did not load the test filter because of
file permissions. It is retained as a test-setup failure, not claimed as a pass.
The rerun first verified an HTTP 500 from the injected filter, then reconstructed
the same S3 reference. The filter was removed in `finally`.

Private evidence: `/srv/dm-test-web/admin/continuation-20261130/`; local evidence:
`D:/workspace/wp-rescue/release-readiness/continuation-20261130/`. The reusable
live driver is `packages/markdown-m1/tests/construction-continuation/live-dm.py`.
It depends on the existing private dm authentication/runner setup, not committed
credentials or a reconstruction identity map.

## Boundaries

These checks do not prove every possible infrastructure outage is survivable.
Unusable preparation is reported before registration; unavailable disks/DBs or
process death can require repairing infrastructure before resumption. A changed
plan or different operator is not silently adopted. Do not copy a private worker
directory to run the same job concurrently. Keep the destination non-public
until its content and access conditions are reviewed.

The live checks used normal HTTP forms/REST and returned page HTML, not a
JavaScript editor/browser-login walkthrough. This change does not enable
periodic saves/deletion, build a new ZIP, update production, submit to
WordPress.org or send review email.

The existing destination admin screen was also checked in Japanese and English:
the not-started plugin preparation guidance and partial-completion result were
present in both languages. The temporary locale and preflight display fixture
were restored afterwards (`live/languages.json`: both true).

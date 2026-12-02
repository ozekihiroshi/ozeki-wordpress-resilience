# Single reconstruction path: implementation progress

Date: 2026-12-02 (JST). Starting main: `1d0a930`.

The owner authorized starting the agreed architecture cleanup before the next WordPress.org response, with submission after verification. The earlier proposal's instruction to wait for T8 is superseded by that instruction. This record does not claim that the cleanup or release verification is complete.

## Completed: separate baseline material handling

`BaselineMaterials` now owns the existing baseline material capture, lossless partition, fixed-version storage verification and read-back. The construction management entry calls this class directly. `SiteSnapshot` temporarily inherits the same material handling for its remaining legacy callers; the baseline class itself has no replacement restore, history replay or registration entry. Legacy URL relocation remains in `SiteSnapshot`.

This extraction deliberately preserves the material format, query scope, file selection, original bytes, reference context and retention handling. It does not rename S3 keys or schemas, alter existing records, enable recording or change protection settings. Shared reader dependencies are explicitly loaded by the material class.

## Verification

Local PHP 8.3.6, existing lightweight fixtures and in-memory S3 transport (no AWS writes):

- `separated-assets.php`: unchanged original and structured values, separated metadata, read-back, corruption and partial-write rejection.
- `baseline-materials.php`: direct extracted-class save/read-back, equality with the existing reader for the same saved material, existing objects unchanged, corruption rejected, no reconstruction entry on the material class. Reuses the existing fixture.
- `construction-bootstrap.php`: management dependencies without a fixture autoloader.
- `construction-management.php`: initial/daily confirmation, outage, retry, destination binding, interruption reporting and scheduling boundaries.
- `construction-input-boundary.php`: owning-handler/metabox nonce, declared input fields, exact originals and malformed reference rejection.
- `construction-recording-boundary.php`: published/unpublished changes, initial capture window and prepared destination.
- `construction-initial-content.php`: existing initial content/reference contracts.

The new baseline test is added to the existing GitHub Actions matrix. Local passes are not a claim that GitHub Actions has run. This stage has not had Plugin Check, actual WordPress installation, AWS round-trip or browser verification.

## Remaining release gates

The following are existing connections found in the implementation, not resolved by this extraction:

1. Baseline capture still checks legacy pending markers and reads `Store::latestState()`. Separate the current baseline contract from the retired history stream before removing the latter.
2. Mode selection currently gates observer boot, while explicit protection gates scheduled transfer. Align the actual recording start with prepared source storage, confirmed baseline and explicit protection; retain changes detected during initial capture and after a pause.
3. A replacement baseline after an interruption needs an explicit stream boundary that retains previous inputs, outcomes and gap evidence. Do not clear an interruption merely to make activation or an initial-save retry pass.
4. Legacy filters, in-PHP replacement reconstruction, workspace management and scheduling/deletion paths still exist. Extract their live material/validation dependencies before removing the callers and files.
5. Complete package/document/worker alignment, checks and an existing isolated-environment verification before building and submitting a new release.

Production, existing S3 originals/history, submitted ZIPs/tags and research-worktree changes have not been modified. No application update or review email has been sent in this stage.

# backup-web active-plugin difference: resolved

2026-11-30. Read-only follow-up to the 0.3.5 candidate installation check. No production change, S3 mutation, ZIP rebuild, tag change, submission or email.

## Evidence and cause

The saved pre-install `active_plugins` raw-option hash was
`b3a5a0759e0c65754ff2c648b159a4e467468b40dfd2551f12013bff952771f3`.
The current hash is
`cb7cc891c9e1b991019d22527e99399b9df90660da509c38af20ce3a00733f75`.

Reproducing the same `sha256(wp_json_encode(serialize(array)))` calculation produces the exact old hash for:

1. `tablepress/tablepress.php`
2. `advanced-custom-fields/acf.php`
3. `contact-form-7/wp-contact-form-7.php`
4. `flamingo/flamingo.php`
5. `ozeki-markdown-documents/ozeki-markdown-documents.php`
6. `ozeki-resilience/ozeki-wordpress-resilience.php`
7. `wp-members/wp-members.php`

The current list contains exactly those entries, alphabetically sorted. The installed WordPress `wp-admin/includes/plugin.php` activation implementation contains `sort( $current );`. The installation check intentionally deactivated Resilience and installed/activated the candidate through WP-CLI. This explains the changed order without a change to the active plugin set. The current hash also matches the earlier rc.5 before/after installation evidence. The historical reason TablePress was moved to the front is not established and is not needed to infer plugin loss: exact matching proves the old set.

The first permutation probe was faulty: WP-CLI evaluates `eval-file` in a method scope, while its recursive helper read globals. Thus it did not compare against the intended target hash. Its negative result was not evidence against an ordering difference. The corrected read-only verifier uses local values and a closure, asserts the old hash, sorts a copy, and asserts exact equality to the current array. It performs no option updates.

## Outcome and scope

- No active plugin was lost or added; no product fix or setting rewrite is required.
- Plugin load order did change through standard activation. This is explicitly recorded, rather than claiming byte-identical settings. This check does not prove arbitrary third-party plugin load-order independence.
- The previous installation checks retain their evidence: all 3,864 installed candidate files match the ZIP on both test sites; content, Resilience and membership settings, mode and gap state match. test-web's active-plugin option was also unchanged.
- The test checker must distinguish exact option equality from identical plugin membership and standard activation ordering. Unexpected membership or an unexplained order difference must still be reported.
- Verification script and machine-readable result are included alongside this record. The existing candidate ZIPs remain unchanged.

## Merge verification

Final diff review retained the preparation/integrity guards, item findings, partial-result reporting, and original-preservation boundaries. Transfer diagnostic tests cover contention, failure, successful retry, delayed notifications, ordinary saves during contention, and retained readback failures. Focused preflight, transfer and stop-boundary checks passed before commit. GitHub Actions must be checked on the actual main commit; local results alone are not an Actions success claim.

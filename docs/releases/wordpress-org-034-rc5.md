# 0.3.4 rc.5 — ZIP installation/update verification

Date: 2026-11-30 (JST). Not deployed to production, submitted to WordPress.org,
or sent by review email. No existing ZIP or tag was replaced.

## Source and deliverables

Base main: `933e0e43d1552dacffe74894678ef3dfad0b0cb9` (PR #65).
Candidate source: `718b2629aa95dba0a0c858423f666f3654ea6bbe`, on
`codex/rc5-package-validation`. This source is the base main plus the two
display-label replacements described below. Integrating this change and record
into main does not rebuild or replace the verified candidate archives.

Final artifact directory:
`D:/workspace/wp-rescue/release-readiness/wordpress-org-034-rc5/final/`.

| Artifact | SHA-256 | Bytes / files |
| --- | --- | --- |
| `ozeki-resilience-0.3.4-rc.5.zip` | `7fd14a85e286748fec7edc6da18955265a249f4f41c708b033ee81d38ba4592c` | 8,442,658 / 3,862 |
| `reconstruction-worker-0.3.4-rc.5.zip` | `10e36d43bb7e0073b073f563e6e8f22c3e88b85e4932efb11ef210947262541e` | 279,230 / 81 |

Runtime source and worker files come from that source commit. Version/Stable tag
and English/Japanese README candidate labels are changed during packaging.
Bundled dependencies come from the hash-verified rc.3 archive. PHP source lint,
ZIP integrity and secret-pattern checks passed. Per-file manifests and checksums
are beside the final artifacts. Use the `final/` artifacts, not intermediate
builds retained outside that directory.

## Plugin Check correction and result

The first rc.4 build reported two errors for `strip_tags()` in result display
labels. Both calls now use WordPress `wp_strip_all_tags()`. The change affects
labels, not preserved source text, structured inputs or saved history. The
isolated result test passed; a real-WordPress probe also checked initial and
recorded-operation labels and that its input material was unchanged.

Final rc.5: Plugin Check **2.2.0**, exit 0, **ERROR 0 / WARNING 150**, empty stderr.
Warning file/code/message and occurrence counts match rc.3; shifted line numbers
are not treated as new findings. Zero errors is not directory approval or an
exhaustive security claim. The failed rc.4 archive/check output and pre-final
rc.5 documentation-label build remain retained and were not installed.

## Existing trial environment

Only existing dm Docker sites were used, with WordPress **7.1.4**. No server,
container, database, IAM role or S3 storage area was added for this task.

- **test-web:** WordPress/WP-CLI normal ZIP replacement of the existing active
  development installation (previously displaying rc.3, already carrying the
  tested main runtime changes). This is not a claim to have retested every
  migration from an untouched historical rc.3 ZIP.
- **backup-web:** deactivate, retain the previous plugin directory, install the
  exact new ZIP and activate. The existing database/content/settings were retained.
  This is file-level reinstallation, not a fresh empty WordPress installation.
- Both sites report active **0.3.4-rc.5**. All **3,862 installed files** match the
  candidate ZIP. Content-table hashes, selected settings hashes, recording mode
  and interruption-state checks match before/after installation.
- The matching external worker ZIP was deployed to its existing location with
  no active worker. All **81 files** match, Python compilation and `--help` pass.
  The existing launcher, credentials and private reconstruction evidence remain.
- After updating, two previously reconstructed independent pages still display
  their saved editing results. Source/destination administration loads and the
  partial-result screen retains unfinished target titles. These were read-only
  HTTP checks; no new editing or S3 reconstruction cycle was run for this ZIP.
- Anonymous site and destination REST requests return **401**. Source protection
  stays on; destination protection stays off. Periodic checkpoints and automatic
  deletion remain off on both sites. Production was not accessed.

The first inventory probe attempted to read Plugin Check's header on test-web,
where that checker is not installed. This generated a probe warning, not an
installed-plugin warning. The read-only probe was corrected to report absence;
the final smoke check passed without that warning. Plugin Check itself ran only
on backup-web and separately from other heavy work to avoid the previously
observed memory contention.

## Compatibility and remaining verification

For this display-only follow-up, the integration check is the GitHub Actions
contract workflow on the merged main commit, with distribution builds disabled.
The existing real-S3 cycle is not repeated: original preservation, reference
binding and registration behavior are unchanged, and the exact candidate ZIP
has already passed the installation/update and real-WordPress label checks above.

Deploy the plugin and corresponding worker together. Saved originals and formal
history are not rewritten. Earlier incomplete source contracts remain incomplete;
updating does not fabricate missing references. Partial results keep independent
registered content available inside the private destination, while listing
unfinished targets and next actions.

The pre-packaging main-runtime real-S3 results remain documented in
[partial reconstruction verification](../review/partial-reconstruction-20261130.md):
26/26 operation checks for rounded images, and 23/25 with two intentionally
unfinished operations for partial reconstruction. This task verifies the actual
ZIP's installation/update and read-only use; it does not claim a new full S3
save/reconstruction cycle, JavaScript editor interaction or member login.

Before production, review the above scope and select the exact final ZIP/worker
pair. No automatic deployment, GitHub release, tag, WordPress.org submission or
review-email reply was performed. Private operational evidence is retained under
`/srv/dm-test-web/admin/update-rc5-20261130/` and the local rc.5 readiness directory.

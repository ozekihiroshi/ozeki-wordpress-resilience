# Isolated real-S3 construction roundtrip — 2026-11-29

[日本語の詳細](construction-real-s3-20261129.ja.md) · [Results and evidence hashes](construction-real-s3-20261129-results.json)

Tested main: `be8d2fd18531770a4db01acbf58cdb55224a8a4a`. All 74 runtime src/tools files matched that commit byte-for-byte. Only test transport, fault injection and management-client waiting time were adapted. This remains an isolated implementation, not a release or a replacement of production recovery. Submission and review email remain on hold.

## Results

The existing synthetic scenario used actual versioned S3 objects: initial preservation, ordinary operations automatically recorded, explicit management-screen commitment, reconstruction and use, a new initial save and edits on the reconstructed site, then reconstruction and use on a third site. No hand-authored destination plan or ID map was supplied.

- First destination: 40/40 operations registered and verified. Second: 36/36. Unattempted, unknown, pending verification, mismatched and verification-error counts were zero. These are operation counts, not document counts.
- Confirmed source journal boundaries advanced from 8 to 29 and from 40 to 46 respectively. These counts differ from reconstruction operations because the initial material is expanded too.
- Member password reset/login, guest denial/member access, normal display/edit/resave, images and embeds, Markdown, TablePress, CF7, Flamingo receipt viewing without resending, and ACF free values passed the representative checks.
- Both destinations rejected anonymous page, REST and attachment access with HTTP 403 before, during and after processing. Server access restrictions were prepared independently of WordPress content status.
- Final audit read all 393 written fixed S3 versions and matched their bytes. No overwrite or delete occurred. Only a fresh synthetic prefix was writable; generations used separate write destinations.
- A deliberately failed final commit kept the previous confirmed reference and boundary. Retry succeeded without overwriting previously written objects, in both generations.
- Simulated stale worker state showed missing results, retained the claim, persisted outcome_unknown and refused retry. This is not an actual OS-kill test at every interruption point.
- Japanese/English management output, existing review-boundary checks and normal-content readback checks passed. Owned test infrastructure was removed without cleanup errors.

## Timing and unsuccessful attempts

The final run took 824.797 seconds including environment preparation/cleanup, excluding the final all-version S3 audit. Main roundtrip: 701.450 seconds; review checks: 9.218; native readback: 0.994.

Management initial saves took 44.975 and 121.892 seconds. Successful journal commitments took 41.556 and 46.167 seconds. Requests crossed an SSH broker, so these are not direct-production performance measurements. They also do not demonstrate completion within a 30-second request limit.

The first attempt stopped before S3 writes because the test IPC directory lacked permissions. The second hit the test HTTP client's 30-second timeout during initial preservation: it remained transfer_pending, and its 85 written versions passed readback without overwrites/deletes. The final attempt used corrected test permissions, a longer test management-client timeout and a fresh prefix. Product runtime files were unchanged. Failed-attempt evidence is retained.

## Remaining deployment checks

1. Verify direct S3/Web PHP credentials, actual IAM permissions and request timeouts for the intended deployment. The scoped host broker kept AWS credentials outside WordPress; it did not test production IAM or Web PHP's direct SDK connection.
2. Resolve deployment packaging and operator instructions for the isolated flags and external Python/WP-CLI worker. This result does not qualify an installable release ZIP.
3. Verify the intended server's private boundary, reader-only source access and outbound suppression, plus browser use. This run exercised authenticated HTML/forms/REST automatically, not a human visual browser walkthrough.

The test used synthetic data and existing pinned plugin artifacts; exact versions are in the results. It does not cover every combination or forced-termination timing. Arbitrary Markdown shortcodes remain outside accepted reconstruction contracts and are held; original preservation is distinct from permission to execute.

Production, existing originals/history, ZIPs/tags and research changes were preserved. Raw synthetic evidence remains in the private release-readiness work area; the public summary omits AWS destination identifiers and host paths and includes hashes of the original files. GitHub Actions continues to run lightweight offline checks, not this real-S3 scenario.

# 0.3.4 rc.3 — pre-submission candidate

Date: 2026-11-30 (JST). Not submitted to WordPress.org; review email not sent. This is not publication approval. Production, existing S3 originals/history, previously created ZIPs/tags and research worktree changes are preserved.

## Changes and deliverables

- Dedicated non-web reconstruction workspace in PHP and the external worker; no system-temp fallback. Native image staging uses the same workspace. Interrupted evidence keeps its protection.
- Filesystem validation is not represented as proof of privacy against all server aliases. Deployment must keep the workspace out of web serving; a recovered site stays private until administrator review.
- Markdown originals remain unchanged. Reference rebinding and presentation operate on working data. No Markdown Documents changes or destructive source sanitization.
- English/Japanese guides and preparation notices explain these boundaries. The external worker must be prepared separately; it is not installed by the WordPress ZIP.

Final candidate:

- `ozeki-resilience-0.3.4-rc.3.zip`: SHA-256 `ab65761d53b028c47bd95e2b4903eb50d0a9545e32e6619002edb5eaafddac0a`
- `reconstruction-worker-0.3.4-rc.3.zip`: SHA-256 `74f9055a247bcd494d328ab9c49b386c82e2fd886cfe216b179788ad981f0593`

rc.1 and rc.2 are retained intermediate artifacts. rc.3 changes only README/readme documents and the entry-header version from rc.2: all runtime `src` files and all worker files were compared byte-for-byte and are equal. The real-S3 construction cycle uses this identical implementation packaged as rc.2; final rc.3 ZIP installation and Plugin Check are separate checks.

## Verification conditions

Existing dm sites only: test-web saves to a new trial prefix; backup-web reconstructs with its existing reader credentials. No new containers, databases, roles or servers. Software and prepared administrator accounts remain while disposable trial content is reset. Prior trial S3 objects are not deleted or rewritten.

PHP workspaces: process-owned mode 0700, outside web roots. test-web's Apache has an explicit deny rule. backup-web's nginx serves `/app`; the host worker work volume is not mounted into that serving container. Authenticated/unauthenticated HTTP probes did not return private canary contents. Unauthenticated requests returned 401. backup-web sends unknown URLs to WordPress and may return HTML with status 200; status alone was not used as proof. Authenticated HTTP checks confirmed both Japanese and English preparation messages.

The recovery PHP container has a 320 MiB memory limit with no additional swap allowance. Running Plugin Check concurrently with reconstruction caused a cgroup OOM kill of the check process (exit 137, no result). This is a failed inspection attempt, not a pass. Subsequent release checks must run serially.

Local/CI coverage: private/public sibling directory boundary, missing-directory refusal without fallback, deny-write failure cleanup, ownership cleanup and interrupted retention, original-source preservation, rejected/unknown operation handling, preparation contracts and shipping contracts. The ACF readiness fixture initially lacked the newly required private directory; the fixture now prepares it without weakening product validation. PR #64 PHP 8.1/8.3 checks passed for the final source/documentation revision.

## Scope limits

- HTTP form submissions/REST requests and returned HTML are tested separately from visual browser/JavaScript interaction. Chrome reached the WordPress login page; a logged-in visual walkthrough was not completed in this task.
- A reader-only recovery site is not made a writer to prove a second S3 generation. Destination normal re-save checks do not establish S3 re-preservation/re-reconstruction.
- Plugin Check warnings are reported; zero errors is not a comprehensive security audit or WordPress.org approval.
- Non-web deployment is a server configuration requirement, not something a filesystem path check can prove universally.

## Fixed-site operational result

The final rc.3 ZIP passed Plugin Check 2.2.0 with ERROR 0 / WARNING 150, exit 0 and empty stderr when run separately. Both existing trial sites were installed/updated to that exact ZIP: all 3,861 files matched, and content, settings, recording mode and interruption-state hashes were unchanged. The destination check was a file-level reinstallation retaining its existing database, not a fresh empty WordPress installation.

The identical rc.2 implementation completed initial preservation and normal operations through confirmed sequence 23. Initial-save stage including authentication/checks took 12.66 seconds; the five ordinary construction stages took 152.88 seconds. Reconstruction took 301.25 seconds under the stated memory/concurrency conditions; this is not a standalone performance benchmark.

Result: 26 operation units, 25 registered and 25 content-verified, one intentionally rejected source operation skipped, zero unattempted/unknown/mismatched/verification-error units. The application correctly remained at `registered_pending_use_check`, not a publication state.

Authenticated HTTP acceptance passed: page/Markdown/table/image references, member page/field/settings and ACF, CF7 form and Flamingo receipt view, guest exclusion, ordinary password reset/login/member reading, and administrator editing/re-saving. Flamingo source/destination content was compared through Flamingo's own model. Destination S3 protection remained off, periodic capture and automatic deletion remained off on both sites, and external mail was suppressed in the trial environment.

The fixed-site launcher was corrected after one invocation omitted the acceptance script's result-directory argument. The reconstruction itself had already succeeded; acceptance was then run with its actual result path, with no product-data correction or supplied reconstruction ID map.

## Final Markdown boundary check

On final rc.3 with the existing Markdown Documents plugin, normal import, publish/save, source export and normal editor re-import retained the exact original bytes, including an HTML script example, an unknown tag and a JavaScript-link example. Export SHA-256: `b7d42e470f23f7d30594f7176432f132573203d9a5de78170ce92987c959c985`. The editor textarea was escaped; generated HTML did not emit the probe script element or a JavaScript href. Export returned `text/markdown`, attachment disposition and `nosniff`. This was authenticated HTTP/generated-HTML verification, not execution in a visual browser. Synthetic documents were removed after the check; S3 originals were not changed.

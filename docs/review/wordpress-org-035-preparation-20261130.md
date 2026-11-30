# WordPress.org 0.3.5 submission preparation — 2026-11-30

Current status: 0.3.5 accepted by WordPress.org on November 30, 2026; reply to the original review email sent and verified. Awaiting reviewer response; NOT approved for publication. See [submission record](../releases/wordpress-org-035.md). The preparation results below are retained as historical evidence. Production, existing ZIPs, tags, originals and histories were not changed.

## Candidate identity

Built from the `codex/stop-boundary-audit` working tree, based on main commit `59148f1122aa38e2051a25cdf38a1787a4e34dce`. This is not a claim that the changes have been committed, merged or validated by GitHub Actions.

Artifacts and per-file manifests: `D:/workspace/wp-rescue/release-readiness/wordpress-org-035-candidate/final/`.

| Artifact | SHA-256 |
| --- | --- |
| ozeki-resilience-0.3.5.zip | fceeb11c2560185911e6c0c2725dfd8bbdecf907864aabe53f07cc64ea9f9ea9 |
| reconstruction-worker-0.3.5.zip | f070121b0438294c5909f969fafc6cee6f3043187728913becc7d4828c7299b2 |

The previously submitted 0.3.4 and the first, superseded preparation ZIP remain intact. Use only the `final` candidate above for any subsequent submission decision.

## Changes to explain to reviewers

- Earlier unknown operations remain visible without preventing subsequent ordinary operations from being preserved and confirmed.
- Item-level failures do not cancel independent reconstruction work. Findings, notifications and records remain; private-environment and integrity requirements are retained.
- New-mode entry points are separated from legacy preservation/recovery actions.
- Transfer attempts distinguish running, contention, failure, success and missing completion results. Previous reasons remain after a later successful transfer. Current confirmation derives from preservation state rather than a late notification.
- Raw originals and structured data are not altered to satisfy Plugin Check. The reported filesystem-function error was resolved using WordPress `wp_is_writable()` while retaining the check.

## Verification and limits

- Existing contract runner: 100 commands passed. The later `wp_is_writable()` adjustment passed the focused preparation test. These results are not a GitHub Actions result.
- Candidate PHP lint and ZIP integrity checks passed.
- Final Plugin Check: **0 errors, 156 warnings**. Submitted 0.3.4 had 150 warnings. Added warnings are one direct-query warning, one uncached-query warning and four `error_log` warnings for diagnostic recording. They have not been suppressed or described as fixed. The diagnostic query retrieves recent attempts; diagnostic logs use bounded reason messages.
- test-web: standard ZIP update to 0.3.5, active; all 3,864 installed files match the ZIP. Compared content tables, selected settings, mode and gap state are unchanged.
- backup-web: plugin removal/reinstallation and activation into the existing test WordPress, not a fresh WordPress installation. All 3,864 installed files match the ZIP. Content tables, Resilience/WP-Members settings, theme settings, mode and gap state are unchanged. The `active_plugins` hash differs because standard WordPress activation sorts the list. Follow-up verification reproduced the exact prior hash with TablePress first and proved that sorting those same seven entries gives the current list. No plugin was added or removed. See [the resolution record](active-plugins-035-20261130.md). The earlier permutation probe was invalid because it mixed WP-CLI method-local variables with function globals; its negative result is withdrawn.
- Evidence: `final/installation-result.json`, `plugin-check-summary.json`, before/after snapshots and remote installation logs. A first source-site comparison raised a settings mismatch, but the retained before/after snapshots and later current comparison agree. This first diagnostic output is not treated as proof of a settings mutation.
- No new end-to-end S3 roundtrip, browser editing or production rollout was performed for this exact ZIP during this preparation.

## Compatibility

New preservation format 3 represents unknown earlier results and later observations separately. Updated readers accept supported earlier formats; old readers must not be used to consume format 3. Existing originals are not converted. Use the matching worker and keep the destination private until administrator review.

## Remaining before submission

1. Active-plugin-setting difference resolved by exact baseline-hash matching; no product correction or setting rewrite is needed.
2. Completed: source review, main integration at `b618b49731b9b8f189230b1045adf29ee3c31073`, and [Actions run 46416258264](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/actions/runs/46416258264) succeeded on PHP 8.1 and 8.3. All 88 checked non-vendor package files and all 83 worker files match the existing candidate manifests. No candidate was rebuilt. If packaged code changes later, create a different candidate without overwriting these artifacts.
3. Finalize the prepared `additional-information.txt` and `review-reply-draft.txt` with the completed checks. Do not claim an upload or sent reply before it occurs.

Actual WordPress.org upload, review-email reply, GitHub release publication and production installation remain pending.

The GitHub connector could not create a PR (integration permission denied). The reviewed development branch was therefore integrated through a normal fast-forward merge and Git push, as authorized, without changing the research worktree. The original preparation status above describes the point at which the ZIP was built; the main/Actions follow-up is recorded here.

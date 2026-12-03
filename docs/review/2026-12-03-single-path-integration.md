# Validated single reconstruction path integration

## Resulting behavior

The package now has one entry: baseline preservation, explicit protection, observed normal operations, and reconstruction through the prepared external worker. The package no longer contains the old replacement recovery, checkpoint/GFS/deletion schedule, experimental mode switch, or PHP recovery workspace. Existing pre-publication ZIPs/tags and source storage are not migrated or modified by this change.

Material readers are separated from reconstruction. A new stream has its own preservation state and retains the prior stream's records; delayed requests remain bound to their original stream. Recording is off until a baseline is confirmed and the operator explicitly starts protection. A recovery site is not implicitly turned into a recording source.

Reference evaluation receives an immutable point-in-time state: earlier operations cannot see later deletions. Current observations are not replayed as historical baselines. Explicit deletion records remain distinguishable from live media. Saved membership is included in the reference inventory. Successful normal Flamingo registration records receipt/form/channel relationships in Resilience's own ledger for the next baseline; CF7 private metadata is not patched.

The optional `flamingo_relationships` material field uses schema `owr-flamingo-relationships-1`. Old snapshots with the ordinary CF7 channel relationship remain readable. Old readers cannot use this additional relationship, so baselines depending on it need the new reader. No retrospective original/history rewrite is performed. This integration does not promise replay of every pre-publication format.

## Evidence

- [Pure evaluation and bounded Docker cycle](../proposals/pure-reference-dm-evaluation-20261203.md): original 40/40 and next-generation 37/37 registrations/comparisons; member use, editing, resave, and re-reconstruction. Runtime under aggregate 640MiB/one-CPU limit, no OOM.
- [Existing sites and real S3](../proposals/single-path-fixed-sites-s3-20261203.md): 20 ordinary source operations confirmed, 24/24 registrations/comparisons, member login/access and administrator resave, 173.01-second reconstruction. Reader site did not upload to S3.
- Local PHP 8.3: 51 current contracts and syntax checks passed before branch submission. [Current test/property mapping](../../packages/markdown-m1/tests/current-contracts.md) distinguishes removed APIs from retained product guarantees. CI runs the same current contracts on PHP 8.1 and 8.3; the separate root research tests remain unchanged.
- Source copied from the validated `pure-reference-dm-20261203/product`; source/runtime behavior was not changed to make the integration tests pass. Changes beyond that copy concern CI selection, test fixtures, a retired-entry guard, and evidence documents.

## Boundaries

This is a development integration, not a new WordPress.org release. Product version text is unchanged. No new release ZIP/tag, production deployment, submission, or review-email reply is part of this work. Release documentation/packaging and Plugin Check are future candidate work. The recorded HTTP/REST integration tests do not claim exhaustive JavaScript-browser coverage or a universal performance bound.

The research working tree is left untouched. Experimental proposals and previous result records retain their historical wording; later result sections identify what subsequently completed. The original pure-reference sample branch is preserved.

## Integration gate

Code commit `d5a32336a5ab1441dfe300140212c7b31f3353a0` passed [GitHub Actions run 47029168052](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/actions/runs/47029168052) on the working branch: PHP 8.1 and 8.3 both succeeded, including the current package contracts and the unchanged root research suite. Distribution building was skipped. This evidence update does not alter runtime code. The subsequent main push runs the same checks again.

Before the merge, the research working tree's status and tracked binary diff were compared with the pre-integration snapshots and were unchanged. No existing release ZIP or tag is part of the integration diff.

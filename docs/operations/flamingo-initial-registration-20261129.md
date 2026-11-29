# Flamingo initial preservation and normal registration — 2026-11-29

## Outcome

Flamingo: **12/12 initial receipts registered and verified** in the existing
backup-web environment. Whole community reconstruction: **not complete**.
It stopped at the first page's author comparison, before the integrated receipt
stage. No claim is made that the whole site, page editing, or resaving passed.

## Correction

An initial snapshot contains existing receipt state. It does not need a historical
CF7 registration-input log that did not exist when the receipt was created.
ConstructionBundle now projects this state through FlamingoReconstruction.initialPlan.
The initial snapshot entry point and save-time material assessment use that same
contract. Later confirmed flamingo-add operations retain their captured input and
ordered replay path.

The initial adapter decodes saved fields and the exact saved CF7 channel relation,
prepares arguments for Flamingo_Inbound_Message::add(), supplies the saved timestamp
and posted-data hash, and compares the result. Initial stored values receive normal
WordPress API escaping once before registration; recorded later inputs do not.
SQL NULL metadata is interpreted as the normal single-value metadata API's empty
default. Neither transformation modifies the preserved source or repairs output.
New channel IDs come from normal CF7 channel registration. CF7 is not resubmitted
and no receipt notification is sent.

Missing field material, missing/ambiguous channel relations, or missing dependency
versions remain holds. Receipt journals are private and separate per initial receipt
or recorded operation. Unknown outcomes are not blindly retried.

## Evidence

The actual preserved kit contained 60 files and five recorded operations. The
initial receipts were 80, 81, 83, 102, 103, 133, 135, 137, 139, 141, 143, and 149.
The three form origins were 75, 87, and 89.

The existing backup-web runtime registered forms and receipts through normal APIs,
then strictly compared subject, sender fields, submitted fields, metadata,
spam/consent information, submission status, received UTC time, and posted-data
hash. Channel comparison used the normal newly registered form/channel identities.
All 12 passed; no failures or holds. Temporary objects created by that bounded
receipt trial were removed afterwards.

Private evidence is under
D:/workspace/wp-rescue/release-readiness/community-dev12-english-column-20261129:

- flamingo-initial-final-result.json
- community-full-run-result.json
- private-full-preserved-kit.json (existing preserved kit; not for publication)

Lightweight local tests passed:

- flamingo-initial-contract.php
- construction-receipt-boundary.php
- construction-results.php
- construction-reference-review.php
- construction-initial-recheck.php
- construction-opaque-source.php

The new material test covers intact backslashes, multiline text, zero strings,
NULL metadata defaults, timestamp/hash preservation, exact channel evidence,
missing fields/dependencies, and rejected operation refusal.

## Whole reconstruction result and remaining issue

After explicit authorization, existing backup-web trial posts and users other than
the prepared recovery administrator were cleared. A destination archive had already
been made before the user's subsequent instruction to omit such archives in future.
No further archive is required for future clean trial resets.

The current normal HTTP coordinator was run with the preserved kit and the
source-observed, hash-bound reference supplements. No fixture-supplied author map
or alternative source recipe was used. Plan-level holds and safety holds were empty.
Real registration returned a new author identity and a new draft page identity.

The source page 6 has post_author=0. The normal WordPress REST registration accepted
author=0 and stored the executing administrator (1). The coordinator expected 0,
so the verification bridge stopped. The input kit contains 33 eligible page/post/
attachment items with author=0; this is a shared initial-state semantic issue, not
missing Flamingo material. The trial took 20.7 seconds and reported four registered
steps, three verified, one verification error, and 121 unattempted targets.

No post-registration author patch, invented account, skipped comparison, or changed
source material was used to pass this mismatch. A separate decision is needed on
the normal-registration meaning of an initial unspecified author and its comparison
criterion. Whole-site display/edit/resave remains unverified.

## Preserved boundaries

Production, S3 originals and formal history, existing distribution ZIPs and tags
were not changed. Only backup-web trial data and its development executor/source
were changed. No WordPress.org submission, email reply, release, or Git push was made.
Backup-web remains behind its existing access restriction, with protection,
scheduled preservation, and automatic deletion disabled.

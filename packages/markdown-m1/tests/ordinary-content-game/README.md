# Ordinary-content attack patterns

Five retained patterns from the 2026-11-30 dm trial. `catalog.json` keeps stable case IDs; `game.py` contains the input fixtures and independent expected results. Case 1, 3 and 4 were initially held. Cases 2 and 5 passed and are **not rerun for the current repair**.

The lightweight `../construction-ordinary-content.php` is included in the existing Actions contract workflow. The live suite below is manual, requires the prepared dm lab, and is never run against production or by Actions.

## Prepared lab and limits

- Existing `dm-test-web`, `dm-community-recovery-php`, their existing Docker socket, and Basic-protected test-web/backup-web hostnames only. Both keep the same prepared plugins and theme; the matching worker is already installed at `/srv/dm-test-web/reconstruction`.
- Credentials stay in the existing private dm credentials file. This repository contains no credential values. `http-clients.py` supplies authentication to the ordinary HTTP clients; it supplies no reconstruction ID map.
- The source has the original technical-site fixture, including the public-introduction identity recorded in `/srv/dm-test-web/admin/cycle-rc2-20261130/source-actions.json`. Case 3 uses that existing page as its link target. This suite is a repeatable fixed-lab harness, not a universal clean-install provisioner.
- `setup.py` archives the source's old runtime options, resets recording runtime for a new trial series, and creates an initial save without deleting source content. Each trial has a separate new S3 prefix. This is fixture preparation, not a tested user-facing series-reset feature.
- `game.py ... reconstruct` clears disposable **backup-web** content/accounts except its prepared administrator, retaining software. Existing S3 originals and histories are never deleted. `cleanup-round.py` removes only the current case's synthetic source objects, after checking their identity/title.
- HTTP forms/REST and returned HTML are verified. No visual JavaScript browser interaction, outgoing mail, or second-generation S3 reconstruction is claimed.

## Repeat selected cases

Copy this directory as a unit to a private dm path. Pick a new run slug and an unused result directory; do not overwrite earlier evidence. All commands below run on dm as the established lab operator (using sudo where needed):

```sh
export OWR_ATTACK_ROOT=/srv/dm-test-web/admin/ordinary-content-fix-20261130/rounds
export OWR_ATTACK_RUN=20261130-fix
export OWR_ATTACK_LABEL=ordinary-content-reference-contracts
# For each selected case, in order: 1, 3, 4.
python3 setup.py 1
python3 run-round.py 1
# Inspect the result before removing this case's synthetic source content.
python3 cleanup-round.py 1
```

Repeat with 3 and 4, leaving the final case available for manual inspection if desired. `run-round.py` saves separate author/reconstruct/verify logs, and will not replay already-completed authoring silently. A queued reconstruction must finish or be inspected before another run. Use `summarize.py` to produce the selected cases' JSON summary.

Trial-input mistakes are retained separately and excluded from the score. Product failures stay in the results; do not weaken the assertions or change the content to obtain a pass. Save a candidate file-hash manifest alongside the results because the lab may run a development source revision without rebuilding an existing ZIP.

# Repeatable continuation checks

Fast offline checks (no S3, no additional environment):

```sh
php packages/markdown-m1/tests/construction-continuation.php
php packages/markdown-m1/tests/construction-preflight.php
python3 -B packages/markdown-m1/tests/construction-continuation.py
```

`live-dm.py` reuses the existing dm Docker daemon, test-web, backup-web, private
HTTP credentials, worker launcher and trial S3 prefix. It is a privileged **lab
driver**, not shipped product code. Read its fixed paths before running. The
`destination` stage clears only the allowlisted backup-web trial content with
the existing reset script, preserves S3, deactivates/reactivates TablePress and
removes its temporary failure filter in `finally`. No production URL is used.

Stages: `deploy`, `source`, `destination`, `resave`, `languages`. `source` refuses
to duplicate an existing recorded run. `destination` can repeat against the
same saved S3 point after retaining the previous result. Fault injection must
actually return HTTP 500 before the worker is started. Success requires the
last operation to be inspected, the later page to display/edit/save correctly,
and failed/unknown/unattempted items to remain in the final inventory.

See `docs/review/preflight-continuation-20261130.md` for evidence and limits.

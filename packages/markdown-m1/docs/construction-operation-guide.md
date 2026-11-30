# Reconstruction operator guide — 0.3.5

[日本語](construction-operation-guide-ja.md) · [End-to-end setup and preservation](user-guide.md)

Use this guide after source preservation has produced a confirmed-reference JSON. It covers the matching external worker for normal registration, not the earlier replacement recovery path. The worker does not install or initialize software. The WordPress admin page queues work; it does not start a shell.

## Prepare the destination

Prepare a dedicated WordPress at a different URL from the source. Use its own database/files, trusted theme/plugins, compatible recorded versions and normal setup. Remove unwanted sample-content conflicts before use. Do not overwrite an unrelated live site. Keep original S3 storage read-only and destination protection, GFS and deletion off.

Install the matching plugin and enable **Tools → Resilience recording mode → Enable new recording**. Set **Recover another site** and source storage coordinates in **Resilience**. Do not create an initial preservation point here. Do not add experimental isolated-mode constants.

Deploy the complete matching worker archive outside web serving, retaining its directory structure. Prepare Python 3 capable of running its scripts, PHP, WP-CLI and required runtime libraries. The worker uses POSIX file locking; the documented example is for a Linux host/container. Verify that the worker can access the destination WordPress files through WP-CLI and reach its configured URL through HTTP. These must identify the same site.

The administrator who queues the job must be the same account supplied as **--user**. Test normal administrator login beforehand, including any member-activation requirement. A different WP-CLI user and HTTP user will not be accepted.

## Keep the site private

Use web-server/reverse-proxy authentication or a restricted network covering pages, REST, static files, direct attachment URLs and alternative hostnames. Search-engine discouragement, drafts and membership restrictions alone are insufficient. Allow the operator and worker without admitting arbitrary visitors; do not trust unverified forwarded headers.

From outside the allowed access path, verify that the home page, REST and a non-sensitive test attachment cannot be fetched anonymously. Static files must remain protected even when WordPress is stopped. Also verify that the worker can log in through its supported HTTP path. If a proxy login prevents the worker reaching WordPress, arrange a restricted worker access path before starting; do not make the site public to bypass it.

Contain mail in a test sink and disable or redirect live integrations. The plugin does not establish or remove these server controls.

<a id="private-workspace"></a>

## Prepare private working storage

The default is **/var/lib/ozeki-resilience/work/**. The server administrator creates it, assigns it to the executing user and restricts it to mode **0700**. Provide a separate suitable directory per runtime identity if PHP and the worker cannot use the same owner; do not make it world-writable. Configure each process's visible absolute path through **OWR_PRIVATE_WORK_ROOT**, or the worker's **--private-work-parent** argument.

Keep it outside every DocumentRoot, public alias and static-file mount. For example, WordPress may be at /var/www/html while work is at /var/lib/ozeki-resilience/work. In containers, expose the work volume only to processes that require it; if PHP shares a web-serving container, ensure it is not served. Server deployment must establish privacy. Filesystem checks and .htaccess do not prove that every virtual host or proxy excludes the directory.

There is no fallback to a system temporary directory. The worker's repeated **--web-root** option can reject additional known public roots; it is a negative check, not a privacy guarantee. Check capacity for the material and registration output. The worker's preflight estimate is only a lower bound.

## Confirm and queue

In **Construction preservation → Destination preparation**, confirm the five displayed conditions: site-wide access control, anonymous-access checks, contained outbound integrations, read-only source storage with protection/deletion off, and the worker/software/private evidence area. Click **Record preparation confirmation** within 24 hours before starting and after relevant configuration changes. Confirmation is bound to the URL and operator; it is an administrator attestation, not an automatic network/IAM audit.

Paste the complete confirmed-reference JSON from the source into **Confirmed commit reference** and click **Queue reconstruction**. Do not construct a reference or manually alter its hashes/range. Read preparation notices. Item-specific material/software problems do not cancel independent targets. Common privacy, authentication and core-record integrity conditions must be satisfied before execution. A scope-selection screen is not implemented.

<a id="run-the-worker"></a>

## Run the worker

From the extracted worker package root, on the prepared destination host:

```sh
python3 tools/construction-worker.py \
  --wordpress /srv/recovery/wordpress \
  --wp-cli /opt/wp-cli.phar \
  --user recovery-admin \
  --private-work-parent /var/lib/ozeki-resilience/work
```

Replace paths and the username with the actual deployment values. Prefer the prepared unprivileged process user. Enter the destination administrator's password at the prompt; never put it in command arguments, saved material or a public report. The worker uses normal WordPress HTTP authentication as well as local WP-CLI. Keep the terminal's private work-directory path and result location for review/resumption.

Watch **Construction preservation** for progress and operation results. Queueing is not completion. Registration, read-back matching and browser usability are separate checks. No automatic publication follows completion.

<a id="interruption-and-retry"></a>

## Interruption and retry

| State | Action |
| --- | --- |
| Not started | Correct the listed common condition, reconfirm preparation as needed and retry the request |
| Running / contact lost | Check the host process; a five-minute-old heartbeat can mean a slow operation, not a dead process. Do not start a second worker |
| Interrupted with a retained work directory | After confirming the original process ended, use the same arguments plus --resume with that directory |
| Registered / matched | Review the actual site; do not register the operation again |
| Mismatch / item error / partial | Inspect the target and reason; independent completed resources remain usable privately. Resolve missing dependencies or plan a fresh run |
| Unknown outcome | Inspect actual destination state and private evidence; it is not automatically retried or counted as successful |
| Result delivery pending | Retain result.json and inspect the management connection; do not repeat registration just to obtain a screen result |

Example continuation, using the actual directory printed/retained by the previous run:

```sh
python3 tools/construction-worker.py \
  --wordpress /srv/recovery/wordpress \
  --wp-cli /opt/wp-cli.phar \
  --user recovery-admin \
  --private-work-parent /var/lib/ozeki-resilience/work \
  --resume /var/lib/ozeki-resilience/work/ACTUAL-RUN-DIRECTORY
```

Resume continues unattempted work and skips attempted registrations, including uncertain ones; it is not a universal retry of failed items. Keep the original directory, arguments and job identity. Do not copy it for concurrent execution, clear the durable claim, or edit registration IDs. OS locking protects the same work directory.

If a fresh run is needed, retain the result and prepare a clean private destination with the same confirmed source reference. This may reuse a dedicated disposable test environment after its administrator deliberately returns it to a prepared starting state; the plugin does not automatically clear it. Do not clear production, S3 originals or history. There is no automatic rollback or internal-data correction.

## Finish and retain evidence

Counts represent operations, not documents. Review registration and verification columns separately. Keep the site private while checking content, editing/saving, links, forms and relevant member/guest access. Passwords are not restored; use normal reset. Handle incomplete items before the administrator decides what can be published.

Keep private worker evidence for incomplete/unknown work. After review, remove only the specific operation directory when it is no longer required for resume or investigation; do not remove the shared work root or S3 originals. Raw input and errors may contain private information.

To preserve the reconstructed site, use separate writable storage and a new source initial save as described in the [main guide](user-guide.md#7-review-results-and-resume-service).

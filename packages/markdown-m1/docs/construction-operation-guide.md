# Normal-registration reconstruction: preparation and recovery operations

[日本語](construction-operation-guide-ja.md)

This is still an isolated implementation, not a replacement for the released recovery screen. Administrators must prepare Python 3, PHP, WP-CLI, trusted WordPress, themes and supported plugin versions. The worker does not install or initialize software.

## Prepare a separate destination

Use a new URL, database and file area. Complete normal software setup. Use read-only credentials for the original storage; keep protection, schedules and deletion disabled on the destination. Resolve default sample-content slug conflicts before registration. Do not overwrite source data to resolve a conflict. Enable OWR_CONSTRUCTION_ISOLATED and OWR_CONSTRUCTION_PERSISTENT only in this isolated environment.

## Keep the entire site private

Use web-server or reverse-proxy access controls covering pages, REST, static attachments and alternative hostnames. Search-engine discouragement, drafts and membership restrictions alone are insufficient. Permit the worker and administrators, not arbitrary forwarded headers. From a connection outside the allowlist, verify that the home page, REST and a non-sensitive test attachment are denied without credentials. Static files must remain protected even if WordPress is stopped.

Contain mail in a test sink and disable or redirect external integrations. Permit only necessary administrative and read-only storage traffic according to your environment. The plugin never installs or removes the server access control.

The preparation checklist is an administrator attestation, not an automatic firewall or IAM certificate. Recheck after configuration changes and confirm within 24 hours before starting. Confirmation is bound to the destination URL and operator.

## Queue and run

In Construction preservation (isolated), confirm the five preparation items and queue the confirmed original reference. Missing preparation, incompatible software, incomplete material and an existing job prevent a new request. Use the initial preservation and confirmed operation stream.

Run the matching tools on the destination host:

```sh
python3 tools/construction-worker.py --wordpress /srv/recovery/wordpress --wp-cli /opt/wp-cli.phar --user recovery-admin --private-work-parent /srv/private/owr-evidence
```

Adapt paths and user to your environment. Keep evidence outside the document root. Enter the password at the prompt, never in arguments or preserved material. The web process does not launch a shell.

## Inspect outcomes and retry safely

Counts describe operations, not documents. Inspect registered, matched, pending, mismatch and unknown states separately. The operation table identifies the affected targets. Detailed causes remain in the private evidence directory printed by the worker; raw inputs, credentials and exception details are not exposed in the screen.

The worker updates its heartbeat before ordinary API calls. After five minutes without contact, the screen reports lost contact and an unknown outcome. This does not prove that the process is dead: a slow operation may still be running. Claims never expire automatically. A caught worker exception records an unknown outcome; abrupt termination remains visible through the stale heartbeat.

Keep the destination private. Confirm the old worker has stopped on the host and retain evidence and the original reference. Do not clear its claim or force a retry. Prepare a new private destination and replay the same originals. No automatic rollback, deletion or internal correction is performed.

Registration and verification are not publication approval. Check administrator editing/saving, member password reset/login/access and guest denial. Decide separately whether to remove server access controls; completion never removes them automatically. To protect the reconstructed site as a new source, use separate storage, create a new initial preservation point, and explicitly start protection.

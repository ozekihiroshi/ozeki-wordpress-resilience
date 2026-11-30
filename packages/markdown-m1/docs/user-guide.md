# First-time setup — from preparation to protection

## Recover in a private environment

**Never place originals, settings or temporary files in a web-served directory. Keep the destination private, including pages and attachments, until an administrator reviews and repairs the result. Reconstruction completion is separate from publication.**

The server administrator must prepare `/var/lib/ozeki-resilience/work/`, owned by the process user with mode 0700. To use another location, set the absolute path in the deployment environment variable `OWR_PRIVATE_WORK_ROOT` for PHP and the external worker. Editing WordPress configuration files is not required. The worker also accepts `--private-work-parent`. Missing preparation never falls back to the system temporary directory.

For example, serve WordPress from `/var/www/html/` and keep work under `/var/lib/ozeki-resilience/work/`. Do not expose the latter through a DocumentRoot or alias. With Docker, mount the work volume only into processes that need it, not into the web-serving container. When PHP and the web server share a container, explicitly exclude it from web serving. If host/container paths differ, configure the path visible to each process.

Preparation checks establish filesystem conditions, not privacy across all virtual hosts and aliases. The worker's repeatable `--web-root` option rejects additional known public roots; it is not proof of privacy. The Apache `.htaccess` file is defense in depth, not the primary boundary. Nginx and other servers require a non-web deployment configuration.

Successful PHP recovery removes only its own temporary files. Interrupted/incomplete rollback evidence and the external worker's review evidence remain in the private area. After review, the administrator may remove that operation's child directory only. S3 originals and confirmed history are not removed.

### Markdown originals and working copies

Preserved original bytes remain unchanged. Presentation conversion and new ID/URL bindings based on recorded references operate on separate working data. Reconstruction uses Markdown Documents' normal import/save functions. Editor text is escaped; page presentation goes through its renderer. Do not overwrite originals with HTML-sanitized versions.

### When only part of reconstruction completes

Before registration, check destination isolation and permissions, stored material access, active plugin versions, author login/email conflicts and post/page slug conflicts. Missing plugins, version differences, item-specific permissions, unavailable uploads and conflicts are preparation notices; they do not prevent independent resources from being reconstructed. Unconfirmed isolation, operator authentication or integrity of core source records prevents starting; prepare these conditions and recheck. The worker also checks HTTP authentication, its private workspace and a lower-bound free-space estimate before claiming work. That estimate does not guarantee against disk exhaustion during execution.

Readback differences remain visible without discarding identities returned by normal registration. Unreadable images or Markdown originals are reported while independent readable material continues; missing originals are never replaced by empty text. See the [stop-condition review](../../../docs/review/stop-boundary-audit-20261130.md) for retained conditions and restart actions. A reconstruction-scope selection screen is not yet implemented.

After starting, record each registration failure, unknown outcome or comparison difference and continue independent remaining targets through the final result. Authors are registered individually. After process interruption, use the same worker arguments with `--resume /existing/private/work/directory` to continue unattempted work. Previously registered or uncertain operations are not registered again; uncertainty remains visible. An OS lock prevents two workers using the same directory. Do not copy the directory to run the same job concurrently.

Selected new recording mode no longer runs legacy save hooks alongside the new observer. Legacy originals, history and pending records remain retained/readable, but legacy refusal conditions do not intercept new-mode ordinary operations. Do not assume operations without a new recording contract are preserved. This does not automatically transfer every legacy supported operation into the new mode's scope.

Construction commit format 3 preserves unknown inputs separately from later registered operations. **Transferred** does not mean successfully registered or reconstructed. An actual late completion creates a new saved observation without replacing the earlier unknown observation. Formats 1 and 2 remain readable; format 3 requires the matching plugin and worker. Older readers must not process the new format.

An unsupported material or failed normal registration does not cancel independent
registrations. The result lists registered and verified operations, unfinished
targets, their reasons and next actions. Counts are operations, not documents.
An unfinished referenced item also leaves dependent operations unfinished; missing
IDs are not guessed. Review and use the available documents inside the private
destination, then repair unfinished items or prepare the destination again after
resolving the cause and select the same confirmed source point. This does not
change the preserved originals or claim that every item was recovered.

If a request's outcome is unknown, inspect the actual destination result and
confirm the worker has stopped before deciding what to do next. Do not clear the
job claim or automatically repeat the registration. Destination preparation,
original integrity and job ownership are still required; material-level
continuation does not bypass these conditions. Keep server access controls until
your review is complete.

Prepare to recover the information needed to resume work even when the original site can no longer be trusted. Continue your backup arrangements while maintaining independent originals and recovery points. This reserve prioritizes preparedness over storage savings.

Recovery does not install or initialize plugins. Complete their normal setup beforehand. For WP-Members, recovery keeps prepared runtime settings and schema versions, then applies supported member information, field definitions and access conditions. Missing preparation is shown before replacement; complete it and recheck.

Install WordPress, themes and required plugins separately from trusted distributors before recovery, and activate the required plugins. Resilience restores information assets and their supported relationships; it does not install or activate software from S3. It keeps the destination theme selection. Unknown settings are reported without being applied.

| Item | Handling |
|---|---|
| WordPress core | Install fresh |
| Themes | Reinstall from trusted distributors |
| Plugins | Reinstall from trusted distributors |
| Posts and Pages | Recover from independent originals preserved in S3 |
| Images and attachments | Recover saved supported formats from S3 originals |
| Settings and metadata | Apply only recognized items selectively |
| Members, inquiries and tables | Recover according to the supported adapter rules |


**Version: current GitHub 0.3.3 series. Check [package availability](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/wordpress-org-candidate.md).** Includes the [preparation checklist and terms confirmation](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/setup-readiness.md).

[日本語](user-guide-ja.md) · [Updating an existing installation](install-update.md) · [Recovery](#6-recover-onto-a-separate-wordpress)

Prepare to preserve articles, images, comments and supported inquiry and member information, so you can resume publishing and serving users if an attack makes the original site unusable. Read [what is protected and how its role differs from backups](../README.md#keep-a-path-to-recovery-after-an-attack). Follow **prepare → configure storage → create a Baseline → confirm protection**. Scheduling, retention and recovery can follow the initial check.

## 1. Check your environment

Start by identifying what you need to resume service: Posts, Pages, images and comments, plus integrations such as inquiries, membership and tables. The [README](../README.md#what-remains-and-what-you-can-recover) lists what is saved and restored, and explains exclusions. Check the [coverage table](../README.md#supported-content-and-plugins) for integrations. Native-only sites do not need Markdown Documents.

| Who | What to prepare |
|---|---|
| WordPress administrator | Administrator login, supported content/plugins, and a pause in editing for the initial capture |
| AWS administrator | Versioned S3 bucket, dedicated site prefix and source permissions; provide bucket, region, prefix and the owner's 12-digit account ID |
| Server administrator | WordPress 6.4+, PHP 8.1+, InnoDB, ZipArchive, writable paths, standard AWS SDK credentials usable by web PHP, and upload limits allowing the approximately 8.4 MB ZIP |

The [AWS instructions](aws-setup.md) use an EC2 role. For other hosting, ask whether standard credentials can be provided to web PHP. This plugin has no access-key input field. Integration requirements also apply (tested CF7 6.2.3 needs PHP 8.3+).

## 2. Prepare AWS, then install

1. Complete [AWS setup](aws-setup.md). Start with the `source-no-delete` policy and cleanup disabled.
2. Check [current package availability](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/wordpress-org-candidate.md) and use the installable ZIP and SHA-256 listed there. Earlier review ZIPs and `Source code (zip)` are not the installable package for these instructions.
3. In WordPress, use **Plugins → Add New Plugin → Upload Plugin**, install the ZIP and activate it. If an older version is installed, follow [update instructions](install-update.md).
4. Open **Tools → Resilience**. Check **Preparation for protection**, then select **Protect this site** in storage settings. Each action-needed row identifies the missing condition and next action.
5. Enter these four values.

| Field | Value |
|---|---|
| bucket | Bucket name, without `s3://` |
| region | Bucket region, for example `ap-northeast-1` |
| prefix | Dedicated site prefix, for example `sites/my-site/`, including the trailing `/` |
| owner | Bucket owner's 12-digit AWS account ID |

6. Leave **Protect supported operations**, GFS **Enabled** boxes and automatic cleanup off. If your setup does not request product-level deletion locks, set **Optional S3 deletion protection in days** to `0`. Read **Terms of use and saved content**, select the confirmation checkbox and click **Save settings**.
7. Click **Check storage**. Resolve any action-needed conditions shown above before creating a Baseline. This check reads the connection and bucket versioning; the first capture checks saving and read-back.

## 3. Create the first Baseline

1. Confirm that the source is trustworthy and pause editing. For a new Markdown setup, install and activate Markdown Documents 0.1.3 from WordPress.org first. If upgrading an existing source, resolve pending saves before updating it, then create this new Baseline. Prepare the recovery destination with the same recorded plugin version; changing only the destination does not update an old recovery point.
2. Under **Site-wide recovery — primary workflow**, check **I trust the whole current site and have paused editing.** Click **Create complete initial snapshot**.
3. In the **Checkpoint** selector, find `administrator_initial` with the time of this capture. This is your first Baseline (`history 0` for a new prefix). For an error, record its message and use [troubleshooting](#troubleshooting) below.
4. Confirm **First save and verified read-back** is confirmed in the preparation checklist. In storage settings, enable **Protect supported operations (one writer per prefix)**, select the terms confirmation again and click **Save settings**. Resume editing.

A Baseline initially captures current supported state. Later Checkpoints use saved resources and confirmed history. For untracked changes such as themes, consult the [changes table](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/start-here.md).

## 4. Confirm protection

Create a test post with an identifiable title and content suitable for public viewing in the normal WordPress editor, then **Publish** it. Saving a new draft alone does not start tracking. Open **Tools → Resilience → Save protection status**.

- **Protection setting: Enabled** is shown.
- **Last confirmed sequence** and the confirmation time have updated, and the **Confirmed formal history / Individual recovery** table farther down lists your post title and its related information. The latest **Title** may be something like `Article details #7` rather than the post title. Only inspect the table; do not click a recovery button.
- **Locally pending operations: 0** is shown, with no outstanding error from that save.

These checks complete initial setup and the post-save check. Next, check the inquiry, membership or other integrations your site uses. Continue backing up assets outside this product’s scope.

### Troubleshooting

| Situation | Next step |
|---|---|
| ZIP upload fails | Ask the server administrator to check PHP upload/POST limits, web-server request limits and write permissions for the uploads directory |
| Authentication error / AccessDenied after setup | Check the [AWS worksheet](aws-setup.md), web PHP credentials and prefix permissions with the administrator |
| Pending operations remain | Resolve the cause, then use **Resume history**; see [save resumption](save-resume.md) |
| Unclear error | Record the operation and error for support; omit credentials and private content |

Only confirmed history is available after source loss. If an original save failed before being queued, resolve the cause and save again through the normal editor.

For supported attachments and adapter operations, check formal-history confirmation. After changing plugin versions or settings outside daily tracking, pause editing and create a new trusted initial save. A scheduled Checkpoint cannot capture untracked changes. See the [changes table](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/start-here.md) for the distinction between submitted candidates and the next candidate's source.

After the initial save, keep the version list from **Prepare the recovery destination** outside the source site, together with bucket, region, prefix and owner.

## 5. Checkpoint schedules and retention

In Tools → Resilience, expand **Optional: schedules, retention and cleanup** and check the displayed timezone. For example, enable weekly Sunday 02:00 / keep 2 weeks, monthly day 1 at 02:00 / keep 3 months, yearly January 1 at 02:00 / keep 1 year. Choose settings to suit the period you want to preserve and your storage usage. Coincident dates **and times** produce one set with all labels. A still-active label preserves the whole point. Unchanged content is copied into every new independent point. Stagger sites on a shared server.

**Detailed history recovery window in days** controls how far detailed history is kept with its boundary point; `0` retains the latest Checkpoint and necessary tail, not zero resources. Historical GFS points can remain without all intervening history. **Optional S3 deletion protection** is a separate AWS lock request; `0` does not remove existing locks. [GFS details](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/gfs-checkpoints.md).

After saving, check **Next complete-site Checkpoint (UTC)**. Arrange a regular execution opportunity with your server administrator; WP-Cron is not an exact-time timer. After a run inspect the actual success/failure and next reservation. On failed capture, cleanup is skipped; an older successful cleanup result may still be shown with its old timestamp.

Start with **Preview complete-site retention**, which does not delete. Review retained points, required resources, candidates and blocked reasons. Enable deletion only after your recovery check and the [cleanup policy change](aws-setup.md#4-choose-and-install-one-complete-policy). With that permission, the confirmation checkbox and **Delete expired complete-site resources** execute the reviewed plan. Automatic cleanup is a separate checkbox and runs only after successful scheduled capture. This is not arbitrary deletion of retained points or a reset button. Do not create an S3 Lifecycle age-expiry rule for the product prefix as a substitute.

## 6. Recover onto a separate WordPress

The check/recheck button is included in rc.14. Earlier ZIPs remain unchanged; when using rc.13 or earlier, check the preparation requirements below manually.

Prepare the source site's language pack too. For Japanese, select Japanese in Settings → General → Site Language and save; WordPress normally installs the official pack. If downloads or filesystem writes are restricted, ask the administrator to install the official pack for the destination WordPress version. Resilience does not automatically install software.

Initial saves accept supported files up to 32 MiB each, including JPEG, PNG, GIF, WebP and AVIF images; PDF, TXT/CSV, DOCX/XLSX/PPTX and ODT/ODS/ODP attachments. Since rc.17, daily tracking also covers supported attachments registered in the WordPress media library, including their originals, generated images, metadata and access conditions. Direct filesystem changes are not normal media-library operations.

Restore saved articles, images, inquiries and other supported content on a separate WordPress to resume publishing and serving users. Recovery uses what remains in S3 even when the original site is offline. After an attack, choose a trusted initial capture (Baseline) and the changes to restore. Prepare administrator access and external service connections on the destination, and check it with public access restricted before reopening.

1. Prepare a clean, dedicated destination at a different URL from the source, with the same WordPress release line as the capture, at the same or a newer maintenance patch (for example, 7.1.2 to 7.1.3), the product ZIP, required plugins and a working administrator login. If WP-Members requires activation, activate the destination administrator separately; source administrator credentials are not restored. Do not use a live unrelated site as the destination.
2. Apply the complete [recovery-read-only JSON](aws-examples/recovery-read-only.json) to the destination AWS identity, following the [AWS setup guide](aws-setup.md). Replace every bucket and prefix placeholder. This policy explicitly denies writes/deletions: do not attach it to the source saving role. Select **Recover another site**, enter the same bucket/region/prefix/owner under **Storage and optional scheduling settings**, confirm the terms and click **Save settings**, then **Check storage**. Leave protection, schedules and cleanup **off**; do not create a Baseline on the destination. Keep unresolved local pending work out of the recovery environment.
3. Under **Prepare the recovery destination**, open the point you will use and compare its recorded software versions with the installed versions and next actions. Resolve missing requirements. Under **Site-wide recovery — primary workflow**, use the **Checkpoint** selector next to **Formal history end**, to choose the Baseline (`administrator_initial`) or a Checkpoint and **Formal history end**. The end is inclusive: selecting the point's own `through` restores that point alone; a later end needs all necessary subsequent confirmed records/resources. It is not necessarily a complete editing-session boundary. For example, if body history is 1 and related information is 2, select through 2 to adopt both.
4. Before confirming replacement, select the intended Checkpoint and history end and click **Check / recheck recovery preparation**. The read-only check shows missing WordPress/plugin versions, activation, language packs and local prerequisites, with the next action. Use the links to language settings or Plugins, prepare the missing items, then recheck the same point and history end. Once these requirements are confirmed, confirm replacement and use **Restore complete site**. It replaces destination content. Keep source S3 resources intact.
5. Under **Last site-wide recovery result**, check success/failure, the used Checkpoint and requested/applied history boundary. Review **Preserved in S3 — not automatically applied** too. Post counts include revisions and other post types; zero files written can mean identical existing files were reused. Also keep detailed JSON if investigating. If an error occurs, follow its next action. Resolve version/activation requirements before retrying; ask the server administrator about permissions, capacity and PHP limits. An interruption can leave files restored before the database. Keep the destination private, confirm the previous process has stopped, and retry the same recovery point and history end. Open the site after confirming success and its content. For repeated failures, send the recovery point, history end and redacted error to support.
6. Re-login with the administrator prepared on the destination and inspect representative body, author display, images, links and relevant member/table/form behaviour. The site name may change to the source name; keep checking the destination URL. Saved `publish` state is reproduced. DNS/network exposure is a separate administrator decision. Mail replay is not a recovery function.

[Recovery FAQ](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/recovery-faq.md) · [Application rules and withheld information](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/application-rules.md)

## 7. Help

See the [README](../README.md#what-remains-and-what-you-can-recover) for saved and restored content, and [troubleshooting](#troubleshooting) for setup errors. For help, provide version/tag, operation, error, confirmed boundary and relevant runtime versions; redact credentials, tokens, personal data and private originals.


## ACF free

0.3.3 supports 15 basic field types on posts/pages. Activate ACF free before the initial capture. When adding ACF protection after updating from 0.3.2, or changing the ACF version, pause editing and create a new trusted Baseline. The rc.11 update (not in submitted rc.10) records definition-only changes and deletions while protection is enabled; check formal-history confirmation. Recover its new records/Baselines/Checkpoints with the updated recovery implementation and the recorded ACF free version. See [coverage](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/acf-free.md).

Preparation distinguishes ACF free, PRO and unused ACF. For the free version, it requests a new initial save when a capture including the current version cannot be confirmed. ACF PRO fields are outside protection; article protection can continue. Stored definitions with inactive ACF free are also shown as outside protection with a next action.

## Preserving a recovered site with rc.12

Existing originals remain readable. New saves after complete-site recovery retain reference relationships, including untouched Markdown. Recovery points containing this new context require rc.12 or a later compatible reader; prepare the updated version on recovery destinations too. Existing originals and history are not rewritten. See [updating](install-update.md).
### File access conditions (rc.15)

Page membership and file restrictions are separate. Ordinary public images remain usable after recovery. Registered media with unresolved access conditions is retained without public placement, and survives article editing, resaving and the next recovery. Legacy files without recorded conditions receive the same treatment. Continue to review the exclusions for files outside ordinary media, such as plugin-managed directories.

After directly changing access-control files in uploads directories, select **Record file access conditions** and verify formal-history confirmation. Prepare the updated reader on recovery destinations. See [behavior and compatibility](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/packages/markdown-m1/docs/media-access-contract.md).


## rc.17

rc.17 preserves registered attachment originals, generated previews, metadata and file-access conditions together. New attachment records and recovery points require rc.17 or a compatible later reader; rc.16 rejects them. Update recovery destinations too. Do not resume saving or cleanup with an older version after using the new format. Existing originals/history are not rewritten. Older recovery points remain readable; missing originals are reported as incomplete and cannot be recreated by updating.

## Prepared settings during recovery

Prepare and set up the destination software before recovery. TablePress table content, table IDs and supported table options are restored, while the destination's plugin-wide settings remain unchanged. Archived custom commands are not executed.

For the selected theme, recovery applies recognized saved menu locations, logo and color settings and retains other prepared settings, including the destination Additional CSS body. A missing field in an older record does not erase a prepared value. Menu and logo references must refer to the correct recovered objects, not just an equal numeric ID.

Source widget bodies and layouts are not applied. Prepared destination widget configurations are retained. Verified core widget placements remain active; placements whose references changed or cannot be checked are moved to Inactive Widgets and identified in the recovery result. Review and reactivate them after checking their content. This includes extension widgets, block widgets and rich text with links or shortcodes that this check cannot interpret. Arbitrary theme-specific setting references are not comprehensively validated; inspect the prepared theme after recovery.

These application rules do not change stored originals/history or require a new recording format.
## Originals and safe use after recovery

Preserved originals and safe presentation are separate. Markdown source remains unchanged; recovery filters executable HTML and keeps unrecognized shortcodes and dynamic blocks as text. Supported form definitions, table cells, member fields and ACF values retain their data meaning. Normal editing of recovered content keeps this boundary; prepare any additional executable behaviour separately on the trusted destination.

Templates and block navigation use the configuration prepared on the destination. Archived custom layouts are not activated automatically. Prepare a template that displays page content, then check menu destinations after recovery. Embedded Markdown follows the referenced document's own viewing conditions. Embeds converted to text by an earlier recovery are not decoded in bulk; recover from the original or have an administrator set the correct document reference.

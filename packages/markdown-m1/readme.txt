=== Ozeki Resilience ===
Contributors: ozekihiroshi
Tags: backup, recovery, amazon s3
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.3.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Preserve supported site content and confirmed history in Amazon S3, then reconstruct it on a prepared WordPress.

== Description ==

This is a review candidate, not an approved directory release. After uploading it over the existing plugin, use Tools > Resilience recording mode to explicitly enable the new path. See docs/community-upgrade.md. When enabled, the new path replaces legacy save interception and reconstruction entry points; existing originals and history are retained. Normal-registration reconstruction requires the matching external Python/WP-CLI worker on the prepared destination; the WordPress ZIP alone does not provide that worker.

Recover only in a private environment, including direct attachment access. Prepare a dedicated non-web working directory; see docs/user-guide.md. Reconstruction does not authorize publication. An administrator reviews the result and remaining work before publishing.

= Keep information usable after an attack =

Ozeki Resilience helps you resume publishing and serving users when an attack leaves the original site untrustworthy. Keep your backup and restore arrangements; this plugin provides a path to recovering supported information without bringing back the old environment as it stood.

Its design starts with independent originals: articles, images and other supported information remain assets separate from the system that created them. Prepare a fresh WordPress and install the necessary themes/plugins from trusted distributors. Recovery does not deploy or execute archived theme/plugin code; it restores supported information and relationships, applies only recognized settings and reports items not applied. It keeps the destination theme selection.

The aim is preparedness, not minimum storage or the fastest restoration. Independent originals and additional recovery points provide reserves for recovery. Storage, transfers and read-back time are part of maintaining that reserve.

Recovery does not install or initialize plugins. Complete their normal setup beforehand. For WP-Members, recovery keeps prepared runtime settings and schema versions, then applies supported member information, field definitions and access conditions. Missing preparation is shown before replacement; complete it and recheck.

TablePress table content and supported table options are restored while its prepared global settings remain unchanged. Recovery retains the selected theme, its prepared Additional CSS and other non-restored settings. Prepared widget configurations remain available; unverifiable placements are held for administrator review. See the recovery guide for supported references.

Preserved originals and presentation are separate. Markdown source remains unchanged. Normal-registration reconstruction passes working data to the prepared plugin's normal import/save functions; Markdown Documents escapes editor text and renders page content through its Markdown renderer. Recorded references may be rebound to new IDs or URLs in working copies without overwriting originals. The earlier individual/site recovery paths retain their own presentation filtering; they are not the normal-registration worker. Unsupported integrations are not reconstructed by this plugin.

Templates and block navigation use the configuration prepared on the destination, not archived custom layouts. Prepare a template that displays page content and check menu destinations after recovery. Embedded Markdown follows the referenced document's own viewing conditions.

= From originals and history to recovery =

Start with a trusted initial capture (Baseline). Enable protection for supported edits, then create Checkpoints from the saved resources and confirmed history. When needed, prepare a compatible destination and recover a selected point plus confirmed history. Checkpoints use what has been saved; untracked live changes may require a new trusted Baseline.

= Supported content =

Posts and Pages, supported local images and core comments are covered. Defined integrations support Ozeki Markdown Documents, Contact Form 7 / Flamingo, WP-Members core subscribers, TablePress core tables and ACF free basic fields on posts/pages. See the included README.md for exact coverage and tested versions.

ACF recovery uses the recorded free version (tested 6.8.10), database-defined groups and post/page location rules. PRO, reference/nested fields and PHP/Local JSON definitions are outside this integration. Create a new trusted Baseline when adding ACF or changing its version. Since rc.11, the plugin also records definition-only changes and deletions; check formal-history confirmation. These new records and recovery points require the updated recovery implementation. Submitted rc.10 still requires a new Baseline after definition-only changes.

Standard WordPress Posts and Pages need no additional plugin. For integration-specific content, install the compatible plugin separately before recovery. Markdown Documents is needed when Markdown content exists. Source text is limited to 5 MiB and supported image and attachment files to 32 MiB each.

For new Markdown setups, use Markdown Documents 0.1.3. Update the healthy source first, resolve pending saves before the update, and create a new trusted initial save. Prepare the recovery destination with the same recorded plugin version; changing only the destination does not update an older recovery point. Resilience does not install or initialize other plugins.

= File access and compatible recovery =

Page membership and file access are separate. Public supported images remain usable. Registered media with unresolved file conditions is retained without public placement, including after article editing, resaving and repeated recovery. Legacy files without recorded access conditions remain on hold. This does not reproduce unsupported private-download services.

New media originals and recovery points created by rc.15 require a compatible updated recovery reader; older versions reject them. Existing S3 originals and history remain unchanged and readable. Update recovery destinations too. After updating the source, record file access conditions and confirm formal history. See docs/install-update.md.

rc.17 records registered attachment originals, generated previews, attachment metadata and file-access conditions together during initial and daily preservation. New attachment records and recovery points require rc.17 or a compatible later reader; rc.16 rejects them. Update recovery destinations too, and do not resume saving or cleanup with an older version after using the new format. Existing S3 originals/history are not rewritten. Older recovery points remain readable; missing originals are reported as incomplete, not recreated by updating.

= Scope and responsibilities =

* Protection covers documented content and operations, not arbitrary plugins, all settings or external/CDN resources. Keep separate protection for resources outside this scope.
* After source loss, recovery uses confirmed history. A visible edit can still be pending, and body and related operations may confirm separately. Monitor the save status.
* Recovery replaces supported destination state and restores saved publication status. Prepare a compatible dedicated destination and control its public access.
* Recovery takes place on a separately prepared destination, not by repairing the compromised server. The administrator prepares trusted software and decides when to open the recovered site.

= Getting ready =

Prepare a versioned S3 bucket, a dedicated prefix with one writing site, appropriate permissions and standard AWS SDK credentials available to PHP. InnoDB, ZipArchive and writable paths are required. Libraries are bundled; no external Python/SSH runtime kit is needed. Optional integrations may require a higher PHP version.

Installation alone does not enable protection: create and confirm a trusted Baseline, then enable protection. Follow docs/user-guide.md for setup, pending saves, recovery and retention. Optional schedules need WP-Cron execution opportunities; cleanup deletes eligible versions only when explicitly enabled, while preview does not delete.

= External services and privacy =

This plugin connects to Amazon Web Services (AWS), primarily Amazon S3, using your configured account/bucket/region/prefix and the bundled AWS SDK. AWS may charge for storage and requests. Terms: https://aws.amazon.com/service-terms/ ; privacy: https://aws.amazon.com/privacy/ .

After storage settings and the terms confirmation are saved, checking storage reads bucket versioning and the dedicated prefix. The terms version, time and administrator ID are recorded locally. When you request capture, enable protection for supported edits, request recovery/preview/cleanup, or enable scheduled Checkpoints/cleanup, the plugin sends the corresponding requests to AWS. Saved resources can include article text, images, comments, form submissions, subscriber personal data, recognized settings, software names/versions and reconstruction metadata. Configure access and retention appropriately and inform your site's users. Cleanup can send deletion requests. Displaying configured storage/history can make read requests. Credential providers may contact AWS instance metadata or STS as required by your server's standard SDK configuration. No AWS keys are entered in this plugin's settings screen.

No analytics or telemetry is sent to the developer. AWS access and credentials are provided by your administrator. There is no separate developer-operated storage service.

= Documentation and source =

User guide, AWS policies, terms of use (docs/terms-of-use.md; Japanese: docs/terms-of-use-ja.md) and installation/update instructions are included in docs/.
Source and build tools: https://github.com/ozekihiroshi/ozeki-wordpress-resilience/tree/main/packages/markdown-m1
Support: https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues


= Before the first public release =

Saved-data compatibility between prerelease candidates is not guaranteed. Use the same supported version on the source and recovery sites, and create a new trusted Baseline on the healthy source when upgrading. Keep existing originals and history; upgrading does not rewrite them or reconstruct information that was never saved.

== Installation ==

1. Prepare a versioned S3 bucket, dedicated prefix and permissions using docs/aws-setup.md (Japanese: docs/aws-setup-ja.md). Provide standard SDK credentials to PHP.
2. Upload ozeki-resilience-0.3.3.zip using Plugins > Add New Plugin > Upload Plugin and activate. For an old prerelease in ozeki-wordpress-resilience/, deactivate that copy first; do not activate both. Preserve settings and pending records; see docs/install-update.md.
3. Open Tools > Resilience. Follow Preparation for protection, choose Protect this site, configure storage with protection and cleanup initially disabled, read the terms and select the confirmation checkbox. Save settings, then Check storage.
4. Pause editing, judge the source trustworthy, and create a complete initial snapshot (Baseline). Confirm success before enabling protection and saving settings with the terms confirmation.
5. Monitor confirmed history and pending saves. Follow docs/user-guide.md for Checkpoints, retention and recovery.

== Frequently Asked Questions ==

= Is this a full copy of my server or database? =
No. It reconstructs documented supported state from a trusted Baseline and confirmed saved history. Checkpoints do not discover untracked live changes. Read the scope and limits above before choosing it for your site.

= Does installation protect all site content automatically? =
No. Configure storage, create a trusted Baseline and enable protection. Only documented content/operations are covered.

= Is Markdown Documents always required? =
No. Native-only Baselines/recovery do not require it. If Markdown documents or originals exist, activate the compatible plugin before capture/recovery.

= Does recovery keep published posts private? =
No. Saved publication state is restored. Use a designated destination with access restrictions and decide separately when to expose it.

= Is a second server always running? =
No. Prepare a compatible destination when recovery is needed. Python workers, SSH helpers and Docker are not product requirements.

== Changelog ==

= 0.3.3 =
* Keep supported TablePress, Markdown and CF7 embeds usable; preserve Markdown revision source and safe export filenames, declared CF7 Flamingo field mappings and ACF field instructions. Existing originals and history are not rewritten.
* Share the private workspace path boundary check; allow sibling directories without permitting WordPress-internal staging.
* Keep protection and initial-save readiness after successful settings migration. On failure, stop only Resilience preservation, retain interruption evidence across retries/reactivation, and guide explicit restart after a new trusted initial save.
* Keep prepared destination templates and navigation; check the referenced document's viewing conditions when displaying embedded Markdown.
* Avoid full media reconciliation for revision autosaves and editor lock updates; retain pending work and retry guidance when capture cannot complete.
* Display history without requiring article titles or statuses; preserve existing recorded values and guide file-access records to complete site recovery.
* Record file access conditions consistently in initial capture and daily history; preserve held originals across recovery, resaving and repeated recovery. New formats require the updated reader; old files with unknown conditions are not publicly placed.
* Separate WP-Members page restrictions from file restrictions; preserve supported content when unrelated plugins are installed. Normalize the English default locale during recovery.
* Guide initial storage setup and check recovery prerequisites, including language packs and required plugins, before changing destination data. Prepare missing items and recheck.
* Restore declared Flamingo receipt values for continued viewing, resaving and repeated recovery. Existing originals need no migration; receipts already re-saved empty require an earlier original containing their values.
* Supply safe TablePress runtime defaults without importing archived custom commands.
* Preserve Markdown reference origins across complete-site recovery and subsequent saves, including untouched documents. New context-dependent recovery points require the updated reader; older readers reject them. Existing originals remain readable and are not rewritten.
* Record standalone ACF definition changes and deletions in formal history; new recovery points require a compatible updated reader.
* Restore supported WP-Members field flags, choices and input definitions for continued use after recovery.
* Preserve mismatched ACF values in originals and report them as not applied, while recovering other valid content.
* Restore WP-Members version identifiers and page references; use the trusted installed plugin defaults for operational settings not imported from archives.
* Require a valid nonce for submitted Markdown originals; sanitize and validate recovery and schedule form inputs before use.
* Recovery destinations reject S3 writes and deletion; show recorded software requirements and practical retry guidance in Japanese and English.
* Validate recovery references before storage, sanitize nonces, and escape rendered URL attribute changes with the WordPress HTML API.
* Update AWS SDK; respect host file-modification restrictions during recovery; limit detailed notices to the plugin screen.
* Preparation distinguishes ACF free, PRO and unused ACF; guides creating an initial save for the current free version. ACF PRO fields are outside protection.
* Preserve and recover 15 basic ACF free field types on posts/pages, including values, definitions and field-key references.
* Preserve literal text types and hyphenated field names during ACF recovery.
* For ACF protection after updating, create a new trusted Baseline with the supported ACF free version active. See docs/acf-free.md.

= 0.3.2 =
* Setup readiness shows missing conditions and next actions; storage checks use read-only requests.
* Terms confirmation and a completed first capture guide starting protection.
* Japanese/English administration screens and updated setup/recovery guides.
* Existing settings and protection are retained when updating from 0.3.1.

= 0.3.1 =
* Initial WordPress.org submission candidate based on the current 0.3.1 implementation.
* Public name and installation directory changed to Ozeki Resilience / ozeki-resilience; stored settings and history keys retained.

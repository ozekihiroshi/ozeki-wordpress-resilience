=== Ozeki Resilience ===
Contributors: ozekihiroshi
Tags: backup, recovery, amazon s3
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.3.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Preserve supported information assets and operation records in S3, then rebuild through normal WordPress and plugin functions.

== Description ==

= Keep information and a way to rebuild =

A website holds accumulated knowledge, documents, images and records of people's work. An attack or failure can make its original environment unavailable or untrustworthy. Ozeki Resilience preserves supported information independently of that environment, with the relationships and instructions needed to make it usable again.

Prepare trusted WordPress, a theme and the required plugins separately. Reconstruction uses their normal registration, import, save and settings functions. It does not install or initialize third-party software, deploy archived executable code, or repair plugin internals to make an incomplete result appear correct.

The goal is to retain a path back to useful work, including when some resources remain incomplete. Resilience complements backups; it does not promise a full copy of the original server or database.

= Preservation and reconstruction =

The initial Baseline captures existing supported material and relationships. Subsequent supported operations record inputs, references, order and results. Preservation checks for missing reference information, supplements it through defined capture rules, and rechecks it. Material and operation records are preserved in the configured Amazon S3 storage.

Source registration success, storage confirmation and destination verification are distinct outcomes. Failed or unknown operations remain recorded as such; transferring their records does not make them successful. Later independent operations can still be confirmed. At reconstruction, normal registration returns new IDs and recorded relationships bind to those IDs. A successful registration call alone does not prove that the promised information matches.

Original Markdown remains unchanged. Normal import/save uses working data; recorded references can bind to new IDs or URLs without overwriting the original. Markdown Documents handles editor escaping and rendered presentation. An unknown shortcode alone is not a reason to delete original text. Unsupported plugin functionality is not thereby reconstructed or guaranteed.

= Preparation and partial results =

Use a separate private destination, including direct attachment, REST and alternative-host access. Prepare a deployment-owned working directory outside all web-served paths. Filesystem checks alone do not certify server privacy.

Before starting, establish isolation, operator authentication and core source-record integrity. Item-specific software/material problems are reported with next actions; independent targets can continue. After starting, retain individual failures and comparison findings while processing independent remaining work. If safe continuation is impossible, report the necessary interruption scope, reason and next action. Unknown registrations are not automatically repeated.

Registration and verification do not authorize publication. Review the actual content, editing, forms and relevant member/guest access privately, resolve remaining problems and decide separately when to publish. Originals and confirmed history remain available.

= Scope and requirements =

The normal-registration path handles defined materials and operations for WordPress posts, pages and media, Markdown Documents, TablePress, Contact Form 7, Flamingo, WP-Members and ACF. Inclusion does not cover every feature of a plugin. Unsupported plugins may coexist; their presence does not make independent supported resources ineligible. Do not assume that all operations handled by an earlier recovery path are covered by the current implementation.

Passwords are not reconstructed; use the destination's password-reset process. Prepare administrator access, compatible software, language packs and external service connections separately. No resource-selection screen is currently provided.

Prepare WordPress 6.4+, PHP 8.1+ with the higher requirements of your integrations, InnoDB, ZipArchive, adequate disk/upload limits, versioned S3 storage and standard AWS SDK credentials available to PHP. The tested Contact Form 7 6.2.3 requires PHP 8.3+.

Normal-registration reconstruction requires the separately deployed matching Python/PHP/WP-CLI worker on a prepared destination. The WordPress ZIP does not include the complete worker distribution. Docker and SSH are deployment choices, not substitutes for the worker. A destination need not be continuously running, but its preparation should be exercised before an emergency.

= Current availability and compatibility =

Use the construction worker that matches your installed plugin version.

Use Tools > Resilience to configure the source or recovery role. Pause editing, create and confirm the source initial save in Construction preservation, then explicitly start protection in Resilience. Activation or update alone does not start protection. No recording-mode switch or replacement-recovery entry exists.

An ordinary update preserves the current baseline and operation journal. If an unrecorded change requires a new starting point, inspect running/unknown work, pause protection and editing, and use Prepare a new initial save; retain earlier records. Confirm the new baseline and explicitly start protection. Never erase earlier findings to force a successful status. See docs/install-update.md.

Transfer format 3 requires the matching updated reader/worker. Supported earlier formats remain readable, but reading cannot invent missing material. Prerelease saved-data compatibility is not guaranteed. Do not resume writing with an older reader against new-format data.

= External services and privacy =

This plugin connects to Amazon Web Services (AWS), primarily S3, using the configured account, bucket, region and prefix and the bundled AWS SDK. AWS may charge for storage, requests and transfer. Terms: https://aws.amazon.com/service-terms/ ; privacy: https://aws.amazon.com/privacy/ .

After storage settings and terms confirmation are saved, Check storage reads connection and versioning information. Initial preservation and manual/automatic operation transfer write material and records and read them back. Reconstruction requests retrieve the confirmed source data. Status/storage operations can make read requests. Saved resources can include article text, images, form submissions, member personal data, supported settings, software versions and reconstruction metadata. Configure access appropriately and inform affected users. Terms version, confirmation time and administrator identity are recorded locally.

This implementation does not schedule Checkpoints/GFS or delete saved resources. Automatic operation transfer can make S3 write/read requests after normal changes; manual confirmation retries unconfirmed transfers. Optional retention days request S3 retention where configured; existing bucket retention remains applicable.

Credential providers may contact EC2 instance metadata or STS according to the server's standard SDK configuration. No AWS keys are entered in this plugin's settings. No analytics or telemetry is sent to the developer and there is no developer-operated storage service.

= Documentation =

Start with docs/user-guide.md (Japanese: docs/user-guide-ja.md). For updates use docs/install-update.md; for the external worker use docs/construction-operation-guide.md (Japanese: docs/construction-operation-guide-ja.md). See docs/README.md for navigation and docs/terms-of-use.md or docs/terms-of-use-ja.md for operational roles and license provisions.

Current online guides: https://github.com/ozekihiroshi/ozeki-wordpress-resilience/tree/main/packages/markdown-m1/docs
Source: https://github.com/ozekihiroshi/ozeki-wordpress-resilience/tree/main/packages/markdown-m1
Support: https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues

== Installation ==

1. Prepare S3 and separate source/recovery permissions using docs/aws-setup.md. Prepare a non-web private worker workspace and required software using docs/user-guide.md.
2. Upload the plugin ZIP and deploy its matching worker separately. For updates, use docs/install-update.md and retain the previous package and records.
3. In Tools > Resilience, select Protect this site, enter storage coordinates, leave protection off, confirm terms, save settings and check storage.
4. Pause editing. In Construction preservation, confirm the initial-site checkbox and create the initial preservation point. Review material/reference findings and storage confirmation; privately retain the complete confirmed-reference JSON.
5. In Resilience, explicitly start protection after initial-save confirmation and resume editing. Confirm a normal operation and its S3 transfer; see docs/save-resume.md.
6. For reconstruction, prepare a separate private destination, read-only source access, trusted software and the matching worker. Select Reconstruct another site; keep protection off. Record destination preparation, paste the confirmed-reference JSON and queue the job. Follow docs/construction-operation-guide.md.
7. Review registration, comparison and actual use privately. Publication is a separate administrator decision.

== Frequently Asked Questions ==

= Does installation alone protect my site? =
No. Prepare storage, create and confirm its initial save, explicitly start protection and verify ordinary operation transfer. Only supported operations are covered.

= Should I create another initial save after every update? =
No. Preserve the current baseline and journal on an ordinary update. Inspect interruptions and compatibility first. A new recording stream is an explicit operation that retains earlier records, not an update requirement.

= Does a partial result mean everything was lost? =
No. Independent registered resources remain available for private review. The result distinguishes completed work, differences, unresolved dependencies and unknown outcomes. Inspect them without counting missing work as complete.

= Does recovery publish the site? =
No. WordPress publication states and external exposure are different. Server access controls must cover the whole destination until an administrator reviews and decides to publish it.

= Do I need Python or an always-running second server? =
The matching Python/PHP/WP-CLI worker is required for normal-registration reconstruction. The destination need not run continuously. Docker and SSH are optional deployment methods.

= Can I use unsupported plugins? =
Yes, but their own data and behaviour are not automatically covered. Their presence alone does not prevent independent supported reconstruction. Unknown text is not a reason to silently remove original content.

== Changelog ==

= 0.3.12 =
* Reduce the download and installation size by excluding unused AWS SDK services. Preservation, reconstruction and the reconstruction worker are unchanged.

= 0.3.11 =
* Confirm recorded materials after normal saves and preserve the observed order of overlapping updates. Use the matching reconstruction worker.

= 0.3.10 =
* Validate recorded REST controls using the registered endpoint schema and preserve normal registration inputs.

= 0.3.9 =
* Administrative capture identifies each supported operation once and validates its registration fields before recording it.

= 0.3.8 =
* Validate fixed controls, metabox nonces, TablePress IDs and reconstruction references at their input boundaries.
* Select supported request fields before unslashing and validate ACF field keys before lookup.
* Preserve original text and structured material without generic text normalization; retain recording failures without blocking later independent operations.

= 0.3.7 =
* Use one baseline-and-recorded-operations reconstruction path with explicit protection start and a separately prepared private worker.
* Evaluate historical references from recorded state, without mixing in current live values.
* Preserve active protection when settings validation, S3 connection checks or settings writes fail.
* Tighten URL and fixed administrative input boundaries without altering original text or structured material.
* Align English/Japanese setup, privacy, interruption and worker guidance.

= 0.3.6 =
* Record supported administrative inputs after standard nonce and capability checks, and REST inputs after permission checks.
* Limit captured request fields while retaining original text and structured content.
* Validate import filenames and reconstruction commit references; retain existing author registration state under a plugin-specific option prefix.

= 0.3.5 =
* Retain unresolved operation records without preventing later independent saves from being confirmed.
* Continue independent reconstruction targets after individual failures; retain item results and required preparation checks.
* Retain transfer attempt reasons after success and prevent late notices from downgrading confirmed status.
* Align bundled documentation with the normal-registration workflow; no executable files changed in the documentation-corrected package.

Earlier version-specific verification and release records remain in the repository's docs/releases directory. They are not additional installation steps.

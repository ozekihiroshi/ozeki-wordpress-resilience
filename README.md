# Ozeki Resilience

Keep your information assets—and a way to rebuild—even when the original system is lost.

English | [日本語](RAADME-jp.md)

<a id="keep-a-path-to-recovery-after-an-attack"></a>

## Why Resilience exists

A website holds accumulated knowledge, documents, images and records of people's work. Attacks and failures can make the original system unavailable or untrustworthy. As software and services change, information tied to one environment can also become difficult to use again.

Ozeki Resilience preserves supported information independently of the system that created it, together with the relationships and instructions needed to reconstruct it. On a separately prepared, trusted WordPress installation, it uses WordPress and supported plugins' normal registration and settings functions to make that information usable again.

The goal is to keep a path back to useful work. Recovering important resources remains valuable when some information cannot be reconstructed. An administrator can repair remaining problems while building on what is available. Resilience complements backups; it does not promise an exact copy of the original operating environment.

## Design principles

- **Preserve originals independently.** Reconstruction does not rewrite or delete preserved originals and confirmed history. Original Markdown and presentation data remain distinct.
- **Rebuild through normal construction functions.** Use the registration, import, save and settings functions of separately prepared software. Do not repair plugin internals after registration to make a result appear correct.
- **Record what reconstruction needs at the source.** Preserve supported inputs, references, operation order and results. Check for missing information during preservation and supplement it through defined capture rules; do not invent it at the destination.
- **Keep a path forward after individual failures.** Report failed, uncertain or unmatched items and continue independent work where safe. Retain findings even after later success.
- **Separate reconstruction from publication.** Reconstruct privately. An administrator reviews and repairs the result before deciding to make it public.

These principles guide implementation. They do not mean that arbitrary plugins or every possible operation are supported.

## How it works

1. **Capture the starting point.** The initial Baseline preserves supported information already present, including material and relationships needed to register existing resources again.
2. **Record ordinary changes.** Preserve supported material, inputs, references and results in S3. Check, supplement missing reference information through defined rules, and recheck. Distinguish failed or unknown operations from successfully completed operations: uploading a record is not proof of success.
3. **Reconstruct through normal registration.** Use the Baseline and confirmed operation records to follow the recorded construction and changes. Bind references to the new IDs returned by registration. Original IDs identify relationships; they need not be reproduced.
4. **Compare and report.** Compare the information promised for each supported resource with the registered result. Report completed work, differences, unfinished dependencies and next actions. A successful function return alone is not sufficient.
5. **Review, repair and resume service.** Inspect and use the reconstructed site privately. Resolve remaining items, or retry using retained originals and the documented resumption procedure. Publish only after review.

Initial capture and subsequent operation recording serve different purposes. Reconstruction does not install or initialize third-party plugins or deploy archived executable code.

<a id="supported-content-and-plugins"></a>
<a id="what-remains-and-what-you-can-recover"></a>
<a id="what-the-product-checks"></a>

## Scope and preparation

The normal-registration path handles supported materials and operations for WordPress posts, pages and media, Markdown Documents, TablePress, Contact Form 7, Flamingo, WP-Members and ACF. Each integration has a defined recording and registration contract; this does not cover every feature of those plugins. Unsupported plugins' presence does not make all other information unsupported. Missing references and unsupported operations are reported rather than guessed.

Passwords are not reconstructed. Use the destination's password-reset process. Prepare WordPress, the theme, required plugins and compatible versions separately. Do not assume every operation handled by an earlier recovery path is covered by the current recording mode.

Prepare a private destination, operator access, S3 access and a deployment-owned working directory outside every web-served path. The current reconstruction path requires the **matching external worker** as well as the WordPress plugin. Installing the ZIP alone does not complete server preparation.

Check conditions before starting. Missing software and item-specific conflicts are reported with preparation steps. If destination isolation, operator authentication or core source-record integrity cannot be established, correct those conditions before starting.

After starting, an individual failure does not cancel independent remaining registrations. Dependent items may remain unfinished when their referenced resource could not be registered. If safe continuation is impossible, restrict interruption to the necessary scope and report the reason, affected work and next action. For process interruption or an unknown registration outcome, follow the documented resumption procedure rather than repeating registration blindly.

Keep the whole destination private, including attachments, until review is complete. Restoring publication status inside WordPress is not authorization to expose the site externally.

## Get started

**0.3.6 is the current review candidate. Upload acceptance is not yet confirmed; publication has not been approved.**

The input-boundary corrections passed focused checks, normal authenticated HTTP operations and isolated installation/update checks. WordPress.org returned HTTP 502 followed by a previous-upload-processing message; the review reply is held until acceptance is confirmed. [Checks and submission status](docs/releases/wordpress-org-036.md). Earlier submitted packages remain preserved.

1. Obtain the [candidate plugin ZIP and matching worker](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.6), not GitHub's source archive.
2. Follow the [setup and recovery guide](packages/markdown-m1/docs/user-guide.md) and [AWS preparation](packages/markdown-m1/docs/aws-setup.md).
3. Configure preservation, create an initial Baseline and confirm protection. Activation alone does not protect a site.
4. Check recorded operations and results during ordinary use. Prepare and exercise reconstruction before you need it in an emergency.

Use matching supported plugin/worker versions. Transfer format 3 requires the updated reader/worker. Saved-data compatibility between prerelease candidates is not guaranteed. Existing originals and histories are not rewritten.

## Documentation and support

- [Setup and recovery](packages/markdown-m1/docs/user-guide.md)
- [AWS preparation](packages/markdown-m1/docs/aws-setup.md)
- [Terms of use](packages/markdown-m1/docs/terms-of-use.md)
- [Submission and verification scope](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/docs/releases/wordpress-org-035.md)
- [Questions and bug reports](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues)

Describe the operation, expected result, actual result and versions. Issues are public; omit credentials and private content.

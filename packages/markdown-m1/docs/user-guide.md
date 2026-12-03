# Setup, preservation and reconstruction

[日本語](user-guide-ja.md) · [Principles](../README.md) · [Worker guide](construction-operation-guide.md)

This guide describes the single normal-registration implementation in the development candidate. It is not an announcement of WordPress.org approval. Use the plugin ZIP and matching worker from the same candidate record; older submitted packages do not contain this implementation.

The workflow is **prepare → initial save → explicitly start protection → record and confirm ordinary changes → reconstruct privately → review and repair → decide on publication**. There is no recording-mode switch or parallel replacement-recovery path.

## 1. Prepare

Prepare WordPress 6.4+, PHP 8.1+ and the requirements of the supported plugins you will use. Prepare those plugins and the theme through their normal setup. Resilience does not install or initialize them. Unsupported plugins may coexist; not all their operations are captured.

Follow [AWS setup](aws-setup.md): a versioned bucket, dedicated site prefix, region, optional owner account ID, source write/read credentials and separate destination read-only credentials. Keep one writer per prefix. Credentials belong in the server's AWS SDK credential environment, not the plugin form. Existing bucket retention still applies; optional S3 retention days do not schedule deletion.

Prepare a separate private destination and matching external worker (Python 3, PHP, WP-CLI). Protect pages, REST, attachments and alternate hostnames at the server/network boundary. Contain outgoing mail and integrations. Do not reconstruct on a publicly accessible site. Prepare worker storage outside every served root and alias, owned by the worker user with mode 0700. See [private workspace](construction-operation-guide.md#private-workspace). Reconstruction does not automatically publish the site.

## 2. Install and configure

1. Upload the plugin ZIP in **Plugins → Add New Plugin → Upload Plugin**. Use [update instructions](install-update.md) for replacement. Deploy the matching worker separately; it is not a WordPress plugin.
2. Open **Tools → Resilience**, select **Protect this site**, enter bucket/region/prefix (ending in `/`) and optional owner ID. Leave **Start protection after the initial save is confirmed** off. Confirm the terms and save settings.
3. Click **Check storage (read-only)**. This confirms storage preparation, not preservation of all content.

## 3. Create the initial save and start protection

1. Pause editing from the start of the initial save until protection is explicitly started.
2. Open **Tools → Construction preservation**, confirm the initial-site/editing-pause checkbox, and choose **Create initial preservation point**.
3. Check storage confirmation, material findings and reference additions/recheck. Retain the complete confirmed-reference JSON privately with storage coordinates and software versions. Do not edit the JSON.
4. Return to **Resilience**, check **Start protection after the initial save is confirmed**, accept the terms and save. Confirm protection is active before resuming edits.

Activation alone does not start protection. The initial save preserves existing supported material; later confirmed records describe normal operations. Existing originals/history are not converted or overwritten. A normal update does not require another initial save.


A failed connection check or settings write leaves existing protection in place. Re-saving settings checks the candidate before committing it; it does not temporarily turn protection off. Only an explicit successful save with protection unchecked pauses protection. Check the displayed status after saving.

If the screen reports inconsistent protection settings, pause editing, explicitly save protection as off, and inspect the initial-save and interruption records before restarting. This does not erase records or disable normal WordPress editing.

## 4. Confirm ordinary preservation

Use normal WordPress/plugin editing, import and save functions. In **Construction preservation**, check recorded operation outcomes, transfer status and content/reference findings. Automatic operation transfer uses WordPress scheduling; site traffic and execution conditions can delay it. **Confirm pending records in storage** performs an explicit transfer. A successful WordPress save is not itself S3 confirmation.

Keep failed, uncertain and incomplete records. Independent later operations can proceed without clearing them. Use [transfer guidance](save-resume.md). Preserve the complete latest confirmed-reference JSON outside the source site.

## 5. Pausing, gaps and a new recording stream

This implementation has no Checkpoint/GFS schedule or automatic resource deletion. Do not expect arbitrary filesystem or unsupported plugin changes to be recorded.

If protection was paused and content changed, inspect the interruption. Do not erase markers or journals. To capture a new starting point, pause editing and protection, inspect running/unknown operations, then use **Prepare a new initial save; retain earlier records** in Construction preservation. This selects a new recording stream and retains the previous stream. Create and confirm its initial save, then explicitly start protection. Do not use this as an automatic response to every warning.

Use the matching reader/worker. Transfer format 3 and the current material relationships require a compatible reader. Supported older materials remain readable, but compatibility across all prerelease formats is not promised. Updating cannot restore material that was never recorded.

<a id="6-recover-onto-a-separate-wordpress"></a>

## 6. Reconstruct on a private destination

1. Prepare the separate destination software, compatible versions, language packs and administrator login. Resolve sample-content conflicts through normal administration. Keep the entire site private.
2. Install the matching plugin and worker. In **Resilience**, select **Reconstruct another site**, enter source storage coordinates and use read-only source access. Confirm terms and check storage. Protection stays off; do not create a source initial save here.
3. In **Construction preservation → Destination preparation**, attest the five displayed conditions and record confirmation within 24 hours before starting. These are administrator confirmations, not automatic firewall/IAM proof.
4. Paste the complete confirmed-reference JSON and queue reconstruction. Follow [worker execution instructions](construction-operation-guide.md#run-the-worker) using the same destination administrator for queueing and worker authentication. Queueing does not launch a shell.
5. Review preparation notices and individual outcomes. Missing software/item dependencies can leave affected resources unfinished while independent work continues. Unconfirmed isolation, authentication or unusable core records require preparation before starting. A resource-selection screen is not implemented.

## 7. Review results and resume service

Counts represent operations, not documents. Distinguish registered, matched, mismatched, unfinished and unknown outcomes. Use recovered resources privately while reviewing incomplete items. Check text, originals, images, links, tables, forms, field values, editing/resaving, and member/guest access. Passwords are not restored; use normal password reset.

Only the administrator decides whether the reviewed site can be published; registration success does not remove access restrictions. For interruption, retain evidence and follow [resume instructions](construction-operation-guide.md#interruption-and-retry). Do not repeat uncertain registrations or invent ID mappings.

To preserve the reconstructed site, finish the recovery job and prepare separate writable source storage. Keep original storage read-only. Select the source role, create its initial save and explicitly start protection. Do not use two writers for the original prefix.

For support, provide versions, operation identifiers and redacted findings through [GitHub Issues](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues). Do not disclose credentials or private evidence. See [terms](terms-of-use.md).

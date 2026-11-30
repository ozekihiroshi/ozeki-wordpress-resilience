# Setup, preservation and reconstruction — 0.3.5

[日本語](user-guide-ja.md) · [Purpose and principles](../README.md) · [Worker and recovery operations](construction-operation-guide.md)

This guide describes the current normal-registration path. Version 0.3.5 is submitted to WordPress.org and awaiting review, not approved for publication. Use the [submitted plugin ZIP and matching worker](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/wporg-0.3.5). GitHub source archives are not installation packages.

The workflow is **prepare → select recording mode → capture initial material → record and confirm changes → reconstruct privately → inspect and repair → decide on publication**. The original system is not copied wholesale. Preserved material and recorded relationships are registered through WordPress and supported plugins' normal functions.

## 1. Prepare the source and destination roles

| Role | Preparation |
| --- | --- |
| WordPress administrator | Supported content/plugins; administrator access; an editing pause for the initial capture |
| AWS administrator | Versioned bucket, dedicated site prefix, bucket region and owner's 12-digit account ID; source write/read permissions and separate destination read-only permissions |
| Server administrator | WordPress 6.4+, PHP 8.1+ with integration-specific requirements, InnoDB, ZipArchive, sufficient upload/disk limits and AWS credentials available to web PHP; a non-web private workspace |
| Reconstruction operator | Separate private WordPress, trusted theme/plugins and compatible recorded versions, Python 3, PHP, WP-CLI and the matching external worker |

The tested Contact Form 7 6.2.3 requires PHP 8.3+. Check the requirements of every integration you will use. Resilience does not install or initialize third-party software. Unsupported plugins may coexist, but their own operations are not automatically covered.

Follow [AWS preparation](aws-setup.md). Keep one writing site per prefix. Do not attach the recovery policy's explicit write/delete denies to the source role. Provide credentials through the AWS SDK's supported environment; there is no access-key input field in the plugin.

The server administrator prepares `/var/lib/ozeki-resilience/work/`, owned by the process user with mode 0700, outside every web-served root and alias. Set `OWR_PRIVATE_WORK_ROOT` in the PHP/worker deployment environment for another absolute path. This is server preparation, not a required edit to wp-config.php. See [private workspace and worker setup](construction-operation-guide.md#private-workspace).

## 2. Install and configure storage

1. In **Plugins → Add New Plugin → Upload Plugin**, install the plugin ZIP; for an existing installation use WordPress's replace/update operation. Retain the previous ZIP. Deploy the matching worker separately; do not upload the worker archive as a plugin.
2. Open **Tools → Resilience**. Select **Protect this site** and enter the values below.
3. Leave **Protect supported operations**, GFS schedules and automatic cleanup off during preparation. Read and confirm the terms, then **Save settings**.
4. Click **Check storage**. This reads connection/versioning information; it does not establish that all content has been saved. Initial preservation checks storage and read-back.

| Field | Example / meaning |
| --- | --- |
| bucket | Bucket name without s3:// |
| region | Bucket's region, such as ap-northeast-1 |
| prefix | Dedicated site prefix, such as sites/my-site/ |
| owner | Bucket owner's 12-digit AWS account ID |

Some preparation messages still use earlier labels such as Create complete initial snapshot or Site-wide recovery. In the selected recording mode, use **Construction preservation** and the buttons in this guide; do not switch back to the replacement path to follow an old label.

Existing settings are retained on update. Inspect them rather than replacing them with examples. Keep deletion off; an S3 Lifecycle expiry rule is not a substitute for product-aware retention.

## 3. Select the recording mode and create the initial save

1. Pause editing and verify that the source content is suitable to preserve.
2. Open **Tools → Resilience recording mode**, select **Enable new recording**, and click **Save mode**. No isolated-mode constants or configuration-file edits are required.
3. Open **Tools → Construction preservation** (the heading is localized). Confirm **I trust this initial site and have paused editing**, then click **Create initial preservation point**.
4. Check **Confirmed in storage**, the material assessment, and **Save-time reference check / additions / recheck**. Review remaining missing information. Copy the complete **Confirmed reference** JSON and keep it privately outside the source site, together with the storage coordinates and software versions. Do not edit the reference.
5. Return to **Tools → Resilience**, enable **Protect supported operations**, confirm the terms and save settings. Keep schedules and cleanup off. Resume normal editing and complete step 4 below.

Initial capture preserves existing supported material; subsequent records describe operations. The current path does not convert earlier recovery histories into operation records. It does not replace an already created construction initial save: if one exists, use its status and recorded changes, not repeated initial creation or manual deletion of state.

Upgrading or activating alone does not enable the recording mode. If it is already selected with an initial save, do not toggle it as a reset. Disabling recording after the initial save records an interruption; re-enabling does not erase it.

## 4. Confirm ordinary preservation

Use a normal supported operation—for example, publish a non-sensitive page, then edit its text and add a supported image. Check both the WordPress result and **Construction preservation**.

- The operation's input/result is recorded locally.
- Transfer reaches **Confirmed in storage**. If still pending, use **Confirm pending records in storage** after checking any current transfer attempt. Automatic transfer is scheduled through WordPress; it is not a guaranteed immediate timer.
- Review material classification, remaining reference issues and **References acquired during preservation**. Captured references include their acquisition method.
- Retain the updated complete confirmed-reference JSON for the reconstruction point you intend to use.

S3 confirmation, successful source registration and reconstructability are different results. An unknown or rejected source operation is not converted into successful registration merely because its record was transferred. Earlier unresolved records and notifications remain visible; they do not by themselves block later independent normal operations.

Use this screen's current transfer state and individual outcomes, not the old **Confirmed formal history / Individual recovery** screen or a requirement that all historical notices disappear. A later successful transfer retains earlier failure reasons. For your site's integrations, check representative changes and actual reconstruction; a successful text-only save does not establish every integration's coverage.

## 5. Schedules, changes and compatibility

The current recording mode bypasses the earlier scheduled Checkpoint/cleanup path. Keep GFS and automatic deletion off; they are not the mechanism that transfers these operation records. Use automatic operation transfer or **Confirm pending records in storage**.

Do not assume filesystem edits, arbitrary plugin operations or all older adapters are tracked. Review supported operation contracts before changing software or untracked settings. Do not repeatedly create an initial save or erase a journal to hide a gap; retain the findings and request guidance for an unsupported transition.

Use matching plugin/worker versions. Transfer format 3 requires the updated reader/worker; formats 1 and 2 are readable where supported. Prerelease compatibility is not guaranteed. Existing originals and histories are not rewritten. Reading an earlier format does not create material that was never captured.

<a id="6-recover-onto-a-separate-wordpress"></a>

## 6. Reconstruct on a private destination

1. Prepare a separate dedicated WordPress with trusted software, compatible versions, required language packs and a working administrator account. Keep the entire destination private, including REST, attachments and alternative hostnames. Complete normal plugin setup. Resolve unwanted sample-content conflicts before starting; do not use an unrelated live site.
2. Install the matching plugin and worker. Enable the recording mode through **Resilience recording mode**. In **Resilience**, select **Recover another site**, enter the source storage coordinates, accept the terms and check storage. Use [read-only recovery permissions](aws-examples/recovery-read-only.json), adapted to your bucket/prefix. Protection, schedules and deletion remain off. Do not create an initial save on this destination.
3. In **Construction preservation → Destination preparation**, confirm the five preparation items and click **Record preparation confirmation**. Reconfirm after changes and within 24 hours before starting. These are administrator attestations, not automatic firewall/IAM proof.
4. Paste the complete saved JSON into **Confirmed commit reference**, then **Queue reconstruction**. Inspect preparation notices and any **Not started** conditions. The reference selects the preserved initial material and operation range; do not use the old Checkpoint/history-number replacement workflow.
5. Have the operator run the matching worker using the [execution instructions](construction-operation-guide.md#run-the-worker). Queueing does not launch a shell or perform registration by itself. Use the same destination administrator for queueing and worker authentication.
6. Inspect the operation results and use the reconstructed site privately. Continue with step 7.

Missing plugins, version differences and item-specific conflicts are preparation notices; independent resources can continue. Unconfirmed isolation, authentication or core record integrity must be resolved before starting. A resource-selection screen is not yet implemented; do not interpret an absent plugin as a recorded administrator selection.

## 7. Review results and resume service

Distinguish registered, matched, mismatch, unfinished and unknown outcomes. Counts are operations, not documents. A partial result can contain useful recovered resources. Inspect the listed targets and next actions; do not label missing work complete.

Check representative text, Markdown originals/rendering, images, links, tables, forms and field values. Test administrator editing and saving, and member/guest viewing where relevant. Passwords are not reconstructed; use the destination's password-reset process. Check mail and external integrations before enabling delivery.

Keep public access restricted while reviewing. Registration and comparison completion do not remove access controls or authorize publication. Decide separately when the available site is ready to serve users.

If work is interrupted or an outcome is unknown, use [interruption and retry instructions](construction-operation-guide.md#interruption-and-retry). Do not clear claims, invent IDs, or overwrite original material to force success.

To preserve the rebuilt site as a new source, finish the recovery job and use a separate writable storage prefix/identity. Keep the original source storage read-only. Then configure the source role, create its initial preservation point, explicitly enable protection and confirm a normal save. Do not run two writers against the original prefix.

<a id="troubleshooting"></a>

## Troubleshooting

| Situation | Next action |
| --- | --- |
| Upload or storage check fails | Check upload limits, PHP AWS credentials, bucket/prefix/region and IAM; do not expose credentials in a report |
| Transfer is running or competing | Let the active attempt finish; inspect attempt state and reason rather than repeatedly clicking |
| Transfer failed | Correct the reported cause and confirm pending records again; earlier reasons remain recorded |
| Recording gap / unknown outcome | Retain the record and inspect the actual operation; later transfer success does not fill an unrecorded change |
| Material/reference is incomplete | Review target and capture method; preserve the original and report missing capture support, not a rewritten body |
| Registration partly completes | Use independent recovered resources privately; resolve unfinished dependencies or prepare the destination again |
| Worker loses contact | Check the host process first; follow documented resume, never assume a stale heartbeat means the process is dead |

For support, provide versions, operation, reference identifiers and redacted error/result details through [GitHub Issues](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/issues). Do not publish passwords, tokens, private material or raw worker evidence. See [terms](terms-of-use.md) and [candidate verification limits](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/blob/main/docs/releases/wordpress-org-035.md).

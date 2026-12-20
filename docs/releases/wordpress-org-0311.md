# Ozeki Resilience 0.3.11 | First public release

WordPress.org approved the hosting request on December 19, 2026 (JST), completing review P0TDX394541HGN. The [directory page](https://wordpress.org/plugins/ozeki-resilience/) and [GitHub release v0.3.11](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/tag/v0.3.11) went live on December 20.

## Public downloads and verification

- [Installable plugin ZIP](https://downloads.wordpress.org/plugin/ozeki-resilience.0.3.11.zip) SHA-256 `fd4a712ff2940587743b5b6f6860b290c6415e25e7706789f4f5f4c751248751`
- [Reconstruction worker](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/download/v0.3.11/ozeki-resilience-worker-0.3.11.tar.gz) SHA-256 `9b37f4d2f23fc6e4848913032f2cd7dbf6abd961d8e0283e16bb46ca291bc482`
- Download [SHA256SUMS.txt](https://github.com/ozekihiroshi/ozeki-wordpress-resilience/releases/download/v0.3.11/SHA256SUMS.txt) alongside both files and run `sha256sum -c SHA256SUMS.txt`. Keep the original filenames. The [worker guide](../../packages/markdown-m1/docs/construction-operation-guide.md) covers deployment outside web-served directories.

[Trunk](https://plugins.svn.wordpress.org/ozeki-resilience/trunk/) committed at r3879732 despite a client timeout. We exported that revision and compared all 3,855 files before creating [tag 0.3.11](https://plugins.svn.wordpress.org/ozeki-resilience/tags/0.3.11/) by SVN copy at r3879758. WordPress.org repackaged the files, so the archive digest differs from the submission below. All paths and file contents matched. The versioned download matched the public ZIP used for installation byte for byte.

Isolated installation and activation passed on WordPress 7.1.5 with PHP 8.3.37 and WP_DEBUG. All 3,855 installed files matched. Core update requests warned because outbound access was disabled. The separate worker matched all 72 source files including LICENSE. All three GitHub assets were downloaded anonymously and verified.

[Next release investigation: AWS SDK packaging](../proposals/aws-sdk-packaging-20261220.md)

## Approved submission

The December 16 update and reply addressed capture of submitted text and ACF values. The recorder observes values prepared by the owning save process and checks the outcome for the same operation, object and field. See the [capture checks](../review/callers-cleanup-20261216.md) and [storage confirmation fix](../review/preservation-status-20261216.md).

- Source commit c2f55ac167c45e09c9ad3bff6db97a5b8d5826f2
- ozeki-resilience-0.3.11.zip (8,333,106 bytes) SHA-256 `7f20c892ee7e705017e3fba8b61b1656afcda55c9413ff689e381c06919e731d`
- Separate ozeki-resilience-worker-0.3.11.tar.gz SHA-256 `9b37f4d2f23fc6e4848913032f2cd7dbf6abd961d8e0283e16bb46ca291bc482`

On December 20 the ZIP retrieved through the approval email’s Playground blueprint matched the submitted ZIP by SHA-256. The worker is deployed separately and is outside the WordPress.org submission.

Plugin Check 2.2.0 reported no errors or warnings. Checks included clean activation with WP_DEBUG on WordPress 7.2 and an upgrade from 0.3.10. The final WordPress 7.1.4 test with real S3 confirmed 20 operations and verified all 24 reconstruction items including baseline material. The status screen showed confirmation with no pending operations. Member access and administrator edits and resaves passed.

## Earlier test package only

The following hashes identify a superseded build of the same version. Use the approved submission above for publication.

### 0.3.11 candidate verification — 2026-12-16

Base fd2f6aa. Plugin Check 2.2.0 reported WordPress.Security.EscapeOutput.ExceptionNotEscaped at ConstructionCapture.php line 74 despite exit code zero. Removing the dynamic slot from the exception message leaves the write comparison and failure handling intact.

On dm with WordPress 7.2, PHP 8.3 and debugging enabled, the revised ZIP passed fresh activation and Plugin Check ("No errors found"). The first upgrade fixture passed a symlink. Repeating with the actual 0.3.10 ZIP confirmed the update preserved synthetic settings (protection off) and the active plugin list including ACF, Markdown Documents, TablePress, CF7, Flamingo and WP-Members. The run took 80.242 seconds. Core update checks warned about unreachable WordPress.org in isolation. Live S3 and reconstruction were outside this check.

### Earlier SHA-256

- ZIP — d4d7711231e7cb8c8c49b8efcae9e6777c89c0e81efb49f30b8f042e741db42e
- Worker tar.gz — 725599c55f27b4cc1c6c90765385010dc8a0f17aa697bd8cf69e06e619f21bde

Verification scope includes 78 non-vendor ZIP files and 71 worker files against Git, with vendor compared against the verified 0.3.10 ZIP under unchanged Composer definitions.

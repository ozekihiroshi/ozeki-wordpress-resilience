# 0.3.11 candidate verification — 2026-12-16

Base fd2f6aa. Plugin Check 2.2.0 reported WordPress.Security.EscapeOutput.ExceptionNotEscaped at ConstructionCapture.php line 74 despite exit code zero. Removing the dynamic slot from the exception message leaves the write comparison and failure handling intact.

On dm with WordPress 7.2, PHP 8.3 and debugging enabled, the revised ZIP passed fresh activation and Plugin Check ("No errors found"). The first upgrade fixture passed a symlink. Repeating with the actual 0.3.10 ZIP confirmed the update preserved synthetic settings (protection off) and the active plugin list including ACF, Markdown Documents, TablePress, CF7, Flamingo and WP-Members. The run took 80.242 seconds. Core update checks warned about unreachable WordPress.org in isolation. Live S3 and reconstruction were outside this check.

## SHA-256

- ZIP — d4d7711231e7cb8c8c49b8efcae9e6777c89c0e81efb49f30b8f042e741db42e
- Worker tar.gz — 725599c55f27b4cc1c6c90765385010dc8a0f17aa697bd8cf69e06e619f21bde

Verification scope includes 78 non-vendor ZIP files and 71 worker files against Git, with vendor compared against the verified 0.3.10 ZIP under unchanged Composer definitions.

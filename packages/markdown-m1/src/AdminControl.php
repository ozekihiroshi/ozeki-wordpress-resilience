<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Fixed administrative controls only; never document or structured material. */
final class AdminControl {
    /** Call only after the action's capability and nonce checks. Reject normalization. */
    public static function read(string $key, ?string $default=null): ?string {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shared control reader; both admin actions verify capability and their own nonce before calling it.
        if(!array_key_exists($key,$_POST))return $default;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Caller verifies its action nonce. Compare unslashed input with the standard sanitizer below; reject changes instead of converting malformed controls into valid actions.
        $raw=wp_unslash($_POST[$key]);
        if(!is_string($raw))return null;
        $clean=sanitize_text_field($raw);
        return $clean===$raw?$clean:null;
    }
}

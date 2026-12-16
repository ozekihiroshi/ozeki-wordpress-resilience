<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Fixed administrative controls only; never document or structured material. */
final class AdminControl {
    /** Bounded reference envelope only, never original document/structured content. */
    public static function commitReference(string $raw): array {
        if(strlen($raw)>4096)throw new \RuntimeException('Commit reference exceeds limit');
        $clean=sanitize_text_field($raw);
        // Formatting whitespace is allowed. Any other normalization is rejected.
        // Reference values themselves cannot contain whitespace (validated below).
        if(preg_replace('/[\r\n\t ]+/',' ',trim($raw))!==$clean)throw new \RuntimeException('Invalid commit reference input');
        $ref=ConstructionTransfer::reference(json_decode($clean,true,8,JSON_THROW_ON_ERROR));
        foreach($ref as $value)if(sanitize_text_field($value)!==$value)throw new \RuntimeException('Invalid commit reference value');
        return $ref;
    }
    /** Call only after the action's capability and nonce checks. Reject normalization. */
    public static function read(string $key, ?string $default=null): ?string {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Shared control reader; both admin actions verify capability and their own nonce before calling it.
        if(!array_key_exists($key,$_POST))return $default;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Caller verifies its action nonce. Compare unslashed input with the standard sanitizer below; reject changes instead of converting malformed controls into valid actions.
        $raw=wp_unslash($_POST[$key]);
        // WordPress handlers can replace numeric request IDs with integers.
        if(is_int($raw) && in_array($key,['post_ID','user_ID','user_id','checkuser_id'],true))return (string)$raw;
        if(!is_string($raw))return null;
        $clean=sanitize_text_field($raw);
        return $clean===$raw?$clean:null;
    }

    /** Read a single TablePress control after the owner nonce check. Never read table data here. */
    public static function tableControl(string $group,string $key): string {
        if (!(($group==='tablepress' && $key==='id') ||
            ($group==='import' && in_array($key,['source','type','format','table_id'],true)))) {
            throw new \RuntimeException('Unknown table control');
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called only after owner authorization.
        if (!isset($_POST[$group][$key]) || !is_string($_POST[$group][$key])) throw new \RuntimeException('Invalid table control type');
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare before and after sanitizing to reject transformed identifiers.
        $raw=wp_unslash($_POST[$group][$key]);
        $clean=sanitize_text_field($raw);
        if ($raw!==$clean) throw new \RuntimeException('Invalid table control');
        return $clean;
    }
}

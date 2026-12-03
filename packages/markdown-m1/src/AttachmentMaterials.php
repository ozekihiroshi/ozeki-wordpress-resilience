<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** One registered information attachment, its derivatives and placement conditions. */
final class AttachmentMaterials {
    public const SCHEMA='owr-attachment-bundle-1';
    public const ORIGINAL_FORMAT='owr-original-attachment-bundle-1';
    public const SNAPSHOT_FORMAT='owr-separated-assets-attachment-bundle-1';
    public const INDEX_FORMAT='owr-snapshot-attachment-bundle-1';
    public const PENDING='ozeki_resilience_attachment_pending';
    public const ERRORS='ozeki_resilience_attachment_errors';
    public const DELETED='ozeki_resilience_deleted_media';
    private array $deleting=[];
    public static function deletedPaths(): array {return (array)get_option(self::DELETED,[]);}


    private static bool $running=false;



    public static function assertComplete(array $data,array $files): void {
        $paths=FileScope::paths($data,true);$rules=MediaMaterials::validate($data['media_access']??[]);
        foreach($paths+$rules as $path=>$_){
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic data; attachment notices and recovery admin renderers escape it at output.
            if(!array_key_exists($path,$files))throw new \RuntimeException('Attachment original or derivative missing: '.$path);
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal diagnostic data; attachment notices and recovery admin renderers escape it at output.
            if(!isset($rules[$path]))throw new \RuntimeException('Attachment viewing condition missing: '.$path);
        }
    }
    public static function missing(array $data,array $files): array {
        return array_keys(array_diff_key(FileScope::paths($data,true)+($data['media_access']??[]),$files));
    }


    /** Reconcile access-only changes and newly recognised registered media too. */





}

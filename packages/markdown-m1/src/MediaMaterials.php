<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/FileScope.php';

/** File placement permission is independent of the parent page's viewing rules. */
final class MediaMaterials {
    public const SNAPSHOT_FORMAT='owr-separated-assets-media-access-1';
    public const ORIGINAL_FORMAT='owr-md-original-media-access-1';
    public const SCHEMA='owr-media-access-1';
    public const OPTION='ozeki_resilience_media_hold';
    public const PENDING='ozeki_resilience_media_capture_pending';
    private bool $dirty=false;
    public static function scope(array $config): string {
        return hash('sha256',serialize(array_intersect_key($config,array_flip(['bucket','prefix','region','owner']))));
    }

    public static function validate(array $rules): array {
        foreach($rules as $path=>$rule){
            if(!is_string($path)||!BaselineMaterials::isInformationFile($path)||!is_array($rule)||array_keys($rule)!==['state']||!in_array($rule['state'],['public','held','unknown'],true))throw new \RuntimeException('Invalid media access contract.');
        }
        ksort($rules);return $rules;
    }
    public static function effective(array $rules,array $files): array {
        $rules=self::validate($rules);
        foreach($files as $path=>$_)if(str_starts_with($path,'uploads/')&&BaselineMaterials::isInformationFile($path)&&!isset($rules[$path]))$rules[$path]=['state'=>'unknown'];
        return self::validate($rules);
    }
    public static function classify(array $data,array $guarded,array $inherited=[]): array {
        $public=FileScope::paths($data);$rules=[];
        foreach(FileScope::paths($data,true) as $path=>$_){
            $state=isset($public[$path])&&!in_array($path,$guarded,true)?'public':'held';
            if(isset($inherited[$path])&&$inherited[$path]['state']!=='public')$state=$inherited[$path]['state'];
            $rules[$path]=['state'=>$state];
        }
        // Projected metadata must not erase unresolved access conditions.
        foreach($inherited as $path=>$rule)if($rule['state']!=='public'&&!isset($rules[$path]))$rules[$path]=$rule;
        return self::validate($rules);
    }
    public static function current(?array $data=null): array {
        global $wpdb;
        clearstatcache();
        if($data===null){
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only inventory of fixed tables/keys; a fresh preservation/diagnostic snapshot must not use a stale query cache.
            $posts=$wpdb->get_results("SELECT * FROM {$wpdb->posts}",ARRAY_A);
            if ($wpdb->last_error || !is_array($posts)) throw new \RuntimeException('Cannot inspect media access conditions.');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect current attachment metadata from the fixed core table.
            $meta=$wpdb->get_results("SELECT * FROM {$wpdb->postmeta}",ARRAY_A);
            if ($wpdb->last_error || !is_array($meta)) throw new \RuntimeException('Cannot inspect media access conditions.');
            $data=['tables'=>['posts'=>$posts,'postmeta'=>$meta]];
        }
        $root=rtrim(wp_upload_dir()['basedir'],'/');$guarded=[];
        foreach(FileScope::paths($data,true) as $path=>$_){
            for($dir=dirname($root.'/'.substr($path,8));$dir===$root||str_starts_with($dir,$root.'/');$dir=dirname($dir)){
                if(is_file($dir.'/.htaccess')||is_file($dir.'/web.config')||is_link($dir)){$guarded[]=$path;break;}
                if($dir===$root)break;
            }
        }
        $held=(array)get_option(self::OPTION,[]);
        return self::classify($data,$guarded,$held['rules']??[]);
    }
    /** Held bytes stay in non-autoloaded local state, never a publicly served directory. */
    public static function heldBody(string $path): ?string {
        $held=(array)get_option(self::OPTION,[]);$entry=$held['files'][$path]??null;
        if($entry===null)return null;
        $body=base64_decode($entry['body'],true);
        if($body===false||strlen($body)>32*1024*1024||!hash_equals($entry['sha256'],hash('sha256',$body)))throw new \RuntimeException('Held media integrity check failed.');
        return $body;
    }




}

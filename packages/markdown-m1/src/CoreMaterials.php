<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** Fields shared by baseline, daily preservation and article application. */
final class CoreMaterials {
    public const SCHEMA='owr-core-updates-5';
    public const ORIGINAL_FORMAT='owr-original-core-updates-5';
    public const SNAPSHOT_FORMAT='owr-separated-assets-core-updates-5';
    public const INDEX_FORMAT='owr-snapshot-core-updates-5';
    public const FIELDS=['post_excerpt','post_parent','menu_order','comment_status','ping_status','post_password','post_author'];
    public const OPTIONS=['blogname','show_on_front','page_on_front','page_for_posts','timezone_string','gmt_offset','posts_per_page','sticky_posts','permalink_structure','blogdescription','category_base','tag_base','date_format','time_format','start_of_week','posts_per_rss','default_comment_status','default_ping_status','default_category','wp_page_for_privacy_policy'];

    public static function options(): array {
        $defaults=['blogname'=>'','show_on_front'=>'posts','page_on_front'=>0,'page_for_posts'=>0,'timezone_string'=>'','gmt_offset'=>0,'posts_per_page'=>10,'sticky_posts'=>[],'permalink_structure'=>'','blogdescription'=>'','category_base'=>'','tag_base'=>'','date_format'=>'F j, Y','time_format'=>'g:i a','start_of_week'=>1,'posts_per_rss'=>10,'default_comment_status'=>'open','default_ping_status'=>'open','default_category'=>0,'wp_page_for_privacy_policy'=>0];
        if(array_keys($defaults)!==self::OPTIONS)throw new \RuntimeException('Core setting contract mismatch.');
        $values=[];foreach($defaults as $key=>$default)$values[$key]=get_option($key,$default);
        self::validateOptions($values);
        return $values;
    }
    public static function validateOptions(array $values): void {
        if(array_keys($values)!==self::OPTIONS)throw new \RuntimeException('Incomplete core settings.');
        foreach($values as $key=>$value){
            if($key==='sticky_posts'){
                if(!is_array($value)||array_values($value)!==$value)throw new \RuntimeException('Invalid sticky list.');
                foreach($value as $id)if((!is_int($id)&&!is_string($id))||!ctype_digit((string)$id)||(int)$id<=0)throw new \RuntimeException('Invalid sticky identity.');
            }elseif(in_array($key,['default_category','wp_page_for_privacy_policy'],true)){
                if((!is_int($value)&&!is_string($value))||!ctype_digit((string)$value))throw new \RuntimeException('Invalid reference setting.');
            }elseif(!is_scalar($value))throw new \RuntimeException('Invalid core setting.');
        }
    }
    /** Check against the completed recovery point, not a transient history entry. */

    public static function author(int $id): ?array {
        $u=get_userdata($id);
        return $u?['display_name'=>(string)$u->display_name,'user_nicename'=>(string)$u->user_nicename]:null;
    }



    /** Destination-local author account, with no imported credentials or capabilities. */

}

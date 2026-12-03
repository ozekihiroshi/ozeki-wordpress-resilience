<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** WP-Members free/core membership. Accounts are distinct from inert content authors. */
final class MemberMaterials
{


    public const PLUGIN='wp-members/wp-members.php';
    public const OPTIONS=['wpmembers_settings','wpmembers_fields','wpmembers_dialogs','wpmembers_tos'];
    private array $dirty=[];
    public static function enabled(): bool {return in_array(self::PLUGIN,(array)get_option('active_plugins'),true);}


    public static function metaKeys(?array $fields=null): array {
        $keys=['first_name','last_name','nickname','description','active','_wpmem_user_confirmed','_wpmem_activation_confirm'];
        foreach($fields??(array)get_option('wpmembers_fields',[]) as $field)if(is_array($field)&&isset($field[2])&&is_string($field[2]))$keys[]=$field[2];
        // Never transport sessions, reset tokens, application passwords or capabilities.
        return array_values(array_filter(array_unique($keys),fn($k)=>!preg_match('/password|pass$|session|capabilities|user_level|activation_key|application|^_(?:owr|ozeki_resilience)_/i',$k)));
    }
    private static function user(int $id): ?array {
        $u=get_userdata($id);if(!$u||$u->roles!==['subscriber']||array_diff_key($u->caps,['subscriber'=>true]))return null;
        $row=[];foreach(['ID','user_login','user_pass','user_nicename','user_email','user_url','user_registered','user_status','display_name'] as $k)$row[$k]=(string)$u->data->$k;
        $meta=[];foreach(self::metaKeys() as $k){$v=get_user_meta($id,$k,false);if($v)$meta[$k]=$v;}
        return ['user'=>$row,'meta'=>$meta];
    }
    private static function settings(): array {$v=[];foreach(self::OPTIONS as $k)$v[$k]=get_option($k,false);return $v;}
    public static function baseline(): array {
        $users=[];foreach(get_users(['role'=>'subscriber','fields'=>'ID']) as $id){$u=self::user((int)$id);if($u)$users[(string)$id]=$u;}
        return ['version'=>get_file_data(WP_PLUGIN_DIR.'/'.self::PLUGIN,['Version'=>'Version'])['Version'],'settings'=>self::settings(),'users'=>$users];
    }



    /** Validate every identity before destination mutation; never claim a pre-existing account. */

    /** Apply only recorded information to separately prepared software; never create defaults. */

    /** Called inside the site's DB transaction. Direct records avoid email/reset hooks. */

}

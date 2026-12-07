<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Capture only supported registration arguments, not the surrounding request. */
final class ConstructionInput {
    public const POST=['action','post_ID','post_type','post_title','post_name','post_status','post_password','post_author_override','post_parent','content','post_content','excerpt','comment_status','ping_status','user_ID','original_post_status','edit_date','aa','mm','jj','hh','mn','ss','ozmd_source','acf','_acf_screen','_acf_post_id','wpmem_block'];
    public const USER=['action','from','checkuser_id','admin_color','admin_bar_front','locale','user_login','role','first_name','last_name','nickname','display_name','email','url','description','user_id','pw_weak'];
    public const FIELD=['wpmem_admin_a','add_name','add_option','add_type','add_placeholder','add_pattern','add_title','add_timestamp_display','add_min','add_max','add_rows','add_cols','add_file_value','add_checkbox_label','add_checked_value','add_delimiter_value','add_dropdown_value','add_radio_value','add_hidden_value','add_terms_check_href','add_order_id','add_display','add_required','add_profile','add_checked_default','field_arr'];
    public static function memberSetting(string $key): bool {
        return (bool)preg_match('~^(?:wpmem_admin_a|wpmem_(?:block|show_login|show_reg)_(?:post|page)|wpmem_autoex_(?:post|page)(?:_len|_text)?|wpmem_settings_(?:captcha|logpage|logurl|regpage|regurl|mspage|msurl|cssurl|moderate|act_link|products))$~D',$key);
    }
    public static function select(array $input,array $keys): array {
        $out=array_intersect_key($input,array_flip($keys));
        self::values($out);
        if(strlen(wp_json_encode($out))>5*1024*1024)throw new \RuntimeException('Capture input exceeds limit');
        return $out;
    }
    private static function values(mixed $value,int $depth=0): void {
        if($depth>16)throw new \RuntimeException('Capture input nesting exceeds limit');
        if(is_array($value)){foreach($value as $key=>$v){if(!is_int($key)&&(!is_string($key)||strlen($key)>200))throw new \RuntimeException('Invalid input field');self::values($v,$depth+1);}return;}
        if(is_string($value)){if(str_contains($value,"\0")||!preg_match('//u',$value))throw new \RuntimeException('Input must be UTF-8 without NUL');return;}
        if($value!==null&&!is_bool($value)&&!is_int($value)&&!is_float($value))throw new \RuntimeException('Invalid input value');
    }
    /** TablePress 3.4.1 change_table_id: nonempty ASCII letters/digits/_/-, excluding "0"; no 64-byte limit. */
    public static function tableId(mixed $raw): string {
        if(!is_string($raw)||$raw===''||$raw==='0')throw new \RuntimeException('Invalid TablePress ID');
        $clean=sanitize_text_field($raw);
        if($clean!==$raw||!preg_match('/^[A-Za-z0-9_-]+$/D',$clean))throw new \RuntimeException('Invalid TablePress ID');
        return $clean;
    }
    public static function fieldKey(mixed $key): bool {
        return is_string($key)&&sanitize_text_field($key)===$key&&(bool)preg_match('/^field_[A-Za-z0-9_-]+$/D',$key);
    }
    /** Select before unslashing/validating: unlisted request values never enter the record. */
    public static function admin(array $p,string $path,string $page,array $memberFields,bool $slashed=false): array {
        $keys=self::adminKeys($p,$path,$page,$memberFields);
        $p=array_intersect_key($p,array_flip($keys));
        foreach(['import'=>['source','type','format','table_id','file-upload','url','server','form-field'],'tablepress'=>['id','name','description','data','options','visibility','number']] as $name=>$nested){
            if(isset($p[$name])){
                if(!is_array($p[$name]))throw new \RuntimeException('Invalid registration arguments');
                $p[$name]=array_intersect_key($p[$name],array_flip($nested));
            }
        }
        if($slashed)$p=wp_unslash($p);
        $p=self::select($p,$keys);
        foreach(['action','wpmem_admin_a','import_type'] as $key)if(isset($p[$key])&&(!is_string($p[$key])||sanitize_text_field($p[$key])!==$p[$key]))throw new \RuntimeException('Invalid operation control');
        if(isset($p['ozmd_source'])&&!is_string($p['ozmd_source']))throw new \RuntimeException('Invalid Markdown source type');
        if(isset($p['tablepress']['id']))$p['tablepress']['id']=self::tableId($p['tablepress']['id']);
        if(isset($p['acf'])){
            if(!is_array($p['acf']))throw new \RuntimeException('Invalid ACF values');
            $known=[];foreach($p['acf'] as $key=>$v){
                if(!self::fieldKey($key))throw new \RuntimeException('Invalid ACF field key');
                if(function_exists('acf_get_field')&&acf_get_field($key))$known[$key]=$v;
            }
            $p['acf']=$known;
        }
        return $p;
    }
    private static function adminKeys(array $p,string $path,string $page,array $memberFields): array {
        $action=$p['action']??'';
        if($path==='post.php'){
            return self::POST;
        }
        if(in_array($path,['user-new.php','user-edit.php'],true)){
            $keys=self::USER;
            foreach($memberFields as $key=>$field)if(in_array($field['type']??'', ['text','textarea','email','url','number','select','radio','checkbox'],true)
                &&!preg_match('/nonce|^password$|^pass[12]$|^pwd$|^user_pass$/i',(string)$key))$keys[]=$key;
            return $keys;
        }
        if($action==='ozmd_import_document')return ['action'];
        if($action==='tablepress_import'){
            return ['action','import'];
        }
        if($action==='tablepress_save_table'){
            return ['action','tablepress'];
        }
        if($page==='acf-tools')return ['import_type'];
        if($page==='wpmem-settings')return ($p['wpmem_admin_a']??'')==='update_settings'?array_values(array_filter(array_keys($p),fn($k)=>self::memberSetting((string)$k))):self::FIELD;
        return [];
    }
    public static function rest(array $body,string $route): array {
        if(preg_match('~^(/wp/v2/(?:posts|pages|media)|/contact-form-7/v1/contact-forms)(?:/\d+)?$~D',$route,$m))$keys=ConstructionPolicy::fields($m[1]);
        elseif(preg_match('~^/wp/v2/media/\d+/edit$~D',$route))$keys=['src','modifiers','rotation','x','y','width','height','flip','title','caption','description','alt_text'];
        elseif(preg_match('~^/wp/v2/categories(?:/\d+)?$~D',$route))$keys=['name','slug','description','parent'];
        else $keys=[];
        $out=self::select($body,$keys);
        foreach(['mail','mail_2'] as $key)if(isset($out[$key]))$out[$key]=self::select($out[$key],['active','subject','sender','recipient','body','additional_headers','attachments','use_html','exclude_blank']);
        return $out;
    }
}

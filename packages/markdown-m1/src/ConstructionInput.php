<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/AdminControl.php';

/** Capture only supported registration arguments, not the surrounding request. */
final class ConstructionInput {
    public const POST=['action','post_ID','post_type','post_title','post_name','post_status','post_password','post_author_override','post_parent','content','post_content','excerpt','comment_status','ping_status','user_ID','original_post_status','edit_date','aa','mm','jj','hh','mn','ss','ozmd_source','acf','_acf_screen','_acf_post_id','wpmem_block'];
    public const USER=['action','from','checkuser_id','admin_color','admin_bar_front','locale','user_login','role','first_name','last_name','nickname','display_name','email','url','description','user_id','pw_weak'];
    public const FIELD=['wpmem_admin_a','add_name','add_option','add_type','add_placeholder','add_pattern','add_title','add_timestamp_display','add_min','add_max','add_rows','add_cols','add_file_value','add_checkbox_label','add_checked_value','add_delimiter_value','add_dropdown_value','add_radio_value','add_hidden_value','add_terms_check_href','add_order_id','add_display','add_required','add_profile','add_checked_default','field_arr'];
    public const NESTED=['import'=>['source','type','format','table_id','file-upload','url','server','form-field'],'tablepress'=>['id','name','description','data','options','visibility','number']];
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
    public static function adminScript(string $script, string $adminPath): string {
        foreach (['post.php','admin-post.php','user-new.php','user-edit.php','admin-ajax.php','options-general.php','edit.php'] as $name) {
            if ($script === rtrim($adminPath, '/') . '/' . $name) return $name;
        }
        return '';
    }

    public static function operation(string $path, string $page, mixed $action, mixed $memberAction, mixed $importType): string {
        if ($page === 'wpmem-settings') {
            return $path === 'options-general.php' && in_array($memberAction, ['update_settings','add_field','edit_field'], true) ? $memberAction : '';
        }
        if ($page === 'acf-tools') return $path === 'edit.php' && $importType === 'json' ? 'acf_import' : '';
        $allowed = [
            'post.php'=>['editpost'], 'admin-post.php'=>['ozmd_import_document','tablepress_import'],
            'user-new.php'=>['createuser'], 'user-edit.php'=>['update'], 'admin-ajax.php'=>['tablepress_save_table'],
        ];
        return in_array($action, $allowed[$path] ?? [], true) ? $action : '';
    }

    /** Only routing controls and field names survive the request boundary. */
    public static function intent(string $operation,array $memberFields): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Names only after owner verification, intersected with the operation allowlist below.
        $names=array_keys($_POST);
        $keys=self::adminKeys($names,$operation,$memberFields);
        $selected=array_fill_keys(array_intersect($keys,$names),true);
        $controls=match($operation) {
            'editpost'=>['action','post_ID','user_ID','original_post_status','edit_date','_acf_screen','_acf_post_id'],
            'update','createuser'=>['action','user_id','checkuser_id','role','from','admin_color','admin_bar_front','locale','pw_weak'],
            'update_settings','add_field','edit_field'=>['wpmem_admin_a','add_option','field_arr'],
            'acf_import'=>['import_type'],
            default=>['action'],
        };
        $body=[];
        foreach ($controls as $key) {
            if (!isset($selected[$key])) continue;
            $value=AdminControl::read($key);
            if ($value===null) throw new \RuntimeException('Invalid registration control');
            self::validateField($key,$value);
            $body[$key]=$value;
        }
        if ($operation==='tablepress_save_table') {
            $body['tablepress']=['id'=>self::tableId(AdminControl::tableControl('tablepress','id'))];
        } elseif ($operation==='tablepress_import') {
            $body['import']=[];
            if (isset($selected['import'])) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Type guard only after owner authorization.
                if (!isset($_POST['import']) || !is_array($_POST['import'])) throw new \RuntimeException('Invalid import container');
                // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Names only. Values go through tableControl.
                $fields=array_keys($_POST['import']);
            }
            foreach (array_intersect(['source','type','format','table_id'],$fields??[]) as $key) {
                $value=AdminControl::tableControl('import',$key);
                self::validateField("import.$key",$value);
                $body['import'][$key]=$value;
            }
        }
        if ($operation==='editpost' && isset($selected['acf'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Metabox nonce checked in adminBefore.
            if (!isset($_POST['acf']) || !is_array($_POST['acf'])) throw new \RuntimeException('Invalid ACF input');
            $selected['acf']=[];
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Only field keys, validated individually below.
            foreach (array_keys($_POST['acf']) as $key) {
                if (!self::fieldKey($key)) throw new \RuntimeException('Invalid ACF field key');
                $selected['acf'][$key]=true;
            }
        }
        return [self::select($body,array_merge($controls,['tablepress','import'])),$selected];
    }

    /** Validate already accepted material, never a slashed request. */
    public static function body(array $p,string $operation,array $memberFields): array {
        $keys=self::adminKeys(array_keys($p),$operation,$memberFields);
        $p=array_intersect_key($p,array_flip($keys));
        $container=match($operation){'tablepress_import'=>'import','tablepress_save_table'=>'tablepress',default=>null};
        if ($container !== null) {
            $name=$container;
            $nested=self::NESTED[$name];
            if(array_key_exists($name,$p)){
                if(!is_array($p[$name]))throw new \RuntimeException('Invalid registration arguments');
                $p[$name]=array_intersect_key($p[$name],array_flip($nested));
            }
        }
        $p=self::select($p,$keys);
        foreach ($p as $key => $value) {
            if ($operation === 'editpost' && $key === 'acf') continue;
            if ($key === $container) {
                foreach ($value as $field => $item) self::validateField("$key.$field",$item);
            } else {
                $memberType = in_array($operation,['createuser','update'],true) && !in_array($key,self::USER,true) ? ($memberFields[$key]['type'] ?? '') : '';
                self::validateField($key,$value,$memberType);
            }
        }
        if($operation==='editpost' && array_key_exists('acf',$p)){
            if(!is_array($p['acf']))throw new \RuntimeException('Invalid ACF values');
            $known=[];foreach($p['acf'] as $key=>$v){
                if(!self::fieldKey($key))throw new \RuntimeException('Invalid ACF field key');
                if(function_exists('acf_get_field')&&acf_get_field($key))$known[$key]=$v;
            }
            $p['acf']=$known;
        }
        return $p;
    }
    private static function validateField(string $key,mixed $value,string $memberType=''): void {
        if ($key === 'tablepress.number') {
            if (!is_array($value) || !isset($value['rows'],$value['columns']) || count($value)!==2) throw new \RuntimeException('Invalid table dimensions');
            foreach ($value as $size) if ((!is_int($size) && !is_string($size)) || !ctype_digit((string)$size) || (int)$size<1) throw new \RuntimeException('Invalid table size');
            return;
        }
        $ids=['post_ID','user_ID','user_id','post_parent','post_author_override','checkuser_id'];
        if (is_int($value) && in_array($key,$ids,true)) $value=(string)$value;
        if (!is_string($value)) throw new \RuntimeException('Expected a string for the registration field');
        if ($memberType !== '') {
            $key=match($memberType){'email'=>'email','url'=>'url','number'=>'member_number',default=>'member_original'};
        }
        // Core and WP-Members normalize these input strings during normal registration.
        // Rejecting owner normalization would omit successful changes from history.
        // The common string, encoding and size checks above still apply.
        $ownerText=['first_name','last_name','nickname','display_name','add_placeholder','add_title','add_pattern','add_checked_value','add_hidden_value','add_file_value','add_timestamp_display','add_checkbox_label','add_delimiter_value','add_dropdown_value','add_radio_value'];
        if (in_array($key,$ownerText,true)) return;
        $original=['post_title','post_name','post_password','content','post_content','excerpt','ozmd_source','description','add_name','import.form-field','tablepress.name','tablepress.description','member_original'];
        if (in_array($key,$original,true) || str_ends_with($key,'_text')) return;
        if (in_array($key,['tablepress.data','tablepress.visibility','tablepress.options'],true)) {
            if (!is_array(json_decode($value,true,512,JSON_THROW_ON_ERROR))) throw new \RuntimeException('Invalid table JSON');
            return;
        }
        if ($key==='tablepress.id' || ($key==='import.table_id' && $value!=='')) {self::tableId($value);return;}
        if ($value==='') {
            if (in_array($key,['post_ID','user_id','action','wpmem_admin_a','import_type','add_option','field_arr','user_login'],true)) throw new \RuntimeException('Missing required registration value');
            return;
        }
        if ($key==='email') $valid=sanitize_email($value)===$value && is_email($value);
        elseif ($key==='url'||str_ends_with($key,'url')||$key==='add_terms_check_href') {
            $clean=sanitize_url($value);
            $valid=$clean===$value || $clean==='http://'.$value;
        }
        elseif ($key==='user_login') $valid=sanitize_user($value,true)===$value;
        elseif (in_array($key,$ids,true)||in_array($key,['aa','mm','jj','hh','mn','ss'],true)) $valid=ctype_digit($value);
        elseif (in_array($key,['comment_status','ping_status'],true)) $valid=in_array($value,['open','closed'],true);
        elseif (in_array($key,['post_status','original_post_status','post_type'],true)) $valid=sanitize_key($value)===$value;
        elseif ($key==='role') $valid=sanitize_text_field($value)===$value;
        elseif (in_array($key,['add_rows','add_cols','add_order_id'],true)||str_ends_with($key,'_len')) $valid=ctype_digit($value);
        elseif (in_array($key,['wpmem_settings_logpage','wpmem_settings_regpage','wpmem_settings_mspage'],true)) $valid=$value==='use_custom'||ctype_digit($value);
        elseif ($key==='member_number') $valid=is_numeric($value);
        elseif (in_array($key,['add_option','field_arr'],true)) $valid=(bool)preg_match('/^[A-Za-z0-9_]+$/D',$value);
        elseif (in_array($key,['action','_acf_screen','_acf_post_id','wpmem_block','edit_date','from','admin_color','admin_bar_front','locale','pw_weak','wpmem_admin_a','add_type','add_min','add_max','add_display','add_required','add_profile','add_checked_default','import_type','import.source','import.type','import.format','import.server','import.file-upload'],true) || self::memberSetting($key)) $valid=sanitize_text_field($value)===$value;
        else throw new \RuntimeException('No capture rule for registration field');
        if (!$valid) throw new \RuntimeException('Invalid registration field');
    }

    private static function adminKeys(array $names,string $operation,array $memberFields): array {
        if($operation==='editpost'){
            return self::POST;
        }
        if(in_array($operation,['createuser','update'],true)){
            $keys=self::USER;
            foreach($memberFields as $key=>$field)if(in_array($field['type']??'', ['text','textarea','email','url','number','select','radio','checkbox'],true)
                &&!preg_match('/nonce|^password$|^pass[12]$|^pwd$|^user_pass$/i',(string)$key))$keys[]=$key;
            return $keys;
        }
        if($operation==='ozmd_import_document')return ['action'];
        if($operation==='tablepress_import'){
            return ['action','import'];
        }
        if($operation==='tablepress_save_table'){
            return ['action','tablepress'];
        }
        if($operation==='acf_import')return ['import_type'];
        if($operation==='update_settings')return array_values(array_filter($names,fn($k)=>self::memberSetting((string)$k)));
        if(in_array($operation,['add_field','edit_field'],true))return self::FIELD;
        return [];
    }
    public static function requestBody($request,string $route,array $arguments): array {
        if (str_starts_with($route,'/contact-form-7/')) {
            // CF7 uses merged parameters for form fields but resolves context
            // separately. Keep the distinction when JSON explicitly contains null.
            $body=$request->get_params();
            if (array_key_exists('context',$body)) $body['context']=$request->get_param('context');
        } else {
            // Record only supplied parameters. WordPress selects the effective
            // value by request precedence, including controls supplied in the URL.
            $explicit=clone $request;
            $explicit->set_default_params([]);
            $supplied=$explicit->get_params();
            $body=[];
            foreach (self::restKeys($route) as $key) {
                if (array_key_exists($key,$supplied)) $body[$key]=$request->get_param($key);
            }
        }
        return self::rest($body,$route,$arguments);
    }

    private static function restKeys(string $route): array {
        if(preg_match('~^(/wp/v2/(?:posts|pages|media)|/contact-form-7/v1/contact-forms)(?:/\d+)?$~D',$route,$m))$keys=ConstructionPolicy::fields($m[1]);
        elseif(preg_match('~^/wp/v2/media/\d+/edit$~D',$route))$keys=['src','modifiers','rotation','x','y','width','height','flip','title','caption','description','alt_text'];
        elseif(preg_match('~^/wp/v2/categories(?:/\d+)?$~D',$route))$keys=['name','slug','description','parent'];
        else $keys=[];
        return $keys;
    }

    public static function rest(array $body,string $route,array $arguments=[]): array {
        $out=self::select($body,self::restKeys($route));
        foreach(['mail','mail_2'] as $key)if(isset($out[$key]))$out[$key]=self::select($out[$key],['active','subject','sender','recipient','body','additional_headers','attachments','use_html','exclude_blank']);
        // Reuse the registered REST schema for controls. The owner already ran
        // permission and validation callbacks. Do not invoke those callbacks twice.
        foreach (['status','comment_status','ping_status','author','parent','featured_media','menu_order','post','categories','tags','date','date_gmt','src','modifiers','rotation','flip','x','y','width','height','locale','context'] as $field) {
            if (array_key_exists($field,$out) && isset($arguments[$field]['type'])) {
                self::validateRestControl($field,$out[$field],$arguments[$field]);
            }
        }
        if (str_starts_with($route,'/contact-form-7/')) {
            foreach (['locale','context'] as $field) {
                if (isset($out[$field]) && !is_string($out[$field])) throw new \RuntimeException('Invalid CF7 registration control');
            }
            foreach (['mail','mail_2'] as $group) {
                foreach (['active','use_html','exclude_blank'] as $field) {
                    // CF7 casts scalar switches during normal registration.
                    if (isset($out[$group][$field]) && !is_scalar($out[$group][$field])) throw new \RuntimeException('Invalid CF7 mail switch');
                }
            }
        }
        return $out;
    }

    /** The worker replays the effective flag in the query, irrespective of its original transport. */
    public static function deleteQuery(\WP_REST_Request $request): array {
        $explicit = clone $request;
        $explicit->set_default_params([]);
        $force = $explicit->get_param('force');
        if ($force === null) return [];
        self::validateRestControl('force',$force,['type'=>'boolean']);
        return ['force'=>rest_sanitize_boolean($force)];
    }

    public static function validateRestControl(string $field,mixed $value,array $schema): void {
        if (is_wp_error(rest_validate_value_from_schema($value,$schema,$field))) {
            throw new \RuntimeException('Invalid REST registration control');
        }
    }

    public static function uploadHeader(?string $header): ?string {
        if ($header !== null && (preg_match('/[\x00-\x08\x0a-\x1f\x7f]/',$header) || !preg_match('//u',$header))) {
            throw new \RuntimeException('Invalid media header');
        }
        return $header;
    }
}

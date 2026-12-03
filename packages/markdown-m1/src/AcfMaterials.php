<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** ACF free, database-defined basic fields on posts/pages. Originals are never filtered. */
final class AcfMaterials {
    private static function plain(mixed $v): bool {
        if(is_array($v)){foreach($v as $x)if(!self::plain($x))return false;return true;}
        return is_scalar($v)||$v===null;
    }
    public const PLUGIN='advanced-custom-fields/acf.php';
    public const DEFINITIONS_SCHEMA='owr-acf-definitions-1';
    public const SNAPSHOT_FORMAT='owr-separated-assets-acf-definitions-1';
    public const TYPES=['text','textarea','number','range','email','url','select','checkbox','radio','button_group','true_false','date_picker','date_time_picker','time_picker','color_picker'];
    private array $dirty=[];
    private bool $definitionsDirty=false;
    public static function enabled(): bool {return function_exists('acf_get_field_groups')&&!(defined('ACF_PRO')&&ACF_PRO)&&in_array(self::PLUGIN,(array)get_option('active_plugins'),true);}


    public static function capture(int $id): array {
        global $wpdb;
        $post=get_post($id);
        if(!$post||!in_array($post->post_type,['post','page'],true))throw new \RuntimeException('Invalid ACF owner.');
        $groups=[];
        foreach(acf_get_field_groups() as $g){$g['fields']=acf_get_fields($g)?:[];$groups[]=$g;}
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only inventory of fixed tables/keys; a fresh preservation/diagnostic snapshot must not use a stale query cache.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d ORDER BY meta_id",$id),ARRAY_A);
        if($wpdb->last_error)throw new \RuntimeException('Cannot freeze ACF values.');
        $raw=[];$references=[];$values=[];
        foreach($rows as $row){$key=$row['meta_key'];if(in_array($key,['_edit_lock','_edit_last'],true)||(str_starts_with($key,'_owr_')||str_starts_with($key,'_ozeki_resilience_')))continue;$raw[$key][]=$row['meta_value'];
            if(str_starts_with($key,'_')&&preg_match('/^field_[A-Za-z0-9_-]+$/D',$row['meta_value']))$references[substr($key,1)]=$row['meta_value'];
        }
        foreach($references as $name=>$key){
            if(count($raw['_'.$name])!==1)throw new \RuntimeException('Ambiguous ACF field reference.');
            if(isset($raw[$name]))foreach($raw[$name] as $v){
            $decoded=is_serialized($v)?@unserialize($v,['allowed_classes'=>false]):$v;
            // Unrecognized object encodings remain opaque bytes; never instantiate or discard them.
            $values[$name][]=self::plain($decoded)?$decoded:$v;
        }}
        return ['schema'=>'owr-acf-1','id'=>$id,'type'=>$post->post_type,'version'=>acf_get_setting('version'),
            'acf_values'=>$values,'acf_definitions'=>$groups,'acf_references'=>$references,'raw_meta'=>$raw];
    }
    /** Complete definitions, including an empty list, independent of any article. */
    public static function definitions(): array {
        // Another request may have updated definitions while this one waited for the queue lock.
        acf_get_store('field-groups')->reset();acf_get_store('fields')->reset();
        $groups=[];
        foreach(acf_get_field_groups() as $g){$g['fields']=acf_get_fields($g)?:[];$groups[]=$g;}
        return ['schema'=>self::DEFINITIONS_SCHEMA,'version'=>acf_get_setting('version'),'acf_definitions'=>$groups];
    }
    public static function baseline(array &$data): void {
        if(!self::enabled())return;
        self::replay($data,Store::json(self::definitions()),['origin_id'=>0]);
        foreach($data['tables']['posts'] as $post)if(in_array($post['post_type'],['post','page'],true))
            self::replay($data,Store::json(self::capture((int)$post['ID'])),['origin_id'=>(int)$post['ID']]);
    }


    public static function replay(array &$data,string $source,array $attributes): void {
        $v=json_decode($source,true,512,JSON_THROW_ON_ERROR);
        if(($v['schema']??'')===self::DEFINITIONS_SCHEMA){
            if(($attributes['origin_id']??null)!==0||!is_string($v['version']??null)||!is_array($v['acf_definitions']??null))throw new \RuntimeException('Invalid ACF definition original.');
            $data['acf']['version']=$v['version'];$data['acf']['acf_definitions']=$v['acf_definitions'];
            $data['acf']['definitions_schema']=self::DEFINITIONS_SCHEMA;$data['acf']['posts']??=[];
            return;
        }
        if(($v['schema']??'')!=='owr-acf-1'||!is_int($v['id']??null)||$v['id']<=0||$v['id']!==(int)$attributes['origin_id']||!in_array($v['type']??'',['post','page'],true))throw new \RuntimeException('Invalid ACF identity.');
        foreach(['acf_values','acf_definitions','acf_references','raw_meta'] as $key)if(!is_array($v[$key]??null))throw new \RuntimeException('Invalid ACF original.');
        $found=false;foreach($data['tables']['posts'] as $p)if((int)$p['ID']===$v['id']&&$p['post_type']===$v['type'])$found=true;
        if(!$found)throw new \RuntimeException('ACF owner is absent from confirmed site state.');
        if(!isset($data['acf']['definitions_schema'])){
            $data['acf']['version']=$v['version'];$data['acf']['acf_definitions']=$v['acf_definitions'];
        }elseif($data['acf']['definitions_schema']!==self::DEFINITIONS_SCHEMA||$data['acf']['version']!==$v['version'])throw new \RuntimeException('ACF definition history version mismatch.');
        $data['acf']['posts'][(string)$v['id']]=$v;
    }
    /** Prepare recognized definitions and values without touching the preserved state. */



}

<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;

/** TablePress completed operations, complete table originals, shared S3 history. */
final class TableMaterials
{
    /** Destination runtime state, never values imported from archived executable settings. */




    public const PLUGIN='tablepress/tablepress.php';
    public const OPTIONS=['tablepress_tables','tablepress_plugin_options'];
    public static function enabled(): bool {return class_exists('TablePress')&&in_array(self::PLUGIN,(array)get_option('active_plugins'),true);}

    private static function object(string $raw): array {
        $v=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($v))throw new \RuntimeException('Invalid TablePress JSON.');return $v;
    }

    public static function baseline(array &$data): void {
        foreach(self::OPTIONS as $key){$value=get_option($key);if($value===false){$value=Store::json($key==='tablepress_tables'?\TablePress::$model_table->_debug_get_tables():\TablePress::$model_options->_debug_get_plugin_options());}if(!is_string($value))throw new \RuntimeException('Invalid TablePress settings.');self::object($value);$data['options'][$key]=$value;}
        // Render caches are derived and must never hide a newly restored table.
        $data['tables']['postmeta']=array_values(array_filter($data['tables']['postmeta'],fn($m)=>!str_starts_with($m['meta_key'],'_tablepress_cache')));
    }



}

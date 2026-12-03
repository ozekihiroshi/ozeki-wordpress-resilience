<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/ReceiptMaterials.php';

/** CF7 definition and Flamingo receipt snapshots at their completed-save boundaries. */
final class FormMaterials
{
    /** Recovery keys, not a filter on preserved S3 originals. */


    /** Only values declared by this receipt's own field map may be applied. */
    public static function receiptFieldRules(string $raw): array {
        // Decode storage encoding without instantiating archived objects.
        $fields=@unserialize($raw,['allowed_classes'=>false]);
        if(!is_array($fields))throw new \RuntimeException('Invalid Flamingo field map.');
        $rules=[];
        foreach($fields as $name=>$value){
            // This is the same name mapping used by Flamingo's reader/writer.
            $key=sanitize_key('_field_'.$name);
            if($key==='_field_'||isset($rules[$key]))throw new \RuntimeException('Ambiguous Flamingo field identity.');
            $rules[$key]='plain';
        }
        return $rules;
    }

    public const DEPENDENCIES=['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php'];
    private array $dirty=[];
    private ReceiptInputs $inputs;



    public static function checkDependency(string $plugin,string $version): void {
        if(!in_array($plugin,self::DEPENDENCIES,true))throw new \RuntimeException('Unsupported form dependency.');
        $path=WP_PLUGIN_DIR.'/'.$plugin;
        $data=is_file($path)?get_file_data($path,['Version'=>'Version']):[];
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        if(($data['Version']??'')!==$version)throw new \RuntimeException('Install recorded form dependency before recovery: '.$plugin.' '.$version);
    }





}

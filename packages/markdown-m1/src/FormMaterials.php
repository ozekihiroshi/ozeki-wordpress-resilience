<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if (!defined('ABSPATH')) exit;
require_once __DIR__.'/ReceiptMaterials.php';

/** Version checks for the recorded CF7 and Flamingo dependencies. */
final class FormMaterials
{
    public const DEPENDENCIES=['contact-form-7/wp-contact-form-7.php','flamingo/flamingo.php'];
    public static function checkDependency(string $plugin,string $version): void {
        if(!in_array($plugin,self::DEPENDENCIES,true))throw new \RuntimeException('Unsupported form dependency.');
        $path=WP_PLUGIN_DIR.'/'.$plugin;
        $data=is_file($path)?get_file_data($path,['Version'=>'Version']):[];
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception text is stored as data; admin renderers escape it and REST responses encode it.
        if(($data['Version']??'')!==$version)throw new \RuntimeException('Install recorded form dependency before recovery: '.$plugin.' '.$version);
    }
}

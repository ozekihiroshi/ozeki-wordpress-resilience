<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Shared, bounded input contract with the HTTP executor. Never rewrite values. */
final class ConstructionCf7Settings {
    public static function issues(mixed $settings,mixed $form): array {
        if(!is_string($settings))return ['form_settings_type'];
        $policy=json_decode(file_get_contents(__DIR__.'/cf7-additional-settings.json'),true,512,JSON_THROW_ON_ERROR);
        if(($policy['schema']??'')!=='owr-cf7-additional-settings-1')throw new \RuntimeException('Unknown CF7 settings contract');
        $fields=[];if(is_string($form)){preg_match_all('~'.$policy['form_field'].'~',$form,$matches);$fields=$matches[1];}
        $issues=[];
        foreach(preg_split('/\r\n|\r|\n/',$settings) as $line){
            if(trim($line," \t")===''||preg_match('~'.$policy['boolean_line'].'~D',$line)||preg_match('~'.$policy['literal_line'].'~D',$line))continue;
            if(preg_match('~'.$policy['field_line'].'~D',$line,$m)){
                if(!in_array($m[1],$fields,true))$issues[]='flamingo_field_missing';
            }else $issues[]='form_setting_requires_review';
        }
        return array_values(array_unique($issues));
    }
}

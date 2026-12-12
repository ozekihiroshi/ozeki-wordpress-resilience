<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionPolicy.php';
require_once __DIR__.'/ConstructionCf7Settings.php';

/** Non-mutating application checks. Structured values are not HTML documents. */
final class ConstructionSafety {
    public static function html(string $text): bool {
        $filtered=wp_kses_post($text);
        if ($filtered===$text) return true;
        $normalize=static function(string $html): string {
            if (function_exists('wp_kses_normalize_entities')) $html=wp_kses_normalize_entities($html);
            return function_exists('parse_blocks') ? serialize_blocks(parse_blocks($html)) : $html;
        };
        $source=$normalize($text);
        $clean=$normalize($filtered);
        if ($source===$clean) return true;
        $source=self::comparisonMarkup($source);
        return $source!==null && $source===self::comparisonMarkup($clean);
    }

    /** Compare ordinary HTML start tags. Leave text, comments and attribute values byte-exact. */
    private static function comparisonMarkup(string $html): ?string {
        $result='';
        $offset=0;
        while (($start=strpos($html,'<',$offset))!==false) {
            $result.=substr($html,$offset,$start-$offset);
            if (substr($html,$start,4)==='<!--') {
                $end=strpos($html,'-->',$start+4);
                if ($end===false) return null;
                $offset=$end+3;
                $result.=substr($html,$start,$offset-$start);
                continue;
            }
            if (preg_match('~\G</[a-zA-Z][\w:-]*\s*>~',$html,$m,0,$start)) {
                $result.=$m[0];
                $offset=$start+strlen($m[0]);
                continue;
            }
            if (!preg_match('~\G<([a-zA-Z][\w:-]*)~',$html,$m,0,$start)) return null;
            $tag=strtolower($m[1]);
            // These contexts have different tokenization or namespace rules.
            if (in_array($tag,['svg','math','script','style','title','textarea','xmp','iframe','noembed','noframes','noscript','plaintext'],true)) return null;
            $result.=$m[0];
            $offset=$start+strlen($m[0]);
            $attributes=[];
            while (preg_match('~\G[\x20\t\r\n\f]+([a-zA-Z_:][\w:.-]*)(?:[\x20\t\r\n\f]*=[\x20\t\r\n\f]*("[^"]*"|\'[^\']*\'))?~',$html,$m,0,$offset)) {
                $name=strtolower($m[1]);
                if (isset($attributes[$name])) return null;
                $attributes[$name]=$m[1].(isset($m[2]) ? '='.$m[2] : '');
                $offset+=strlen($m[0]);
            }
            if (!preg_match('~\G[\x20\t\r\n\f]*(/?>)~',$html,$m,0,$offset)) return null;
            ksort($attributes,SORT_STRING);
            foreach ($attributes as $attribute) $result.=' '.$attribute;
            $void=in_array($tag,['area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr'],true);
            $result.=$void ? '>' : $m[1];
            $offset+=strlen($m[0]);
        }
        return $result.substr($html,$offset);
    }
    public static function form(array $input): array {
        $issues=[];
        if(isset($input['form'])&&(!is_string($input['form'])||!self::html($input['form'])))$issues[]='form_html_requires_review';
        if(isset($input['additional_settings'])){
            $issues=array_merge($issues,ConstructionCf7Settings::issues($input['additional_settings'],$input['form']??null));
        }
        foreach(['mail','mail_2'] as $key)if(!empty($input[$key]['attachments']))$issues[]='form_attachment_reference_required';
        return array_values(array_unique($issues));
    }
    public static function inspect(array $plan): array {
        $issues=[];
        foreach($plan['forms']['forms']??[] as $form){$why=self::form($form['input']);if($why)$issues['form:'.$form['origin_id']]=$why;}
        foreach($plan['tail']??[] as $e){
            if($e['state']==='rejected')continue;
            $c=$e['contract'];
            if(($c['coverage']??'')!=='complete'){$issues['operation:'.$e['sequence']]=['incomplete_contract'];continue;}
            if(!array_key_exists($c['endpoint']??'',ConstructionPolicy::all()['endpoints'])){$issues['operation:'.$e['sequence']]=['unrecognized_registration_entry'];continue;}
            $a=$c['arguments']??[];
            $allowed=ConstructionPolicy::fields($c['endpoint']);
            if($allowed!==null&&array_diff(array_keys($a),$allowed))$issues['operation:'.$e['sequence']][]='unrecognized_registration_field';
            if(in_array($c['endpoint'],['members.create','members.profile'],true)){
                $body=$a['body']??[];
                if(isset($body['role'])&&$body['role']!=='subscriber')$issues['operation:'.$e['sequence']][]='privilege_transfer_refused';
                foreach(array_keys($body) as $key)if(preg_match('/(?:capabilities|user_level|user_pass|session_tokens|^pass[12]$|^pwd$)/i',$key))$issues['operation:'.$e['sequence']][]='credential_or_privilege_transfer_refused';
            }
            if($c['endpoint']==='/contact-form-7/v1/contact-forms'){
                $why=self::form($c['arguments']);if($why)$issues['operation:'.$e['sequence']]=$why;
            }
            // Never apply wp_kses_post to receipt values, member fields, table
            // cells, ACF definitions, or the preserved Markdown source.
        }
        return $issues;
    }
}

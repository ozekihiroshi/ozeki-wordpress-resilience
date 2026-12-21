<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionEmbeds.php';
require_once __DIR__.'/ConstructionPolicy.php';
require_once __DIR__.'/ConstructionPluginContract.php';

/** Recorded BEFORE the ordinary handler. Replay never infers the meaning of numbers. */
final class ConstructionContract {
    public const SCHEMA='owr-construction-contract-6';
    public static function supportedSchema(mixed $schema): bool {return in_array($schema,[self::SCHEMA,'owr-construction-contract-5'],true);}
    public static function describe(string $operation,array $input): array {
        $c=['schema'=>self::SCHEMA,'coverage'=>'incomplete','reasons'=>[],'endpoint'=>null,'target'=>null,'arguments'=>$input['body']??[],'references'=>[],'spans'=>[],'output_type'=>null];
        if($operation==='rest'&&($input['method']??'POST')==='DELETE'&&!preg_match('~^/wp/v2/media/[1-9][0-9]*$~D',$input['route']??'')){$c['reasons'][]='No source deletion contract for this route';return $c;}
        if($operation!=='rest'||!preg_match('~^/wp/v2/(posts|pages)(?:/([1-9][0-9]*))?$~D',$input['route']??'',$m)){
            return ConstructionPluginContract::describe($operation,$input,$c);
        }
        $c['endpoint']='/wp/v2/'.$m[1];
        if(isset($m[2]))$c['target']=['type'=>'post','id'=>(int)$m[2]];
        $allowed=ConstructionPolicy::fields($c['endpoint']);
        foreach(array_keys($c['arguments']) as $k)if(!in_array($k,$allowed,true))$c['reasons'][]='Unspecified input field: '.$k;
        if(!$c['target']&&!isset($c['arguments']['author'])){
            if(empty($input['actor']))$c['reasons'][]='Missing actor for the normal default author';
            else $c['arguments']['author']=$input['actor']; // Raw input remains untouched.
        }
        foreach(['author'=>'user','parent'=>'post','featured_media'=>'post'] as $key=>$type)if(isset($c['arguments'][$key])){
            $id=$c['arguments'][$key];
            if(!ctype_digit((string)$id)){$c['reasons'][]='Invalid reference: '.$key;continue;}
            if((int)$id)$c['references'][]=['path'=>[$key],'type'=>$type,'id'=>(int)$id];
        }
        foreach(['categories'=>'category','tags'=>'tag'] as $key=>$type)if(isset($c['arguments'][$key])){
            if(!is_array($c['arguments'][$key])){$c['reasons'][]='Invalid reference list: '.$key;continue;}
            foreach($c['arguments'][$key] as $i=>$id){
                if(!ctype_digit((string)$id)||(int)$id<1){$c['reasons'][]='Invalid term reference';continue;}
                $c['references'][]=['path'=>[$key,$i],'type'=>$type,'id'=>(int)$id];
            }
        }
        foreach(['content','excerpt'] as $key)if(isset($c['arguments'][$key])){
            $s=$c['arguments'][$key];if(!is_string($s)){$c['reasons'][]='Non-text content';continue;}
            ConstructionEmbeds::capture($s,[$key],$c);
        }
        if(!$c['reasons'])$c['coverage']='complete';
        return ConstructionPolicy::complete($c);
    }
    public static function outputs(array $contract,array $result,bool $accepted): array {
        if(($contract['coverage']??'')!=='complete')return [];
        $outputs=self::observedOutputs($contract,$result,$accepted);
        if($outputs&&$contract['target']&&($contract['result_mode']??'update')!=='create'&&(string)$contract['target']['id']!==(string)$outputs[0]['id'])return [];
        return $outputs;
    }
    /** Recorded outcome facts, independent of whether the input is applicable. */
    public static function observedOutputs(array $contract,array $result,bool $accepted): array {
        if(!$accepted)return [];
        if($contract['output_type']===null)return [];
        $id=$result['response']['id']??null;
        $endpoint=$contract['endpoint'];
        if($endpoint==='flamingo.add')$id=$result['id']??null;
        if($endpoint==='tablepress.import'){
            parse_str(wp_parse_url($result['redirect']??'',PHP_URL_QUERY)??'',$q);
            if(($q['message']??'')==='success_import'&&!is_array($q['table_id']??null))$id=$q['table_id']??null;
        }
        if(in_array($endpoint,['markdown.import','wordpress.edit','members.create','members.profile'],true)){
            $ids=[];foreach($result['effects']??[] as $e){
                $wanted=$contract['output_type']==='user'?'user':'post';
                if(($e['type']??'')!==$wanted||($e['post_type']??'')==='revision')continue;
                if($endpoint==='markdown.import'&&($e['post_type']??'')!=='ozmd_document')continue;
                $ids[(string)$e['id']]=$e['id'];
            }
            if(count($ids)===1)$id=reset($ids);
        }
        if($endpoint==='tablepress.save')foreach($result['effects']??[] as $e)if(($e['type']??'')==='table-saved')$id=$e['id'];
        if($id===null||$id==='')return [];
        $id=$contract['output_type']==='table'?(string)$id:(int)$id;
        return [['type'=>$contract['output_type'],'id'=>$id]];
    }
    /** Same bytes as the original JSON digest, with only one encoded entry in memory. */
    public static function journalHash(array $journal,?array $anchor=null): string {
        if(array_keys($journal)!==['schema','source','entries']||$journal['entries']!==array_values($journal['entries'])){
            return self::hash($anchor===null?$journal:['anchor'=>$anchor,'journal'=>$journal]);
        }
        $ctx=hash_init('sha256');
        if($anchor!==null)hash_update($ctx,'{"anchor":'.wp_json_encode($anchor).',"journal":');
        $entries=$journal['entries'];$journal['entries']=[];
        hash_update($ctx,substr(wp_json_encode($journal),0,-2));
        foreach($entries as $i=>$entry){
            if($i)hash_update($ctx,',');
            hash_update($ctx,wp_json_encode($entry));
        }
        hash_update($ctx,$anchor===null?']}':']}}');
        return hash_final($ctx);
    }
    public static function hash(array $value): string {return hash('sha256',wp_json_encode($value));}
}

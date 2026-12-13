<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Observe baseline media references on the source, not from destination filenames. */
final class ConstructionInitialReferences {
    public const PATH='construction/initial-references.json';
    /** Build a preservation contract from observed source facts. Also usable for
     * offline checks of a frozen source inventory; never query destination IDs. */
    public static function material(array $p,?string $markdown,string $filename,array $context): array {
        $isMarkdown=$p['post_type']==='ozmd_document';
        if($isMarkdown&&$markdown===null)throw new \RuntimeException('Initial Markdown original missing');
        $input=$isMarkdown?['source_text'=>$markdown]:['content'=>$p['post_content'],'excerpt'=>$p['post_excerpt']];
        $c=['schema'=>ConstructionContract::SCHEMA,'coverage'=>'complete','reasons'=>[],'endpoint'=>'initial-content','target'=>null,'arguments'=>$input,'references'=>[],'spans'=>[],'output_type'=>null];
        ConstructionEmbeds::withSourceContext($context,function()use($input,$isMarkdown,&$c){foreach($input as $field=>$text)ConstructionEmbeds::capture($text,[$field],$c,$isMarkdown?'markdown':'html');});
        if($isMarkdown){
            $c['registration']=$filename===''?['method'=>'markdown.editor']:['method'=>'markdown.import','filename'=>$filename];
            if($filename!==''&&!ConstructionSourceAssessment::markdownImportFilename($filename))$c['reasons'][]='normal_markdown_import_filename_invalid';
        }
        if($c['reasons'])$c['coverage']='incomplete';
        return ['input'=>$input,'input_sha256'=>ConstructionContract::hash($input),'contract'=>$c,'contract_sha256'=>ConstructionContract::hash($c)];
    }
    public static function capture(array $files): array {
        $d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);$media=[];
        foreach($d['tables']['posts'] as $p){
            if($p['post_type']!=='attachment'||$p['post_status']!=='inherit')continue;
            $id=(int)$p['ID'];$url=wp_get_attachment_url($id);
            if(!$url)throw new \RuntimeException('Initial attachment URL unavailable');
            $values=['image-url:full'=>$url];$metadata=wp_get_attachment_metadata($id);
            foreach($metadata['sizes']??[] as $size=>$unused){
                $r=wp_get_attachment_image_src($id,$size);
                if(!$r)throw new \RuntimeException('Initial image size URL unavailable');
                $values['image-url:'.$size]=$r[0];
            }
            $media[(string)$id]=$values;
        }
        $links=[];foreach($d['tables']['posts'] as $p)if(in_array($p['post_type'],['post','page','ozmd_document'],true)&&in_array($p['post_status'],['publish','private'],true)){
            $url=get_permalink((int)$p['ID']);if($url)$links[$url]=['type'=>'post-url','id'=>(int)$p['ID']];
        }
        $filenames=[];foreach($d['tables']['postmeta']??[] as $m)if($m['meta_key']==='_ozmd_original_filename')$filenames[(string)$m['post_id']]=$m['meta_value'];
        $contents=[];$navigation=ConstructionEmbeds::navigation();
        foreach($d['tables']['posts'] as $p){
            if(!in_array($p['post_status'],['publish','private'],true)||!in_array($p['post_type'],['post','page','ozmd_document'],true))continue;
            $id=(string)$p['ID'];
            $material=self::material($p,$files['markdown/'.$id.'.md']??null,(string)($filenames[$id]??''),['media'=>$media,'links'=>$links,'navigation'=>$navigation]);
            $material['contract']=ConstructionSourceAssessment::operation($material['contract']);
            $material['contract_sha256']=ConstructionContract::hash($material['contract']);$contents[$id]=$material;
        }
        $files[self::PATH]=wp_json_encode(['schema'=>'owr-construction-initial-references-3','media'=>$media,'links'=>$links,'navigation'=>$navigation,'contents'=>$contents]);
        return $files;
    }
    public static function read(array $files): array {
        if(!isset($files[self::PATH]))return ['media'=>[],'contents'=>[]];
        $r=json_decode($files[self::PATH],true,512,JSON_THROW_ON_ERROR);
        if(!in_array($r['schema']??'',['owr-construction-initial-references-1','owr-construction-initial-references-2','owr-construction-initial-references-3'],true)||!is_array($r['media']??null))throw new \RuntimeException('Invalid initial reference material');
        // This is a working view. The original reference file remains in the packet.
        unset($r['invalid_sections']);
        foreach (['contents','links','navigation'] as $section) {
            if (array_key_exists($section,$r) && !is_array($r[$section])) {
                $r['invalid_sections'][]=$section;
                $r[$section]=[];
            }
            foreach ($r[$section]??[] as $key=>$item) {
                $valid=is_array($item) && ($section==='contents'
                    ? (!array_key_exists('input',$item) || is_array($item['input'])) && is_array($item['contract']??null)
                    : is_string($item['type']??null) && (is_int($item['id']??null) || is_string($item['id']??null)));
                if (!$valid) {
                    $r['invalid_sections'][$section]=$section;
                    unset($r[$section][$key]);
                }
            }
        }
        $r['contents']=$r['contents']??[];
        return $r;
    }
}

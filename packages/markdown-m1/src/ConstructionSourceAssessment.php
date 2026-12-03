<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionSafety.php';

/** Save-time evidence, not an attempt to reconstruct or repair source contents. */
final class ConstructionSourceAssessment {
    public const PATH='construction/source-assessment.json';
    public static function markdownImportFilename(mixed $filename): bool {
        return is_string($filename)&&$filename!==''&&!preg_match('~[/\\\\\r\n\x00]~',$filename)&&preg_match('/\.(md|markdown)$/iD',$filename)===1;
    }
    public static function operation(array $c): array {
        // Reference sufficiency is checked against preserved material and the
        // ordered registration results during transfer, not the live site's DB.
        if(($c['endpoint']??'')==='/contact-form-7/v1/contact-forms'){
            $input=$c['arguments'];$id=$c['target']['id']??0;
            if($id&&function_exists('wpcf7_contact_form')&&($form=\wpcf7_contact_form($id)))$input=array_replace($form->get_properties(),$input);
            foreach(ConstructionSafety::form($input) as $why)$c['reasons'][]='safety:'.$why;
        }
        if(function_exists('wp_kses_post')&&in_array($c['endpoint']??'',['initial-content','/wp/v2/posts','/wp/v2/pages'],true))foreach(['content','excerpt'] as $key){
            if(isset($c['arguments'][$key])&&!ConstructionSafety::html($c['arguments'][$key]))$c['reasons'][]='safety:content_html_requires_review';
        }
        if($c['reasons'])$c['coverage']='incomplete';
        return $c;
    }
    public static function inspect(array $files,array $journal=[],array $manifest=[]): array {
        $d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        $refs=ConstructionInitialReferences::read($files);$meta=[];$items=[];$available=[];
        foreach($d['tables']['postmeta']??[] as $m)$meta[(string)$m['post_id']][$m['meta_key']]=$m['meta_value'];
        foreach($d['tables']['posts']??[] as $p)if(in_array($p['post_status'],['publish','private','inherit'],true))$available[(int)$p['ID']]=$p;
        $initialReceipts=null;
        foreach($available as $id=>$p){
            if($p['post_type']==='attachment'){
                $path='uploads/'.($meta[$id]['_wp_attached_file']??'');
                $supported=BaselineMaterials::isInformationFile($path);
                $items['attachment:'.$id]=['state'=>$supported?(isset($files[$path])?'supported':'missing'):'excluded','reason'=>$supported?(isset($files[$path])?'original_present':'original_file_missing'):'file_type_not_automatically_applied','path'=>$path];
            }
            if(in_array($p['post_type'],['post','page','ozmd_document'],true)){
                $c=$refs['contents'][(string)$id]['contract']??[];$reasons=$c['reasons']??['initial_contract_missing'];
                if($p['post_type']==='ozmd_document'){
                    $route=$c['registration']['method']??null;
                    if($route==='markdown.editor'){
                        if(!isset($files['markdown/'.$id.'.md']))$reasons[]='markdown_original_missing';
                    }elseif(!self::markdownImportFilename($meta[$id]['_ozmd_original_filename']??null))$reasons[]='normal_markdown_import_filename_missing';
                    if($route!==null&&!in_array($route,['markdown.editor','markdown.import'],true))$reasons[]='unknown_markdown_registration_route';
                }
                foreach(array_merge($c['references']??[],$c['spans']??[]) as $r){
                    if(($r['type']??'')==='post'||($r['type']??'')==='post-url'||str_starts_with($r['type']??'','image-url:'))if(!isset($available[(int)$r['id']]))$reasons[]='reference_target_outside_saved_material:'.$r['id'];
                }
                foreach($c['json_spans']??[] as $span)foreach($span['references'] as $r){
                    if(in_array($r['type'],['category','tag'],true)){
                        $taxonomy=$r['type']==='category'?'category':'post_tag';
                        if(!array_filter($d['tables']['term_taxonomy']??[],static fn($t)=>$t['taxonomy']===$taxonomy&&(int)$t['term_id']===(int)$r['id']))$reasons[]='reference_term_outside_saved_material:'.$r['id'];
                    }elseif(!isset($available[(int)$r['id']]))$reasons[]='reference_target_outside_saved_material:'.$r['id'];
                }
                $safety=array_filter($reasons,static fn($r)=>str_starts_with($r,'safety:'));
                $items['content:'.$id]=['state'=>$safety?'safety_review':(($c['coverage']??'')==='complete'&&!$reasons?'supported':'missing'),'reasons'=>array_values(array_unique($reasons))];
            }
            if($p['post_type']==='flamingo_inbound'){
                if($initialReceipts===null){
                    require_once __DIR__.'/FlamingoReconstruction.php';
                    $initialReceipts=FlamingoReconstruction::initialPlan($manifest,$files);
                }
                $why=$initialReceipts['held'][(string)$id]??null;
                $items['receipt:'.$id]=['state'=>$why?'missing':'supported','reason'=>$why??'initial_receipt_material_available'];
            }
            if($p['post_type']==='wpcf7_contact_form'){
                $why=ConstructionSafety::form(['form'=>$meta[$id]['_form']??'','additional_settings'=>$meta[$id]['_additional_settings']??'']);
                $items['form:'.$id]=['state'=>$why?'safety_review':'supported','reasons'=>$why];
            }
        }
        // A known reference to excluded material remains incomplete, never silently removed.
        foreach($refs['contents']??[] as $id=>$material){
            $c=$material['contract'];$all=array_merge($c['references']??[],$c['spans']??[]);
            foreach($c['json_spans']??[] as $span)$all=array_merge($all,$span['references']);
            foreach($all as $r)if(($r['type']==='post'||$r['type']==='post-url'||str_starts_with($r['type'],'image-url:'))&&isset($items['attachment:'.$r['id']])&&$items['attachment:'.$r['id']]['state']!=='supported'){
                $items['content:'.$id]['state']='missing';$items['content:'.$id]['reasons'][]='referenced_attachment_not_applicable:'.$r['id'];
            }
        }
        // Propagate an explicitly recorded dependency failure; never create its
        // missing input or regard an allocated draft ID as completed content.
        for($pass=0;$pass<count($items);$pass++){
            $changed=false;
            foreach($refs['contents']??[] as $id=>$material){
                foreach($material['contract']['spans']??[] as $r){
                    if(!in_array($r['type'],['post','post-url'],true))continue;
                    $target=$items['content:'.$r['id']]??null;
                    if($target&&$target['state']!=='supported'&&($items['content:'.$id]['state']??'')==='supported'){
                        $items['content:'.$id]['state']='missing';$items['content:'.$id]['reasons'][]='referenced_content_incomplete:'.$r['id'];$changed=true;
                    }
                }
            }
            if(!$changed)break;
        }
        $counts=array_fill_keys(['supported','missing','excluded','legacy_unavailable','safety_review'],0);
        foreach($items as $item)$counts[$item['state']]++;
        return ['schema'=>'owr-construction-source-assessment-1','scope'=>['post','page','ozmd_document','attachment','flamingo_inbound','wpcf7_contact_form'],'state'=>array_sum($counts)-$counts['supported']===0?'complete':'incomplete','counts'=>$counts,'items'=>$items,'meaning'=>'Checks of listed material types only; other adapters, normal registration and read-back still require their own checks'];
    }
    public static function capture(array $files,array $journal,array $manifest=[]): array {
        $files[self::PATH]=wp_json_encode(self::inspect($files,$journal,$manifest));return $files;
    }
}

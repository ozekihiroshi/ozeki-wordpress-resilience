<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionSafety.php';
require_once __DIR__.'/ReferenceState.php';
require_once __DIR__.'/PureReferenceClassifier.php';

/** Classify only declared core attributes at capture time, never infer numeric IDs. */
final class ConstructionBlocks {
    public static function capture(string $text,array $path,array &$c): string {
        [$state,$liveLookup]=ConstructionEmbeds::currentEvaluationContext();
        return self::captureWithState($text,$path,$c,$state,$liveLookup);
    }
    /** Pure block classifier against an explicit immutable point-in-time ReferenceState. */
    public static function captureWithState(string $text,array $path,array &$c,ReferenceState $state,?callable $liveLookup=null): string {
        $rest=$text;
        $schemas=[
            'image'=>['id','url','alt','caption','sizeSlug','linkDestination','align','width','height','aspectRatio','scale','className','anchor','style'],
            'gallery'=>['ids','columns','imageCrop','linkTo','sizeSlug','align','className','caption'],
            'paragraph'=>['align','className','dropCap','fontSize','anchor'],
            'heading'=>['level','textAlign','className','fontSize','anchor'],
            'quote'=>['textAlign','className','anchor'],
            'group'=>['tagName','className','align','layout'],
            'columns'=>['verticalAlignment','isStackedOnMobile','className','align'],
            'column'=>['verticalAlignment','width','className'],
            'shortcode'=>[],
            'table'=>['hasFixedLayout','caption'],
            'buttons'=>['layout'],
            'button'=>['textAlign','width','tagName','type'],
            'separator'=>['opacity'],
            'query'=>['queryId','query','tagName','displayLayout','layout'],
            'post-template'=>['layout'],
            'post-title'=>['level','isLink','textAlign','linkTarget','rel'],
            'post-date'=>['format','isLink','textAlign'],
            'post-excerpt'=>['moreText','showMoreOnNewLine','excerptLength'],
            'query-no-results'=>[],
        ];
        // Raw HTML is an explicit application decision, never a way to execute archived code.
        if(function_exists('wp_kses_post')&&ConstructionSafety::html($text))$schemas['html']=[];
        // Shared presentation attributes have the same semantics across static blocks.
        $presentation=['className','anchor','align','backgroundColor','textColor','fontSize','fontFamily'];
        preg_match_all('~<!--\s+wp:([a-z0-9/-]+)(?:\s+(\{.*?\}))?\s*(/)?-->~s',$text,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
        foreach($matches as $m){
            $name=$m[1][0];if(str_starts_with($name,'core/'))$name=substr($name,5);
            if(!isset($schemas[$name])){$c['reasons'][]='No source block contract: '.$name;continue;}
            $raw=$m[2][0]??'';$attrs=$raw===''?[]:json_decode($raw,true);
            if(!is_array($attrs)){$c['reasons'][]='Invalid block attributes';continue;}
            $refs=[];
            foreach($attrs as $key=>$value){
                if(!in_array($key,array_merge($schemas[$name],$presentation),true)){$c['reasons'][]='No source attribute contract: '.$name.'.'.$key;continue;}
                if($name==='image'&&$key==='id'){
                    if(!is_int($value)||$value<1)$c['reasons'][]='Invalid image block identity';else $refs[]=['path'=>['id'],'type'=>'post','id'=>$value,'source_state'=>$state->imageState($value)];
                }elseif($name==='gallery'&&$key==='ids'){
                    if(!is_array($value)){$c['reasons'][]='Invalid gallery identities';continue;}
                    foreach($value as $i=>$id)if(!is_int($id)||$id<1)$c['reasons'][]='Invalid gallery identity';else $refs[]=['path'=>['ids',$i],'type'=>'post','id'=>$id,'source_state'=>$state->imageState($id)];
                }elseif($name==='image'&&$key==='url'){
                    $absolute=is_string($value)?$state->absoluteUrl($value):null;
                    $ref=$absolute!==null?PureReferenceClassifier::resolveImage($absolute,$state,$liveLookup):null;
                    if(!$ref||isset($attrs['id'])&&(int)$attrs['id']!==(int)$ref['id'])$c['reasons'][]='Unresolved/disagreeing block image URL';else $refs[]=['path'=>['url']]+$ref;
                }elseif($name==='image'&&$key==='style'){
                    $radius=is_array($value)?($value['border']['radius']??null):null;
                    $values=is_array($radius)?array_values($radius):[$radius];
                    $valid=is_array($value)&&array_keys($value)===['border']&&is_array($value['border'])&&array_keys($value['border'])===['radius'];
                    if(is_array($radius)&&array_diff(array_keys($radius),['topLeft','topRight','bottomLeft','bottomRight']))$valid=false;
                    foreach($values as $v)if(!is_string($v)||!preg_match('/^(?:0|[0-9]+(?:\.[0-9]+)?(?:px|em|rem|%|vh|vw))$/D',$v))$valid=false;
                    if(!$valid)$c['reasons'][]='Unclassified image style; original retained';
                }elseif($key==='layout'){
                    if(!is_array($value)||array_diff(array_keys($value),['type','orientation','justifyContent','flexWrap','contentSize','wideSize'])||array_filter($value,fn($v)=>!is_string($v)))$c['reasons'][]='Unknown layout behavior';
                }elseif($name==='query'&&$key==='query'){
                    $allowed=['perPage','pages','offset','postType','order','orderBy','author','search','exclude','sticky','inherit','taxQuery'];
                    if(!is_array($value)||array_diff(array_keys($value),$allowed)){$c['reasons'][]='Unknown query input';continue;}
                    if(!empty($value['author'])||!empty($value['exclude']))$c['reasons'][]='Query identity filter needs a recorded reference';
                    foreach($value as $q=>$v)if(!in_array($q,['exclude','taxQuery'],true)&&(is_array($v)||is_object($v)))$c['reasons'][]='Unknown structured query input';
                    if(isset($value['taxQuery'])){
                        if(!is_array($value['taxQuery'])||array_diff(array_keys($value['taxQuery']),['category','post_tag']))$c['reasons'][]='Unknown query taxonomy';
                        else foreach($value['taxQuery'] as $taxonomy=>$ids){
                            if(!is_array($ids)){$c['reasons'][]='Invalid query term list';continue;}
                            foreach($ids as $i=>$id)if(!is_int($id)||$id<1)$c['reasons'][]='Invalid query term identity';else $refs[]=['path'=>['query','taxQuery',$taxonomy,$i],'type'=>$taxonomy==='category'?'category':'tag','id'=>$id];
                        }
                    }
                    if(isset($value['postType'])&&!in_array($value['postType'],['post','page'],true))$c['reasons'][]='Query post type outside core content';
                }elseif($name==='query'&&$key==='displayLayout'){
                    if(!is_array($value)||array_diff(array_keys($value),['type','columns'])||array_filter($value,fn($v)=>!is_scalar($v)))$c['reasons'][]='Unknown query display layout';
                }elseif(is_array($value)||is_object($value))$c['reasons'][]='Unknown structured block attribute: '.$key;
                elseif(in_array($key,$presentation,true)&&!is_string($value))$c['reasons'][]='Invalid presentation attribute: '.$key;
            }
            if($refs)$c['json_spans'][]=['path'=>$path,'offset'=>$m[2][1],'length'=>strlen($raw),'literal'=>$raw,'value'=>$attrs,'references'=>$refs];
            $rest=substr_replace($rest,str_repeat(' ',strlen($m[0][0])),$m[0][1],strlen($m[0][0]));
        }
        // Closing comments carry no argument. Their type must still be known.
        $rest=preg_replace_callback('~<!--\s+/wp:([a-z0-9/-]+)\s*-->~',function($m)use($schemas){$name=str_starts_with($m[1],'core/')?substr($m[1],5):$m[1];return isset($schemas[$name])?str_repeat(' ',strlen($m[0])):$m[0];},$rest);
        return $rest;
    }
}

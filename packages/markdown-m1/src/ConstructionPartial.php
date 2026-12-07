<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Item-local application holds. Never alters originals or drops inventory. */
final class ConstructionPartial {
    public static function annotate(array $plan,array $kit): array {
        $pending=[];
        $add=static function(string $key,mixed $why)use(&$pending,$plan){
            if(!$why)return;
            $key=preg_replace('/^source:/','',$key);
            if(preg_match('/^operation:(\d+)$/D',$key,$m))$labels=['recorded:'.$m[1]];
            elseif(preg_match('/^(?:post|content|content-reference|attachment|image-reference):(\d+)$/D',$key,$m)){
                $labels=[];foreach(['shell','publish','entry-page','image','image-fields','document','document-save','menu-item'] as $kind)if(isset($plan['result_targets'][$kind.':'.$m[1]]))$labels[]=$kind.':'.$m[1];
                if(!$labels)$labels=['material:'.$key];
            }elseif(str_starts_with($key,'author:'))$labels=[$key];
            elseif($key==='acf'||$key==='member-settings')$labels=[$key];
            elseif(preg_match('/^(?:table|form|receipt):/',$key))$labels=[$key];
            else $labels=['material:'.$key];
            foreach($labels as $label)$pending[$label][]=$why;
        };
        foreach($plan['held'] as $key=>$why){
            if($key==='reference-review'){foreach($why as $target=>$reasons)$add((string)$target,$reasons);}
            else $add((string)$key,$why);
        }
        foreach(ConstructionReadiness::inspect($kit)['blocking'] as $key=>$why)$add((string)$key,$why);
        foreach($plan['tail'] as $e)if($e['state']==='attempting')$add('operation:'.$e['sequence'],'Source operation outcome unknown; original retained, no registration inferred');
        if(!empty($kit['interruptions']))$add('preservation-interruption',$kit['interruptions']);
        foreach($kit['unavailable_assets']??[] as $finding)$add('unavailable-asset:'.$finding['target'],$finding);
        foreach(ConstructionSafety::inspect($plan) as $key=>$why)$add((string)$key,$why);
        // Adapter-local page projections are not executed by this coordinator.
        // Combined content registration owns their membership/parent references.
        foreach(['tables'=>'table:','forms'=>'form:'] as $kind=>$prefix)foreach($plan[$kind]['held']??[] as $key=>$why)if(str_starts_with((string)$key,$prefix))$add((string)$key,$why);
        // Adapter plans already separate applicable records from held material.
        // Keep the findings, without vetoing every other group/member.
        if(isset($plan['acf']['held']['preparation'])){
            $reason=$plan['acf']['held']['preparation'];
            $add('acf',$reason);
            foreach($plan['tail'] as $entry){
                if($entry['state']!=='registered')continue;
                $contract=$entry['contract'];
                if(($contract['endpoint']??'')==='acf.import'||(($contract['endpoint']??'')==='wordpress.edit'&&!empty($contract['arguments']['body']['acf'])))
                    $add('operation:'.$entry['sequence'],$reason);
            }
        }
        elseif($plan['acf']['held']??[])$add('acf-material',$plan['acf']['held']);
        if($plan['members']['held']??[])$add('member-material',$plan['members']['held']);
        foreach($pending as $label=>$why)if(!isset($plan['result_targets'][$label]))$plan['result_targets'][$label]=['comparison'=>'not-yet-connected','skip'=>false];
        $plan['deferred']=$pending;
        return $plan;
    }
}

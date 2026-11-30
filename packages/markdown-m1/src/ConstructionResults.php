<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionPolicy.php';

/** Inventory fixed before side effects. Counts are operations, not documents. */
final class ConstructionResults {
    public static function targets(array $p): array {
        $items=[];
        $add=static function(string $label,string $comparison='not-yet-connected',bool $skip=false)use(&$items){
            if(isset($items[$label]))throw new \RuntimeException('Duplicate result target');
            $items[$label]=['comparison'=>$comparison,'skip'=>$skip];
        };
        if(!array_key_exists('authors',$p))$add('authors','author-identity-fields'); // previously prepared plans
        else foreach($p['authors'] as $id=>$author)$add('author:'.$id,'author-identity-fields');
        foreach($p['taxonomies'] as $t)if(in_array($t['taxonomy'],['category','post_tag','nav_menu'],true))$add(($t['taxonomy']==='nav_menu'?'menu:':'term:').$t['taxonomy'].':'.$t['term_id'],$t['taxonomy']==='nav_menu'?'menu-name':'term-fields');
        $early=array_filter($p['members']['settings']['wpmembers_settings']['user_pages']??[]);
        foreach($p['posts'] as $x){
            $id=(string)$x['ID'];
            switch($x['post_type']){
                case 'post':case 'page':$add('shell:'.$id,'post-shell-fields');$add((in_array($id,array_map('strval',$early),true)?'entry-page:':'publish:').$id,'rest-input-fields');break;
                case 'attachment':$add('image:'.$id,'media-bytes');$add('image-fields:'.$id,'rest-input-fields');break;
                case 'ozmd_document':$add('document:'.$id,'markdown-source');$add('document-save:'.$id,'markdown-source-title-status');break;
                case 'nav_menu_item':$add('menu-item:'.$id,'menu-item-relations');break;
            }
        }
        foreach($p['tables']['tables'] as $x)$add('table:'.$x['origin_id'],'table-export');
        foreach($p['forms']['forms'] as $x)$add('form:'.$x['origin_id'],'cf7-input-fields');
        if($p['acf']!==null)$add('acf','acf-definitions-values');
        if($p['members']!==null)$add('member-settings','member-definitions-values-restrictions');
        foreach($p['receipts'] as $e)$add('receipt:'.$e['result']['id'],'receipt-input-result');
        foreach($p['initial_receipts']['receipts']??[] as $item)$add('receipt:'.$item['origin_id'],'receipt-initial-state');
        foreach($p['tail'] as $e){
            $skip=$e['state']==='rejected';
            $comparison=$skip?'source-rejected':(ConstructionPolicy::all()['endpoints'][$e['contract']['endpoint']??'']['comparison']??'not-yet-connected');
            $add('recorded:'.$e['sequence'],$comparison,$skip);
            $body=$e['input']['body']??[];$title=$body['title']??$body['post_title']??$body['tablepress']['name']??'';
            if(is_string($title))$items['recorded:'.$e['sequence']]['title']=wp_strip_all_tags($title);
        }
        foreach($p['posts'] as $post)foreach($items as $label=>&$item)if(preg_match('/^(?:shell|publish|entry-page|image|image-fields|document|document-save|menu-item):'.preg_quote((string)$post['ID'],'/').'$/D',$label))$item['title']=wp_strip_all_tags((string)($post['post_title']??''));unset($item);
        return $items;
    }
    public static function summarize(array $ledger,array $expected): array {
        if(($ledger['schema']??'')!=='owr-construction-results-1'||($ledger['policy_sha256']??'')!==ConstructionPolicy::fingerprint()||($ledger['unit']??'')!=='operation'||!is_array($ledger['items']??null))throw new \RuntimeException('Result ledger contract differs');
        if(array_diff_key($expected,$ledger['items'])||array_diff_key($ledger['items'],$expected))throw new \RuntimeException('Result inventory differs; missing targets cannot count as success');
        $out=['unit'=>'operation','total'=>count($expected),'registered'=>0,'unattempted'=>0,'outcome_unknown'=>0,'skipped'=>0,'verified'=>0,'verification_pending'=>0,'mismatch'=>0,'verification_error'=>0];
        foreach($expected as $label=>$target){
            $row=$ledger['items'][$label];$r=$row['registration']??'';$v=$row['verification']??'';
            if(($row['comparison']??'')!==$target['comparison'])throw new \RuntimeException('Changed comparison condition');
            if($target['skip']){if($r!=='skipped'||$v!=='not-applicable')throw new \RuntimeException('Source rejection was executed');$out['skipped']++;continue;}
            $key=match($r){'pending'=>'unattempted','attempting','outcome_unknown'=>'outcome_unknown','registered'=>'registered',default=>throw new \RuntimeException('Invalid registration state')};$out[$key]++;
            $key=match($v){'pending'=>'verification_pending','matched'=>'verified','mismatch'=>'mismatch','error'=>'verification_error',default=>throw new \RuntimeException('Invalid verification state')};
            if($v!=='pending'&&$r!=='registered')throw new \RuntimeException('Unregistered target claimed verification');
            if($v==='matched'&&$target['comparison']==='not-yet-connected')throw new \RuntimeException('No connected comparison');
            $out[$key]++;
        }
        return $out;
    }
}

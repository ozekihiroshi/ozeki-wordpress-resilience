<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionInitialReferences.php';
require_once __DIR__.'/ConstructionSourceAssessment.php';
require_once __DIR__.'/ReferenceState.php';
require_once __DIR__.'/PureReferenceClassifier.php';

/** Preservation-time enrichment. All inputs are saved facts, never destination
 * state. Originals stay immutable; reviewed contracts are separately bound. */
final class ConstructionReferenceReview {
    public const SCHEMA='owr-reference-review-1';
    private static function registrationValue(mixed $value): bool {
        return $value===['method'=>'markdown.editor']||(is_array($value)&&($value['method']??null)==='markdown.import'&&ConstructionSourceAssessment::markdownImportFilename($value['filename']??null)&&count($value)===2);
    }
    /** Reasons owned by the parser being rerun. Unknown and safety reasons are
     * deliberately not cleared, nor are evidence/registration conflicts. */
    private static function syntaxReason(string $reason): bool {
        foreach(['No source block contract: ','No source attribute contract: ','Unknown structured block attribute: ','Invalid presentation attribute: ','Unclassified local URL context: ','Unresolved source image: '] as $prefix)if(str_starts_with($reason,$prefix))return true;
        return in_array($reason,[
            'Invalid block attributes','Invalid image block identity','Invalid gallery identities','Invalid gallery identity',
            'Unresolved/disagreeing block image URL','Unknown layout behavior','Unknown query input','Query identity filter needs a recorded reference',
            'Unknown structured query input','Unknown query taxonomy','Invalid query term list','Invalid query term identity','Query post type outside core content','Unknown query display layout',
            'Ambiguous indented or escaped Markdown context requires a source syntax contract','Non-numeric form/document alias needs a source identity contract',
            'Image URL and attachment class disagree','Unclassified content reference or execution syntax',
            'Code-bearing Markdown image syntax needs a source context contract',
        ],true);
    }
    /** Read-only source acquisition. Never invoked by a reconstruction reader.
     * Changed/deleted source objects cannot annotate an older baseline. */
    public static function observeSource(array $packet): array {
        $e=['source'=>$packet['manifest']['source_url']??'', 'initial_sha256'=>hash('sha256',$packet['files'][ConstructionInitialReferences::PATH]??''),'links'=>[],'registrations'=>[]];
        if($e['source']!==home_url()||!function_exists('get_post')||!function_exists('get_permalink')||!function_exists('get_post_meta'))return $e;
        $initial=ConstructionInitialReferences::read($packet['files']);
        $data=json_decode($packet['files']['content.json'],true,512,JSON_THROW_ON_ERROR);
        foreach($data['tables']['posts']??[] as $saved){
            $id=(int)$saved['ID'];$material=$initial['contents'][(string)$id]??null;
            if(!$material)continue;
            $live=get_post($id,ARRAY_A);if(!$live)continue;
            foreach(['post_type','post_status','post_name','post_date_gmt','post_modified_gmt'] as $field)if(isset($saved[$field])&&($live[$field]??null)!==$saved[$field])continue 2;
            $input=$saved['post_type']==='ozmd_document'?['source_text'=>get_post_meta($id,'_ozmd_source',true)]:['content'=>$live['post_content'],'excerpt'=>$live['post_excerpt']];
            if($input!==$material['input'])continue;
            $url=get_permalink($id);
            if(is_string($url)&&$url!=='')$e['links'][$url]=['type'=>'post-url','id'=>$id,'source_input_sha256'=>$material['input_sha256']];
            if($saved['post_type']==='ozmd_document'&&!isset($material['contract']['registration'])){
                $filename=get_post_meta($id,'_ozmd_original_filename',true);
                if($filename===''||ConstructionSourceAssessment::markdownImportFilename($filename))$e['registrations'][(string)$id]=['input_sha256'=>$material['input_sha256'],'value'=>$filename===''?['method'=>'markdown.editor']:['method'=>'markdown.import','filename'=>$filename]];
            }
        }
        // Reuse the bounded source redirect observer. Only an explicit 301/308
        // to an observed, unchanged source object's canonical permalink counts.
        $context=['media'=>$initial['media'],'links'=>$e['links'],'offline'=>true,'observe_redirects'=>true];
        foreach($initial['contents']??[] as $material){
            $found=['spans'=>[],'reasons'=>[],'references'=>[]];
            ConstructionEmbeds::withSourceContext($context,static function()use($material,&$found){foreach($material['input'] as $field=>$text)ConstructionEmbeds::capture($text,[$field],$found,$field==='source_text'?'markdown':'html');});
            foreach($found['spans'] as $span)if(isset($span['source_redirect'])&&$span['type']==='post-url'){
                $target=$initial['contents'][(string)$span['id']]??null;
                $url=$span['literal'];
                if(str_starts_with($url,'//'))$url=wp_parse_url(home_url(),PHP_URL_SCHEME).':'.$url;
                elseif(str_starts_with($url,'/')){$home=wp_parse_url(home_url());$url=$home['scheme'].'://'.$home['host'].(isset($home['port'])?':'.$home['port']:'').$url;}
                if($target)$e['links'][$url]=['type'=>'post-url','id'=>$span['id'],'source_input_sha256'=>$target['input_sha256'],'source_redirect'=>$span['source_redirect']];
            }
        }
        return $e;
    }
    public static function binding(array $packet,array $journal): string {
        return ConstructionContract::hash(['anchor'=>$packet['construction_anchor'],'journal'=>$journal]);
    }
    private static function refs(array $c): array {
        $r=array_merge($c['references']??[],$c['spans']??[]);
        foreach($c['json_spans']??[] as $span)$r=array_merge($r,$span['references']);
        if(!empty($c['target']))$r[]=$c['target'];
        return $r;
    }
    private static function key(array $r): string {
        $type=$r['type'];
        if($type==='post-url'||$type==='cf7-hash'||str_starts_with($type,'image-url:'))$type='post';
        return $type.':'.$r['id'];
    }
    private static function missing(array $c,array $available): array {
        $why=$c['reasons']??[];
        if(($c['coverage']??'')!=='complete'&&!$why)$why[]='incomplete_contract';
        foreach(self::refs($c) as $ref){
            if(($ref['type']??'')==='wordpress-url'&&($ref['id']??'')==='admin')continue;
            if(!isset($available[self::key($ref)]))$why[]='reference_material_not_recorded:'.self::key($ref);
        }
        return array_values(array_unique($why));
    }
    private static function extend(array $c,array $context): array {
        $sourceUrl=is_string($context['source_url']??null)&&$context['source_url']!==''?$context['source_url']:(function_exists('home_url')?(string)home_url():'');
        $state=(new ReferenceState(
            sourceUrl:$sourceUrl,
            media:is_array($context['media']??null)?$context['media']:[],
            links:is_array($context['links']??null)?$context['links']:[],
            navigation:is_array($context['navigation']??null)?$context['navigation']:[],
            formHashes:is_array($context['form_hashes']??null)?$context['form_hashes']:[],
        ))->applyOperations(is_array($context['recorded_operations']??null)?$context['recorded_operations']:[]);
        return self::extendWithState($c,$state);
    }
    /** Pure re-evaluation against an explicit immutable point-in-time ReferenceState. */
    public static function extendWithState(array $c,ReferenceState $state): array {
        // Only known input languages have an acquisition rule. Other adapters
        // retain their contract and still receive the dependency check.
        $texts=[];$endpoint=$c['endpoint']??'';
        if($endpoint==='members.settings'&&($c['arguments']['body']['wpmem_admin_a']??'')==='update_settings')return ConstructionPluginContract::memberPageUrls($c,$state->links);
        if($endpoint==='members.profile'&&ConstructionPluginContract::emptyApplicationPasswordControl($c['arguments']['body']??[])){
            $c['reasons']=array_values(array_filter($c['reasons']??[],static fn($why)=>$why!=='Unclassified input field: new_application_password_name'));
            $c['coverage']=$c['reasons']?'incomplete':'complete';return $c;
        }
        if($endpoint==='/contact-form-7/v1/contact-forms'){
            // Recheck unchanged captured input, never current form settings.
            $c['reasons']=array_values(array_filter($c['reasons']??[],static fn($why)=>$why!=='safety:form_setting_requires_review'));
            foreach(ConstructionSafety::form($c['arguments']) as $why)$c['reasons'][]='safety:'.$why;
            $c['reasons']=array_values(array_unique($c['reasons']));$c['coverage']=$c['reasons']?'incomplete':'complete';
            return $c;
        }
        if($endpoint==='initial-content')foreach(['content','excerpt','source_text'] as $field){
            if(isset($c['arguments'][$field]))$texts[]=[$c['arguments'][$field],[$field],$field==='source_text'?'markdown':'html'];
        }
        elseif(in_array($endpoint,['/wp/v2/posts','/wp/v2/pages'],true))foreach(['content','excerpt'] as $field){
            if(isset($c['arguments'][$field]))$texts[]=[$c['arguments'][$field],[$field],'html'];
        }
        elseif($endpoint==='wordpress.edit'&&isset($c['arguments']['body']['ozmd_source']))$texts[]=[$c['arguments']['body']['ozmd_source'],['body','ozmd_source'],'markdown'];
        if(in_array($endpoint,['tablepress.import','tablepress.save'],true))foreach($c['arguments']['table_material']['data']??[] as $row=>$cells)foreach($cells as $column=>$cell)if(is_string($cell))$texts[]=[$cell,['table_material','data',$row,$column],'html'];
        if(!$texts)return $c;
        // A later operation can contain observed references absent from an older
        // initial inventory. Reuse that evidence only at its exact input span;
        // missing target materials are still checked separately by missing().
        $localLinks=$state->links;$localHashes=$state->formHashes;
        foreach($c['spans']??[] as $span){
            if(($span['type']??'')!=='post-url')continue;
            $text=null;foreach($texts as [$value,$path,$format])if(($span['path']??null)===$path){$text=$value;break;}
            $literal=$span['literal']??null;$offset=$span['offset']??null;$length=$span['length']??null;$id=$span['id']??null;
            if(!is_string($text)||!is_string($literal)||$literal===''||!is_int($offset)||$offset<0||!is_int($length)||$length!==strlen($literal)||!is_int($id)||$id<1||substr($text,$offset,$length)!==$literal){
                $c['reasons'][]='reference_evidence_conflict';continue;
            }
            // Root-relative literals resolve against the recorded source origin
            // from ReferenceState::$sourceUrl, never live home_url().
            $url=$state->absoluteUrl(html_entity_decode($literal,ENT_QUOTES|ENT_HTML5,'UTF-8'))??html_entity_decode($literal,ENT_QUOTES|ENT_HTML5,'UTF-8');
            $ref=['type'=>'post-url','id'=>$id]+array_intersect_key($span,array_flip(['url_query']));$known=$localLinks[$url]??null;
            if($known!==null&&(($known['type']??null)!=='post-url'||($known['id']??null)!==$id)){
                $c['reasons'][]='reference_evidence_conflict';continue;
            }
            $localLinks[$url]=$ref;
        }
        foreach($c['spans']??[] as $span)if(($span['type']??'')==='cf7-hash'&&isset($span['source_hash']))$localHashes[$span['source_hash']]=(int)$span['id'];
        $localState=$state->withLinks($localLinks)->withFormHashes($localHashes);
        $found=['spans'=>[],'references'=>[],'reasons'=>[]];
        // Strictly pure classification: $liveLookup is null (zero DB/HTTP/journal reads).
        foreach($texts as [$text,$path,$format])$found=PureReferenceClassifier::classify($text,$path,$localState,$format,null,$found);
        foreach(['spans','json_spans'] as $field)foreach($found[$field]??[] as $new){
            $same=array_filter($c[$field]??[],static fn($old)=>$old['path']===$new['path']&&$old['offset']===$new['offset']);
            if($same){
                $old=reset($same);
                if(!self::sameRecordedSpan($old,$new)){$c['reasons'][]='reference_evidence_conflict';}
            }else $c[$field][]=$new;
        }
        $coveredUrls=[];
        foreach($found['spans']??[] as $span){
            $lit=(string)($span['literal']??'');if($lit==='')continue;
            $coveredUrls[]=$lit;$abs=$localState->absoluteUrl($lit);if($abs!==null)$coveredUrls[]=$abs;
        }
        $c['reasons']=array_values(array_filter($c['reasons']??[],static function($why)use($coveredUrls){
            if(str_starts_with($why,'Unclassified local URL context: ')){
                $u=substr($why,strlen('Unclassified local URL context: '));
                $base=explode('#',$u,2)[0];
                return !in_array($u,$coveredUrls,true)&&!in_array($base,$coveredUrls,true);
            }
            return !self::syntaxReason($why);
        }));
        $c['reasons']=array_values(array_unique(array_merge($c['reasons'],$found['reasons'])));
        $c['coverage']=$c['reasons']?'incomplete':'complete';
        return $c;
    }
    private static function sameRecordedSpan(array $old,array $new): bool {
        $normRef=static function(array $ref): array {
            if((($ref['type']??'')==='post'||str_starts_with((string)($ref['type']??''),'image-url:'))&&!array_key_exists('source_state',$ref))$ref['source_state']='live';
            return $ref;
        };
        foreach(['literal','length','type','id','value','url_query'] as $key)if(($old[$key]??null)!==($new[$key]??null))return false;
        if(array_key_exists('references',$old)||array_key_exists('references',$new)){
            $a=array_map($normRef,$old['references']??[]);$b=array_map($normRef,$new['references']??[]);
            if($a!==$b)return false;
        }
        return true;
    }
    /**
     * Each entry retains its immutable owner input. Only overlapping updates
     * of one identity compete. Store the source's explicit replay instructions
     * separately; no clock or live owner lookup at the destination.
     */
    private static function writePlan(array $entries,int $through): array {
        $targets=[];
        foreach ($entries as $e) {
            $seq=$e['sequence'];
            $order=$e['result']['write_order']??null;
            if ($seq<=$through || !$order || $e['state']!=='registered' || $e['contract']['coverage']!=='complete') continue;
            $targets[$order['target']][$seq]=$order;
        }
        $plan=[];
        foreach ($targets as $target=>$rows) {
            $groups=[];$end=0;
            foreach ($rows as $seq=>$row) {
                if ($seq>$end) $groups[]=[];
                $groups[count($groups)-1][$seq]=$row;
                $end=max($end,$row['overlap_through']);
            }
            foreach ($groups as $group) {
                if (count($group)<2) continue;
                $slots=array_keys($group);
                uasort($group,static fn($a,$b)=>$a['marks']['main']<=>$b['marks']['main']);
                $last=[];$index=0;
                foreach ($group as $origin=>$row) {
                    $slot=$slots[$index++];
                    $step=['origin'=>$origin,'retain'=>[]];
                    foreach ($row['marks'] as $part=>$stamp) {
                        if (isset($last[$part]) && $stamp<$last[$part]) {
                            // The earlier replay step has already set this
                            // component to its later value. Do not undo it.
                            if (str_starts_with($target,'table:') && in_array($part,['options','visibility'],true))
                                $step['retain'][]=$part;
                            elseif (str_starts_with($part,'acf:')) $step['retain'][]=$part;
                        }
                        $last[$part]=max($stamp,$last[$part]??0);
                    }
                    if ($slot!==$origin || $step['retain']) $plan[$slot]=$step;
                }
            }
        }
        return $plan;
    }

    private static function orderedTail(array $tail,array $plan): array {
        if (!$plan) return $tail;
        $bySequence=array_column($tail,null,'sequence');
        foreach ($tail as &$entry) {
            $slot=$entry['sequence'];
            if (!isset($plan[$slot])) continue;
            $step=$plan[$slot];
            $entry=$bySequence[$step['origin']];
            $entry['observation_sequence']=$entry['sequence'];
            $entry['sequence']=$slot;
            $entry['previous']=$slot-1;
            if (!$step['retain']) continue;
            $c=&$entry['contract'];
            foreach ($step['retain'] as $part) {
                if (str_starts_with($part,'acf:')) {
                    $key=substr($part,4);
                    unset($c['arguments']['body']['acf'][$key]);
                    $c['references']=array_values(array_filter($c['references'],static fn($r)=>array_slice($r['path'],0,3)!==['body','acf',$key]));
                } else {
                    unset($c['arguments']['body']['tablepress'][$part],$c['arguments']['table_material'][$part]);
                    foreach (['body','table_material'] as $place) {
                        if ($place==='body') $table=&$c['arguments']['body']['tablepress'];
                        else $table=&$c['arguments']['table_material'];
                        $table['inherit']=array_values(array_diff(['options','visibility'],array_keys($table)));
                        unset($table);
                    }
                }
            }
            $entry['contract_sha256']=ConstructionContract::hash($c);
            unset($c);
        }
        unset($entry);
        return $tail;
    }

    public static function run(array $packet,array $journal,?array $sourceObservation=null): array {
        $files=$packet['files'];$d=json_decode($files['content.json'],true,512,JSON_THROW_ON_ERROR);
        $initial=ConstructionInitialReferences::read($files);$available=[];
        foreach($d['tables']['posts']??[] as $post)if(!isset($post['post_status'])||in_array($post['post_status'],['publish','private','inherit'],true))$available['post:'.$post['ID']]=true;
        foreach($d['tables']['users']??[] as $user)$available['user:'.$user['ID']]=true;
        foreach($d['membership']['users']??[] as $id=>$member){
            $user=$member['user']??[];
            if((int)$id>0&&(string)($user['ID']??'')===(string)$id)$available['user:'.$id]=true;
        }
        if(isset($files['construction/authors.json'])){
            $authors=json_decode($files['construction/authors.json'],true);
            foreach($authors['users']??[] as $id=>$user)$available['user:'.$id]=true;
        }
        foreach($d['tables']['term_taxonomy']??[] as $term){$type=$term['taxonomy']==='post_tag'?'tag':$term['taxonomy'];$available[$type.':'.$term['term_id']]=true;}
        $tables=json_decode($d['options']['tablepress_tables']??'{}',true);
        foreach($tables['table_post']??[] as $id=>$post)if(isset($available['post:'.$post]))$available['table:'.$id]=true;
        $navigation=$initial['navigation']??[];
        $sourceUrl=(string)($packet['manifest']['source_url']??'');
        // Source-side acquisition only. Loading a kit never runs this review.
        if(function_exists('home_url')&&$sourceUrl===home_url())$navigation+=ConstructionEmbeds::navigation();
        $links=$initial['links']??[];
        $sourceObservation??=self::observeSource($packet);
        if(($sourceObservation['source']??null)!==$sourceUrl||($sourceObservation['initial_sha256']??'')!==hash('sha256',$files[ConstructionInitialReferences::PATH]??''))throw new \RuntimeException('Source observation binding differs');
        foreach($sourceObservation['links']??[] as $url=>$ref){
            $material=$initial['contents'][(string)($ref['id']??'')]??null;
            if(!$material||($ref['type']??'')!=='post-url'||($ref['source_input_sha256']??null)!==$material['input_sha256'])throw new \RuntimeException('Source observation material differs');
            $value=['type'=>'post-url','id'=>$ref['id']];
            if(isset($ref['source_redirect'])){
                $redirect=$ref['source_redirect'];$target=$sourceObservation['links'][$redirect['location']??'']??null;
                if(!in_array($redirect['status']??null,[301,308],true)||!$target||$target['id']!==$ref['id']||isset($target['source_redirect']))throw new \RuntimeException('Source redirect observation differs');
                $value['source_redirect']=$redirect;
            }
            if(isset($links[$url])&&$links[$url]!==$value)throw new \RuntimeException('Source reference inventory conflicts');
            $links[$url]=$value;
        }
        // Build the immutable initial timeline state. All subsequent evaluations
        // are strictly pure and advance via $state = $state->applyOperation($e).
        $state=ReferenceState::fromInitial($sourceUrl,$initial,$links,$navigation);
        $r=['schema'=>self::SCHEMA,'binding'=>self::binding($packet,$journal),'before'=>[],'additions'=>[],'after'=>[],'initial'=>[],'operations'=>[],'scope'=>'known content syntax and recorded reference identities; not a guarantee of normal registration'];
        $r['source_observation']=$sourceObservation;
        $order=self::writePlan($journal['entries'],$packet['construction_anchor']['through']);
        if ($order) $r['write_plan']=$order;
        $review=function(string $key,array $c)use(&$r,&$available,&$state){
            $r['before'][$key]=self::missing($c,$available);$next=self::extendWithState($c,$state);
            $r['after'][$key]=self::missing($next,$available);
            if($next!==$c){
                $oldRefs=array_map([ConstructionContract::class,'hash'],self::refs($c));
                $added=array_values(array_filter(self::refs($next),static fn($ref)=>!in_array(ConstructionContract::hash($ref),$oldRefs,true)));
                if($added)$r['before'][$key][]='reference_capture_incomplete';
                $form=in_array($c['endpoint']??'',['/contact-form-7/v1/contact-forms','members.profile','members.settings'],true);
                $r['additions'][]=['target'=>$key,'method'=>$form?'shared-source-input-contract-review-v1':'known-syntax-and-preserved-reference-inventory-v1','evidence'=>$form?'unchanged captured input and shared source input contract':'initial media/links, preceding registration results, or exact source WordPress admin_url','original_contract_sha256'=>ConstructionContract::hash($c),'added'=>$added];
                return ['original_contract_sha256'=>ConstructionContract::hash($c),'contract'=>$next,'contract_sha256'=>ConstructionContract::hash($next)];
            }
            return null;
        };
        foreach($initial['contents']??[] as $id=>$material){
            if(ConstructionContract::hash($material['input'])!==$material['input_sha256']||ConstructionContract::hash($material['contract'])!==$material['contract_sha256'])throw new \RuntimeException('Changed preservation input');
            $patch=$review('content:'.$id,$material['contract']);
            $registration=$sourceObservation['registrations'][(string)$id]??null;
            if($registration&&!isset($material['contract']['registration'])){
                if(($registration['input_sha256']??null)!==$material['input_sha256']||!isset($material['input']['source_text']))throw new \RuntimeException('Registration observation differs');
                $value=$registration['value'];
                if(!self::registrationValue($value))throw new \RuntimeException('Invalid observed registration route');
                $patch??=['original_contract_sha256'=>$material['contract_sha256'],'contract'=>$material['contract']];
                $patch['contract']['registration']=$value;$patch['contract_sha256']=ConstructionContract::hash($patch['contract']);
                $patch['registration_observation']=$registration;
                $r['additions'][]=['target'=>'content:'.$id,'method'=>'unchanged-source-markdown-registration-v1','evidence'=>$registration,'added'=>['registration'=>$value]];
            }
            if($patch)$r['initial'][(string)$id]=$patch;
        }
        foreach($d['tables']['posts']??[] as $post)if(in_array($post['post_type']??'',['post','page','ozmd_document'],true)&&in_array($post['post_status']??'',['publish','private'],true)&&!isset($initial['contents'][(string)$post['ID']])){
            $key='content:'.$post['ID'];$r['before'][$key]=$r['after'][$key]=['initial_content_contract_not_recorded'];
        }
        foreach($journal['entries'] as $e){
            if($e['sequence']<=$packet['construction_anchor']['through']||$e['state']!=='registered')continue;
            $key='operation:'.$e['sequence'];$patch=$review($key,$e['contract']);$contract=$patch['contract']??$e['contract'];
            $outputs=$e['outputs']??[];$observed=ConstructionContract::observedOutputs($contract,$e['result'],true);
            $targetConflict=$observed&&!empty($contract['target'])&&($contract['result_mode']??'update')!=='create'&&(string)$contract['target']['id']!==(string)$observed[0]['id'];
            if($targetConflict)$r['after'][$key][]='registration_identity_conflict';
            if(!$outputs&&$observed&&!$targetConflict&&$contract['coverage']==='complete'){
                $patch??=['original_contract_sha256'=>ConstructionContract::hash($e['contract']),'contract'=>$contract,'contract_sha256'=>ConstructionContract::hash($contract)];
                $patch['outputs']=$observed;$patch['result_sha256']=ConstructionContract::hash($e['result']);$outputs=$observed;
                $r['before'][$key][]='registration_identity_not_recorded';
                $r['additions'][]=['target'=>$key,'method'=>'recorded-normal-registration-result-v1','evidence'=>'operation result, unchanged','added'=>$observed];
            }elseif($outputs&&$observed!==$outputs)$r['after'][$key][]='registration_identity_conflict';
            if(count($outputs)!==(($contract['output_type']??null)===null?0:1))$r['after'][$key][]='registration_identity_not_recorded';
            if($patch)$r['operations'][(string)$e['sequence']]=$patch;
            foreach($outputs as $out)$available[self::key($out)]=true;
            // Advance the immutable timeline state AFTER evaluating operation $e
            // (passing $outputs if supplemented by this review).
            $state=$state->applyOperation($outputs&&empty($e['outputs'])?(['outputs'=>$outputs]+$e):$e);
            if(($e['contract']['endpoint']??'')==='wordpress.media-delete'&&!empty($e['result']['response']['deleted']))unset($available['post:'.$e['contract']['target']['id']]);
        }
        foreach ($initial['invalid_sections']??[] as $section) {
            $r['before']['initial:'.$section]=$r['after']['initial:'.$section]=['invalid_initial_reference_section'];
        }
        $r['state']=array_filter($r['after'])?'incomplete':'complete';
        return $r;
    }
    public static function effective(array $kit,array $review): array {
        $packet=['construction_anchor'=>$kit['anchor']];
        if(($review['schema']??'')!==self::SCHEMA||($review['binding']??'')!==self::binding($packet,$kit['journal']))throw new \RuntimeException('Reference review binding differs');
        $apply=static function(array $c,array $patch): array {
            if(ConstructionContract::hash($c)!==$patch['original_contract_sha256']||ConstructionContract::hash($patch['contract'])!==$patch['contract_sha256'])throw new \RuntimeException('Reference supplement differs');
            if($c['arguments']!==$patch['contract']['arguments'])throw new \RuntimeException('Reference supplement changed original arguments');
            $allowed=array_fill_keys(['spans','json_spans','reasons','coverage'],true);
            if(isset($patch['registration_observation'])){
                $e=$patch['registration_observation'];$value=$e['value']??null;
                if(isset($c['registration'])||!isset($c['arguments']['source_text'])||($e['input_sha256']??null)!==ConstructionContract::hash($c['arguments'])||$value!==($patch['contract']['registration']??null)||!self::registrationValue($value))throw new \RuntimeException('Invalid registration supplement');
                $allowed['registration']=true;
            }
            if(array_diff_key($c,$allowed)!==array_diff_key($patch['contract'],$allowed))throw new \RuntimeException('Reference supplement changed registration semantics');
            return $patch['contract'];
        };
        $initial=ConstructionInitialReferences::read($kit['files']);
        foreach($review['initial'] as $id=>$patch){$initial['contents'][$id]['contract']=$apply($initial['contents'][$id]['contract'],$patch);$initial['contents'][$id]['contract_sha256']=$patch['contract_sha256'];}
        $tail=$kit['tail'];foreach($tail as &$e)if(isset($review['operations'][$e['sequence']])){
            $patch=$review['operations'][$e['sequence']];$e['contract']=$apply($e['contract'],$patch);$e['contract_sha256']=$patch['contract_sha256'];
            if(isset($patch['outputs'])){
                if(!empty($e['outputs'])||ConstructionContract::hash($e['result'])!==$patch['result_sha256']||ConstructionContract::outputs($e['contract'],$e['result'],true)!==$patch['outputs'])throw new \RuntimeException('Supplement differs from recorded registration result');
                $e['outputs']=$patch['outputs'];$e['completion_sha256']=ConstructionContract::hash([$e['state'],$e['result'],$e['outputs']]);
            }
        }unset($e);
        $plan=$review['write_plan']??[];
        if ($plan!==self::writePlan($kit['journal']['entries'],$kit['anchor']['through'])) throw new \RuntimeException('Source write order differs');
        return ['initial'=>$initial,'tail'=>self::orderedTail($tail,$plan)];
    }
}

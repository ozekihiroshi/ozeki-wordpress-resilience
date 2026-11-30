<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;
require_once __DIR__.'/ConstructionBlocks.php';

/** Source-time syntax classification. The follower only substitutes recorded spans. */
final class ConstructionEmbeds {
    public static function navigation(): array {
        return function_exists('admin_url')?[admin_url()=>['type'=>'wordpress-url','id'=>'admin']]:[];
    }
    private static array $sourceContext=[];
    private static array $redirectObservations=[];
    public static function withSourceContext(array $context,callable $fn): mixed {
        $before=self::$sourceContext;self::$sourceContext=$context;
        try{return $fn();}finally{self::$sourceContext=$before;}
    }
    /** Mask literal examples without changing byte offsets or the preserved source. */
    private static function markdownLiterals(string $text): string {
        $fence=null;$offset=0;
        foreach(preg_split('/(?<=\n)/',$text) as $line){
            if($fence!==null){
                $text=substr_replace($text,preg_replace('/[^\r\n]/',' ',$line),$offset,strlen($line));
                if(preg_match('/^ {0,3}'.preg_quote($fence[0],'/').'{'.$fence[1].',}[ \t]*\r?\n?$/D',$line))$fence=null;
            }elseif(preg_match('/^ {0,3}(`{3,}|~{3,})([^\r\n]*)/',$line,$m)&&($m[1][0]!=='`'||!str_contains($m[2],'`'))){
                $fence=[$m[1][0],strlen($m[1])];$text=substr_replace($text,preg_replace('/[^\r\n]/',' ',$line),$offset,strlen($line));
            }
            $offset+=strlen($line);
        }
        return preg_replace_callback('/(?<![`\\\\])(`+)(?!`)(.*?)(?<!`)\\1(?!`)/s',static fn($m)=>preg_replace('/[^\r\n]/',' ',$m[0]),$text);
    }
    public static function observeMedia(): array {
        $media=[];
        if(function_exists('get_posts')&&function_exists('wp_get_attachment_metadata'))foreach(get_posts(['post_type'=>'attachment','post_status'=>'inherit','numberposts'=>-1,'fields'=>'ids']) as $id){
            $values=['image-url:full'=>wp_get_attachment_url($id)];$metadata=wp_get_attachment_metadata($id);
            foreach($metadata['sizes']??[] as $size=>$unused){$r=wp_get_attachment_image_src($id,$size);if($r)$values['image-url:'.$size]=$r[0];}
            $media[(string)$id]=$values;
        }
        return $media;
    }
    public static function capture(string $text,array $path,array &$contract,string $format='html'): void {
        if(self::$sourceContext){self::captureObserved($text,$path,$contract,$format);return;}
        // One observation per input, shared by every image/attribute/link in it.
        self::withSourceContext(['media'=>self::observeMedia()],function()use($text,$path,&$contract,$format){self::captureObserved($text,$path,$contract,$format);});
    }
    public static function captureMany(array $texts,array &$contract): void {
        $capture=static function()use($texts,&$contract){foreach($texts as [$text,$path,$format])self::captureObserved($text,$path,$contract,$format);};
        if(self::$sourceContext){$capture();return;}
        self::withSourceContext(['media'=>self::observeMedia()],$capture);
    }
    private static function captureObserved(string $text,array $path,array &$contract,string $format): void {
        $rest=$format==='html'?ConstructionBlocks::capture($text,$path,$contract):self::markdownLiterals($text);
        if($format==='markdown'&&(preg_match('/\\\\`/',$rest)||preg_match('/^(?: {4,}|\t).*\]\(/m',$rest)))$contract['reasons'][]='Ambiguous indented or escaped Markdown context requires a source syntax contract';
        $pattern='~\[(ozeki_markdown_document|table|contact-form-7)\s+id=(?:"([A-Za-z0-9_-]+)"|\'([A-Za-z0-9_-]+)\'|([A-Za-z0-9_-]+))(?:\s+title="[^"\[\]]*")?\s*/?\]~';
        preg_match_all($pattern,$rest,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
        foreach($matches as $match){
            $tag=$match[1][0];$part=null;foreach([2,3,4] as $i)if(isset($match[$i])&&$match[$i][0]!==''){$part=$match[$i];break;}
            [$id,$offset]=$part;$type=$tag==='table'?'table':'post';
            if($tag==='contact-form-7'&&isset(self::$sourceContext['form_hashes'][$id])){
                $contract['spans'][]=['path'=>$path,'offset'=>$offset,'length'=>strlen($id),'literal'=>$id,'type'=>'cf7-hash','id'=>(int)self::$sourceContext['form_hashes'][$id],'source_hash'=>$id];
                $rest=substr_replace($rest,str_repeat(' ',strlen($match[0][0])),$match[0][1],strlen($match[0][0]));continue;
            }
            // CF7 itself tries its hash identity before the numeric legacy ID.
            if($tag==='contact-form-7'&&empty(self::$sourceContext['offline'])&&function_exists('wpcf7_get_contact_form_by_hash')){
                $form=wpcf7_get_contact_form_by_hash($id);
                if($form&&$form->hash(strlen($id))===$id){
                    $contract['spans'][]=['path'=>$path,'offset'=>$offset,'length'=>strlen($id),'literal'=>$id,'type'=>'cf7-hash','id'=>$form->id(),'source_hash'=>$id];
                    $rest=substr_replace($rest,str_repeat(' ',strlen($match[0][0])),$match[0][1],strlen($match[0][0]));continue;
                }
            }
            if($type==='post'&&!ctype_digit($id)){$contract['reasons'][]='Non-numeric form/document alias needs a source identity contract';continue;}
            $contract['spans'][]=['path'=>$path,'offset'=>$offset,'length'=>strlen($id),'literal'=>$id,'type'=>$type,'id'=>$type==='post'?(int)$id:$id];
            $rest=substr_replace($rest,str_repeat(' ',strlen($match[0][0])),$match[0][1],strlen($match[0][0]));
        }
        // Unsupported shortcode tokens are opaque original text. Never guess
        // their ID/URL semantics or reject a host document for their presence.
        // Known tags remain visible to the supported-reference checks.
        $rest=preg_replace_callback('~(?<![!\[])\\[/?([A-Za-z_][A-Za-z0-9_-]*)(?=[\\s/\\]])(?:"[^"\\r\\n]*"|\'[^\'\\r\\n]*\'|[^\\]"\'\\r\\n])*\\](?![:(])~',static function($m){
            return in_array($m[1],['ozeki_markdown_document','table','contact-form-7'],true)?$m[0]:str_repeat(' ',strlen($m[0]));
        },$rest);
        $patterns=$format==='markdown'?['~!\[[^\]\r\n]*\]\(([^\s)]+)\)~']:['~<img\b[^>]*?\bsrc="([^"\s]+)"[^>]*>~i',"~<img\\b[^>]*?\\bsrc='([^'\\s]+)'[^>]*>~i"];
        foreach($patterns as $pattern){
            preg_match_all($pattern,$rest,$images,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
            foreach($images as $image){
                [$url,$offset]=$image[1];$absolute=self::absolute($url);$ref=$absolute===null?null:self::image($absolute);
                if($ref)$contract['spans'][]=['path'=>$path,'offset'=>$offset,'length'=>strlen($url),'literal'=>$url]+$ref;
                elseif($absolute===null||self::local($absolute))$contract['reasons'][]='Unresolved source image: '.$url;
                else $contract['external_urls'][]=$url;
                if($format==='html'&&preg_match('~\bclass\s*=\s*(["\'])(.*?)\1~',$image[0][0],$classAttr,PREG_OFFSET_CAPTURE)&&preg_match_all('~(?:^|\s)wp-image-([1-9][0-9]*)(?=\s|$)~',$classAttr[2][0],$classes,PREG_OFFSET_CAPTURE))foreach($classes[1] as [$id,$position]){
                    if(!$ref||(int)$ref['id']!==(int)$id)$contract['reasons'][]='Image URL and attachment class disagree';
                    else $contract['spans'][]=['path'=>$path,'offset'=>$image[0][1]+$classAttr[2][1]+$position,'length'=>strlen($id),'literal'=>$id,'type'=>'post','id'=>(int)$id,'source_state'=>$ref['source_state']??'live'];
                }
                // Keep other HTML attributes visible to the unclassified-URL check.
                $mask=$format==='markdown'?$image[0]:$image[1];
                $rest=substr_replace($rest,str_repeat(' ',strlen($mask[0])),$mask[1],strlen($mask[0]));
            }
        }
        // Record links only in explicit link syntax; never replace arbitrary text URLs.
        $linkPatterns=$format==='markdown'?['~(?<!!)\[[^\]\r\n]*\]\(([^\s)]+)\)~','~^ {0,3}\[[^\]\r\n]+\]:[ \t]*<?([^\s>]+)>?~m']:['~<a\b[^>]*?\bhref="([^"\s]+)"~i',"~<a\\b[^>]*?\\bhref='([^'\\s]+)'~i"];
        foreach($linkPatterns as $pattern){
            preg_match_all($pattern,$rest,$links,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
            foreach($links as $link){
                [$url,$offset]=$link[1];
                if(str_starts_with($url,'#')){if($format==='markdown')$rest=substr_replace($rest,str_repeat(' ',strlen($link[0][0])),$link[0][1],strlen($link[0][0]));continue;}
                $absolute=self::absolute($format==='html'?html_entity_decode($url,ENT_QUOTES|ENT_HTML5,'UTF-8'):$url);
                if($absolute!==null&&!self::local($absolute)){
                    $contract['external_urls'][]=$url;
                    if($format==='markdown')$rest=substr_replace($rest,str_repeat(' ',strlen($link[0][0])),$link[0][1],strlen($link[0][0]));continue;
                }
                if($absolute===null)continue;
                $base=explode('#',$absolute,2)[0];
                $navigation=self::$sourceContext['navigation']??(!empty(self::$sourceContext['offline'])?[]:self::navigation());
                $ref=$navigation[$base]??(self::$sourceContext['links'][$base]??null);
                if(!$ref&&!array_key_exists('links',self::$sourceContext)&&function_exists('url_to_postid')&&function_exists('get_permalink')){
                    $id=url_to_postid($base);if($id)$ref=self::pageQuery($base,get_permalink($id),['type'=>'post-url','id'=>$id]);
                }
                if(!$ref)foreach(self::$sourceContext['links']??[] as $canonical=>$candidate){
                    if(($candidate['type']??'')==='post-url'&&($ref=self::pageQuery($base,$canonical,$candidate)))break;
                }
                if(!$ref)$ref=self::image($base);
                if(!$ref&&!empty(self::$sourceContext['observe_redirects']))$ref=self::observeRedirect($base);
                if($ref){$literal=explode('#',$url,2)[0];$span=['path'=>$path,'offset'=>$offset,'length'=>strlen($literal),'literal'=>$literal]+$ref;
                    if($format==='html')$span['url_encoding']='html';
                    $contract['spans'][]=$span;
                    $mask=$format==='markdown'?$link[0]:$link[1];$rest=substr_replace($rest,str_repeat(' ',strlen($mask[0])),$mask[1],strlen($mask[0]));}
            }
        }
        preg_match_all('~https?://[^\s<>"\')]+~',$rest,$urls,PREG_OFFSET_CAPTURE);
        foreach($urls[0] as [$url,$offset]){
            if(self::local($url))$contract['reasons'][]='Unclassified local URL context: '.$url;
            else $contract['external_urls'][]=$url;
            $rest=substr_replace($rest,str_repeat(' ',strlen($url)),$offset,strlen($url));
        }
        // These native member form commands have no object identity arguments.
        $rest=preg_replace('~\[(?:wpmem_form (?:login|register)|wpmem_profile)\]~','',$rest);
        $rest=preg_replace('~<!-- /?wp:(?:paragraph|heading|shortcode) -->~','',$rest);
        if(preg_match('~\[/?(?:ozeki_markdown_document|table|contact-form-7)(?=[\s/\]])|<!--\s*wp:~i',$rest))$contract['reasons'][]='Unclassified content reference or execution syntax';
    }
    /** Observe a canonical page identity at source; preserve additional query bytes. */
    private static function pageQuery(string $url,mixed $canonical,array $ref): ?array {
        if(!is_string($canonical))return null;
        if($url===$canonical)return $ref;
        $a=explode('?',$url,2);$b=explode('?',$canonical,2);if($a[0]!==$b[0])return null;
        $remaining=isset($a[1])?explode('&',$a[1]):[];
        foreach(isset($b[1])?explode('&',$b[1]):[] as $pair){$key=array_search($pair,$remaining,true);if($key===false)return null;unset($remaining[$key]);}
        foreach($remaining as $pair)if(in_array(urldecode(explode('=',$pair,2)[0]),['p','page_id','attachment_id','name','pagename','post_type','preview_id'],true))return null;
        if(!$remaining)return null;
        return $ref+['url_query'=>implode('&',$remaining)];
    }
    /** Bounded, source-only observation. No redirects are followed and no target
     * is inferred from a URL number. Unknown/temporary/off-site redirects hold. */
    private static function observeRedirect(string $url): ?array {
        if(!function_exists('wp_safe_remote_head'))return null;
        $home=wp_parse_url(home_url());$parts=wp_parse_url($url);
        $path=rawurldecode($parts['path']??'/');
        if(!self::local($url)||($parts['scheme']??'')!==($home['scheme']??'')||isset($parts['query'])||isset($parts['user'])||isset($parts['pass'])||preg_match('~(?:wp-admin|wp-login|wp-json|wp-cron|xmlrpc|\.php|[\\\\\x00-\x20])~i',$path))return null;
        if(array_key_exists($url,self::$redirectObservations))$observed=self::$redirectObservations[$url];
        else{
            if(count(self::$redirectObservations)>=8)return null;
            self::$redirectObservations[$url]=null;
            $response=wp_safe_remote_head($url,['timeout'=>2,'redirection'=>0,'limit_response_size'=>1,'cookies'=>[]]);
            if(is_wp_error($response))return null;
            $status=wp_remote_retrieve_response_code($response);
            $location=wp_remote_retrieve_header($response,'location');
            if(!in_array($status,[301,308],true)||!is_string($location))return null;
            $target=self::absolute($location);
            if($target===null||!self::local($target)||wp_parse_url($target,PHP_URL_SCHEME)!==($home['scheme']??'')||str_contains($target,'?')||str_contains($target,'#'))return null;
            $observed=['status'=>$status,'location'=>$target];self::$redirectObservations[$url]=$observed;
        }
        if(!$observed)return null;
        $target=$observed['location'];$ref=self::$sourceContext['links'][$target]??null;
        if(!$ref&&!array_key_exists('links',self::$sourceContext)&&function_exists('url_to_postid')){
            $id=url_to_postid($target);
            if($id&&get_permalink($id)===$target)$ref=['type'=>'post-url','id'=>$id];
        }
        return $ref?($ref+['source_redirect'=>$observed]):null;
    }
    private static function local(string $url): bool {
        $a=wp_parse_url($url);$b=wp_parse_url(home_url());
        return strtolower($a['host']??'')===strtolower($b['host']??'')&&($a['port']??(($a['scheme']??'')==='https'?443:80))===($b['port']??(($b['scheme']??'')==='https'?443:80));
    }
    private static function absolute(string $url): ?string {
        if(preg_match('~^https?://~',$url))return $url;
        $base=wp_parse_url(home_url());
        if(str_starts_with($url,'//'))return $base['scheme'].':'.$url;
        if(str_starts_with($url,'/'))return $base['scheme'].'://'.$base['host'].(isset($base['port'])?':'.$base['port']:'').$url;
        return null; // No guessed page-relative base, directory or filename.
    }
    private static function image(string $url): ?array {
        // Exact generated URLs from prior observed registration results, including sizes.
        $found=[];
        foreach(self::$sourceContext['media']??[] as $id=>$values)foreach($values as $type=>$value)if($value===$url)$found[$type.':'.$id]=['type'=>$type,'id'=>(int)$id];
        $entries=!empty(self::$sourceContext['offline'])?(self::$sourceContext['recorded_operations']??[]):ConstructionOperations::read()['entries'];$deleted=[];
        foreach($entries as $e)if(($e['state']??'')==='registered'&&($e['contract']['endpoint']??'')==='wordpress.media-delete'&&!empty($e['result']['response']['deleted']))$deleted[(int)$e['contract']['target']['id']]=true;
        foreach($entries as $e){
            if(($e['state']??'')!=='registered')continue;
            $id=$e['result']['response']['id']??0;if(!$id)continue;
            foreach($e['result']['reference_values']??[] as $type=>$value)if(str_starts_with($type,'image-url:')&&$value===$url)$found[$type.':'.$id]=['type'=>$type,'id'=>$id,'source_state'=>isset($deleted[(int)$id])?'deleted':'live'];
        }
        // A full-size image already present at the initial-save boundary can also
        // be identified by core. Never strip filenames, dimensions or URL suffixes.
        if(!$found&&!array_key_exists('media',self::$sourceContext)&&function_exists('attachment_url_to_postid')){
            $id=attachment_url_to_postid($url);
            if($id&&!isset($deleted[(int)$id])&&wp_get_attachment_url($id)===$url)$found['image-url:full:'.$id]=['type'=>'image-url:full','id'=>$id];
        }
        if(count($found)>1){
            // Core can expose the same full-size bytes as an uncropped size.
            $ids=array_unique(array_column($found,'id'));
            if(count($ids)===1&&isset($found['image-url:full:'.reset($ids)]))return $found['image-url:full:'.reset($ids)];
            return null;
        }
        return $found?reset($found):null;
    }
    public static function imageReference(string $url): ?array {
        $url=self::absolute($url);if($url===null)return null;
        return self::$sourceContext?self::image($url):self::withSourceContext(['media'=>self::observeMedia()],static fn()=>self::image($url));
    }
    public static function imageState(int $id): string {
        foreach(ConstructionOperations::read()['entries'] as $e)if(($e['state']??'')==='registered'&&($e['contract']['endpoint']??'')==='wordpress.media-delete'&&!empty($e['result']['response']['deleted'])&&(int)$e['contract']['target']['id']===$id)return 'deleted';
        return 'live';
    }
}

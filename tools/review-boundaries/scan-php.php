<?php
// Development-only lexer. Never include/execute scanned plugin files.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$paths=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
$result=[];
foreach($paths as $path){
    $raw=token_get_all(str_replace("\r\n","\n",file_get_contents($path)),TOKEN_PARSE);$tokens=[];$line=1;
    foreach($raw as $t){$tokens[]=['id'=>is_array($t)?$t[0]:0,'text'=>is_array($t)?$t[1]:$t,'line'=>is_array($t)?$t[2]:$line];$line+=substr_count(is_array($t)?$t[1]:$t,"\n");}
    $skip=static fn($t)=>in_array($t['id'],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true);
    $next=static function($i)use(&$tokens,$skip){while(isset($tokens[++$i])&&$skip($tokens[$i])){}return $i;};
    $prev=static function($i)use(&$tokens,$skip){while(isset($tokens[--$i])&&$skip($tokens[$i])){}return $i;};
    $ranges=[];$constants=[];
    foreach($tokens as $i=>$t){
        if($t['id']===T_CONST){
            $j=$next($i);$name=$tokens[$j]['text'];$values=[];
            while(isset($tokens[++$j])&&$tokens[$j]['text']!==';')if($tokens[$j]['id']===T_CONSTANT_ENCAPSED_STRING)$values[]=trim($tokens[$j]['text'],"'\"");
            $constants[$name]=$values;
        }
        if($t['id']!==T_FUNCTION)continue;
        $j=$next($i);if($tokens[$j]['text']==='&')$j=$next($j);
        if(($tokens[$j]['id']??0)!==T_STRING)continue; // closures belong to their enclosing named function/file
        $name=$tokens[$j]['text'];$start=$i;
        while(isset($tokens[++$j])&&!in_array($tokens[$j]['text'],['{',';'],true)){}
        if(($tokens[$j]['text']??'')!== '{')continue;
        $depth=1;
        while($depth&&isset($tokens[++$j])){
            if($tokens[$j]['text']==='{'||in_array($tokens[$j]['id'],[T_CURLY_OPEN,T_DOLLAR_OPEN_CURLY_BRACES],true))$depth++;
            elseif($tokens[$j]['text']==='}')$depth--;
        }
        if(isset($ranges[$name]))throw new RuntimeException('Ambiguous named function in '.$path.': '.$name);
        $ranges[$name]=[$start,$j];
    }
    $units=['@file'=>['line'=>1,'tokens'=>[],'events'=>[]]];
    foreach($ranges as $name=>[$a,$b])$units[$name]=['line'=>$tokens[$a]['line'],'tokens'=>[],'events'=>[]];
    foreach($tokens as $i=>$t){
        $owner='@file';$width=PHP_INT_MAX;
        foreach($ranges as $name=>[$a,$b])if($a<=$i&&$i<=$b&&$b-$a<$width){$owner=$name;$width=$b-$a;}
        $suppression=in_array($t['id'],[T_COMMENT,T_DOC_COMMENT],true)&&preg_match('/phpcs:(ignore|disable|enable)/',$t['text']);
        if($t['id']!==T_WHITESPACE&&(!$skip($t)||$suppression))$units[$owner]['tokens'][]=$t['text'];
        $kind=null;
        if($t['id']===T_VARIABLE&&in_array($t['text'],['$_POST','$_GET','$_REQUEST','$_FILES','$_COOKIE','$_SERVER','$_ENV','$_SESSION','$GLOBALS'],true))$kind='request';
        if($t['id']===T_CONSTANT_ENCAPSED_STRING&&trim($t['text'],"'\"")==='php://input'&&($tokens[$prev($prev($i))]['text']??'')==='file_get_contents')$kind='request-api';
        if(in_array($t['id'],[T_STRING,T_NAME_FULLY_QUALIFIED,T_NAME_QUALIFIED],true)&&($tokens[$next($i)]['text']??null)==='('){
            $call=strtolower(ltrim($t['text'],'\\'));
            if($t['text']==='begin'&&($tokens[$prev($i)]['text']??'')==='::'&&($tokens[$prev($prev($i))]['text']??'')==='ConstructionOperations')$kind='record-input';
            if(in_array($call,['get_json_params','get_body_params','get_query_params','get_params','get_param','get_body','get_header','get_file_params','filter_input','filter_input_array','getallheaders'],true))$kind='request-api';
            if(in_array($call,['json_decode','unserialize','maybe_unserialize'],true))$kind='decode';
            if(in_array($call,['acf_get_field','wp_insert_post','wp_update_post','wp_insert_user','wp_update_user','wp_verify_nonce','check_admin_referer','check_ajax_referer'],true))$kind='use';
            if(in_array($call,['sanitize_text_field','sanitize_email','sanitize_key','esc_url_raw','wp_kses_post'],true))$kind='transform';
        }
        if(in_array($t['id'],[T_ECHO,T_PRINT,T_OPEN_TAG_WITH_ECHO],true))$kind='output';
        if($suppression)$kind='suppression';
        if($kind)$units[$owner]['events'][]=['kind'=>$kind,'line'=>$t['line'],'text'=>$t['text']];
    }
    foreach($units as &$u){
        $u['sha256']=hash('sha256',json_encode($u['tokens'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $code=implode('',$u['tokens']);$u['patterns']=[];
        if(preg_match('/wp_unslash\(\$_(?:POST|GET|REQUEST|FILES)\)/',$code))$u['patterns'][]='whole-request-unslash';
        if(preg_match('/wp_verify_nonce\((?:wp_unslash\()?\$_(?:POST|GET|REQUEST)/',$code))$u['patterns'][]='raw-nonce';
        if(preg_match('/sanitize_text_field\((?:wp_unslash\()?\$_POST\[[\'\"](?:ozmd_source|post_content|content|post_password)[\'\"]\]/',$code))$u['patterns'][]='original-text-normalized';
        if(preg_match('/wp_kses_post\((?:wp_unslash\()?\$_POST\[[\'\"](?:acf|tablepress)[\'\"]\]/',$code))$u['patterns'][]='structured-data-html-filter';
        unset($u['tokens']);
    }unset($u);
    $result[$path]=['units'=>$units,'constants'=>$constants];
}
echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);

<?php
// Token-based extraction; does not execute the plugin.
$out=[];
foreach(json_decode(file_get_contents($argv[1]),true) as $file){
 $text=file_get_contents($file);$tokens=token_get_all($text);$lines=explode("\n",$text);
 $depth=0;$functions=[];$pending=null;$line=1;
 foreach($tokens as $i=>$token){
  $s=is_array($token)?$token[1]:$token;$id=is_array($token)?$token[0]:null;
  if(is_array($token))$line=$token[2];
  if($id===T_FUNCTION){$name='{closure}';for($j=$i+1;$j<count($tokens);$j++){if($tokens[$j]==='(')break;if(is_array($tokens[$j])&&$tokens[$j][0]===T_STRING){$name=$tokens[$j][1];break;}}$pending=$name;}
  if($s==='{'){$depth++;if($pending!==null){$functions[]=['name'=>$pending,'depth'=>$depth];$pending=null;}}
  if($s==='}') {if($functions&&end($functions)['depth']===$depth)array_pop($functions);$depth--;}
  $kind=match($id){T_THROW=>'throw',T_RETURN=>'return',T_EXIT=>'exit',T_BREAK=>'break',T_CONTINUE=>'continue',T_CATCH=>'catch',default=>null};
  if($id===T_STRING&&in_array(strtolower($s),['wp_die','assert','trigger_error'],true))$kind=strtolower($s);
  if($kind!==null)$out[]=['file'=>$file,'line'=>$line,'function'=>$functions?implode('::',array_column($functions,'name')):'{file}','kind'=>$kind,'code'=>trim($lines[$line-1]??'')];
  if(in_array($id,[T_STRING,T_NAME_QUALIFIED,T_NAME_FULLY_QUALIFIED,T_VARIABLE],true)){
   $j=$i+1;while(isset($tokens[$j])&&is_array($tokens[$j])&&in_array($tokens[$j][0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))$j++;
   $prev=$i-1;while($prev>=0&&is_array($tokens[$prev])&&$tokens[$prev][0]===T_WHITESPACE)$prev--;
   if(($tokens[$j]??null)==='('&&!(isset($tokens[$prev])&&is_array($tokens[$prev])&&$tokens[$prev][0]===T_FUNCTION))$out[]=['file'=>$file,'line'=>$line,'function'=>$functions?implode('::',array_column($functions,'name')):'{file}','kind'=>'call','call'=>$s,'code'=>trim($lines[$line-1]??'')];
  }
 }
}
echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);

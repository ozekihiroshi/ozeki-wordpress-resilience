<?php
namespace OzekiResilience\M1 {
 class Store {}
 class MediaAccess {static function current(){return [];}static function heldBody($p){return null;}static function effective($a,$b){return [];}}
 class SiteSnapshot {static function safePath($p){if(str_contains($p,'..'))throw new \RuntimeException('Bad path');}}
}
namespace {
 define('ABSPATH',__DIR__.'/');
 function wp_upload_dir(){return ['baseurl'=>'https://source.invalid/uploads','basedir'=>$GLOBALS['root']];}
 function get_posts($args){return $GLOBALS['mediaIds'];}
 function wp_get_attachment_url($id){return 'https://source.invalid/uploads/original.png';}
 function wp_get_attachment_image_src($id,$size){return ['https://source.invalid/uploads/legacy-150x150-1.png',1,1];}
 function wp_get_attachment_metadata($id){return ['file'=>'original.png','sizes'=>['thumbnail'=>['file'=>'legacy-150x150-1.png']]];}
 function attachment_url_to_postid($url){return 0;}
 function get_option($key,$default=false){return $default;}
 function get_post($id){return (object)['post_mime_type'=>'image/png'];}
 function get_post_meta($id,$key,$single){return $key==='_wp_attached_file'?'original.png':'';}
 $wpdb=new class {public $posts='posts';function prepare($q,$id){return $id;}function get_row($q,$type){return ['ID'=>$q];}};
 define('ARRAY_A','ARRAY_A');
 require __DIR__.'/../src/Plugin.php';
 $root=sys_get_temp_dir().'/owr-media-identity-'.bin2hex(random_bytes(6));mkdir($root,0700);
 $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jVwQAAAAASUVORK5CYII=');
 foreach(['original.png','legacy-150x150-1.png'] as $name)file_put_contents($root.'/'.$name,$png);
 try {
  $mediaIds=[17];$resources=[];$p=new OzekiResilience\M1\Plugin();$store=new OzekiResilience\M1\Store();
  $r=$p->mediaForBody('<img src="https://source.invalid/uploads/legacy-150x150-1.png">',$store,'test/',$resources);
  if(count($r)!==1||$r[0]['post']['ID']!==17||count($resources)!==2)throw new RuntimeException('Declared rendition not preserved');
  foreach(['missing.png','legacy-150x150-1.png'] as $name){
   if($name!=='missing.png')$mediaIds=[17,18];$rejected=false;
   try{$p->mediaForBody('<img src="https://source.invalid/uploads/'.$name.'">',$store,'test/',$resources);}catch(RuntimeException $e){$rejected=str_starts_with($e->getMessage(),'Cannot identify local media:');}
   if(!$rejected)throw new RuntimeException('Unrecorded/ambiguous media silently guessed');
  }
  echo "PASS declared legacy rendition, original bytes, absent/ambiguous reference distinction\n";
 } finally {foreach(['original.png','legacy-150x150-1.png'] as $name)unlink($root.'/'.$name);rmdir($root);}
}

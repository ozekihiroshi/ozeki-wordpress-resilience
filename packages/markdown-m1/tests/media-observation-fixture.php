<?php
// Stand-in for WordPress's current media inventory in non-WordPress contract tests.
function fixture_media(){return (new OzekiResilience\M1\ReferenceState(home_url()))->applyOperations(OzekiResilience\M1\ConstructionOperations::read()['entries']??[]);}
function get_posts($args){$s=fixture_media();return array_keys(array_diff_key($s->media,$s->deletedMedia));}
function wp_get_attachment_url($id){return fixture_media()->media[$id]['image-url:full']??false;}
function wp_get_attachment_metadata($id){$out=[];foreach(fixture_media()->media[$id]??[] as $key=>$url)if($key!=='image-url:full')$out[substr($key,10)]=[];return ['sizes'=>$out];}
function wp_get_attachment_image_src($id,$size){return [fixture_media()->media[$id]['image-url:'.$size]];}

<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
if(!defined('ABSPATH'))exit;

/** Initial material uses the core post API: REST gives local date precedence
 * over date_gmt. Both saved dates are valid core API inputs, not repair data. */
final class ConstructionCorePost {
    public static function register(int $id,string $type,array $input): int {
        $post=get_post($id);
        if(!in_array($type,['post','page'],true)||!$post||$post->post_type!==$type||!in_array($post->post_status,['draft','private'],true)||!current_user_can('edit_post',$id))throw new \RuntimeException('Prepared unpublished post required');
        $fields=['content'=>'post_content','excerpt'=>'post_excerpt','parent'=>'post_parent','author'=>'post_author','password'=>'post_password','comment_status'=>'comment_status','ping_status'=>'ping_status','status'=>'post_status','date'=>'post_date','date_gmt'=>'post_date_gmt','categories'=>'post_category','tags'=>'tags_input'];
        if(array_diff(array_keys($input),array_merge(array_keys($fields),['featured_media'])))throw new \RuntimeException('Unknown core registration input');
        $args=['ID'=>$id];
        foreach($fields as $from=>$to)if(array_key_exists($from,$input))$args[$to]=in_array($from,['date','date_gmt'],true)?str_replace('T',' ',(string)$input[$from]):$input[$from];
        if(isset($input['date'])||isset($input['date_gmt']))$args['edit_date']=true;
        $result=wp_update_post(wp_slash($args),true);
        if(is_wp_error($result))throw new \RuntimeException(esc_html($result->get_error_message()));
        if((int)$result!==$id)throw new \RuntimeException('Normal post update result differs');
        if(array_key_exists('featured_media',$input)){
            $media=(int)$input['featured_media'];
            if($media){set_post_thumbnail($id,$media);if((int)get_post_thumbnail_id($id)!==$media)throw new \RuntimeException('Normal thumbnail setting failed');}
            else delete_post_thumbnail($id);
        }
        return $id;
    }
}

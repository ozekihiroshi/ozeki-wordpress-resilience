<?php
// Run with --skip-plugins=ozeki-resilience on the EXISTING private dm WordPress.
// Only synthetic objects created by this invocation are removed, using normal APIs.
if(!defined('WP_CLI')||!WP_CLI||!current_user_can('manage_options'))throw new RuntimeException('Local administrator required');
if(home_url()!=='https://backup-web.community-energy.jp')throw new RuntimeException('Existing isolated recovery site required');
$src=$args[0];
if(!str_starts_with(realpath($src)?:'','/tmp/owr-source-patterns/'))throw new RuntimeException('Temporary test source required');
require_once $src.'/SiteSnapshot.php';
require_once $src.'/ConstructionOperations.php';
require_once $src.'/ConstructionInitialReferences.php';
require_once $src.'/ConstructionFollow.php';
require_once $src.'/ConstructionReadiness.php';
use OzekiResilience\M1\{ConstructionContract as C,ConstructionInitialReferences as I,ConstructionSourceAssessment as A,ConstructionFollow as F,ConstructionSafety as S,ConstructionOperations as O};
$empty=static fn()=>['schema'=>O::SCHEMA,'source'=>home_url(),'entries'=>[]];
add_filter('pre_option_'.O::KEY,$empty);
$ids=[];$checks=0;$start=microtime(true);
$ok=static function($condition,$why)use(&$checks){if(!$condition)throw new RuntimeException($why);$checks++;};
$rest=static function($route,$body){$r=new WP_REST_Request('POST',$route);$r->set_body_params($body);$response=rest_do_request($r);if($response->get_status()>=400)throw new RuntimeException(wp_json_encode($response->get_data()));return $response->get_data();};
try{
 require_once ABSPATH.'wp-admin/includes/image.php';
 $name='owr-pattern-'.wp_generate_uuid4();
 $image=imagecreatetruecolor(400,300);imagefill($image,0,0,imagecolorallocate($image,30,70,110));ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
 $upload=wp_upload_bits($name.'.png',null,$bytes);if($upload['error'])throw new RuntimeException($upload['error']);
 $media=wp_insert_attachment(['post_title'=>$name,'post_mime_type'=>'image/png','post_status'=>'inherit'],$upload['file'],0,true);if(is_wp_error($media))throw new RuntimeException($media->get_error_message());$ids[]=$media;
 wp_update_attachment_metadata($media,wp_generate_attachment_metadata($media,$upload['file']));
 $small=wp_get_attachment_image_src($media,'thumbnail')[0];
 $target=$rest('/wp/v2/pages',['title'=>$name.' destination','status'=>'publish','content'=>'Synthetic destination']);$ids[]=$target['id'];
 $patterns=[
  '<!-- wp:group {"backgroundColor":"base","layout":{"type":"constrained","contentSize":"800px"}} --><div class="wp-block-group"><p>Explanation</p></div><!-- /wp:group -->',
  '<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>A &amp; B</td><td>12</td></tr></tbody></table></figure><!-- /wp:table -->',
  '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link" href="'.$target['link'].'#setup">Manual</a></div><!-- /wp:button --></div><!-- /wp:buttons -->',
  '<!-- wp:image {"id":'.$media.',"sizeSlug":"thumbnail"} --><figure class="wp-block-image"><img class="wp-image-'.$media.'" src="'.$small.'"/></figure><!-- /wp:image -->',
  '<!-- wp:query {"queryId":1,"query":{"perPage":3,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title {"isLink":true} /--><!-- wp:post-date /--><!-- wp:post-excerpt /--><!-- /wp:post-template --><!-- wp:query-no-results --><p>No posts</p><!-- /wp:query-no-results --></div><!-- /wp:query -->',
  '<!-- wp:html --><p>Plain explanation</p><!-- /wp:html --><!-- wp:separator --><hr class="wp-block-separator"/><!-- /wp:separator -->',
 ];
 $source=$rest('/wp/v2/pages',['title'=>$name.' source','status'=>'publish','content'=>implode("\n",$patterns)]);$ids[]=$source['id'];
 $d=['tables'=>['posts'=>[],'postmeta'=>[]]];
 foreach([$media,$target['id'],$source['id']] as $id){$d['tables']['posts'][]=(array)get_post($id);foreach(get_post_meta($id) as $key=>$values)foreach($values as $value)$d['tables']['postmeta'][]=['post_id'=>$id,'meta_key'=>$key,'meta_value'=>$value];}
 $path='uploads/'.get_post_meta($media,'_wp_attached_file',true);
 $files=['content.json'=>wp_json_encode($d),$path=>$bytes];$original=$files;
 $files=I::capture($files);$report=A::inspect($files);
 $ok($report['state']==='complete','Ordinary source capture incomplete: '.wp_json_encode($report));
 foreach($original as $path=>$value)$ok($files[$path]===$value,'Original changed by classification');
 $refs=I::read($files);$material=$refs['contents'][(string)$source['id']];
 $ok($material['contract']['coverage']==='complete','Source baseline contract missing');
 $daily=A::operation(C::describe('rest',['actor'=>get_current_user_id(),'route'=>'/wp/v2/pages/'.$source['id'],'body'=>['content'=>$source['content']['raw']??get_post($source['id'])->post_content]]));
 $ok($daily['coverage']==='complete','Daily capture differs from initial');
 // Register the same bytes and destination text through normal WordPress APIs.
 $upload2=wp_upload_bits($name.'-reconstructed.png',null,$bytes);if($upload2['error'])throw new RuntimeException($upload2['error']);
 $newmedia=wp_insert_attachment(['post_title'=>$name.' reconstructed','post_mime_type'=>'image/png','post_status'=>'inherit'],$upload2['file'],0,true);if(is_wp_error($newmedia))throw new RuntimeException($newmedia->get_error_message());$ids[]=$newmedia;wp_update_attachment_metadata($newmedia,wp_generate_attachment_metadata($newmedia,$upload2['file']));
 $newtarget=$rest('/wp/v2/pages',['title'=>$name.' new destination','status'=>'publish','content'=>'Synthetic destination']);$ids[]=$newtarget['id'];
 $map=['post:'.$media=>$newmedia,'image-url:thumbnail:'.$media=>wp_get_attachment_image_src($newmedia,'thumbnail')[0],'post-url:'.$target['id']=>$newtarget['link']];
 $prepared=F::initial($material,$map)['arguments'];
 $new=$rest('/wp/v2/pages',['title'=>$name.' reconstructed page','status'=>'publish','content'=>$prepared['content']]);$ids[]=$new['id'];
 $ok(get_post($new['id'])->post_content===$prepared['content'],'Normal registration changed content');
 $ok(str_contains($prepared['content'],$map['image-url:thumbnail:'.$media]),'Thumbnail reference not followed');
 $ok(str_contains($prepared['content'],$newtarget['link'].'#setup'),'Link not followed');
 $render=apply_filters('the_content',get_post($new['id'])->post_content);$ok(str_contains($render,'<table')&&str_contains($render,'<img'),'Normal render lost ordinary elements');
 $rest('/wp/v2/pages/'.$new['id'],['content'=>$prepared['content']."\n<p>Edited normally.</p>"]);
 $again=A::operation(C::describe('rest',['actor'=>get_current_user_id(),'route'=>'/wp/v2/pages/'.$new['id'],'body'=>['content'=>get_post($new['id'])->post_content]]));$ok($again['coverage']==='complete','Re-save capture incomplete');
 // A second normal registration follows new references, without reusing original IDs.
 $third=$rest('/wp/v2/pages',['title'=>$name.' third destination','status'=>'publish','content'=>'Synthetic destination']);$ids[]=$third['id'];
 $again['endpoint']='initial-content';$again['target']=null;
 $m=['input'=>$again['arguments'],'input_sha256'=>C::hash($again['arguments']),'contract'=>$again,'contract_sha256'=>C::hash($again)];
 $q=F::initial($m,['post:'.$newmedia=>$media,'image-url:thumbnail:'.$newmedia=>$small,'post-url:'.$newtarget['id']=>$third['link']])['arguments'];
 $thirdpage=$rest('/wp/v2/pages',['title'=>$name.' third page','status'=>'publish','content'=>$q['content']]);$ids[]=$thirdpage['id'];$ok(str_contains(get_post($thirdpage['id'])->post_content,'Edited normally.'),'Second reconstruction lost edit');
 // Held cases must be detected at source, not discovered only by the follower.
 $missing=$files;unset($missing[$path]);$bad=A::inspect($missing);$ok($bad['items']['attachment:'.$media]['state']==='missing','Missing original called complete');
 $legacy=$d;$legacy['tables']['posts'][]=['ID'=>900001,'post_type'=>'flamingo_inbound','post_status'=>'publish'];
 $legacy['tables']['posts'][]=['ID'=>900002,'post_type'=>'attachment','post_status'=>'inherit'];$legacy['tables']['postmeta'][]=['post_id'=>900002,'meta_key'=>'_wp_attached_file','meta_value'=>'synthetic.svg'];
 $legacyFiles=$files;$legacyFiles['content.json']=wp_json_encode($legacy);$bad=A::inspect($legacyFiles);$ok($bad['items']['receipt:900001']['state']==='legacy_unavailable','Old receipt falsely replayable');$ok($bad['items']['attachment:900002']['state']==='excluded','Excluded SVG confused with missing bytes');
 $form=['form'=>'[text your-name] [email your-email] [text your-subject] [submit "Send"]','additional_settings'=>"subscribers_only: true\nskip_mail: on\nflamingo_email: \"[your-email]\"\nflamingo_name: \"[your-name]\"\nflamingo_subject: \"[your-subject]\""];
 $ok(S::form($form)===[],'Normal CF7 field selection held');
 $cf=$rest('/contact-form-7/v1/contact-forms',['context'=>'save','title'=>$name.' form','form'=>$form['form'],'additional_settings'=>$form['additional_settings']]);$ids[]=$cf['id'];
 $f=wpcf7_contact_form($cf['id']);$ok($f->prop('additional_settings')===$form['additional_settings'],'CF7 normal save changed settings');
 $badform=$form;$badform['additional_settings']='flamingo_email: "[not-present]"';$ok(S::form($badform)!==[],'Missing form tag accepted');
 $badform['additional_settings']='on_sent_ok: alert(1)';$ok(S::form($badform)!==[],'Unknown executable setting accepted');
 $text="`![example](https://invalid.example/not-real.png)`\n![real](".$small.")";$c=['spans'=>[],'references'=>[],'reasons'=>[]];OzekiResilience\M1\ConstructionEmbeds::capture($text,['source_text'],$c,'markdown');$ok(!$c['reasons']&&count($c['spans'])===1,'Markdown example confused with live image');
 echo wp_json_encode(['passed'=>$checks,'seconds'=>round(microtime(true)-$start,3),'scope'=>'synthetic source capture, normal registration/render/edit/re-save/second registration; no S3, no complete worker run','source_unchanged'=>true]);
}finally{
 foreach(array_reverse($ids) as $id){if(get_post_type($id)==='attachment')wp_delete_attachment($id,true);else wp_delete_post($id,true);}
 remove_filter('pre_option_'.O::KEY,$empty);
}

<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\{ConstructionCapture,ConstructionJournal as J,ConstructionPreservation as P};
$hooks=[];
function add_action($name,$callback,$priority=10,$accepted=1){$GLOBALS['hooks'][$name][]=[$callback,$accepted];}
function add_filter($name,$callback,$priority=10,$accepted=1){add_action($name,$callback,$priority,$accepted);}
function get_post_status($id){return $GLOBALS['fixture_status'][$id]??'publish';}
function get_post_type($id){return $GLOBALS['fixture_type'][$id]??'page';}
function fire($name,...$args){foreach($GLOBALS['hooks'][$name]??[] as [$callback,$accepted])$callback(...array_slice($args,0,$accepted));}
function clear_fixture_gap(){delete_option(J::key().'_gap');}
update_option('ozeki_resilience_m1_config',['setup_role'=>'source','protect'=>true]);
(new ConstructionCapture())->boot();
clear_fixture_gap();$GLOBALS['fixture_status'][4]='auto-draft';
fire('wp_after_insert_post',18,(object)['post_type'=>'wp_global_styles','post_status'=>'publish'],false,null);
fire('wp_after_insert_post',19,(object)['post_type'=>'wp_navigation','post_status'=>'publish'],false,null);
fire('deleted_post',19,(object)['post_type'=>'wp_navigation']);
check(get_option(J::key().'_gap',null)===null,'Destination-managed theme styles blocked supported content preservation');
$GLOBALS['fixture_type'][20]='wpcf7_contact_form';
fire('updated_post_meta',1,20,'_flamingo','fixture');
check(get_option(J::key().'_gap',null)===null,'CF7 derived channel identity treated as a lost input');
fire('updated_post_meta',1,20,'_form','fixture');
check(get_option(J::key().'_gap',null)!==null,'Actual CF7 definition change ignored');clear_fixture_gap();
$GLOBALS['fixture_type'][21]='ozmd_document';
fire('updated_post_meta',1,21,'_ozmd_rendered_html','fixture');fire('updated_post_meta',1,21,'_ozmd_render_hash','fixture');
check(get_option(J::key().'_gap',null)===null,'Markdown frontend cache fill treated as a lost authoring input');
fire('updated_post_meta',1,21,'_ozmd_source','fixture');
check(get_option(J::key().'_gap',null)!==null,'Actual Markdown source change ignored');clear_fixture_gap();
fire('set_object_terms',4,[],[],'category');
fire('wp_after_insert_post',4,(object)['post_type'=>'page','post_status'=>'auto-draft'],false,null);
check(get_option(J::key().'_gap',null)===null,'Unpublished auto-draft reported as lost publication');
fire('wp_after_insert_post',5,(object)['post_type'=>'page','post_status'=>'publish'],true,null);
check(get_option(J::key().'_gap')['identity']['id']===5,'Unobserved published page silently accepted');
$first=get_option(J::key().'_gap');fire('updated_post_meta',1,5,'_thumbnail_id','fixture');check(get_option(J::key().'_gap')===$first,'Later effect erased first gap');
clear_fixture_gap();fire('wp_after_insert_post',5,(object)['post_type'=>'page','post_status'=>'draft'],true,(object)['post_status'=>'publish']);
check(get_option(J::key().'_gap',null)!==null,'Withdrawal of publication silently ignored');
clear_fixture_gap();$saved=get_option(P::key());delete_option(P::key());
fire('edited_term',8,8,'category');check(get_option(J::key().'_gap',null)===null,'Initial preparation treated as protection interruption');
add_option(P::key().'_capture','fixture');fire('edited_term',8,8,'category');
check(get_option(J::key().'_gap',null)!==null,'Change during initial capture not detected');delete_option(P::key().'_capture');update_option(P::key(),$saved);
clear_fixture_gap();update_option('ozeki_resilience_m1_config',['setup_role'=>'recovery']);fire('user_register',8);
check(get_option(J::key().'_gap',null)===null,'Prepared recovery account treated as a lost source edit');
echo "PASS formal/unpublished boundary, publication withdrawal, first-gap retention, initial-capture window and prepared destination\n";

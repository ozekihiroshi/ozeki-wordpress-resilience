<?php
if(!defined('WP_CLI')||!WP_CLI||home_url()!=='https://backup-web.community-energy.jp')throw new RuntimeException('Existing dm isolation only');
$base='/tmp/owr-community-full-20261129';
spl_autoload_register(static function($class)use($base){$prefix='OzekiResilience\\M1\\';if(str_starts_with($class,$prefix)){$n=substr($class,strlen($prefix));if(preg_match('/^[A-Za-z0-9_]+$/D',$n)&&is_file($base.'/src/'.$n.'.php'))require_once $base.'/src/'.$n.'.php';}});
use OzekiResilience\M1\{FlamingoReconstruction as F,ConstructionMode};
add_filter('pre_option_'.ConstructionMode::KEY,static fn()=>'disabled');
$data=json_decode(file_get_contents($base.'/private-full-preserved-kit.json'),true);$kit=$data['kit'];
foreach($kit['files'] as &$bytes)$bytes=base64_decode($bytes,true);unset($bytes);
$plan=F::initialPlan($kit['manifest'],$kit['files']);if($plan['held']||count($plan['receipts'])!==12)throw new RuntimeException('Incomplete initial materials');
$d=json_decode($kit['files']['content.json'],true);$meta=[];foreach($d['tables']['postmeta'] as $r)$meta[$r['post_id']][$r['meta_key']]=is_serialized($r['meta_value'])?unserialize($r['meta_value'],['allowed_classes'=>false]):$r['meta_value'];
$map=[];$made=[];$terms=[];$result=null;
try{
 foreach($d['tables']['posts'] as $p)if($p['post_type']==='wpcf7_contact_form'){
  $m=$meta[$p['ID']];$a=['title'=>$p['post_title'],'locale'=>$m['_locale']??null];foreach(['form','mail','mail_2','messages','additional_settings'] as $k)$a[$k]=$m['_'.$k]??null;
  $f=wpcf7_save_contact_form($a);if(!$f||!$f->id())throw new RuntimeException('Normal form registration failed');
  $map[$p['ID']]=$f->id();$made[]=$f->id();
 }
 $result=F::run($plan,$map,$base.'/flamingo-initial-'.wp_generate_uuid4().'.json',true);
 foreach($result['channels'] as $v)$terms[]=$v['term_id'];
 if($result['state']!=='completed'||count($result['verified'])!==12){
  $diff=[];foreach($plan['receipts'] as $item){$id=$result['receipts'][(string)$item['origin_id']]??null;if(!$id)continue;$read=OzekiResilience\M1\ReceiptInputs::result((int)$id);$expected=$item['expected'];$expected['channel']=$result['channels'][(string)$item['form_origin_id']]['slug'];foreach($expected as $k=>$v)if(($read[$k]??null)!==$v)$diff[$item['origin_id']][$k]=['expected_type'=>gettype($v),'actual_type'=>gettype($read[$k]??null)];if(!$diff[$item['origin_id']]??false)$diff[$item['origin_id']]['key_order']=[array_keys($expected),array_keys($read)];}
  throw new RuntimeException(wp_json_encode($diff));
 }
 echo wp_json_encode(['receipts'=>12,'verified'=>count($result['verified']),'content_timestamp_channel_hash_equal'=>true,'result'=>$result],JSON_PRETTY_PRINT);
}finally{
 foreach($result['receipts']??[] as $id)wp_delete_post((int)$id,true);
 foreach($made as $id)wp_delete_post($id,true);
 foreach(array_unique($terms) as $id)wp_delete_term((int)$id,'flamingo_inbound_channel');
}

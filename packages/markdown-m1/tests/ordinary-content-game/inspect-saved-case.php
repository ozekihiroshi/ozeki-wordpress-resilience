<?php
// Read-only trial evidence. Never amend a contract or an S3 object.
if (!defined('WP_CLI') || !WP_CLI || home_url() !== 'https://test-web.community-energy.jp') exit(1);
wp_set_current_user(get_user_by('login','ozeki_test')->ID);
$s=get_option('ozeki_resilience_construction_preservation_v1');
$kit=(new \OzekiResilience\M1\ConstructionTransfer(\OzekiResilience\M1\ConstructionAdmin::store()))->load($s['commit']);
$rows=[];
foreach($kit['journal']['entries'] as $e){
    $content=$e['input']['body']['content']??'';
    $rows[]=['sequence'=>$e['sequence'],'state'=>$e['state'],'coverage'=>$e['contract']['coverage'],'reasons'=>$e['contract']['reasons'],'input_sha256'=>$e['input_sha256'],'content_has_radius'=>is_string($content)&&str_contains($content,'border-radius:8px'),'outputs'=>$e['outputs']];
}
echo wp_json_encode(['loaded_from_s3'=>true,'through'=>$s['through'],'entries'=>$rows]);

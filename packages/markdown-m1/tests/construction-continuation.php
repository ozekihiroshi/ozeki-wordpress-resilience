<?php
require __DIR__.'/construction-management.php';
use OzekiResilience\M1\{ConstructionOperations as O,ConstructionPreservation as P,ConstructionTransfer as T,ConstructionJournal as J};
$options=[];$memory=new ConstructionMemory();$store=new OzekiResilience\M1\Store($memory,['bucket'=>'isolated','prefix'=>'continuation/']);$s=new P($store,'continuation');
$files=['content.json'=>json_encode(['tables'=>['posts'=>[],'postmeta'=>[]]])];
$s->initial(fn()=>[['source_url'=>home_url()],$files]);
$pending=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Lost response']]);
$unknown=O::read()['entries'][0];
$later=O::begin('rest',['actor'=>7,'route'=>'/wp/v2/pages','body'=>['title'=>'Independent later page']]);
O::finish($later,['response'=>['id'=>99]]);
$confirmed=$s->flush();$kit=(new T($store))->load($confirmed['commit']);
check(count($kit['tail'])===2&&$kit['tail'][0]===$unknown&&$kit['tail'][1]['state']==='registered','Unknown outcome blocked later preservation or was fabricated');
check(J::status()['pending']===1,'Transfer hid uncertainty');
$originals=$memory->objects;
O::finish($pending,['response'=>['id'=>98]]);
$finished=$s->flush();$complete=(new T($store))->load($finished['commit']);
check($complete['tail'][0]['state']==='registered','Actual late completion unavailable');
foreach($originals as $key=>$body)check($memory->objects[$key]===$body,'Late completion overwrote original');
check((new T($store))->load($confirmed['commit'])['tail'][0]['state']==='attempting','Previous observation changed');
echo "PASS unknown source outcome, later ordinary save, immutable transfer/readback, actual late completion\n";

// A missing individual asset must not hide readable independent materials.
$options=[];$memory=new ConstructionMemory();$store=new OzekiResilience\M1\Store($memory,['bucket'=>'isolated','prefix'=>'missing-asset/']);$s=new P($store,'missing-asset');
$files=['content.json'=>json_encode(['tables'=>['posts'=>[],'postmeta'=>[]]]),'uploads/example.png'=>'synthetic image'];
$ref=$s->initial(fn()=>[['source_url'=>home_url()],$files])['commit'];
$commit=json_decode($store->get($ref),true);$initial=json_decode($store->get($commit['initial']),true);
unset($memory->objects['missing-asset/'.$initial['files']['uploads/example.png']['key']]);
$store=new OzekiResilience\M1\Store($memory,['bucket'=>'isolated','prefix'=>'missing-asset/']);
check(rejects(fn()=>(new T($store))->load($ref)),'Incomplete source transfer was acknowledged');
$partial=(new T($store))->load($ref,true);
check(isset($partial['files']['content.json'])&&!isset($partial['files']['uploads/example.png']),'Unavailable bytes were fabricated');
check($partial['unavailable_assets'][0]['target']==='uploads/example.png','Missing asset not reported');
echo "PASS reconstruction keeps readable materials while source transfer remains strict\n";

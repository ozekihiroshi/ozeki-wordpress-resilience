import pathlib,subprocess,json,sys,time,os,hashlib,shutil
os.umask(0o077)
root=pathlib.Path('/srv/dm-test-web/admin/continuation-20261130');out=root/'live';out.mkdir(parents=True,exist_ok=True)
D=['/srv/dm-laravel-clone-20261116/docker/docker','-H','unix:///srv/dm-laravel-clone-20261116/docker.sock']
def run(a):return subprocess.run(a,check=True,capture_output=True,text=True,timeout=240).stdout
def wp(site,*args):
 return run(D+['exec','-u','33','dm-test-web' if site=='source' else 'dm-community-recovery-php','php','/usr/local/bin/wp','--path='+('/var/www/html' if site=='source' else '/app'),*args])
def write(n,v):(out/n).write_text(json.dumps(v,ensure_ascii=False,indent=2))
stage=sys.argv[1]
if stage=='deploy':
 run(['tar','-xf','/tmp/owr-continuation-check.tar','-C',str(root/'source')])
 targets=[pathlib.Path('/srv/dm-test-web/html/wp-content/plugins/ozeki-resilience'),pathlib.Path('/srv/dm-recovery-gateway-20261116/wordpress/wp-content/plugins/ozeki-resilience'),pathlib.Path('/srv/dm-test-web/reconstruction')]
 for target in targets:shutil.copytree(root/'source/src',target/'src',dirs_exist_ok=True)
 shutil.copytree(root/'source/tools',targets[-1]/'tools',dirs_exist_ok=True)
 for site in ['source','destination']:
  actual=wp(site,'option','get','home').strip();assert actual==('https://test-web.community-energy.jp' if site=='source' else 'https://backup-web.community-energy.jp')
 write('deployment.json',{'targets':[str(x) for x in targets],'source_files':{p.name:hashlib.sha256(p.read_bytes()).hexdigest() for p in (root/'source/src').glob('*') if p.is_file()}})
 print('Deployed trial sites and worker only',flush=True);sys.exit()
source=(root/'source/tests/ordinary-content-game/http-clients.py').read_text();exec(compile(source.replace('list(classes))',"['markdown'])"),'existing-http-clients','exec'))
def submit(c,operation,**kw):
 markup=c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode();nonce=mods['markdown'].Fields(markup).values['_wpnonce']
 return c.request('/wp-admin/admin-post.php',{'action':'ozeki_construction','_wpnonce':nonce,'operation':operation,**kw})[0]
if stage=='source':
 assert not (out/'source.json').exists(),'Use existing run evidence; no duplicate authoring'
 before=json.loads(wp('source','eval','echo wp_json_encode(["journal"=>OzekiResilience\\M1\\ConstructionJournal::status(),"preservation"=>get_option("ozeki_resilience_construction_preservation_v1")]);'))
 write('source-before.json',before)
 # An input without a handler/result models a request lost immediately after capture.
 n=int(wp('source','--user=ozeki_test','eval',"echo OzekiResilience\\M1\\ConstructionOperations::begin('rest',['actor'=>get_current_user_id(),'route'=>'/wp/v2/pages','body'=>['title'=>'Injected response loss']]);"))
 pages=[]
 for name in ['before','middle','after']:
  pages.append(core.rest('pages',{'title':'Continuation '+name,'slug':'continuation-20261130-'+name,'content':'<p>Technical material '+name+'</p>','status':'publish'}))
 write('source.json',{'unknown_sequence':n,'pages':pages})
 (out/'source-flush.html').write_bytes(submit(core,'flush'))
 after=json.loads(wp('source','eval','echo wp_json_encode(["journal"=>OzekiResilience\\M1\\ConstructionJournal::status(),"preservation"=>get_option("ozeki_resilience_construction_preservation_v1")]);'))
 write('source-after.json',after)
 assert after['preservation']['through']==after['journal']['count'] and after['journal']['pending']>=1
 print(json.dumps({'pending':after['journal']['pending'],'through':after['preservation']['through'],'new_pages':len(pages)}),flush=True)
elif stage=='destination':
 cli=D+['exec','-u','33','dm-community-recovery-php','php','/usr/local/bin/wp','--path=/app','--skip-plugins=ozeki-resilience']
 run(D+['cp',str(root/'source/tests/ordinary-content-game/reset.php'),'dm-community-recovery-php:/tmp/continuation-reset.php'])
 write('reset.json',json.loads(run(cli+['eval-file','/tmp/continuation-reset.php'])))
 dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
 submit(dest,'prepare',**{k:'1' for k in ['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready']})
 commit=json.loads((out/'source-after.json').read_text())['preservation']['commit']
 # Real missing plugin on the destination, then recheck after restoring it.
 wp('destination','plugin','deactivate','tablepress')
 try:
  (out/'preflight-missing.html').write_bytes(submit(dest,'queue',commit=json.dumps(commit)))
  missing=json.loads(wp('destination','eval','echo wp_json_encode(["preflight"=>get_option("ozeki_resilience_construction_preflight_v1"),"job"=>get_option("ozeki_resilience_construction_job_v1",null)]);'))
  write('preflight-missing.json',missing);assert missing['job'] is None and any(x['reason']=='plugin_inactive' for x in missing['preflight']['issues'])
 finally:wp('destination','plugin','activate','tablepress')
 (out/'preflight-ready.html').write_bytes(submit(dest,'queue',commit=json.dumps(commit)))
 job=json.loads(wp('destination','eval','echo wp_json_encode(get_option("ozeki_resilience_construction_job_v1"));'));write('queued.json',job);assert job['state']=='queued'
 # Fault injection in the ordinary destination REST handler, never in Resilience.
 mu=pathlib.Path('/srv/dm-recovery-gateway-20261116/wordpress/wp-content/mu-plugins/continuation-fault.php');mu.parent.mkdir(exist_ok=True);mu.parent.chmod(0o755)
 mu.write_text("<?php add_filter('rest_pre_insert_page',function($post,$request){if(($request->get_param('title')??'')==='Continuation middle')return new WP_Error('trial_registration_failure','Injected normal registration failure',['status'=>500]);return $post;},10,2);")
 mu.chmod(0o644)
 try:
  try:dest.rest('pages',{'title':'Continuation middle','status':'draft'})
  except urllib.error.HTTPError as e:assert e.code==500
  else:raise AssertionError('Failure injection not active')
  t=time.monotonic()
  with (out/'worker.log').open('w') as f:result=subprocess.run(['python3','/srv/dm-test-web/reconstruction/worker-launch.py'],stdout=f,stderr=subprocess.STDOUT,timeout=1200)
  work=max(pathlib.Path('/srv/dm-test-web/reconstruction/work').glob('owr-construction-worker-*'),key=lambda p:p.stat().st_mtime)
  write('worker.json',{'exit':result.returncode,'seconds':round(time.monotonic()-t,2),'directory':str(work)})
  if (work/'result.json').exists():shutil.copyfile(work/'result.json',out/'result.json')
  assert result.returncode==0,(out/'worker.log').read_text()[-2000:]
 finally:mu.unlink(missing_ok=True)
 r=json.loads((out/'result.json').read_text());assert r['execution_completed'] and r['state']=='partial'
 s=json.loads((out/'source.json').read_text());ids=r['follow']['identities'];checks={}
 for page in [s['pages'][0],s['pages'][2]]:
  new=ids['post:'+str(page['id'])];actual=dest.rest('pages/'+str(new)+'?context=edit');assert actual['content']['raw']==page['content']['raw']
  assert page['title']['raw'] in dest.request('/?page_id='+str(new))[0].decode()
  changed=actual['content']['raw']+'\n<p>Edited after reconstruction</p>';dest.rest('pages/'+str(new),{'content':changed})
  assert dest.rest('pages/'+str(new)+'?context=edit')['content']['raw']==changed
  checks[str(page['id'])]={'display_edit_resave':True}
 assert 'post:'+str(s['pages'][1]['id']) not in ids
 assert r['follow']['inspected_through']==json.loads((out/'source-after.json').read_text())['preservation']['through']
 write('verification.json',{'pass':True,'execution_completed':True,'checks':checks,'summary':r['result_summary'],'held':r['held'],'preflight_before_registration':True})
 print(json.dumps({'pass':True,'summary':r['result_summary'],'checks':checks}),flush=True)
elif stage=='resave':
 s=json.loads((out/'source.json').read_text());page=s['pages'][2]
 mu=pathlib.Path('/srv/dm-test-web/html/wp-content/mu-plugins/continuation-legacy-pending.php');mu.parent.mkdir(exist_ok=True);mu.parent.chmod(0o755)
 mu.write_text("<?php add_filter('pre_option_ozeki_resilience_m1_pending',function(){return ['trial'=>'legacy pending must not reject new mode'];});");mu.chmod(0o644)
 try:
  before=core.rest('pages/'+str(page['id'])+'?context=edit');changed=before['content']['raw']+'\n<p>Normal save after mode separation</p>'
  response=core.rest('pages/'+str(page['id']),{'content':changed});assert response['content']['raw']==changed
 finally:mu.unlink(missing_ok=True)
 (out/'resave-source-flush.html').write_bytes(submit(core,'flush'))
 status=json.loads(wp('source','eval','echo wp_json_encode(["journal"=>OzekiResilience\\M1\\ConstructionJournal::status(),"preservation"=>get_option("ozeki_resilience_construction_preservation_v1")]);'))
 assert status['preservation']['through']==status['journal']['count'] and status['journal']['pending']==1
 write('resave-source.json',{'pass':True,'legacy_pending_did_not_intercept':True,'unknown_retained':True,'transferred_through':status['preservation']['through']})
 print((out/'resave-source.json').read_text())
elif stage=='languages':
 old=wp('destination','option','get','ozeki_resilience_construction_preflight_v1','--format=json')
 missing=json.loads((out/'preflight-missing.json').read_text())['preflight']
 wp('destination','option','update','ozeki_resilience_construction_preflight_v1',json.dumps(missing),'--format=json')
 checks={}
 try:
  dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
  u=json.loads(wp('destination','user','get','ozeki_recovery','--format=json'));uid=str(u['ID'])
  old_locale=wp('destination','eval','$u=get_user_by("login","ozeki_recovery");echo wp_json_encode(["exists"=>metadata_exists("user",$u->ID,"locale"),"value"=>get_user_meta($u->ID,"locale",true)]);');locale=json.loads(old_locale)
  try:
   for language,markers in [('ja',['未開始','必要なプラグインが有効ではありません','一部の再構築が完了']),('en_US',['Not started','Required plugin is not active','Reconstruction partly completed'])]:
    wp('destination','user','meta','update',uid,'locale',language)
    text=dest.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode();(out/('admin-'+language+'.html')).write_text(text)
    assert all(m in text for m in markers),language;checks[language]=True
  finally:wp('destination','user','meta','update',uid,'locale',locale['value']) if locale['exists'] else wp('destination','user','meta','delete',uid,'locale')
 finally:wp('destination','option','update','ozeki_resilience_construction_preflight_v1',old,'--format=json')
 write('languages.json',checks);print(json.dumps(checks))

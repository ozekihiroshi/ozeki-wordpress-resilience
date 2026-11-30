"""Ordinary unsupported block alongside independent documents; retain partial results."""
import pathlib
base=pathlib.Path(__file__).with_name('game.py').read_text()
exec(compile(base.split('\ntry:\n',1)[0],'shared-http-harness','exec'))
assert N==11
try:
 if stage=='author':
  assert not (out/'source.json').exists()
  x={'pages':{}}
  def add(key,title,body):
   p=page(title,body);x['pages'][key]=core.rest('pages/'+str(p['id'])+'?context=edit');write('source.json',x);return p
  add('before','攻防11 独立した電力監視','<p>電力監視の独立した説明。0と空欄を区別する。</p>')
  unsupported=add('unsupported','攻防11 折りたたみ説明','<!-- wp:details --><details class="wp-block-details"><summary>設定手順</summary><!-- wp:paragraph --><p>内容を削らず保全する。</p><!-- /wp:paragraph --></details><!-- /wp:details -->')
  add('dependent','攻防11 折りたたみ説明への案内','<p><a href="'+unsupported['link']+'">設定手順を開く</a></p>')
  add('after','攻防11 独立した太陽光制御','<p>後から追加した太陽光制御の説明。</p>')
  (out/'source-flush.html').write_bytes(submit(core,'flush'));write('source-status.json',readstatus())
 elif stage=='reconstruct':
  sys.exit(subprocess.run([sys.executable,str(pathlib.Path(__file__).with_name('game.py')),str(N),'reconstruct']).returncode)
 elif stage=='verify':
  x=json.loads((out/'source.json').read_text());r=json.loads((out/'result.json').read_text());ids=r['follow']['identities'];checks={}
  dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
  assert r['state']=='partial',r['state']
  assert r['result_summary']['verified']>0
  for name in ['before','after']:
   p=x['pages'][name];pid=ids['post:'+str(p['id'])];got=dest.rest('pages/'+str(pid)+'?context=edit')
   assert got['content']['raw']==p['content']['raw']
   assert p['title']['raw'] in html.unescape(dest.request('/?page_id='+str(pid))[0].decode())
   changed=got['content']['raw']+'\n<p>再構築後の通常編集と再保存。</p>'
   dest.rest('pages/'+str(pid),{'content':changed})
   assert dest.rest('pages/'+str(pid)+'?context=edit')['content']['raw']==changed
   assert '再構築後の通常編集と再保存。' in dest.request('/?page_id='+str(pid))[0].decode()
   checks[name]={'display_edit_resave':True}
  for name in ['unsupported','dependent']:
   assert 'post:'+str(x['pages'][name]['id']) not in ids
  held=r['held'];assert len(held)==2,held
  assert all(v.get('reason') and v.get('next_action') for v in held.values())
  assert any(v['next_action']=='resolve_dependency' for v in held.values()),held
  for name,p in x['pages'].items():assert core.rest('pages/'+str(p['id'])+'?context=edit')['content']['raw']==p['content']['raw']
  job=json.loads(run(D+['exec','-u','33','dm-community-recovery-php','php','/usr/local/bin/wp','--path=/app','eval','echo wp_json_encode(get_option("ozeki_resilience_construction_job_v1"));']))
  assert job['state']=='partial',job.get('state')
  write('verification.json',{'pass':True,'checks':checks,'held':held,'summary':r['result_summary'],'job_state':job['state'],'source_unchanged':True})
 elif stage=='inspect':
  dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
  cli=D+['exec','-u','33','dm-community-recovery-php','php','/usr/local/bin/wp','--path=/app']
  old=json.loads(run(cli+['eval','$u=get_user_by("login","ozeki_recovery");echo wp_json_encode(["id"=>$u->ID,"exists"=>metadata_exists("user",$u->ID,"locale"),"value"=>get_user_meta($u->ID,"locale",true)]);']))
  try:
   for locale,markers in [('ja',['一部の再構築が完了','次の操作：','攻防11 折りたたみ説明','参照先の対象が未完了']),('en_US',['Reconstruction partly completed','Next action:','攻防11 折りたたみ説明','A referenced item is incomplete.'])]:
    run(cli+['user','meta','update',str(old['id']),'locale',locale])
    body=dest.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode();(out/('destination-admin-'+locale+'.html')).write_text(body)
    for marker in markers:assert marker in html.unescape(body),(locale,marker)
   write('admin-languages.json',{'ja':True,'en_US':True,'target_reason_next_action':True})
  finally:
   run(cli+(['user','meta','update',str(old['id']),'locale',old['value']] if old['exists'] else ['user','meta','delete',str(old['id']),'locale']))
except Exception as e:
 write(stage+'-failure.json',{'error':str(e),'traceback':traceback.format_exc()});raise

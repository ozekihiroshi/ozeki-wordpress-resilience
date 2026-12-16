"""Exercise authenticated management endpoints; read results, never inject a plan/map."""
import importlib.util,json,subprocess,time

class Managed:
 def __init__(self,run,wp,name,b,docker):
  self.run,self.wp,self.name,self.b,self.docker=run,wp,name,b,docker
  sp=importlib.util.spec_from_file_location('management_http',b/'product/tools/reconstruct-markdown.py');self.m=importlib.util.module_from_spec(sp);sp.loader.exec_module(self.m)
 def user(self,site):return {'source':'source-operator','target':'destination-admin','third':'third-admin'}[site]
 def client(self,site):return self.m.NormalMarkdownClient(self.wp(site,'option','get','home').strip(),self.user(site),'isolated-only-123',True)
 def action(self,site,operation,**values):
  c=self.client(site);page=c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode()
  nonce=self.m.Fields(page).values['_wpnonce']
  c.request('/wp-admin/admin-post.php',dict(action='ozeki_resilience_construction',operation=operation,_wpnonce=nonce,**values))
  notice=self.wp(site,'eval','echo get_option(OzekiResilience\\M1\\ConstructionPreservation::key()."_notice");').strip()
  if notice!='confirmed':
   status=self.wp(site,'eval','echo wp_json_encode(OzekiResilience\\M1\\ConstructionJournal::status());')
   raise RuntimeError(site+' '+operation+' failed: '+status)
 def state(self,site):return json.loads(self.wp(site,'eval','echo wp_json_encode(get_option(OzekiResilience\\M1\\ConstructionPreservation::key()));'))
 def configure(self,site,protect,role='source'):
  c=self.client(site)
  page=c.request('/wp-admin/tools.php?page=ozeki-resilience')[0].decode()
  nonce=self.m.Fields(page).values['_wpnonce']
  c.request('/wp-admin/admin-post.php',dict(action='ozeki_resilience_settings',operation='configure',_wpnonce=nonce,bucket='synthetic',region='ap-northeast-1',prefix='isolated/',owner='000000000000',setup_role=role,retention_days='0',confirm_terms='1',**({'protect':'1'} if protect else {})))
  assert self.wp(site,'option','get','ozeki_resilience_settings_notice').strip()=='saved','Normal settings/start failed'
  active=self.wp(site,'eval','echo OzekiResilience\\M1\\RecordingState::recording()?"yes":"no";').strip()
  assert active==('yes' if protect else 'no'), 'Recording state differs from explicit setting'
 def initial(self,site):
  self.configure(site,False)
  self.action(site,'initial',trust_initial='1');s=self.state(site)
  self.configure(site,True)
  return {'cutoff':s['through'],'management_confirmed':True}
 def flush(self,site):
  self.action(site,'flush')
  state=self.state(site)
  page=self.client(site).request('/wp-admin/tools.php?page=ozeki-construction')[0].decode()
  assert 'Current recorded range is confirmed in storage.' in page or '現在の記録範囲は保存先で確定しています。' in page
  assert 'transfer pending' not in page.lower() and '転送待ち' not in page
  assert str(state['through'])+' / '+str(state['through']) in page
  return state
 def reconstruct(self,source,target,state):
  self.configure(target,False,'recovery')
  local=self.b/('objects-'+str(time.time_ns()));local.mkdir(mode=0o700)
  self.run('cp',self.name+'-'+source+':/tmp/construction-objects/.',str(local))
  self.run('exec',self.name+'-'+target,'mkdir','-p','/tmp/construction-objects')
  self.run('cp',str(local)+'/.',self.name+'-'+target+':/tmp/construction-objects/')
  self.run('exec',self.name+'-'+target,'chown','-R','www-data:www-data','/tmp/construction-objects')
  self.action(target,'prepare',private_gate='1',anonymous_checks='1',outbound_blocked='1',reader_only='1',worker_ready='1')
  try:self.action(target,'queue',commit=json.dumps(state['commit']))
  except Exception:
   ref=self.b/(target+'-diagnostic-ref.json');ref.write_text(json.dumps(state['commit']))
   diagnostic=self.wp(target,'--user='+self.user(target),'eval-file',str(self.b/'product/tests/construction-management/diagnose.php'),str(ref))
   raise RuntimeError('Management queue refused: '+diagnostic)
  runner=self.b/(target+'-runner.json');runner.write_text(json.dumps(self.docker+['exec',self.name+'-'+target]))
  command=['python3','-B',str(self.b/'product/tools/construction-worker.py'),'--wordpress','/var/www/html','--wp-cli','/tmp/wp.phar','--user',self.user(target),'--allow-root','--local-runner',str(runner),'--private-work-parent',str(self.b)]
  if target=='target' and source=='source':
   # Exit the actual CLI child immediately after durable registration, before
   # accept/verify. No product-side switches, simulated responses or journal edits.
   probe="""import os,runpy,sys
def stop(frame,event,result):
    if event!='return' or frame.f_code.co_name!='call' or not frame.f_code.co_filename.endswith('/reconstruct-kit.py'):return
    parent=frame.f_back.f_locals
    if parent.get('q',{}).get('endpoint')=='tablepress.import' and result:
        print('Interrupted:',frame.f_locals['self'].path,flush=True)
        os._exit(86)
sys.argv=sys.argv[1:]
sys.setprofile(stop)
runpy.run_path(sys.argv[0],run_name='__main__')
"""
   stopped=subprocess.run(command[:2]+['-c',probe]+command[2:],input='isolated-only-123\n',capture_output=True,text=True,timeout=600)
   assert stopped.returncode==86,(stopped.stderr[-800:],stopped.stdout[-500:])
   from pathlib import Path
   journal_path=Path(stopped.stdout.split('Interrupted: ')[-1].strip())
   assert journal_path.parent.parent==self.b and journal_path.name=='registration.json'
   previous=json.loads(journal_path.read_text())
   label=previous['operations'][-1]
   assert previous['result_ledger']['items'][label]['registration']=='registered'
   assert previous['result_ledger']['items'][label]['verification']=='pending'
   def table_ids():
    return sorted(self.wp(target,'post','list','--post_type=tablepress_table','--post_status=any','--field=ID').split())
   ids=table_ids()
   assert len(ids)>=2,ids
   command+=['--resume',str(journal_path.parent)]
  r=subprocess.run(command,input='isolated-only-123\n',capture_output=True,text=True,timeout=600)
  (self.b/(target+'-worker.txt')).write_text(r.stdout+'\n'+r.stderr)
  if r.returncode:raise RuntimeError('Managed worker failed: '+r.stdout[-1500:]+' '+r.stderr[-2000:])
  job=json.loads(self.wp(target,'option','get','ozeki_resilience_construction_job_v1','--format=json'))
  (self.b/(target+'-job-result.json')).write_text(json.dumps(job,indent=2))
  if '--resume' in command:
   after=json.loads(journal_path.read_text())
   assert table_ids()==ids and after['operations'].count(label)==1
   assert after['returned'][label]==previous['returned'][label]
   assert after['result_ledger']['items'][label]['verification']=='matched',after['held']
   (self.b/'table-resume.json').write_text(json.dumps({'label':label,'ids':ids,'verified':True}))
  assert job['state']=='registered_pending_use_check'
  counts=job['result']['result_summary']
  assert counts['registered']+counts['skipped']==counts['total'] and counts['verification_pending']==0 and counts['verified']==counts['registered']
  assert not any(counts[k] for k in ['outcome_unknown','mismatch','verification_error','unattempted'])
  (self.b/(target+'-common-summary.json')).write_text(json.dumps({'state':job['state'],'counts':counts,'items':job['result']['result_ledger']['items']},indent=2))
  # Read-only expectations use the immutable source record, not input to the worker.
  journal=json.loads(self.wp(source,'eval','echo wp_json_encode(OzekiResilience\\M1\\ConstructionOperations::stable());'))
  cutoff=job['result']['follow']['completed']
  return {'tail':[e for e in journal['entries'] if e['sequence'] in cutoff]},job['result']

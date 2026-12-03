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
 def flush(self,site):self.action(site,'flush');return self.state(site)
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
  r=subprocess.run(command,input='isolated-only-123\n',capture_output=True,text=True,timeout=600)
  (self.b/(target+'-worker.txt')).write_text(r.stdout+'\n'+r.stderr)
  if r.returncode:raise RuntimeError('Managed worker failed: '+r.stdout[-1500:]+' '+r.stderr[-2000:])
  job=json.loads(self.wp(target,'option','get','ozeki_resilience_construction_job_v1','--format=json'))
  (self.b/(target+'-job-result.json')).write_text(json.dumps(job,indent=2))
  assert job['state']=='registered_pending_use_check'
  counts=job['result']['result_summary']
  assert counts['registered']+counts['skipped']==counts['total'] and counts['verification_pending']==0 and counts['verified']==counts['registered']
  assert not any(counts[k] for k in ['outcome_unknown','mismatch','verification_error','unattempted'])
  (self.b/(target+'-common-summary.json')).write_text(json.dumps({'state':job['state'],'counts':counts,'items':job['result']['result_ledger']['items']},indent=2))
  # Read-only expectations use the immutable source record, not input to the worker.
  journal=json.loads(self.wp(source,'eval','echo wp_json_encode(OzekiResilience\\M1\\ConstructionOperations::stable());'))
  cutoff=job['result']['follow']['completed']
  return {'tail':[e for e in journal['entries'] if e['sequence'] in cutoff]},job['result']

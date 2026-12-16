"""Read UI in both languages; inject stopped-worker state only into synthetic destination."""
import importlib.util,json

def verify(run,wp,name,b):
 sp=importlib.util.spec_from_file_location('operational_http',b/'product/tools/reconstruct-markdown.py');m=importlib.util.module_from_spec(sp);sp.loader.exec_module(m)
 user='third-admin';site='third';uid=wp(site,'user','get',user,'--field=ID').strip()
 c=m.NormalMarkdownClient(wp(site,'option','get','home').strip(),user,'isolated-only-123',True)
 key='ozeki_resilience_construction_job_v1';saved=json.loads(wp(site,'option','get',key,'--format=json'))
 claim=wp(site,'option','get',key+'_claim').strip()
 checks={}
 try:
  for locale,needle in [('ja','復旧先の準備確認'),('en_US','Destination preparation')]:
   wp(site,'user','meta','update',uid,'locale',locale)
   page=c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode()
   expected='管理者による確認記録' if locale=='ja' else 'administrator confirmations'
   assert needle in page and expected in page, {'locale':locale,'heading_found':needle in page,'attestation_found':expected in page}
   assert 'Create initial preservation point' not in page and '初回保存を作成' not in page
   assert 'Local journal:' not in page and '操作記録：' not in page
   checks[locale]=True
  # Crash simulation: stale contact must not unlock a job or claim completion.
  stale={**saved,'state':'running','heartbeat_at':1};stale.pop('result',None)
  wp(site,'option','update',key,json.dumps(stale),'--format=json')
  page=c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode()
  assert 'Worker contact lost' in page and 'No result received' in page
  assert wp(site,'option','get',key+'_claim').strip()==claim
  wp(site,'--user='+user,'eval-file',str(b/'product/tools/construction-job.php'),'uncertain')
  uncertain=json.loads(wp(site,'option','get',key,'--format=json'));assert uncertain['state']=='outcome_unknown'
  try:wp(site,'--user='+user,'eval-file',str(b/'product/tools/construction-job.php'),'claim')
  except RuntimeError:checks['uncertain_retry_refused']=True
  else:raise AssertionError('Uncertain job restarted')
  assert wp(site,'option','get',key+'_claim').strip()==claim
  checks['stale_visible_claim_retained']=True
 finally:
  wp(site,'option','update',key,json.dumps(saved),'--format=json')
  wp(site,'user','meta','update',uid,'locale','en_US')
 return checks

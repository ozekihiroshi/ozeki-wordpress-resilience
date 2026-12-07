"""Run the coordinator, not just its exception-catching context manager."""
import importlib.util,json,pathlib,tempfile,subprocess,unittest
from types import SimpleNamespace
root=pathlib.Path(__file__).parents[1]
spec=importlib.util.spec_from_file_location('kit',root/'tools/reconstruct-kit.py');kit=importlib.util.module_from_spec(spec);spec.loader.exec_module(kit)

class Continuation(unittest.TestCase):
 def test_actual_php_plan_with_missing_acf_continues_independent_page(self):
  result=subprocess.run(['php',str(root/'tests/construction-plan-preparation.php'),'missing','--plan'],capture_output=True,text=True,check=True)
  p=json.loads(next(line[5:] for line in result.stdout.splitlines() if line.startswith('PLAN ')))
  with tempfile.TemporaryDirectory() as d:
   r,unused,calls,stored,api=self.scenario(d,None)
   out=r.run(p,lambda:{})
   self.assertTrue(out['execution_completed'],out);self.assertEqual(calls,['independent'])
   self.assertEqual(out['result_ledger']['items']['publish:10']['verification'],'matched')
   self.assertIn('acf',out['held']);self.assertEqual(out['state'],'partial')
 def scenario(self,d,fail):
  calls=[];stored={}
  class Client:
   url='https://destination.test';nonce='test'
   def rest(self,endpoint,body):
    calls.append(body['slug'])
    if body['slug']==fail:raise TimeoutError('injected lost response')
    n=len(stored)+101;stored[n]=body.copy();return {'id':n,'link':self.url+'/?page_id='+str(n)}
   def request(self,url,body,headers):
    n=int(url.split('/pages/')[1].split('&')[0]);return (json.dumps(stored[n]).encode(),{})
  def api(q):
   if q['operation']=='register-initial-post':stored[q['id']].update(q['arguments']);return q['id']
   if q['operation']=='prepare-initial-content':return {'arguments':q['material']['contract']['arguments']}
   if q['operation'] in ('verify-post','verify-authors'):return True
   raise AssertionError(q)
  r=kit.Reconstruction({'markdown':Client()},api,pathlib.Path(d)/'registration.json')
  posts=[];targets={};refs={}
  for n in range(1,4):
   posts.append(dict(ID=n,post_type='page',post_title='Page '+str(n),post_name='page-'+str(n),post_author=0,post_parent=0,post_content='Body '+str(n),post_excerpt='',post_password='',post_status='publish',post_date='2026-11-30 00:00:00',post_date_gmt='2026-11-29 15:00:00',comment_status='closed',ping_status='closed'))
   targets['shell:'+str(n)]={'comparison':'post-shell-fields','skip':False}
   targets['publish:'+str(n)]={'comparison':'rest-input-fields','skip':False}
   refs[str(n)]={'contract':{'references':[],'spans':[],'arguments':{'content':'Body '+str(n),'excerpt':''}}}
  p=dict(policy_sha256=r.results.FINGERPRINT,result_targets=targets,source='https://source.test',posts=posts,meta={},authors={},terms=[],taxonomies=[],relationships=[],tables={'tables':[]},forms={'forms':[]},acf=None,members=None,receipts=[],anchor={'through':0},tail=[],initial_references={'contents':refs})
  return r,p,calls,stored,api
 def test_middle_registration_failure_reaches_last_page_and_returns_all_results(self):
  with tempfile.TemporaryDirectory() as d:
   r,p,calls,stored,api=self.scenario(d,'page-2');out=r.run(p,lambda:{})
   self.assertTrue(out['execution_completed']);self.assertEqual(calls,['page-1','page-2','page-3'])
   self.assertEqual(out['state'],'partial');self.assertEqual(len(out['result_ledger']['items']),6)
   self.assertEqual(out['result_ledger']['items']['publish:3']['verification'],'matched')
   self.assertEqual(out['result_ledger']['items']['shell:2']['registration'],'outcome_unknown')
   self.assertTrue(out['held']['publish:2']['reason'])
   # No attempted registration (including an unknown one) is repeated on resume.
   before=list(calls);resume=kit.Reconstruction(r.c,api,pathlib.Path(d)/'registration.json',resume=True)
   again=resume.run(p,lambda:{})
   self.assertTrue(again['execution_completed']);self.assertEqual(calls,before)
 def test_source_unknown_does_not_block_later_recorded_operation(self):
  with tempfile.TemporaryDirectory() as d:
   r,p,calls,stored,api=self.scenario(d,None)
   p['tail']=[{'sequence':1,'state':'attempting','contract':{},'outputs':[]},{'sequence':2,'state':'rejected','contract':{},'outputs':[]}]
   p['deferred']={'recorded:1':['source outcome unknown']}
   p['result_targets'].update({'recorded:1':{'comparison':'not-yet-connected','skip':False},'recorded:2':{'comparison':'source-rejected','skip':True}})
   def combined(q):
    if q['operation']=='prepare-operation':return {'skip':True}
    return api(q)
   r.api=combined;out=r.run(p,lambda:{})
   self.assertTrue(out['execution_completed']);self.assertEqual(out['follow']['inspected_through'],2)
   self.assertIn(2,out['follow']['completed']);self.assertIn('recorded:1',out['held'])
 def test_readback_difference_keeps_registered_identity_for_following_work(self):
  with tempfile.TemporaryDirectory() as d:
   r,p,calls,stored,api=self.scenario(d,None)
   def mismatch(q):
    if q['operation']=='verify-post' and q['id']==102:raise r.readback.Difference('title differs')
    return api(q)
   r.api=mismatch;out=r.run(p,lambda:{})
   self.assertTrue(out['execution_completed']);self.assertEqual(out['result_ledger']['items']['shell:2']['verification'],'mismatch')
   self.assertEqual(out['result_ledger']['items']['publish:2']['verification'],'matched')
   self.assertEqual(out['result_ledger']['items']['publish:3']['verification'],'matched')
   self.assertNotIn('post:2',out['blocked']);self.assertEqual(out['held']['shell:2']['next_action'],'review_registered_content')
 def test_readback_difference_does_not_skip_remaining_work_inside_same_unit(self):
  with tempfile.TemporaryDirectory() as d:
   r,p,calls,stored,api=self.scenario(d,None)
   r.s['result_ledger']=r.results.inventory(p)
   reached=[]
   def difference():raise r.readback.Difference('stored text differs')
   with r.unit(['shell:1','publish:1'],['post:1']):
    r.call('shell:1',lambda:101)
    r.verify('shell:1',difference)
    reached.append('save')
    r.call('publish:1',lambda:101)
    r.verify('publish:1',lambda:True)
   self.assertEqual(reached,['save'])
   self.assertEqual(r.s['result_ledger']['items']['shell:1']['verification'],'mismatch')
   self.assertEqual(r.s['result_ledger']['items']['publish:1']['verification'],'matched')
   self.assertNotIn('post:1',r.blocked)
 def test_process_interruption_resumes_unattempted_page_without_repeating_unknown(self):
  with tempfile.TemporaryDirectory() as d:
   r,p,calls,stored,api=self.scenario(d,None);normal=r.c['markdown'].rest
   class Killed(BaseException):pass
   def interrupted(endpoint,body):
    if body['slug']=='page-2':calls.append('page-2');raise Killed()
    return normal(endpoint,body)
   r.c['markdown'].rest=interrupted
   with self.assertRaises(Killed):r.run(p,lambda:{})
   r.c['markdown'].rest=normal
   again=kit.Reconstruction(r.c,api,pathlib.Path(d)/'registration.json',resume=True).run(p,lambda:{})
   self.assertTrue(again['execution_completed']);self.assertEqual(calls,['page-1','page-2','page-3'])
   self.assertEqual(again['result_ledger']['items']['publish:3']['verification'],'matched')
if __name__=='__main__':unittest.main()

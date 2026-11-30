import importlib.util, pathlib, tempfile, unittest
from types import SimpleNamespace
root=pathlib.Path(__file__).parents[1]
spec=importlib.util.spec_from_file_location('kit',root/'tools/reconstruct-kit.py');kit=importlib.util.module_from_spec(spec);spec.loader.exec_module(kit)
class Partial(unittest.TestCase):
 def test_empty_php_deferred_map_still_runs_normal_registration(self):
  with tempfile.TemporaryDirectory() as d:
   r=kit.Reconstruction({'markdown':SimpleNamespace(url='https://destination.test')},lambda q:True,pathlib.Path(d)/'journal.json')
   r.readback.destination_available=lambda core,posts:None
   p={'policy_sha256':r.results.FINGERPRINT,'result_targets':{'authors':{'comparison':'normal-author-material','skip':False}},'deferred':[],'source':'https://source.test','posts':[],'meta':{},'authors':{},'terms':[],'taxonomies':[],'tables':{'tables':[]},'forms':{'forms':[]},'acf':None,'members':None,'receipts':[],'anchor':{'through':0},'tail':[]}
   result=r.run(p,lambda:{})
   self.assertEqual(result['state'],'registered_pending_remaining_scope_review')
   self.assertEqual(result['result_summary']['verified'],1)
 def test_missing_declared_reference_has_actionable_reason_before_bridge(self):
  with tempfile.TemporaryDirectory() as d:
   r=kit.Reconstruction({},None,pathlib.Path(d)/'journal.json')
   c={'spans':[{'type':'post-url','id':12}],'json_spans':[{'references':[{'type':'post','id':12}]}]}
   with self.assertRaisesRegex(ValueError,'Dependency incomplete: post-url:12'):r.require_references(c,{})
   r.require_references(c,{'post-url:12':'https://example.test/?p=99','post:12':99})
 def test_independent_unit_survives_and_failed_identity_is_not_reused(self):
  with tempfile.TemporaryDirectory() as d:
   r=kit.Reconstruction({},None,pathlib.Path(d)/'journal.json')
   p={'policy_sha256':r.results.FINGERPRINT,'result_targets':{k:{'comparison':'rest-input-fields','skip':False} for k in ['publish:12','publish:13']}}
   r.s['result_ledger']=r.results.inventory(p);r.deferred={};r.s['posts']['12']=99
   with r.unit(['publish:12']):raise ValueError('normal registration failed')
   with self.assertRaises(ValueError):r.mapped('posts',12)
   with r.unit(['publish:13']):
    r.call('publish:13',lambda:101);r.verify('publish:13',lambda:True)
   self.assertEqual(r.s['result_summary']['verified'],1)
   self.assertIn('next_action',r.s['result_ledger']['items']['publish:12'])
 def test_unknown_outcome_remains_unknown(self):
  with tempfile.TemporaryDirectory() as d:
   r=kit.Reconstruction({},None,pathlib.Path(d)/'journal.json');r.deferred={}
   r.s['result_ledger']=r.results.inventory({'policy_sha256':r.results.FINGERPRINT,'result_targets':{'image:3':{'comparison':'media-bytes','skip':False}}})
   with r.unit(['image:3']):r.call('image:3',lambda:(_ for _ in ()).throw(TimeoutError('timeout')))
   self.assertEqual(r.s['result_summary']['outcome_unknown'],1)
   self.assertEqual(r.s['result_ledger']['items']['image:3']['next_action'],'inspect_unknown')
if __name__=='__main__':unittest.main()

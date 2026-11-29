"""Small failure-focused tests; no WordPress, S3, or network."""
import copy,importlib.util,json,tempfile,unittest
from pathlib import Path
s=importlib.util.spec_from_file_location('results',Path(__file__).parents[1]/'tools/reconstruct-results.py');m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class Results(unittest.TestCase):
    def ledger(self):return m.inventory({'policy_sha256':m.FINGERPRINT,'result_targets':{'one':{'comparison':'markdown-source','skip':False},'two':{'comparison':'not-yet-connected','skip':False}}})
    def test_fixed_denominator(self):
        l=self.ledger();m.transition(l,'one','start');m.transition(l,'one','registered');m.transition(l,'one','matched')
        n=m.summary(l);self.assertEqual((n['total'],n['verified'],n['unattempted'],n['verification_pending']),(2,1,1,1))
    def test_unknown_and_no_retry(self):
        l=self.ledger();m.transition(l,'one','start');self.assertEqual(m.summary(l)['outcome_unknown'],1)
        m.transition(l,'one','unknown')
        with self.assertRaises(ValueError):m.transition(l,'one','start')
    def test_registration_not_verification(self):
        l=self.ledger();m.transition(l,'two','start');m.transition(l,'two','registered')
        with self.assertRaises(ValueError):m.transition(l,'two','matched')
        self.assertEqual(m.summary(l)['verified'],0)
    def test_policy_change_and_unknown_endpoint(self):
        with self.assertRaises(ValueError):m.inventory({'policy_sha256':'old','result_targets':{}})
        with self.assertRaises(ValueError):m.policy('/wp/v2/users')
    def test_source_mismatch_and_exact_bytes(self):
        import base64
        raw=b'<PLC> [literal] C:\\folder\\42\n'
        class C:
            def export(self,_):return raw,{}
        q={'endpoint':'markdown.import','arguments':{'files':{'ozmd_file':{'base64':base64.b64encode(raw).decode()}}}}
        before=copy.deepcopy(q);self.assertTrue(m.verify(q,12,{'markdown':C()}));self.assertEqual(q,before)
        q['arguments']['files']['ozmd_file']['base64']=base64.b64encode(raw+b'lost').decode()
        with self.assertRaises(m.Mismatch):m.verify(q,12,{'markdown':C()})
    def test_cf7_partial_update(self):
        sp=importlib.util.spec_from_file_location('partial_cf7',Path(__file__).parents[1]/'tools/reconstruct-contact-form.py');c=importlib.util.module_from_spec(sp);sp.loader.exec_module(c)
        client=object.__new__(c.NormalContactFormClient)
        client.cf7=lambda _: {'title':'Title','locale':'en_US','properties':{'form':{'content':'[text your-name]'},'additional_settings':{'content':''},'mail':{},'mail_2':{},'messages':{}}}
        self.assertEqual(client.verify(12,{'title':'Title'}),{})
        with self.assertRaises(ValueError):client.verify(12,{'title':'Missing'})
    def test_standard_post_parent_uses_wordpress_read_api(self):
        class C:
            nonce='test'
            def request(self,*_):return b'{"id":9}',{}
        calls=[]
        q={'endpoint':'/wp/v2/posts','arguments':{'parent':0}}
        self.assertTrue(m.verify(q,9,{'markdown':C()},api=lambda value:calls.append(value)))
        self.assertEqual(calls,[{'operation':'verify-post','id':9,'expected':{'post_parent':0}}])
        with self.assertRaises(m.Mismatch):m.verify(q,9,{'markdown':C()})
    def test_missing_verifier_not_pass(self):
        with self.assertRaises(ValueError):m.verify({'endpoint':'members.settings','arguments':{}},True,{})
    def test_atomic_and_interrupted_record(self):
        with tempfile.TemporaryDirectory() as t:
            p=Path(t)/'result.json';l=self.ledger();m.atomic_write(p,l);m.transition(l,'one','start');m.atomic_write(p,l)
            self.assertEqual(m.summary(json.loads(p.read_text()))['outcome_unknown'],1)
            p.with_name(p.name+'.pending').write_text('incomplete')
            with self.assertRaises(FileExistsError):m.atomic_write(p,{'wrong':True})
            self.assertEqual(json.loads(p.read_text()),l)
    def test_failure_not_matching(self):
        for state in ['mismatch','error']:
            l=self.ledger();m.transition(l,'one','start');m.transition(l,'one','registered');m.transition(l,'one',state)
            self.assertEqual(m.summary(l)['verified'],0)
if __name__=='__main__':unittest.main()

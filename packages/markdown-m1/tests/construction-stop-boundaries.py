"""Individual adapter failures must not cancel independent remaining records."""
import importlib.util,pathlib,tempfile,unittest
root=pathlib.Path(__file__).parents[1]
def load(name):
 s=importlib.util.spec_from_file_location(name,root/'tools'/('reconstruct-'+name+'.py'))
 m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
acf=load('acf');members=load('members')

class Boundaries(unittest.TestCase):
 def test_acf_failed_group_and_owner_leave_independent_records_usable(self):
  calls=[]
  class Client(acf.NormalAcfClient):
   url='https://destination.test'
   def __init__(self):pass
   def rest(self,path):return {'status':'active','version':'1'} if path.startswith('plugins/') else {'status':'draft'}
   def export(self,keys=None):return []
   def import_groups(self,groups):
    calls.append(groups[0]['key'])
    if groups[0]['key']=='bad':raise TimeoutError('lost group response')
   def save_values(self,pid,kind,values):
    calls.append(pid)
    if pid==102:raise TimeoutError('lost value response')
  p={'schema':'owr-normal-acf-registration-1','source_url':'https://source.test','version':'1','through':0,'held':{'unsupported':'original retained'},'groups':[{'key':k,'fields':[{'key':k,'name':k}]} for k in ['bad','good']],
     'posts':[{'origin_id':str(i),'type':'page','values':{('bad' if i==1 else 'good'):'value'}} for i in [1,2,3]]}
  with tempfile.TemporaryDirectory() as d:r=Client().rebuild(p,{'1':101,'2':102,'3':103},pathlib.Path(d)/'acf.json')
  self.assertEqual(calls,['bad','good',102,103]);self.assertEqual(r['posts'],{'3':103})
  self.assertEqual(r['state'],'completed_with_holds');self.assertIn('post:1',r['held']);self.assertIn('post:2',r['held'])
 def test_member_settings_and_mid_user_http_failure_do_not_cancel_later_user(self):
  calls=[]
  class Client(members.NormalMemberClient):
   url='https://destination.test'
   def __init__(self):pass
   def rest(self,path):return {'version':'1','status':'active'}
   def save_settings(self,*args):raise ValueError('setting unavailable')
   def save_field(self,f):calls.append('field');return {'key':'field'}
   def restriction(self,pid,*args):
    calls.append(pid)
    if pid==101:raise TimeoutError('lost restriction response')
   def create_member(self,item,password):
    calls.append(item['origin_id'])
    if item['origin_id']=='2':raise TimeoutError('lost account response')
    return int(item['origin_id'])+200
  p={'schema':'owr-normal-members-registration-1','source_url':'https://source.test','version':'1','held':{},'settings':{'wpmembers_fields':[{}]},'restrictions':[{'origin_id':i,'type':'page','value':'0'} for i in [1,2]],'users':[{'origin_id':str(i)} for i in [1,2,3]]}
  with tempfile.TemporaryDirectory() as d:r=Client().rebuild(p,{'1':101,'2':102},pathlib.Path(d)/'members.json',password_reset=True)
  self.assertEqual(calls,['field',101,102,'1','2','3']);self.assertEqual(r['users'],{'1':201,'3':203})
  self.assertEqual(r['state'],'completed_with_holds');self.assertEqual(set(r['held']),{'settings','restriction:1','user:2'})
if __name__=='__main__':unittest.main()

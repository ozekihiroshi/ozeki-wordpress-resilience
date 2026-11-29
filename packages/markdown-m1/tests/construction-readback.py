import importlib.util,unittest,copy
from pathlib import Path
s=importlib.util.spec_from_file_location('readback',Path(__file__).parents[1]/'tools/reconstruct-readback.py');m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
class Readback(unittest.TestCase):
 def test_definition_missing_or_changed(self):
  value={'fields':[{'key':'one','instructions':'<PLC> [literal]','choices':['001','42']}]};before=copy.deepcopy(value)
  m.subset(value,{**value,'normal_default':True});self.assertEqual(value,before)
  for actual in [{'fields':[]},{'fields':[{'key':'one','choices':['001','42']}]},{'fields':[{'key':'one','instructions':'<PLC> [literal]','choices':['42','001']}]}]:
   with self.assertRaises(m.Difference):m.subset(value,actual)
 def test_scalar_and_checkbox(self):
  class F:controls={'flag':{'type':'checkbox'}}
  m.controls({'flag':'0'},{},F());m.controls({'flag':'1'},{'flag':'1'},F())
  with self.assertRaises(m.Difference):m.controls({'flag':'1'},{},F())
  with self.assertRaises(m.Difference):m.controls({'company':'001'},{'company':'1'})
 def test_receipt_proof(self):
  entry={'result':{'id':10},'input':{'form_id':5}}
  good={'state':'completed','failed':{},'held':{},'verified':['10'],'channels':{'5':{'form_id':8}}}
  self.assertTrue(m.receipt(entry,good,8))
  for change in [{'verified':[]},{'channels':{'5':{'form_id':9}}},{'failed':{'10':'loss'}}]:
   with self.assertRaises(m.Difference):m.receipt(entry,{**good,**change},8)
 def test_slug_conflict_has_no_mutation(self):
  class C:
   def rest(self,path,*args):
    if args:raise AssertionError('Mutating availability check')
    return [{'id':1}]
  with self.assertRaises(m.Difference):m.destination_available(C(),[{'ID':4,'post_type':'post','post_name':'hello-world'}])
 def test_disabled_login_is_readable(self):
  class F:controls={'user_login':{'disabled':None,'value':'reader'}}
  m.controls({'user_login':'reader'},{},F())
  with self.assertRaises(m.Difference):m.controls({'user_login':'other'},{},F())
 def test_media_bytes_and_dimensions(self):
  class C:
   def rest(self,_):return {'source_url':'http://site.invalid/original.png','media_details':{'width':10,'height':20,'sizes':{}}}
   def request(self,_):return b'original',{}
  m.media(C(),8,b'original',{'media_details':{'width':10,'height':20}})
  with self.assertRaises(m.Difference):m.media(C(),8,b'different')
  with self.assertRaises(m.Difference):m.media(C(),8,expected={'media_details':{'width':20,'height':10}})
 def test_acf_omission(self):
  class C:
   def request(self,_):return b'<input name="acf[field_a]" value="001"/>',{}
  m.acf_values(C(),9,{'field_a':'001'})
  with self.assertRaises(m.Difference):m.acf_values(C(),9,{'field_a':'1'})
  with self.assertRaises(m.Difference):m.acf_values(C(),9,{'field_b':'001'})
 def test_member_page_and_url_pair(self):
  class F:
   controls={}
   values={'wpmem_settings_logpage':'12','wpmem_settings_logurl':'http://new.invalid/?page_id=12'}
  class C:
   settingsurl='/settings'
   def form(self,*_):return F()
   def rest(self,path):
    self.asserted=path
    return {'link':'http://new.invalid/?page_id=12'}
  c=C();body={'wpmem_admin_a':'update_settings','wpmem_settings_logpage':'12','wpmem_settings_logurl':''}
  m.member_body(c,'members.settings',True,body)
  self.assertEqual(c.asserted,'pages/12');self.assertEqual(body['wpmem_settings_logurl'],'')
  F.values['wpmem_settings_logurl']='http://old.invalid/?page_id=12'
  with self.assertRaises(m.Difference):m.member_body(c,'members.settings',True,body)
 def test_member_definition_meaning_not_internal_row_id(self):
  class F:values={}
  class C:
   settingsurl='/settings'
   def form(self,*_):return F()
  source={'0':17,'1':'Company','2':'company','3':'text','4':'y','5':'n','6':'n','profile':True}
  plan={'settings':{'wpmembers_fields':[source]},'restrictions':[],'users':[]}
  registered={'state':'completed','held':{},'settings':{'controls':{},'other_prepared_controls_preserved':True},'users':{}}
  actual={'company':{**source,'0':99,'6':'y'}}
  self.assertTrue(m.member_plan(C(),plan,{},registered,lambda _:actual))
  actual['company']['profile']=False
  with self.assertRaises(m.Difference):m.member_plan(C(),plan,{},registered,lambda _:actual)
 def test_member_type_specific_input(self):
  class F:
   controls={'add_display':{'type':'checkbox'},'add_required':{'type':'checkbox'},'add_profile':{'type':'checkbox'}}
   values={'add_name':'Company','add_option':'company','add_type':'text','add_order_id':'17','add_display':'y','add_profile':'y','add_placeholder':'Name','add_checkbox_label':''}
  class C:
   fieldurl='/fields'
   def form(self,*_):return F()
  body={'wpmem_admin_a':'add_field','add_name':'Company','add_option':'company','add_type':'text','add_order_id':'17','add_display':'y','add_required':'n','add_profile':'y','add_placeholder':'Name','add_checkbox_label':'0'}
  m.member_body(C(),'members.settings',True,body)
  F.values['add_placeholder']=''
  with self.assertRaises(m.Difference):m.member_body(C(),'members.settings',True,body)
 def test_readback_has_no_http_write(self):
  import ast
  tree=ast.parse(Path(m.__file__).read_text())
  for node in ast.walk(tree):
   if isinstance(node,ast.Call) and isinstance(node.func,ast.Attribute) and node.func.attr in ('request','rest'):
    self.assertEqual(len(node.args),1)
    self.assertFalse(node.keywords)
 def test_unknown_never_passes(self):
  with self.assertRaises(m.Difference):m.operation({'endpoint':'unknown','arguments':{}},True,{},None,None)
if __name__=='__main__':unittest.main()

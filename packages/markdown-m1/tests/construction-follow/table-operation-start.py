"""No baseline. Exercise the real dispatcher with a simulated HTTP transport."""
from pathlib import Path
import importlib.util
import json

def load(name):
    path=Path(__file__).resolve().parents[2]/'tools'/('reconstruct-'+name+'.py')
    spec=importlib.util.spec_from_file_location(name,path)
    module=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

dispatch=load('operations').dispatch
class Tables(load('tablepress').NormalTablePressClient):
    def __init__(self):
        self.url='https://example.invalid'
        self.op=self
        self.saved=[]
    def request(self,path,data=None):
        if 'action=import' in path:return (b'<input name="_wpnonce" value="test">',)
        if 'action=edit' in path:return (b"edit_table: 'test'",)
        assert path.endswith('admin-ajax.php')
        self.saved.append(data)
        return (b'{"success":true}',)
    def open(self,*args,**kwargs):
        class Response:
            url='https://example.invalid/?message=success_import&table_id=99'
            def read(self):return b''
        return Response()
    def export_table(self,tid):
        return {key:json.loads(value) if key in ('options','data','visibility') else value
                for key,value in ((k[11:-1],v) for k,v in self.saved[-1].items() if k.startswith('tablepress['))}

c=Tables()
def run(ep,body,target='99'):
    return dispatch({'endpoint':'tablepress.'+ep,'target':target,'arguments':{'body':body}}, {},
                    {'markdown':None,'tablepress':c},{},None)
def missing(t,target):
    count=len(c.saved)
    try:run('save',{'tablepress':t},target)
    except RuntimeError as exc:assert 'table' in str(exc)
    else:raise AssertionError('Unbound table accepted')
    assert len(c.saved)==count

change={'name':'x','description':'','data':'[["edit"]]','inherit':['options','visibility']}
missing(change,'99')
base={'name':'x','description':'','data':[['one']],'options':{'table_head':0},'visibility':{'rows':[1],'columns':[1]}}
assert run('import',{'import':{'form-field':json.dumps(base)}})=='99'
missing(change,'100')
missing({k:v for k,v in change.items() if k!='inherit'},'99')
run('save',{'tablepress':change})
assert c.export_table('99')['visibility']==base['visibility']
run('save',{'tablepress':dict(change,options='{"table_head":1}',inherit=['visibility'])})
run('save',{'tablepress':change})
assert c.export_table('99')['options']=={'table_head':1}
legacy=dict(change,options=json.dumps(base['options']),visibility=json.dumps(base['visibility']))
legacy.pop('inherit')
run('save',{'tablepress':legacy})
assert c.export_table('99')['options']==base['options']
print('PASS no baseline, missing origin, different table, absent marker, carry-forward, legacy')

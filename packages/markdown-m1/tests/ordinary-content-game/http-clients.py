"""Normal source-site authoring. Never supplies a reconstruction recipe or identity map."""
import pathlib,json,importlib.util,base64,re,struct,zlib,time,sys,subprocess,secrets,os,urllib.error
os.umask(0o077)
b=out
secret=json.loads(pathlib.Path('/srv/dm-recovery-gateway-20261116/secrets/access.json').read_text())
auth='Basic '+base64.b64encode(('ozeki:'+secret['recovery']).encode()).decode()
tools=pathlib.Path('/srv/dm-test-web/reconstruction/tools')
def load(k):
 s=importlib.util.spec_from_file_location('normal_'+k,tools/('reconstruct-'+k+'.py'));m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
mods={k:load(k) for k in ['markdown','tablepress','contact-form','members','acf']}
classes={'markdown':'NormalMarkdownClient','tablepress':'NormalTablePressClient','contact-form':'NormalContactFormClient','members':'NormalMemberClient','acf':'NormalAcfClient'}
clients={}
selected={'pages':['markdown','members'],'materials':['markdown','tablepress','contact-form'],'members':['markdown','members','acf'],'receipt':['markdown'],'navigation':['markdown','members']}.get(sys.argv[1] if len(sys.argv)>1 else '',list(classes))
for k,cls in classes.items():
 if k not in selected:continue
 parent=getattr(mods[k],cls)
 class Client(parent):
  def request(self,path,data=None,headers=None):
   headers=dict(headers or {});headers['Authorization']=auth
   try:return super().request(path,data,headers)
   except urllib.error.HTTPError as e:
    (b/'last-http-error.json').write_bytes(e.read());raise
 clients[k]=Client('https://test-web.community-energy.jp','ozeki_test',secret['wp_admin'],True)
 clients[k].op.addheaders=[('Authorization',auth)]
core=clients['markdown'];member=clients.get('members')

"""Remove only recorded synthetic source objects after preserving evidence."""
import os,pathlib,json,subprocess,sys
n=int(sys.argv[1]);assert 6<=n<=10
p=pathlib.Path(os.environ['OWR_ATTACK_ROOT'])/str(n);x=json.loads((p/'source.json').read_text())
D=['/srv/dm-laravel-clone-20261116/docker/docker','-H','unix:///srv/dm-laravel-clone-20261116/docker.sock'];cli=D+['exec','-u','33','dm-test-web','php','/usr/local/bin/wp','--path=/var/www/html','--skip-plugins=ozeki-resilience']
def run(a):return subprocess.run(a,check=True,capture_output=True,text=True,timeout=120).stdout
assert run(cli+['option','get','home']).strip()=='https://test-web.community-energy.jp'
ids={v['id'] for v in x['pages'].values()}
if 'doc' in x:ids.add(x['doc'])
if 'image' in x:ids.add(x['image']['id'])
for i in ids:
 v=json.loads(run(cli+['post','get',str(i),'--format=json']));assert v['post_title'].startswith('攻防'+str(n)) or v['post_title']=='availability-'+str(n),(i,v['post_title'])
for i in ids:run(cli+['post','delete',str(i),'--force'])
if 'table' in x:
 tid=x['table'];assert tid.isdigit()
 code='$id='+json.dumps(tid)+';$t=TablePress::$model_table->load($id);if(!str_starts_with($t["name"],"攻防10"))throw new Exception("Wrong table");TablePress::$model_table->delete($id);'
 run(cli+['eval',code])
(p/'source-trial-cleanup.json').write_text(json.dumps({'deleted':sorted(ids),'table':x.get('table'),'s3_untouched':True}))

import os
import pathlib,json,subprocess,sys,os
os.umask(0o077)
r=pathlib.Path(os.environ['OWR_ATTACK_ROOT'])/sys.argv[1];x=json.loads((r/'source.json').read_text());D=['/srv/dm-laravel-clone-20261116/docker/docker','-H','unix:///srv/dm-laravel-clone-20261116/docker.sock'];cli=D+['exec','-u','33','dm-test-web','php','/usr/local/bin/wp','--path=/var/www/html','--skip-plugins=ozeki-resilience']
def run(a):return subprocess.run(a,check=True,capture_output=True,text=True,timeout=90).stdout
assert run(cli+['option','get','home']).strip()=='https://test-web.community-energy.jp'
ids=[x[k] for k in ['page','child','doc','form'] if k in x]
if 'image' in x:ids.append(x['image']['id'])
for id in ids:
 p=json.loads(run(cli+['post','get',str(id),'--format=json']));assert p['post_title'].startswith('攻防') or p['post_title']=='game-diagram',(id,p['post_title'])
for id in ids:run(cli+['post','delete',str(id),'--force'])
if 'table' in x:
 tid=x['table'];assert tid.isdigit()
 code='$id='+json.dumps(tid)+';$t=TablePress::$model_table->load($id);if(!str_starts_with($t["name"],"攻防4"))throw new Exception("Wrong table");TablePress::$model_table->delete($id);'
 run(cli+['eval',code])
(r/'source-trial-cleanup.json').write_text(json.dumps({'deleted_trial_post_ids':ids,'table':x.get('table'),'old_content_untouched':True,'s3_untouched':True}));print('Only this round synthetic content cleaned',sys.argv[1])
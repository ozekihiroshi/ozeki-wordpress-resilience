import os
import pathlib,json,subprocess,sys,os,re
os.umask(0o077)
N=int(sys.argv[1]);ROOT=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);out=ROOT/str(N);out.mkdir(parents=True,exist_ok=True)
src=pathlib.Path(__file__).with_name('http-clients.py').read_text();exec(compile(src.replace('list(classes))', "['markdown'])"),'auth-clients','exec'))
D=['/srv/dm-laravel-clone-20261116/docker/docker','-H','unix:///srv/dm-laravel-clone-20261116/docker.sock']
def run(a):return subprocess.run(a,check=True,capture_output=True,text=True,timeout=180).stdout
cli=D+['exec','-u','33','dm-test-web','php','/usr/local/bin/wp','--path=/var/www/html','--skip-plugins=ozeki-resilience']
assert run(cli+['option','get','home']).strip()=='https://test-web.community-energy.jp'
archive=out/'prior-source-runtime.json';assert not archive.exists(),'Setup already executed'
archive.write_text(run(cli+['option','list','--search=ozeki_resilience*','--format=json']))
# Trial-series isolation only: preserve old runtime record above and every S3 object.
php='global $wpdb;foreach($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE CHAR(111,122,101,107,105,95,114,101,115,105,108,105,101,110,99,101,37)") as $k){if(!in_array($k,["ozeki_resilience_m1_config","ozeki_resilience_construction_mode"],true))delete_option($k);}wp_clear_scheduled_hook("ozeki_resilience_construction_flush");'
run(cli+['eval',php])
run_name=os.environ['OWR_ATTACK_RUN'];assert re.fullmatch(r'[A-Za-z0-9_-]+',run_name);prefix='sites/test-web/games/'+run_name+'/round-'+str(N)+'/'
for host,user,role in [('test-web.community-energy.jp','ozeki_test','source'),('backup-web.community-energy.jp','ozeki_recovery','recovery')]:
 c=type(core)('https://'+host,user,secret['wp_admin'],True);c.op.addheaders=[('Authorization',auth)]
 def submit(page,action,data,formid=None):
  markup=c.request('/wp-admin/tools.php?page='+page)[0].decode()
  if formid:markup=re.findall(r'<form\b[^>]*id="'+re.escape(formid)+r'"[^>]*>(.*?)</form>',markup,re.S)[0]
  nonce=mods['markdown'].Fields(markup).values['_wpnonce'];body=c.request('/wp-admin/admin-post.php',{'action':action,'_wpnonce':nonce,**data})[0];(out/(host+'-'+data['operation']+'.html')).write_bytes(body)
 submit('ozeki-resilience','ozeki_resilience_m1',{'operation':'configure','bucket':'ceri-link-resilience-lock-lab-121426368082','region':'ap-northeast-1','prefix':prefix,'owner':'121426368082','setup_role':role,'confirm_terms':'1','retention_days':'0','cleanup_keep_days':'90'},'owr-action-configure')
 if role=='source':
  submit('ozeki-resilience','ozeki_resilience_m1',{'operation':'whole_initial','trust_initial':'1'},'owr-action-whole_initial')
  submit('ozeki-construction','ozeki_construction',{'operation':'initial','trust_initial':'1'})
  submit('ozeki-resilience','ozeki_resilience_m1',{'operation':'configure','bucket':'ceri-link-resilience-lock-lab-121426368082','region':'ap-northeast-1','prefix':prefix,'owner':'121426368082','setup_role':role,'confirm_terms':'1','retention_days':'0','cleanup_keep_days':'90','protect':'1'},'owr-action-configure')
(out/'setup.json').write_text(json.dumps({'prefix':prefix,'old_runtime_archived':True,'existing_s3_objects_unchanged':True,'source_content_reset':False}));print('Independent trial series prepared',N,flush=True)
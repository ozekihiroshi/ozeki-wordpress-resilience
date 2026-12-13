from pathlib import Path
import subprocess,json,time,argparse,importlib.util,re,traceback
import threading
p=argparse.ArgumentParser(description='Offline normal-registration roundtrip. Synthetic environments only.')
p.add_argument('--config',type=Path,required=True)
p.add_argument('--work-dir',type=Path,required=True)
p.add_argument('--cases',default='main,review,native',help='main with optional review,native; or boundaries alone')
a=p.parse_args()
cases=a.cases.split(',')
only_boundaries=cases==['boundaries']
if not only_boundaries and (len(set(cases))!=len(cases) or 'main' not in cases or set(cases)-{'main','review','native'}):p.error('Select main and optionally review,native')
cfg=json.loads(a.config.read_text());b=a.work_dir.resolve();started=time.monotonic()
if b.exists():p.error('work-dir must be new; previous evidence is never overwritten')
b.mkdir(parents=True,mode=0o700)
import shutil,hashlib,uuid
product=Path(__file__).resolve().parents[2]
shutil.copytree(product,b/'product',ignore=shutil.ignore_patterns('__pycache__','.git','vendor','node_modules'))
for folder,files in [('construction-management',['plugin-fixture.php','managed-bridge.py']),('construction-follow',['roundtrip-operations.py','combined-operations.py','third-use.py'])]:
 for f in files:shutil.copyfile(product/'tests'/folder/f,b/f)
D=cfg['docker'];name='owr-sim-'+uuid.uuid4().hex[:12];label='ozeki.isolation='+name
result={'selected_cases':cases,'case_results':{},'configuration':cfg,'artifacts':{},'versions':{}};owned=False
plugins=['acf','markdown','tablepress','contact-form-7','flamingo','wp-members']
def digest(path):return hashlib.sha256(Path(path).read_bytes()).hexdigest()
sites=['source'] if only_boundaries else ['source','target','third']
for site in sites:
 profile=cfg.get('destination',cfg['source']) if site!='source' else cfg['source']
 if set(profile['plugins'])!=set(plugins):raise ValueError('Specify all six plugin artifacts')
 artifacts={k:{'sha256':digest(v['path']),'expected_version':v['version']} for k,v in profile['plugins'].items()}
 root=Path(profile['wordpress']['path']);h=hashlib.sha256()
 for f in sorted(root.rglob('*')):
  if f.is_file():h.update(f.relative_to(root).as_posix().encode());h.update(f.read_bytes())
 artifacts['wordpress']={'sha256':h.hexdigest(),'expected_version':profile['wordpress']['version']}
 result['artifacts'][site]=artifacts
result['artifacts']['wp_cli_sha256']=digest(cfg['wp_cli'])
result['source_sha256']=digest(__file__)
created={'containers':[],'volumes':[],'networks':[]}
mpm=b/'mpm.conf';mpm.write_text('StartServers 1\nMinSpareServers 1\nMaxSpareServers 1\nServerLimit 2\nMaxRequestWorkers 2\nMaxConnectionsPerChild 30\n')
stop_monitor=threading.Event()
def monitor():
 with (b/'resources.jsonl').open('a',buffering=1) as f:
  while not stop_monitor.is_set():
   row={'seconds':round(time.monotonic()-started,1)}
   for key in ['memory.current','memory.peak','memory.events','memory.swap.current']:
    p=Path('/sys/fs/cgroup/owrsim.slice')/key
    if p.exists():row[key]=p.read_text().strip()
   row['meminfo']=Path('/proc/meminfo').read_text();f.write(json.dumps(row)+'\n');stop_monitor.wait(5)
threading.Thread(target=monitor,daemon=True).start()

def run(*args,raw=None):
 r=subprocess.run(D+list(args),input=raw,capture_output=True,timeout=120)
 if r.returncode:raise RuntimeError(r.stderr.decode(errors='replace')[-2000:])
 if args[0]=='run' and '--name' in args:created['containers'].append(args[args.index('--name')+1])
 if args[:2]==('volume','create'):created['volumes'].append(args[-1])
 if args[:2]==('network','create'):created['networks'].append(args[-1])
 return r.stdout
def wp(site,*args):return run('exec',name+'-'+site,'php','/tmp/wp.phar','--allow-root',*args).decode()
try:
 run('network','create','--internal','--label',label,name)
 owned=True
 run('volume','create','--label',label,name+'-dbdata')
 run('run','-d','--name',name+'-db','--network',name,'--label',label,'--cgroup-parent','owrsim.slice','--memory','192m','--memory-swap','192m','-v',name+'-dbdata:/var/lib/mysql','-e','MARIADB_ROOT_PASSWORD=fixture','-e','MARIADB_DATABASE=fixture','-e','MARIADB_USER=fixture','-e','MARIADB_PASSWORD=fixture',cfg.get('db_image','mariadb:10.11'),'--innodb-buffer-pool-size=32M','--performance-schema=OFF','--max-connections=12')
 for _ in range(60):
  try:run('exec',name+'-db','healthcheck.sh','--connect','--innodb_initialized');break
  except RuntimeError:time.sleep(1)
 for site in sites:
  web=name+'-'+site;run('volume','create','--label',label,web)
  run('run','-d','--name',web,'--network',name,'--label',label,'--cgroup-parent','owrsim.slice','--memory','256m','--memory-swap','256m','-v',str(mpm)+':/etc/apache2/conf-enabled/zz-simulation.conf:ro','-v',web+':/var/www/html','-v',str(b)+':'+str(b),'-e','WORDPRESS_DB_HOST='+name+'-db','-e','WORDPRESS_DB_NAME=fixture','-e','WORDPRESS_DB_USER=fixture','-e','WORDPRESS_DB_PASSWORD=fixture','-e','WORDPRESS_TABLE_PREFIX='+site+'_','-e',"WORDPRESS_CONFIG_EXTRA=define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);",cfg.get('web_image','wordpress:php8.3-apache'))
  for _ in range(60):
   try:run('exec',web,'test','-f','/var/www/html/wp-config.php');break
   except RuntimeError:time.sleep(1)
  profile=cfg.get('destination',cfg['source']) if site!='source' else cfg['source']
  run('cp',profile['wordpress']['path']+'/.',web+':/var/www/html/');run('cp',cfg['wp_cli'],web+':/tmp/wp.phar')
  actual=wp(site,'core','version').strip()
  if actual!=profile['wordpress']['version']:raise RuntimeError('WordPress version mismatch: '+actual)
  result['versions'][site]={'wordpress':actual,'plugins':{}}
  login={'source':'source-operator','target':'destination-admin','third':'third-admin'}[site]
  wp(site,'core','install','--url=http://'+web+'.invalid','--title=Follow fixture','--admin_user='+login,'--admin_password=isolated-only-123','--admin_email='+login+'@example.invalid','--skip-email')
  ip=json.loads(run('inspect',web))[0]['NetworkSettings']['Networks'][name]['IPAddress'];wp(site,'option','update','home','http://'+ip);wp(site,'option','update','siteurl','http://'+ip)
  for plugin in ['acf','markdown','tablepress','contact-form-7','flamingo','wp-members']:
   artifact=profile['plugins'][plugin]
   run('cp',artifact['path'],web+':/tmp/'+plugin+'.zip');wp(site,'plugin','install','/tmp/'+plugin+'.zip','--activate')
   actual=wp(site,'plugin','get',artifact['slug'],'--field=version').strip()
   if actual!=artifact['version']:raise RuntimeError(plugin+' version mismatch: '+actual)
   result['versions'][site]['plugins'][plugin]=actual
  run('exec',web,'chown','-R','www-data:www-data','/var/www/html')
  spec=importlib.util.spec_from_file_location('members_setup',b/'product/tools/reconstruct-members.py');mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
  c=mod.NormalMemberClient('http://'+ip,login,'isolated-only-123',True)
  forms=[f for f in re.findall(r'<form\b[^>]*>.*?</form>',c.request(c.settingsurl)[0].decode(),re.S) if 'name="wpmem_onboarding_action"' in f]
  if len(forms)!=1:raise RuntimeError('Unexpected normal onboarding form')
  f=mod.Form(forms[0],None);v=f.values.copy();v.pop('optin',None);c.request(f.action or c.settingsurl,v)
  if site!='source':
   for n in range(5 if site=='target' else 9):c.rest('pages',{'title':'Prepared '+str(n),'status':'draft'})
 # Fresh WordPress sample content is not part of a prepared empty reconstruction target.
 # Remove only these synthetic installer examples through normal deletion; never source content.
 for site in sites[1:]:
  for pid in [1,2]:
   try:wp(site,'post','get',str(pid),'--field=ID')
   except RuntimeError:continue
   wp(site,'post','delete',str(pid),'--force')
 # Server-owned boundary: host gateway/loopback allowed; sibling anonymous client denied.
 gateway=json.loads(run('network','inspect',name))[0]['IPAM']['Config'][0]['Gateway']
 rule=('<Directory /var/www/html>\nRequire ip 127.0.0.1 ::1 '+gateway+'\n</Directory>\n').encode()
 for site in sites[1:]:
  web=name+'-'+site
  run('exec','-i',web,'sh','-c','cat > /etc/apache2/conf-enabled/owr-private.conf',raw=rule)
  run('exec',web,'sh','-c','mkdir -p /var/www/html/wp-content/uploads; printf synthetic > /var/www/html/wp-content/uploads/owr-probe.txt')
  run('exec',web,'apache2ctl','-k','graceful')
 def anonymous_probe():
  out={}
  for site in sites[1:]:
   url=wp(site,'option','get','home').strip()
   for path in ['/','/?rest_route=/wp/v2/pages','/wp-content/uploads/owr-probe.txt']:
    script='$c=stream_context_create(["http"=>["ignore_errors"=>true,"timeout"=>10]]);file_get_contents('+json.dumps(url+path)+',false,$c);echo $http_response_header[0];'
    status=run('exec',name+'-source','php','-r',script).decode()
    if ' 403 ' not in status:raise RuntimeError('Anonymous boundary failed: '+site+' '+path+' '+status)
    out[site+path]=status
  return out
 result['anonymous_before']=anonymous_probe()
 result['environment_seconds']=round(time.monotonic()-started,3)
 for site in sites:
  web=name+'-'+site;run('exec',web,'mkdir','-p','/tmp/product','/var/www/html/wp-content/mu-plugins');run('cp',str(b/'product')+'/.',web+':/tmp/product/')
  config={'bucket':'synthetic','region':'ap-northeast-1','prefix':'isolated/','owner':'000000000000','setup_role':'source' if site=='source' else 'recovery','protect':False}
  wp(site,'option','update','ozeki_resilience_m1_config',json.dumps(config),'--format=json')
  wp(site,'option','update','fixture_submission_count','0')
  run('cp',str(b/'product/tests/construction-management/fixture.php'),web+':/var/www/html/wp-content/mu-plugins/managed.php')
  run('cp',str(b/'plugin-fixture.php'),web+':/var/www/html/wp-content/mu-plugins/observations.php')
 result['input_boundaries']=json.loads(wp('source','--user=source-operator','eval-file',str(b/'product/tests/construction-management/input-boundaries-runtime.php')))
 result['pure_runtime']=json.loads(wp('source','--user=source-operator','eval-file',str(b/'product/tests/construction-management/pure-runtime.php')))
 t=time.monotonic();result['fast_contract']=run('exec',name+'-source','php','/tmp/product/tests/construction-initial-content.php').decode()
 result['contract_process_seconds']=round(time.monotonic()-t,3)
 result['form_contract']=subprocess.run(['python3',str(b/'product/tests/construction-normal-dispatch.py')],capture_output=True,text=True,check=True).stdout
 spec=importlib.util.spec_from_file_location('plugin_operations',b/'roundtrip-operations.py');mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
 bridge_spec=importlib.util.spec_from_file_location('managed_bridge',b/'managed-bridge.py');bridge=importlib.util.module_from_spec(bridge_spec);bridge_spec.loader.exec_module(bridge)
 if only_boundaries:
  spec=importlib.util.spec_from_file_location('upload_continuation',product/'tests/construction-management/upload-continuation.py')
  probe=importlib.util.module_from_spec(spec);spec.loader.exec_module(probe)
  result['uploads']=probe.verify(bridge.Managed(run,wp,name,b,D),wp)
  result['case_results']['boundaries']={'passed':True}
  result['passed']=True
 else:
  t=time.monotonic()
  try:
   result['plugins']=mod.execute(run,wp,name,b,bridge.Managed(run,wp,name,b,D))
   result['passed']=result['plugins']['passed']
  except AssertionError:
   result['main_failure']=traceback.format_exc();result['passed']=False
   if not cfg.get('diagnose_known_partial'):raise
   spec=importlib.util.spec_from_file_location('partial_use',b/'product/tests/construction-management/partial-use.py');partial=importlib.util.module_from_spec(spec);spec.loader.exec_module(partial)
   try:result['partial_use']=partial.verify(run,wp,name,b)
   except Exception as e:result['partial_use']={'passed':False,'error':str(e),'traceback':traceback.format_exc()}
  result['case_results']['main']={'passed':result['passed'],'seconds':round(time.monotonic()-t,3)}
  result['common_results']={site:json.loads((b/(site+'-common-summary.json')).read_text()) for site in ['target','third'] if (b/(site+'-common-summary.json')).exists()}
  if result['passed'] and 'review' in cases:
   t=time.monotonic()
   result['review_runtime']=json.loads(wp('third','--user=third-admin','eval-file',str(b/'product/tests/construction-management/review-runtime.php')))
   spec=importlib.util.spec_from_file_location('review_use',b/'product/tests/construction-management/review-use.py');review=importlib.util.module_from_spec(spec);spec.loader.exec_module(review)
   result['review_use']=review.verify(run,wp,name,b)
   result['case_results']['review']={'passed':True,'seconds':round(time.monotonic()-t,3)}
  if (result['passed'] or (cfg.get('diagnose_known_partial') and (b/'third-job-result.json').exists())) and 'native' in cases:
   t=time.monotonic()
   try:
    result['native_readback']=json.loads(wp('third','--user=third-admin','eval-file',str(b/'product/tests/construction-management/native-readback.php')))
    result['case_results']['native']={'passed':True,'seconds':round(time.monotonic()-t,3)}
   except Exception as e:result['case_results']['native']={'passed':False,'error':str(e)}
  spec=importlib.util.spec_from_file_location('operational_check',b/'product/tests/construction-management/operational-check.py');operational=importlib.util.module_from_spec(spec);spec.loader.exec_module(operational)
  try:result['operational_ui']=operational.verify(run,wp,name,b)
  except Exception as e:result['operational_ui']={'passed':False,'error':str(e),'traceback':traceback.format_exc()}
  result['anonymous_after']=anonymous_probe()
  if any(v.get('passed') is False for v in result['case_results'].values()) or result.get('operational_ui',{}).get('passed') is False:result['passed']=False
  for case in set(['main','review','native'])-set(cases):result['case_results'][case]={'state':'not_selected'}
except Exception as e:
 result['error']=str(e);result['traceback']=traceback.format_exc();result['passed']=False
 for site in sites:
  try:result[site+'_recording']=json.loads(wp(site,'eval','echo wp_json_encode(["status"=>OzekiResilience\\M1\\ConstructionJournal::status(),"gap"=>get_option("ozeki_resilience_construction_local_v1_gap")]);'))
  except Exception:pass
finally:
 stop_monitor.set()
 result['kept']=False;result['cleanup_errors']=[]
 if owned:
  for kind,command in [('containers',['rm','-f']),('volumes',['volume','rm']),('networks',['network','rm'])]:
   for resource in reversed(created[kind]):
    try:
     inspect=['inspect',resource] if kind=='containers' else [kind[:-1],'inspect',resource]
     info=json.loads(run(*inspect))[0]
     labels=info['Config']['Labels'] if kind=='containers' else info['Labels']
     if labels.get('ozeki.isolation')!=name:raise RuntimeError('Resource ownership mismatch')
     run(*command,resource)
    except Exception as e:result['cleanup_errors'].append(str(e))
 result['total_seconds']=round(time.monotonic()-started,3);b.joinpath('result.json').write_text(json.dumps(result,ensure_ascii=False,indent=2));print(json.dumps(result,ensure_ascii=False,indent=2))
if not result.get('passed') or result['cleanup_errors']:raise SystemExit(1)

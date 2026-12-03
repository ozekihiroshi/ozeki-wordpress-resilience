"""Explicit current-product contracts. See current-contracts.md for retired APIs."""
import json,subprocess,sys,time
from pathlib import Path
root=Path(__file__).resolve().parent
results=[]
for command in json.loads((root/'current-contracts.json').read_text()):
 started=time.monotonic()
 try:
  r=subprocess.run(command,cwd=root,capture_output=True,text=True,timeout=120)
  results.append({'test':command[1],'exit':r.returncode,'seconds':round(time.monotonic()-started,3)})
  print(('PASS ' if r.returncode==0 else 'FAIL ')+command[1],flush=True)
  if r.returncode:print(r.stdout+'\n'+r.stderr,flush=True)
 except subprocess.TimeoutExpired:
  results.append({'test':command[1],'exit':'timeout'});print('TIMEOUT '+command[1],flush=True)
for path in [*root.parent.joinpath('src').glob('*.php'),root.parent/'ozeki-wordpress-resilience.php']:
 r=subprocess.run(['php','-l',str(path)],capture_output=True,text=True)
 if r.returncode:results.append({'test':str(path),'exit':r.returncode});print(r.stdout+r.stderr)
print(json.dumps({'results':results,'passed':all(r['exit']==0 for r in results)},indent=2))
sys.exit(0 if all(r['exit']==0 for r in results) else 1)

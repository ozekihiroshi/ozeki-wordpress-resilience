"""Runs one new case, retaining product failures and inspecting useful results."""
import os,pathlib,subprocess,sys,json,time
n=int(sys.argv[1]);assert 6<=n<=10
assert not os.environ.get('OWR_ATTACK_COMMIT_FILE'),'Use availability-fallback.py for an earlier checkpoint'
root=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);root.mkdir(parents=True,exist_ok=True)
out=root/str(n);out.mkdir(exist_ok=True);here=pathlib.Path(__file__).parent
failed=False
for stage in ['setup','author','reconstruct','verify','inspect']:
 command=[sys.executable,str(here/('setup.py' if stage=='setup' else 'availability-game.py')),str(n)]+([] if stage=='setup' else [stage])
 start=time.monotonic()
 with (out/(stage+'-execution.log')).open('w') as log:r=subprocess.run(command,stdout=log,stderr=subprocess.STDOUT)
 result={'round':n,'stage':stage,'exit':r.returncode,'seconds':round(time.monotonic()-start,2)}
 (out/(stage+'-execution.json')).write_text(json.dumps(result));print(json.dumps(result),flush=True)
 print((out/(stage+'-execution.log')).read_text()[-1300:],flush=True)
 failed=failed or r.returncode!=0
 if stage=='setup' and r.returncode:sys.exit(r.returncode)
sys.exit(2 if failed else 0)

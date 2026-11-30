"""Repeatable partial-reconstruction regression in the two existing trial sites."""
import os,pathlib,subprocess,sys,json,time
root=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);out=root/'11';out.mkdir(parents=True,exist_ok=True)
here=pathlib.Path(__file__).parent
for stage in ['setup','author','reconstruct','verify','inspect']:
 command=[sys.executable,str(here/('setup.py' if stage=='setup' else 'partial-game.py')),'11']+([] if stage=='setup' else [stage])
 start=time.monotonic()
 with (out/(stage+'-execution.log')).open('w') as log:r=subprocess.run(command,stdout=log,stderr=subprocess.STDOUT)
 result={'stage':stage,'exit':r.returncode,'seconds':round(time.monotonic()-start,2)}
 (out/(stage+'-execution.json')).write_text(json.dumps(result));print(json.dumps(result),flush=True)
 print((out/(stage+'-execution.log')).read_text()[-1500:],flush=True)
 if r.returncode:sys.exit(r.returncode)

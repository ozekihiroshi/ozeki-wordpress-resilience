import os
import subprocess,pathlib,json,sys,time
n=sys.argv[1];out=pathlib.Path(os.environ['OWR_ATTACK_ROOT'])/n
for stage in ['author','reconstruct','verify']:
 start=time.monotonic()
 with (out/(stage+'-execution.log')).open('w') as log:r=subprocess.run([sys.executable,str(pathlib.Path(__file__).with_name('game.py')),n,stage],stdout=log,stderr=subprocess.STDOUT)
 print(json.dumps({'round':n,'stage':stage,'exit':r.returncode,'seconds':round(time.monotonic()-start,1)}),flush=True)
 print((out/(stage+'-execution.log')).read_text()[-1600:],flush=True)
 if r.returncode:sys.exit(r.returncode)

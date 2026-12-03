"""Exercise bridge authorization without fixture constants, storage or mutations."""
from pathlib import Path
import subprocess,tempfile,json
root=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as d:
 request=Path(d)/'request.json';request.write_text(json.dumps({'operation':'post-url','id':12}))
 for mode,cli,admin,accepted in [(True,True,True,True),(False,True,True,True),(True,False,True,False),(True,True,False,False)]:
  program="<?php define('ABSPATH','/');define('WP_CLI',"+str(cli).lower()+");function get_option($k,$v=''){return "+("'enabled'" if mode else "'disabled'")+";}function current_user_can($c){return "+str(admin).lower()+";}function get_permalink($id){return 'https://target.invalid/?p='.$id;}function wp_json_encode($v){return json_encode($v);}$args=["+repr(str(request))+"];require "+repr(str(root/'tools/construction-api.php'))+";"
  r=subprocess.run(['php'],input=program,text=True,capture_output=True)
  assert (r.returncode==0)==accepted,(mode,cli,admin,r.stderr)
  if accepted:assert json.loads(r.stdout)=='https://target.invalid/?p=12'
print('PASS normal selected mode without fixture constants; single mode; non-CLI/non-admin denied')

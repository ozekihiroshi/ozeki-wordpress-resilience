"""Explicitly select the saved pre-attack checkpoint through the ordinary queue UI."""
import os,pathlib,subprocess,sys,json
source_root=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);case=int(sys.argv[1]);assert 6<=case<=10
checkpoint=source_root/str(case)/'healthy-source-status.json';assert checkpoint.exists()
root=source_root/'fallback';(root/str(case)).mkdir(parents=True,exist_ok=True)
os.environ['OWR_ATTACK_ROOT']=str(root);os.environ['OWR_ATTACK_COMMIT_FILE']=str(checkpoint)
script=pathlib.Path(__file__).with_name('game.py')
run_result=subprocess.run([sys.executable,str(script),str(case),'reconstruct'])
if run_result.returncode:sys.exit(run_result.returncode)
sys.argv=[sys.argv[0],str(case),'verify']
exec(compile(script.read_text().split('\ntry:\n',1)[0],'shared-http-harness','exec'))
original=json.loads((source_root/str(case)/'source.json').read_text())['pages']['healthy_before']
r=json.loads((out/'result.json').read_text());pid=r['follow']['identities']['post:'+str(original['id'])]
dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
p=dest.rest('pages/'+str(pid)+'?context=edit');assert p['content']['raw']==original['content']['raw']
body=dest.request('/?page_id='+str(pid))[0].decode();assert '独立した電力監視の説明' in body
changed=p['content']['raw']+'\n<p>以前の確定点から復旧した資料の追記</p>'
dest.rest('pages/'+str(pid),{'content':changed});assert dest.rest('pages/'+str(pid)+'?context=edit')['content']['raw']==changed
assert '以前の確定点から復旧した資料の追記' in dest.request('/?page_id='+str(pid))[0].decode()
write('verification.json',{'pass':True,'scope':'prior confirmed point only; later content deliberately absent, not repaired','through':json.loads(checkpoint.read_text())['preservation']['through'],'normal_display_edit_resave':True,'worker_summary':r.get('result_summary')})
print(json.dumps({'fallback':case,'pass':True,'scope':'prior confirmed point only'}),flush=True)

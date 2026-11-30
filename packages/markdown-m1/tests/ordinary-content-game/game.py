import os
"""Five ordinary-operation adversarial trials. No product changes or repair."""
import pathlib,json,subprocess,sys,os,time,traceback,urllib.request,urllib.error,html,re
os.umask(0o077)
ROOT=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);ROOT.mkdir(exist_ok=True)
N=int(sys.argv[1]);stage=sys.argv[2];out=ROOT/str(N);out.mkdir(exist_ok=True)
# Reuse authentication and ordinary HTTP form clients only, not the old scenario.
source=pathlib.Path(__file__).with_name('http-clients.py').read_text()

exec(compile(source.replace('list(classes))', "(['markdown','tablepress'] if N==4 else ['markdown','contact-form'] if N==5 else ['markdown']))"),'existing-http-clients','exec'))
D=['/srv/dm-laravel-clone-20261116/docker/docker','-H','unix:///srv/dm-laravel-clone-20261116/docker.sock']
def run(a):return subprocess.run(a,check=True,capture_output=True,text=True,timeout=180).stdout
def write(name,obj): (out/name).write_text(json.dumps(obj,ensure_ascii=False,indent=2))
def submit(c,operation,**kwargs):
 markup=c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode();nonce=mods['markdown'].Fields(markup).values['_wpnonce']
 return c.request('/wp-admin/admin-post.php',{'action':'ozeki_construction','operation':operation,'_wpnonce':nonce,**kwargs})[0]
def readstatus():return json.loads(run(D+['exec','-u','33','dm-test-web','php','/usr/local/bin/wp','--path=/var/www/html','eval-file','/tmp/readiness.php']))
def page(title,body,**extra):return core.rest('pages',dict(title=title,content=body,status='publish',**extra))
try:
 if stage=='author':
  assert not (out/'source.json').exists(),'Do not replay completed authoring'
  plans={1:'Parent page, child page, rename slug, then link with query and fragment',2:'Upload image, resized image block, link to original and caption edit',3:'Markdown code example, Unicode, reference-style link and fragment',4:'TablePress empty/zero/backslash cells, hidden row and ordinary strong markup',5:'CF7 select, checkbox defaults, date and custom field names with hash embedding'}
  write('plan.json',{'round':N,'hypothesis':plans[N],'expected':'ordinary saved content, relationships, display and editing survive reconstruction','source':'test-web','destination':'backup-web','product_changes':False})
  x={}
  if N==1:
   par=page('攻防1 親ページ','<p>親ページの説明</p>',slug='game-parent');child=page('攻防1 子ページ','<h2 id="step-2">手順二</h2><p>配線の確認</p>',parent=par['id'],slug='game-child')
   child=core.rest('pages/'+str(child['id']),{'slug':'game-child-revised'})
   body='<p><a href="'+child['link']+('&' if '?' in child['link'] else '?')+'view=full#step-2">子ページの手順へ</a></p>'
   par=core.rest('pages/'+str(par['id']),{'content':body})
   x={'page':par['id'],'child':child['id'],'body':par['content']['raw'] if 'raw' in par['content'] else body,'child_url':child['link'],'markers':['子ページの手順へ'],'kind':'page'}
  elif N==2:
   import struct,zlib
   def chunk(k,v):return struct.pack('>I',len(v))+k+v+struct.pack('>I',zlib.crc32(k+v)&0xffffffff)
   png=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',800,480,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\0'+b'\x45\x98\x67'*800)*480))+chunk(b'IEND',b'')
   image=json.loads(core.request('/?rest_route=/wp/v2/media',png,{'X-WP-Nonce':core.nonce,'Content-Type':'image/png','Content-Disposition':'attachment; filename="game-diagram.png"'})[0])
   im=core.rest('media/'+str(image['id']),{'alt_text':'端子 A & B','caption':'試験図・第2版'});small=im['media_details']['sizes']['medium']['source_url']
   body='<!-- wp:image {"id":'+str(im['id'])+',"sizeSlug":"medium","linkDestination":"media"} --><figure class="wp-block-image size-medium"><a href="'+im['source_url']+'"><img src="'+small+'" alt="端子 A &amp; B" class="wp-image-'+str(im['id'])+'"/></a><figcaption class="wp-element-caption">試験図・第2版</figcaption></figure><!-- /wp:image -->'
   p=page('攻防2 サイズ別画像',body);x={'page':p['id'],'image':im,'body':body,'markers':['試験図・第2版'],'kind':'image'}
  elif N==3:
   old=json.loads(pathlib.Path('/srv/dm-test-web/admin/cycle-rc2-20261130/source-actions.json').read_text());target=core.rest('pages/'+str(old['objects']['public-introduction']))['link']
   raw='# 制御のメモ α・β\n\nコード例（実行しない）：\n\n```text\n[table id="999" /]\nC:\\manual\\PLC\n```\n\n[手順への参照][guide]\n\n[guide]: '+target+'#top\n\n値は 0、空欄、A & B を区別します。\n'
   doc=core.import_document(raw.encode(),'game-reference.md');core.save(doc,raw.encode(),{'title':'攻防3 Markdown参照','slug':'game-markdown-reference','status':'publish','password':'','date':'2026-11-29 12:00:00','author_destination':core.me['id']})
   body='[ozeki_markdown_document id="'+str(doc)+'"]';p=page('攻防3 埋込み',body)
   x={'page':p['id'],'doc':doc,'raw':raw,'body':body,'markers':['制御のメモ','C:\\manual\\PLC'],'kind':'markdown'}
  elif N==4:
   table={'name':'攻防4 測定表','description':'空欄とゼロの区別','data':[['項目','値','注記'],['電流','0',''],['非表示行','123','未公開の試験値'],['経路','C:\\manual\\PLC','<strong>要確認</strong>']],'options':{'table_head':1,'table_foot':0,'use_datatables':False},'visibility':{'rows':[1,1,0,1],'columns':[1,1,1]}}
   tid=clients['tablepress'].import_table(table);table=clients['tablepress'].export_table(tid);table['data'][1][2]='再測定';clients['tablepress'].save_table(tid,table)
   body='[table id="'+tid+'" /]';p=page('攻防4 表の埋込み',body);x={'page':p['id'],'table':tid,'expected_table':clients['tablepress'].export_table(tid),'body':body,'markers':['再測定','要確認'],'kind':'table'}
  else:
   form={'title':'攻防5 技術相談','locale':'ja','form':'<label>お名前 [text* contact-name]</label>\n<label>メール [email* contact-email]</label>\n<label>設備 [select equipment first_as_label "選択してください" "PLC" "太陽光"]</label>\n[checkbox checks use_label_element default:1 "電圧" "電流"]\n[date inspection-date]\n[textarea details "C:\\manual\\PLC"]\n[submit "相談を送信"]','additional_settings':'skip_mail: on\nflamingo_email: "[contact-email]"\nflamingo_name: "[contact-name]"\nflamingo_subject: "設備の相談"','context':'save'}
   f=clients['contact-form'].cf7(payload=form);fid=f['id'];inputs=clients['contact-form'].inputs(clients['contact-form'].cf7(fid));inputs['form']=inputs['form'].replace('相談を送信','内容を確認して送信');clients['contact-form'].save_form(fid,inputs)
   h=next(t['hash'] for t in clients['contact-form'].cf7() if t['id']==fid);body='[contact-form-7 id="'+h+'"]';p=page('攻防5 問い合わせ',body)
   x={'page':p['id'],'form':fid,'expected_form':clients['contact-form'].inputs(clients['contact-form'].cf7(fid)),'body':body,'markers':['equipment','inspection-date','内容を確認して送信'],'kind':'form'}
  x['source_page']=core.rest('pages/'+str(x['page'])+'?context=edit');render=core.request('/?page_id='+str(x['page']))[0];(out/'source-display.html').write_bytes(render)
  write('source.json',x);submit(core,'flush');s=readstatus();write('source-status.json',s)
  print(json.dumps({'round':N,'source_saved':True,'journal':s['journal'],'through':s['preservation'].get('through'),'review':s['preservation'].get('reference_review',{}).get('state')}),flush=True)
 elif stage=='reconstruct':
  s=readstatus();write('source-before-reconstruction.json',s)
  # Reset only the explicitly authorized disposable destination; never the source.
  cli=D+['exec','-u','33','dm-community-recovery-php','php','/usr/local/bin/wp','--path=/app','--skip-plugins=ozeki-resilience']
  assert run(cli+['option','get','home']).strip()=='https://backup-web.community-energy.jp'
  (out/'prior-destination-state.json').write_text(run(cli+['option','list','--search=ozeki_resilience*','--format=json']))
  run(D+['cp',str(pathlib.Path(__file__).with_name('reset.php')),'dm-community-recovery-php:/tmp/game-reset.php'])
  (out/'reset-result.json').write_text(run(cli+['eval-file','/tmp/game-reset.php']))
  dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
  submit(dest,'prepare',**{k:'1' for k in ['private_gate','anonymous_checks','outbound_blocked','reader_only','worker_ready']})
  selection=os.environ.get('OWR_ATTACK_COMMIT_FILE')
  commit=(json.loads(pathlib.Path(selection).read_text()) if selection else s)['preservation']['commit'];write('selected-commit.json',commit)
  (out/'queue.html').write_bytes(submit(dest,'queue',commit=json.dumps(commit)))
  job=json.loads(run(D+['exec','-u','33','dm-community-recovery-php','php','/usr/local/bin/wp','--path=/app','eval','echo wp_json_encode(["job"=>get_option("ozeki_resilience_construction_job_v1",null),"reason"=>get_option("ozeki_resilience_construction_preservation_v1_reason",null)]);']))
  write('queue-state.json',job)
  if not job['job']:
   write('verification.json',{'state':'queue_held','reason':job['reason'],'content_display_edit':'not_reached','pass':False})
   print(json.dumps({'round':N,'queue_held':True,'reason':job['reason']}),flush=True);sys.exit(2)
  start=time.monotonic()
  with (out/'worker.log').open('w') as f:r=subprocess.run([sys.executable,'/srv/dm-test-web/reconstruction/worker-launch.py'],stdout=f,stderr=subprocess.STDOUT,timeout=900)
  work=max(pathlib.Path('/srv/dm-test-web/reconstruction/work').glob('owr-construction-worker-*'),key=lambda p:p.stat().st_mtime)
  write('worker.json',{'exit':r.returncode,'seconds':round(time.monotonic()-start,2),'work':str(work)})
  for name in ['result.json','kit.json']:
   if (work/name).exists():(out/name).write_bytes((work/name).read_bytes())
  print(json.dumps({'round':N,'worker_exit':r.returncode,'work':str(work)}),flush=True)
  if r.returncode:sys.exit(r.returncode)
 elif stage=='verify':
  if not (out/'result.json').exists():
   print('No reconstruction result; display/edit not reached',flush=True);sys.exit(2)
  x=json.loads((out/'source.json').read_text());result=json.loads((out/'result.json').read_text());ids=result.get('follow',{}).get('identities',{});checks={};write('verification.json',{'checks':checks,'worker_summary':result.get('result_summary'),'state':result.get('state')})
  dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
  def check(name,fn):
   try:fn();checks[name]={'pass':True}
   except Exception as e:checks[name]={'pass':False,'error':str(e)}
   write('verification.json',{'checks':checks,'worker_summary':result.get('result_summary'),'state':result.get('state')})
  def require(v,msg):
   if not v:raise AssertionError(msg)
  pid=ids.get('post:'+str(x['page']));require(pid,'Round page has no destination identity')
  post=dest.rest('pages/'+str(pid)+'?context=edit');raw=post['content']['raw'];render=dest.request('/?page_id='+str(pid))[0].decode();(out/'destination-display.html').write_text(render)
  check('display_markers',lambda:require(all(t in html.unescape(render) for t in x['markers']),'Expected visible text/controls missing'))
  if N==1:
   cid=ids.get('post:'+str(x['child']));child=dest.rest('pages/'+str(cid)+'?context=edit')
   check('parent_relation',lambda:require(child['parent']==pid,'Parent relation differs'))
   check('query_fragment_link',lambda:require(child['link']+('&' if '?' in child['link'] else '?')+'view=full#step-2' in html.unescape(raw),'Destination child URL/query/fragment not retained'))
  elif N==2:
   check('image_references',lambda:require('test-web.community-energy.jp' not in raw and 'backup-web.community-energy.jp' in raw,'Source image reference remains'))
   for url in re.findall(r'(?:src|href)="(https?://[^" ]+)"',raw):check('image_fetch_'+str(len(checks)),lambda url=url:require(dest.request(html.unescape(url))[0].startswith(b'\x89PNG'),'Referenced image not served'))
  elif N==3:
   doc=ids.get('post:'+str(x['doc']));actual=dest.export(doc)[0].decode();(out/'destination.md').write_text(actual)
   check('code_example_literal',lambda:require('[table id="999" /]' in actual and 'C:\\manual\\PLC' in actual,'Literal code changed'))
   check('markdown_link_rebound',lambda:require('test-web.community-energy.jp' not in actual and '#top' in actual,'Markdown destination link missing'))
   source_link=re.search(r'^\[guide\]: (.+)#top$',x['raw'],re.M).group(1)
   expected=x['raw'].replace('[guide]: '+source_link+'#top','[guide]: '+result['urls'][source_link]+'#top')
   check('markdown_material_exact',lambda:require(actual==expected,'Markdown differs beyond the recorded link binding'))
   def edit_document():
    fields=mods['acf'].Controls(dest.request('/wp-admin/post.php?post='+str(doc)+'&action=edit')[0].decode()).values()
    author=fields.get('post_author_override',fields.get('post_author'));require(author is not None,'Editor author control absent')
    changed=(actual+'\n\n復旧後のMarkdown編集確認\n').encode()
    dest.save(doc,changed,{'title':fields['post_title'],'slug':fields.get('post_name',''),'status':'publish','password':'','date':'{aa}-{mm}-{jj} {hh}:{mn}:{ss}'.format(**fields),'author_destination':int(author)})
    require(dest.export(doc)[0]==changed,'Markdown editor re-save differs')
    require('復旧後のMarkdown編集確認' in dest.request('/?page_id='+str(pid))[0].decode(),'Edited document not displayed in embedding')
   check('normal_markdown_edit_resave',edit_document)
  elif N==4:
   c=type(clients['tablepress'])(dest.url,'ozeki_recovery',secret['wp_admin'],True);c.op.addheaders=[('Authorization',auth)];t=ids.get('table:'+x['table']);actual=c.export_table(str(t));write('destination-table.json',actual)
   for k in ['data','visibility','name','description']:check('table_'+k,lambda k=k:require(actual[k]==x['expected_table'][k],'Table '+k+' differs'))
   check('hidden_row',lambda:require('未公開の試験値' not in html.unescape(render),'Hidden row became visible'))
   check('bold_cell_rendered',lambda:require('<strong>要確認</strong>' in render,'Cell decoration is not rendered'))
   def edit_table():
    actual['data'][1][2]='再測定・復旧後の表編集確認';c.save_table(str(t),actual)
    require('復旧後の表編集確認' in dest.request('/?page_id='+str(pid))[0].decode(),'Edited table not displayed')
   check('normal_table_edit_resave',edit_table)
  elif N==5:
   c=type(clients['contact-form'])(dest.url,'ozeki_recovery',secret['wp_admin'],True);c.op.addheaders=[('Authorization',auth)];fid=ids.get('post:'+str(x['form']));actual=c.inputs(c.cf7(fid));write('destination-form.json',actual)
   check('form_definition',lambda:require(actual==x['expected_form'],'Form definition differs'))
   def edit_form():
    edited=dict(actual);edited['form']+='\n<p>復旧後のフォーム編集確認</p>';c.save_form(fid,edited)
    require(c.inputs(c.cf7(fid))==edited,'Form re-save differs')
    require('復旧後のフォーム編集確認' in dest.request('/?page_id='+str(pid))[0].decode(),'Edited form not displayed')
   check('normal_form_edit_resave',edit_form)
  def edit():
   body=raw+'\n<p>攻防'+str(N)+' 再構築後の追記</p>';dest.rest('pages/'+str(pid),{'content':body});require(dest.rest('pages/'+str(pid)+'?context=edit')['content']['raw']==body,'Re-save changed content');require('再構築後の追記' in dest.request('/?page_id='+str(pid))[0].decode(),'Re-save not displayed')
  check('normal_edit_resave',edit);print(json.dumps({'round':N,'checks':checks},ensure_ascii=False),flush=True)
  if any(not c['pass'] for c in checks.values()):sys.exit(2)
except Exception as e:
 write(stage+'-failure.json',{'type':type(e).__name__,'error':str(e),'traceback':traceback.format_exc()});print(json.dumps({'round':N,'stage':stage,'error':str(e)},ensure_ascii=False),flush=True);sys.exit(1)

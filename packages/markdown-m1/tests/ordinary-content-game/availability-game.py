"""Cases 6-10: ordinary mixed content and useful recovery, without product repair."""
import pathlib
base=pathlib.Path(__file__).with_name('game.py').read_text()
prefix=base.split('\ntry:\n',1)[0].replace('N==4','N in (4,10)')
exec(compile(prefix,'shared-http-harness','exec'))
assert N in range(6,11)
plans={6:'Publish a linked page, then return the target to draft',7:'Publish two pages and subsequently link them to each other',8:'Reuse one rounded-corner image twice in a core gallery and once on another page',9:'Reference-style Markdown image with an ordinary linked image',10:'Table cells linking to a page with query/fragment, external URL and decoration'}
def required(ok,message):
 if not ok:raise AssertionError(message)
def image():
 import struct,zlib
 def chunk(k,v):return struct.pack('>I',len(v))+k+v+struct.pack('>I',zlib.crc32(k+v)&0xffffffff)
 data=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',640,400,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\0'+b'\x25\x95\x65'*640)*400))+chunk(b'IEND',b'')
 result=json.loads(core.request('/?rest_route=/wp/v2/media',data,{'X-WP-Nonce':core.nonce,'Content-Type':'image/png','Content-Disposition':'attachment; filename="availability-'+str(N)+'.png"'})[0]);x['image']=result;write('source.json',x);return result
try:
 if stage=='author':
  required(not (out/'source.json').exists(),'Already authored')
  x={'pages':{},'steps':[]};write('source.json',x)
  write('plan.json',{'round':N,'hypothesis':plans[N],'independent_content':'healthy pages before and after special content','no_product_changes':True})
  def remember(name,p):
   x['pages'][name]=core.rest('pages/'+str(p['id'])+'?context=edit');x['steps'].append(name);write('source.json',x);return p
  healthy=remember('healthy_before',page('攻防'+str(N)+' 独立した技術説明','<p>独立した電力監視の説明。ここだけでも利用できること。</p>'))
  submit(core,'flush');write('healthy-source-status.json',readstatus())
  if N==6:
   target=remember('target',page('攻防6 公開後に見直す手順','<p>公開済みの設定手順を見直す。</p>'))
   remember('linked',page('攻防6 手順への案内','<p><a href="'+target['link']+'">設定手順</a></p>'))
   remember('target',core.rest('pages/'+str(target['id']),{'status':'draft'}))
  elif N==7:
   a=remember('a',page('攻防7 電力監視','<p>電力監視の説明</p>'))
   b=remember('b',page('攻防7 太陽光制御','<p>太陽光制御。<a href="'+a['link']+'">電力監視へ</a></p>'))
   remember('a',core.rest('pages/'+str(a['id']),{'content':'<p>電力監視。<a href="'+b['link']+'">太陽光制御へ</a></p>'}))
  elif N==8:
   im=image();u=im['source_url'];i=str(im['id'])
   block='<!-- wp:image {"id":'+i+',"sizeSlug":"full","linkDestination":"none","style":{"border":{"radius":"8px"}}} --><figure class="wp-block-image size-full has-custom-border"><img src="'+u+'" alt="配線図" class="wp-image-'+i+'" style="border-radius:8px"/></figure><!-- /wp:image -->'
   body='<!-- wp:gallery {"linkTo":"none"} --><figure class="wp-block-gallery has-nested-images columns-default is-cropped">'+block+block+'</figure><!-- /wp:gallery -->'
   remember('gallery',page('攻防8 同じ図を比較する',body))
   remember('reuse',page('攻防8 別ページで同じ図を利用',block))
  elif N==9:
   im=image();raw='# 画像参照の技術メモ\n\n![配線図][diagram]\n\n[原寸の画像][diagram]\n\n[diagram]: '+im['source_url']+'\n\n画像の説明を保持します。\n'
   x['raw']=raw;x['doc']=core.import_document(raw.encode(),'availability-reference-image.md');write('source.json',x)
   core.save(x['doc'],raw.encode(),{'title':'攻防9 画像参照Markdown','slug':'availability-reference-image','status':'publish','password':'','date':'2026-11-29 12:00:00','author_destination':core.me['id']})
   remember('embedded',page('攻防9 画像参照の埋込み','[ozeki_markdown_document id="'+str(x['doc'])+'"]'))
  elif N==10:
   table={'name':'攻防10 リンク付き測定表','description':'リンクも説明も保持する','data':[['項目','案内'],['監視','<a href="'+healthy['link']+'&view=full#top"><strong>監視手順</strong></a>'],['公開資料','<a href="https://example.org/guide?x=1&amp;y=2">外部資料</a>'],['数値','0']],'options':{'table_head':1,'use_datatables':False},'visibility':{'rows':[1,1,1,1],'columns':[1,1]}}
   x['table']=clients['tablepress'].import_table(table);x['expected_table']=clients['tablepress'].export_table(x['table']);write('source.json',x)
   remember('embedded',page('攻防10 表のリンクを利用','[table id="'+x['table']+'" /]'))
  remember('healthy_after',page('攻防'+str(N)+' 独立した追記','<p>後から追加した安全な独立資料。</p>'))
  print(json.dumps({'round':N,'author':'completed','pages':len(x['pages'])}),flush=True)
 elif stage=='reconstruct':
  sys.exit(subprocess.run([sys.executable,str(pathlib.Path(__file__).with_name('game.py')),str(N),'reconstruct']).returncode)
 elif stage=='verify':
  x=json.loads((out/'source.json').read_text());r=json.loads((out/'result.json').read_text()) if (out/'result.json').exists() else {};ids=r.get('follow',{}).get('identities',{});checks={}
  dest=type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True);dest.op.addheaders=[('Authorization',auth)]
  def check(name,fn):
   try:fn();checks[name]={'pass':True}
   except Exception as e:checks[name]={'pass':False,'error':str(e)}
   write('verification.json',{'checks':checks,'worker_summary':r.get('result_summary'),'state':r.get('state'),'pages_tested':len(x['pages'])})
  for name,p in x['pages'].items():
   def verify_page(name=name,p=p):
    pid=ids.get('post:'+str(p['id']));required(pid,'No reconstructed identity')
    got=dest.rest('pages/'+str(pid)+'?context=edit');required(got['status']==p['status'],'Status differs')
    if name.startswith('healthy_'):required(got['content']['raw']==p['content']['raw'],'Independent original content differs')
    if p['status']=='publish':
     body=dest.request('/?page_id='+str(pid))[0].decode();(out/('display-'+name+'.html')).write_text(body)
     required(p['title']['raw'] in html.unescape(body),'Title not displayed')
     changed=got['content']['raw']+'\n<p>通常編集で追記 '+str(N)+'</p>';dest.rest('pages/'+str(pid),{'content':changed})
     required(dest.rest('pages/'+str(pid)+'?context=edit')['content']['raw']==changed,'Edit/resave changed original')
     required('通常編集で追記' in dest.request('/?page_id='+str(pid))[0].decode(),'Edited content not displayed')
   check(name+('_display_edit_resave' if p['status']=='publish' else '_status'),verify_page)
  if N in (6,7):
   def relations():
    pairs=[('linked','target')] if N==6 else [('a','b'),('b','a')]
    for a,b in pairs:
     pa=dest.rest('pages/'+str(ids['post:'+str(x['pages'][a]['id'])])+'?context=edit');pb=dest.rest('pages/'+str(ids['post:'+str(x['pages'][b]['id'])])+'?context=edit')
     required(pb['link'] in html.unescape(pa['content']['raw']),'Link relationship not rebound')
   check('link_relationships',relations)
  if N in (8,9):
   def images():
    for name in (['gallery','reuse'] if N==8 else ['embedded']):
     body=(out/('display-'+name+'.html')).read_text();urls=re.findall(r'<img\b[^>]*src="([^"]+)"',body)
     trial=[html.unescape(u) for u in urls if 'availability-'+str(N) in u]
     required(len(trial)>=(2 if name=='gallery' else 1),'Expected content images not rendered')
     if N==8:required('border-radius:8px' in body,'Ordinary rounded-corner style lost')
     for u in trial:required('backup-web.community-energy.jp' in u and dest.request(u)[0].startswith(b'\x89PNG'),'Image not reconstructed/served')
   check('content_images',images)
  if N==9:
   def document():
    actual=dest.export(ids['post:'+str(x['doc'])])[0].decode();(out/'destination.md').write_text(actual)
    media=dest.rest('media/'+str(ids['post:'+str(x['image']['id'])]))
    required(actual==x['raw'].replace(x['image']['source_url'],media['source_url']),'Markdown differs beyond recorded image reference')
   check('markdown_material',document)
  if N==10:
   def cells():
    c=type(clients['tablepress'])(dest.url,'ozeki_recovery',secret['wp_admin'],True);c.op.addheaders=[('Authorization',auth)];t=c.export_table(str(ids['table:'+x['table']]));write('destination-table.json',t)
    expected=json.loads(json.dumps(x['expected_table']));old=x['pages']['healthy_before']['link'];new=dest.rest('pages/'+str(ids['post:'+str(x['pages']['healthy_before']['id'])]))['link'];expected['data'][1][1]=expected['data'][1][1].replace(old+'&view=full',new+('&' if '?' in new else '?')+'view=full');expected['data'][1][1]=expected['data'][1][1].replace('&view=','&amp;view=')
    required(t['data']==expected['data'],'Cell values or recorded bindings differ')
    body=(out/'display-embedded.html').read_text();required('<strong>監視手順</strong>' in body,'Decorated cell not rendered')
   check('table_cells_links',cells)
   def edit_table():
    c=type(clients['tablepress'])(dest.url,'ozeki_recovery',secret['wp_admin'],True);c.op.addheaders=[('Authorization',auth)];tid=str(ids['table:'+x['table']]);t=c.export_table(tid)
    t['data'][3][1]='1（復旧後の再測定）';c.save_table(tid,t)
    required(c.export_table(tid)['data']==t['data'],'Ordinary table edit changed the cells')
    pid=ids['post:'+str(x['pages']['embedded']['id'])]
    required('1（復旧後の再測定）' in dest.request('/?page_id='+str(pid))[0].decode(),'Edited table not displayed')
   check('table_normal_edit_resave',edit_table)
  if any(not c['pass'] for c in checks.values()):sys.exit(2)
 elif stage=='inspect':
  for key,c in [('source',core),('destination',type(core)('https://backup-web.community-energy.jp','ozeki_recovery',secret['wp_admin'],True))]:
   c.op.addheaders=[('Authorization',auth)];(out/(key+'-admin.html')).write_bytes(c.request('/wp-admin/tools.php?page=ozeki-construction')[0])
   write(key+'-visible-pages.json',c.rest('pages?context=edit&per_page=100'))
except Exception as e:
 write(stage+'-failure.json',{'type':type(e).__name__,'error':str(e),'traceback':traceback.format_exc()});print(json.dumps({'stage':stage,'error':str(e)},ensure_ascii=False),flush=True);sys.exit(1)
finally:
 if stage=='author':
  try:
   (out/'source-flush.html').write_bytes(submit(core,'flush'));write('source-status.json',readstatus())
   for name,p in x.get('pages',{}).items():
    if p['status']=='publish':(out/('source-display-'+name+'.html')).write_bytes(core.request('/?page_id='+str(p['id']))[0])
  except Exception as e:write('source-flush-failure.json',{'error':str(e)})

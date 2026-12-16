"""Normal source actions are only test setup; destination consumes the recorded journal."""
import importlib.util,json,urllib.parse,urllib.request,re,html,time,struct,zlib,hashlib

def execute(run,wp,name,b,managed=None):
 def load(key):
  spec=importlib.util.spec_from_file_location('test_'+key,b/('product/tools/reconstruct-'+key+'.py'));m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
 mods={k:load(k) for k in ['markdown','tablepress','contact-form','members','acf']}
 classes={'markdown':'NormalMarkdownClient','tablepress':'NormalTablePressClient','contact-form':'NormalContactFormClient','members':'NormalMemberClient','acf':'NormalAcfClient'}
 def clients(site):
  url=wp(site,'option','get','home').strip();user='source-operator' if site=='source' else 'destination-admin'
  return {k:getattr(m,classes[k])(url,user,'isolated-only-123',True) for k,m in mods.items()}
 source=clients('source');target=clients('target');start=time.monotonic()
 def chunk(kind,bytes):return struct.pack('>I',len(bytes))+kind+bytes+struct.pack('>I',zlib.crc32(kind+bytes)&0xffffffff)
 png=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',800,600,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\0'+b'\x30\x80\xe0'*800)*600))+chunk(b'IEND',b'')
 def image(c):return json.loads(c.request('/?rest_route=/wp/v2/media',png,{'X-WP-Nonce':c.nonce,'Content-Type':'image/png','Content-Disposition':'attachment; filename="diagram.png"'})[0])
 prepared_image=image(target['markdown'])
 target['tablepress'].import_table({'name':'Prepared table','description':'Keep','data':[['Prepared']],'options':{'table_head':1,'use_datatables':False},'visibility':{'rows':[1],'columns':[1]}})
 def import_acf(c,groups):
  # Test the real import form. Normal ACF defaults are output, not missing input.
  url=c.tools+'&tool=import';nonce=mods['markdown'].Fields(c.request(url)[0].decode()).values['_acf_nonce'];boundary='----RecordedAcfOperation';raw=json.dumps(groups,ensure_ascii=False).encode()
  body=('--'+boundary+'\r\nContent-Disposition: form-data; name="_acf_nonce"\r\n\r\n'+nonce+'\r\n--'+boundary+'\r\nContent-Disposition: form-data; name="import_type"\r\n\r\njson\r\n--'+boundary+'\r\nContent-Disposition: form-data; name="acf_import_file"; filename="material.json"\r\nContent-Type: application/json\r\n\r\n').encode()+raw+('\r\n--'+boundary+'--\r\n').encode()
  response=c.request(url,body,{'Content-Type':'multipart/form-data; boundary='+boundary})[0].decode()
  assert re.search(r'Imported (?:1 item|[0-9]+ items)',response),'Normal ACF import not confirmed'
  return c.export([g['key'] for g in groups])
 image_result=image(source['markdown']);image_id=image_result['id'];image_url=image_result['source_url'];thumb=image_result['media_details']['sizes']['thumbnail']['source_url']
 external='https://images.example.invalid/diagram.png'
 # Interleave types and updates: no destination type-sorted recipe exists.
 login=source['markdown'].rest('pages',{'title':'Login','content':'[wpmem_form login]','status':'publish'})['id']
 profile=source['markdown'].rest('pages',{'title':'Profile','content':'[wpmem_profile]','status':'publish'})['id']
 m=source['members'];form=m.form(m.settingsurl,'updatesettings');p=form.values.copy();p.update(wpmem_settings_logpage=str(login),wpmem_settings_mspage=str(profile));m.submit(form,p)
 table={'name':'Readings','description':'Unchanged scalar 42','data':[['Device','Value'],['PLC',r'C:\manual\42']],'options':{'table_head':1,'table_foot':0,'use_datatables':False},'visibility':{'rows':[1,1],'columns':[1,1]}}
 tid=source['tablepress'].import_table(table)
 raw='# Technical explanation\n\n日本語\n![原本]('+image_url+')\n![縮小]('+thumb+')\n![外部]('+external+')'
 raw+='\n\n[owr_unlisted_document ref="A-27"]'
 doc=source['markdown'].import_document(raw.encode(),'technical.md')
 raw=raw.replace('# Technical explanation','# Edited technical explanation')
 source['markdown'].save(doc,raw.encode(),{'title':'Explanation','slug':'explanation','status':'publish','password':'','date':'2026-11-28 12:00:00','author_destination':source['markdown'].me['id']})
 cf=source['contact-form'].cf7(payload={'title':'Inquiry','locale':'en_US','form':'[text your-name]\n[textarea probe]\n[submit "Send"]','additional_settings':'skip_mail: on','context':'save'})['id']
 forms=source['contact-form'].cf7();cfhash=next(x['hash'] for x in forms if x['id']==cf)
 # Capture a real SiteSnapshot after normal source registrations, before updates.
 baseline=managed.initial('source') if managed else json.loads(wp('source','eval-file','/tmp/integrated-operation.php','capture'))
 raw+='\n\nAfter initial save'
 source['markdown'].save(doc,raw.encode(),{'title':'Explanation','slug':'explanation','status':'publish','password':'','date':'2026-11-28 12:00:00','author_destination':source['markdown'].me['id']})
 source['markdown'].rest('pages/'+str(login),{'title':'Updated login'})
 relative=urllib.parse.urlsplit(image_url).path
 content=f'[table id="{tid}" /]\n[ozeki_markdown_document id="{doc}"]\n[contact-form-7 id="{cfhash}"]\n<img class="wp-image-{image_id}" src="{thumb}" alt="縮小"/><img src="{relative}"/><img src="{external}" alt="external"/>'
 page=source['markdown'].rest('pages',{'title':'Materials','content':content,'status':'draft'})['id']
 source['members'].restriction(page,'page','1')
 group={'key':'group_follow','title':'Description','fields':[{'key':'field_follow','name':'follow','label':'Description','type':'text','instructions':'説明'}],'location':[[{'param':'post_type','operator':'==','value':'page'}]],'active':True}
 source_groups=import_acf(source['acf'],[group]);source['acf'].save_values(page,'page',{'field_follow':'42 is text; not a post ID'})
 table['data'][1][1]='Edited 42';source['tablepress'].save_table(tid,table)
 source['markdown'].rest('pages/'+str(page),{'status':'publish'})
 # Source field definition and member creation are normal forms, not option writes.
 m.save_field({'0':17,'1':'Company','2':'company','3':'text','4':'y','5':'n','6':'n','profile':True,'placeholder':'','pattern':'','title':''})
 member=m.create_member({'user':{'user_login':'reader','user_email':'reader@example.invalid','display_name':'Reader','user_url':''},'meta':{'nickname':['reader'],'company':['42 Incorporated']}})
 m.save_field({'0':17,'1':'Company updated','2':'company','3':'text','4':'y','5':'n','6':'n','profile':True,'placeholder':'Company','pattern':'','title':''})
 source['contact-form'].cf7(cf,{'title':'Updated inquiry','context':'save','form':'[text your-name]\n[textarea probe]\n[submit "Send now"]','additional_settings':'skip_mail: on'})
 controls=mods['markdown'].Fields(source['markdown'].request('/?page_id='+str(page))[0].decode()).values
 pairs={k:v for k,v in controls.items() if k.startswith('_wpcf7')};pairs.update({'your-name':'Synthetic reader','probe':r'C:\manual\42 日本語'})
 boundary='----RecordedReceipt';body=b''
 for k,v in pairs.items():body+=('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+v+'\r\n').encode()
 body+=('--'+boundary+'--\r\n').encode()
 response=json.loads(source['markdown'].request('/?rest_route=/contact-form-7/v1/contact-forms/'+str(cf)+'/feedback',body,{'Content-Type':'multipart/form-data; boundary='+boundary})[0])
 assert response['status']=='mail_sent',response
 def image_edit(item):
  return json.loads(source['markdown'].request('/?rest_route=/wp/v2/media/'+str(item['id'])+'/edit',json.dumps({'src':item['source_url'],'modifiers':[{'type':'rotate','args':{'angle':90}}]}).encode(),{'X-WP-Nonce':source['markdown'].nonce,'Content-Type':'application/json'})[0])
 def block(item):return '<!-- wp:image '+json.dumps({'id':item['id'],'width':12})+' --><figure class="wp-block-image"><img src="'+item['source_url']+'" class="wp-image-'+str(item['id'])+'" width="12"/></figure><!-- /wp:image -->'
 rotated=image_edit(image_result)
 imagepage=source['markdown'].rest('pages',{'title':'Image lifecycle','content':block(rotated),'status':'publish'})['id']
 replacement=image(source['markdown'])
 source['markdown'].rest('pages/'+str(imagepage),{'content':block(replacement)})
 source['markdown'].rest('media/'+str(replacement['id']),{'alt_text':'Replacement 12'})
 req=urllib.request.Request(source['markdown'].url+'/?rest_route=/wp/v2/media/'+str(rotated['id'])+'&force=true',headers={'X-WP-Nonce':source['markdown'].nonce},method='DELETE')
 assert json.loads(source['markdown'].op.open(req).read())['deleted']
 source['markdown'].rest('pages/'+str(imagepage),{'title':'Resaved lifecycle','content':block(replacement)})
 article_text='<p>First article &amp; 001 日本語</p>'
 article=source['markdown'].rest('posts',{'title':'Journal article','status':'publish','content':article_text})['id']
 added_table={**table,'name':'Table after baseline','data':[['Item','Value'],['PLC','<strong>42</strong> %20']]}
 added_id=source['tablepress'].import_table(added_table)
 added_table['data'][1][1]='<strong>Edited 42</strong> %20'
 source['tablepress'].save_table(added_id,added_table)
 extra_form={'title':'After initial save','locale':'en_US','form':'[text extra]\n[submit "Send"]','additional_settings':'skip_mail: on'}
 extra_id=source['contact-form'].cf7(payload={**extra_form,'context':'save'})['id']
 if managed:
  # Optional member fields must not prevent registration when left blank.
  optional_ids=[]
  optional_keys=['lab_text','lab_area','lab_check']
  for i,kind in enumerate(['text','textarea','checkbox']):
   extra=[{},dict(rows='3',cols='30'),{'7':'yes','8':'n','checkbox_label':'0'}][i]
   m.save_field({'0':18+i,'1':'Lab '+kind,'2':optional_keys[i],'3':kind,'4':'y','5':'n','6':'n','profile':True,'placeholder':'','pattern':'','title':'',**extra})
  for i,value in enumerate(['','Example']):
   form=m.form('/wp-admin/user-new.php','createuser')
   params=form.values.copy()
   assert set(optional_keys)<=set(form.controls) and 'lab_check' not in params
   assert params['lab_text']==params['lab_area']==''
   pw=form.controls['pass1'].get('data-pw') or params['pass1']
   login_name='lab_reader_'+str(i)
   params.update(user_login=login_name,email=login_name+'@example.invalid',role='subscriber',pass1=pw,pass2=pw,pw_weak='on',lab_text=value)
   params.pop('send_user_notification',None)
   m.submit(form,params)
   optional_ids.append(int(wp('source','user','get',login_name,'--field=ID').strip()))
  def check_optional(client,ids):
   for uid,value in zip(ids,['','Example']):
    edit=client.form('/wp-admin/user-edit.php?user_id='+str(uid),'your-profile')
    assert set(optional_keys)<=set(edit.controls)
    assert edit.values['lab_text']==value and edit.values['lab_area']=='' and 'lab_check' not in edit.values
  check_optional(m,optional_ids)
  # Editor deltas with unchanged owner fields. Keep the concurrency tail intact.
  def edit(pid,kind,title,extra):
   c=source['markdown']
   f=mods['markdown'].Fields(c.request('/wp-admin/post.php?post='+str(pid)+'&action=edit')[0].decode()).values
   data={'action':'editpost','post_ID':pid,'post_type':kind,'post_title':title,'_wpnonce':f['_wpnonce'],'post_status':'draft' if kind=='page' else 'publish'}
   if kind=='page':data.update(_acf_nonce=f['_acf_nonce'],_acf_screen='post',_acf_post_id=str(pid))
   else:data['ozmd_source_nonce']=f['ozmd_source_nonce']
   c.request('/wp-admin/post.php',urllib.parse.urlencode(dict(data,**extra)).encode())
  edit(doc,'ozmd_document','Title only',{'ozmd_source':raw})
  extra_pages=[]
  for clear in [False,True]:
   pid=source['markdown'].rest('pages',{'title':'Before','content':'Old','status':'draft'})['id']
   source['acf'].save_values(pid,'page',{'field_follow':'Keep me'})
   edit(pid,'page','After',{'content':'Changed only','acf[field_follow]':'' if clear else 'Keep me'})
   if clear:
    source['members'].restriction(pid,'page','1')
    source['members'].restriction(pid,'page','0')
   extra_pages.append(pid)
  def check_deltas(clients,document,pages):
   markup=clients['markdown'].request('/wp-admin/post.php?post='+str(document)+'&action=edit')[0].decode()
   assert mods['markdown'].Fields(markup).values['post_title']=='Title only'
   for n,pid in enumerate(pages):
    page_data=clients['markdown'].rest('pages/'+str(pid)+'?context=edit')
    assert page_data['title']['raw']=='After' and page_data['content']['raw']=='Changed only'
    html_form=clients['acf'].request('/wp-admin/post.php?post='+str(pid)+'&action=edit')[0].decode()
    assert mods['acf'].Controls(html_form).values()['acf[field_follow]']==('' if n else 'Keep me')
    if n:assert mods['members'].block_control(html_form)=='0'
  check_deltas(source,doc,extra_pages)
  # Freeze A inside the owner, not the recorder. B must finish before A resumes.
  from concurrent.futures import ThreadPoolExecutor
  hook=b"""<?php
function test_order_pause($case) {
    touch('/tmp/order-'.$case);
    for($i=0;$i<440;$i++) {
        if(file_exists('/tmp/release-'.$case)) return;
        usleep(50000);
    }
    touch('/tmp/expired-'.$case);
}
add_action('update_option',function($key){
    if($key==='wpmembers_settings' && isset($_POST['wpmem_show_reg_post']))test_order_pause('settings');
},1);
add_filter('wp_pre_insert_user_data',function($data){
    if(($data['display_name']??'')==='Reader first')test_order_pause('member');
    return $data;
},1);
add_action('pre_post_update',function($id,$data){
    if(($data['post_type']??'')==='page' && ($_POST['acf']['field_follow']??'')==='Earlier ACF')test_order_pause('acf');
},1,2);
add_action('wp_after_insert_post',function($id,$post){
    if($post->post_type==='tablepress_table' && $post->post_title==='First table')test_order_pause('table');
},999,2);
"""
  run('exec','-i',name+'-source','sh','-c','cat > /var/www/html/wp-content/mu-plugins/test-order.php',raw=hook)
  left=clients('source');right=clients('source')
  initial_login='wpmem_show_login_post' in m.form(m.settingsurl,'updatesettings').values
  def submit_order(c,case,first):
   if case=='settings':
    mc=c['members'];form=mc.form(mc.settingsurl,'updatesettings');params=form.values.copy()
    if first:
     params['wpmem_show_reg_post']='1'
     if initial_login:params.pop('wpmem_show_login_post',None)
     else:params['wpmem_show_login_post']='1'
    else:params.pop('wpmem_show_reg_post',None)
    mc.submit(form,params)
    return
   if case=='member':
    mc=c['members'];form=mc.form('/wp-admin/user-edit.php?user_id='+str(member),'your-profile')
    mc.submit(form,dict(form.values,action='update',user_id=member,role='subscriber',display_name='Reader first' if first else 'Reader second',company='Company first' if first else 'Company second',pass1='',pass2=''))
   elif case=='acf':
    c['acf'].save_values(page,'page',{'field_follow':'Earlier ACF' if first else 'Later ACF'})
   else:
    tc=c['tablepress']
    markup=tc.request('/wp-admin/admin.php?page=tablepress&action=edit&table_id='+str(added_id))[0].decode()
    token=re.search(r"edit_table:\s*'([^']+)'",markup)[1]
    data={'action':'tablepress_save_table','_ajax_nonce':token,'tablepress[id]':added_id,'tablepress[number][rows]':2,'tablepress[number][columns]':2,'tablepress[name]':'First table' if first else 'Second table','tablepress[description]':added_table['description']}
    data['tablepress[data]']=json.dumps([['Item','Value'],['PLC','Cell A' if first else 'Cell B']])
    data['tablepress[options]']=json.dumps(dict(added_table['options'],table_foot=int(first),row_hover=True))
    data['tablepress[visibility]']=json.dumps({'rows':[1,int(first)],'columns':[1,1]})
    response=json.loads(tc.request('/wp-admin/admin-ajax.php',data)[0]);assert response['success'],str(response)[:300]
  for case in ('settings','member','acf','table'):
   with ThreadPoolExecutor(1) as pool:
    future=pool.submit(submit_order,left,case,True)
    try:
     run('exec',name+'-source','sh','-c','for i in $(seq 1 130); do test -f /tmp/order-'+case+' && exit 0; sleep 0.1; done; exit 1')
     submit_order(right,case,False)
     if case=='table':
      interim=right['tablepress'].export_table(added_id)
      b.joinpath('order-between.json').write_text(json.dumps(interim))
     if case=='settings':assert 'wpmem_show_reg_post' not in m.form(m.settingsurl,'updatesettings').values
    finally:run('exec',name+'-source','touch','/tmp/release-'+case)
    future.result()
    run('exec',name+'-source','test','!','-f','/tmp/expired-'+case)
  def final_state(c,uid,pid,table_id):
   user=c['members'].form('/wp-admin/user-edit.php?user_id='+str(uid),'your-profile').values
   markup=c['acf'].request('/wp-admin/post.php?post='+str(pid)+'&action=edit')[0].decode()
   value=mods['acf'].Controls(markup).values()['acf[field_follow]']
   tab=c['tablepress'].export_table(str(table_id))
   fields=c['members'].form(c['members'].settingsurl,'updatesettings').values
   return ['wpmem_show_reg_post' in fields,'wpmem_show_login_post' in fields,user['display_name'],user['company'],value,tab['name'],tab['data'][1][1],tab['options']['table_foot'],tab['options']['row_hover'],tab['visibility']['rows']]
  expected_order=final_state(source,member,page,added_id)
  b.joinpath('order-source.json').write_text(json.dumps(expected_order))
  assert expected_order[:-1]==[True,not initial_login,'Reader first','Company first','Earlier ACF','Second table','Cell B',1,True],expected_order
 journal=json.loads(wp('source','eval','echo wp_json_encode(OzekiResilience\\M1\\ConstructionOperations::stable());'))
 b.joinpath('plugin-journal.json').write_text(json.dumps(journal,ensure_ascii=False,indent=2))
 stages=[{'sequence':e['sequence'],'command':e['contract']['endpoint'],'coverage':e['contract']['coverage'],'reasons':e['contract']['reasons'],'outputs':e.get('outputs')} for e in journal['entries']]
 if managed:
  for i,value in enumerate(['','Example']):
   creates=[e for e in journal['entries'] if isinstance(e['input'].get('body'),dict) and e['input']['body'].get('user_login')=='lab_reader_'+str(i)]
   assert len(creates)==1 and creates[0]['state']=='registered'
   fields=creates[0]['input']['body']
   assert fields['lab_text']==value and fields['lab_area']==''
  transfer=managed.flush('source');plan,result=managed.reconstruct('source','target',transfer)
 else:
  transfer=json.loads(wp('source','eval-file','/tmp/integrated-operation.php','publish'))
  run('cp',name+'-source:/tmp/kit-objects/.',str(b/'kit-objects'))
  run('cp',name+'-source:/tmp/kit-commit.json',str(b/'kit-commit.json'))
  run('exec',name+'-target','mkdir','-p','/tmp/kit-objects')
  run('cp',str(b/'kit-objects')+'/.',name+'-target:/tmp/kit-objects/')
  run('cp',str(b/'kit-commit.json'),name+'-target:/tmp/kit-commit.json')
  plan=json.loads(wp('target','eval-file','/tmp/integrated-operation.php','bundle'))
  if plan['held']:return {'passed':False,'baseline':baseline,'holds':plan['held']}
  def api(value):
   path=b/'follow-request.json';path.write_text(json.dumps(value));run('cp',str(path),name+'-target:/tmp/follow-request.json')
   return json.loads(wp('target','--user=destination-admin','eval-file','/tmp/product/tools/construction-api.php','/tmp/follow-request.json'))
  kitmod=load('kit')
  result=kitmod.Reconstruction(target,api,b/('reconstruction-'+str(time.time_ns())+'.json')).run(plan,lambda:json.loads(wp('target','eval-file','/tmp/integrated-operation.php','register')))
 if result['state']=='held':return {'passed':False,'baseline':baseline,'registration':result,'stages':stages}
 identities=result['follow']['identities'];completed=result['follow']['completed']
 assert completed==[e['sequence'] for e in plan['tail']]
 if managed:
  assert baseline['cutoff']==0 and len(completed)==len(journal['entries'])
  assert len(result['result_ledger']['items'])>len(completed), 'Initial-save registrations must accompany the operation tail'
 else:
  assert baseline['cutoff']>0 and len(completed)<len(journal['entries'])
 target['contact-form'].verify(identities['post:'+str(extra_id)],extra_form)
 newarticle=identities['post:'+str(article)]
 assert target['markdown'].rest('posts/'+str(newarticle)+'?context=edit')['content']['raw']==article_text
 imagecontent=target['markdown'].rest('pages/'+str(identities['post:'+str(imagepage)])+'?context=edit')['content']['raw']
 assert 'wp-image-'+str(identities['post:'+str(replacement['id'])]) in imagecontent
 assert identities['image-url:full:'+str(replacement['id'])] in imagecontent
 assert identities['deleted:'+str(rotated['id'])] is True
 newpage=identities['post:'+str(page)];newtable=identities['table:'+str(tid)];newdoc=identities['post:'+str(doc)];newcf=identities['post:'+str(cf)];newmember=identities['user:'+str(member)]
 actual=target['markdown'].rest('pages/'+str(newpage)+'?context=edit')
 newurl=identities['image-url:full:'+str(image_id)];newthumb=identities['image-url:thumbnail:'+str(image_id)];newhash=identities['cf7-hash:'+str(cf)]
 assert newurl!=image_url and newthumb!=thumb and newhash!=cfhash
 assert actual['content']['raw']==f'[table id="{newtable}" /]\n[ozeki_markdown_document id="{newdoc}"]\n[contact-form-7 id="{newhash}"]\n<img class="wp-image-{identities["post:"+str(image_id)]}" src="{newthumb}" alt="縮小"/><img src="{newurl}"/><img src="{external}" alt="external"/>'
 target['tablepress'].verify(str(newtable),table)
 if managed:
  check_optional(target['members'],[identities['user:'+str(uid)] for uid in optional_ids])
  check_deltas(target,newdoc,[identities['post:'+str(pid)] for pid in extra_pages])
  settings_ops=journal['entries'][-8:-6]
  assert [e['input']['body']['wpmem_show_reg_post'] for e in settings_ops]==['1','0']
  recorded=[e['input']['body'] for e in journal['entries'][-6:]]
  assert [(v['display_name'],v['company']) for v in recorded[:2]]==[('Reader first','Company first'),('Reader second','Company second')]
  assert [v['acf']['field_follow'] for v in recorded[2:4]]==['Earlier ACF','Later ACF']
  assert [json.loads(v['tablepress']['data'])[1][1] for v in recorded[4:]]==['Cell A','Cell B']
  observed_order=final_state(target,newmember,newpage,identities['table:'+str(added_id)])
  b.joinpath('order-target.json').write_text(json.dumps(observed_order))
  assert expected_order==observed_order,(expected_order,observed_order)
 else:target['tablepress'].verify(str(identities['table:'+str(added_id)]),added_table)
 assert target['markdown'].export(newdoc)[0]==raw.replace(image_url,newurl).replace(thumb,newthumb).encode()
 assert target['markdown'].request(newurl)[0]==png
 assert target['markdown'].request(newthumb)[0]==source['markdown'].request(thumb)[0]
 assert target['markdown'].request(prepared_image['source_url'])[0]==png
 rendered=target['markdown'].request('/?page_id='+str(newpage))[0].decode()
 assert 'wpcf7-f'+str(newcf) in rendered and newthumb in rendered,'Normal rendered form/image not linked'
 settings=target['members'].form(target['members'].settingsurl,'updatesettings').values
 assert settings['wpmem_settings_logpage']==str(identities['post:'+str(login)])
 assert settings['wpmem_settings_mspage']==str(identities['post:'+str(profile)])
 editor=target['markdown'].request('/wp-admin/post.php?post='+str(newpage)+'&action=edit')[0].decode()
 assert target['acf'].export(['group_follow'])==source_groups,'Normal ACF definition results differ'
 assert ('Earlier ACF' if managed else '42 is text; not a post ID') in editor and mods['members'].block_control(editor)=='1'
 assert target['members'].form('/wp-admin/user-edit.php?user_id='+str(newmember),'your-profile').values['company']==('Company first' if managed else '42 Incorporated')
 assert wp('target','option','get','fixture_submission_count').strip()=='0','Destination resent a form'
 # Exercise the reconstructed member via the ordinary password-reset flow.
 import http.cookiejar
 jar=http.cookiejar.CookieJar();reader=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(jar))
 url=target['markdown'].url;lost=url+'/wp-login.php?action=lostpassword'
 f=mods['members'].Form(reader.open(lost).read().decode(),'lostpasswordform');v=f.values.copy();v['user_login']='reader@example.invalid'
 reader.open(f.action or lost,urllib.parse.urlencode(v).encode()).read()
 mails=json.loads(run('exec',name+'-target','cat','/tmp/member-mail.json'));links=[]
 for mail in mails:links+=re.findall(r'https?://[^\s<>]+action=rp[^\s<>]+',mail['message'])
 assert links,'Normal password reset did not issue a link'
 response=reader.open(html.unescape(links[-1]));reseturl=response.geturl();f=mods['members'].Form(response.read().decode(),'resetpassform');v=f.values.copy();v.update(pass1='isolated-reset-456',pass2='isolated-reset-456',pw_weak='on')
 reader.open(f.action or reseturl,urllib.parse.urlencode(v).encode()).read()
 loginurl=url+'/?page_id='+str(identities['post:'+str(login)])
 forms=[x for x in re.findall(r'<form\b[^>]*>.*?</form>',reader.open(loginurl).read().decode(),re.S) if 'name="log"' in x];assert len(forms)==1
 f=mods['members'].Form(forms[0],None);v=f.values.copy();v.update(log='reader',pwd='isolated-reset-456');reader.open(f.action or loginurl,urllib.parse.urlencode(v).encode()).read()
 member_html=reader.open(url+'/?page_id='+str(newpage)).read().decode()
 guest=urllib.request.build_opener(urllib.request.ProxyHandler({})).open(url+'/?page_id='+str(newpage)).read().decode()
 assert any('wordpress_logged_in_' in c.name for c in jar)
 assert 'Edited technical explanation' in member_html and 'Edited 42' in member_html
 assert 'Edited technical explanation' not in guest and 'Edited 42' not in guest
 receipt_entry=next(e for e in journal['entries'] if e['operation']=='flamingo-add')
 newreceipt=identities['post:'+str(receipt_entry['result']['id'])]
 receipt_html=target['markdown'].request('/wp-admin/admin.php?page=flamingo_inbound&post='+str(newreceipt)+'&action=edit')[0].decode()
 source_fields=receipt_entry['result']['receipt']['fields']
 actual_fields=json.loads(wp('target','eval','$m=new Flamingo_Inbound_Message('+str(newreceipt)+');echo wp_json_encode($m->fields);'))
 assert actual_fields==source_fields
 assert all(str(v) in html.unescape(receipt_html) for v in source_fields.values())
 # Ordinary later resave is another observed operation, not output correction.
 target['markdown'].rest('pages/'+str(newpage),{'title':'Ordinary resave'})
 assert target['markdown'].rest('pages/'+str(newpage)+'?context=edit')['content']['raw']==actual['content']['raw']
 return {'test_objects':{'article':newarticle,'page':newpage,'document':newdoc,'table':newtable,'form':newcf,'member':newmember,'login':identities['post:'+str(login)],'profile':identities['post:'+str(profile)],'imagepage':identities['post:'+str(imagepage)]},'passed':True,'baseline':baseline,'transfer':transfer,'image_lifecycle':True,'member_password_reset_login_access':True,'receipt_view_without_resending':True,'stages':stages,'completed':completed,'seconds':round(time.monotonic()-start,3),'image_original_and_thumbnail':True,'cf7_hash_embeds':True,'external_url_unchanged':True,'normal_rendering':True,'source_image_sha256':hashlib.sha256(png).hexdigest(),'typed_embeds':True,'settings_references':True,'structured_values_unchanged':True,'ordinary_resave':True,'identities_from_actual_results':identities}

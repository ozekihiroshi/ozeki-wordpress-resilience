import importlib.util,json,time

def execute(run,wp,name,b,managed=None):
 def load(path,key):
  spec=importlib.util.spec_from_file_location(key,path);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
 first=load(b/'combined-operations.py','first_generation').execute(run,wp,name,b,managed)
 (b/'first-generation-result.json').write_text(json.dumps(first,indent=2))
 if not first['passed']:return {'passed':False,'first':first}
 start=time.monotonic();objects=first['test_objects']
 mods={k:load(b/('product/tools/reconstruct-'+k+'.py'),'second_'+k) for k in ['markdown','tablepress','contact-form','members','acf','kit']}
 classes={'markdown':'NormalMarkdownClient','tablepress':'NormalTablePressClient','contact-form':'NormalContactFormClient','members':'NormalMemberClient','acf':'NormalAcfClient'}
 def clients(site,user):
  return {k:getattr(mods[k],v)(wp(site,'option','get','home').strip(),user,'isolated-only-123',True) for k,v in classes.items()}
 source=clients('target','destination-admin');dest=clients('third','third-admin')
 # The reconstructed site becomes a new source. No original A IDs are passed to C.
 baseline=managed.initial('target') if managed else json.loads(wp('target','eval-file','/tmp/integrated-operation.php','capture'))
 source['markdown'].rest('pages/'+str(objects['page']),{'title':'Second generation edit'})
 article_text='<p>Second article &amp; 002 日本語</p>'
 source['markdown'].rest('posts/'+str(objects['article']),{'content':article_text})
 image_page=objects['imagepage']
 image_body=source['markdown'].rest('pages/'+str(image_page)+'?context=edit')['content']['raw']
 marker='<p>Second generation image page.</p>'
 source['markdown'].rest('pages/'+str(image_page),{'content':image_body+marker})
 assert source['markdown'].rest('pages/'+str(image_page)+'?context=edit')['content']['raw']==image_body+marker
 assert marker.encode() in source['markdown'].request('/?page_id='+str(image_page))[0]
 raw=source['markdown'].export(objects['document'])[0]+b'\n\nSECOND-GENERATION-EDIT'
 source['markdown'].save(objects['document'],raw,{'title':'Explanation','slug':'explanation','status':'publish','password':'','date':'2026-11-28 12:00:00','author_destination':source['markdown'].me['id']})
 if managed:
  # Normal save invalidates the rendering cache; an ordinary view fills it.
  assert b'SECOND-GENERATION-EDIT' in source['markdown'].request('/?p='+str(objects['document']))[0]
 table={'name':'Readings','description':'Second generation','data':[['Device','Value'],['PLC','SECOND-TABLE']],'options':{'table_head':1,'table_foot':0,'use_datatables':False},'visibility':{'rows':[1,1],'columns':[1,1]}}
 source['tablepress'].save_table(str(objects['table']),table)
 source['contact-form'].cf7(objects['form'],{'title':'Second inquiry title','context':'save'})
 if managed:
  source['acf'].save_values(objects['page'],'page',{'field_follow':'SECOND-ACF 001 <PLC>'})
  member=source['members']
  form=member.form(member.settingsurl,'updatesettings')
  settings=form.values.copy()
  assert 'wpmem_show_reg_post' in settings
  settings.pop('wpmem_show_reg_post')
  member.submit(form,settings)
  member.save_field({'0':17,'1':'Second company','2':'company','3':'text','4':'y','5':'n','6':'n','profile':True,'placeholder':'Second office','pattern':'','title':''})
  source['members'].save_profile(objects['member'],{'user':{'user_login':'reader','user_email':'reader@example.invalid','display_name':'Reader','user_url':''},'meta':{'nickname':['reader'],'company':['SECOND-COMPANY 001']}})
 if managed:
  transfer=managed.flush('target');plan,result=managed.reconstruct('target','third',transfer)
 else:
  transfer=json.loads(wp('target','eval-file','/tmp/integrated-operation.php','publish'))
  local=b/'second-objects';local.mkdir(exist_ok=True)
  run('cp',name+'-target:/tmp/kit-objects/.',str(local));run('cp',name+'-target:/tmp/kit-commit.json',str(b/'second-commit.json'))
  run('exec',name+'-third','mkdir','-p','/tmp/kit-objects');run('cp',str(local)+'/.',name+'-third:/tmp/kit-objects/')
  run('cp',str(b/'second-commit.json'),name+'-third:/tmp/kit-commit.json')
  plan=json.loads(wp('third','eval-file','/tmp/integrated-operation.php','bundle'))
  if plan['held']:return {'passed':False,'first':first,'second_baseline':baseline,'second_holds':plan['held']}
  def api(value):
   path=b/'third-request.json';path.write_text(json.dumps(value));run('cp',str(path),name+'-third:/tmp/third-request.json')
   return json.loads(wp('third','--user=third-admin','eval-file','/tmp/product/tools/construction-api.php','/tmp/third-request.json'))
  result=mods['kit'].Reconstruction(dest,api,b/('third-'+str(time.time_ns())+'.json')).run(plan,lambda:json.loads(wp('third','eval-file','/tmp/integrated-operation.php','register')))
 if result['state']=='held':return {'passed':False,'first':first,'second_baseline':baseline,'second_registration':result}
 ids=result['follow']['identities'];page=ids['post:'+str(objects['page'])];doc=ids['post:'+str(objects['document'])]
 assert result['follow']['completed']==[e['sequence'] for e in plan['tail']]
 article=ids['post:'+str(objects['article'])]
 assert dest['markdown'].rest('posts/'+str(article)+'?context=edit')['content']['raw']==article_text
 assert b'Second article' in dest['markdown'].request('/?p='+str(article))[0]
 third_image=ids['post:'+str(image_page)]
 assert marker.encode() in dest['markdown'].request('/?page_id='+str(third_image))[0]
 actual=dest['markdown'].rest('pages/'+str(page)+'?context=edit');assert actual['title']['raw']=='Second generation edit'
 markup=dest['markdown'].request('/?page_id='+str(page))[0].decode()
 assert 'SECOND-GENERATION-EDIT' in markup and 'SECOND-TABLE' in markup
 exported=dest['markdown'].export(doc)[0]
 assert b'SECOND-GENERATION-EDIT' in exported and b'[owr_unlisted_document ref="A-27"]' in exported
 dest['tablepress'].verify(str(ids['table:'+str(objects['table'])]),table)
 dest['markdown'].rest('pages/'+str(page),{'title':'Third ordinary resave'})
 assert dest['markdown'].rest('pages/'+str(page)+'?context=edit')['content']['raw']==actual['content']['raw']
 if managed:
  member=dest['members']
  assert 'wpmem_show_reg_post' not in member.form(member.settingsurl,'updatesettings').values
  assert member.form(member.fieldurl+'&mode=edit&field=company','editfieldform').values['add_placeholder']=='Second office'
 use=load(b/'third-use.py','third_use').verify(run,wp,name,b,ids,objects,'SECOND-ACF 001 <PLC>','SECOND-COMPANY 001') if managed else {}
 return {'third_use':use,'passed':True,'first':first,'second_baseline':baseline,'second_transfer':transfer,'second_completed':result['follow']['completed'],'third_normal_display_and_resave':True,'second_seconds':round(time.monotonic()-start,3)}

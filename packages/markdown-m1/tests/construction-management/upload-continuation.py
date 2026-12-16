"""Exercise authenticated upload limits on the disposable source only."""
import base64
import hashlib
import importlib.util
import json
import re
import urllib.parse
import urllib.error

def verify(managed, wp):
    client = managed.client('source')
    png = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1xkAAAAASUVORK5CYII=')
    def image(raw, filename):
        response = client.request('/?rest_route=/wp/v2/media', raw, {
            'X-WP-Nonce': client.nonce, 'Content-Type':'image/png',
            'Content-Disposition':'attachment; filename="'+filename+'"'})
        return json.loads(response[0])['id']
    summary = {}
    def entries():
        return json.loads(wp('source','eval',r"""$e=OzekiResilience\M1\ConstructionJournal::read()['entries'];echo wp_json_encode(array_map(static function($v){return ['state'=>$v['state'],'op'=>$v['operation'],'digest'=>isset($v['input']['upload']['base64'])?hash('sha256',base64_decode($v['input']['upload']['base64'])):null];},$e));"""))
    initial_id = image(png,'baseline-read.png')
    path = wp('source','eval','echo get_attached_file('+str(int(initial_id))+');').strip()
    assert path.startswith('/var/www/html/wp-content/uploads/')
    managed.configure('source',False)
    managed.run('exec',managed.name+'-source','chmod','000',path)
    try:
        try: managed.action('source','initial',trust_initial='1')
        except RuntimeError: pass
        else: raise AssertionError('Unreadable attachment confirmed')
        assert not managed.state('source')
    finally: managed.run('exec',managed.name+'-source','chmod','644',path)
    managed.initial('source')
    summary['initial_read_failure_then_retry']=True
    # ACF's normal pre-save validation is a separate AJAX request. A rejected
    # field must not commit a page change or prevent the following valid edit.
    wp('source','eval',"""$group=acf_update_field_group(['key'=>'group_boundary_num','title'=>'Boundary number','location'=>[[['param'=>'post_type','operator'=>'==','value'=>'page']]]]);acf_update_field(['key'=>'field_boundary_num','name'=>'boundary_num','label'=>'Number','type'=>'number','required'=>1,'min'=>1,'max'=>10,'parent'=>$group['ID']]);""")
    module=importlib.util.spec_from_file_location('boundary_acf',managed.b/'product/tools/reconstruct-acf.py')
    acf=importlib.util.module_from_spec(module);module.loader.exec_module(acf)
    editor=acf.NormalAcfClient(client.url,'source-operator','isolated-only-123',True)
    ids=[client.rest('pages',{'title':'Field registration '+n,'status':'draft'})['id'] for n in ('one','two')]
    pid=ids[0]
    markup=editor.request('/wp-admin/post.php?post='+str(pid)+'&action=edit')[0].decode()
    form=managed.m.Fields(markup).values
    # Try only nonces rendered by the normal editor, and require the actual
    # field's validation error, not a rejected nonce or a transport failure.
    tokens=list(dict.fromkeys(re.findall(r'["\']nonce["\']\s*:\s*["\']([a-zA-Z0-9]+)',markup)))
    start=len(entries())
    confirmed=False
    for token in tokens:
        validation={'action':'acf/validate_save_post','nonce':token,'post_ID':str(pid),'_acf_post_id':str(pid),'_acf_screen':'post','_acf_nonce':form['_acf_nonce'],'acf[field_boundary_num]':'12'}
        answer=json.loads(editor.request('/wp-admin/admin-ajax.php',validation)[0])
        data=answer.get('data') if isinstance(answer,dict) else None
        if isinstance(data,dict) and not data.get('valid') and any(e.get('input')=='acf[field_boundary_num]' for e in (data.get('errors') or [])):
            confirmed=True
            break
    assert confirmed,'ACF normal validation did not reject this field'
    assert len(entries())==start,'Rejected ACF validation committed an operation'
    editor.save_values(pid,'page',{'field_boundary_num':'7'})
    entry=json.loads(wp('source','eval',r"""$rows=OzekiResilience\M1\ConstructionJournal::read()['entries'];$e=end($rows);echo wp_json_encode([$e['state'],$e['input']['body']['acf']]);"""))
    assert entry==['registered',{'field_boundary_num':'7'}],entry
    editor.save_values(ids[1],'page',entry[1])
    for pid in ids:
        assert wp('source','eval',"echo get_post_meta("+str(pid)+",'boundary_num',true);").strip()=='7'
    summary['acf_validation_and_following_save']=True
    limit = 5*1024*1024
    for size in [len(png),limit,limit+1]:
        raw = png + bytes(size-len(png))
        before = len(entries())
        try:
            asset = image(raw,'sample-'+str(size)+'.png')
            owner = bool(asset)
        except urllib.error.HTTPError as exc:
            owner = exc.code
        new = entries()[before:]
        summary[str(size)]={'owner':owner,'journal':new,'digest':hashlib.sha256(raw).hexdigest()}
        assert owner is True
        if size<=limit:
            assert len(new)==1 and new[0]['state']=='registered' and new[0]['digest']==summary[str(size)]['digest'],size
            # Repeat the normal request using bytes read back from the journal.
            encoded=wp('source','eval',r"""$rows=OzekiResilience\M1\ConstructionJournal::read()['entries'];$last=end($rows);echo $last['input']['upload']['base64'];""")
            repeated=image(base64.b64decode(encoded,validate=True),'sample-'+str(size)+'.png')
            assert repeated!=asset and wp('source','eval','echo hash_file("sha256",get_attached_file('+str(int(repeated))+'));').strip()==summary[str(size)]['digest']
            summary[str(size)]['re_registration']=True
        else: assert new==[],size
    # Native importer accepts only Markdown file names. Use its actual nonce/form.
    page = client.request('/wp-admin/edit.php?post_type=ozmd_document&page=ozmd-import')[0].decode()
    nonce = managed.m.Fields(page).values['_wpnonce']
    boundary = '----OwrInvalidName'
    fields = [('action','ozmd_import_document'),('_wpnonce',nonce)]
    body = ''.join('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+v+'\r\n' for k,v in fields)
    body += '--'+boundary+'\r\nContent-Disposition: form-data; name="ozmd_file"; filename="fixture.txt"\r\nContent-Type: text/plain\r\n\r\nOrdinary text\r\n--'+boundary+'--\r\n'
    before = len(entries())
    try: client.request('/wp-admin/admin-post.php',body.encode(),{'Content-Type':'multipart/form-data; boundary='+boundary})
    except urllib.error.HTTPError: pass
    bad = entries()[before:]
    assert not any(row['state']=='registered' for row in bad)
    raw = b'# Following document\n'
    doc = client.import_document(raw,'following.md')
    assert client.export(doc)[0]==raw
    assert entries()[-1]['state']=='registered'
    summary['multipart']={'invalid_registered':False,'following_exact':True}
    # Exercise CF7's public extension filter; synthetic mail is already intercepted.
    spec=importlib.util.spec_from_file_location('forms',managed.b/'product/tools/reconstruct-contact-form.py')
    forms=importlib.util.module_from_spec(spec)
    spec.loader.exec_module(forms)
    owner=forms.NormalContactFormClient(client.url,'source-operator','isolated-only-123',True)
    form=owner.cf7(payload={'title':'Extended receipt','locale':'en_US','form':'[text your-name]\n[textarea probe]\n[submit "Send"]','additional_settings':'skip_mail: on','context':'save'})['id']
    page=client.rest('pages',{'title':'Extended input','status':'publish','content':'[contact-form-7 id="'+str(form)+'"]'})['id']
    hook=b"""<?php
add_filter('wpcf7_flamingo_inbound_message_parameters',function($args){
    $args['fields']['extension_note']=($args['fields']['probe']??'')==='large'?str_repeat('a',4500000):'ordinary extension';
    if ($args['fields']['extension_note']==='ordinary extension') {
        $args['fields']['original_path']='C:\\\\manual\\\\42';
        update_option('fixture_receipt_digest',hash('sha256',wp_json_encode($args)));
    }
    return $args;
},20);
"""
    managed.run('exec','-i',managed.name+'-source','sh','-c','cat > /var/www/html/wp-content/mu-plugins/eleven-receipt.php',raw=hook)
    receipt_page=page
    for value in ['large','normal']:
        formFields=managed.m.Fields(client.request('/?page_id='+str(page))[0].decode()).values
        pairs={k:v for k,v in formFields.items() if k.startswith('_wpcf7')}
        pairs.update({'your-name':'Fixture','probe':value})
        boundary='----OwrReceiptBoundary'
        data=''.join('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+v+'\r\n' for k,v in pairs.items())+'--'+boundary+'--\r\n'
        start=len(entries())
        receipt_count=lambda: int(wp('source','eval',"echo array_sum((array)wp_count_posts('flamingo_inbound'));").strip())
        count_before=receipt_count()
        reply=json.loads(client.request('/?rest_route=/contact-form-7/v1/contact-forms/'+str(form)+'/feedback',data.encode(),{'Content-Type':'multipart/form-data; boundary='+boundary})[0])
        if reply['status']!='mail_sent':raise RuntimeError('Owner rejected synthetic receipt: '+str(reply['status']))
        assert receipt_count()==count_before+1,'CF7 finished without the expected Flamingo receipt'
        new=entries()[start:]
        registered=any(row['op']=='flamingo-add' and row['state']=='registered' for row in new)
        if registered!=(value=='normal'):raise RuntimeError('Unexpected receipt journal result: '+value)
    proof=wp('source','eval',r"""$entries=OzekiResilience\M1\ConstructionJournal::read()['entries'];$e=end($entries);$args=$e['input']['arguments'];$a=new Flamingo_Inbound_Message($e['result']['id']);$b=Flamingo_Inbound_Message::add($args);$b=new Flamingo_Inbound_Message($b->id());echo wp_json_encode(['handoff'=>get_option('fixture_receipt_digest')===hash('sha256',wp_json_encode($args)),'same'=>$a->fields===$b->fields,'extra'=>$b->fields['extension_note']??null,'gap'=>get_option(OzekiResilience\M1\ConstructionJournal::key().'_gap')!==false]);""")
    proof=json.loads(proof)
    assert proof=={'handoff':True,'same':True,'extra':'ordinary extension','gap':True},proof
    summary['receipt']=proof
    # Interrupt after the local material write, before the result. Only the
    # synthetic page is affected, and WordPress must still return its saved ID.
    hook=b"""<?php
add_action('added_option',function($name,$value){
    if (str_contains($name,'_material_') && ($value['input']['body']['title']??null)==='Interrupted page') {
        throw new RuntimeException('Fixture interruption');
    }
},10,2);
add_filter('wp_insert_post_data',function($data){
    if ($data['post_title']==='Submitted title') $data['post_title']='Accepted title';
    return $data;
});
"""
    managed.run('exec','-i',managed.name+'-source','sh','-c','cat > /var/www/html/wp-content/mu-plugins/accepted-material.php',raw=hook)
    start=len(entries())
    ids=[client.rest('pages',{'title':title,'status':'publish'})['id'] for title in ('Interrupted page','Submitted title')]
    assert ids[0]!=ids[1]
    proof=json.loads(wp('source','eval',r"""$j=OzekiResilience\M1\ConstructionJournal::class;$rows=$j::read()['entries'];$n=count($rows);echo wp_json_encode([get_option($j::key().'_material_'.($n-1))['input']['body']['title']??null,$rows[$n-1]['input']['body']['title']??null]);"""))
    assert proof==['Interrupted page','Accepted title'],proof
    assert [e['state'] for e in entries()[start:]]==['attempting','registered']
    summary['interrupted_material_then_accepted_title']=True
    # Exercise the same failure at each owner boundary. Only these fixture
    # values trigger a lost completion; the real form handlers still run.
    hook=b"""<?php
add_action('added_option',function($name,$value){
    if (!str_contains($name,'_material_')) return;
    $b=$value['input']['body'];
    if (($b['title']??null)==='Interrupted form' ||
        ($b['add_name']??null)==='Interrupted field' ||
        (($b['wpmem_admin_a']??null)==='update_settings' && ($b['wpmem_show_reg_post']??null)==='0') ||
        ($b['acf']['field_boundary_num']??null)==='8' ||
        ($b['display_name']??null)==='Interrupted reader' ||
        ($b['tablepress']['name']??null)==='Interrupted table') throw new RuntimeException('Lost completion');
},10,2);
"""
    managed.run('exec','-i',managed.name+'-source','sh','-c','cat > /var/www/html/wp-content/mu-plugins/owner-interrupt.php',raw=hook)
    def owner(name,cls):
        spec=importlib.util.spec_from_file_location(name,managed.b/('product/tools/reconstruct-'+name+'.py'))
        mod=importlib.util.module_from_spec(spec)
        spec.loader.exec_module(mod)
        return getattr(mod,cls)(client.url,'source-operator','isolated-only-123',True)
    def pair(name,save):
        start=len(entries())
        save(True)
        save(False)
        states=[e['state'] for e in entries()[start:]]
        assert states==['attempting','registered'],(name,states)
        summary[name+'_continued']=True
    pair('acf',lambda fail:editor.save_values(pid,'page',{'field_boundary_num':'8' if fail else '9'}))
    reader=owner('members','NormalMemberClient')
    item={'user':{'user_login':'checkreader','display_name':'Check Reader','user_url':'','user_email':'checkreader@example.invalid'},'meta':{'nickname':['checkreader']}}
    uid=reader.create_member(item)
    def profile(fail):
        item['user']['display_name']='Interrupted reader' if fail else 'Saved reader'
        reader.save_profile(uid,item)
    pair('member',profile)
    tables=owner('tablepress','NormalTablePressClient')
    table={'name':'Imported table','description':'A & B','data':[['Key','Value'],['A','<strong>42</strong> %20']],'visibility':{'rows':[1,1],'columns':[1,1]},'options':{'table_head':1,'table_foot':0,'use_datatables':False}}
    start=len(entries())
    tid=tables.import_table(table)
    assert [e['state'] for e in entries()[start:]]==['registered'],'Missing accepted table import'
    def save_table(fail):
        table['name']='Interrupted table' if fail else 'Saved table'
        tables.save_table(tid,table)
    pair('table',save_table)
    forms_client=owner('contact-form','NormalContactFormClient')
    def form_save(fail):
        title='Interrupted form' if fail else 'Saved form'
        result=forms_client.cf7(form,{'title':title,'context':'save'})
        assert result['title']==title
    pair('cf7',form_save)
    def field_save(fail):
        reader.save_field({'0':17,'1':'Interrupted field' if fail else 'Saved field','2':'fixture_company','3':'text','4':'y','5':'n','6':'n','profile':True,'placeholder':'Office','pattern':'','title':''})
    pair('field',field_save)
    def settings_save(fail):
        tab=reader.form(reader.settingsurl,'updatesettings')
        values=tab.values.copy()
        if fail: values.pop('wpmem_show_reg_post',None)
        else: values['wpmem_show_reg_post']='1'
        reader.submit(tab,values)
        assert ('wpmem_show_reg_post' in reader.form(reader.settingsurl,'updatesettings').values)==(not fail)
    pair('settings',settings_save)
    # Hold A after its ordinary write until another HTTP request B has
    # completed the same object's update. No fixture changes any saved value.
    from concurrent.futures import ThreadPoolExecutor
    hook=b"""<?php
function fixture_barrier($name){
    touch('/tmp/'.$name.'.ready');
    for ($i=0;$i<350;$i++) {
        if (file_exists('/tmp/'.$name.'.release')) return;
        usleep(50000);
    }
    touch('/tmp/'.$name.'.timeout');
}
add_action('update_post_meta',function($mid,$id,$key){
    if ($key==='_tablepress_table_options' && ($_POST['tablepress']['name']??'')==='Colliding table') fixture_barrier('collision');
},1,3);
add_filter('rest_request_after_callbacks',function($response,$handler,$request){
    if ($request->get_param('title')==='First isolated form') fixture_barrier('cf7');
    if ($request->get_param('title')==='First isolated title') fixture_barrier('article');
    return $response;
},99,3);
add_action('wpcf7_after_flamingo',function(){
    if (($_POST['probe']??'')==='First isolated receipt') fixture_barrier('receipt');
},1);
add_action('shutdown',function(){
    if (($_POST['tablepress']['name']??'')==='First isolated table') fixture_barrier('table');
    if (($_POST['display_name']??'')==='First isolated member') fixture_barrier('member');
    if (($_POST['acf']['field_boundary_num']??'')==='3') fixture_barrier('acf');
    if (($_POST['ozmd_source']??'')==='First isolated source') fixture_barrier('document');
},1);
"""
    managed.run('exec','-i',managed.name+'-source','sh','-c','cat > /var/www/html/wp-content/mu-plugins/input-barrier.php',raw=hook)
    other=managed.client('source')
    page=client.rest('pages',{'title':'Before','content':'Old unrelated content','status':'publish'})['id']
    def change(c,name,value):
        if name=='table':
            m=owner('tablepress','NormalTablePressClient')
            markup=m.request('/wp-admin/admin.php?page=tablepress&action=edit&table_id='+str(tid))[0].decode()
            token=re.search(r"edit_table:\s*'([^']+)'",markup)[1]
            data={'action':'tablepress_save_table','_ajax_nonce':token,'tablepress[id]':tid,'tablepress[number][rows]':2,'tablepress[number][columns]':2,'tablepress[name]':value,'tablepress[description]':table['description']}
            for key in ('data','visibility','options'):data['tablepress['+key+']']=json.dumps(table[key])
            if value=='Colliding table':data['tablepress[options]']=json.dumps(dict(table['options'],table_foot=1))
            if value=='Winning table':data['tablepress[options]']=json.dumps(dict(table['options'],row_hover=False))
            response=json.loads(m.request('/wp-admin/admin-ajax.php',data)[0])
            if value=='Colliding table':return response
            assert response['success']
            return
        if name=='member':
            m=owner('members','NormalMemberClient')
            f=m.form('/wp-admin/user-edit.php?user_id='+str(uid),'your-profile')
            m.submit(f,dict(f.values,action='update',user_id=uid,role='subscriber',display_name=value,pass1='',pass2=''))
            return
        if name=='acf':
            # Request A returns after B. Its later editor read would show B by design.
            m=owner('acf','NormalAcfClient')
            url='/wp-admin/post.php?post='+str(pid)+'&action=edit'
            fields=managed.m.Fields(m.request(url)[0].decode()).values
            saved=m.rest('pages/'+str(pid)+'?context=edit')
            return m.request('/wp-admin/post.php',urllib.parse.urlencode({
                'action':'editpost','post_ID':pid,'post_type':'page','_wpnonce':fields['_wpnonce'],
                '_acf_nonce':fields['_acf_nonce'],'_acf_screen':'post','_acf_post_id':str(pid),
                'post_title':saved['title']['raw'],'content':saved['content']['raw'],'post_status':saved['status'],
                'acf[field_boundary_num]':value}).encode())

        if name=='article':
            return c.rest('pages/'+str(page),{'title':value})
        if name=='cf7':
            return c.request('/?rest_route=/contact-form-7/v1/contact-forms/'+str(form),json.dumps({'title':value,'context':'save'}).encode(),{'X-WP-Nonce':c.nonce,'Content-Type':'application/json'})
        if name=='receipt':
            fields=managed.m.Fields(c.request('/?page_id='+str(receipt_page))[0].decode()).values
            data={k:v for k,v in fields.items() if k.startswith('_wpcf7')}
            data.update({'your-name':'Concurrent reader','probe':value})
            boundary='----ConcurrentReceipt'
            raw=''.join('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+v+'\r\n' for k,v in data.items())+'--'+boundary+'--\r\n'
            result=json.loads(c.request('/?rest_route=/contact-form-7/v1/contact-forms/'+str(form)+'/feedback',raw.encode(),{'Content-Type':'multipart/form-data; boundary='+boundary})[0])
            assert result['status']=='mail_sent'
            return
        fields=managed.m.Fields(c.request('/wp-admin/post.php?post='+str(doc)+'&action=edit')[0].decode()).values
        return c.request('/wp-admin/post.php',{'action':'editpost','post_ID':doc,'post_type':'ozmd_document',
            'post_title':'Boundary document','post_status':'draft','_wpnonce':fields['_wpnonce'],
            'ozmd_source_nonce':fields['ozmd_source_nonce'],'ozmd_source':value})
    for name,field,what in [('acf','acf','field'),('member','display_name','member'),('table','tablepress','table'),('article','title','title'),('document','ozmd_source','source'),('cf7','title','form'),('receipt','probe','receipt')]:
        a,b=('3','4') if name=='acf' else ['First isolated '+what,'Second unrelated '+what]
        start=len(entries())
        def shell(script):
            return managed.run('exec',managed.name+'-source','sh','-c',script)
        with ThreadPoolExecutor(1) as pool:
            first=pool.submit(change,client,name,a)
            try:
                shell('for i in $(seq 1 100); do test -f /tmp/'+name+'.ready && exit 0; sleep 0.1; done; exit 1')
                change(other,name,b)
                # A is still pending while B has already completed.
                assert [r['state'] for r in entries()[start:]]==['attempting','registered']
            finally:
                shell('touch /tmp/'+name+'.release')
            first.result()
            shell('test ! -f /tmp/'+name+'.timeout')
        if name=='receipt':
            rows=json.loads(wp('source','eval',r"""$rows=array_slice(OzekiResilience\M1\ConstructionJournal::read()['entries'],-2);echo wp_json_encode(array_map(fn($e)=>[$e['state'],$e['input']['form_id'],$e['input']['arguments']['fields']['probe'],$e['result']['receipt']['fields']['probe'],$e['result']['id'],$e['input']['arguments']['posted_data_hash']===$e['result']['receipt']['posted_data_hash']],$rows));"""))
            assert [r[:4] for r in rows]==[['registered',form,x,x] for x in (a,b)],rows
            assert rows[0][4]!=rows[1][4] and all(r[5] for r in rows)
            summary['receipt_interleaved']=True
            continue
        rows=json.loads(wp('source','eval',r"""$rows=array_slice(OzekiResilience\M1\ConstructionJournal::read()['entries'],-2);echo wp_json_encode(array_map(fn($e)=>[$e['state'],$e['input']['body'],$e['result']['response']??null],$rows));"""))
        assert [x[0] for x in rows]==['registered','registered'],rows
        if name in ('acf','table','member'):
            values=[x[1][field] for x in rows]
            if name=='acf':
                values=[v['field_boundary_num'] for v in values]
                assert wp('source','eval',"echo get_post_meta("+str(pid)+",'boundary_num',true);").strip()==b
            if name=='member':assert reader.form('/wp-admin/user-edit.php?user_id='+str(uid),'your-profile').values['display_name']==b
            if name=='table':assert tables.export_table(tid)['name']==b
            if name=='table':values=[v['name'] for v in values]
            assert values==[a,b],values
            summary[name+'_interleaved']=True
            continue
        assert [x[1][field] for x in rows]==[a,b],rows
        assert b not in json.dumps(rows[0]) and 'Old unrelated content' not in json.dumps(rows[0])
        if name=='article':
            assert set(rows[0][1])=={'title'}
            assert client.rest('pages/'+str(page)+'?context=edit')['title']['raw']==b
        elif name=='cf7':
            assert all(set(r[1])=={'title','context'} and r[2]=={'id':form} for r in rows)
            assert forms_client.cf7(form)['title']==b
        else: assert client.export(doc)[0]==b.encode()
        summary[name+'_interleaved']=True
    # Real previous-value conflict in TablePress. Never force its return code.
    start=len(entries())
    with ThreadPoolExecutor(1) as pool:
        colliding=pool.submit(change,client,'table','Colliding table')
        try:
            shell('for i in $(seq 1 110); do test -f /tmp/collision.ready && exit 0; sleep 0.1; done; exit 1')
            change(other,'table','Winning table')
        finally:shell('touch /tmp/collision.release')
        response=colliding.result()
        shell('test ! -f /tmp/collision.timeout')
    assert response['success'] is False,response
    winner=tables.export_table(tid)
    assert winner['name']=='Winning table' and winner['options']['row_hover'] is False
    change(client,'table','After collision')
    assert tables.export_table(tid)['name']=='After collision'
    states=[e['state'] for e in entries()[start:]]
    assert states==['attempting','registered','registered'],states
    summary['table_owner_conflict_then_saved']=states
    # Real owner handlers, no forced return values. Compare the actual journal, not HTTP status.
    def recorded_edit(target, kind, title, extra):
        fields=managed.m.Fields(client.request('/wp-admin/post.php?post='+str(target)+'&action=edit')[0].decode()).values
        data={'action':'editpost','post_ID':target,'post_type':kind,'post_title':title,
              'post_status':'draft' if kind=='ozmd_document' else 'publish','_wpnonce':fields['_wpnonce']}
        if any(k.startswith('acf[') for k in extra):
            data.update(_acf_nonce=fields['_acf_nonce'],_acf_screen='post',_acf_post_id=str(target))
        if 'ozmd_source' in extra:data['ozmd_source_nonce']=fields['ozmd_source_nonce']
        if 'wpmem_block' in extra:data['wpmem_block_meta_nonce']=fields['wpmem_block_meta_nonce']
        start=len(entries())
        client.request('/wp-admin/post.php',urllib.parse.urlencode(dict(data,**extra)).encode())
        rows=json.loads(wp('source','eval',r"""$rows=array_slice(OzekiResilience\M1\ConstructionJournal::read()['entries'],"""+str(start)+""");echo wp_json_encode(array_map(fn($e)=>[$e['state'],$e['input']['body']],$rows));"""))
        assert len(rows)==1 and rows[0][0]=='registered' and rows[0][1].get('post_title')==title,(title,rows)
        return rows[0][1]
    same=recorded_edit(pid,'page','Same field',{'content':'Changed body','acf[field_boundary_num]':'4'})
    assert same['content']=='Changed body' and not same.get('acf'),same
    assert wp('source','eval',"echo get_post_meta("+str(pid)+",'boundary_num',true);").strip()=='4'
    # The number field above is required. Clear a separate optional field.
    wp('source','eval',"""$g=acf_get_field_group('group_boundary_num');acf_update_field(['key'=>'field_optional','name'=>'optional_note','type'=>'text','label'=>'Optional','required'=>0,'parent'=>$g['ID']]);""")
    recorded_edit(pid,'page','Set field',{'content':'Previous body','acf[field_boundary_num]':'4','acf[field_optional]':'temporary'})
    assert wp('source','eval',"echo get_post_meta("+str(pid)+",'optional_note',true);").strip()=='temporary'
    clear=recorded_edit(pid,'page','Clear field',{'content':'Next body','acf[field_boundary_num]':'4','acf[field_optional]':''})
    assert clear['acf']=={'field_optional':''},clear
    assert not wp('source','eval',"echo get_post_meta("+str(pid)+",'optional_note',true);").strip()
    raw=client.export(doc)[0]
    md=recorded_edit(doc,'ozmd_document','Only title',{'ozmd_source':raw.decode()})
    assert 'ozmd_source' not in md and client.export(doc)[0]==raw,md
    default=wp('source','eval',"global $wpmem;echo (int)$wpmem->block['page'];").strip()
    for status in (str(1-int(default)),default):
        block=recorded_edit(page,'page','Restriction '+status,{'wpmem_block':status})
        assert block['wpmem_block']==status,block
    assert wp('source','eval',"echo (int)metadata_exists('post',"+str(page)+",'_wpmem_block');").strip()=='0'
    summary['same_acf_clear_markdown_default']=True
    return summary

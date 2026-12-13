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
    return $args;
},20);
"""
    managed.run('exec','-i',managed.name+'-source','sh','-c','cat > /var/www/html/wp-content/mu-plugins/eleven-receipt.php',raw=hook)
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
    proof=wp('source','eval',r"""$entries=OzekiResilience\M1\ConstructionJournal::read()['entries'];$e=end($entries);$args=$e['input']['arguments'];$a=new Flamingo_Inbound_Message($e['result']['id']);$b=Flamingo_Inbound_Message::add($args);$b=new Flamingo_Inbound_Message($b->id());echo wp_json_encode(['same'=>$a->fields===$b->fields,'extra'=>$b->fields['extension_note']??null,'gap'=>get_option(OzekiResilience\M1\ConstructionJournal::key().'_gap')!==false]);""")
    proof=json.loads(proof)
    assert proof=={'same':True,'extra':'ordinary extension','gap':True},proof
    summary['receipt']=proof
    return summary

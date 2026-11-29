"""Read-only normal API/editor comparisons. No registration or correction."""
import base64,importlib.util,json,urllib.parse,urllib.error
from pathlib import Path

def module(name):
    s=importlib.util.spec_from_file_location('read_'+name,Path(__file__).with_name('reconstruct-'+name+'.py'));m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m

class Difference(ValueError):pass

def subset(expected,actual,path='value'):
    if isinstance(expected,dict):
        if not isinstance(actual,dict):raise Difference('Shape differs: '+path)
        for key,value in expected.items():
            if key not in actual:raise Difference('Missing field: '+path+'.'+key)
            subset(value,actual[key],path+'.'+key)
    elif isinstance(expected,list):
        if not isinstance(actual,list) or len(expected)!=len(actual):raise Difference('List length differs: '+path)
        for n,(a,b) in enumerate(zip(expected,actual)):subset(a,b,path+'['+str(n)+']')
    elif type(expected)!=type(actual) or expected!=actual:raise Difference('Value differs: '+path)

def controls(expected,actual,form=None,ignore=()):
    for key,value in expected.items():
        if key in ignore:continue
        if isinstance(value,(dict,list)):raise Difference('No scalar form comparison: '+key)
        kind=(form.controls.get(key,{}) if form else {}).get('type')
        if kind=='checkbox':
            # Missing successful control is the ordinary representation of unchecked.
            if (key in actual)!=(str(value) not in ('','0','n','false')):raise Difference('Checkbox differs: '+key)
        else:
            definition=form.controls.get(key,{}) if form else {}
            observed=definition.get('value','') if 'disabled' in definition else actual.get(key,'')
            if str(observed)!=str(value):raise Difference('Form differs: '+key)

def acf_values(client,pid,values,field_types=None):
    m=module('acf');actual=m.Controls(client.request('/wp-admin/post.php?post='+str(pid)+'&action=edit')[0].decode()).values()
    for key,value in values.items():
        name='acf['+key+']'
        if name not in actual:raise Difference('ACF control missing: '+key)
        got=actual[name];expected=[str(v) for v in value] if isinstance(value,list) else str(value)
        if value==[] and got=='':continue
        if isinstance(expected,list) and isinstance(got,list) and (field_types or {}).get(key) in ('checkbox','select'):
            got,expected=sorted(got),sorted(expected)
        if got!=expected:raise Difference('ACF value differs: '+key)

def member_body(client,endpoint,target,body):
    m=module('members')
    if endpoint=='members.settings':
        mode=body['wpmem_admin_a']
        if mode=='update_settings':form=client.form(client.settingsurl,'updatesettings')
        else:form=client.form(client.fieldurl+'&mode=edit&field='+urllib.parse.quote(body['add_option']),'editfieldform')
        expected=dict(body)
        if mode=='update_settings':
            pairs=json.loads(Path(__file__).resolve().parents[1].joinpath('src/construction-policy.json').read_text())['member_page_controls']
            for page,url in pairs.items():
                if body.get(page):expected[url]=client.rest('pages/'+str(body[page]))['link']
        if mode!='update_settings':
            rules=json.loads(Path(__file__).resolve().parents[1].joinpath('src/construction-policy.json').read_text())['member_field_controls']
            typ=body['add_type']
            if typ not in rules['types']:raise Difference('Unspecified member field type')
            active=set(rules['base']+rules['types'][typ])
            expected={k:v for k,v in body.items() if k in active}
            for key in ('add_display','add_required','add_profile'):
                expected.setdefault(key,'n')
        controls(expected,form.values,form,('wpmem_admin_a','field_arr'))
        if mode=='update_settings':
            # Ordinary form submission clears omitted checkbox controls.
            for key,definition in form.controls.items():
                if definition.get('type')=='checkbox' and key.startswith('wpmem_') and key not in body and key in form.values:raise Difference('Omitted checkbox remains enabled: '+key)
    else:
        form=client.form('/wp-admin/user-edit.php?user_id='+str(target),'your-profile')
        controls(body,form.values,form,('action','from','checkuser_id','user_id','pw_weak'))

def editor(clients,pid,body,entry,api):
    core={'post_title':'post_title','post_name':'post_name','post_status':'post_status','post_password':'post_password','post_author_override':'post_author','post_parent':'post_parent','content':'post_content','post_content':'post_content','excerpt':'post_excerpt','comment_status':'comment_status','ping_status':'ping_status','post_type':'post_type'}
    expected={dest:body[key] for key,dest in core.items() if key in body}
    if body.get('edit_date') in ('true',True,'1',1):expected['post_date']='%04d-%02d-%02d %02d:%02d:%02d'%tuple(int(body[k]) for k in ['aa','mm','jj','hh','mn','ss'])
    if expected:api({'operation':'verify-post','id':pid,'expected':expected})
    if 'ozmd_source' in body:
        if clients['markdown'].export(pid)[0]!=body['ozmd_source'].encode():raise Difference('Markdown source differs')
    if 'acf' in body:acf_values(clients['acf'],pid,body['acf'],{k:v['type'] for k,v in entry.get('input',{}).get('field_contracts',{}).items()})
    if 'wpmem_block' in body:
        markup=clients['members'].request('/wp-admin/post.php?post='+str(pid)+'&action=edit')[0].decode()
        if module('members').block_control(markup)!=str(body['wpmem_block']):raise Difference('Viewing restriction differs')
    known=set(core)|{'action','post_ID','user_ID','original_post_status','edit_date','aa','mm','jj','hh','mn','ss','ozmd_source','acf','_acf_screen','_acf_post_id','wpmem_block'}
    if set(body)-known:raise Difference('No editor comparison for supplied field')

def media(client,new,raw=None,expected=None):
    read=client.rest('media/'+str(new)+'?context=edit')
    data=client.request(read['source_url'])[0]
    if raw is not None and data!=raw:raise Difference('Media original bytes differ')
    if not data:raise Difference('Media file is empty')
    if expected:
        for key in ('mime_type',):
            if key in expected and read.get(key)!=expected[key]:raise Difference('Media type differs')
        source=expected.get('media_details',{});actual=read.get('media_details',{})
        for key in ('width','height'):
            if key in source and actual.get(key)!=source[key]:raise Difference('Edited media dimensions differ')
        for kind,size in source.get('sizes',{}).items():
            if kind not in actual.get('sizes',{}):raise Difference('Missing image size: '+kind)
            for key in ('width','height','mime_type'):
                if key in size and actual['sizes'][kind].get(key)!=size[key]:raise Difference('Image size differs: '+kind)
            if not client.request(actual['sizes'][kind]['source_url'])[0]:raise Difference('Derived image unavailable: '+kind)
    return read

def operation(q,returned,clients,entry,api):
    ep=q['endpoint'];a=q['arguments'];new=returned.get('id') if isinstance(returned,dict) else returned
    if ep=='wordpress.edit':editor(clients,new,a['body'],entry,api)
    elif ep.startswith('members.'):member_body(clients['members'],ep,new,a['body'])
    elif ep=='acf.import':
        groups=json.loads(base64.b64decode(a['files']['acf_import_file']['base64']))
        actual=clients['acf'].export([g['key'] for g in groups]);subset({g['key']:g for g in groups},{g['key']:g for g in actual},'ACF definitions')
    elif ep=='wordpress.media-upload':media(clients['markdown'],new,base64.b64decode(a['base64']),entry['result']['response'])
    elif ep=='wordpress.media-edit':media(clients['markdown'],new,expected=entry['result']['response'])
    elif ep=='wordpress.media-delete':
        try:clients['markdown'].rest('media/'+str(q['target'])+'?context=edit')
        except urllib.error.HTTPError as error:
            if error.code!=404:raise
            response=json.loads(error.read())
            if response.get('code')!='rest_post_invalid_id':raise Difference('Deletion readback not definitive')
        else:raise Difference('Deleted attachment still exists')
    elif ep=='flamingo.add':receipt(entry,returned['receipt_result'],a['form_id'])
    else:raise Difference('No connected comparison: '+ep)
    return True


def receipt(entry,result,form):
    old=str(entry['result']['id']);channel=result['channels'].get(str(entry['input']['form_id']),{})
    if result['state']!='completed' or result['failed'] or result['held'] or old not in result['verified'] or str(channel.get('form_id'))!=str(form):raise Difference('Receipt readback evidence incomplete')
    return True

def member_plan(client,plan,pages,registered,api):
    if registered['state']!='completed' or registered['held']:raise Difference('Member registration incomplete')
    settings=registered['settings']
    if not settings['other_prepared_controls_preserved']:raise Difference('Prepared member controls changed')
    form=client.form(client.settingsurl,'updatesettings')
    for key,value in settings['controls'].items():
        if form.values.get(key,'0' if value in ('0','1') else '')!=value:raise Difference('Member setting differs: '+key)
    m=module('members')
    definitions=api({'operation':'read-member-definitions'})
    for field in plan['settings']['wpmembers_fields']:
        source=m.fdict(field);key=source['2']
        if key not in definitions:raise Difference('Member definition missing: '+key)
        # Native row identifiers and the plugin-derived native flag are not restored identities.
        meaningful={k:v for k,v in source.items() if k not in ('0','6')}
        subset(meaningful,definitions[key],'member definition '+key)
    expected_order=[m.fdict(field)['2'] for field in plan['settings']['wpmembers_fields']]
    if [key for key in definitions if key in expected_order]!=expected_order:raise Difference('Member definition order differs')
    for item in plan['restrictions']:
        markup=client.request('/wp-admin/post.php?post='+str(pages[str(item['origin_id'])])+'&action=edit')[0].decode()
        if m.block_control(markup)!=(item['value'] or '0'):raise Difference('Member baseline restriction differs')
    if set(registered['users'])!={str(i['origin_id']) for i in plan['users']}:raise Difference('Member inventory differs')
    for item in plan['users']:
        uid=registered['users'][str(item['origin_id'])];u=item['user'];form=client.form('/wp-admin/user-edit.php?user_id='+str(uid),'your-profile')
        expected={'user_login':u['user_login'],'email':u['user_email'],'display_name':u['display_name'],'url':u.get('user_url',''),'role':'subscriber'}
        expected.update({k:v[0] for k,v in item['meta'].items()});controls(expected,form.values,form)
    return True

def acf_plan(client,plan,pages):
    actual=client.export([g['key'] for g in plan['groups']]) if plan['groups'] else []
    if {g['key']:g for g in actual}!={g['key']:g for g in plan['groups']}:raise Difference('ACF baseline definitions differ')
    types={f['key']:f['type'] for g in plan['groups'] for f in g['fields']}
    for item in plan['posts']:acf_values(client,pages[str(item['origin_id'])],item['values'],types)
    return True


def destination_available(client,posts):
    for post in posts:
        if post['post_type'] not in ('post','page') or not post['post_name']:continue
        endpoint='pages' if post['post_type']=='page' else 'posts'
        found=client.rest(endpoint+'?context=edit&status=any&slug='+urllib.parse.quote(post['post_name']))
        if found:raise Difference('Prepared destination has a slug collision: '+post['post_type']+':'+str(post['ID']))
    return True

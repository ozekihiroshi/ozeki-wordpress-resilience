"""Fixed operation inventory; registration is not content verification.

No automatic retry, raw-content logging, reconstruction inference or repair.
An interrupted 'attempting' operation has an unknown outcome.
"""
import hashlib, json, os, importlib.util
from collections import Counter
from pathlib import Path

POLICY_PATH=Path(__file__).resolve().parents[1]/'src/construction-policy.json'
POLICY=json.loads(POLICY_PATH.read_text())
FINGERPRINT=hashlib.sha256(POLICY_PATH.read_bytes()).hexdigest()

def policy(endpoint):
    if endpoint not in POLICY['endpoints']:raise ValueError('Unknown registration contract: '+str(endpoint))
    return POLICY['endpoints'][endpoint]

def inventory(p):
    if p.get('policy_sha256')!=FINGERPRINT:raise ValueError('Worker/queued policy differs')
    items={label:{'registration':'skipped' if t['skip'] else 'pending','comparison':t['comparison'],
                  'verification':'not-applicable' if t['skip'] else 'pending'} for label,t in p['result_targets'].items()}
    return {'schema':'owr-construction-results-1','policy_sha256':FINGERPRINT,'unit':'operation','items':items}

def summary(ledger):
    rows=ledger['items'].values();reg=Counter(r['registration'] for r in rows);ver=Counter(r['verification'] for r in rows)
    return {'unit':'operation','total':len(ledger['items']),'registered':reg['registered'],'unattempted':reg['pending'],
            'outcome_unknown':reg['attempting']+reg['outcome_unknown'],'skipped':reg['skipped'],
            'verified':ver['matched'],'verification_pending':ver['pending'],'mismatch':ver['mismatch'],'verification_error':ver['error']}

def transition(ledger,label,event):
    row=ledger['items'][label]
    if event=='start':
        if row['registration']!='pending':raise ValueError('No implicit retry: '+label)
        row['registration']='attempting'
    elif event=='registered':
        if row['registration']!='attempting':raise ValueError('Registration has not started')
        row['registration']='registered'
    elif event=='unknown':
        if row['registration']!='attempting':raise ValueError('No unresolved attempt')
        row['registration']='outcome_unknown'
    elif event in ('matched','mismatch','error'):
        if row['registration']!='registered' or row['verification']!='pending':raise ValueError('Invalid verification transition')
        if event=='matched' and row['comparison']=='not-yet-connected':raise ValueError('No comparison contract')
        row['verification']=event
    else:raise ValueError('Unknown result transition')

def atomic_write(path,value):
    path=Path(path);temporary=path.with_name(path.name+'.pending')
    fd=os.open(temporary,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
    try:
        with os.fdopen(fd,'w') as f:
            json.dump(value,f,ensure_ascii=False,indent=2);f.flush();os.fsync(f.fileno())
        os.replace(temporary,path)
    finally:
        if temporary.exists():temporary.unlink()

class Mismatch(ValueError):pass

def readback():
    s=importlib.util.spec_from_file_location('common_readback',Path(__file__).with_name('reconstruct-readback.py'));m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m

def verify(q,returned,clients,entry=None,api=None):
    """Return False when no common readback exists; never invent proof."""
    ep=q['endpoint'];rule=policy(ep)['comparison'];a=q['arguments'];new=returned.get('id') if isinstance(returned,dict) else returned
    if rule=='markdown-source':
        import base64
        expected=base64.b64decode(a['files']['ozmd_file']['base64'],validate=True)
        if clients['markdown'].export(new)[0]!=expected:raise Mismatch('Markdown source readback differs')
    elif rule=='table-export':
        if ep=='tablepress.import':expected=json.loads(a['body']['import']['form-field'])
        else:
            t=a['body']['tablepress'];expected={k:t[k] for k in ['name','description']}
            for k in ['data','options','visibility']:
                if k in t:expected[k]=json.loads(t[k])
                elif k in t.get('inherit',[]) and k in ('options','visibility'):
                    expected[k]=clients['tablepress'].confirmed[str(new)][k]
                else:raise Mismatch('Missing table field: '+k)
        clients['tablepress'].verify(str(new),expected)
    elif rule=='cf7-input-fields':
        clients['contact-form'].verify(new,{k:v for k,v in a.items() if k!='context'})
    elif rule=='rest-input-fields':
        c=clients['markdown'];url='/?rest_route='+ep+'/'+str(new)+'&context=edit'
        actual=json.loads(c.request(url,None,{'X-WP-Nonce':c.nonce})[0])
        for key,value in a.items():
            if key not in actual:
                # Standard non-hierarchical posts omit parent from REST, but WordPress exposes post_parent.
                if ep=='/wp/v2/posts' and key=='parent' and api is not None:
                    api({'operation':'verify-post','id':new,'expected':{'post_parent':value}});continue
                raise Mismatch('Missing readback field: '+key)
            got=actual[key]
            if isinstance(got,dict) and 'raw' in got:got=got['raw']
            if key in ('categories','tags'):got,value=sorted(got),sorted(value)
            if type(got)!=type(value) or got!=value:raise Mismatch('REST readback differs: '+key)
    else:
        if entry is None or api is None:raise ValueError('Readback context missing')
        reader=readback()
        try:reader.operation(q,returned,clients,entry,api)
        except reader.Difference as error:raise Mismatch(str(error)) from error
    return True

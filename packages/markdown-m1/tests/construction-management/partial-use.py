"""Supplemental diagnostics. A partial reconstruction NEVER becomes a main-scenario pass."""
import json,importlib.util
def verify(run,wp,name,b):
 job=json.loads((b/'third-job-result.json').read_text());result=job['result']
 assert job['state']=='partial'
 summary=result['result_summary'];assert summary['registered']==35 and summary['unattempted']==2 and summary['mismatch']==0
 pending={k:v for k,v in result['result_ledger']['items'].items() if v['registration']!='registered'}
 assert set(pending)=={'recorded:6','receipt:39'},pending
 first=json.loads((b/'first-generation-result.json').read_text());assert first['passed']
 ids=result['follow']['identities'];objects=first['test_objects']
 sp=importlib.util.spec_from_file_location('partial_third_use',b/'third-use.py');use=importlib.util.module_from_spec(sp);sp.loader.exec_module(use)
 # Read only the actual registration return value. Do not insert it into the worker's map.
 assert 'user:'+str(objects['member']) not in ids
 member_id=result['authors'][str(objects['member'])]
 checks=use.verify(run,wp,name,b,ids,objects,'SECOND-ACF 001 <PLC>','42 Incorporated',receipt_expected=False,member_readback_id=member_id)
 sp=importlib.util.spec_from_file_location('partial_md',b/'product/tools/reconstruct-markdown.py');md=importlib.util.module_from_spec(sp);sp.loader.exec_module(md)
 admin=md.NormalMarkdownClient(wp('third','option','get','home').strip(),'third-admin','isolated-only-123',True)
 page=ids['post:'+str(objects['page'])];before=admin.rest('pages/'+str(page)+'?context=edit')
 assert before['title']['raw']=='Second generation edit'
 doc=ids['post:'+str(objects['document'])];assert b'SECOND-GENERATION-EDIT' in admin.export(doc)[0]
 admin.rest('pages/'+str(page),{'title':'Partial diagnostic ordinary resave'})
 after=admin.rest('pages/'+str(page)+'?context=edit');assert after['content']['raw']==before['content']['raw']
 persisted=json.loads(wp('third','option','get','ozeki_resilience_construction_job_v1','--format=json'))
 assert persisted==job,'Ordinary editing must not erase the partial result'
 return {'passed':True,'scope':'use of successfully registered resources; overall roundtrip remains failed','checks':checks,'ordinary_edit_resave':True,'partial_result_retained':True,'member_registered_but_follow_identity_missing':True,'unresolved':pending}

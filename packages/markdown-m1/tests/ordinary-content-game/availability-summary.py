import os,pathlib,json,html,re
root=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);report=[]
for n in range(6,11):
 p=root/str(n)
 if not (p/'plan.json').exists():continue
 row={'case':n,'plan':json.loads((p/'plan.json').read_text())}
 for name in ['author-execution','reconstruct-execution','verify-execution','worker','verification','queue-state']:
  if (p/(name+'.json')).exists():
   value=json.loads((p/(name+'.json')).read_text())
   row[name]={'created':bool(value.get('job')),'reason':value.get('reason')} if name=='queue-state' else value
 if (p/'source-status.json').exists():
  s=json.loads((p/'source-status.json').read_text());v=s['preservation'];review=v.get('reference_review',{});row['source']={'journal':s['journal'],'through':v.get('through'),'reference_review':{'state':review.get('state'),'reasons':{k:r for k,r in review.get('after',{}).items() if r}}}
 for name in ['author-failure','reconstruct-failure','verify-failure','source-flush-failure']:
  if (p/(name+'.json')).exists():row[name]=json.loads((p/(name+'.json')).read_text())
 for name in ['s3-records-summary','source-render-summary']:
  if (p/(name+'.json')).exists():row[name]=json.loads((p/(name+'.json')).read_text())
 fallback=root/'fallback'/str(n)/'verification.json'
 if fallback.exists():row['earlier_point_fallback']=json.loads(fallback.read_text())
 for who in ['source','destination']:
  f=p/(who+'-admin.html')
  if f.exists():
   markup=re.sub(r'<(script|style)\b[^>]*>.*?</\1>','',f.read_text(),flags=re.S|re.I)
   text=html.unescape(re.sub('<[^>]+>',' ',markup));row[who+'_notices']=[s.strip() for s in re.split(r'\s{2,}',text) if any(k in s for k in ['未完了','保留','incomplete','held','不足','再試行','やり直','unknown'])][-12:]
  f=p/(who+'-visible-pages.json')
  if f.exists():row[who+'_published_pages']=len(json.loads(f.read_text()))
 report.append(row)
print(json.dumps({'cases':report,'no_product_changes':True,'scope':'normal HTTP operations and returned HTML, not JavaScript browser testing'},ensure_ascii=False,indent=2))

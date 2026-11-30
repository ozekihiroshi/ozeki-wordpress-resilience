import os
import pathlib,json,re,html,os
r=pathlib.Path(os.environ['OWR_ATTACK_ROOT']);result={'run':os.environ.get('OWR_ATTACK_RUN'),'candidate':os.environ.get('OWR_ATTACK_LABEL','development worktree'),'rounds':[]}
for i in range(1,6):
 p=r/str(i)
 if not (p/'plan.json').exists():continue
 record={'round':i}
 for name in ['plan','setup','source-status','queue-state','worker','verification']:
  f=p/(name+'.json')
  if not f.exists():continue
  v=json.loads(f.read_text())
  if name=='source-status':
   record['source']={'journal':v['journal'],'confirmed_through':v['preservation'].get('through'),'review_state':v['preservation'].get('reference_review',{}).get('state'),'reasons':{k:x for k,x in v['preservation'].get('reference_review',{}).get('after',{}).items() if x}}
  elif name=='queue-state':record['queue']={'created':v['job'] is not None,'reason':v['reason']}
  else:record[name]=v
 f=p/'source-display.html'
 if f.exists():
  s=html.unescape(f.read_text());record['source_html_bytes']=f.stat().st_size
  if i==3:record['source_reference_link_rendered']=bool(re.search(r'href=[\"\']https://test-web.community-energy.jp/\?page_id=105#top',s));record['source_code_example_present']='[table id="999" /]' in s
  if i==4:record['source_bold_cell_rendered']='<strong>要確認</strong>' in s;record['source_hidden_row_absent']='未公開の試験値' not in s
 f=p/'source.json'
 if f.exists():
  v=json.loads(f.read_text());record['source_ids']={k:v[k] for k in ['page','child','doc','table','form'] if k in v}
  if (p/'result.json').exists():
   identities=json.loads((p/'result.json').read_text()).get('follow',{}).get('identities',{})
   record['destination_ids']={k:identities.get(('table:' if k=='table' else 'post:')+str(value)) for k,value in record['source_ids'].items()}
 for name in ['author-failure','reconstruct-failure','verify-failure']:
  f=p/(name+'.json')
  if f.exists():record[name]=json.loads(f.read_text())
 result['rounds'].append(record)
print(json.dumps(result,ensure_ascii=False,indent=2))

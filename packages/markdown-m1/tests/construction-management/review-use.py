"""Normal Markdown source/export and safe frontend, including a later edit."""
import importlib.util,json
def verify(run,wp,name,b):
 sp=importlib.util.spec_from_file_location('review_markdown',b/'product/tools/reconstruct-markdown.py');m=importlib.util.module_from_spec(sp);sp.loader.exec_module(m)
 c=m.NormalMarkdownClient(wp('third','option','get','home').strip(),'third-admin','isolated-only-123',True)
 raw=b'# Safe explanation\n\n<script>window.OWR_MARKER=1</script>\n\n<PLC> 001'
 doc=c.import_document(raw,'review-source.md')
 item={'title':'Review source','slug':'review-source','status':'publish','password':'','date':'2026-11-28 09:00:00','author_destination':c.me['id']}
 c.save(doc,raw,item)
 page=c.rest('pages',{'title':'Review embed','content':'[ozeki_markdown_document id="'+str(doc)+'"]','status':'publish'})['id']
 for suffix in [b'',b'\n\nOrdinary edit']:
  c.save(doc,raw+suffix,item)
  assert c.export(doc)[0]==raw+suffix
  for url in ['/?p='+str(doc),'/?page_id='+str(page)]:
   rendered=c.request(url)[0].decode()
   assert 'Safe explanation' in rendered
   assert '<script>window.OWR_MARKER' not in rendered and 'OWR_UNEXPECTED_EXECUTION' not in rendered
 # A registered arbitrary shortcode is different from raw HTML: the ordinary
 # plugin/WordPress display can execute it. Never claim it is safely replayable.
 unsafe=raw+b'\n\n[owr_execution_probe]'
 c.save(doc,unsafe,item)
 assert c.export(doc)[0]==unsafe
 direct=c.request('/?p='+str(doc))[0].decode()
 embedded=c.request('/?page_id='+str(page))[0].decode()
 evidence=json.loads(wp('third','eval','$j=OzekiResilience\\M1\\ConstructionOperations::read();$e=end($j["entries"]);echo wp_json_encode(["contract"=>$e["contract"],"issues"=>OzekiResilience\\M1\\ConstructionSafety::inspect(["tail"=>[$e]])]);'))
 assert evidence['contract']['coverage']=='incomplete' and evidence['issues']
 assert 'OWR_UNEXPECTED_EXECUTION' in direct or 'OWR_UNEXPECTED_EXECUTION' in embedded
 return {'markdown_source_export_exact':True,'raw_html_direct_and_embed_safe':True,'raw_html_resave_remains_safe':True,'arbitrary_shortcode_executes_in_normal_plugin':True,'arbitrary_shortcode_capture_incomplete':True,'arbitrary_shortcode_application_held':True,'scope':'HTML is escaped by Markdown; arbitrary shortcode display is not safe and must remain outside accepted reconstruction contracts'}

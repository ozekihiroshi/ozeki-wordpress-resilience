import ast,collections,hashlib,html,json,pathlib,re,subprocess,sys
root=pathlib.Path(sys.argv[1]).resolve() if len(sys.argv)>1 else pathlib.Path(__file__).resolve().parents[3]
base=root/'packages/markdown-m1';work=pathlib.Path(__file__).parent
out=root/'docs/review/stop-inventory-20261130';out.mkdir(exist_ok=True)
files=sorted(list((base/'src').glob('*.php'))+list((base/'tools').glob('*.php'))+list(base.glob('*.php'))+list((base/'tools').glob('*.py')))
php=[str(p) for p in files if p.suffix=='.php'];(work/'php-files.json').write_text(json.dumps(php))
extracted=json.loads(subprocess.check_output(['php',str(work/'extract-php.php'),str(work/'php-files.json')]))
rows=[r for r in extracted if r['kind']!='call']
calls=[dict(file=str(pathlib.Path(r['file']).relative_to(root)),line=r['line'],call=r['call'],function=r['function'],resolution='named/variable call; target and callback resolution require review') for r in extracted if r['kind']=='call']
for p in files:
 text=p.read_text();lines=text.splitlines()
 if p.suffix=='.py':
  tree=ast.parse(text);parents={c:n for n in ast.walk(tree) for c in ast.iter_child_nodes(n)}
  for n in ast.walk(tree):
   k={ast.Raise:'raise',ast.Return:'return',ast.Break:'break',ast.Continue:'continue',ast.Assert:'assert',ast.ExceptHandler:'catch'}.get(type(n))
   if isinstance(n,ast.Call):
    fn=ast.unparse(n.func);calls.append({'file':str(p.relative_to(root)),'line':n.lineno,'call':fn,'resolution':'static-name; receiver/runtime target requires caller review'})
    if fn in ('exit','quit','sys.exit','os._exit'):k='exit'
   if not k:continue
   owner=[];parent=n
   while parent in parents:
    parent=parents[parent]
    if isinstance(parent,(ast.FunctionDef,ast.AsyncFunctionDef,ast.ClassDef)):owner.insert(0,parent.name)
   rows.append({'file':str(p),'line':n.lineno,'function':'::'.join(owner) or '{file}','kind':k,'code':lines[n.lineno-1].strip()})
 for i,line in enumerate(lines,1):
  if re.search(r"(?:state|status|protect).*?(?:=|=>|:).*?['\"](?:held|failed|stopped|interrupted|not_started|paused|outcome_unknown)['\"]",line):rows.append({'file':str(p),'line':i,'function':'{state assignment; see enclosing source}','kind':'state','code':line.strip()})

def evaluate(r):
 name=pathlib.Path(r['file']).name;code=r['code'];kind=r['kind'];fn=r['function']
 if kind=='catch':return ('捕捉境界','停止そのものではない','例外を飲み込む/再送出/結果記録を呼出元と照合')
 if kind in ('return','break','continue'):
  if re.search(r'held|failed|stopped|incomplete|unknown|false|null|None|False',code,re.I):return ('判定・早期終了候補','戻り値を呼出元がどう扱うかに依存','失敗通知と全体停止を分離。false/nullだけで安全上必要とは評価しない')
  return ('制御移動','通常終了・対象外スキップも含む','return/break/continueだけでは障害停止ではない。条件と呼出元を参照')
 if kind=='exit' and 'ABSPATH' in code:return ('直接実行拒否','当該PHP要求','WordPress外からの直接実行を拒否。維持')
 if kind=='state':return ('状態記録','利用側の判定次第','状態が後続を拒否するか別途対応付け。記録だけなら停止ではない')
 if name in ('RecoveryWorkspace.php',) or name=='construction-worker.py' and ('workspace' in code.lower() or 'directory' in code.lower()):return ('安全境界','作業領域/実行器','非公開・所有権・二重実行・記録維持の必要性を評価。単なる環境不便とは区別')
 if re.search(r'Not authorized|Forbidden|permission|capabilit|privilege|credential|WP_CLI|operator differs',code,re.I):return ('認証・権限候補','要求/対象','無権限や権限移送は維持。操作能力不足は対象別通知。文言だけで全体停止を承認しない')
 if name in ('ConstructionJournal.php','ConstructionOperations.php','ConstructionTransfer.php','Store.php','Identifiers.php','AssetFormat.php'):
  return ('原本・履歴・保存基盤','呼出元次第：保存/素材/ジョブ','ハッシュ・同一性・順序・書込み結果の検査。個別素材と基幹索引を分け、全体停止の必要性を個別評価')
 if name.startswith('reconstruct-') and name!='reconstruct-kit.py':return ('通常登録/照合クライアント','統合実行器では対象単位。単独CLIは別','登録不能・不一致は通知して独立対象へ続行。単独CLIの外側捕捉を確認')
 if name=='reconstruct-kit.py':return ('統合実行器','unit境界又はrun全体','unit内は対象/依存対象。unit外は全体中断候補として要評価')
 if name in ('ConstructionPreparation.php','ConstructionPreflight.php','ConstructionJob.php','construction-job.php','construction-worker.py'):return ('開始/再開/結果受付','ジョブ/要求','安全準備・同一性・記録不能と、対象固有の不足を分離')
 if name.startswith('Construction') or name in ('construction-api.php','ReceiptInputs.php','FlamingoReconstruction.php','AcfReconstruction.php','MemberReconstruction.php','ContactFormReconstruction.php','TableReconstruction.php'):
  return ('契約・登録・計画','保存監視/計画/対象：複数呼出元','未対応や照合不一致を安全上の全体停止と同一視しない。捕捉経路を評価')
 return ('共通管理・従来経路','入口確認が必要','新方式でも管理画面/定期処理から到達する可能性がある。旧方式という理由だけで除外しない')

rows.sort(key=lambda r:(r['file'],r['line'],r['kind']))
for i,r in enumerate(rows,1):
 r['id']='S%04d'%i;r['file']=str(pathlib.Path(r['file']).relative_to(root));r['category'],r['possible_scope'],r['evaluation']=evaluate(r)
 r['evaluation_level']='分類規則による一次評価（個別の停止承認ではない）'
(out/'stops.json').write_text(json.dumps(rows,ensure_ascii=False,indent=2))
(out/'calls.json').write_text(json.dumps(calls,ensure_ascii=False,indent=2))
manifest=[{'file':str(p.relative_to(root)),'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'lines':len(p.read_text().splitlines())} for p in files]
(out/'sources.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2))
counts=collections.Counter(r['kind'] for r in rows);hard=[r for r in rows if r['kind'] in ('throw','raise','wp_die','exit','assert','trigger_error')]
summary={'files':len(files),'entries':len(rows),'hard_candidates':len(hard),'kinds':dict(counts),'call_sites':len(calls),'classification':'conservative superset, not a proven complete dynamic call graph'}
(out/'summary.json').write_text(json.dumps(summary,ensure_ascii=False,indent=2));print(json.dumps(summary))
header='<!doctype html><meta charset="utf-8"><title>停止条件一覧</title><style>body{font:14px sans-serif}td,th{border:1px solid #bbb;padding:7px;vertical-align:top}table{border-collapse:collapse}code{white-space:pre-wrap;overflow-wrap:anywhere}input{width:95%;padding:10px;position:sticky;top:0;background:#fff}</style><h1>停止・終了・捕捉の全抽出候補</h1><p>自作パッケージの上位集合。一次分類は停止の正当性を承認するものではありません。通常returnや旧経路も除外せず収録。外部WordPress/プラグイン/vendorの内部は含みません。</p><input id="q" placeholder="ファイル・関数・条件・分類で絞り込み"><table><thead><tr><th>ID / 場所</th><th>条件を含むソース行</th><th>分類・評価</th></tr></thead><tbody>'
body=[]
for r in rows:
 body.append('<tr><td>'+html.escape(r['id']+' '+r['kind']+'\n'+r['file']+':'+str(r['line'])+'\n'+r['function'])+'</td><td><code>'+html.escape(r['code'])+'</code></td><td>'+html.escape(r['category']+' / '+r['possible_scope']+' / '+r['evaluation'])+'</td></tr>')
(out/'index.html').write_text(header+''.join(body)+'</tbody></table><script>q.oninput=()=>document.querySelectorAll("tbody tr").forEach(r=>r.hidden=!r.textContent.toLowerCase().includes(q.value.toLowerCase()))</script>')

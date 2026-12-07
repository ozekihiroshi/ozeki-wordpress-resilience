"""Review evidence inventory, not a PHP taint analyzer or a security certification.

Default strict mode exits 2 for known unanswered reviews, 1 for inventory/rule
errors, 0 only when both are empty. --inventory-only gates changes in CI but
does NOT approve known unanswered reviews. Uses PHP's lexer; never runs target PHP.
"""
from pathlib import Path
import argparse, hashlib, json, subprocess, sys

ROOT = Path(__file__).resolve().parents[2]
SCANNER = Path(__file__).with_name('scan-php.php')
RULES = {'R1','R2','R3','R4','R5','R6','R7','R8'}

def file_digest(path):
    return hashlib.sha256(path.read_bytes().replace(b'\r\n',b'\n')).hexdigest()

def inventory(root, php='php'):
    # Fixed product scope: a manifest must not be able to silently exclude a file.
    package = root / 'packages/markdown-m1'
    paths = sorted((package/'src').rglob('*.php')) + [package/'ozeki-wordpress-resilience.php']
    if not paths or any(not p.is_file() for p in paths):
        raise ValueError('Product PHP scope missing')
    raw = subprocess.run([php, str(SCANNER)], input=json.dumps([str(p) for p in paths]),
                         text=True, capture_output=True, check=True, timeout=60)
    data = json.loads(raw.stdout)
    return {Path(p).relative_to(root).as_posix(): v for p, v in data.items()}

def evaluate(root, data, manifest):
    errors, reviews = [], []
    actual = {f'{p}::{name}': dict(u, file=p) for p, v in data.items() for name, u in v['units'].items()}
    entries = manifest.get('units', [])
    registered = {}
    if manifest.get('schema') != 1:
        errors.append({'rule':'manifest-schema', 'detail':'Expected schema 1'})
    for entry in entries:
        key = entry.get('unit', '')
        if key in registered: errors.append({'rule':'duplicate-contract', 'unit':key})
        registered[key] = entry
    for key, unit in actual.items():
        for pattern in unit.get('patterns',[]):
            errors.append({'rule':pattern,'unit':key,'line':unit['line'],'detail':'Known review regression pattern; examine context, do not normalize originals to silence it'})
        if unit['events'] and key not in registered:
            errors.append({'rule':'unregistered-boundary', 'unit':key, 'line':unit['line'], 'events':unit['events']})
        for event in unit['events']:
            if event['kind']=='suppression' and ('--' not in event['text'] or not event['text'].split('--',1)[1].strip()):
                errors.append({'rule':'suppression-without-reason', 'unit':key, 'line':event['line']})
    for key, entry in registered.items():
        unit = actual.get(key)
        if unit is None:
            errors.append({'rule':'missing-boundary', 'unit':key}); continue
        if entry.get('sha256') != unit['sha256']:
            errors.append({'rule':'review-stale', 'unit':key, 'line':unit['line'], 'detail':'Executable tokens or suppression changed; review again'})
        if entry.get('status') not in ['reviewed', 'review-required']:
            errors.append({'rule':'invalid-review-state', 'unit':key})
        if not entry.get('purpose') or not entry.get('criteria'):
            errors.append({'rule':'missing-contract', 'unit':key})
        if set(entry.get('criteria',[]))-RULES:
            errors.append({'rule':'unknown-criterion','unit':key})
        if entry.get('status')=='reviewed':
            if not entry.get('tests') or not entry.get('evidence'):
                errors.append({'rule':'missing-evidence', 'unit':key})
        else:
            reviews.append({'rule':'review-required','unit':key,'line':unit['line'], 'questions':entry.get('questions',[])})
            if not entry.get('questions'): errors.append({'rule':'missing-review-question','unit':key})
        for test in entry.get('tests',[]):
            p=(root/test).resolve()
            if not p.is_relative_to(root.resolve()) or not p.is_file():
                errors.append({'rule':'missing-test','unit':key,'path':test})
            elif manifest.get('test_sha256',{}).get(test)!=file_digest(p):
                errors.append({'rule':'test-evidence-stale','unit':key,'path':test})
        for evidence in entry.get('evidence',[]):
            target=actual.get(evidence.get('unit'))
            if target is None or target['sha256']!=evidence.get('sha256'):
                errors.append({'rule':'evidence-stale','unit':key,'evidence':evidence.get('unit')})
    for path, expected in manifest.get('supporting_files',{}).items():
        p=(root/path).resolve()
        if not p.is_relative_to(root.resolve()) or not p.is_file() or file_digest(p)!=expected:
            errors.append({'rule':'supporting-contract-stale','path':path})
    # A newly allowed field must be classified, even if an old unit fingerprint was refreshed.
    field_path='packages/markdown-m1/src/ConstructionInput.php'
    for constant in ['POST','USER','FIELD']:
        expected=data.get(field_path,{}).get('constants',{}).get(constant)
        groups=manifest.get('fields',{}).get(constant,[])
        names=[name for group in groups for name in group.get('names',[])]
        if expected is None or sorted(expected)!=sorted(names) or len(set(names))!=len(names):
            errors.append({'rule':'unclassified-field','constant':constant,'expected':expected,'classified':names})
        for group in groups:
            if group.get('kind') not in ['control','original','structured'] or not group.get('contract'):
                errors.append({'rule':'invalid-field-contract','constant':constant})
            if group.get('status')=='review-required':
                reviews.append({'rule':'field-review-required','constant':constant,'fields':group['names'],'questions':[group['contract']]})
            elif group.get('status')!='reviewed': errors.append({'rule':'invalid-field-state','constant':constant})
    return {'scope':'installable PHP entry + src; NOT worker Python/PHP, vendor, or all owner-plugin behavior',
            'files':len(data), 'registered_units':len(registered), 'errors':errors, 'reviews':reviews,
            'inventory_ok':not errors,'release_review_complete':not errors and not reviews,
            'notice':'Reviewed means recorded human assessment, not absence-of-vulnerabilities proof. Evidence tests are linked, not executed by this scanner.'}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--root',type=Path,default=ROOT)
    parser.add_argument('--manifest',type=Path)
    parser.add_argument('--php',default='php')
    parser.add_argument('--inventory-only',action='store_true',help='CI inventory gate; known review-required items remain explicitly unapproved')
    parser.add_argument('--discover',action='store_true',help='Print lexer inventory only; never writes or approves contracts')
    parser.add_argument('--output',type=Path)
    parser.add_argument('--summary',type=Path,help='Append explicit inventory/review status to a Markdown CI summary')
    args=parser.parse_args()
    try:
        data=inventory(args.root,args.php)
        if args.discover: print(json.dumps(data,ensure_ascii=False,indent=2)); return 0
        manifest=json.loads((args.manifest or args.root/'docs/review/input-boundary-contracts.json').read_text(encoding='utf-8'))
        report=evaluate(args.root,data,manifest)
        if args.summary:
            with args.summary.open('a',encoding='utf-8') as stream:
                stream.write('\n## Review-boundary inventory — not release approval\n\n')
                stream.write(f"Inventory errors: **{len(report['errors'])}**. Unanswered review items: **{len(report['reviews'])}**.\n\n")
                stream.write('Release review complete: **'+str(report['release_review_complete'])+'**. Known unanswered items are not approved by a green inventory job. Full JSON is in this step log.\n\n')
                stream.write('| State | Location |\n| --- | --- |\n')
                for issue in report['errors']+report['reviews']:
                    stream.write('| '+issue['rule']+' | `'+str(issue.get('unit',issue.get('constant',issue.get('path','manifest'))))+'` |\n')
        if args.output:
            args.output.parent.mkdir(parents=True,exist_ok=True)
            args.output.write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
        if args.output:
            print(json.dumps({k:v for k,v in report.items() if k not in ['errors','reviews']},ensure_ascii=False))
            print(f"Inventory errors: {len(report['errors'])}; unanswered reviews: {len(report['reviews'])}. Full report: {args.output}")
            for issue in report['errors']: print(json.dumps(issue,ensure_ascii=False))
        else: print(json.dumps(report,ensure_ascii=False,indent=2))
        return 1 if report['errors'] else (2 if report['reviews'] and not args.inventory_only else 0)
    except (OSError,ValueError,subprocess.SubprocessError) as exc:
        print('Boundary checker failed (not a pass): '+str(exc),file=sys.stderr); return 1

if __name__=='__main__':sys.exit(main())

"""Build the current Ozeki Resilience product for WordPress.org."""
from pathlib import Path
import hashlib,json,sys,zipfile
# One output argument is the release path. The two-argument form only
# packages a prepared vendor tree (also used by the shipping fixture).
if len(sys.argv) == 2:
 import subprocess
 sys.exit(subprocess.call([sys.executable, str(Path(__file__).with_name('build-distribution.py')), sys.argv[1]]))
if len(sys.argv) != 3:
 sys.exit('Usage: python3 tools/build.py [prepared-vendor] output.zip')
root=Path(__file__).resolve().parents[1];vendor=Path(sys.argv[1]).resolve();output=Path(sys.argv[2]).resolve()
assert (vendor/'autoload.php').is_file()
assert not output.exists(), 'Use a new output filename; preserve earlier evidence'
files=[root/x for x in ['ozeki-wordpress-resilience.php','README.md','readme.txt','LICENSE','composer.json','composer.lock']]
# PHP and its JSON contracts are one runtime unit. Do not name individual
# policies here: adding a contract must not silently omit it from the ZIP.
files+=sorted(p for p in (root/'src').rglob('*') if p.is_file() and p.suffix in ['.php','.json'])
# Only maintained user instructions belong in the installable package.
USER_DOCS = ['user-guide','construction-operation-guide','aws-setup','terms-of-use']
USER_DOCS = [name+suffix+'.md' for name in USER_DOCS for suffix in ['', '-ja']]
USER_DOCS += ['README.md','install-update.md','save-resume.md','community-upgrade.md','preservation-and-normal-registration.md']
files += [root/'docs'/name for name in USER_DOCS]
files += sorted((root/'docs'/'aws-examples').glob('*.json'))
def runtime_vendor(file):
 rel=file.relative_to(vendor)
 if any(part in ['bin','tests','test','.github','docs'] for part in rel.parts):return False
 if ('LICENSE' in file.name.upper() or file.name.upper().startswith(('COPYING','NOTICE'))):return True
 return file.suffix in ['.php','.json'] and file.name not in ['composer.json']

output.parent.mkdir(parents=True,exist_ok=True)
def add(z,file,name):
 info=zipfile.ZipInfo(name,(2026,1,1,0,0,0));info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o100644<<16
 z.writestr(info,file.read_bytes())
with zipfile.ZipFile(output,'x',zipfile.ZIP_DEFLATED) as z:
 for file in sorted(files):add(z,file,'ozeki-resilience/'+file.relative_to(root).as_posix())
 for file in sorted(vendor.rglob('*')):
  if file.is_file() and runtime_vendor(file):add(z,file,'ozeki-resilience/vendor/'+file.relative_to(vendor).as_posix())
with zipfile.ZipFile(output) as z:
 assert all('/tests/'not in p and '/lab/'not in p and '/tools/'not in p.replace('/vendor/','/vendor-ignore/') for p in z.namelist() if '/vendor/'not in p)
manifest={'zip':output.name,'sha256':hashlib.sha256(output.read_bytes()).hexdigest(),'bytes':output.stat().st_size,'product_files':{str(f.relative_to(root)):hashlib.sha256(f.read_bytes()).hexdigest() for f in files}}
output.with_suffix('.manifest.json').write_text(json.dumps(manifest,indent=2));print(json.dumps(manifest))

"""Fast regression guard; static checks are not proof of runtime safety."""
import ast, importlib.util, pathlib, re, unittest, tempfile, subprocess, sys, zipfile
ROOT=pathlib.Path(__file__).resolve().parents[1]
class Shipping(unittest.TestCase):
    def test_worker_no_shell_or_installer(self):
        for p in ROOT.joinpath('tools').glob('reconstruct-*.py'):
            ast.parse(p.read_text(encoding='utf-8-sig'))
            self.assertNotRegex(p.read_text(encoding='utf-8-sig'),r'(?i)(?:shell\s*=\s*True|\b(?:activate_plugin|wpmem_install_settings)\s*\()')
        text=ROOT.joinpath('tools/construction-worker.py').read_text();ast.parse(text)
        self.assertNotIn('shell=True',text);self.assertNotIn('os.system(',text)
        self.assertIn("'eval-file'",text)
    def test_admin_capability_and_nonce(self):
        text=ROOT.joinpath('src/ConstructionAdmin.php').read_text()
        self.assertIn("current_user_can('manage_options')",text)
        self.assertIn("check_admin_referer('ozeki_resilience_construction')",text)
        self.assertNotRegex(text,r'\b(?:shell_exec|exec|system|passthru|eval)\s*\(')
    def test_normal_table_validation_never_mutates_input(self):
        p=ROOT/'tools/reconstruct-tablepress.py';s=importlib.util.spec_from_file_location('shipping_table',p);m=importlib.util.module_from_spec(s);s.loader.exec_module(m)
        table={'name':'Values','description':'Numbers','data':[['001','42',r'C:\a\b']],'options':{},'visibility':{'rows':[1],'columns':[1,1,1]}}
        import copy
        before=copy.deepcopy(table);self.assertEqual(m.import_input(table),before);self.assertEqual(table,before)
        unsafe=copy.deepcopy(table);unsafe['options']['datatables_custom_commands']='alert(1)'
        with self.assertRaises(ValueError):m.import_input(unsafe)
        self.assertEqual(unsafe['options']['datatables_custom_commands'],'alert(1)')
    def test_shared_policy_is_packaged(self):
        import json
        p=json.loads(ROOT.joinpath('src/construction-policy.json').read_text())
        self.assertEqual(p['schema'],'owr-construction-policy-1')
        self.assertTrue(all('comparison' in v and 'output_type' in v and 'completion' in v for v in p['endpoints'].values()))
        with tempfile.TemporaryDirectory() as directory:
            base=pathlib.Path(directory);vendor=base/'vendor';vendor.mkdir();(vendor/'autoload.php').write_text('<?php\n')
            archive=base/'candidate.zip'
            subprocess.run([sys.executable,str(ROOT/'tools/build.py'),str(vendor),str(archive)],check=True,capture_output=True)
            with zipfile.ZipFile(archive) as z:
                runtime={p.relative_to(ROOT).as_posix():p.read_bytes() for p in (ROOT/'src').rglob('*') if p.is_file() and p.suffix in ['.php','.json']}
                for name,raw in runtime.items():self.assertEqual(z.read('ozeki-resilience/'+name),raw,name)
                z.extractall(base/'installed')
            # Run the actual contract from the packaged tree, not repository src.
            code="define('ABSPATH',__DIR__); require $argv[1]; if(OzekiResilience\\M1\\ConstructionCf7Settings::issues('skip_mail: on','[text your-name]')!==[])exit(1);"
            subprocess.run(['php','-r',code,str(base/'installed/ozeki-resilience/src/ConstructionCf7Settings.php')],check=True,capture_output=True)
    def test_existing_review_guards_remain_in_ci(self):
        text=ROOT.joinpath('tests/current-contracts.json').read_text()
        for name in ['no-software-install.php','single-path-boundary.php','test_worker_workspace.py','recording-state.php','construction-input-boundary.php','construction-recording-boundary.php','construction-readback.py']:
            self.assertIn(name,text)
if __name__=='__main__':unittest.main()

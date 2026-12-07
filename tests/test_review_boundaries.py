"""Small executable examples of review regressions; no WordPress, Docker or S3."""
import copy, importlib.util, json, pathlib, subprocess, tempfile, unittest

ROOT=pathlib.Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location('boundary_check',ROOT/'tools/review-boundaries/check.py')
check=importlib.util.module_from_spec(spec);spec.loader.exec_module(check)

class ReviewBoundaries(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.addCleanup(self.tmp.cleanup)
        self.root=pathlib.Path(self.tmp.name);self.src=self.root/'packages/markdown-m1/src';self.src.mkdir(parents=True)
        self.write('ConstructionInput.php',"<?php class Input {const POST=[];const USER=[];const FIELD=[];}")
        (self.src.parent/'ozeki-wordpress-resilience.php').write_text('<?php',encoding='utf-8')
        (self.root/'proof.php').write_text('<?php // fixture evidence',encoding='utf-8')
    def write(self,name,text):
        (self.src/name).write_text(text,encoding='utf-8',newline='')
    def scan(self):return check.inventory(self.root)
    def manifest(self,data):
        entries=[]
        for path,file in data.items():
            for method,u in file['units'].items():
                if u['events']:
                    key=path+'::'+method
                    entries.append({'unit':key,'sha256':u['sha256'],'status':'reviewed','purpose':'test fixture',
                        'criteria':['R1'],'tests':['proof.php'],'evidence':[{'unit':key,'sha256':u['sha256']}]})
        return {'schema':1,'units':entries,'fields':{'POST':[],'USER':[],'FIELD':[]},'test_sha256':{'proof.php':check.file_digest(self.root/'proof.php')}}
    def rules(self,data,manifest):return {e['rule'] for e in check.evaluate(self.root,data,manifest)['errors']}
    def test_comments_and_strings_are_not_request_reads(self):
        self.write('A.php',"<?php // $_POST\n$x='$_POST'; /* wp_verify_nonce($_POST[\"n\"]) */")
        data=self.scan();self.assertFalse(data['packages/markdown-m1/src/A.php']['units']['@file']['events'])
    def test_old_raw_nonce_is_detected_even_if_registered(self):
        self.write('A.php',"<?php function f(){wp_verify_nonce(wp_unslash($_POST['nonce']),'save');}")
        d=self.scan();self.assertIn('raw-nonce',self.rules(d,self.manifest(d)))
    def test_old_whole_request_unslash_is_detected(self):
        self.write('A.php',"<?php function f(){$p=wp_unslash(\n $_POST\n);}")
        d=self.scan();self.assertIn('whole-request-unslash',self.rules(d,self.manifest(d)))
    def test_do_not_fix_originals_by_text_normalization(self):
        self.write('A.php',"<?php function f(){$v=sanitize_text_field(wp_unslash($_POST['ozmd_source']));}")
        d=self.scan();self.assertIn('original-text-normalized',self.rules(d,self.manifest(d)))
    def test_standard_nonce_and_original_selection_are_allowed(self):
        self.write('A.php',"<?php function f(){wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])),'save'); $body=Input::admin($_POST);}")
        d=self.scan();self.assertEqual(self.rules(d,self.manifest(d)),set())
    def test_structured_data_is_not_html(self):
        self.write('A.php',"<?php function f(){return wp_kses_post($_POST['acf']);}")
        d=self.scan();self.assertIn('structured-data-html-filter',self.rules(d,self.manifest(d)))
    def test_new_rest_source_is_unregistered(self):
        old=self.scan();m=self.manifest(old)
        self.write('A.php',"<?php function f($request){return $request->get_json_params();}")
        self.assertIn('unregistered-boundary',self.rules(self.scan(),m))
    def test_input_stream_is_found(self):
        self.write('A.php',"<?php function f(){return file_get_contents('php://input');}")
        self.assertIn('unregistered-boundary',self.rules(self.scan(),{'schema':1,'units':[],'fields':{}}))
    def test_fully_qualified_input_api_is_found(self):
        self.write('A.php',"<?php function f(){return \\filter_input(INPUT_GET,'x');}")
        d=self.scan();self.assertTrue(d['packages/markdown-m1/src/A.php']['units']['f']['events'])
    def test_known_review_is_not_release_pass(self):
        self.write('A.php',"<?php $x=$_GET['x'];")
        d=self.scan();m=self.manifest(d);m['units'][0].update(status='review-required',questions=['Who validates x?'])
        r=check.evaluate(self.root,d,m);self.assertTrue(r['inventory_ok']);self.assertFalse(r['release_review_complete'])
    def test_removed_validation_invalidates_evidence(self):
        self.write('A.php',"<?php function f(){return sanitize_key($_GET['x']);}")
        d=self.scan();m=self.manifest(d)
        self.write('A.php',"<?php function f(){return $_GET['x'];}")
        self.assertTrue({'review-stale','evidence-stale'}<=self.rules(self.scan(),m))
    def test_new_allowlisted_field_requires_classification(self):
        self.write('ConstructionInput.php',"<?php class Input {const POST=['role'];const USER=[];const FIELD=[];}")
        d=self.scan();self.assertIn('unclassified-field',self.rules(d,self.manifest(d)))
    def test_suppression_requires_reason(self):
        self.write('A.php',"<?php // phpcs:ignore WordPress.Security.Input\n$x=$_GET['x'];")
        d=self.scan();self.assertIn('suppression-without-reason',self.rules(d,self.manifest(d)))
    def test_stale_suppression_needs_rereview(self):
        self.write('A.php',"<?php function f(){// phpcs:ignore Example -- inspect input\n$x=$_GET['x'];}")
        d=self.scan();m=self.manifest(d)
        self.write('A.php',"<?php function f(){// phpcs:ignore Example -- inspect input\n$x=Control::read('x');}")
        self.assertIn('review-stale',self.rules(self.scan(),m))
    def test_missing_test_is_not_evidence(self):
        self.write('A.php',"<?php echo 'fixed';")
        d=self.scan();m=self.manifest(d);m['units'][0]['tests']=['missing.php']
        self.assertIn('missing-test',self.rules(d,m))
    def test_changed_test_invalidates_evidence(self):
        self.write('A.php',"<?php echo 'fixed';")
        d=self.scan();m=self.manifest(d);(self.root/'proof.php').write_text('<?php // removed assertions')
        self.assertIn('test-evidence-stale',self.rules(d,m))
    def test_new_echo_and_upload_source_are_detected(self):
        self.write('A.php',"<?php function f(){echo $_FILES['a']['name'];}")
        d=self.scan();events=d['packages/markdown-m1/src/A.php']['units']['f']['events']
        self.assertEqual({e['kind'] for e in events},{'output','request'})
    def test_crlf_does_not_invalidate_review(self):
        self.write('A.php',"<?php\nfunction f(){\nreturn $_GET['x'];\n}\n")
        d=self.scan();m=self.manifest(d)
        self.write('A.php',"<?php\r\nfunction f(){\r\nreturn $_GET['x'];\r\n}\r\n")
        self.assertEqual(self.rules(self.scan(),m),set())
    def test_invalid_php_is_checker_failure_not_pass(self):
        self.write('A.php','<?php function {')
        with self.assertRaises(subprocess.CalledProcessError):self.scan()
    def test_supporting_policy_change_is_not_silently_accepted(self):
        d=self.scan();m=self.manifest(d);p=self.root/'policy.json';p.write_text('{}')
        m['supporting_files']={'policy.json':check.file_digest(p)};p.write_text('{"new":true}')
        self.assertIn('supporting-contract-stale',self.rules(d,m))
    def test_cli_distinguishes_inventory_from_release_review(self):
        self.write('A.php',"<?php $x=$_GET['x'];")
        d=self.scan();m=self.manifest(d);m['units'][0].update(status='review-required',questions=['Input context?'])
        p=self.root/'contract.json';p.write_text(json.dumps(m))
        command=['python3',str(ROOT/'tools/review-boundaries/check.py'),'--root',str(self.root),'--manifest',str(p)]
        strict=subprocess.run(command,capture_output=True,text=True)
        inventory=subprocess.run(command+['--inventory-only'],capture_output=True,text=True)
        self.assertEqual(strict.returncode,2);self.assertEqual(inventory.returncode,0)
        self.assertFalse(json.loads(inventory.stdout)['release_review_complete'])

if __name__=='__main__':unittest.main()

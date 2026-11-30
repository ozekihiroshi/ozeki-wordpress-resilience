import importlib.util
import os
from pathlib import Path
import tempfile
import unittest

spec=importlib.util.spec_from_file_location('worker',Path(__file__).parents[1]/'tools/construction-worker.py')
worker=importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)

class WorkspaceTest(unittest.TestCase):
    def test_public_sibling_and_private_root(self):
        with tempfile.TemporaryDirectory() as base:
            base=Path(base)
            public=base/'public';public.mkdir()
            wordpress=public/'wordpress';wordpress.mkdir()
            sibling=public/'work';sibling.mkdir(mode=0o700)
            with self.assertRaises(RuntimeError):
                worker.create_workspace(sibling,wordpress,[public])
            self.assertEqual(list(sibling.iterdir()),[])
            private=base/'private';private.mkdir(mode=0o700)
            work=worker.create_workspace(private,wordpress,[public])
            self.assertEqual((work/'.htaccess').read_text(),'Require all denied\n')
            self.assertEqual(work.stat().st_mode & 0o777,0o700)
            with self.assertRaises(FileNotFoundError):
                worker.create_workspace(base/'missing',wordpress)
            if os.name=='posix':
                private.chmod(0o755)
                with self.assertRaises(RuntimeError):
                    worker.create_workspace(private,wordpress)

if __name__=='__main__':
    unittest.main()

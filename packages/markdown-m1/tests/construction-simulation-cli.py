"""CLI rejection before Docker or artifact access; no production resources."""
import subprocess,sys,tempfile,unittest
from pathlib import Path
RUNNER=Path(__file__).parent/'construction-management/run-plugins.py'
class Cli(unittest.TestCase):
 def test_invalid_case_selection_does_not_create_workspace(self):
  with tempfile.TemporaryDirectory() as parent:
   for cases in ['review','main,typo','main,main','']:
    work=Path(parent)/'never-created'
    r=subprocess.run([sys.executable,str(RUNNER),'--config','absent.json','--work-dir',str(work),'--cases',cases],capture_output=True,text=True)
    self.assertEqual(r.returncode,2)
    self.assertIn('Select main',r.stderr)
    self.assertFalse(work.exists())
 def test_existing_directory_is_not_reused(self):
  with tempfile.TemporaryDirectory() as parent:
   root=Path(parent); cfg=root/'config.json';cfg.write_text('{}')
   sentinel=root/'keep';sentinel.write_text('unchanged')
   r=subprocess.run([sys.executable,str(RUNNER),'--config',str(cfg),'--work-dir',parent],capture_output=True,text=True)
   self.assertEqual(r.returncode,2)
   self.assertIn('must be new',r.stderr)
   self.assertEqual(sentinel.read_text(),'unchanged')
if __name__=='__main__':unittest.main()

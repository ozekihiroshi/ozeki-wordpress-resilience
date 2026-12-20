"""Build a WordPress distribution from locked dependencies in a private stage."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]


def build(output, full_sdk=False):
    output = output.resolve()
    if output.exists() or output.with_suffix('.manifest.json').exists():
        raise FileExistsError(output)
    with tempfile.TemporaryDirectory(prefix='resilience-dist-') as tmp:
        stage = Path(tmp)
        manifest = stage / 'composer.json'
        shutil.copyfile(ROOT / 'composer.json', manifest)
        shutil.copyfile(ROOT / 'composer.lock', stage / 'composer.lock')

        def run(*args):
            subprocess.run(args, cwd=stage, check=True)

        run('composer', 'install', '--no-dev', '--no-interaction', '--no-plugins',
            '--prefer-dist', '--no-progress', '--no-scripts')
        if not full_sdk:
            config = json.loads(manifest.read_text())
            # Only the disposable build sees the SDK's destructive cleanup hook.
            config.setdefault('extra', {})['aws/aws-sdk-php'] = ['S3']
            config['scripts'] = {'package-s3': [
                r'Aws\Script\Composer\Composer::removeUnusedServices'
            ]}
            manifest.write_text(json.dumps(config))
            run('composer', 'run-script', '--no-dev', '--no-plugins', 'package-s3')
            run('composer', 'dump-autoload', '--no-dev', '--no-plugins', '--no-scripts')
        run(sys.executable, str(ROOT / 'tools' / 'build.py'), str(stage / 'vendor'), str(output))
        if not full_sdk:
            # Exercise exactly the files allowed through the packaging filter.
            with zipfile.ZipFile(output) as archive:
                archive.extractall(stage / 'check')
            subprocess.run(['php', str(ROOT / 'tests' / 'distribution-sdk.php')],
                           cwd=stage / 'check' / 'ozeki-resilience', check=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('zip', type=Path)
    parser.add_argument('--full-sdk', action='store_true', help='Unpruned comparison build')
    args = parser.parse_args()
    build(args.zip, args.full_sdk)

#!/usr/bin/env python3
"""Independent operational stress & misuse simulation runner (isolated Docker only)."""
from pathlib import Path
import argparse
import hashlib
import importlib.util
import json
import re
import shutil
import subprocess
import threading
import time
import traceback
import uuid

ALL_CASES = [
    'p1_concurrency',
    'p2_alternate_paths',
    'p3_journal_scaling',
    'p4_fault_and_misuse',
]


def digest_file(path: Path) -> str:
    h = hashlib.sha256()
    with path.open('rb') as f:
        for chunk in iter(lambda: f.read(1024 * 1024), b''):
            h.update(chunk)
    return h.hexdigest()


class IsolatedLab:
    def __init__(self, cfg: dict, work_dir: Path, product_dir: Path, run_name: str):
        self.cfg = cfg
        self.b = work_dir
        self.product_dir = product_dir
        self.name = run_name
        self.label = 'ozeki.isolation=' + run_name
        self.D = list(cfg['docker'])
        self.created = {'containers': [], 'volumes': [], 'networks': []}
        self.owned = False
        self.url = ''
        self.site_container = run_name + '-source'
        self.db_container = run_name + '-db'
        self.admin_user = 'stress-admin'
        self.admin_pass = 'isolated-only-123'
        self._load_client_modules()

    def _load_client_modules(self) -> None:
        self.mods = {}
        for key in ['markdown', 'tablepress', 'contact-form', 'members', 'acf']:
            spec = importlib.util.spec_from_file_location(
                'stress_' + key,
                self.b / 'product' / 'tools' / f'reconstruct-{key}.py',
            )
            mod = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(mod)
            self.mods[key] = mod

    def docker(self, *args, raw=None, timeout=180) -> bytes:
        proc = subprocess.run(self.D + list(args), input=raw, capture_output=True, timeout=timeout)
        if proc.returncode:
            raise RuntimeError(
                f"docker {' '.join(args[:4])} failed ({proc.returncode}): "
                + proc.stderr.decode(errors='replace')[-2000:]
            )
        if args[0] == 'run' and '--name' in args:
            self.created['containers'].append(args[args.index('--name') + 1])
        elif args[:2] == ('volume', 'create'):
            self.created['volumes'].append(args[-1])
        elif args[:2] == ('network', 'create'):
            self.created['networks'].append(args[-1])
        return proc.stdout

    def wp(self, *args, timeout=120) -> str:
        return self.docker(
            'exec', self.site_container, 'php', '/tmp/wp.phar', '--allow-root', *args,
            timeout=timeout,
        ).decode(errors='replace')

    def exec_sh(self, script: str, timeout=120) -> str:
        return self.docker(
            'exec', self.site_container, 'sh', '-c', script,
            timeout=timeout,
        ).decode(errors='replace')

    def start(self) -> dict:
        cgroup = self.cfg.get('cgroup_parent', 'owrsim.slice')
        db_mem = self.cfg.get('db_memory', '192m')
        web_mem = self.cfg.get('web_memory', '256m')
        workers = int(self.cfg.get('max_request_workers', 6))

        mpm = self.b / 'mpm.conf'
        mpm.write_text(
            f'StartServers 2\nMinSpareServers 1\nMaxSpareServers 4\n'
            f'ServerLimit {workers}\nMaxRequestWorkers {workers}\nMaxConnectionsPerChild 100\n'
        )

        self.docker('network', 'create', '--internal', '--label', self.label, self.name)
        self.owned = True
        self.docker('volume', 'create', '--label', self.label, self.name + '-dbdata')
        self.docker(
            'run', '-d',
            '--name', self.db_container,
            '--network', self.name,
            '--label', self.label,
            '--cgroup-parent', cgroup,
            '--memory', db_mem,
            '--memory-swap', db_mem,
            '-v', self.name + '-dbdata:/var/lib/mysql',
            '-e', 'MARIADB_ROOT_PASSWORD=fixture',
            '-e', 'MARIADB_DATABASE=fixture',
            '-e', 'MARIADB_USER=fixture',
            '-e', 'MARIADB_PASSWORD=fixture',
            self.cfg.get('db_image', 'mariadb:10.11'),
            '--innodb-buffer-pool-size=32M',
            '--performance-schema=OFF',
            '--max-connections=24',
        )
        for _ in range(60):
            try:
                self.docker('exec', self.db_container, 'healthcheck.sh', '--connect', '--innodb_initialized')
                break
            except RuntimeError:
                time.sleep(1)
        else:
            raise RuntimeError('MariaDB failed to initialize')

        self.docker('volume', 'create', '--label', self.label, self.site_container)
        self.docker(
            'run', '-d',
            '--name', self.site_container,
            '--network', self.name,
            '--label', self.label,
            '--cgroup-parent', cgroup,
            '--memory', web_mem,
            '--memory-swap', web_mem,
            '-v', f'{mpm}:/etc/apache2/conf-enabled/zz-simulation.conf:ro',
            '-v', f'{self.site_container}:/var/www/html',
            '-v', f'{self.b}:{self.b}',
            '-e', f'WORDPRESS_DB_HOST={self.db_container}',
            '-e', 'WORDPRESS_DB_NAME=fixture',
            '-e', 'WORDPRESS_DB_USER=fixture',
            '-e', 'WORDPRESS_DB_PASSWORD=fixture',
            '-e', 'WORDPRESS_TABLE_PREFIX=stress_',
            '-e', "WORDPRESS_CONFIG_EXTRA=define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);define('WP_DEBUG',true);define('WP_DEBUG_LOG',true);define('WP_DEBUG_DISPLAY',false);",
            self.cfg.get('web_image', 'wordpress:php8.3-apache'),
        )
        for _ in range(60):
            try:
                self.docker('exec', self.site_container, 'test', '-f', '/var/www/html/wp-config.php')
                break
            except RuntimeError:
                time.sleep(1)
        else:
            raise RuntimeError('WordPress container failed to write wp-config.php')

        self.exec_sh('echo "memory_limit=192M\nmax_execution_time=60\nupload_max_filesize=16M\npost_max_size=16M" > /usr/local/etc/php/conf.d/zz-stress.ini')
        self.docker('exec', self.site_container, 'apache2ctl', '-k', 'graceful')

        # Deploy pinned WordPress core archive or directory.
        if 'wordpress_archive' in self.cfg:
            archive = Path(self.cfg['wordpress_archive'])
            self.docker('cp', str(archive), f'{self.site_container}:/tmp/wordpress.tar.gz')
            self.exec_sh('tar -xzf /tmp/wordpress.tar.gz -C /tmp && cp -a /tmp/wordpress/. /var/www/html/ && rm -rf /tmp/wordpress /tmp/wordpress.tar.gz')
        else:
            self.docker('cp', self.cfg['wordpress_path'] + '/.', f'{self.site_container}:/var/www/html/')

        self.docker('cp', self.cfg['wp_cli'], f'{self.site_container}:/tmp/wp.phar')
        actual_wp = self.wp('core', 'version').strip()
        expected_wp = self.cfg.get('expected_wordpress_version')
        if expected_wp and actual_wp != expected_wp:
            raise RuntimeError(f'WordPress version mismatch: expected {expected_wp}, got {actual_wp}')

        ip = json.loads(self.docker('inspect', self.site_container))[0]['NetworkSettings']['Networks'][self.name]['IPAddress']
        self.url = f'http://{ip}'

        # Copy plugin ZIPs and product source once into container /tmp.
        self.exec_sh('mkdir -p /tmp/product /tmp/plugin-zips /var/www/html/wp-content/mu-plugins')
        self.docker('cp', str(self.b / 'product') + '/.', f'{self.site_container}:/tmp/product/')
        for slug_key, info in self.cfg['plugins'].items():
            self.docker('cp', info['path'], f'{self.site_container}:/tmp/plugin-zips/{slug_key}.zip')

        versions = self.reset_fresh_site()
        return {'wordpress': actual_wp, 'plugins': versions, 'site_url': self.url}

    def db_reset(self) -> None:
        """Drop and recreate the fixture database directly inside the MariaDB container."""
        sql = 'DROP DATABASE IF EXISTS fixture; CREATE DATABASE fixture CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;'
        self.docker('exec', '-i', self.db_container, 'mariadb', '-uroot', '-pfixture', raw=sql.encode())

    def db_dump(self) -> bytes:
        return self.docker('exec', self.db_container, 'mariadb-dump', '-uroot', '-pfixture', 'fixture')

    def db_restore(self, dump: bytes) -> None:
        self.db_reset()
        self.docker('exec', '-i', self.db_container, 'mariadb', '-uroot', '-pfixture', 'fixture', raw=dump)

    def reset_fresh_site(self) -> dict:
        """Reset DB, uploads, synthetic S3 objects and flags so every case runs cleanly."""
        self.exec_sh(
            'rm -rf /tmp/construction-objects /tmp/owr-stress-store-fail '
            '/tmp/owr-stress-store-delay-ms /tmp/owr-stress-disable-plugin '
            '/var/www/html/wp-content/mu-plugins/owr-stress-store.php '
            '/var/www/html/wp-content/uploads/* '
            '/var/www/html/wp-content/debug.log'
        )
        self.db_reset()
        self.wp(
            'core', 'install',
            '--url=' + self.url,
            '--title=Operational Stress Fixture',
            '--admin_user=' + self.admin_user,
            '--admin_password=' + self.admin_pass,
            '--admin_email=' + self.admin_user + '@example.invalid',
            '--skip-email',
        )
        self.wp('rewrite', 'structure', '')
        self.wp('option', 'update', 'blog_public', '0')

        versions = {}
        for slug_key, info in self.cfg['plugins'].items():
            slug = info['slug']
            installed = False
            try:
                self.wp('plugin', 'is-installed', slug)
                installed = True
            except RuntimeError:
                installed = False
            if not installed:
                self.wp('plugin', 'install', f'/tmp/plugin-zips/{slug_key}.zip', '--activate')
            else:
                self.wp('plugin', 'activate', slug)
            actual = self.wp('plugin', 'get', slug, '--field=version').strip()
            if info.get('version') and actual != info['version']:
                raise RuntimeError(f"{slug_key} version mismatch: expected {info['version']}, got {actual}")
            versions[slug_key] = actual

        self.exec_sh('chown -R www-data:www-data /var/www/html/wp-content')

        # Complete WP-Members onboarding via its normal form.
        mc = self.member_client()
        markup = mc.request(mc.settingsurl)[0].decode(errors='replace')
        forms = [
            f for f in re.findall(r'<form\b[^>]*>.*?</form>', markup, re.S)
            if 'name="wpmem_onboarding_action"' in f
        ]
        if len(forms) == 1:
            form = self.mods['members'].Form(forms[0], None)
            vals = form.values.copy()
            vals.pop('optin', None)
            mc.request(form.action or mc.settingsurl, vals)

        # Install the isolated synthetic S3 + Resilience boot MU plugin.
        self.docker(
            'cp',
            str(Path(__file__).with_name('synthetic-store.php')),
            f'{self.site_container}:/var/www/html/wp-content/mu-plugins/owr-stress-store.php',
        )
        self.exec_sh('chown www-data:www-data /var/www/html/wp-content/mu-plugins/owr-stress-store.php')
        return versions

    def markdown_client(self, user=None, password=None):
        return self.mods['markdown'].NormalMarkdownClient(
            self.url, user or self.admin_user, password or self.admin_pass, True,
        )

    def member_client(self, user=None, password=None):
        return self.mods['members'].NormalMemberClient(
            self.url, user or self.admin_user, password or self.admin_pass, True,
        )

    def tablepress_client(self):
        return self.mods['tablepress'].NormalTablePressClient(
            self.url, self.admin_user, self.admin_pass, True,
        )

    def cf7_client(self):
        return self.mods['contact-form'].NormalContactFormClient(
            self.url, self.admin_user, self.admin_pass, True,
        )

    def acf_client(self):
        return self.mods['acf'].NormalAcfClient(
            self.url, self.admin_user, self.admin_pass, True,
        )

    def configure(self, protect: bool) -> None:
        c = self.markdown_client()
        page = c.request('/wp-admin/tools.php?page=ozeki-resilience')[0].decode(errors='replace')
        nonce = self.mods['markdown'].Fields(page).values['_wpnonce']
        payload = {
            'action': 'ozeki_resilience_settings',
            'operation': 'configure',
            '_wpnonce': nonce,
            'bucket': 'synthetic',
            'region': 'ap-northeast-1',
            'prefix': 'isolated-stress/',
            'owner': '000000000000',
            'setup_role': 'source',
            'retention_days': '0',
            'confirm_terms': '1',
        }
        if protect:
            payload['protect'] = '1'
        c.request('/wp-admin/admin-post.php', payload)
        notice = self.wp('option', 'get', 'ozeki_resilience_settings_notice').strip()
        if notice != 'saved':
            raise RuntimeError(f'Settings save failed: notice={notice}')

    def construction_action(self, operation: str, **extra) -> str:
        c = self.markdown_client()
        page = c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode(errors='replace')
        nonce = self.mods['markdown'].Fields(page).values['_wpnonce']
        c.request('/wp-admin/admin-post.php', {
            'action': 'ozeki_resilience_construction',
            'operation': operation,
            '_wpnonce': nonce,
            **extra,
        })
        return self.wp('eval', 'echo (string) get_option(OzekiResilience\\M1\\ConstructionPreservation::key()."_notice","");').strip()

    def initialize_and_protect(self) -> dict:
        self.configure(False)
        notice = self.construction_action('initial', trust_initial='1')
        if notice != 'confirmed':
            raise RuntimeError(f'Initial preservation failed: notice={notice}, status={self.journal_status()}')
        self.configure(True)
        return self.preservation_status()

    def journal_status(self) -> dict:
        raw = self.wp('eval', 'echo wp_json_encode(OzekiResilience\\M1\\ConstructionJournal::status());')
        return json.loads(raw)

    def preservation_status(self) -> dict:
        raw = self.wp(
            'eval',
            r"""
            $p = new OzekiResilience\M1\Plugin();
            $c = $p->config();
            $service = new OzekiResilience\M1\ConstructionPreservation(
                $p->store(),
                OzekiResilience\M1\SetupReadiness::identity($c)
            );
            $status = $service->status();
            $key = OzekiResilience\M1\ConstructionPreservation::key();
            $jkey = OzekiResilience\M1\ConstructionJournal::key();
            $out = [
                'status' => $status,
                'notice' => get_option($key . '_notice', null),
                'gap' => get_option($jkey . '_gap', null),
                'writer_lock' => get_option(OzekiResilience\M1\ConstructionOperations::KEY . '_lock', null),
                'transfer_lock' => get_option($key . '_lock', null),
                'recording' => OzekiResilience\M1\RecordingState::recording(),
                'attempts' => OzekiResilience\M1\ConstructionTransferAttempts::recent(),
            ];
            echo wp_json_encode($out);
            """,
        )
        return json.loads(raw)

    def journal_summary(self) -> dict:
        raw = self.wp(
            'eval',
            r"""
            $j = OzekiResilience\M1\ConstructionJournal::read();
            $counts = ['total' => count($j['entries']), 'registered' => 0, 'attempting' => 0, 'rejected' => 0];
            $tail = [];
            foreach ($j['entries'] as $e) {
                $st = $e['state'] ?? 'other';
                $counts[$st] = ($counts[$st] ?? 0) + 1;
            }
            foreach (array_slice($j['entries'], -5) as $e) {
                $tail[] = ['seq' => $e['sequence'], 'op' => $e['operation'], 'state' => $e['state']];
            }
            echo wp_json_encode(['counts' => $counts, 'tail' => $tail]);
            """,
        )
        return json.loads(raw)

    def management_page_text(self) -> str:
        c = self.markdown_client()
        return c.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode(errors='replace')

    def debug_log_tail(self, lines: int = 30) -> str:
        return self.exec_sh(f'if [ -f /var/www/html/wp-content/debug.log ]; then tail -n {lines} /var/www/html/wp-content/debug.log; fi')

    def cleanup(self) -> list:
        errors = []
        if not self.owned:
            return errors
        for kind, cmd in [('containers', ['rm', '-f']), ('volumes', ['volume', 'rm']), ('networks', ['network', 'rm'])]:
            for resource in reversed(self.created[kind]):
                try:
                    inspect_cmd = ['inspect', resource] if kind == 'containers' else [kind[:-1], 'inspect', resource]
                    info = json.loads(self.docker(*inspect_cmd))[0]
                    labels = info['Config']['Labels'] if kind == 'containers' else info['Labels']
                    if labels.get('ozeki.isolation') != self.name:
                        raise RuntimeError(f'Ownership label mismatch for {resource}')
                    self.docker(*cmd, resource)
                except Exception as exc:
                    errors.append(f'{kind}:{resource}: {exc}')
        return errors


def main() -> int:
    parser = argparse.ArgumentParser(description='Operational stress & misuse simulation (isolated Docker).')
    parser.add_argument('--config', type=Path, required=True)
    parser.add_argument('--work-dir', type=Path, required=True)
    parser.add_argument('--cases', default=','.join(ALL_CASES))
    args = parser.parse_args()

    selected = [c.strip() for c in args.cases.split(',') if c.strip()]
    if not selected or set(selected) - set(ALL_CASES):
        parser.error(f'Choose from: {", ".join(ALL_CASES)}')

    cfg = json.loads(args.config.read_text())
    work_dir = args.work_dir.resolve()
    if work_dir.exists():
        parser.error('work-dir must not already exist')
    work_dir.mkdir(parents=True, mode=0o700)

    product_dir = Path(__file__).resolve().parents[2]
    shutil.copytree(
        product_dir,
        work_dir / 'product',
        ignore=shutil.ignore_patterns('__pycache__', '.git', 'vendor', 'node_modules'),
    )

    started = time.monotonic()
    run_name = 'owr-stress-' + uuid.uuid4().hex[:10]
    stop_monitor = threading.Event()

    def monitor():
        cgroup = cfg.get('cgroup_parent', 'owrsim.slice')
        with (work_dir / 'resources.jsonl').open('a', buffering=1) as fh:
            while not stop_monitor.is_set():
                row = {'seconds': round(time.monotonic() - started, 1)}
                for metric in ['memory.current', 'memory.peak', 'memory.events', 'memory.swap.current']:
                    p = Path('/sys/fs/cgroup') / cgroup / metric
                    if p.exists():
                        row[metric] = p.read_text().strip()
                fh.write(json.dumps(row) + '\n')
                stop_monitor.wait(5)

    threading.Thread(target=monitor, daemon=True).start()

    artifacts = {'wp_cli_sha256': digest_file(Path(cfg['wp_cli']))}
    if 'wordpress_archive' in cfg:
        artifacts['wordpress_archive_sha256'] = digest_file(Path(cfg['wordpress_archive']))
    artifacts['plugins'] = {
        k: {'sha256': digest_file(Path(v['path'])), 'version': v.get('version')}
        for k, v in cfg['plugins'].items()
    }

    result = {
        'run_name': run_name,
        'selected_cases': selected,
        'artifacts': artifacts,
        'cases': {},
    }

    lab = IsolatedLab(cfg, work_dir, product_dir, run_name)
    try:
        t0 = time.monotonic()
        result['environment'] = lab.start()
        result['environment_seconds'] = round(time.monotonic() - t0, 3)

        spec = importlib.util.spec_from_file_location('stress_scenarios', Path(__file__).with_name('scenarios.py'))
        scenarios = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(scenarios)

        for idx, case in enumerate(selected):
            if idx > 0:
                lab.reset_fresh_site()
            ct0 = time.monotonic()
            try:
                fn = getattr(scenarios, f'run_{case}')
                case_out = fn(lab)
                case_out['seconds'] = round(time.monotonic() - ct0, 3)
                case_out['debug_log_tail'] = lab.debug_log_tail(20)
                result['cases'][case] = case_out
            except Exception as exc:
                result['cases'][case] = {
                    'error': str(exc),
                    'traceback': traceback.format_exc(),
                    'seconds': round(time.monotonic() - ct0, 3),
                    'debug_log_tail': lab.debug_log_tail(30),
                }
        result['completed'] = True
    except Exception as exc:
        result['completed'] = False
        result['error'] = str(exc)
        result['traceback'] = traceback.format_exc()
    finally:
        stop_monitor.set()
        result['cleanup_errors'] = lab.cleanup()
        result['total_seconds'] = round(time.monotonic() - started, 3)
        (work_dir / 'result.json').write_text(json.dumps(result, ensure_ascii=False, indent=2))
        print(json.dumps(result, ensure_ascii=False, indent=2))

    return 0 if result.get('completed') and not result['cleanup_errors'] else 1


if __name__ == '__main__':
    raise SystemExit(main())

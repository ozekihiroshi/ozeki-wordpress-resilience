"""Restart after import and after a partial edit, using only plan and journal."""
import json
from pathlib import Path
import runpy
from tempfile import TemporaryDirectory

fixture = runpy.run_path(str(Path(__file__).with_name('table-operation-start.py')))
kit = fixture['load']('kit')
ops = fixture['load']('operations')
base = fixture['base']
change = fixture['change']


def simulate(baseline, edit_before_restart):
    with TemporaryDirectory() as tmp:
        journal = Path(tmp) / 'registration.json'
        calls = []
        class Client(fixture['Tables']):
            def import_table(self, table):
                calls.append('import')
                return super().import_table(table)

            def save_table(self, tid, table):
                calls.append('edit')
                super().save_table(tid, table)

        def worker(resume):
            clients = {'markdown': None, 'tablepress': Client()}
            return kit.Reconstruction(clients, None, journal, resume=resume)

        def operation(w, label, action, body, target='99'):
            q = {'endpoint': 'tablepress.' + action, 'target': target, 'arguments': {'body': body}}
            return w.operation(label, ops, q, lambda: ops.dispatch(q, {}, w.c, {}, None))

        def prefix(w):
            if baseline:
                tid = w.table_import('import', base)
            else:
                tid = operation(w, 'import', 'import', {'import': {'form-field': json.dumps(base)}})
            assert tid == '99'
            if edit_before_restart:
                operation(w, 'first', 'save', {'tablepress': dict(
                    change, options='{"table_head":1}', inherit=['visibility'])})

        first = worker(False)
        labels = ['import','edit'] + (['first'] if edit_before_restart else [])
        first.s['result_ledger'] = first.results.inventory({
            'policy_sha256': first.results.FINGERPRINT,
            'result_targets': {k: {'skip': False, 'comparison': 'table'} for k in labels}})
        prefix(first)
        expected_calls = list(calls)
        resumed = worker(True)
        prefix(resumed)
        assert calls == expected_calls
        operation(resumed, 'edit', 'save', {'tablepress': change})
        assert calls == expected_calls + ['edit']
        actual = resumed.c['tablepress'].export_table('99')
        assert actual['options'] == ({'table_head':1} if edit_before_restart else base['options'])
        assert actual['visibility'] == base['visibility'] and actual['data'] == [['edit']]
        # Reopening again must never repeat the edit or accept a different target.
        again = worker(True)
        prefix(again)
        operation(again, 'edit', 'save', {'tablepress': change})
        assert calls == expected_calls + ['edit']
        try:
            operation(again, 'edit', 'save', {'tablepress': change}, '100')
        except ValueError as exc:
            assert 'identity differs' in str(exc)
        else:
            raise AssertionError('Wrong target accepted')
        for damaged in ('missing', 'unknown'):
            incomplete = worker(True)
            if damaged == 'missing':
                del incomplete.s['returned']['import']
            else:
                incomplete.s['result_ledger']['items']['import']['registration'] = 'attempting'
            try:
                prefix(incomplete)
            except ValueError as exc:
                assert 'unresolved' in str(exc)
            else:
                raise AssertionError('Unconfirmed import reused')
            assert not getattr(incomplete.c['tablepress'], 'confirmed', {})
            assert calls == expected_calls + ['edit']


for initial in (False,True):
    for edited in (False,True):
        simulate(initial, edited)
print('PASS M5 baseline and recorded imports, partial edit, repeated resume, mismatched/uncertain IDs')

"""Normal ACF import must not depend on English administrator messages."""
import importlib.util
from pathlib import Path
spec=importlib.util.spec_from_file_location('acf',Path(__file__).parents[1]/'tools/reconstruct-acf.py')
acf=importlib.util.module_from_spec(spec);spec.loader.exec_module(acf)
for text in ['Imported 1 item','1項目をインポートしました。']:
    acf.require_import_success('<div class="acf-admin-notice notice notice-success"><p>'+text+'</p></div>')
for markup in ['Imported 1 item','<div class="notice notice-success">ok</div>',
               '<div class="acf-admin-notice notice-warning">error</div>',
               '<div class="acf-admin-notice notice-success">ok</div><div class="acf-admin-notice notice-error">error</div>']:
    try:acf.require_import_success(markup)
    except acf.Unsupported:pass
    else:raise AssertionError('Unconfirmed import accepted')
print('PASS English/Japanese ACF notices; absent, foreign and failed import rejected')

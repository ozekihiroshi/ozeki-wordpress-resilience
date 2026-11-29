"""The source and HTTP registration must accept/reject identical unchanged settings."""
import copy, importlib.util, json, pathlib, subprocess

root = pathlib.Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('cf7', root / 'tools/reconstruct-contact-form.py')
cf7 = importlib.util.module_from_spec(spec)
spec.loader.exec_module(cf7)
form = '[email* contact-email] [text person_name] [text topic]'
cases = [
    ('', form, []),
    ('skip_mail: on\r\nsubscribers_only: true', form, []),
    ('flamingo_email: "[contact-email]"\nflamingo_name: "[person_name]"\nflamingo_subject: "[topic]"', form, []),
    ('\tflamingo_email : "[contact-email]"\t\r', form, []),
    ('flamingo_email: "[missing]"', form, ['flamingo_field_missing']),
    ('flamingo_email: "[_site_admin_email]"', form, ['form_setting_requires_review']),
    ('on_sent_ok: "alert(1)"', form, ['form_setting_requires_review']),
    ('skip_mail: yes', form, ['form_setting_requires_review']),
    ('flamingo_email: "[contact-email]"', '[[email contact-email]]', ['flamingo_field_missing']),
    ('flamingo_email: "[contact-email]"', '[email contact-email', ['flamingo_field_missing']),
    ('flamingo_email: "[contact-email]"', '[custom contact-email]', ['flamingo_field_missing']),
    (None, form, ['form_settings_type']),
    ('flamingo_subject: "技術資料のお問い合わせ"', form, []),
    ('flamingo_name: "Technical desk"\nflamingo_email: "desk@example.invalid"', form, []),
    ('flamingo_subject: "Prefix [topic]"', form, ['form_setting_requires_review']),
    ('flamingo_subject: "[_site_admin_email]"', form, ['form_setting_requires_review']),
    ('flamingo_subject: "broken\x00value"', form, ['form_setting_requires_review']),
]
php = 'define("ABSPATH", "/"); require $argv[1]; $cases=json_decode(stream_get_contents(STDIN),true); echo json_encode(array_map(fn($c)=>\\OzekiResilience\\M1\\ConstructionCf7Settings::issues($c[0],$c[1]),$cases));'
actual = json.loads(subprocess.check_output(['php', '-r', php, str(root / 'src/ConstructionCf7Settings.php')], input=json.dumps(cases).encode()))
for index, (settings, markup, expected) in enumerate(cases):
    assert actual[index] == expected == cf7.additional_settings_issues(settings, markup), index
payload = dict(title='日本語の問い合わせ', form=form, locale='ja', additional_settings=cases[2][0], mail={'body':'本文\\path', 'active':True}, mail_2={}, messages={'invalid_required':'入力してください。'})
before = copy.deepcopy(payload)
assert cf7.validate(payload) == before == payload
print(f'PASS: {len(cases)} PHP/HTTP parity cases; accepted payload unchanged')

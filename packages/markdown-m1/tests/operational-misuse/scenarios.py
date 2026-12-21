"""P5 (user UI misuse / operational mistakes) and P6 (edge data / plugin misuse) scenarios."""
from concurrent.futures import ThreadPoolExecutor
import base64
import hashlib
import json
import re
import struct
import time
import urllib.error
import urllib.parse
import urllib.request
import zlib


def _make_png(width: int, height: int, rgb: tuple[int, int, int]) -> bytes:
    """Build a valid uncompressed-palette-free RGB PNG of exact dimensions."""
    r, g, b = rgb
    raw = b''.join(b'\x00' + bytes([r, g, b]) * width for _ in range(height))

    def chunk(tag: bytes, data: bytes) -> bytes:
        return struct.pack('>I', len(data)) + tag + data + struct.pack('>I', zlib.crc32(tag + data) & 0xFFFFFFFF)

    ihdr = struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0)
    return b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', ihdr) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b'')


def _http_post_form(client, path: str, data: dict | list) -> tuple[int, str]:
    encoded = urllib.parse.urlencode(data).encode('utf-8')
    try:
        body, _ = client.request(path, encoded, {'Content-Type': 'application/x-www-form-urlencoded'})
        return 200, body.decode(errors='replace')
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read().decode(errors='replace')[:800]


def _upload_png(client, raw: bytes, filename: str) -> dict:
    body, _ = client.request(
        '/?rest_route=/wp/v2/media',
        raw,
        {
            'X-WP-Nonce': client.nonce,
            'Content-Type': 'image/png',
            'Content-Disposition': f'attachment; filename="{filename}"',
        },
    )
    return json.loads(body)


def _cf7_submit(base_url: str, page_id: int, form_id: int, fields_cls, values: dict) -> tuple[int, dict | str]:
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    markup = opener.open(f'{base_url}/?page_id={page_id}', timeout=30).read().decode(errors='replace')
    controls = fields_cls(markup).values
    pairs = {k: v for k, v in controls.items() if k.startswith('_wpcf7')}
    pairs.update(values)
    boundary = '----OwrMisuseCF7'
    body = ''.join(
        f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'
        for k, v in pairs.items()
    ) + f'--{boundary}--\r\n'
    req = urllib.request.Request(
        f'{base_url}/?rest_route=/contact-form-7/v1/contact-forms/{form_id}/feedback',
        data=body.encode('utf-8'),
        headers={'Content-Type': f'multipart/form-data; boundary={boundary}'},
    )
    try:
        with opener.open(req, timeout=30) as resp:
            return resp.status, json.loads(resp.read().decode(errors='replace'))
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read().decode(errors='replace')[:400]


def _snapshot(lab):
    sql = lab.db_dump()
    lab.exec_sh(
        'rm -rf /tmp/misuse-snap-objects /tmp/misuse-snap-uploads && '
        'mkdir -p /tmp/construction-objects /var/www/html/wp-content/uploads && '
        'cp -a /tmp/construction-objects /tmp/misuse-snap-objects && '
        'cp -a /var/www/html/wp-content/uploads /tmp/misuse-snap-uploads'
    )
    return sql


def _restore(lab, sql: bytes):
    lab.exec_sh('rm -f /tmp/owr-misuse-put-delay-ms /tmp/owr-misuse-put-started')
    lab.db_restore(sql)
    lab.exec_sh(
        'rm -rf /tmp/construction-objects /var/www/html/wp-content/uploads && '
        'cp -a /tmp/misuse-snap-objects /tmp/construction-objects && '
        'cp -a /tmp/misuse-snap-uploads /var/www/html/wp-content/uploads && '
        'chown -R www-data:www-data /tmp/construction-objects /var/www/html/wp-content/uploads'
    )


def _run_isolated(name: str, lab, snap_sql: bytes, fn) -> dict:
    _restore(lab, snap_sql)
    t0 = time.monotonic()
    try:
        res = fn()
        res['seconds'] = round(time.monotonic() - t0, 3)
        return res
    except Exception as exc:
        return {'error': str(exc), 'seconds': round(time.monotonic() - t0, 3)}


# ---------------------------------------------------------------------------
# P5: User UI misuse & operational mistakes (7 subcases)
# ---------------------------------------------------------------------------
def run_p5_misuse_and_ops(lab) -> dict:
    admin = lab.markdown_client()
    page_a = admin.rest('pages', {'title': 'Misuse Page A', 'content': 'Original A', 'status': 'publish'})['id']
    page_b = admin.rest('pages', {'title': 'Misuse Page B', 'content': 'Original B', 'status': 'publish'})['id']
    img_media = _upload_png(admin, _make_png(32, 16, (10, 120, 220)), 'editable-sample.png')
    media_id = img_media['id']

    # Snapshot BEFORE initial save (for P5-2: concurrent edit during initial save).
    lab.configure(False)
    pre_initial_sql = _snapshot(lab)

    # Snapshot AFTER initial save + protection ON (for P5-1, P5-3..P5-7).
    lab.initialize_and_protect()
    protected_sql = _snapshot(lab)

    out = {}

    # P5-1: Stale 2nd tab overwrite + browser Back double resubmit.
    def p5_1():
        c1 = lab.markdown_client()
        c2 = lab.markdown_client()
        f1 = lab.mods['markdown'].Fields(c1.request(f'/wp-admin/post.php?post={page_a}&action=edit')[0].decode(errors='replace')).values
        f2 = lab.mods['markdown'].Fields(c2.request(f'/wp-admin/post.php?post={page_a}&action=edit')[0].decode(errors='replace')).values

        code1, _ = _http_post_form(c1, '/wp-admin/post.php', {
            'action': 'editpost', 'post_ID': str(page_a), 'post_type': 'page',
            'post_title': 'Tab1 Rev1', 'content': 'Body Rev1', 'post_status': 'publish',
            'original_post_status': 'publish', '_wpnonce': f1['_wpnonce'],
        })
        # Stale tab 2 submits using its older opened form, then "browser Back" resubmits exact same form again.
        stale_payload = {
            'action': 'editpost', 'post_ID': str(page_a), 'post_type': 'page',
            'post_title': 'Stale Tab2 Rev2', 'content': 'Body Rev2', 'post_status': 'publish',
            'original_post_status': 'publish', '_wpnonce': f2['_wpnonce'],
        }
        code2, _ = _http_post_form(c2, '/wp-admin/post.php', stale_payload)
        code3, _ = _http_post_form(c2, '/wp-admin/post.php', stale_payload)

        lab.construction_action('flush')
        st = lab.preservation_status()
        entries = lab.journal_entries()
        wp_title = lab.wp('post', 'get', str(page_a), '--field=post_title').strip()
        titles = [e['input']['body'].get('post_title') for e in entries]
        return {
            'http_codes': [code1, code2, code3],
            'wp_final_title': wp_title,
            'journal_count': len(entries),
            'journal_states': [e['state'] for e in entries],
            'recorded_titles': titles,
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    out['p5_1_stale_tab_and_back_resubmit'] = _run_isolated('p5_1', lab, protected_sql, p5_1)

    # P5-2: Concurrent page edit in another tab WHILE initial preservation is running.
    def p5_2():
        # Delay synthetic putObject so initial save stays in-flight long enough for an edit to hit mid-capture.
        lab.exec_sh('rm -f /tmp/owr-misuse-put-started && echo 400 > /tmp/owr-misuse-put-delay-ms')
        c_init = lab.markdown_client()
        c_edit = lab.markdown_client()
        page_html = c_init.request('/wp-admin/tools.php?page=ozeki-construction')[0].decode(errors='replace')
        nonce = lab.mods['markdown'].Fields(page_html).values['_wpnonce']

        def run_initial():
            return _http_post_form(c_init, '/wp-admin/admin-post.php', {
                'action': 'ozeki_resilience_construction',
                'operation': 'initial',
                'trust_initial': '1',
                '_wpnonce': nonce,
            })

        with ThreadPoolExecutor(max_workers=1) as pool:
            fut = pool.submit(run_initial)
            # Wait until putObject has started inside initial save (meaning _capture lock is held).
            started = False
            for _ in range(100):
                if lab.exec_sh('test -f /tmp/owr-misuse-put-started && echo yes || echo no').strip() == 'yes':
                    started = True
                    break
                time.sleep(0.05)
            edit_res = c_edit.rest(f'pages/{page_a}', {'title': 'Edited During Initial Save', 'content': 'Concurrent mid-initial edit'})
            init_code, _ = fut.result(timeout=60)

        lab.exec_sh('rm -f /tmp/owr-misuse-put-delay-ms /tmp/owr-misuse-put-started')
        st_after_collision = lab.preservation_status()

        # Check whether an operator can retry initial save or whether gap/capture lock blocks it.
        retry_notice = lab.construction_action('initial', trust_initial='1')
        st_after_retry = lab.preservation_status()
        return {
            'edit_injected_during_put': started,
            'concurrent_edit_ok': bool(edit_res.get('id')),
            'initial_http_code': init_code,
            'notice_after_collision': st_after_collision['notice'],
            'reason_after_collision': st_after_collision['reason'],
            'transfer_after_collision': st_after_collision['status'].get('transfer'),
            'gap_after_collision': st_after_collision['gap'],
            'capture_lock_remaining': st_after_collision['capture_lock'],
            'transfer_lock_remaining': st_after_collision['transfer_lock'],
            'retry_initial_notice': retry_notice,
            'transfer_after_retry': st_after_retry['status'].get('transfer'),
        }

    out['p5_2_edit_during_initial_save'] = _run_isolated('p5_2', lab, pre_initial_sql, p5_2)

    # P5-3: Turn protection OFF -> edit published page -> try turning protection ON again without new initial save.
    def p5_3():
        off_notice = lab.configure(False, expect_saved=False)
        st_off = lab.preservation_status()
        c = lab.markdown_client()
        c.rest(f'pages/{page_a}', {'title': 'Edited While Protection Off', 'content': 'Paused edit'})
        st_after_edit = lab.preservation_status()
        on_notice = lab.configure(True, expect_saved=False)
        st_after_reenable = lab.preservation_status()
        return {
            'turn_off_notice': off_notice,
            'recording_after_off': st_off['recording'],
            'gap_after_edit_while_off': st_after_edit['gap'],
            'turn_on_again_notice': on_notice,
            'recording_after_reenable_attempt': st_after_reenable['recording'],
            'state_after_reenable_attempt': st_after_reenable['status'].get('state'),
            'transfer_after_reenable_attempt': st_after_reenable['status'].get('transfer'),
            'gap_after_reenable_attempt': st_after_reenable['gap'],
        }

    out['p5_3_toggle_protection_off_edit_then_on'] = _run_isolated('p5_3', lab, protected_sql, p5_3)

    # P5-4: Upload three distinct PNGs with the exact same filename "diagram.png".
    def p5_4():
        c = lab.markdown_client()
        payloads = [
            _make_png(16, 16, (255, 0, 0)),
            _make_png(16, 16, (0, 255, 0)),
            _make_png(16, 16, (0, 0, 255)),
        ]
        uploaded = [_upload_png(c, raw, 'diagram.png') for raw in payloads]
        entries = lab.journal_entries()
        recorded_hashes = [
            hashlib.sha256(base64.b64decode(e['input']['upload']['base64'])).hexdigest()
            for e in entries if e['operation'] == 'rest' and e['input'].get('route') == '/wp/v2/media'
        ]
        expected_hashes = [hashlib.sha256(raw).hexdigest() for raw in payloads]
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'uploaded_urls': [u.get('source_url') for u in uploaded],
            'distinct_ids': len({u['id'] for u in uploaded}) == 3,
            'journal_media_count': len(recorded_hashes),
            'all_three_hashes_exact_match': recorded_hashes == expected_hashes,
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    out['p5_4_duplicate_filename_uploads'] = _run_isolated('p5_4', lab, protected_sql, p5_4)

    # P5-5: WordPress standard image edit (rotate 90 deg) via REST /media/{id}/edit AND admin AJAX image-editor.
    def p5_5_rest():
        c = lab.markdown_client()
        supports = lab.wp('eval', 'echo wp_image_editor_supports(["methods"=>["rotate"]]) ? "yes" : "no";').strip()
        if supports != 'yes':
            return {'image_editor_supported': False}
        before_file = lab.wp('eval', f'echo get_attached_file({media_id});').strip()
        before_j = lab.journal_summary()['counts']['total']
        route = f'media/{media_id}/edit'
        rotate = {'modifiers': [{'type': 'rotate', 'args': {'angle': 90}}]}
        try:
            c.rest(route, rotate)
        except urllib.error.HTTPError as exc:
            rejection = json.loads(exc.read())
            if exc.code != 400 or rejection.get('code') != 'rest_missing_callback_param' or 'src' not in rejection['data']['params']:
                raise
        else:
            raise AssertionError('edit without src unexpectedly succeeded')
        if lab.journal_summary()['counts']['total'] != before_j:
            raise AssertionError('Rejected edit was recorded')
        edited = c.rest(route, dict(rotate, src=img_media['source_url']))
        new_id = int(edited['id'])
        after_file = lab.wp('eval', f'echo get_attached_file({new_id});').strip()
        size = lab.wp('eval', f'echo implode("x",array_slice(getimagesize(get_attached_file({new_id})),0,2));').strip()
        journal = lab.journal_summary()
        after_j = journal['counts']['total']
        st = lab.preservation_status()
        if (new_id == media_id or before_file == after_file or size != '16x32'
                or after_j != before_j + 1 or journal['counts']['registered'] != after_j or st['gap']):
            raise AssertionError(f'Unexpected image edit result {new_id}, {size}, {journal["counts"]}, {st["gap"]}')
        return {
            'image_editor_supported': True,
            'missing_src_error': rejection['code'],
            'source_id': media_id, 'edited_id': new_id, 'edited_size': size,
            'rest_error': None,
            'file_changed': before_file != after_file,
            'before_file': before_file,
            'after_file': after_file,
            'journal_delta': after_j - before_j,
            'journal_tail': lab.journal_summary()['tail'][-2:],
            'gap': st['gap'],
            'state': st['status'].get('state'),
        }

    def p5_5_ajax():
        c = lab.markdown_client()
        supports = lab.wp('eval', 'echo wp_image_editor_supports(["methods"=>["rotate"]]) ? "yes" : "no";').strip()
        if supports != 'yes':
            return {'image_editor_supported': False}
        before_file = lab.wp('eval', f'echo get_attached_file({media_id});').strip()
        before_j = lab.journal_summary()['counts']['total']
        edit_html = c.request(f'/wp-admin/post.php?post={media_id}&action=edit')[0].decode(errors='replace')
        nm = re.search(r'imageEdit\.open\(\s*' + str(media_id) + r'\s*,\s*["\']([a-zA-Z0-9]+)["\']', edit_html)
        if not nm:
            nm = re.search(r'image_editor-' + str(media_id) + r'[^a-zA-Z0-9]+([a-zA-Z0-9]+)', edit_html)
        if not nm:
            raise RuntimeError('Could not extract imageEdit nonce from media edit screen')
        nonce = nm.group(1)
        code, body = _http_post_form(c, '/wp-admin/admin-ajax.php', {
            'action': 'image-editor',
            '_ajax_nonce': nonce,
            'postid': str(media_id),
            'history': json.dumps([{'r': -90}]),
            'target': 'all',
            'do': 'save',
            'fwidth': '32',
            'fheight': '16',
        })
        after_file = lab.wp('eval', f'echo get_attached_file({media_id});').strip()
        after_j = lab.journal_summary()['counts']['total']
        lab.construction_action('flush')
        st = lab.preservation_status()
        changed = before_file != after_file
        verdict = 'NO_WP_CHANGE' if not changed else ('RECORDED' if after_j > before_j and not st['gap'] else ('DETECTED_AS_GAP' if st['gap'] else 'SILENT_MISS'))
        return {
            'image_editor_supported': True,
            'http_code': code,
            'verdict': verdict,
            'file_changed': changed,
            'before_file': before_file,
            'after_file': after_file,
            'journal_delta': after_j - before_j,
            'gap': st['gap'],
            'state': st['status'].get('state'),
            'transfer': st['status'].get('transfer'),
            'operation_contracts_complete': st['status'].get('operation_contracts_complete'),
        }

    out['p5_5a_image_edit_rest'] = _run_isolated('p5_5a', lab, protected_sql, p5_5_rest)
    out['p5_5b_image_edit_admin_ajax'] = _run_isolated('p5_5b', lab, protected_sql, p5_5_ajax)

    # P5-6: Password-protected post (symbols/%20) -> change password -> clear password, plus Japanese slug.
    def p5_6():
        c = lab.markdown_client()
        pw1 = 'P@ss %20 & <tag> 1'
        pw2 = 'Second#Pass\\2'
        c.rest(f'pages/{page_a}', {'password': pw1, 'slug': 'テスト記事-日本語'})
        c.rest(f'pages/{page_a}', {'password': pw2})
        c.rest(f'pages/{page_a}', {'password': ''})
        entries = lab.journal_entries()
        pws = [e['input']['body'].get('password') for e in entries]
        slugs = [e['input']['body'].get('slug') for e in entries if 'slug' in e['input']['body']]
        wp_state = c.rest(f'pages/{page_a}?context=edit')
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'recorded_passwords': pws,
            'passwords_exact_match': pws == [pw1, pw2, ''],
            'recorded_slugs': slugs,
            'wp_final_slug': wp_state.get('slug'),
            'wp_final_password': wp_state.get('password'),
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    out['p5_6_password_and_multibyte_slug'] = _run_isolated('p5_6', lab, protected_sql, p5_6)

    # P5-7: Cross-post nonce substitution (Page A nonce used to edit Page B) -> rejected & not recorded, then valid edit succeeds.
    def p5_7():
        c = lab.markdown_client()
        fields_a = lab.mods['markdown'].Fields(c.request(f'/wp-admin/post.php?post={page_a}&action=edit')[0].decode(errors='replace')).values
        before_j = lab.journal_summary()['counts']['total']
        forged_code, _ = _http_post_form(c, '/wp-admin/post.php', {
            'action': 'editpost', 'post_ID': str(page_b), 'post_type': 'page',
            'post_title': 'Cross-Post Nonce Attack', 'content': 'Must be rejected',
            'post_status': 'publish', '_wpnonce': fields_a['_wpnonce'],
        })
        mid_j = lab.journal_summary()['counts']['total']
        wp_b_after_attack = lab.wp('post', 'get', str(page_b), '--field=post_title').strip()
        # Following legitimate edit must succeed and record cleanly.
        c.rest(f'pages/{page_b}', {'title': 'Legitimate Edit After Rejection'})
        after_j = lab.journal_summary()['counts']['total']
        st = lab.preservation_status()
        return {
            'forged_http_code': forged_code,
            'forged_not_recorded': mid_j == before_j,
            'wp_b_unchanged_by_attack': wp_b_after_attack == 'Misuse Page B',
            'following_valid_recorded': after_j == before_j + 1,
            'gap': st['gap'],
            'state': st['status'].get('state'),
        }

    out['p5_7_cross_post_nonce_and_followup'] = _run_isolated('p5_7', lab, protected_sql, p5_7)
    return out


# ---------------------------------------------------------------------------
# P6: Edge data, plugin-specific misuse & CF7 spam burst (7 subcases)
# ---------------------------------------------------------------------------
def run_p6_edge_and_plugin_misuse(lab) -> dict:
    admin = lab.markdown_client()
    p_one = admin.rest('pages', {'title': 'Edge Page One', 'content': 'Init 1', 'status': 'publish'})['id']
    p_two = admin.rest('pages', {'title': 'Edge Page Two', 'content': 'Init 2', 'status': 'publish'})['id']

    tp = lab.tablepress_client()
    table_id = tp.import_table({
        'name': 'Edge Base Table',
        'description': 'P6 Base',
        'data': [['Item', 'Value'], ['A', '10'], ['B', '20']],
        'options': {'table_head': 1, 'table_foot': 0, 'use_datatables': False},
        'visibility': {'rows': [1, 1, 1], 'columns': [1, 1]},
    })

    # Setup ACF group with text + checkbox fields for P6-3.
    lab.wp(
        'eval',
        r"""
        $g = acf_update_field_group([
            'key' => 'group_p6_edge',
            'title' => 'P6 Edge Fields',
            'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'page']]],
        ]);
        acf_update_field(['key' => 'field_p6_text', 'name' => 'p6_text', 'label' => 'Text', 'type' => 'textarea', 'parent' => $g['ID']]);
        acf_update_field([
            'key' => 'field_p6_checks', 'name' => 'p6_checks', 'label' => 'Checks', 'type' => 'checkbox',
            'choices' => ['opt_a' => 'Option A', 'opt_b' => 'Option B', 'opt_c' => 'Option C'],
            'parent' => $g['ID'],
        ]);
        """,
    )

    # Setup CF7 form + contact page for P6-5.
    cf7 = lab.cf7_client()
    form_id = cf7.cf7(payload={
        'title': 'P6 Edge Form',
        'locale': 'en_US',
        'form': '[text* your-name]\n[email* your-email]\n[textarea probe]\n[submit "Send"]',
        'additional_settings': 'skip_mail: on',
        'context': 'save',
    })['id']
    contact_page = admin.rest('pages', {
        'title': 'P6 Contact',
        'content': f'[contact-form-7 id="{form_id}"]',
        'status': 'publish',
    })['id']

    # Setup author user with an owned published post for P6-4.
    author_uid = int(lab.wp('user', 'create', 'edge_author', 'edge-author@example.invalid', '--role=subscriber', '--user_pass=author-only-123', '--porcelain').strip())
    owned_post = int(lab.wp('post', 'create', '--post_type=post', '--post_status=publish', '--post_title=Author Owned Post', f'--post_author={author_uid}', '--porcelain').strip())

    lab.initialize_and_protect()
    base_sql = _snapshot(lab)

    out = {}

    # P6-1a: TablePress weird cells (formulas, HTML, JSON fragment, CRLF, %20, emoji)
    def p6_1a():
        tpc = lab.tablepress_client()
        weird_data = [
            ['Header & <tag>', 'Formula / Raw'],
            ['=SUM(B2:B3)', '100'],
            ['{"json":[1,"\\"q\\""]}', "line1\r\nline2 %20 🚀\u200b C:\\a\\b"],
        ]
        payload = {
            'name': 'Edge & <Table> %20',
            'description': 'Desc "quoted" &amp;',
            'data': weird_data,
            'options': {'table_head': 1, 'table_foot': 0, 'use_datatables': False},
            'visibility': {'rows': [1, 1, 1], 'columns': [1, 1]},
        }
        tpc.save_table(table_id, payload)
        exported = tpc.export_table(table_id)
        entries = lab.journal_entries()
        last = entries[-1]
        rec_raw = last['input']['body']['tablepress']['data']
        rec_data = json.loads(rec_raw) if isinstance(rec_raw, str) else rec_raw
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'recorded_state': last['state'],
            'journal_matches_export_data': rec_data == exported['data'],
            'journal_matches_input_data': rec_data == weird_data,
            'export_matches_input_data': exported['data'] == weird_data,
            'formula_cell_preserved': rec_data[1][0] == '=SUM(B2:B3)',
            'json_cell_preserved': rec_data[2][0] == weird_data[2][0],
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    # P6-1b: TablePress copy table (tablepress_event_copied_table)
    def p6_1b():
        before_j = lab.journal_summary()['counts']['total']
        new_id = lab.wp('eval', f'$m=TablePress::load_model("table");$r=$m->copy("{table_id}");echo is_wp_error($r)?"ERR":(string)$r;').strip()
        after_j = lab.journal_summary()['counts']['total']
        lab.construction_action('flush')
        st = lab.preservation_status()
        changed = new_id != 'ERR' and new_id != ''
        verdict = 'NO_WP_CHANGE' if not changed else ('RECORDED' if after_j > before_j and not st['gap'] else ('DETECTED_AS_GAP' if st['gap'] else 'SILENT_MISS'))
        return {
            'copied_table_id': new_id,
            'verdict': verdict,
            'journal_delta': after_j - before_j,
            'gap': st['gap'],
            'state': st['status'].get('state'),
            'transfer': st['status'].get('transfer'),
            'operation_contracts_complete': st['status'].get('operation_contracts_complete'),
        }

    out['p6_1a_tablepress_weird_cells'] = _run_isolated('p6_1a', lab, base_sql, p6_1a)
    out['p6_1b_tablepress_copy_table'] = _run_isolated('p6_1b', lab, base_sql, p6_1b)

    # P6-2: Markdown Documents 200KB long doc with CRLF, backslashes, combining chars, fenced shortcodes + unchanged resave.
    def p6_2():
        c = lab.markdown_client()
        header = (
            "# Edge Markdown 日本語 か\u3099 が\r\n\r\n"
            "Path: `C:\\Users\\ozeki\\manual\\file.md` & %20\r\n\r\n"
            "```html\r\n<script>alert('keep')</script>\r\n[table id=\"1\" /]\r\n```\r\n\r\n"
        )
        raw = (header + ("段落テスト line with CRLF and \\backslash\\ %E3%81%82.\r\n" * 3500)).encode('utf-8')
        doc_id = c.import_document(raw, 'edge-200kb.md')
        c.save(doc_id, raw, {
            'title': 'Edge 200KB Doc', 'slug': 'edge-200kb-doc', 'status': 'publish',
            'password': '', 'date': '2026-12-20 10:00:00', 'author_destination': 1,
        })
        # Re-save changing ONLY the title while submitting identical 200KB source.
        c.save(doc_id, raw, {
            'title': 'Edge 200KB Doc Renamed', 'slug': 'edge-200kb-doc', 'status': 'publish',
            'password': '', 'date': '2026-12-20 10:00:00', 'author_destination': 1,
        })
        exported = c.export(doc_id)[0]
        entries = lab.journal_entries()
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'raw_bytes': len(raw),
            'export_exact_byte_match': exported == raw,
            'journal_states': [e['state'] for e in entries],
            'unchanged_resave_omitted_source': 'ozmd_source' not in entries[-1]['input']['body'],
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    out['p6_2_markdown_200kb_and_unchanged_resave'] = _run_isolated('p6_2', lab, base_sql, p6_2)

    # P6-3: ACF checkbox select all -> partial -> clear all + special-char textarea.
    def p6_3():
        acf = lab.acf_client()
        special_text = "Line1\nLine2 <b>raw</b> &amp; %20 C:\\dir\\file 🚀\u200b"
        acf.save_values(p_one, 'page', {'field_p6_text': special_text, 'field_p6_checks': ['opt_a', 'opt_b', 'opt_c']})
        acf.save_values(p_one, 'page', {'field_p6_text': special_text, 'field_p6_checks': ['opt_b']})
        acf.save_values(p_one, 'page', {'field_p6_text': '', 'field_p6_checks': []})

        entries = lab.journal_entries()
        acf_records = [e['input']['body'].get('acf') for e in entries]
        db_text = lab.wp('eval', f"echo wp_json_encode(get_post_meta({p_one},'p6_text',true));")
        db_checks = lab.wp('eval', f"echo wp_json_encode(get_post_meta({p_one},'p6_checks',true));")
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'journal_count': len(entries),
            'journal_states': [e['state'] for e in entries],
            'recorded_acf_sequence': acf_records,
            'db_final_text': json.loads(db_text),
            'db_final_checks': json.loads(db_checks),
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    out['p6_3_acf_checkbox_clear_and_special_text'] = _run_isolated('p6_3', lab, base_sql, p6_3)

    # P6-4a: User role promotion + email change via user-edit.php.
    def p6_4a():
        mc = lab.member_client()
        f = mc.form(f'/wp-admin/user-edit.php?user_id={author_uid}', 'your-profile')
        mc.submit(f, dict(
            f.values,
            action='update',
            user_id=str(author_uid),
            role='author',
            email='promoted-author@example.invalid',
            display_name='Promoted Author',
            pass1='',
            pass2='',
        ))
        entries = lab.journal_entries()
        wp_user = json.loads(lab.wp('eval', f'$u=get_userdata({author_uid});echo wp_json_encode(["roles"=>$u->roles,"email"=>$u->user_email,"display_name"=>$u->display_name]);'))
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'wp_user_after': wp_user,
            'journal_count': len(entries),
            'journal_states': [e['state'] for e in entries],
            'recorded_role': entries[-1]['input']['body'].get('role') if entries else None,
            'recorded_email': entries[-1]['input']['body'].get('email') if entries else None,
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    # P6-4b: Delete user with post reassignment (wp_delete_user($uid, 1)).
    def p6_4b():
        before_j = lab.journal_summary()['counts']['total']
        lab.wp('eval', f'require_once ABSPATH."wp-admin/includes/user.php"; wp_delete_user({author_uid}, 1);')
        user_gone = lab.wp('eval', f'echo get_userdata({author_uid}) ? "no" : "yes";').strip() == 'yes'
        new_author = int(lab.wp('post', 'get', str(owned_post), '--field=post_author').strip())
        after_j = lab.journal_summary()['counts']['total']
        lab.construction_action('flush')
        st = lab.preservation_status()
        verdict = 'NO_WP_CHANGE' if not user_gone else ('RECORDED' if after_j > before_j and not st['gap'] else ('DETECTED_AS_GAP' if st['gap'] else 'SILENT_MISS'))
        return {
            'user_deleted': user_gone,
            'post_reassigned_to': new_author,
            'verdict': verdict,
            'journal_delta': after_j - before_j,
            'gap': st['gap'],
            'state': st['status'].get('state'),
            'transfer': st['status'].get('transfer'),
        }

    out['p6_4a_user_role_and_email_change'] = _run_isolated('p6_4a', lab, base_sql, p6_4a)
    out['p6_4b_user_delete_with_reassign'] = _run_isolated('p6_4b', lab, base_sql, p6_4b)

    # P6-5: CF7 validation failures (3) + weird valid payloads (5) + rapid burst (5).
    def p6_5():
        fields_cls = lab.mods['markdown'].Fields
        # 3 invalid submissions (missing required email / bad email).
        invalid_statuses = []
        for bad_email in ['', 'not-an-email', 'bad@']:
            code, reply = _cf7_submit(lab.url, contact_page, form_id, fields_cls, {
                'your-name': 'Invalid Tester', 'your-email': bad_email, 'probe': 'Must fail validation',
            })
            invalid_statuses.append(reply.get('status') if isinstance(reply, dict) else code)

        j_after_invalid = lab.journal_summary()['counts']['total']
        flamingo_after_invalid = int(lab.wp('eval', "echo array_sum((array) wp_count_posts('flamingo_inbound'));").strip())

        weird_probes = [
            "' OR 1=1; DROP TABLE wp_posts; --",
            "<script>alert('xss')</script><img src=x onerror=alert(1)>",
            "C:\\Windows\\System32\\cmd.exe %20 %E3%81%82",
            "Emoji 🚀👨‍👩‍👧‍👦 \u200bZWSP\u200b\r\nMultiline\nJapanese 日本語",
            "LongText:" + ("A" * 8000),
        ]
        valid_statuses = []
        for idx, probe in enumerate(weird_probes):
            code, reply = _cf7_submit(lab.url, contact_page, form_id, fields_cls, {
                'your-name': f'Weird {idx}', 'your-email': f'weird{idx}@example.invalid', 'probe': probe,
            })
            valid_statuses.append(reply.get('status') if isinstance(reply, dict) else code)

        burst_statuses = []
        for idx in range(5):
            code, reply = _cf7_submit(lab.url, contact_page, form_id, fields_cls, {
                'your-name': f'Burst {idx}', 'your-email': f'burst{idx}@example.invalid', 'probe': f'Burst payload #{idx}',
            })
            burst_statuses.append(reply.get('status') if isinstance(reply, dict) else code)

        entries = lab.journal_entries()
        flamingo_total = int(lab.wp('eval', "echo array_sum((array) wp_count_posts('flamingo_inbound'));").strip())
        recorded_probes = [e['input']['arguments']['fields']['probe'] for e in entries if e['operation'] == 'flamingo-add']
        accepted_weird = [p for p, s in zip(weird_probes, valid_statuses) if s == 'mail_sent']
        lab.construction_action('flush')
        st = lab.preservation_status()
        return {
            'invalid_statuses': invalid_statuses,
            'invalid_not_recorded': j_after_invalid == 0 and flamingo_after_invalid == 0,
            'valid_statuses': valid_statuses,
            'burst_statuses': burst_statuses,
            'flamingo_total': flamingo_total,
            'journal_flamingo_count': len(recorded_probes),
            'accepted_weird_count': len(accepted_weird),
            'accepted_weird_exact_match': recorded_probes[:len(accepted_weird)] == accepted_weird,
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    out['p6_5_cf7_validation_weird_and_burst'] = _run_isolated('p6_5', lab, base_sql, p6_5)

    # P6-6a: 500KB huge broken HTML body + flush.
    def p6_6a():
        c = lab.markdown_client()
        chunk = '<div class="x"><span>Broken &amp; 日本語 🚀\u200b</div><!-- c -->\n'
        huge = chunk * 8000  # ~500 KB
        t0 = time.monotonic()
        c.rest(f'pages/{p_one}', {'content': huge})
        save_ms = round((time.monotonic() - t0) * 1000, 1)
        wp_raw = c.rest(f'pages/{p_one}?context=edit')['content']['raw']
        entries = lab.journal_entries()
        rec_raw = entries[-1]['input']['body'].get('content')
        ft0 = time.monotonic()
        lab.construction_action('flush')
        flush_s = round(time.monotonic() - ft0, 3)
        st = lab.preservation_status()
        return {
            'payload_bytes': len(huge.encode('utf-8')),
            'save_ms': save_ms,
            'flush_seconds': flush_s,
            'journal_matches_wp': rec_raw == wp_raw,
            'journal_matches_input': rec_raw == huge,
            'gap': st['gap'],
            'transfer': st['status'].get('transfer'),
        }

    # P6-6b: Bulk Edit via edit.php (2 published pages set to draft at once).
    def p6_6b():
        c = lab.markdown_client()
        edit_list = c.request('/wp-admin/edit.php?post_type=page')[0].decode(errors='replace')
        m = re.search(r'id="_wpnonce"\s+value="([^"]+)"', edit_list) or re.search(r'name="_wpnonce"\s+value="([^"]+)"', edit_list)
        if not m:
            raise RuntimeError('Could not find bulk-posts nonce on edit.php')
        before_j = lab.journal_summary()['counts']['total']
        qs = urllib.parse.urlencode([
            ('post_type', 'page'),
            ('_wpnonce', m.group(1)),
            ('_wp_http_referer', '/wp-admin/edit.php?post_type=page'),
            ('action', 'edit'),
            ('post[]', str(p_one)),
            ('post[]', str(p_two)),
            ('_status', 'draft'),
            ('bulk_edit', 'Update'),
        ])
        c.request('/wp-admin/edit.php?' + qs)
        st1 = lab.wp('post', 'get', str(p_one), '--field=post_status').strip()
        st2 = lab.wp('post', 'get', str(p_two), '--field=post_status').strip()
        after_j = lab.journal_summary()['counts']['total']
        lab.construction_action('flush')
        st = lab.preservation_status()
        changed = (st1 == 'draft' and st2 == 'draft')
        verdict = 'NO_WP_CHANGE' if not changed else ('RECORDED' if after_j > before_j and not st['gap'] else ('DETECTED_AS_GAP' if st['gap'] else 'SILENT_MISS'))
        return {
            'statuses_after': [st1, st2],
            'verdict': verdict,
            'journal_delta': after_j - before_j,
            'gap': st['gap'],
            'state': st['status'].get('state'),
            'transfer': st['status'].get('transfer'),
        }

    out['p6_6a_huge_500kb_broken_html'] = _run_isolated('p6_6a', lab, base_sql, p6_6a)
    out['p6_6b_bulk_edit_pages'] = _run_isolated('p6_6b', lab, base_sql, p6_6b)

    # P6-7: WordPress revision restore (revision.php?action=restore).
    def p6_7():
        c = lab.markdown_client()
        c.rest(f'pages/{p_one}', {'title': 'Rev 1 Title', 'content': 'Rev 1 Body'})
        c.rest(f'pages/{p_one}', {'title': 'Rev 2 Title', 'content': 'Rev 2 Body'})
        revs = json.loads(lab.wp('eval', f'$r=wp_get_post_revisions({p_one});$out=[];foreach($r as $p)$out[]=["id"=>$p->ID,"title"=>$p->post_title];echo wp_json_encode($out);'))
        target_rev = next((r['id'] for r in revs if r['title'] == 'Rev 1 Title'), None)
        if not target_rev:
            raise RuntimeError(f'Revision for Rev 1 not found: {revs}')
        before_j = lab.journal_summary()['counts']['total']
        rev_html = c.request(f'/wp-admin/revision.php?revision={target_rev}')[0].decode(errors='replace')
        nm = re.search(rf'revision={target_rev}(?:&amp;|&|\\u0026)action=restore(?:&amp;|&|\\u0026)_wpnonce=([a-zA-Z0-9]+)', rev_html)
        if not nm:
            nm = re.search(rf'action=restore(?:&amp;|&|\\u0026)revision={target_rev}(?:&amp;|&|\\u0026)_wpnonce=([a-zA-Z0-9]+)', rev_html)
        if not nm:
            # Fallback to WordPress's standard restore API if UI link format differs.
            lab.wp('--user=' + lab.admin_user, 'eval', f'wp_restore_post_revision({target_rev});')
            method = 'wp_restore_post_revision_api'
        else:
            c.request(f'/wp-admin/revision.php?revision={target_rev}&action=restore&_wpnonce={nm.group(1)}')
            method = 'revision_php_http'
        restored_title = lab.wp('post', 'get', str(p_one), '--field=post_title').strip()
        after_j = lab.journal_summary()['counts']['total']
        lab.construction_action('flush')
        st = lab.preservation_status()
        changed = restored_title == 'Rev 1 Title'
        verdict = 'NO_WP_CHANGE' if not changed else ('RECORDED' if after_j > before_j and not st['gap'] else ('DETECTED_AS_GAP' if st['gap'] else 'SILENT_MISS'))
        return {
            'revisions_found': len(revs),
            'restored_revision_id': target_rev,
            'method': method,
            'restored_title': restored_title,
            'verdict': verdict,
            'journal_delta': after_j - before_j,
            'gap': st['gap'],
            'state': st['status'].get('state'),
            'transfer': st['status'].get('transfer'),
        }

    out['p6_7_revision_restore'] = _run_isolated('p6_7', lab, base_sql, p6_7)
    return out

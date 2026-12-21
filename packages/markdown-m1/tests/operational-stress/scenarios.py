"""Priority-ordered operational stress & misuse simulation scenarios (P1-P4)."""
from concurrent.futures import ThreadPoolExecutor, as_completed
import base64
import hashlib
import json
import re
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

MINIMAL_PNG = base64.b64decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j1xkAAAAASUVORK5CYII='
)


def _http_post_form(client, path: str, data: dict) -> tuple[int, str]:
    encoded = urllib.parse.urlencode(data).encode('utf-8')
    try:
        body, resp = client.request(path, encoded, {'Content-Type': 'application/x-www-form-urlencoded'})
        return getattr(resp, 'status', 200), body.decode(errors='replace')
    except urllib.error.HTTPError as exc:
        return exc.code, exc.read().decode(errors='replace')[:600]


def _cf7_submit_anonymous(base_url: str, page_id: int, form_id: int, fields_cls, probe_text: str) -> tuple[int, dict | str]:
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    markup = opener.open(f'{base_url}/?page_id={page_id}', timeout=30).read().decode(errors='replace')
    controls = fields_cls(markup).values
    pairs = {k: v for k, v in controls.items() if k.startswith('_wpcf7')}
    pairs.update({
        'your-name': 'Stress Visitor',
        'your-email': 'visitor@example.invalid',
        'probe': probe_text,
    })
    boundary = '----OwrStressCF7'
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


def _followup_after_stress(lab) -> dict:
    """Verify whether ordinary WordPress save and flush still behave honestly after stress."""
    c = lab.markdown_client()
    before_j = lab.journal_summary()
    post_ok = False
    post_id = None
    post_err = None
    try:
        created = c.rest('pages', {'title': 'Post-stress independent page', 'content': 'Independent content', 'status': 'publish'})
        post_id = created.get('id')
        post_ok = bool(post_id)
    except Exception as exc:
        post_err = str(exc)

    flush_notice = None
    flush_err = None
    try:
        flush_notice = lab.construction_action('flush')
    except Exception as exc:
        flush_err = str(exc)

    after_j = lab.journal_summary()
    pstatus = lab.preservation_status()
    ui = lab.management_page_text()
    return {
        'independent_save_ok': post_ok,
        'independent_post_id': post_id,
        'independent_save_error': post_err,
        'journal_before': before_j['counts'],
        'journal_after': after_j['counts'],
        'flush_notice': flush_notice,
        'flush_error': flush_err,
        'status_state': pstatus['status'].get('state'),
        'status_transfer': pstatus['status'].get('transfer'),
        'operation_contracts_complete': pstatus['status'].get('operation_contracts_complete'),
        'gap': pstatus['gap'],
        'writer_lock': pstatus['writer_lock'],
        'ui_shows_gap': ('Unrecorded change detected' in ui) or ('未記録の変更を検出' in ui),
        'ui_shows_confirmed': 'Current recorded range is confirmed in storage.' in ui,
    }


# ---------------------------------------------------------------------------
# P1: Concurrency, rapid double-submit, and front-end CF7 collision
# ---------------------------------------------------------------------------
def run_p1_concurrency(lab) -> dict:
    out = {}

    # P1-a: 4 concurrent admin REST page creations x 3 rounds (12 requests).
    lab.initialize_and_protect()
    p1a_clients = [lab.markdown_client() for _ in range(4)]
    p1a_requests = []
    for rnd in range(3):
        barrier = threading.Barrier(4)

        def worker_create(idx: int):
            c = p1a_clients[idx]
            barrier.wait(timeout=15)
            t0 = time.monotonic()
            try:
                res = c.rest('pages', {
                    'title': f'Concurrent Page R{rnd}-W{idx}',
                    'content': f'Body R{rnd}-W{idx}',
                    'status': 'publish',
                })
                return {'round': rnd, 'worker': idx, 'ok': True, 'id': res.get('id'), 'ms': round((time.monotonic() - t0) * 1000, 1)}
            except Exception as exc:
                return {'round': rnd, 'worker': idx, 'ok': False, 'error': str(exc), 'ms': round((time.monotonic() - t0) * 1000, 1)}

        with ThreadPoolExecutor(max_workers=4) as pool:
            futs = [pool.submit(worker_create, i) for i in range(4)]
            for fut in as_completed(futs):
                p1a_requests.append(fut.result())

    wp_pages = int(lab.wp('eval', "echo count(get_posts(['post_type'=>'page','post_status'=>'publish','posts_per_page'=>-1,'s'=>'Concurrent Page']));").strip())
    p1a_status = lab.preservation_status()
    p1a_journal = lab.journal_summary()
    out['p1a_parallel_admin_rest'] = {
        'requests_total': len(p1a_requests),
        'http_succeeded': sum(1 for r in p1a_requests if r['ok']),
        'http_failed': [r for r in p1a_requests if not r['ok']],
        'wp_saved_pages': wp_pages,
        'journal_counts': p1a_journal['counts'],
        'status_state': p1a_status['status'].get('state'),
        'gap': p1a_status['gap'],
        'writer_lock_remaining': p1a_status['writer_lock'],
        'followup': _followup_after_stress(lab),
    }

    # P1-b: Concurrent admin REST edits + anonymous public CF7/Flamingo submissions.
    lab.reset_fresh_site()
    cf7 = lab.cf7_client()
    form_id = cf7.cf7(payload={
        'title': 'Stress Inquiry',
        'locale': 'en_US',
        'form': '[text* your-name]\n[email* your-email]\n[textarea probe]\n[submit "Send"]',
        'additional_settings': 'skip_mail: on',
        'context': 'save',
    })['id']
    admin_c = lab.markdown_client()
    contact_page = admin_c.rest('pages', {
        'title': 'Contact Stress',
        'content': f'[contact-form-7 id="{form_id}"]',
        'status': 'publish',
    })['id']
    target_page = admin_c.rest('pages', {
        'title': 'Editable Target',
        'content': 'Initial body',
        'status': 'publish',
    })['id']
    lab.initialize_and_protect()

    p1b_admins = [lab.markdown_client() for _ in range(2)]
    p1b_events = []
    fields_cls = lab.mods['markdown'].Fields
    for rnd in range(2):
        barrier = threading.Barrier(4)

        def run_admin(idx: int):
            c = p1b_admins[idx]
            barrier.wait(timeout=15)
            t0 = time.monotonic()
            try:
                res = c.rest(f'pages/{target_page}', {'content': f'Updated body R{rnd}-A{idx}'})
                return {'role': 'admin', 'round': rnd, 'idx': idx, 'ok': bool(res.get('id')), 'ms': round((time.monotonic() - t0) * 1000, 1)}
            except Exception as exc:
                return {'role': 'admin', 'round': rnd, 'idx': idx, 'ok': False, 'error': str(exc), 'ms': round((time.monotonic() - t0) * 1000, 1)}

        def run_visitor(idx: int):
            barrier.wait(timeout=15)
            t0 = time.monotonic()
            try:
                code, reply = _cf7_submit_anonymous(lab.url, contact_page, form_id, fields_cls, f'Stress probe R{rnd}-V{idx}')
                ok = code == 200 and isinstance(reply, dict) and reply.get('status') == 'mail_sent'
                return {'role': 'visitor_cf7', 'round': rnd, 'idx': idx, 'ok': ok, 'code': code, 'reply_status': reply.get('status') if isinstance(reply, dict) else reply, 'ms': round((time.monotonic() - t0) * 1000, 1)}
            except Exception as exc:
                return {'role': 'visitor_cf7', 'round': rnd, 'idx': idx, 'ok': False, 'error': str(exc), 'ms': round((time.monotonic() - t0) * 1000, 1)}

        with ThreadPoolExecutor(max_workers=4) as pool:
            futs = [
                pool.submit(run_admin, 0),
                pool.submit(run_admin, 1),
                pool.submit(run_visitor, 0),
                pool.submit(run_visitor, 1),
            ]
            for fut in as_completed(futs):
                p1b_events.append(fut.result())

    flamingo_count = int(lab.wp('eval', "echo array_sum((array) wp_count_posts('flamingo_inbound'));").strip())
    p1b_status = lab.preservation_status()
    p1b_journal = lab.journal_summary()
    out['p1b_admin_plus_public_cf7'] = {
        'events': p1b_events,
        'admin_http_ok': sum(1 for e in p1b_events if e['role'] == 'admin' and e['ok']),
        'visitor_http_ok': sum(1 for e in p1b_events if e['role'] == 'visitor_cf7' and e['ok']),
        'flamingo_saved_count': flamingo_count,
        'journal_counts': p1b_journal['counts'],
        'status_state': p1b_status['status'].get('state'),
        'gap': p1b_status['gap'],
        'followup': _followup_after_stress(lab),
    }

    # P1-c: Two browser tabs submitting post.php (editpost) for the exact same page simultaneously.
    lab.reset_fresh_site()
    c0 = lab.markdown_client()
    same_page = c0.rest('pages', {'title': 'Two-Tab Original', 'content': 'Base', 'status': 'publish'})['id']
    lab.initialize_and_protect()

    c1 = lab.markdown_client()
    c2 = lab.markdown_client()
    f1 = lab.mods['markdown'].Fields(c1.request(f'/wp-admin/post.php?post={same_page}&action=edit')[0].decode(errors='replace')).values
    f2 = lab.mods['markdown'].Fields(c2.request(f'/wp-admin/post.php?post={same_page}&action=edit')[0].decode(errors='replace')).values
    barrier = threading.Barrier(2)

    def submit_tab(client, fields, title_text):
        barrier.wait(timeout=15)
        t0 = time.monotonic()
        code, _ = _http_post_form(client, '/wp-admin/post.php', {
            'action': 'editpost',
            'post_ID': str(same_page),
            'post_type': 'page',
            'post_title': title_text,
            'content': 'Body for ' + title_text,
            'post_status': 'publish',
            '_wpnonce': fields['_wpnonce'],
        })
        return {'title': title_text, 'http_code': code, 'ms': round((time.monotonic() - t0) * 1000, 1)}

    with ThreadPoolExecutor(max_workers=2) as pool:
        r1 = pool.submit(submit_tab, c1, f1, 'Tab-A-Title')
        r2 = pool.submit(submit_tab, c2, f2, 'Tab-B-Title')
        tab_results = [r1.result(), r2.result()]

    final_title = lab.wp('post', 'get', str(same_page), '--field=post_title').strip()
    p1c_status = lab.preservation_status()
    p1c_journal = lab.journal_summary()
    out['p1c_two_tab_same_post_edit'] = {
        'tabs': tab_results,
        'wp_final_title': final_title,
        'journal_counts': p1c_journal['counts'],
        'status_state': p1c_status['status'].get('state'),
        'gap': p1c_status['gap'],
        'followup': _followup_after_stress(lab),
    }
    return out


# ---------------------------------------------------------------------------
# P2: Non-admin and non-standard-editor paths (silent-miss / gap detection)
# ---------------------------------------------------------------------------
def run_p2_alternate_paths(lab) -> dict:
    # Prepare one clean baseline with an existing published page, table, attachment,
    # editor user, and subscriber user; snapshot DB + synthetic objects once and
    # restore before every subcase (~0.3s each) for strict isolation.
    admin = lab.markdown_client()
    base_page = admin.rest('pages', {'title': 'Baseline Public Page', 'content': 'Original text', 'status': 'publish'})['id']
    img_resp = admin.request(
        '/?rest_route=/wp/v2/media',
        MINIMAL_PNG,
        {
            'X-WP-Nonce': admin.nonce,
            'Content-Type': 'image/png',
            'Content-Disposition': 'attachment; filename="baseline-photo.png"',
        },
    )
    base_media = json.loads(img_resp[0])
    media_id = base_media['id']
    media_url = base_media['source_url']
    ref_page = admin.rest('pages', {
        'title': 'Page Referencing Media',
        'content': f'<p>Ref:</p><img src="{media_url}" alt="base" />',
        'status': 'publish',
    })['id']

    tp = lab.tablepress_client()
    table_id = tp.import_table({
        'name': 'Baseline Table',
        'description': 'Stress P2',
        'data': [['ColA', 'ColB'], ['1', '2']],
        'options': {'table_head': 1, 'table_foot': 0, 'use_datatables': False},
        'visibility': {'rows': [1, 1], 'columns': [1, 1]},
    })

    editor_id = int(lab.wp('user', 'create', 'site_editor', 'editor@example.invalid', '--role=editor', '--user_pass=editor-only-123', '--porcelain').strip())
    sub_id = int(lab.wp('user', 'create', 'member_sub', 'sub@example.invalid', '--role=subscriber', '--user_pass=sub-only-123', '--porcelain').strip())

    lab.initialize_and_protect()

    # Take clean snapshot after initial save + protection ON.
    base_sql = lab.db_dump()
    lab.exec_sh('rm -rf /tmp/p2-base-objects /tmp/p2-base-uploads && cp -a /tmp/construction-objects /tmp/p2-base-objects && cp -a /var/www/html/wp-content/uploads /tmp/p2-base-uploads')

    def restore_base():
        lab.exec_sh('rm -f /tmp/owr-stress-disable-plugin /tmp/owr-stress-store-fail /tmp/owr-stress-store-delay-ms')
        lab.db_restore(base_sql)
        lab.exec_sh('rm -rf /tmp/construction-objects /var/www/html/wp-content/uploads && cp -a /tmp/p2-base-objects /tmp/construction-objects && cp -a /tmp/p2-base-uploads /var/www/html/wp-content/uploads && chown -R www-data:www-data /tmp/construction-objects /var/www/html/wp-content/uploads')

    def evaluate_case(label: str, action_fn):
        restore_base()
        before_j = lab.journal_summary()['counts']['total']
        before_gap = lab.preservation_status()['gap']
        try:
            detail = action_fn()
        except Exception as exc:
            return {'label': label, 'verdict': 'HARNESS_ERROR', 'error': str(exc)}
        after_j = lab.journal_summary()['counts']['total']
        st_before_flush = lab.preservation_status()
        flush_notice = None
        flush_error = None
        try:
            flush_notice = lab.construction_action('flush')
        except Exception as exc:
            flush_error = str(exc)
        st_after = lab.preservation_status()
        ui = lab.management_page_text()
        gap_detected = st_after['gap'] is not None
        recorded = after_j > before_j
        wp_changed = bool(detail.get('wp_changed'))
        if not wp_changed:
            verdict = 'NO_WP_CHANGE'
        elif recorded and not gap_detected:
            verdict = 'RECORDED'
        elif gap_detected:
            verdict = 'DETECTED_AS_GAP'
        else:
            verdict = 'SILENT_MISS'
        return {
            'label': label,
            'verdict': verdict,
            'wp_changed': wp_changed,
            'detail': detail,
            'journal_delta': after_j - before_j,
            'gap_before': before_gap,
            'gap_after': st_after['gap'],
            'state_before_flush': st_before_flush['status'].get('state'),
            'state_after_flush': st_after['status'].get('state'),
            'transfer_after_flush': st_after['status'].get('transfer'),
            'operation_contracts_complete': st_after['status'].get('operation_contracts_complete'),
            'flush_notice': flush_notice,
            'flush_error': flush_error,
            'ui_shows_confirmed': 'Current recorded range is confirmed in storage.' in ui,
            'ui_shows_gap': ('Unrecorded change detected' in ui) or ('未記録の変更を検出' in ui),
        }

    results = {}

    # P2-1: Non-admin Editor publishes a new post via REST.
    def p2_1_editor_publish():
        ed = lab.markdown_client('site_editor', 'editor-only-123')
        created = ed.rest('posts', {'title': 'Editor Published Post', 'content': 'By non-admin editor', 'status': 'publish'})
        pid = created.get('id')
        status = lab.wp('post', 'get', str(pid), '--field=post_status').strip()
        return {'wp_changed': status == 'publish', 'post_id': pid, 'post_status': status}

    results['p2_1_editor_publish'] = evaluate_case('Editor publishes new post', p2_1_editor_publish)

    # P2-2: Admin Quick Edit (admin-ajax.php action=inline-save) on published page.
    def p2_2_quick_edit():
        c = lab.markdown_client()
        edit_list = c.request('/wp-admin/edit.php?post_type=page')[0].decode(errors='replace')
        m = re.search(r'id="_inline_edit"\s+value="([^"]+)"', edit_list) or re.search(r'name="_inline_edit"\s+value="([^"]+)"', edit_list)
        if not m:
            raise RuntimeError('Could not find _inline_edit nonce on edit.php')
        code, body = _http_post_form(c, '/wp-admin/admin-ajax.php', {
            'action': 'inline-save',
            '_inline_edit': m.group(1),
            'post_ID': str(base_page),
            'post_type': 'page',
            'post_view': 'list',
            'screen': 'edit-page',
            'post_title': 'Quick-Edited Page Title',
            'post_name': 'baseline-public-page',
            '_status': 'publish',
        })
        new_title = lab.wp('post', 'get', str(base_page), '--field=post_title').strip()
        return {'wp_changed': new_title == 'Quick-Edited Page Title', 'http_code': code, 'new_title': new_title}

    results['p2_2_quick_edit'] = evaluate_case('Admin Quick Edit (inline-save)', p2_2_quick_edit)

    # P2-3a: Admin moves published page to Trash via normal edit.php link.
    def p2_3a_trash_page():
        c = lab.markdown_client()
        edit_list = c.request('/wp-admin/edit.php?post_type=page')[0].decode(errors='replace')
        m = re.search(rf'post\.php\?post={base_page}&amp;action=trash&amp;_wpnonce=([a-zA-Z0-9]+)', edit_list)
        if not m:
            raise RuntimeError('Could not find trash link nonce')
        c.request(f'/wp-admin/post.php?post={base_page}&action=trash&_wpnonce={m.group(1)}')
        st = lab.wp('post', 'get', str(base_page), '--field=post_status').strip()
        return {'wp_changed': st == 'trash', 'post_status': st}

    results['p2_3a_trash_page'] = evaluate_case('Admin moves published page to trash', p2_3a_trash_page)

    # P2-4: Scheduled (future) post automatically published when due (WP-Cron callback).
    def p2_4_scheduled_publish():
        c = lab.markdown_client()
        future_post = c.rest('posts', {
            'title': 'Scheduled Auto-Publish Post',
            'content': 'Scheduled body',
            'status': 'future',
            'date_gmt': '2030-01-01T00:00:00',
        })['id']
        # Simulate time passing so the scheduled post is due, then invoke WordPress's
        # standard WP-Cron publish function (check_and_publish_future_post).
        lab.wp('eval', f'global $wpdb;$wpdb->update($wpdb->posts,["post_date"=>"2020-01-01 00:00:00","post_date_gmt"=>"2020-01-01 00:00:00"],["ID"=>{future_post}]);clean_post_cache({future_post});check_and_publish_future_post({future_post});')
        st = lab.wp('post', 'get', str(future_post), '--field=post_status').strip()
        return {'wp_changed': st == 'publish', 'post_id': future_post, 'post_status': st}

    results['p2_4_scheduled_publish'] = evaluate_case('Scheduled post published by WP-Cron callback', p2_4_scheduled_publish)

    # P2-5a: TablePress delete table via normal admin action URL.
    def p2_5a_tablepress_delete():
        c = lab.markdown_client()
        tp_list = c.request('/wp-admin/admin.php?page=tablepress')[0].decode(errors='replace')
        m = re.search(rf'admin-post\.php\?action=tablepress_delete_table&amp;item={re.escape(str(table_id))}&amp;_wpnonce=([a-zA-Z0-9]+)', tp_list)
        if not m:
            # Fallback to TablePress's standard model delete inside booted WordPress request.
            exists_after = lab.wp('eval', f'$m=TablePress::load_model("table");$m->delete("{table_id}");echo $m->table_exists("{table_id}")?"yes":"no";').strip()
            return {'wp_changed': exists_after == 'no', 'method': 'tablepress_model_delete', 'exists_after': exists_after}
        c.request(f'/wp-admin/admin-post.php?action=tablepress_delete_table&item={table_id}&_wpnonce={m.group(1)}')
        exists_after = lab.wp('eval', f'$m=TablePress::load_model("table");echo $m->table_exists("{table_id}")?"yes":"no";').strip()
        return {'wp_changed': exists_after == 'no', 'method': 'admin_post_http', 'exists_after': exists_after}

    results['p2_5a_tablepress_delete'] = evaluate_case('TablePress table deletion', p2_5a_tablepress_delete)

    # P2-5b: TablePress change table ID via TablePress standard model method.
    def p2_5b_tablepress_change_id():
        new_id = '99'
        res = lab.wp('eval', f'$m=TablePress::load_model("table");$r=$m->change_table_id("{table_id}","{new_id}");echo wp_json_encode(["ok"=>!is_wp_error($r),"old_exists"=>$m->table_exists("{table_id}"),"new_exists"=>$m->table_exists("{new_id}")]);')
        info = json.loads(res)
        return {'wp_changed': bool(info.get('ok') and info.get('new_exists') and not info.get('old_exists')), **info}

    results['p2_5b_tablepress_change_id'] = evaluate_case('TablePress table ID change', p2_5b_tablepress_change_id)

    # P2-6: Delete a subscriber user via normal WP admin user deletion flow.
    def p2_6_user_delete():
        c = lab.markdown_client()
        users_page = c.request('/wp-admin/users.php')[0].decode(errors='replace')
        m = re.search(rf'users\.php\?action=delete&amp;user={sub_id}&amp;_wpnonce=([a-zA-Z0-9]+)', users_page)
        method = 'users_php_http'
        if m:
            confirm_page = c.request(f'/wp-admin/users.php?action=delete&user={sub_id}&_wpnonce={m.group(1)}')[0].decode(errors='replace')
            nonce_m = re.search(r'name="_wpnonce"\s+value="([^"]+)"', confirm_page)
            if nonce_m:
                _http_post_form(c, '/wp-admin/users.php', {
                    'action': 'dodelete',
                    'users[]': str(sub_id),
                    '_wpnonce': nonce_m.group(1),
                    '_wp_http_referer': '/wp-admin/users.php',
                    'delete_option': 'delete',
                    'submit': 'Confirm Deletion',
                })
        exists = lab.wp('eval', f'echo get_userdata({sub_id}) ? "yes" : "no";').strip()
        if exists == 'yes':
            # Fall back to WordPress's standard user deletion API inside booted WP.
            lab.wp('eval', f'require_once ABSPATH."wp-admin/includes/user.php"; wp_delete_user({sub_id});')
            method = 'wp_delete_user_api'
            exists = lab.wp('eval', f'echo get_userdata({sub_id}) ? "yes" : "no";').strip()
        return {'wp_changed': exists == 'no', 'method': method, 'deleted_user_id': sub_id, 'exists_after': exists}

    results['p2_6_user_delete'] = evaluate_case('Admin deletes subscriber user via users.php', p2_6_user_delete)

    # P2-7: Delete referenced media attachment directly via Media Library (wp_delete_attachment).
    def p2_7_delete_referenced_media():
        c = lab.markdown_client()
        # Check attachment edit page for the standard permanent-delete link first.
        edit_page = c.request(f'/wp-admin/post.php?post={media_id}&action=edit')[0].decode(errors='replace')
        m = re.search(rf'post\.php\?action=delete&amp;post={media_id}&amp;_wpnonce=([a-zA-Z0-9]+)', edit_page)
        if not m:
            m = re.search(rf'post\.php\?post={media_id}&amp;action=delete&amp;_wpnonce=([a-zA-Z0-9]+)', edit_page)
        if m:
            c.request(f'/wp-admin/post.php?action=delete&post={media_id}&_wpnonce={m.group(1)}')
            method = 'admin_post_delete_link'
        else:
            lab.wp('eval', f'wp_delete_attachment({media_id}, true);')
            method = 'wp_delete_attachment_api'
        exists = lab.wp('eval', f'echo get_post({media_id}) ? "yes" : "no";').strip()
        return {'wp_changed': exists == 'no', 'method': method, 'deleted_media_id': media_id, 'referenced_by_page': ref_page, 'exists_after': exists}

    results['p2_7_delete_referenced_media'] = evaluate_case('Admin deletes referenced image via Media Library', p2_7_delete_referenced_media)

    # P2-8: Resilience plugin temporarily disabled while protection=ON, page edited, then re-enabled.
    def p2_8_plugin_temporarily_disabled():
        lab.exec_sh('touch /tmp/owr-stress-disable-plugin')
        try:
            c = lab.markdown_client()
            c.rest(f'pages/{base_page}', {'title': 'Edited While Plugin Disabled', 'content': 'Unobserved edit'})
        finally:
            lab.exec_sh('rm -f /tmp/owr-stress-disable-plugin')
        new_title = lab.wp('post', 'get', str(base_page), '--field=post_title').strip()
        return {'wp_changed': new_title == 'Edited While Plugin Disabled', 'new_title': new_title}

    results['p2_8_plugin_temporarily_disabled'] = evaluate_case('Edit published page while Resilience is temporarily disabled', p2_8_plugin_temporarily_disabled)

    # MU fixture bypasses the normal plugin loader. Exercise its registered
    # deactivation callback separately, retaining the no-hook control above.
    def p2_8_deactivation_event():
        lab.wp('eval', "do_action('deactivate_'.plugin_basename('/tmp/product/ozeki-wordpress-resilience.php'),false);")
        return p2_8_plugin_temporarily_disabled()

    results['p2_8_deactivation_event'] = evaluate_case('Deactivation hook, then unmonitored edit', p2_8_deactivation_event)

    silent_misses = [k for k, v in results.items() if v['verdict'] == 'SILENT_MISS']
    detected_gaps = [k for k, v in results.items() if v['verdict'] == 'DETECTED_AS_GAP']
    recorded_ops = [k for k, v in results.items() if v['verdict'] == 'RECORDED']
    return {
        'summary': {
            'total_subcases': len(results),
            'silent_misses': silent_misses,
            'detected_as_gap': detected_gaps,
            'recorded': recorded_ops,
        },
        'subcases': results,
    }


# ---------------------------------------------------------------------------
# P3: Journal scaling under 200+ accumulated operations & multiple 1MB uploads
# ---------------------------------------------------------------------------
def run_p3_journal_scaling(lab) -> dict:
    lab.initialize_and_protect()
    c = lab.markdown_client()
    page_id = c.rest('pages', {'title': 'Scaling Page', 'content': 'Init', 'status': 'publish'})['id']

    # Build a valid 1 MiB PNG payload (padded after IEND; WP accepts PNG header).
    one_mb_png = MINIMAL_PNG + (b'\x00' * (1024 * 1024 - len(MINIMAL_PNG)))

    checkpoints = []
    recent_save_ms = []
    total_ops_attempted = 0
    failure = None

    def measure_checkpoint(step_label: str, do_flush: bool):
        php_metrics = json.loads(lab.wp(
            'eval',
            r"""
            global $wpdb;
            $t0 = microtime(true);
            $j = OzekiResilience\M1\ConstructionJournal::read();
            $read_ms = (microtime(true) - $t0) * 1000;
            $peak_mb = memory_get_peak_usage(true) / (1024 * 1024);
            $row = $wpdb->get_row("SELECT COUNT(*) AS cnt, COALESCE(SUM(OCTET_LENGTH(option_value)),0) AS bytes FROM {$wpdb->options} WHERE option_name LIKE 'ozeki_resilience%'", ARRAY_A);
            echo wp_json_encode([
                'journal_count' => count($j['entries']),
                'read_ms' => round($read_ms, 2),
                'php_peak_mb' => round($peak_mb, 2),
                'options_count' => (int) $row['cnt'],
                'options_mb' => round(((int) $row['bytes']) / (1024 * 1024), 2),
            ]);
            """,
        ))
        ui_t0 = time.monotonic()
        ui_status = 200
        try:
            c.request('/wp-admin/tools.php?page=ozeki-construction')
        except urllib.error.HTTPError as exc:
            ui_status = exc.code
        ui_ms = round((time.monotonic() - ui_t0) * 1000, 1)

        flush_info = None
        if do_flush:
            ft0 = time.monotonic()
            try:
                notice = lab.construction_action('flush')
                flush_info = {'ok': notice == 'confirmed', 'notice': notice, 'seconds': round(time.monotonic() - ft0, 3)}
            except Exception as exc:
                flush_info = {'ok': False, 'error': str(exc), 'seconds': round(time.monotonic() - ft0, 3)}

        sample = recent_save_ms[-5:] if recent_save_ms else [0.0]
        checkpoints.append({
            'step': step_label,
            'avg_save_ms_last5': round(sum(sample) / len(sample), 1),
            'max_save_ms_last5': round(max(sample), 1),
            'admin_ui_status': ui_status,
            'admin_ui_ms': ui_ms,
            'flush': flush_info,
            **php_metrics,
        })

    try:
        for i in range(1, 201):
            t0 = time.monotonic()
            c.rest(f'pages/{page_id}', {
                'title': f'Scaling Page Rev {i}',
                'content': f'Scaling iteration {i}: ' + ('word ' * 80),
            })
            recent_save_ms.append((time.monotonic() - t0) * 1000)
            total_ops_attempted += 1

            if i % 25 == 0:
                # Upload one 1 MiB image at each 25-operation milestone (8 MiB total across 200 ops).
                ut0 = time.monotonic()
                c.request(
                    '/?rest_route=/wp/v2/media',
                    one_mb_png,
                    {
                        'X-WP-Nonce': c.nonce,
                        'Content-Type': 'image/png',
                        'Content-Disposition': f'attachment; filename="scale-{i}.png"',
                    },
                )
                upload_ms = round((time.monotonic() - ut0) * 1000, 1)
                total_ops_attempted += 1
                measure_checkpoint(f'ops_{i}_plus_media', do_flush=(i % 50 == 0))
                checkpoints[-1]['media_1mb_upload_ms'] = upload_ms
    except Exception as exc:
        failure = {'at_ops_attempted': total_ops_attempted, 'error': str(exc)}

    journal_readable_after = True
    final_status = None
    try:
        final_status = lab.preservation_status()
    except Exception as exc:
        journal_readable_after = False
        final_status = {'error': str(exc)}

    return {
        'total_ops_attempted': total_ops_attempted,
        'failure': failure,
        'journal_readable_after': journal_readable_after,
        'final_state': final_status['status'].get('state') if isinstance(final_status, dict) and 'status' in final_status else final_status,
        'final_transfer': final_status['status'].get('transfer') if isinstance(final_status, dict) and 'status' in final_status else None,
        'final_gap': final_status.get('gap') if isinstance(final_status, dict) else None,
        'checkpoints': checkpoints,
    }


# ---------------------------------------------------------------------------
# P4: Stuck lock, transient storage outage + delay, and malformed/edge inputs
# ---------------------------------------------------------------------------
def run_p4_fault_and_misuse(lab) -> dict:
    out = {}

    # Exit inside the critical section without running its finally clause.
    lab.wp('eval', r"OzekiResilience\M1\ConstructionJournal::exclusive(static function(){echo 'held';exit;});")
    out['p4_session_release'] = lab.wp('eval', r"echo OzekiResilience\M1\ConstructionJournal::exclusive(static fn()=>'released');").strip()

    # P4-a: Stuck journal writer lock (simulates PHP SIGKILL / OOM before finally).
    lab.initialize_and_protect()
    lab.wp('eval', "add_option(OzekiResilience\\M1\\ConstructionOperations::KEY.'_lock','simulated-dead-worker-uuid','',false);")
    c = lab.markdown_client()
    wp_save_ok = False
    saved_id = None
    try:
        res = c.rest('pages', {'title': 'Saved Under Stuck Lock', 'content': 'Must not HTTP 500', 'status': 'publish'})
        saved_id = res.get('id')
        wp_save_ok = bool(saved_id)
    except Exception as exc:
        wp_save_ok = False
        saved_id = str(exc)

    st = lab.preservation_status()
    ui = lab.management_page_text()
    out['p4a_stuck_writer_lock'] = {
        'wp_ordinary_save_ok': wp_save_ok,
        'saved_id_or_error': saved_id,
        'status_state': st['status'].get('state'),
        'gap': st['gap'],
        'writer_lock_still_present': st['writer_lock'] is not None,
        'ui_shows_busy_or_gap': (
            ('Recording is running or was interrupted' in ui)
            or ('Unrecorded change detected' in ui)
        ),
    }

    # P4-b: Transient S3 failure (503) + continuous editing during outage -> delayed recovery flush.
    lab.reset_fresh_site()
    lab.initialize_and_protect()
    c = lab.markdown_client()
    p1 = c.rest('pages', {'title': 'Before Outage', 'content': 'Body 1', 'status': 'publish'})['id']
    lab.exec_sh('touch /tmp/owr-stress-store-fail')
    outage_notice = lab.construction_action('flush')
    p2 = c.rest('pages', {'title': 'During Outage', 'content': 'Body 2', 'status': 'publish'})['id']
    st_during = lab.preservation_status()
    lab.exec_sh('rm -f /tmp/owr-stress-store-fail && echo 250 > /tmp/owr-stress-store-delay-ms')
    recovered_notice = lab.construction_action('flush')
    lab.exec_sh('rm -f /tmp/owr-stress-store-delay-ms')
    st_after = lab.preservation_status()
    attempt_states = [a.get('state') for a in st_after.get('attempts', [])]
    out['p4b_transient_storage_outage'] = {
        'outage_flush_notice': outage_notice,
        'save_during_outage_ok': bool(p2),
        'state_during_outage': st_during['status'].get('transfer'),
        'recovered_flush_notice': recovered_notice,
        'state_after_recovery': st_after['status'].get('transfer'),
        'confirmed_through': st_after['status'].get('confirmed_through'),
        'recorded_count': st_after['status'].get('count'),
        'attempt_states_retained': attempt_states,
        'earlier_failure_retained': 'failed' in attempt_states and 'succeeded' in attempt_states,
        'gap': st_after['gap'],
    }

    # P4-c: Edge / weird user inputs (empty title, emoji, ZWJ, script-like text, bad nonce).
    lab.reset_fresh_site()
    lab.initialize_and_protect()
    c = lab.markdown_client()
    weird_content = (
        "日本語テスト 🚀👨‍👩‍👧‍👦 \u200bZeroWidth\u200b\n"
        "C:\\path\\to\\file &amp; %20 %E3%81%82\n"
        "<code>&lt;script&gt;alert('x')&lt;/script&gt;</code>\n"
        "<!-- comment -->"
    )
    weird_page = c.rest('pages', {'title': '', 'content': weird_content, 'status': 'publish'})['id']
    j_before_bad = lab.journal_summary()['counts']['total']
    # Send forged/expired nonce to post.php -> must be rejected and NOT recorded.
    bad_code, _ = _http_post_form(c, '/wp-admin/post.php', {
        'action': 'editpost',
        'post_ID': str(weird_page),
        'post_type': 'page',
        'post_title': 'Forged Nonce Title',
        'content': 'Forged body',
        'post_status': 'publish',
        '_wpnonce': 'deadbeef00',
    })
    j_after_bad = lab.journal_summary()['counts']['total']
    recorded_content = lab.wp(
        'eval',
        r"""
        $entries = OzekiResilience\M1\ConstructionJournal::read()['entries'];
        $last = end($entries);
        echo wp_json_encode([
            'state' => $last['state'] ?? null,
            'title' => $last['input']['body']['title'] ?? null,
            'content' => $last['input']['body']['content'] ?? null,
        ]);
        """,
    )
    rec = json.loads(recorded_content)
    wp_content = c.rest(f'pages/{weird_page}?context=edit')['content']['raw']
    out['p4c_weird_inputs_and_bad_nonce'] = {
        'empty_title_saved': rec['title'] == '',
        'content_exact_match_with_wp': rec['content'] == wp_content,
        'content_exact_match_with_input': rec['content'] == weird_content,
        'bad_nonce_http_code': bad_code,
        'bad_nonce_not_recorded': j_after_bad == j_before_bad,
        'gap': lab.preservation_status()['gap'],
    }
    return out

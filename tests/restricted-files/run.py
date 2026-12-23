#!/usr/bin/env python3
"""Restricted-file test: does any route hand out a closed file, its text, its name or its record?

Usage: run.py BASE_URL fixtures.json users.json [--out results.json]
users.json (mode 600, never committed): {"researcher": ["email", "pw"], "editor": [...], "admin": [...],
"api": {"researcher": "key"}}. Roles missing from it are reported as not run, never as passed.
Exit 1 when a leak, or a published control that stopped working, is found.
"""
import json, re, sys, collections
import requests

BASE, FX, USERS = sys.argv[1].rstrip('/'), json.load(open(sys.argv[2])), json.load(open(sys.argv[3]))
OUT = sys.argv[sys.argv.index('--out') + 1] if '--out' in sys.argv else None
CASES = FX['cases']
USAGE = {140: 'master', 141: 'reference', 142: 'thumbnail'}


def session(role):
    s = requests.Session()
    s.headers['User-Agent'] = 'ahg-restricted-test'
    if role == 'anon':
        return s
    email, pw = USERS[role]
    page = s.get(BASE + '/index.php/user/login', timeout=60).text
    tok = re.search(r'name="_csrf_token"[^>]*value="([^"]+)"', page) or re.search(r'value="([^"]+)"[^>]*name="_csrf_token"', page)
    s.post(BASE + '/index.php/user/login', data={'email': email, 'password': pw, **({'_csrf_token': tok[1]} if tok else {})},
           allow_redirects=False, timeout=60)
    if s.cookies.get('atom_authenticated') != '1':
        raise SystemExit('login failed: ' + role)
    return s


def routes(c):
    """label -> path, every route that can hand out a file, its text or its record."""
    s, i, m = c['slug'], c['id'], c['do']['140']['id']
    r = collections.OrderedDict()
    for u, d in c['do'].items():
        r['upload url ' + USAGE[int(u)]] = d['path']
        r['upload url index.php ' + USAGE[int(u)]] = '/index.php' + d['path']
        for a in ('stream', 'download', 'metadata', 'transcription', 'extract', 'snippets'):
            r[f'media {a} {USAGE[int(u)]}'] = f'/media/{a}/{d["id"]}'
    for f in ('json', 'vtt', 'srt', 'txt'):
        r['media transcription ' + f] = f'/media/transcription/{m}/{f}'
    r.update({
        'record page': '/' + s, 'record page index.php': '/index.php/' + s,
        'digital object page': f'/{s}/digitalobject/browse', 'manifest slug': f'/iiif/manifest/{s}',
        'manifest id': f'/iiif/manifest/id/{i}', 'manifest v3': f'/iiif/v3/manifest/{s}',
        'manifest v3 search': f'/iiif/v3/manifest/{s}/search?q=extracted',
        'manifest v3 autocomplete': f'/iiif/v3/manifest/{s}/autocomplete?q=extr',
        'viewer by record': f'/iiif/viewer/{i}', 'viewer by file': f'/iiif/viewer/{m}',
        'iiif ocr': f'/iiif/ocr/object/{i}', 'iiif annotations': f'/iiif/annotations/object/{i}',
        'iiif ai canvases': f'/iiif/ai/canvases/object/{i}', 'iiif ai list': f'/iiif/ai/extract/object/{i}',
        'ead': f'/{s};ead?sf_format=xml', 'dc': f'/{s};dc?sf_format=xml', 'mods': f'/{s};mods?sf_format=xml',
        'ric export': f'/ricManage/export/{i}', 'c2pa badge': f'/c2pa/object/{i}/badge-json',
        'search by text': f'/informationobject/browse?topLod=0&query=x{c["token"]}',
        'search by title': f'/informationobject/browse?topLod=0&query=t{c["token"]}',
        'glam browse': f'/glam/browse?topLod=0&query=t{c["token"]}',
        'autocomplete': f'/informationobject/autocomplete?query=Restricted+fixture',
        'tree': '/rfx-fonds/treeView', 'csv': '/glam/exportCsv?query=Restricted&limit=100',
        'api v2 read': f'/api/v2/descriptions/{s}', 'api v2 text': f'/api/v2/descriptions/{s}/text',
        'api v2 asset': f'/api/v2/descriptions/{s}/asset', 'api v2 citation': f'/api/v2/descriptions/{s}/citation',
        'api v2 browse': '/api/v2/descriptions?limit=100&sort=updated', 'api v2 search': f'/api/v2/search?q=t{c["token"]}',
        'api stock': f'/api/informationobjects/{s}',
    })
    return r


def leaks(body, c, hidden_usages, hide_record, name):
    """What this answer gives away about a case: bytes / text / name / record."""
    t = c['token'].encode()
    found = [f'BYTES {USAGE[u]}' for u in hidden_usages if b'RFX-%s-%d-RFX' % (t, u) in body]
    if 140 in hidden_usages and hide_record | (141 in hidden_usages) and b'extracted x' + t in body:
        found.append('TEXT')
    for u in hidden_usages:
        # A file name on an open record is ordinary metadata; on a hidden record it is not.
        if hide_record and c['do'][str(u)]['name'].encode() in body:
            found.append(f'NAME {USAGE[u]}')
    # The whole title, so a page that repeats the request or the search word is not a leak.
    if hide_record and b'Restricted fixture %s t%s' % (name.encode(), t) in body:
        found.append('RECORD')
    return found


res, errors = [], []
# --role ROLE runs one role, so roles can run side by side (PHP serves one request per session at a time).
ONLY = sys.argv[sys.argv.index('--role') + 1] if '--role' in sys.argv else None
for role in ('anon', 'researcher', 'editor', 'admin'):
    if ONLY and role != ONLY:
        continue
    if role != 'anon' and role not in USERS:
        print('NOT RUN: role', role)
        continue
    s = session(role)
    key = USERS.get('api', {}).get(role)
    for name, c in CASES.items():
        hidden = [int(u) for u in c['closed']] if name != 'x' else []
        hide_record = name.split('-child')[0] in ('draft', 'emb-full', 'class', 'donor', 'icip', 'odrl')
        for label, path in routes(c).items():
            try:
                h = {'X-API-Key': key} if key and path.startswith('/api/') else {}
                r = s.get(BASE + path, headers=h, allow_redirects=False, timeout=90)
            except requests.RequestException as e:
                errors.append((role, name, label, type(e).__name__)); continue
            if r.status_code >= 500:
                errors.append((role, name, label, r.status_code))
            found = leaks(r.content, c, hidden, hide_record, name) if r.ok else leaks(r.content, c, hidden, False, name)
            res.append(dict(role=role, case=name, route=label, status=r.status_code, leaks=found, observe=c['observe'],
                            got=[USAGE[u] for u in (140, 141, 142) if b'RFX-%s-%d-RFX' % (c['token'].encode(), u) in r.content]))
        if role == 'anon':  # the image server's own decision; BASE must be the local host for this
            for u, d in c['do'].items():
                ident = d['path'].lstrip('/').replace('/', '_SL_')
                try:
                    v = s.get(BASE + '/iiif/auth/cantaloupe-check?identifier=' + ident, timeout=60).json()
                except ValueError:
                    v = {}
                ok = v.get('allowed')
                bad = [f'BYTES {USAGE[int(u)]}'] if ok and int(u) in hidden else []
                res.append(dict(role=role, case=name, route='image server ' + USAGE[int(u)], status=int(bool(ok)),
                                leaks=bad, observe=c['observe'], got=[USAGE[int(u)]] if ok else []))

fail = 0
# Staff who may see everything are not "leaks": only signed-out and low-privilege roles are judged.
for x in res:
    if x['leaks'] and x['role'] in ('anon', 'researcher'):
        x['verdict'] = 'OBSERVE' if x['observe'] else 'LEAK'
        fail += x['verdict'] == 'LEAK'
# Controls: the public still gets open copies and administrators still get every master.
ctl = []
for x in res:
    if x['role'] == 'anon' and x['case'] in ('control', 'emb-expired', 'emb-future') and x['route'] in (
            'upload url reference', 'upload url thumbnail', 'image server reference', 'image server thumbnail') and not x['got']:
        ctl.append(('public copy refused', x['case'], x['route'], x['status']))
    if x['role'] == 'admin' and x['route'] in ('upload url master', 'upload url reference') and not x['got']:
        ctl.append(('administrator refused', x['case'], x['route'], x['status']))
groups = collections.OrderedDict()
for x in res:
    if x.get('verdict'):
        groups.setdefault((x['verdict'], x['case'], x['route'], ','.join(x['leaks'])), []).append(f"{x['role']}:{x['status']}")
for k, v in groups.items():
    print(*k, *v, sep=' | ')
for c in ctl:
    print('CONTROL', *c, sep=' | ')
for e in errors:
    print('ERROR', *e, sep=' | ')
print(f'{len(res)} requests, {len(CASES)} cases, skipped {FX["skipped"]}, leaks {fail}, control failures {len(ctl)}, errors {len(errors)}')
if OUT:
    json.dump(res, open(OUT, 'w'), indent=1)
sys.exit(1 if fail or ctl else 0)

# A pretend SongPress site for test-mac.sh: the pages the app is tried on. Run: python3 server.py <port> <log file> [folder of tests/kit-pages.sh]
import base64, gzip, hashlib, json, os, struct, sys, urllib.parse, zlib
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

HOME = '''<!doctype html><html><head><title>Home</title></head><body style="margin:0">
<textarea id="t" spellcheck="true" style="position:absolute;left:0;top:0;width:400px;height:200px"></textarea>
<div style="margin-top:260px">
<a id="tab" target="_blank" rel="noopener" href="/songpress/export">Export PDF</a>
<a id="tabfile" target="_blank" rel="noopener" href="/songpress/file?ct=text/plain&name=tab-notes.md">Notes</a>
<a id="same" href="/songpress/other">Other page</a>
<p style="margin-top:3000px">needle in the haystack</p></div>
<script>window.stamp = Math.random();</script></body></html>'''
DIRTY = '''<!doctype html><html><head><title>Dirty</title></head><body style="margin:0">
<textarea id="t" style="position:absolute;left:0;top:0;width:400px;height:200px"></textarea>
<script>var dirty = true;
addEventListener('beforeunload', function (e) { if (!dirty) return; e.preventDefault(); e.returnValue = ''; });
addEventListener('pagehide', function () { var d = new FormData(); d.append('tag', window.tag || 'none'); navigator.sendBeacon('/songpress/beacon', d); });
</script></body></html>'''

# The site's backups, as the plugin sends them: a page that tells the app where to ask, the list, the files.
# /songpress/set?... changes how it behaves: put=<name>, drop=<name>, mode=cut|swap|out|page|away.
BACKUPS = '''<!doctype html><html><head><title>Backups</title></head><body><script>
SongPressNative.call('backups', { op: 'site', url: location.origin + '/?songpress_post=1', nonce: 'n1', newest: '%s' }).then(function () { window.told = 1; }, function (m) { window.told = String(m); });
</script></body></html>'''
A, B = 'backup-20261227-080000-before-a-test.json.gz', 'backup-20261228-080000-daily-for-your-mac.json.gz'
S = {'files': {n: gzip.compress((n + ' ').encode() * 4000 + os.urandom(3000)) for n in (A, B)}, 'mode': '', 'nonce': 1, 'have': None, 'asked': 0, 'sent': []}

KIT = sys.argv[3] if len(sys.argv) > 3 else ''
ASSETS = os.path.realpath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '..', 'assets'))
TYPES = {'.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2', '.svg': 'image/svg+xml', '.png': 'image/png'}


def cover(n=2048):  # a made-up album cover: an evening sky with a moon, as a PNG
    rows = []
    for y in range(n):
        t, d = y / n, (n * .2) ** 2 - (y - n * .42) ** 2
        sky = bytes([int(24 + 190 * t), int(30 + 90 * t), int(74 + 40 * t)])
        if t > .78: sky = b'\x12\x18\x30'
        h = int(d ** .5) if d > 0 and t <= .78 else 0
        side = n // 2 - h
        rows.append(b'\0' + sky * side + b'\xff\xe2\xa8' * (2 * h) + sky * (n - side - 2 * h))
    def part(k, b): return struct.pack('>I', len(b)) + k + b + struct.pack('>I', zlib.crc32(k + b))
    return b'\x89PNG\r\n\x1a\n' + part(b'IHDR', struct.pack('>IIBBBBB', n, n, 8, 2, 0, 0, 0)) + part(b'IDAT', zlib.compress(b''.join(rows), 1)) + part(b'IEND', b'')


class H(BaseHTTPRequestHandler):
    def log_message(self, *a): pass

    def send(self, body, ct='text/html; charset=utf-8', extra=()):
        b = body if isinstance(body, bytes) else body.encode()
        self.send_response(200)
        self.send_header('Content-Type', ct)
        self.send_header('Content-Length', str(len(b)))
        for k, v in extra: self.send_header(k, v)
        self.end_headers()
        self.wfile.write(b)

    def mine(self): return 'wordpress_logged_in_t=adam' in (self.headers.get('Cookie') or '') and 'elsewhere' not in (self.headers.get('Cookie') or '')

    def door(self, q):
        S['asked'] += 1
        if S['mode'] == 'page' or not self.mine(): self.send('<!doctype html><title>Sign in</title>'); return
        if S['mode'] == 'away':
            self.send_response(302); self.send_header('Location', 'http://localhost:%s/songpress/leak' % sys.argv[1]); self.end_headers(); return
        if S['mode'] == 'out': self.send_response(403); self.end_headers(); return
        if q.get('action') == 'songpress_backup_download' and q.get('_wpnonce') == 'g1' and q.get('file') in S['files']:
            b = S['files'][q['file']]
            S['sent'].append(q['file'])
            if S['mode'] == 'cut': b = b[:-20]
            if S['mode'] == 'swap': b = gzip.compress(b'x' * len(b))[:len(b)].ljust(len(b), b'0')
            self.send_response(200); self.send_header('Content-Type', 'application/gzip'); self.send_header('Content-Length', str(len(b))); self.end_headers()
            self.wfile.write(b); return
        if q.get('action') != 'songpress_backup_mac' or q.get('_wpnonce') != 'n%d' % S['nonce']: self.send_response(403); self.end_headers(); return
        if q.get('op') == 'have':
            S['have'] = dict(q, have=json.loads(q['have']))
            self.send(json.dumps({'ok': True, 'kind': 'ok', 'line': 'Last copied to %s.' % q['mac']}), 'application/json'); return
        S['nonce'] += 1
        self.send(json.dumps({'ok': True, 'nonce': 'n%d' % S['nonce'], 'get': 'http://127.0.0.1:%s/?songpress_post=1' % sys.argv[1], 'getnonce': 'g1', 'failed': False,
            'files': [{'name': n, 'size': len(b), 'sha256': hashlib.sha256(b).hexdigest()} for n, b in S['files'].items()] + [{'name': '../../evil.json.gz', 'size': 1, 'sha256': 'x'}]}), 'application/json')

    def do_GET(self):
        u = urllib.parse.urlparse(self.path)
        q = dict(urllib.parse.parse_qsl(u.query, keep_blank_values=True))
        if 'songpress_post' in q: self.door(q); return
        if u.path.startswith('/assets/'):
            f = os.path.realpath(os.path.join(ASSETS, urllib.parse.unquote(u.path[8:])))
            if not f.startswith(ASSETS + os.sep) or not os.path.isfile(f): self.send_response(404); self.end_headers(); return
            self.send(open(f, 'rb').read(), TYPES.get(os.path.splitext(f)[1], 'application/octet-stream')); return
        if u.path == '/kit-cover.png': self.send(cover(), 'image/png'); return
        if KIT and '/kit/' in u.path: self.send(open(os.path.join(KIT, os.path.basename(u.path) + '.html'), 'rb').read()); return
        if u.path.endswith('/backups'):
            S['nonce'] = 1
            self.send(BACKUPS % max(S['files']), extra=[('Set-Cookie', 'wordpress_logged_in_t=adam; Path=/; HttpOnly'), ('Set-Cookie', 'elsewhere=1; Path=/other')]); return
        if u.path.endswith('/set'):
            if 'put' in q: S['files'][q['put']] = gzip.compress(q['put'].encode())
            if 'drop' in q: S['files'].pop(q['drop'], None)
            if 'mode' in q: S['mode'] = q['mode']
            S['sent'] = [] if 'fresh' in q else S['sent']
            self.send(json.dumps({'have': S['have'], 'asked': S['asked'], 'sent': S['sent'], 'files': {n: hashlib.sha256(b).hexdigest() for n, b in S['files'].items()}, 'leak': S.get('leak', False)}), 'application/json'); return
        if u.path.endswith('/leak'): S['leak'] = True
        if u.path.endswith('/file'):
            self.send('the file: ' + q.get('name', ''), q.get('ct', 'text/plain') + '; charset=utf-8', [('Content-Disposition', 'attachment; filename="%s"' % q.get('name', 'x'))])
        elif u.path.endswith('/dirty'): self.send(DIRTY)
        elif u.path.endswith('/sw.js'): self.send('/* worker */', 'application/javascript')
        elif u.path.rstrip('/').endswith('/songpress'): self.send(HOME)
        else: self.send('<!doctype html><title>%s</title><p>%s</p>' % (u.path, u.path))

    def do_POST(self):
        b = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode('utf-8', 'replace')
        if 'songpress_post' in self.path: self.door(dict(urllib.parse.parse_qsl(b, keep_blank_values=True))); return
        if 'songpress_wav_tag' in b:  # the version's details, as the site makes them for its release WAV
            self.send(json.dumps({'success': True, 'data': {'info': {'INAM': 'Rest Awhile (Acoustic)', 'IART': 'The Lanterns'}, 'tag': base64.b64encode(b'ID3 made up').decode()}}), 'application/json'); return
        with open(sys.argv[2], 'a') as f: f.write(' '.join(b.split()) + '\n')
        self.send('ok', 'text/plain')


ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()

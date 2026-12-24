# A pretend SongPress site for test-mac.sh: the pages the app is tried on. Run: python3 server.py <port> <log file>
import sys, urllib.parse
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


class H(BaseHTTPRequestHandler):
    def log_message(self, *a): pass

    def send(self, body, ct='text/html; charset=utf-8', extra=()):
        b = body.encode()
        self.send_response(200)
        self.send_header('Content-Type', ct)
        self.send_header('Content-Length', str(len(b)))
        for k, v in extra: self.send_header(k, v)
        self.end_headers()
        self.wfile.write(b)

    def do_GET(self):
        u = urllib.parse.urlparse(self.path)
        q = dict(urllib.parse.parse_qsl(u.query))
        if u.path.endswith('/file'):
            self.send('the file: ' + q.get('name', ''), q.get('ct', 'text/plain') + '; charset=utf-8', [('Content-Disposition', 'attachment; filename="%s"' % q.get('name', 'x'))])
        elif u.path.endswith('/dirty'): self.send(DIRTY)
        elif u.path.endswith('/sw.js'): self.send('/* worker */', 'application/javascript')
        elif u.path.rstrip('/').endswith('/songpress'): self.send(HOME)
        else: self.send('<!doctype html><title>%s</title><p>%s</p>' % (u.path, u.path))

    def do_POST(self):
        b = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode('utf-8', 'replace')
        with open(sys.argv[2], 'a') as f: f.write(' '.join(b.split()) + '\n')
        self.send('ok', 'text/plain')


ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), H).serve_forever()

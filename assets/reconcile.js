/* Reconcile page: loading statements, Rebuild and Reconcile run step by step with a progress bar. */
(function () {
	var box = document.getElementById('sp-rc');
	if (!box) { return; }
	var ajax = box.getAttribute('data-ajax'), stepNonce = box.getAttribute('data-step'), startNonce = box.getAttribute('data-start');
	var bar = null, txt = null, sub = null, started = 0;
	function ui(where) {
		var h = document.getElementById('sp-rc-prog');
		if (!h) {
			h = document.createElement('div'); h.id = 'sp-rc-prog'; h.className = 'notice notice-info';
			h.innerHTML = '<p><strong id="sp-rc-txt"></strong></p><div style="height:10px;border-radius:5px;background:#26221e;overflow:hidden;margin:6px 0"><div id="sp-rc-bar" style="height:10px;width:0;background:#f5a524;transition:width .3s"></div></div><p><small id="sp-rc-sub"></small></p>';
		}
		where.parentNode.insertBefore(h, where);
		bar = document.getElementById('sp-rc-bar'); txt = document.getElementById('sp-rc-txt'); sub = document.getElementById('sp-rc-sub');
		h.scrollIntoView({ block: 'center', behavior: 'smooth' });
		Array.prototype.forEach.call(document.querySelectorAll('#sp-rc button'), function (b) { b.disabled = true; });
		window.onbeforeunload = function () { return 'Reconcile is still running.'; };
	}
	function show(done, total, label) {
		var pct = total ? Math.floor(100 * done / total) : 0;
		bar.style.width = pct + '%';
		txt.textContent = 'Step ' + Math.min(done + 1, total) + ' of ' + total + ' · ' + pct + '%';
		var secs = started ? Math.round((Date.now() - started) / 1000) : 0;
		var left = done && started ? Math.round(secs / done * (total - done)) : 0;
		sub.textContent = label + (left > 5 ? ' · about ' + (left > 90 ? Math.round(left / 60) + ' min' : left + ' s') + ' left' : '');
	}
	function finish(msg, err) {
		window.onbeforeunload = null;
		var u = new URL(location.href);
		['m_ok', 'm_err', 'rc_done', 'type'].forEach(function (k) { u.searchParams.delete(k); });
		u.searchParams.set('sp_page', 'reconcile'); u.searchParams.set(err ? 'm_err' : 'm_ok', msg); if (!err) { u.searchParams.set('rc_done', '1'); }
		u.hash = 'sp-rc-result'; location.href = u.toString();
	}
	function post(data) {
		var b = new FormData(); Object.keys(data).forEach(function (k) { b.append(k, data[k]); });
		return fetch(ajax, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) {
			return r.text().then(function (t) {
				var j = null; try { j = JSON.parse(t); } catch (e) { /* not JSON */ }
				if (!j) { throw new Error('The server answered HTTP ' + r.status + ': ' + (t.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160) || 'nothing')); }
				return j;
			});
		});
	}
	function loop(fails) {
		post({ action: 'songpress_rc_step', _wpnonce: stepNonce }).then(function (j) {
			if (!j.ok) { finish(j.error || 'It stopped.', true); return; }
			show(j.done, j.total, j.label || 'Finishing…');
			if (j.go) { loop(0); return; }
			bar.style.width = '100%'; txt.textContent = 'Done'; finish(j.msg || 'Done.');
		}).catch(function (er) {
			if (fails < 3) { sub.textContent = 'The server did not answer (' + er.message + '). Trying again…'; setTimeout(function () { loop(fails + 1); }, 3000 * (fails + 1)); return; }
			finish('Stopped: ' + er.message + ' Open Reconcile again and press Continue.', true);
		});
	}
	function go(first) { started = Date.now(); show(0, first.total, first.label); loop(0); }

	var load = document.getElementById('sp-rc-load');
	if (load) {
		load.addEventListener('submit', function (e) {
			e.preventDefault();
			var fd = new FormData(load); fd.set('action', 'songpress_rc_load');
			var files = load.querySelector('input[type=file]').files, size = 0;
			Array.prototype.forEach.call(files, function (f) { size += f.size; });
			ui(load);
			txt.textContent = 'Uploading ' + files.length + ' file' + (files.length === 1 ? '' : 's') + '…'; sub.textContent = '';
			var x = new XMLHttpRequest(); x.open('POST', ajax); x.withCredentials = true;
			x.upload.onprogress = function (ev) {
				if (ev.lengthComputable) {
					var p = Math.floor(100 * ev.loaded / ev.total); bar.style.width = p + '%';
					sub.textContent = 'Sent ' + (ev.loaded / 1048576).toFixed(1) + ' of ' + (ev.total / 1048576).toFixed(1) + ' MB · ' + p + '%';
					if (p >= 100) { txt.textContent = 'Reading the files…'; sub.textContent = 'Sorting the lines by quarter'; }
				}
			};
			x.onload = function () {
				var j = null; try { j = JSON.parse(x.responseText); } catch (er) { /* not JSON */ }
				if (!j) { finish('The server answered HTTP ' + x.status + ': ' + x.responseText.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160), true); return; }
				if (!j.ok) { finish(j.error || 'The files could not be read.', true); return; }
				bar.style.width = '0'; go(j);
			};
			x.onerror = function () { finish('The upload did not reach the server (' + (size / 1048576).toFixed(1) + ' MB). Try fewer files at once.', true); };
			x.send(fd);
		});
	}
	function starter(id, kind) {
		var f = document.getElementById(id);
		if (!f) { return; }
		f.addEventListener('submit', function (e) {
			e.preventDefault(); ui(f); txt.textContent = 'Starting…'; sub.textContent = '';
			post({ action: 'songpress_rc_start', kind: kind, _wpnonce: startNonce }).then(function (j) {
				if (!j.ok) { finish(j.error || 'Could not start.', true); return; }
				go(j);
			}).catch(function (er) { finish(er.message, true); });
		});
	}
	starter('sp-rc-go', 'reconcile');
	starter('sp-rc-rebuild', 'rebuild');
	var cont = document.getElementById('sp-rc-continue');
	if (cont) {
		cont.addEventListener('click', function () {
			ui(cont); started = Date.now();
			show(+cont.getAttribute('data-done'), +cont.getAttribute('data-total'), cont.getAttribute('data-label'));
			loop(0);
		});
	}
}());

/* Reconcile: a whole folder. Files go up a few at a time; the server tells each apart, then the run goes step by step. */
(function () {
	var box = document.getElementById('sp-rc'), form = document.getElementById('sp-rc-folder');
	if (!box || !form) { return; }
	var ajax = box.getAttribute('data-ajax'), nonce = box.getAttribute('data-start'), stepNonce = box.getAttribute('data-step');
	var maxBytes = Math.floor((+form.getAttribute('data-max') || 8388608) * 0.85), maxFiles = +form.getAttribute('data-files') || 15;
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var all = Array.prototype.filter.call(form.querySelector('input[type=file]').files, function (f) {
			var n = f.name.toLowerCase();
			return n.charAt(0) !== '.' && /\.(csv|tsv|txt|pdf)$/.test(n);
		});
		if (!all.length) { alert('That folder has no CSV, TSV, TXT or PDF files.'); return; }
		var big = all.filter(function (f) { return f.size > maxBytes; });
		var h = document.createElement('div'); h.id = 'sp-rc-prog'; h.className = 'notice notice-info';
		h.innerHTML = '<p><strong id="sp-rc-txt"></strong></p><div style="height:10px;border-radius:5px;background:#26221e;overflow:hidden;margin:6px 0"><div id="sp-rc-bar" style="height:10px;width:0;background:#f5a524;transition:width .3s"></div></div><p><small id="sp-rc-sub"></small></p>';
		form.parentNode.insertBefore(h, form); h.scrollIntoView({ block: 'center', behavior: 'smooth' });
		var bar = document.getElementById('sp-rc-bar'), txt = document.getElementById('sp-rc-txt'), sub = document.getElementById('sp-rc-sub');
		Array.prototype.forEach.call(document.querySelectorAll('#sp-rc button'), function (b) { b.disabled = true; });
		window.onbeforeunload = function () { return 'Reconcile is still running.'; };
		function finish(msg, err) {
			window.onbeforeunload = null;
			var u = new URL(location.href); ['m_ok', 'm_err', 'rc_done', 'type'].forEach(function (k) { u.searchParams.delete(k); });
			u.searchParams.set('sp_page', 'reconcile'); u.searchParams.set(err ? 'm_err' : 'm_ok', msg); if (!err) { u.searchParams.set('rc_done', '1'); }
			location.href = u.toString();
		}
		function json(r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (er) { throw new Error('The server answered HTTP ' + r.status + ': ' + t.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160)); } }); }
		var ok = all.filter(function (f) { return f.size <= maxBytes; }), batches = [], cur = [], size = 0;
		ok.forEach(function (f) {
			if (cur.length && (cur.length >= maxFiles || size + f.size > maxBytes)) { batches.push(cur); cur = []; size = 0; }
			cur.push(f); size += f.size;
		});
		if (cur.length) { batches.push(cur); }
		var sent = 0, results = [], started = Date.now();
		function send(i) {
			if (i >= batches.length) { return plan(); }
			txt.textContent = 'Sending files ' + (sent + 1) + '–' + (sent + batches[i].length) + ' of ' + ok.length;
			bar.style.width = Math.floor(100 * sent / ok.length) + '%';
			var fd = new FormData(); fd.append('action', 'songpress_rc_stage'); fd.append('_wpnonce', nonce); if (i === 0) { fd.append('first', '1'); }
			var paths = [];
			batches[i].forEach(function (f) { fd.append('file[]', f, f.name); paths.push(f.webkitRelativePath || f.name); });
			fd.append('paths', JSON.stringify(paths));
			return fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(json).then(function (j) {
				if (!j.ok) { throw new Error(j.error || 'The files could not be read.'); }
				(j.files || []).forEach(function (r) { results.push(r); sub.textContent = r[0] + ' → ' + (r[1] || 'skipped') + ' · ' + r[2]; });
				sent += batches[i].length; return send(i + 1);
			});
		}
		function plan() {
			txt.textContent = 'Planning the run…'; bar.style.width = '0';
			return fetch(ajax, { method: 'POST', body: (function () { var f = new FormData(); f.append('action', 'songpress_rc_plan'); f.append('_wpnonce', nonce); return f; }()), credentials: 'same-origin' }).then(json).then(function (j) {
				if (!j.ok) { throw new Error(j.error || 'Nothing to load.'); }
				started = Date.now(); loop(0, j.total, j.label);
			});
		}
		function loop(done, total, label) {
			var pct = total ? Math.floor(100 * done / total) : 0; bar.style.width = pct + '%';
			txt.textContent = 'Step ' + Math.min(done + 1, total) + ' of ' + total + ' · ' + pct + '%';
			var secs = (Date.now() - started) / 1000, left = done ? Math.round(secs / done * (total - done)) : 0;
			sub.textContent = label + (left > 5 ? ' · about ' + (left > 90 ? Math.round(left / 60) + ' min' : left + ' s') + ' left' : '');
			var f = new FormData(); f.append('action', 'songpress_rc_step'); f.append('_wpnonce', stepNonce);
			fetch(ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(json).then(function (j) {
				if (!j.ok) { finish(j.error || 'It stopped.', true); return; }
				if (j.go) { loop(j.done, j.total, j.label); return; }
				bar.style.width = '100%'; finish((j.msg || 'Done.') + (big.length ? ' Too big to send (' + big.map(function (b) { return b.name; }).join(', ') + '): load those one at a time.' : ''));
			}).catch(function (er) { finish('Stopped: ' + er.message + ' Open Reconcile again and press Continue.', true); });
		}
		send(0).catch(function (er) { finish(er.message, true); });
	});
}());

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
			h.innerHTML = '<p><strong id="sp-rc-txt"></strong></p><div style="height:10px;border-radius:5px;background:#2A3254;overflow:hidden;margin:6px 0"><div id="sp-rc-bar" style="height:10px;width:0;background:#f5a524;transition:width .3s"></div></div><p><small id="sp-rc-sub"></small></p>';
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
			var x = new XMLHttpRequest();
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
			window.SongpressPdf.texts(files, function (n, of) { txt.textContent = 'Reading PDF ' + n + ' of ' + of + '…'; }).then(function (texts) {
				return window.SongpressPdf.activities(files).then(function (a) { fd.set('activity', JSON.stringify(a)); return texts; });
			}).then(function (texts) {
				if (Object.keys(texts).length) { fd.set('texts', JSON.stringify(texts)); txt.textContent = 'Uploading ' + files.length + ' file' + (files.length === 1 ? '' : 's') + '…'; }
				x.open('POST', ajax); x.withCredentials = true; x.send(fd);
			});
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

/* Reconcile: a whole folder, or the files already on the server. Files are read a few at a time; the server tells each apart, then the run goes step by step. */
(function () {
	var box = document.getElementById('sp-rc'), form = document.getElementById('sp-rc-folder'), kept = document.getElementById('sp-rc-kept');
	if (!box) { return; }
	var ajax = box.getAttribute('data-ajax'), nonce = box.getAttribute('data-start'), stepNonce = box.getAttribute('data-step'), Pdf = window.SongpressPdf;
	function json(r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (er) { throw new Error('The server answered HTTP ' + r.status + ': ' + t.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160)); } }); }
	function send(data) {
		var b = data; if (!(b instanceof FormData)) { b = new FormData(); Object.keys(data).forEach(function (k) { b.append(k, data[k]); }); }
		return fetch(ajax, { method: 'POST', body: b, credentials: 'same-origin' });
	}
	/* The progress panel, and what follows once the files are read: plan the run, go step by step, reload with the result. */
	function panel(where) {
		var h = document.createElement('div'); h.id = 'sp-rc-prog'; h.className = 'notice notice-info';
		h.innerHTML = '<p><strong id="sp-rc-txt"></strong></p><div style="height:10px;border-radius:5px;background:#2A3254;overflow:hidden;margin:6px 0"><div id="sp-rc-bar" style="height:10px;width:0;background:#f5a524;transition:width .3s"></div></div><p><small id="sp-rc-sub"></small></p>';
		where.parentNode.insertBefore(h, where); h.scrollIntoView({ block: 'center', behavior: 'smooth' });
		var me = { el: h, bar: document.getElementById('sp-rc-bar'), txt: document.getElementById('sp-rc-txt'), sub: document.getElementById('sp-rc-sub') };
		var started = Date.now(), off = Array.prototype.filter.call(document.querySelectorAll('#sp-rc button'), function (b) { return !b.disabled; });
		me.busy = function (on) {
			off.forEach(function (b) { b.disabled = on; });
			window.onbeforeunload = on ? function () { return 'Reconcile is still running.'; } : null;
		};
		me.busy(true);
		me.finish = function (msg, err) {
			window.onbeforeunload = null;
			var u = new URL(location.href); ['m_ok', 'm_err', 'rc_done', 'type'].forEach(function (k) { u.searchParams.delete(k); });
			u.searchParams.set('sp_page', 'reconcile'); u.searchParams.set(err ? 'm_err' : 'm_ok', msg); if (!err) { u.searchParams.set('rc_done', '1'); }
			location.href = u.toString();
		};
		me.plan = function () {
			me.txt.textContent = 'Planning the run…'; me.bar.style.width = '0';
			return send({ action: 'songpress_rc_plan', _wpnonce: nonce }).then(json).then(function (j) {
				if (!j.ok) { throw new Error(j.error || 'Nothing to load.'); }
				started = Date.now(); loop(0, j.total, j.label);
			});
		};
		function loop(done, total, label) {
			var pct = total ? Math.floor(100 * done / total) : 0; me.bar.style.width = pct + '%';
			me.txt.textContent = 'Step ' + Math.min(done + 1, total) + ' of ' + total + ' · ' + pct + '%';
			var secs = (Date.now() - started) / 1000, left = done ? Math.round(secs / done * (total - done)) : 0;
			me.sub.textContent = label + (left > 5 ? ' · about ' + (left > 90 ? Math.round(left / 60) + ' min' : left + ' s') + ' left' : '');
			send({ action: 'songpress_rc_step', _wpnonce: stepNonce }).then(json).then(function (j) {
				if (!j.ok) { me.finish(j.error || 'It stopped.', true); return; }
				if (j.go) { loop(j.done, j.total, j.label); return; }
				me.bar.style.width = '100%'; me.finish(j.msg || 'Done.');
			}).catch(function (er) { me.finish('Stopped: ' + er.message + ' Open Reconcile again and press Continue.', true); });
		}
		return me;
	}

	if (form) {
		var maxBytes = Math.floor((+form.getAttribute('data-max') || 8388608) * 0.85), maxFiles = +form.getAttribute('data-files') || 15;
		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var list = form.querySelector('input[type=file]').files, at = function (f) { return f.webkitRelativePath || f.name; };
			var all = Array.prototype.filter.call(list, function (f) {
				var n = f.name.toLowerCase();
				return n.charAt(0) !== '.' && /\.(csv|tsv|txt|pdf)$/.test(n);
			});
			// CCLI's Earnings Summary, Account Activity and manifest list no songs, and one shows bank details: they are named to the server, not sent.
			var known = all.filter(function (f) { return Pdf.notNeeded(f.name); }), extra = known.map(at);
			all = all.filter(function (f) { return !Pdf.notNeeded(f.name); });
			// What cannot be sent is named too, so the page can say it was not read.
			var unsent = Array.prototype.filter.call(list, function (f) { return /^[^.].*\.(xlsx?|ods|numbers|zip)$/i.test(f.name); }).map(function (f) { return [at(f), 'type']; });
			if (!all.length && !unsent.length && !known.some(function (f) { return /^account/i.test(f.name); })) { alert(extra.length ? 'That folder has no statements with songs in it.' : 'That folder has no CSV, TSV, TXT or PDF files.'); return; }
			all.forEach(function (f) { if (f.size > maxBytes) { unsent.push([at(f), 'big']); } });
			var p = panel(form);
			var ok = all.filter(function (f) { return f.size <= maxBytes; }), batches = [], cur = [], size = 0, sent = 0, paid = [];
			ok.forEach(function (f) {
				if (cur.length && (cur.length >= maxFiles || size + f.size > maxBytes)) { batches.push(cur); cur = []; size = 0; }
				cur.push(f); size += f.size;
			});
			if (cur.length || !batches.length) { batches.push(cur); }
			function next(i) {
				if (i >= batches.length) { return p.plan(); }
				p.txt.textContent = 'Sending files ' + (sent + 1) + '–' + (sent + batches[i].length) + ' of ' + ok.length;
				p.bar.style.width = Math.floor(100 * sent / (ok.length || 1)) + '%';
				var fd = new FormData(); fd.append('action', 'songpress_rc_stage'); fd.append('_wpnonce', nonce); if (i === 0) { fd.append('first', '1'); fd.append('not_needed', JSON.stringify(extra.filter(function (n) { return !paid.some(function (a) { return a[0] === n; }); }))); fd.append('activity', JSON.stringify(paid)); fd.append('unsent', JSON.stringify(unsent)); }
				var paths = [];
				batches[i].forEach(function (f) { fd.append('file[]', f, f.name); paths.push(f.webkitRelativePath || f.name); });
				fd.append('paths', JSON.stringify(paths));
				return Pdf.texts(batches[i]).then(function (texts) { fd.append('texts', JSON.stringify(texts)); return send(fd); }).then(json).then(function (j) {
					if (!j.ok) { throw new Error(j.error || 'The files could not be read.'); }
					(j.files || []).forEach(function (r) { p.sub.textContent = r[0] + ' → ' + (r[1] || 'skipped') + ' · ' + r[2]; });
					sent += batches[i].length; return next(i + 1);
				});
			}
			p.txt.textContent = 'Reading what CCLI has paid…';
			Pdf.activities(known).then(function (a) { paid = a; return next(0); }).catch(function (er) { p.finish(er.message, true); });
		});
	}

	if (kept) {
		kept.addEventListener('submit', function (e) {
			e.preventDefault();
			var old = document.getElementById('sp-rc-prog'); if (old) { old.remove(); }
			var list = JSON.parse(kept.getAttribute('data-list')), p = panel(kept), rows = [], ready = 0;
			/* A PDF comes down to the page first, so its words can be read here like those of a new upload. */
			function pdfs(part) {
				return Promise.all(part.map(function (f) {
					if (!/\.pdf$/i.test(f[1])) { return { name: f[1] }; }
					return send({ action: 'songpress_rc_kept_file', _wpnonce: nonce, file: f[0] }).then(function (r) { return r.blob(); }).then(function (b) { return new File([b], f[1]); });
				})).then(function (files) { return Pdf.texts(files); });
			}
			function next(i) {
				if (i >= list.length) { return Promise.resolve(); }
				var part = list.slice(i, i + 10);
				p.txt.textContent = 'Reading files ' + (i + 1) + '–' + (i + part.length) + ' of ' + list.length;
				p.bar.style.width = Math.floor(100 * i / list.length) + '%';
				return pdfs(part).then(function (texts) {
					var d = { action: 'songpress_rc_kept', _wpnonce: nonce, files: JSON.stringify(part.map(function (f) { return f[0]; })), texts: JSON.stringify(texts) };
					if (i === 0) { d.first = '1'; }
					return send(d);
				}).then(json).then(function (j) {
					if (!j.ok) { throw new Error(j.error || 'The files could not be read.'); }
					rows = rows.concat(j.files || []); ready = j.ready; return next(i + 10);
				});
			}
			next(0).then(function () {
				p.busy(false); p.bar.style.width = '100%';
				var bad = rows.filter(function (r) { return r[3]; }).length;
				p.txt.textContent = (bad ? bad + ' of ' + rows.length + ' files could not be read: they are first in the list. ' : '') + (ready ? 'This is what the kept files hold. Nothing is saved yet.' : 'Nothing new to load in the kept files.');
				p.sub.textContent = '';
				var t = document.createElement('table'); t.className = 'spe-moneyt';
				var hd = t.createTHead().insertRow(); ['File', 'Taken as', 'Result'].forEach(function (c) { var th = document.createElement('th'); th.textContent = c; hd.appendChild(th); });
				var tb = t.createTBody();
				rows.sort(function (a, b) { return (b[3] || 0) - (a[3] || 0); }).forEach(function (r) { var tr = tb.insertRow(); [r[0], r[1] || 'Unknown', r[2]].forEach(function (c) { tr.insertCell().textContent = c; }); });
				p.el.appendChild(t);
				if (!ready) { return; }
				var go = document.createElement('button'); go.type = 'button'; go.className = 'spe-save'; go.textContent = 'Save this money'; go.style.margin = '10px 0';
				go.addEventListener('click', function () { go.disabled = true; t.remove(); p.busy(true); p.plan().catch(function (er) { p.finish(er.message, true); }); });
				p.el.appendChild(go);
			}).catch(function (er) { p.finish(er.message, true); });
		});
	}
}());

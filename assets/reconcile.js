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

/* The words of a statement PDF, read on the page with the pdf.js SongPress already carries, so the server needs no PDF
   tool. They go up beside the file as "texts" (place in the upload -> text); the server reads the statement from them. */
(function (root) {
	'use strict';
	/* pdf.js gives pieces of text with their places. Pieces on one line are joined left to right; a gap as wide as the one
	   between two columns becomes three spaces, so a title stays apart from the numbers beside it. */
	function lines(items) {
		var rows = [];
		items.filter(function (t) { return t.str && t.str.trim(); }).forEach(function (t) {
			var x = t.transform[4], y = t.transform[5];
			var row = rows.filter(function (r) { return Math.abs(r.y - y) <= 2.5; })[0];
			if (!row) { row = { y: y, t: [] }; rows.push(row); }
			row.t.push({ x: x, end: x + (t.width || 0), s: t.str });
		});
		rows.sort(function (a, b) { return b.y - a.y; });
		return rows.map(function (r) {
			var out = '', end = null;
			r.t.sort(function (a, b) { return a.x - b.x; }).forEach(function (t) {
				var gap = end === null ? 0 : t.x - end;
				out += (gap > 5 ? '   ' : (gap > 0.8 ? ' ' : '')) + t.s;
				end = t.end;
			});
			return out.replace(/\s+$/, '');
		});
	}
	/* The files of a CCLI payout package that list no songs. */
	function notNeeded(name) {
		return /^(earnings[ _-]summary|account[ _-]activity)\b/i.test(name) || /(^|[^a-z])manifest([^a-z].*)?\.txt$/i.test(name);
	}

	var me = typeof document !== 'undefined' ? document.currentScript : null, lib = null;
	function load() {
		var base = me.getAttribute('data-pdfjs');
		lib = lib || import(base + 'pdf.min.js').then(function (m) { m.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.min.js'; return m; });
		return lib;
	}
	/* A page's words, taken from the stream by hand: pdf.js's own getTextContent() loops over it in a way Safari, and so the Mac app, may not know. */
	function items(page) {
		var rd = page.streamTextContent().getReader(), all = [];
		return (function next() {
			return rd.read().then(function (r) { if (r.done) { return all; } all = all.concat(r.value.items); return next(); });
		}());
	}
	function read(file) {
		return Promise.all([load(), file.arrayBuffer()]).then(function (a) {
			return a[0].getDocument({ data: new Uint8Array(a[1]), standardFontDataUrl: me.getAttribute('data-pdfjs') + 'standard_fonts/', isEvalSupported: false }).promise;
		}).then(function (doc) {
			var out = [];
			function page(n) {
				if (n > doc.numPages) { doc.loadingTask.destroy(); return out.join('\n'); }
				return doc.getPage(n).then(items).then(function (t) { out = out.concat(lines(t)); return page(n + 1); });
			}
			return page(1);
		});
	}
	/* Every PDF among these files, one after another. A PDF that cannot be read is left out: the server then tries, or says so. */
	function texts(files, tell) {
		var todo = [], out = {};
		Array.prototype.forEach.call(files, function (f, i) { if (/\.pdf$/i.test(f.name) && !notNeeded(f.name)) { todo.push([i, f]); } });
		return todo.reduce(function (p, t, n) {
			return p.then(function () { if (tell) { tell(n + 1, todo.length); } return read(t[1]); }).then(function (s) { out[t[0]] = s; }).catch(function () { /* left out */ });
		}, Promise.resolve()).then(function () { return out; });
	}
	/* An Account Activity says which regions CCLI has paid, and it shows bank details. Only the lines with the period, a
	   region, its currency, and a day with its amounts leave the page; the file and everything else in it stay here. */
	function activity(text) {
		return text.split('\n').filter(function (l) {
			return /^\s*(Report Period \w+:|Account Activity +\d|CCLI Region:|Currency: *[A-Z]{3}\s*$)/.test(l) || /^\s*\d{1,2}-[A-Za-z]{3}-\d{4}\s+(\S.*?\s+(Income|Royalty)\s+\w+\s+[A-Z-]+|Balance Forward|Carry Forward|Payment\b.*?)\s+\(?[\d.,]+\)?\s+\(?[\d.,]+\)?\s*$/.test(l);
		}).map(function (l) { return l.replace(/(\d{4}\s+Payment)\b.*?(\s+\(?[\d.,]+\)?\s+\(?[\d.,]+\)?\s*)$/, '$1$2'); }).join('\n');
	}
	/* The Account Activities among these files: [place, what may leave the page]. */
	function activities(files) {
		var out = [], todo = Array.prototype.filter.call(files, function (f) { return /^account[ _-]activity\b.*\.pdf$/i.test(f.name); });
		return todo.reduce(function (p, f) {
			return p.then(function () { return read(f); }).then(function (s) { out.push([f.webkitRelativePath || f.name, activity(s)]); }).catch(function () { /* left out */ });
		}, Promise.resolve()).then(function () { return out; });
	}
	root.SongpressPdf = { lines: lines, notNeeded: notNeeded, texts: texts, activity: activity, activities: activities };
	if (typeof module !== 'undefined' && module.exports) { module.exports = root.SongpressPdf; }
	if (!me) { return; }

	/* Upload / Download: the statement form sends the page as usual, once its PDFs are read. Reconcile's forms do it themselves. */
	document.addEventListener('submit', function (e) {
		var f = e.target, a = f.querySelector && f.querySelector('input[name=action][value=songpress_statement]'), pick = f.querySelector && f.querySelector('input[type=file]');
		if (!a || f.id === 'sp-rc-load' || !pick || !Array.prototype.some.call(pick.files, function (x) { return /\.pdf$/i.test(x.name); })) { return; }
		e.preventDefault();
		var b = f.querySelector('button[type=submit]'); if (b) { b.disabled = true; b.textContent = 'Reading the PDFs…'; }
		texts(pick.files).then(function (t) {
			var add = function (n, v) { var h = document.createElement('input'); h.type = 'hidden'; h.name = n; h.value = JSON.stringify(v); f.appendChild(h); };
			add('texts', t);
			return activities(pick.files).then(function (a) { add('activity', a); });
		}).then(function () {
			HTMLFormElement.prototype.submit.call(f);
		});
	});
}(typeof window !== 'undefined' ? window : globalThis));

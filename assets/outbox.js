/* SongPress outbox: changes made with no connection wait on this device and are sent, in the order they were made,
   when the connection is back. Used by Sessions (takes, the mix, markers, chat, lyrics) in a browser and in the
   SongPress app.

   Each change is one POST to the site: fields, plus files (a take's MP3) kept as Blobs. Changes belong to a scope
   ("session:12"), and a page sends only its own scope's changes, with its own fresh security token (fresh), because
   the one the change was made with may have run out by the time it is sent.

   What the site answers decides what happens:
   - ok: the change is done and leaves the outbox (onDone hooks see the answer);
   - a refusal (ok false): the scope's resolver decides, from the change and the answer: 'drop' (it is settled, for
     example the page merged it some other way), 'keep' (try again later), or new fields to send instead, at once
     (a lyric merge, "use mine" with the newer change number);
   - no answer (no connection, the site is down, the page's token has run out): everything stays, in order, and is
     tried again when the connection comes back.

   The queue logic is apart from where it is stored, so tests/outbox.js runs it in node with a store in memory.
   In a page the store is IndexedDB. */
(function (root) {
  'use strict';

  /* store: { all() -> Promise<[item]> (oldest first), put(item) -> Promise<item with id>, del(id) -> Promise } */
  function Outbox(store, send) {
    this.store = store;
    this.send = send; // (item, fresh) -> Promise<{ j: json | null, net: bool }>
    this.resolvers = {};
    this.done = [];
    this.busy = null;
  }

  /* kind names the change for the resolver ('take', 'lyrics', 'take_set'...); label is what the page shows. */
  Outbox.prototype.add = function (scope, kind, url, fields, files, label) {
    return this.store.put({ scope: scope, kind: kind, url: url, fields: fields || {}, files: files || {}, label: label || '', at: Date.now(), tries: 0 });
  };

  Outbox.prototype.list = function (scope) {
    return this.store.all().then(function (l) { return scope ? l.filter(function (it) { return it.scope === scope; }) : l; });
  };

  Outbox.prototype.resolve = function (scope, fn) { this.resolvers[scope] = fn; };
  Outbox.prototype.onDone = function (fn) { this.done.push(fn); };

  /* Sends the scope's changes, oldest first, stopping at the first one that gets no answer. Resolves to
     { sent, left, stopped } . Only one flush runs at a time; a second call waits for it and then runs. */
  Outbox.prototype.flush = function (scope, fresh) {
    var self = this;
    var run = function () { return self._flush(scope, fresh || {}); };
    this.busy = (this.busy || Promise.resolve()).then(run, run);
    return this.busy;
  };

  Outbox.prototype._flush = function (scope, fresh) {
    var self = this, sent = 0;
    return this.list(scope).then(function (items) {
      function next(i) {
        if (i >= items.length) return { sent: sent, left: 0, stopped: false };
        var it = items[i];
        return self._one(it, fresh, 0).then(function (r) {
          if (r === 'stop') return { sent: sent, left: items.length - i, stopped: true };
          if (r === 'sent') sent++;
          return next(i + 1);
        });
      }
      return next(0);
    });
  };

  /* 'sent', 'dropped', 'kept' or 'stop'. A resolver may send new fields once (a merge, "use mine"); a second
     refusal of those keeps the change for later, so the page never loops. */
  Outbox.prototype._one = function (it, fresh, round) {
    var self = this;
    return this.send(it, fresh).then(function (r) {
      if (!r || r.net || !r.j) return 'stop';
      if (r.j.ok) {
        self.done.forEach(function (fn) { try { fn(it, r.j); } catch (e) {} });
        return self.store.del(it.id).then(function () { return 'sent'; });
      }
      var fn = self.resolvers[it.scope];
      var out = fn ? fn(it, r.j) : 'keep';
      return Promise.resolve(out).then(function (d) {
        if (d === 'drop') return self.store.del(it.id).then(function () { return 'dropped'; });
        if (d && typeof d === 'object' && round < 1) {
          var again = {};
          Object.keys(it).forEach(function (k) { again[k] = it[k]; });
          again.fields = d;
          again.tries = (it.tries || 0) + 1;
          return self.store.put(again).then(function (saved) { return self._one(saved, fresh, round + 1); });
        }
        it.tries = (it.tries || 0) + 1;
        it.refused = r.j.error || r.j.conflict || 'refused';
        return self.store.put(it).then(function () { return 'kept'; });
      });
    });
  };

  /* ---------- in a page: IndexedDB, and fetch ---------- */

  function idbStore() {
    var dbp = null;
    function db() {
      if (dbp) return dbp;
      dbp = new Promise(function (ok, bad) {
        var rq = root.indexedDB.open('songpress-outbox', 1);
        rq.onupgradeneeded = function () { rq.result.createObjectStore('items', { keyPath: 'id', autoIncrement: true }); };
        rq.onsuccess = function () { ok(rq.result); };
        rq.onerror = function () { dbp = null; bad(rq.error); };
      });
      return dbp;
    }
    function tx(mode, fn) {
      return db().then(function (d) {
        return new Promise(function (ok, bad) {
          var t = d.transaction('items', mode), s = t.objectStore('items'), out = fn(s);
          t.oncomplete = function () { ok(out && 'result' in out ? out.result : out); };
          t.onerror = function () { bad(t.error); };
          t.onabort = function () { bad(t.error); };
        });
      });
    }
    return {
      all: function () { return tx('readonly', function (s) { return s.getAll(); }).then(function (l) { return (l || []).sort(function (a, b) { return a.id - b.id; }); }); },
      put: function (it) { return tx('readwrite', function (s) { return s.put(it); }).then(function (id) { it.id = id; return it; }); },
      del: function (id) { return tx('readwrite', function (s) { return s['delete'](id); }); }
    };
  }

  function fetchSend(it, fresh) {
    var fd = new root.FormData();
    var f = {};
    Object.keys(it.fields).forEach(function (k) { f[k] = it.fields[k]; });
    Object.keys(fresh).forEach(function (k) { if (fresh[k] != null) f[k] = fresh[k]; });
    Object.keys(f).forEach(function (k) { fd.append(k, String(f[k] == null ? '' : f[k])); });
    Object.keys(it.files || {}).forEach(function (k) { var x = it.files[k]; fd.append(k, x.blob, x.name || k); });
    return root.fetch(it.url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
      return r.json().then(function (j) { return { j: j, net: false }; }, function () { return { j: null, net: true }; }); // not JSON: a login page, an error page, a stale token
    }, function () { return { j: null, net: true }; });
  }

  Outbox.idb = idbStore;
  Outbox.fetchSend = fetchSend;

  if (typeof module === 'object' && module.exports) { module.exports = Outbox; return; }
  if (root.indexedDB && root.fetch) {
    try { root.SPOutbox = new Outbox(idbStore(), fetchSend); } catch (e) {}
  }
  root.SPOutboxClass = Outbox;
})(typeof window !== 'undefined' ? window : this);

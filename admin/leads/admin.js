/* KYC之家 · 线索后台 (/admin/leads/) — vanilla JS, no dependencies. Data: /api/admin.php */
(function () {
  'use strict';
  var API = '/api/admin.php';

  function $(sel, root) { return (root || document).querySelector(sel); }
  function eel(root, name) { return root.querySelector('[data-el="' + name + '"]'); }
  function show(node, on) { if (node) { if (on) { node.removeAttribute('hidden'); } else { node.setAttribute('hidden', ''); } } }

  /* =================== login page =================== */
  var loginForm = document.getElementById('login-form');
  if (loginForm) {
    var lerr = document.getElementById('login-err');
    var lbtn = document.getElementById('login-btn');
    var lu = document.getElementById('login-u');
    var lp = document.getElementById('login-p');
    loginForm.addEventListener('submit', function (ev) {
      ev.preventDefault();
      show(lerr, false);
      lbtn.disabled = true;
      var old = lbtn.textContent;
      lbtn.textContent = '登录中…';
      fetch(API + '?action=login', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' },
        body: JSON.stringify({ u: lu.value.trim(), p: lp.value })
      }).then(function (r) {
        return r.json().catch(function () { return null; }).then(function (j) { return { r: r, j: j }; });
      }).then(function (x) {
        if (x.r.ok && x.j && x.j.ok) { location.reload(); return; }
        lerr.textContent = (x.j && x.j.msg) || '登录失败，请重试';
        show(lerr, true);
        lp.value = '';
        lp.focus();
        lbtn.disabled = false;
        lbtn.textContent = old;
      }).catch(function () {
        lerr.textContent = '网络错误，请重试';
        show(lerr, true);
        lbtn.disabled = false;
        lbtn.textContent = old;
      });
    });
    if (lu) { lu.focus(); }
    return;
  }

  /* =================== dashboard =================== */
  if (!document.getElementById('list')) { return; }

  var role = (window.KH_USER && window.KH_USER.role) || 'read';
  var filters = { from: '', to: '', source: '', country: '', q: '', status: '' };
  var els = {
    loading: $('[data-el="loading"]'),
    error: $('[data-el="error"]'),
    empty: $('[data-el="empty"]'),
    noresult: $('[data-el="noresult"]'),
    list: document.getElementById('list'),
    line: $('[data-el="result-line"]'),
    now: $('[data-el="now"]'),
    readnote: $('[data-el="read-note"]')
  };
  var f = {
    from: document.getElementById('f-from'),
    to: document.getElementById('f-to'),
    source: document.getElementById('f-source'),
    country: document.getElementById('f-country'),
    status: document.getElementById('f-status'),
    q: document.getElementById('f-q')
  };
  var tplDay = document.getElementById('tpl-day');
  var tplLead = document.getElementById('tpl-lead');

  function apiGet(action, qs) {
    return fetch(API + '?action=' + action + (qs ? '&' + qs : ''), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'fetch' }
    }).then(function (r) {
      if (r.status === 401) { location.reload(); throw new Error('登录已过期，请重新登录'); }
      return r.json().catch(function () { return null; }).then(function (j) {
        if (!r.ok || !j || !j.ok) { throw new Error((j && (j.msg || j.error)) || ('HTTP ' + r.status)); }
        return j;
      });
    });
  }

  function apiPost(action, body) {
    return fetch(API + '?action=' + action, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'fetch' },
      body: JSON.stringify(body)
    }).then(function (r) {
      if (r.status === 401) { location.reload(); throw new Error('登录已过期，请重新登录'); }
      return r.json().catch(function () { return null; }).then(function (j) {
        if (!r.ok || !j || !j.ok) { throw new Error((j && (j.msg || j.error)) || ('HTTP ' + r.status)); }
        return j;
      });
    });
  }

  function qsOfFilters() {
    var p = new URLSearchParams();
    Object.keys(filters).forEach(function (k) { if (filters[k]) { p.set(k, filters[k]); } });
    return p.toString();
  }

  function setText(root, name, txt) {
    var n = eel(root, name);
    if (n) { n.textContent = txt; }
    return n;
  }

  function safeHttp(url) {
    return /^https?:\/\//i.test(url) ? url : '';
  }

  function linkify(dd, text, url) {
    dd.textContent = '';
    if (!text) { dd.textContent = '—'; return; }
    if (url) {
      var a = document.createElement('a');
      a.href = url;
      a.target = '_blank';
      a.rel = 'noopener';
      a.textContent = text;
      dd.appendChild(a);
    } else {
      dd.textContent = text;
    }
  }

  function renderStats(d) {
    var s = d.stats || {};
    setText(document, 'stat-today', s.today == null ? '–' : String(s.today));
    setText(document, 'stat-week', s.week == null ? '–' : String(s.week));
    setText(document, 'stat-total', s.total == null ? '–' : String(s.total));
    setText(document, 'stat-pending', s.pending == null ? '–' : String(s.pending));
    setText(document, 'stat-week-from', s.weekStart ? ('从 ' + s.weekStart + ' 起') : '');
    setText(document, 'stat-invalid', s.invalid ? ('另有 ' + s.invalid + ' 条无效未计入') : '');
  }

  function fillSelect(sel, items, allLabel) {
    var cur = sel.value;
    while (sel.options.length > 1) { sel.remove(1); }
    items.forEach(function (it) {
      var o = document.createElement('option');
      o.value = it.value;
      o.textContent = it.label + '（' + it.n + '）';
      sel.appendChild(o);
    });
    sel.value = cur;
    if (sel.value !== cur) { sel.value = ''; }
  }

  function buildLead(l, statuses) {
    var node = tplLead.content.firstElementChild.cloneNode(true);
    node.dataset.id = l.id;
    node.dataset.status = l.status;

    setText(node, 'l-time', l.time);
    setText(node, 'l-name', l.name || '（无姓名）');
    setText(node, 'l-mail', l.email || '');
    var ct = eel(node, 'l-country');
    ct.textContent = l.country || '';
    var src = eel(node, 'l-src');
    src.textContent = l.sourceLabel;
    src.classList.add('src-' + String(l.source || 'site').replace(/[^a-z0-9-]/gi, ''));
    var st = eel(node, 'l-status');
    st.textContent = l.statusLabel;
    st.classList.add('st-' + l.status);
    /* admins change the status with the <select> (coloured by data-status); the pill is only for read-only accounts */
    if (role === 'admin') { st.style.display = 'none'; }

    /* body */
    var b = eel(node, 'body');
    linkify(eel(node, 'b-email'), l.email, l.email ? ('mailto:' + l.email) : '');
    var tgurl = '';
    if (l.tg) {
      if (/^@[\w.]{3,}$/.test(l.tg)) { tgurl = 'https://t.me/' + l.tg.slice(1); }
      else if (/^https?:\/\/t\.me\//i.test(l.tg)) { tgurl = l.tg; }
      else if (/^\+?\d[\d\s-]{5,}$/.test(l.tg)) { tgurl = 'https://wa.me/' + l.tg.replace(/[^\d]/g, ''); }
    }
    linkify(eel(node, 'b-tg'), l.tg, safeHttp(tgurl));
    setText(node, 'b-country', l.country || '—');
    setText(node, 'b-role', l.role || '—');
    setText(node, 'b-source', l.sourceLabel + ' · ' + l.source + (l.lang ? (' · ' + l.lang) : ''));
    setText(node, 'b-when', l.date + ' ' + l.time + ' 北京时间');
    setText(node, 'b-ip', (l.ip || '—') + (l.ua ? ('  ' + l.ua) : ''));
    setText(node, 'b-id', 'ID ' + l.id);

    var noteWrap = eel(node, 'note-wrap');
    var note = l.note || '';
    if (note.trim() !== '') {
      show(noteWrap, true);
      var clip = eel(node, 'note-clip');
      var clipTxt = eel(node, 'note-clip-txt');
      var more = eel(node, 'note-more');
      clipTxt.textContent = note;
      if (note.length > 120 || note.split(/\r?\n/).length > 2) {
        show(more, true);
        more.textContent = '展开全文（' + note.length + ' 字）';
        more.addEventListener('click', function () {
          var open = clip.classList.toggle('open');
          more.textContent = open ? '收起' : ('展开全文（' + note.length + ' 字）');
        });
      }
    } else {
      show(noteWrap, false);
    }

    /* expand/collapse */
    var toggle = eel(node, 'toggle');
    toggle.addEventListener('click', function () {
      var open = node.classList.toggle('open');
      b.hidden = !open;
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    /* status control (admin only) */
    var sel = eel(node, 'status-select');
    if (role !== 'admin') {
      sel.disabled = true;
    } else {
      sel.value = l.status;
      sel.addEventListener('change', function () {
        var prev = node.dataset.status;
        var next = sel.value;
        if (next === prev) { return; }
        if (next === 'deleted' && !window.confirm('把这条线索标为「删除」？默认列表里不再显示（把状态筛选切到「已删除」可以找回）。')) {
          sel.value = prev;
          return;
        }
        sel.disabled = true;
        apiPost('status', { id: l.id, s: next }).then(function (j) {
          node.dataset.status = j.status;
          st.textContent = j.label;
          st.className = 'l-st st st-' + j.status;
          setText(node, 'l-status', j.label);
          eel(node, 'l-status').className = 'l-st st st-' + j.status;
          load(false);
        }).catch(function (e) {
          sel.value = prev;
          sel.disabled = false;
          window.alert('改状态失败：' + e.message);
        });
      });
    }
    return node;
  }

  function renderList(d) {
    els.list.textContent = '';
    var days = d.days || [];
    var statuses = d.statuses || {};
    if (!days.length) {
      if (d.matched === 0 && !hasFilters()) {
        show(els.empty, true);
        show(els.noresult, false);
      } else {
        show(els.empty, false);
        show(els.noresult, true);
      }
      return;
    }
    show(els.empty, false);
    show(els.noresult, false);
    days.forEach(function (day) {
      var sec = tplDay.content.firstElementChild.cloneNode(true);
      setText(sec, 'day-label', day.label);
      setText(sec, 'day-count', day.count + ' 条');
      var host = eel(sec, 'day-list');
      day.leads.forEach(function (l) { host.appendChild(buildLead(l, statuses)); });
      els.list.appendChild(sec);
    });
  }

  function hasFilters() {
    return !!(filters.from || filters.to || filters.source || filters.country || filters.q || filters.status);
  }

  function renderMeta(d) {
    els.now.textContent = '数据更新于 ' + d.now;
    var line = '';
    if (hasFilters()) {
      line = '筛选结果 ' + d.matched + ' 条' + (d.shown < d.matched ? ('（只显示最近 ' + d.shown + ' 条）') : '');
    } else {
      line = '共 ' + d.matched + ' 条线索' + (d.shown < d.matched ? ('（只显示最近 ' + d.shown + ' 条）') : '');
    }
    els.line.textContent = line;
    if (role !== 'admin') { show(els.readnote, true); }
  }

  function renderFacets(d) {
    var fa = d.facets || {};
    fillSelect(f.source, (fa.sources || []).map(function (s) { return { value: s.value, label: s.label, n: s.n }; }));
    fillSelect(f.country, (fa.countries || []).map(function (c) { return { value: c.value, label: c.value, n: c.n }; }));
  }

  function load(spin) {
    if (spin) { show(els.loading, true); }
    show(els.error, false);
    return apiGet('list', qsOfFilters()).then(function (d) {
      show(els.loading, false);
      renderStats(d);
      renderFacets(d);
      renderMeta(d);
      renderList(d);
    }).catch(function (e) {
      show(els.loading, false);
      els.error.textContent = '加载失败：' + e.message + '（点这里重试）';
      els.error.onclick = function () { load(true); };
      show(els.error, true);
    });
  }

  /* ---- filter wiring ---- */
  function readFilters() {
    filters.from = f.from.value || '';
    filters.to = f.to.value || '';
    filters.source = f.source.value || '';
    filters.country = f.country.value || '';
    filters.status = f.status.value || '';
    filters.q = (f.q.value || '').trim();
  }
  ['from', 'to', 'source', 'country', 'status'].forEach(function (k) {
    f[k].addEventListener('change', function () { readFilters(); load(false); });
  });
  var qTimer = null;
  f.q.addEventListener('input', function () {
    clearTimeout(qTimer);
    qTimer = setTimeout(function () { readFilters(); load(false); }, 350);
  });
  document.getElementById('f-reset').addEventListener('click', function () {
    f.from.value = ''; f.to.value = ''; f.source.value = ''; f.country.value = '';
    f.status.value = ''; f.q.value = '';
    readFilters(); load(true);
  });
  document.getElementById('f-export').addEventListener('click', function () {
    var qs = qsOfFilters();
    window.location.href = API + '?action=export' + (qs ? '&' + qs : '');
  });
  document.getElementById('logout').addEventListener('click', function () {
    apiPost('logout', {}).then(function () { location.reload(); }).catch(function () { location.reload(); });
  });

  load(true);
})();

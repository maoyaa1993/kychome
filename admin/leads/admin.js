/* KYC之家 · 线索后台 (/admin/leads/) — vanilla JS, no dependencies. Markup/design: frontend-engineer (build/admin-ui). */
(function () {
  'use strict';
  var API = '/api/admin.php';
  var list = document.querySelector('[data-el="list"]');
  if (!list) { return; }                       /* login page uses plain server-side POST */

  var user = window.KH_USER || { name: '', role: 'read' };
  var isAdmin = user.role === 'admin';
  if (!isAdmin) { document.body.classList.add('is-readonly'); }

  function q(sel, root) { return (root || document).querySelector(sel); }
  function show(n, on) { if (n) { n.hidden = !on; } }

  var el = {
    loading: document.querySelector('[data-el="state-loading"]'),
    empty: document.querySelector('[data-el="state-empty"]'),
    noresult: document.querySelector('[data-el="state-noresult"]'),
    error: document.querySelector('[data-el="state-error"]'),
    errorMsg: document.querySelector('[data-el="error-msg"]'),
    retry: document.querySelector('[data-el="retry"]'),
    refresh: document.querySelector('[data-el="refresh"]'),
    line: document.querySelector('[data-el="result-line"]'),
    now: document.querySelector('[data-el="now"]'),
    exportBtn: document.querySelector('[data-el="export-csv"]'),
    reset: document.querySelector('[data-el="filter-reset"]'),
    reset2: document.querySelector('[data-el="filter-reset-2"]'),
    filters: document.querySelector('[data-el="filters"]'),
    from: document.querySelector('[data-el="filter-from"]'),
    to: document.querySelector('[data-el="filter-to"]'),
    source: document.querySelector('[data-el="filter-source"]'),
    country: document.querySelector('[data-el="filter-country"]'),
    kw: document.querySelector('[data-el="filter-q"]'),
    toast: document.querySelector('[data-el="toast"]'),
    toastMsg: document.querySelector('[data-el="toast-msg"]')
  };
  var tplDay = document.querySelector('[data-tpl="day-group"]');
  var tplLead = document.querySelector('[data-tpl="lead-row"]');

  var SRC_SHORT = {
    'contact-zh': '联系·中文', 'contact-en': '联系·英文',
    'partners-zh': '合作伙伴·中文', 'partners-en': '合作伙伴·英文',
    'recruit-en': '招募董事·英文', 'site': '未分类'
  };
  var SVG_PIN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.4"/></svg>';
  var SVG_TG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4Z"/></svg>';
  var SVG_CHAT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H8l-5 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';
  var SVG_FLAG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 2.5 20h19z"/><path d="M12 10v4"/><path d="M12 17h.01"/></svg>';

  /* ---------- helpers ---------- */
  function apiGet(action, qs) {
    return fetch(API + '?action=' + action + (qs ? ('&' + qs) : ''), {
      credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' }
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
      method: 'POST', credentials: 'same-origin',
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

  var toastTimer = null;
  function toast(msg, isErr) {
    el.toastMsg.textContent = msg;
    el.toast.classList.toggle('err', !!isErr);
    show(el.toast, true);
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { show(el.toast, false); }, 2600);
  }

  function qsOfFilters() {
    var p = new URLSearchParams();
    if (el.from.value) { p.set('from', el.from.value); }
    if (el.to.value) { p.set('to', el.to.value); }
    if (el.source.value) { p.set('source', el.source.value); }
    if (el.country.value) { p.set('country', el.country.value); }
    if (el.kw.value.trim()) { p.set('q', el.kw.value.trim()); }
    return p.toString();
  }

  function hasFilters() {
    return !!(el.from.value || el.to.value || el.source.value || el.country.value || el.kw.value.trim());
  }

  function fmtBj(ts) {
    var d = new Date((ts + 8 * 3600) * 1000);
    return d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()) + ' ' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
  }
  function pad(n) { return (n < 10 ? '0' : '') + n; }

  /* ---------- suspicion hint (visual only, conservative) ---------- */
  function looksSuspicious(l) {
    var em = (l.email || '').toLowerCase();
    var dom = em.indexOf('@') >= 0 ? em.split('@').pop() : '';
    if (/(^|\.)(test|example|mailinator|guerrillamail)\.(com|org|net)$/.test(dom)) { return true; }
    var nm = (l.name || '').trim();
    if (nm.length > 0 && nm.length < 3 && nm.indexOf(' ') < 0) { return true; }
    if (/^(asdf|asdasd|qwer|qwerty|test|xxx+|111+|aaa+|\.+)$/i.test(nm)) { return true; }
    return false;
  }

  /* ---------- rendering ---------- */
  function chip(k, v, linkUrl, svg) {
    var span = document.createElement('span');
    span.className = 'contact-chip';
    if (svg) { span.insertAdjacentHTML('beforeend', svg); }
    var kk = document.createElement('span'); kk.className = 'k'; kk.textContent = k;
    var bb = document.createElement('b'); bb.textContent = v;
    span.appendChild(kk);
    if (linkUrl) {
      var a = document.createElement('a');
      a.href = linkUrl; a.target = '_blank'; a.rel = 'noopener';
      a.style.color = 'inherit'; a.style.textDecoration = 'underline';
      a.appendChild(bb); span.appendChild(a);
    } else {
      span.appendChild(bb);
    }
    return span;
  }

  function tgLink(tg) {
    if (/^@[\w.]{3,}$/.test(tg)) { return { label: 'TG', url: 'https://t.me/' + tg.slice(1), svg: SVG_TG }; }
    if (/^https?:\/\/t\.me\//i.test(tg)) { return { label: 'TG', url: tg, svg: SVG_TG }; }
    if (/^\+?[\d][\d\s-]{5,}$/.test(tg)) { return { label: 'WhatsApp', url: 'https://wa.me/' + tg.replace(/[^\d]/g, ''), svg: SVG_CHAT }; }
    return { label: 'TG / WA', url: '', svg: SVG_TG };
  }

  function buildLead(l) {
    var node = tplLead.content.firstElementChild.cloneNode(true);
    node.dataset.id = l.id;
    node.dataset.status = l.status;
    node.dataset.source = l.source;

    var t = q('.lead-time', node);
    t.textContent = l.time;
    t.setAttribute('datetime', l.date + 'T' + l.time);

    var nm = q('.lead-name', node);
    if (l.name) { nm.textContent = l.name; }
    else { nm.innerHTML = '<span class="empty">未填姓名</span>'; }

    var em = q('.lead-email', node);
    if (l.email) {
      em.href = 'mailto:' + l.email;
      em.textContent = l.email;
    } else {
      var sp = document.createElement('span');
      sp.className = 'lead-email empty';
      sp.textContent = '未填邮箱';
      em.parentNode.replaceChild(sp, em);
    }

    var meta = q('.lead-meta', node);
    var tag = q('.tag-src', meta);
    tag.classList.add('src-' + String(l.source || 'site').replace(/[^a-z0-9-]/gi, ''));
    tag.textContent = SRC_SHORT[l.source] || l.sourceLabel || l.source;

    var ct = q('.country', meta);
    ct.insertAdjacentHTML('beforeend', SVG_PIN);
    if (l.country) { ct.appendChild(document.createTextNode(l.country)); }
    else { ct.classList.add('empty'); ct.appendChild(document.createTextNode('未填写')); }

    if (l.tg) {
      var ti = tgLink(l.tg);
      meta.appendChild(chip(ti.label, l.tg, ti.url, ti.svg));
    }
    if (l.role) {
      meta.appendChild(chip('类型', l.role, '', ''));
    }
    if (looksSuspicious(l)) {
      node.dataset.flag = 'suspicious';
      var fc = document.createElement('span');
      fc.className = 'flag-chip';
      fc.insertAdjacentHTML('afterbegin', SVG_FLAG);
      fc.appendChild(document.createTextNode('疑似无效提交'));
      meta.appendChild(fc);
    }

    /* status segmented control */
    var btns = node.querySelectorAll('.st-btn');
    Array.prototype.forEach.call(btns, function (b) {
      b.setAttribute('aria-pressed', b.dataset.status === l.status ? 'true' : 'false');
      if (!isAdmin) { b.setAttribute('disabled', 'disabled'); }
      b.addEventListener('click', function () {
        if (!isAdmin || b.dataset.status === node.dataset.status) { return; }
        var next = b.dataset.status;
        if (next === 'deleted' && !window.confirm('把这条线索标为「删除」？删除的线索仍会显示（带删除线），但不再计入统计；点回其他状态即可恢复。')) { return; }
        setStatus(node, l.id, next, btns, b);
      });
    });

    /* note */
    var note = (l.note || '').trim();
    var noteLine = q('.note-line', node);
    var noteBox = q('.lead-note', node);
    if (!note) {
      var ne = document.createElement('span');
      ne.className = 'note-empty';
      ne.textContent = '未填写备注';
      noteLine.removeChild(q('.msgsrc', noteLine));
      noteLine.removeChild(q('.note-txt', noteLine));
      noteLine.appendChild(ne);
    } else if (note.length > 60 || /\n/.test(note)) {
      var prev = q('.note-txt', noteLine);
      prev.classList.add('note-prev');
      prev.dataset.el = 'note-preview';
      prev.textContent = note.slice(0, 52).replace(/\s+/g, ' ') + '…';
      var tgBtn = document.createElement('button');
      tgBtn.type = 'button';
      tgBtn.className = 'note-toggle';
      tgBtn.setAttribute('aria-expanded', 'false');
      tgBtn.dataset.el = 'note-toggle';
      tgBtn.innerHTML = '<span>展开</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>';
      noteLine.appendChild(tgBtn);
      var full = document.createElement('div');
      full.className = 'note-full';
      full.dataset.el = 'note-full';
      full.hidden = true;
      var nh = document.createElement('span');
      nh.className = 'nh';
      nh.textContent = '备注全文 · ' + note.length + ' 字';
      full.appendChild(nh);
      full.appendChild(document.createTextNode(note));
      noteBox.appendChild(full);
      tgBtn.addEventListener('click', function () {
        var open = tgBtn.getAttribute('aria-expanded') === 'true';
        tgBtn.setAttribute('aria-expanded', String(!open));
        tgBtn.querySelector('span').textContent = open ? '展开' : '收起';
        full.hidden = open;
      });
    } else {
      q('.note-txt', noteLine).textContent = note;
    }

    /* raw details (IP / UA / language / id) — collapsed */
    var det = document.createElement('details');
    det.className = 'lead-more';
    var sum = document.createElement('summary');
    sum.textContent = '详情';
    det.appendChild(sum);
    var raw = document.createElement('div');
    raw.className = 'raw';
    var lines = [
      '来源 ' + l.source + '（' + l.sourceLabel + '） · 语言 ' + (l.lang || '-'),
      'IP ' + (l.ip || '-'),
      'UA ' + (l.ua || '-'),
      'ID ' + l.id
    ];
    raw.textContent = lines.join('\n');
    det.appendChild(raw);
    noteBox.appendChild(det);

    return node;
  }

  function setStatus(node, id, next, btns, clicked) {
    Array.prototype.forEach.call(btns, function (b) { b.disabled = true; });
    apiPost('status', { id: id, s: next }).then(function (j) {
      node.dataset.status = j.status;
      Array.prototype.forEach.call(btns, function (b) {
        b.setAttribute('aria-pressed', b.dataset.status === j.status ? 'true' : 'false');
        b.disabled = false;
      });
      toast('已标记为「' + j.label + '」');
      load(false);
    }).catch(function (e) {
      Array.prototype.forEach.call(btns, function (b) { b.disabled = false; });
      toast('保存失败：' + e.message, true);
    });
  }

  function renderStats(d) {
    var s = d.stats || {};
    document.querySelector('[data-el="stat-today"]').textContent = s.today == null ? '–' : s.today;
    document.querySelector('[data-el="stat-week"]').textContent = s.week == null ? '–' : s.week;
    document.querySelector('[data-el="stat-total"]').textContent = s.total == null ? '–' : s.total;
    document.querySelector('[data-el="stat-pending"]').textContent = s.pending == null ? '–' : s.pending;
    var wn = document.querySelector('[data-el="stat-week-note"]');
    if (wn && s.weekStart) { wn.textContent = '自 ' + s.weekStart + '（周一）起'; }
    var tn = document.querySelector('[data-el="stat-total-note"]');
    if (tn) { tn.textContent = s.invalid ? ('不含无效（' + s.invalid + ' 条）/ 已删除') : '不含无效 / 已删除'; }
  }

  function fillSelect(sel, items) {
    var cur = sel.value;
    while (sel.options.length > 1) { sel.remove(1); }
    items.forEach(function (it) {
      var o = document.createElement('option');
      o.value = it.value;
      o.textContent = it.label;
      sel.appendChild(o);
    });
    sel.value = cur;
    if (sel.value !== cur) { sel.value = ''; }
  }

  var facetsLoaded = false;
  function renderFacets(d) {
    var fa = d.facets || {};
    var srcs = (fa.sources || []).map(function (s) { return { value: s.value, label: s.label + '（' + s.n + '）' }; });
    var ctys = (fa.countries || []).map(function (c) { return { value: c.value, label: (c.value === '__empty' ? '未填写' : c.value) + '（' + c.n + '）' }; });
    fillSelect(el.source, srcs);
    fillSelect(el.country, ctys);
    facetsLoaded = true;
  }

  var lastData = null;
  function renderAll(d) {
    lastData = d;
    renderStats(d);
    if (!facetsLoaded) { renderFacets(d); }

    el.now.textContent = d.now;
    var lineText = (hasFilters() ? '筛选结果 ' : '当前显示 ') + '<b>' + d.matched + '</b> 条';
    if (d.shown < d.matched) { lineText += '（只显示最近 ' + d.shown + ' 条）'; }
    el.line.innerHTML = lineText;

    show(el.loading, false);
    show(el.error, false);

    if (!d.days || !d.days.length) {
      list.textContent = '';
      list.hidden = true;
      if (hasFilters()) { show(el.noresult, true); show(el.empty, false); }
      else { show(el.empty, true); show(el.noresult, false); }
      return;
    }
    show(el.empty, false);
    show(el.noresult, false);
    list.hidden = false;
    list.textContent = '';

    d.days.forEach(function (day) {
      var sec = tplDay.content.firstElementChild.cloneNode(true);
      sec.dataset.date = day.date;
      var dt = q('[data-el="day-title"]', sec);
      if (day.label === '今天' || day.label === '昨天') {
        dt.innerHTML = day.label + '<em>' + day.date + ' ' + day.wd + '</em>';
      } else {
        dt.innerHTML = day.date + '<em>' + day.wd + '</em>';
      }
      q('[data-el="day-count"]', sec).textContent = day.count + ' 条';
      var host = q('[data-el="day-rows"]', sec);
      day.leads.forEach(function (l) { host.appendChild(buildLead(l)); });
      list.appendChild(sec);
    });
  }

  function load(spin) {
    if (spin) {
      show(el.loading, true);
      show(el.error, false);
      show(el.empty, false);
      show(el.noresult, false);
      list.hidden = true;
    }
    return apiGet('list', qsOfFilters()).then(function (d) {
      renderAll(d);
    }).catch(function (e) {
      show(el.loading, false);
      list.hidden = true;
      show(el.empty, false);
      show(el.noresult, false);
      if (el.errorMsg) { el.errorMsg.textContent = '加载失败：' + e.message + '。登录状态还在，重试一下就行。'; }
      show(el.error, true);
    });
  }

  /* ---------- events ---------- */
  [el.from, el.to, el.source, el.country].forEach(function (n) {
    n.addEventListener('change', function () { load(false); });
  });
  var kwT = null;
  el.kw.addEventListener('input', function () {
    clearTimeout(kwT);
    kwT = setTimeout(function () { load(false); }, 380);
  });
  el.filters.addEventListener('submit', function (ev) {
    ev.preventDefault();
    load(true);
  });
  function resetFilters() {
    el.from.value = ''; el.to.value = ''; el.source.value = ''; el.country.value = ''; el.kw.value = '';
    load(true);
  }
  el.reset.addEventListener('click', resetFilters);
  if (el.reset2) { el.reset2.addEventListener('click', resetFilters); }
  if (el.retry) { el.retry.addEventListener('click', function () { load(true); }); }
  if (el.refresh) { el.refresh.addEventListener('click', function () { load(true); }); }
  el.exportBtn.addEventListener('click', function () {
    var qs = qsOfFilters();
    window.location.href = API + '?action=export' + (qs ? ('&' + qs) : '');
  });

  load(true);
})();

/* LN HR: small browser helpers (no build step).
   1. Theme (light / dark) and the collapsible sidebar, remembered in the browser.
   2. The account menu.
   3. Sort arrows on every table: click a heading for A to Z / newest or biggest first, click again to reverse. */
(function () {
  var root = document.documentElement;

  /* ---- theme and sidebar ---- */
  function store(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function setRail(on) {
    var s = document.getElementById('side'); if (!s) return;
    s.classList.toggle('rail', on); store('ln-hr-rail', on ? '1' : '0');
    var b = document.getElementById('railBtn'); if (b) b.setAttribute('data-tip', on ? 'Expand Sidebar' : 'Collapse Sidebar');
  }
  document.addEventListener('DOMContentLoaded', function () {
    var s = document.getElementById('side');
    if (s && root.dataset.rail === '1') setRail(true);
  });
  document.addEventListener('click', function (e) {
    var t = e.target;
    var phone = window.matchMedia('(max-width: 860px)').matches;
    if (phone && (t.closest('#railBtn') || t.closest('#navbk') || (t.closest('#side') && t.closest('.nav a')))) { document.body.classList.toggle('nav-open', !!t.closest('#railBtn') && !document.body.classList.contains('nav-open')); return; }
    if (t.closest('#railBtn')) { setRail(!document.getElementById('side').classList.contains('rail')); return; }
    var pop = document.getElementById('mePop');
    if (pop) {
      if (t.closest('#meBtn')) { pop.style.display = pop.style.display === 'none' ? 'block' : 'none'; return; }
      if (!t.closest('#mePop')) pop.style.display = 'none';
    }
  });

  /* ---- toasts: from the server (flash) or from Livewire (dispatch 'toast') ---- */
  function toast(msg, err) {
    var box = document.getElementById('toasts'); if (!box) return;
    var t = document.createElement('div'); t.className = 'toast' + (err ? ' err' : ''); t.setAttribute('role', 'status'); t.textContent = msg;
    box.appendChild(t); setTimeout(function () { t.remove(); }, 4500);
  }
  document.addEventListener('livewire:init', function () { Livewire.on('copy-text', function (e) { var d = Array.isArray(e) ? e[0] : e; var done = function () { toast(d.note || 'Copied'); }; var fallback = function () { var t = document.createElement('textarea'); t.value = d.text; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); done(); } catch (x) { window.prompt('Copy this:', d.text); } t.remove(); }; if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(d.text).then(done, fallback); } else { fallback(); } }); Livewire.on('copy-link', function (e) { var d = Array.isArray(e) ? e[0] : e; var done = function () { toast('Link copied. Send it to the person.'); }; if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(d.url).then(done, function () { window.prompt('Copy this link:', d.url); }); } else { window.prompt('Copy this link:', d.url); } }); Livewire.on('toast', function (e) { var d = Array.isArray(e) ? e[0] : e; toast(d.message, d.error); }); });
  document.addEventListener('DOMContentLoaded', function () { [].forEach.call(document.querySelectorAll('#toasts .toast'), function (t) { setTimeout(function () { t.remove(); }, 4500); }); });

  /* ---- sort arrows on tables ---- */
  var GS = {}, MON = { jan: 0, feb: 1, mar: 2, apr: 3, may: 4, jun: 5, jul: 6, aug: 7, sep: 8, oct: 9, nov: 10, dec: 11 };
  function cellText(td) { if (!td) return ''; if (td.dataset && td.dataset.sort !== undefined) return td.dataset.sort; var w = td.querySelector('.who b,.who .nm,.who strong'); return (w ? w.textContent : td.textContent).replace(/\s+/g, ' ').trim(); }
  function kind(v) {
    if (/^\d{1,2}:\d{2}$/.test(v)) return 'time';
    if (/^\d{4}-\d{2}-\d{2}$/.test(v)) return 'date';
    if (/\b\d{1,2} (Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) \d{2}\b/i.test(v)) return 'date';
    if (/^[+-]?(RM ?)?[\d,]+(\.\d+)?( ?(days?|h|hrs?|%))?$/i.test(v)) return 'num';
    return 'txt';
  }
  function val(v, k) {
    if (k === 'time') { var t = /^(\d{1,2}):(\d{2})$/.exec(v); return t ? +t[1] * 60 + +t[2] : 0; }
    if (k === 'date' && /^\d{4}-/.test(v)) return Date.parse(v) || 0;
    if (k === 'date') { var m = /\b(\d{1,2}) ([A-Za-z]{3}) (\d{2})\b/.exec(v); return m ? new Date(2000 + +m[3], MON[m[2].toLowerCase()], +m[1]).getTime() : 0; }
    if (k === 'num') return parseFloat(v.replace(/[^0-9.\-]/g, '')) || 0;
    return v;
  }
  function sig(t) { return location.pathname + '|' + [].map.call(t.tHead.rows[0].cells, function (c) { return c.textContent.trim(); }).join(','); }
  function dataRows(t) { var b = t.tBodies[0]; if (!b) return []; return [].filter.call(b.rows, function (r) { return !r.querySelector('td[colspan]') && !/\b(tot|total|sum|foot)\b/i.test(r.className); }); }
  function colKind(rows, i) {
    var ks = rows.map(function (r) { return cellText(r.cells[i]); }).filter(function (x) { return x !== '' && x !== '—'; });
    if (!ks.length) return 'txt';
    return ['time', 'date', 'num'].filter(function (k) { return ks.every(function (x) { return kind(x) === k; }); })[0] || 'txt';
  }
  function applySort(t) {
    var st = GS[sig(t)]; if (!st) return;
    var rows = dataRows(t); if (rows.length < 2) return;
    var k = colKind(rows, st.col);
    var sorted = rows.map(function (r, i) { var tx = cellText(r.cells[st.col]); return { r: r, i: i, v: val(tx, k), e: tx === '' || tx === '—' }; })
      .sort(function (a, b) {
        if (a.e !== b.e) return a.e ? 1 : -1;
        var c = k === 'txt' ? String(a.v).localeCompare(String(b.v), undefined, { numeric: true, sensitivity: 'base' }) : a.v - b.v;
        return c * st.d || a.i - b.i;
      });
    if (sorted.every(function (x, i) { return x.r === rows[i]; })) return;
    var body = t.tBodies[0], anchor = rows[rows.length - 1].nextSibling;
    sorted.forEach(function (x) { body.insertBefore(x.r, anchor); });
  }
  function decorate(t) {
    var hr = t.tHead.rows[0]; if (dataRows(t).length < 2 && !GS[sig(t)]) return;
    [].forEach.call(hr.cells, function (th) {
      if (th.dataset.gs || th.hasAttribute('data-nosort') || th.querySelector('input,button,[data-act]') || !th.textContent.trim()) return;
      th.dataset.gs = '1'; th.classList.add('sth');
      th.insertAdjacentHTML('beforeend', '<span class="srt"><i></i><i></i></span>');
    });
  }
  function paint(t) {
    var k = GS[sig(t)];
    [].forEach.call(t.tHead.rows[0].cells, function (th, i) {
      if (!th.dataset.gs) return;
      var on = k && k.col === i, s = th.querySelector('.srt');
      th.classList.toggle('on', !!on);
      if (s) { s.children[0].className = on && k.d === 1 ? 'a' : ''; s.children[1].className = on && k.d === -1 ? 'a' : ''; }
      var custom = th.getAttribute('data-sort-labels');
      var L = custom ? custom.split('|') : k && k.k === 'time' ? ['Earliest First', 'Latest First'] : k && k.k === 'date' ? ['Oldest First', 'Newest First'] : k && k.k === 'num' ? ['Lowest First', 'Highest First'] : ['A To Z', 'Z To A'];
      th.setAttribute('data-tip', on ? 'Now: ' + (k.d === 1 ? L[0] : L[1]) + '. Click For ' + (k.d === 1 ? L[1] : L[0]) : 'Click To Sort');
    });
  }
  function run() {
    [].forEach.call(document.querySelectorAll('.tw table'), function (t) {
      if (!t.tHead || !t.tHead.rows[0]) return;
      decorate(t); applySort(t); paint(t);
    });
  }
  document.addEventListener('click', function (e) {
    var th = e.target.closest && e.target.closest('th[data-gs]'); if (!th) return;
    var t = th.closest('table'), i = [].indexOf.call(th.parentNode.cells, th), key = sig(t), cur = GS[key];
    var k = colKind(dataRows(t), i);
    GS[key] = cur && cur.col === i ? { col: i, d: -cur.d, k: k } : { col: i, d: (k === 'txt' || k === 'time') ? 1 : -1, k: k };
    run();
  }, true);
  var queued = false;
  var obs = new MutationObserver(function () {
    if (queued) return; queued = true;
    Promise.resolve().then(function () { queued = false; obs.disconnect(); try { run(); } finally { obs.observe(document.body, { childList: true, subtree: true }); } });
  });
  document.addEventListener('DOMContentLoaded', function () { run(); obs.observe(document.body, { childList: true, subtree: true }); });
})();

/* area B: copy a meeting link (data-copy) */
document.addEventListener('click', function (e) {
  var b = e.target.closest && e.target.closest('[data-copy]'); if (!b) return;
  var done = function () { window.dispatchEvent(new CustomEvent('toast-local')); if (window.Livewire) Livewire.dispatch('toast', { message: 'Meeting link copied' }); };
  try { navigator.clipboard.writeText(b.getAttribute('data-copy')).then(done, function () {}); } catch (x) {}
});

/* area A: Ctrl K search palette and the top-bar search box */
(function () {
  function openPalette() { if (window.Livewire) Livewire.dispatch('open-palette'); }
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); openPalette(); }
    else if ((e.key === 'Enter' || e.key === ' ') && e.target && e.target.id === 'palBtn') { e.preventDefault(); openPalette(); }
  });
  document.addEventListener('click', function (e) { if (e.target.closest && e.target.closest('#palBtn')) openPalette(); });
})();

/* ---- drop-downs: every <select> gets the same menu (rounded list, check mark on the chosen one) ---- */
(function () {
  var chev = '<svg class="cs-c" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>';
  var tick = '<svg class="cs-k" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
  var pop = null, openFor = null, activeIx = -1;

  function text(sel) { var o = sel.options[sel.selectedIndex]; return o ? o.text : ''; }
  function btnOf(sel) { var n = sel.nextElementSibling; return n && n.classList.contains('cs-b') ? n : null; }

  function paint(sel) {
    var b = btnOf(sel); if (!b) return;
    var t = b.querySelector('.cs-t'), v = text(sel);
    if (t.textContent !== v) t.textContent = v;
    b.disabled = sel.disabled;
    b.classList.toggle('act', sel.classList.contains('act'));
    b.classList.toggle('bad', sel.classList.contains('bad'));
    b.classList.toggle('cs-ph', sel.value === '' && sel.options.length > 0 && sel.selectedIndex === 0 && /^(choose|select|all )/i.test(v));
  }

  function enhance(sel) {
    if (sel.multiple || sel.size > 1 || sel.hasAttribute('data-native') || sel.closest('[data-native-selects]')) return;
    if (btnOf(sel)) { paint(sel); return; }
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'cs-b'; b.setAttribute('aria-haspopup', 'listbox'); b.setAttribute('aria-expanded', 'false');
    b.innerHTML = '<span class="cs-t"></span>' + chev;
    sel.classList.add('cs-native'); sel.tabIndex = -1;
    sel.parentNode.insertBefore(b, sel.nextSibling);
    paint(sel);
  }

  function close() {
    if (pop) { pop.remove(); pop = null; }
    if (openFor) { var b = btnOf(openFor); if (b) { b.setAttribute('aria-expanded', 'false'); b.classList.remove('cs-typing'); if (b.dataset.w) { b.style.width = b.style.minWidth = b.style.maxWidth = ''; delete b.dataset.w; } var qi = b.querySelector('.cs-s-in'); if (qi) qi.remove(); } openFor = null; }
  }

  function choose(sel, i) {
    var o = sel.options[i]; if (!o || o.disabled) return;
    var changed = sel.selectedIndex !== i;
    sel.selectedIndex = i; paint(sel); close();
    if (changed) { sel.dispatchEvent(new Event('input', { bubbles: true })); sel.dispatchEvent(new Event('change', { bubbles: true })); }
    var b = btnOf(sel); if (b) b.focus();
  }

  function highlight(ix) {
    var rows = pop.querySelectorAll('.cs-o:not(.hid)'); if (!rows.length) return;
    activeIx = Math.max(0, Math.min(rows.length - 1, ix));
    pop.querySelectorAll('.cs-o').forEach(function (r) { r.classList.remove('act'); }); rows.forEach(function (r, k) { r.classList.toggle('act', k === activeIx); });
    rows[activeIx].scrollIntoView({ block: 'nearest' });
  }

  function open(sel) {
    close();
    var b = btnOf(sel); if (!b || b.disabled) return;
    openFor = sel; b.setAttribute('aria-expanded', 'true');
    pop = document.createElement('div'); pop.className = 'cs-p'; pop.setAttribute('role', 'listbox'); pop.tabIndex = -1;
    var list = document.createElement('div'); list.className = 'cs-list';
    Array.prototype.forEach.call(sel.options, function (o, i) {
      var r = document.createElement('div'); r.className = 'cs-o' + (i === sel.selectedIndex ? ' on' : '') + (o.disabled ? ' off' : '');
      r.setAttribute('role', 'option'); r.dataset.i = i;
      r.innerHTML = '<span class="cs-x"></span>' + (i === sel.selectedIndex ? tick : '');
      r.firstChild.textContent = o.text;
      list.appendChild(r);
    });
    var q = null;
    if (sel.options.length > 7) {
      q = document.createElement('input'); q.type = 'text'; q.className = 'cs-s-in'; q.placeholder = text(sel) || 'Type to search…'; q.autocomplete = 'off';
      q.addEventListener('input', function () {
        var t = q.value.trim().toLowerCase(), n = 0;
        list.querySelectorAll('.cs-o').forEach(function (r) { var hit = !t || r.textContent.toLowerCase().indexOf(t) !== -1; r.classList.toggle('hid', !hit); if (hit) n++; });
        var none = list.querySelector('.cs-none'); if (none) none.remove();
        if (!n) { var d = document.createElement('div'); d.className = 'cs-none'; d.textContent = 'No match'; list.appendChild(d); }
        highlight(0);
      });
      var bw = b.getBoundingClientRect().width; b.dataset.w = '1'; b.style.width = b.style.minWidth = b.style.maxWidth = bw + 'px'; b.classList.add('cs-typing'); b.insertBefore(q, b.querySelector('.cs-c'));
    }
    pop.appendChild(list); document.body.appendChild(pop);
    var rc = b.getBoundingClientRect();
    pop.style.minWidth = Math.max(rc.width, q ? 230 : 0) + 'px';
    var h = pop.offsetHeight, below = window.innerHeight - rc.bottom - 10;
    pop.style.left = Math.max(8, Math.min(rc.left, window.innerWidth - pop.offsetWidth - 8)) + 'px';
    pop.style.top = (below >= Math.min(h, 240) || rc.top < h ? rc.bottom + 4 : Math.max(8, rc.top - h - 4)) + 'px';
    highlight(sel.selectedIndex >= 0 ? Array.prototype.indexOf.call(pop.querySelectorAll('.cs-o:not(.hid)'), pop.querySelector('.cs-o.on')) : 0); if (q) { q.focus(); } else { pop.focus(); }
  }

  document.addEventListener('click', function (e) {
    if (e.target.classList && e.target.classList.contains('cs-s-in')) return;
    var b = e.target.closest && e.target.closest('.cs-b');
    if (b) { var sel = b.previousElementSibling; if (openFor === sel) close(); else open(sel); e.preventDefault(); return; }
    var r = e.target.closest && e.target.closest('.cs-o');
    if (r && pop && openFor) { choose(openFor, +r.dataset.i); return; }
    if (pop && !e.target.closest('.cs-p')) close();
  }, true);

  document.addEventListener('keydown', function (e) {
    if (!pop) {
      var b = e.target.closest && e.target.closest('.cs-b');
      if (b && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) { e.preventDefault(); open(b.previousElementSibling); }
      return;
    }
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); var s = openFor; close(); var b2 = s && btnOf(s); if (b2) b2.focus(); }
    else if (e.key === 'ArrowDown') { e.preventDefault(); highlight(activeIx + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(activeIx - 1); }
    else if (e.key === 'Enter' || (e.key === ' ' && !(e.target.classList && e.target.classList.contains('cs-s-in')))) { e.preventDefault(); var rows = pop.querySelectorAll('.cs-o:not(.hid)'); if (rows[activeIx]) choose(openFor, +rows[activeIx].dataset.i); }
  }, true);

  window.addEventListener('resize', close);
  document.addEventListener('scroll', function (e) { if (pop && !(e.target.closest && e.target.closest('.cs-p'))) close(); }, true);

  function all() { document.querySelectorAll('select').forEach(enhance); }
  document.addEventListener('change', function (e) { if (e.target.tagName === 'SELECT') paint(e.target); }, true);
  new MutationObserver(function () { all(); }).observe(document.documentElement, { childList: true, subtree: true });
  setInterval(function () { document.querySelectorAll('select.cs-native').forEach(paint); }, 500);   // a Livewire update can change a value without an event
  if (document.readyState !== 'loading') all(); else document.addEventListener('DOMContentLoaded', all);
})();

/* ---- a click anywhere on a table row does what a click on the person's name does ---- */
(function () {
  function target(tr) {
    var w = tr.querySelector('.who');
    if (!w || w.closest('[data-norow]')) return null;
    return w;
  }
  document.addEventListener('mouseover', function (e) {
    var tr = e.target.closest && e.target.closest('tbody tr');
    if (tr && !tr.classList.contains('rowlink') && target(tr)) tr.classList.add('rowlink');
  });
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t.closest) return;
    var tr = t.closest('tbody tr');
    if (!tr || !tr.classList.contains('rowlink')) return;
    if (t.closest('a, button, input, select, textarea, label, .ibtn, .cs-b, .who, [wire\\:click], [onclick], .acts, .cs-p')) return;
    var w = target(tr); if (!w) return;
    if (w.tagName === 'A' && w.href) { window.location.href = w.href; return; }
    w.click();
  });
})();

/* ---- hover words on every icon button (a floating tip, so a scrolling table cannot cut it off) ---- */
(function () {
  var tip = null, cur = null;
  function wordsFor(el) {
    var t = el.getAttribute('data-tip');
    if (t) return t;
    if (el.classList.contains('ibtn')) {
      if (el.closest('.mh')) return 'Close';
      var a = el.getAttribute('aria-label') || el.getAttribute('title');
      if (a) return a;
      var svg = el.querySelector('svg');
      var guess = { x: 'Close', eye: 'View', edit: 'Edit', trash: 'Delete', download: 'Download', upload: 'Upload', check: 'Approve', redo: 'Redo', plus: 'Add', file: 'Open File', copy: 'Copy', more: 'More', back: 'Back', arrow: 'Next', search: 'Search', bell: 'Notifications', menu: 'Menu' };
      return svg && svg.getAttribute('data-ic') && guess[svg.getAttribute('data-ic')] || '';
    }
    return '';
  }
  function hide() { if (tip) { tip.remove(); tip = null; } cur = null; }
  document.addEventListener('mouseover', function (e) {
    var el = e.target.closest && e.target.closest('[data-tip], .ibtn');
    if (!el || el === cur) return;
    var words = wordsFor(el);
    if (!words) { hide(); return; }
    hide(); cur = el;
    tip = document.createElement('div'); tip.className = 'fl-tip'; tip.textContent = words;
    document.body.appendChild(tip);
    var r = el.getBoundingClientRect(), w = tip.offsetWidth, h = tip.offsetHeight;
    var left = Math.max(6, Math.min(window.innerWidth - w - 6, r.left + r.width / 2 - w / 2));
    var top = r.top - h - 6; if (top < 6) top = r.bottom + 6;
    tip.style.left = left + 'px'; tip.style.top = top + 'px';
  });
  document.addEventListener('mouseout', function (e) { if (cur && !(e.relatedTarget && cur.contains(e.relatedTarget))) hide(); });
  ['click', 'keydown', 'scroll', 'wheel'].forEach(function (ev) { document.addEventListener(ev, hide, true); });
})();

/* ---- "Back" and "Cancel" links return to the page you came from (not a fixed page) ---- */
(function () {
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a.btn');
    if (!a || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey) return;
    var isBack = a.querySelector('svg[data-ic="back"]') || /^\s*(back|cancel)\s*$/i.test(a.textContent);
    if (!isBack || !document.referrer) return;
    try {
      var ref = new URL(document.referrer);
      if (ref.origin === location.origin && ref.href !== location.href && history.length > 1) { e.preventDefault(); history.back(); }
    } catch (err) {}
  });
})();

/* ---- org chart: zoom in and out, and export as an image ---- */
(function () {
  var KEY = 'orgZoom', scale = 1;
  try { scale = parseFloat(localStorage.getItem(KEY)) || 1; } catch (e) {}
  function els() { return { box: document.getElementById('orgBox'), inner: document.getElementById('orgZoom'), pct: document.getElementById('orgPct') }; }
  function apply() {
    var x = els(); if (!x.box || !x.inner) return;
    scale = Math.max(0.4, Math.min(1.6, scale));
    x.inner.style.transformOrigin = '0 0';
    x.inner.style.transform = scale === 1 ? '' : 'scale(' + scale + ')';
    x.inner.style.width = scale === 1 ? '' : (100 / scale) + '%';
    x.box.style.height = scale === 1 ? '' : Math.ceil(x.inner.offsetHeight * scale) + 'px';
    if (x.pct) x.pct.textContent = Math.round(scale * 100) + '%';
    try { localStorage.setItem(KEY, String(scale)); } catch (e) {}
  }
  function set(v) { scale = Math.round(v * 10) / 10; apply(); }
  function toast(m, err) { var b = document.getElementById('toasts'); if (!b) return; var t = document.createElement('div'); t.className = 'toast' + (err ? ' err' : ''); t.textContent = m; b.appendChild(t); setTimeout(function () { t.remove(); }, 3500); }
  function load(cb) {
    if (window.html2canvas) return cb();
    var s = document.createElement('script'); s.src = '/js/vendor/html2canvas.min.js'; s.onload = cb; s.onerror = function () { toast('Could not load the image tool', true); };
    document.head.appendChild(s);
  }
  function exportImage(btn) {
    var x = els(); if (!x.inner) return;
    load(function () {
      var old = { t: x.inner.style.transform, w: x.inner.style.width, h: x.box.style.height };
      x.inner.style.transform = ''; x.inner.style.width = ''; x.box.style.height = '';
      document.body.classList.add('org-exporting');
      if (btn) btn.disabled = true;
      window.html2canvas(x.inner, { scale: 2, backgroundColor: '#eef2fb', useCORS: true, logging: false }).then(function (c) {
        var a = document.createElement('a'); a.download = 'org-chart-' + new Date().toISOString().slice(0, 10) + '.png'; a.href = c.toDataURL('image/png'); document.body.appendChild(a); a.click(); a.remove();
        toast('Image saved');
      }).catch(function () { toast('Could not make the image', true); }).then(function () {
        document.body.classList.remove('org-exporting');
        x.inner.style.transform = old.t; x.inner.style.width = old.w; x.box.style.height = old.h; if (btn) btn.disabled = false; apply();
      });
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-org]'); if (!b) return;
    var k = b.getAttribute('data-org');
    if (k === 'in') set(scale + 0.1); else if (k === 'out') set(scale - 0.1); else if (k === 'reset') set(1); else if (k === 'export') exportImage(b);
  });
  document.addEventListener('wheel', function (e) {
    if (!(e.ctrlKey || e.metaKey)) return; var x = els(); if (!x.box || !x.box.contains(e.target)) return;
    e.preventDefault(); set(scale + (e.deltaY < 0 ? 0.1 : -0.1));
  }, { passive: false });
  function watch() {
    var x = els(); if (!x.inner) return; apply();
    if (window.ResizeObserver && !x.inner._ro) { x.inner._ro = new ResizeObserver(function () { var y = els(); if (y.box && scale !== 1 && !document.body.classList.contains('org-exporting')) y.box.style.height = Math.ceil(y.inner.offsetHeight * scale) + 'px'; }); x.inner._ro.observe(x.inner); }
  }
  document.addEventListener('DOMContentLoaded', watch); document.addEventListener('livewire:initialized', watch);
  if (document.readyState !== 'loading') watch();
})();

/* ---- a soft sound when a new alert arrives (the speaker button next to the bell turns it on or off) ---- */
(function () {
  var KEY = 'alertSound', ctx = null;
  function on() { try { return localStorage.getItem(KEY) !== 'off'; } catch (e) { return true; } }
  function paint() { document.body.classList.toggle('snd-muted', !on()); }
  function unlock() { try { if (!ctx) { var C = window.AudioContext || window.webkitAudioContext; if (C) ctx = new C(); } if (ctx && ctx.state === 'suspended') ctx.resume(); } catch (e) {} }
  ['click', 'keydown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, unlock, { once: false, passive: true }); });
  function ding() {
    if (!on() || !ctx || ctx.state !== 'running') return;   // browsers keep sound off until the page has been clicked once
    var t = ctx.currentTime;
    [[880, 0], [1318.5, 0.12]].forEach(function (n) {
      var o = ctx.createOscillator(), g = ctx.createGain();
      o.type = 'sine'; o.frequency.value = n[0];
      g.gain.setValueAtTime(0.0001, t + n[1]); g.gain.exponentialRampToValueAtTime(0.18, t + n[1] + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] + 0.45);
      o.connect(g); g.connect(ctx.destination); o.start(t + n[1]); o.stop(t + n[1] + 0.5);
    });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-snd="toggle"]'); if (!b) return;
    var next = !on(); try { localStorage.setItem(KEY, next ? 'on' : 'off'); } catch (x) {}
    paint(); if (next) { unlock(); setTimeout(ding, 60); }
    var t = document.getElementById('toasts'); if (t) { var m = document.createElement('div'); m.className = 'toast'; m.textContent = next ? 'Alert sound is on' : 'Alert sound is off'; t.appendChild(m); setTimeout(function () { m.remove(); }, 2500); }
  });
  document.addEventListener('livewire:init', function () { Livewire.on('notify-sound', ding); });
  document.addEventListener('DOMContentLoaded', paint); if (document.readyState !== 'loading') paint();
  window.__ding = ding;
})();

/* ---- phone: every table turns into a list of cards. Each cell gets its column heading as a small label (CSS shows it on phones only). ---- */
(function () {
  var PHONE_HIDE = ['IC / Passport', 'IC Number', 'Team', 'Manager', 'Joined', 'Source', 'Hiring Manager', 'Requested By', 'Working Days', 'Hours Worked', 'Headcount'];
  function label(root) {
    (root || document).querySelectorAll('main table').forEach(function (t) {
      if (t.classList.contains('nocards') || t.closest('.mdl')) return;
      var heads = t.querySelectorAll('thead th'); if (!heads.length) return;
      t.classList.add('cards');
      var names = Array.prototype.map.call(heads, function (h) { return (h.textContent || '').replace(/\s+/g, ' ').trim(); });
      var generic = !t.classList.contains('cmp') && !t.classList.contains('ppl') && !t.classList.contains('appr-t');
      var pkIndex = -1; names.forEach(function (n, k) { if (pkIndex < 0 && n !== '' && n !== 'ID') pkIndex = k; });
      t.querySelectorAll('tbody tr').forEach(function (tr) {
        var i = 0;
        Array.prototype.forEach.call(tr.children, function (td) {
          if (td.tagName !== 'TD') return;
          if (!td.hasAttribute('data-l')) td.setAttribute('data-l', td.colSpan > 1 ? '' : (names[i] || ''));
          if (PHONE_HIDE.indexOf(names[i]) > -1 || (names[i] === '' && td.querySelector('input[type=checkbox]') && td.children.length === 1)) td.classList.add('ph-hide');
          if (generic && td.colSpan <= 1) { if (i === pkIndex) td.classList.add('pk'); if (names[i] === 'ID') td.classList.add('ph-hide'); }
          i += td.colSpan || 1;
        });
      });
    });
  }
  var timer;
  function soon() { clearTimeout(timer); timer = setTimeout(function () { label(); }, 30); }
  document.addEventListener('DOMContentLoaded', function () {
    label();
    new MutationObserver(soon).observe(document.body, { childList: true, subtree: true });
  });
})();

/* ---- page transition: a thin bar and a soft fade while the next page opens ---- */
(function () {
  function bar() { var b = document.getElementById('pgbar'); if (!b) { b = document.createElement('div'); b.id = 'pgbar'; document.body.appendChild(b); } return b; }
  function leave() { bar(); void document.body.offsetWidth; document.body.classList.add('pg-leaving'); }
  document.addEventListener('DOMContentLoaded', bar);
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('wire:click')) return;
    var h = a.getAttribute('href'); if (!h || h.charAt(0) === '#' || /^(mailto|tel|javascript):/i.test(h)) return;
    var u; try { u = new URL(a.href, location.href); } catch (x) { return; }
    if (u.origin !== location.origin || (u.pathname === location.pathname && u.search === location.search)) return;
    leave();
  });
  document.addEventListener('submit', function (e) { var f = e.target; if (f && f.tagName === 'FORM' && !f.hasAttribute('wire:submit') && !f.hasAttribute('wire:submit.prevent') && !f.target) leave(); });
  window.addEventListener('beforeunload', function () { leave(); });
  window.addEventListener('pageshow', function (e) { if (e.persisted) document.body.classList.remove('pg-leaving'); });
})();

/* ---- check-in pop-up: live clock and the person's location ---- */
window.ciLoc = function (serverMs, tzMin, need) {
  var offset = serverMs - Date.now();
  var D = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], M = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function p(n) { return (n < 10 ? '0' : '') + n; }
  return {
    need: need, st: 'finding', title: 'Finding your location…', sub: 'Allow location when your browser asks.', clock: '', date: '', lat: null, lng: null, acc: null, busy: false, t: null,
    tick: function () { var d = new Date(Date.now() + offset + tzMin * 60000); this.clock = p(d.getUTCHours()) + ':' + p(d.getUTCMinutes()) + ':' + p(d.getUTCSeconds()); this.date = D[d.getUTCDay()] + ', ' + d.getUTCDate() + ' ' + M[d.getUTCMonth()] + ' ' + d.getUTCFullYear(); },
    start: function () {
      var s = this; this.tick(); if (!this.t) this.t = setInterval(function () { s.tick(); }, 1000);
      this.st = 'finding'; this.title = 'Finding your location…'; this.sub = 'Allow location when your browser asks.';
      if (!navigator.geolocation) { this.st = 'error'; this.title = 'Location is not available'; this.sub = 'This browser cannot share a location.'; return; }
      if (!window.isSecureContext) { this.st = 'error'; this.title = 'Location needs a secure page'; this.sub = 'Open the system with https or on localhost.'; return; }
      navigator.geolocation.getCurrentPosition(function (pos) {
        s.lat = pos.coords.latitude; s.lng = pos.coords.longitude; s.acc = Math.round(pos.coords.accuracy);
        s.st = 'ok'; s.title = 'Location found'; s.sub = 'Accurate to about ' + s.acc + ' m.';
      }, function (err) {
        if (err && err.code === 1) { s.st = 'denied'; s.title = 'Location is blocked'; s.sub = 'Allow location for this site in the address bar, then press Try Again.'; }
        else { s.st = 'error'; s.title = 'Could not find your location'; s.sub = 'Move to a spot with a better signal and press Try Again.'; }
      }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    },
    go: function (wire) { var s = this; if (this.busy) return; this.busy = true; clearInterval(this.t); this.t = null; wire.checkIn(this.lat, this.lng, this.acc).finally(function () { s.busy = false; }); }
  };
};

'use strict';
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
// numărare în română: 1 rezultat, 5 rezultate, 25 de rezultate (ca nr() din PHP)
const nr = (n, one, many) => n === 1 ? `1 ${one}` : `${n.toLocaleString('ro-RO')} ${n === 0 || (n % 100 > 0 && n % 100 < 20) ? '' : 'de '}${many}`;

// Pe ecran îngust, căutarea are un text scurt (cel lung s-ar tăia)
{ const q = $('#gq'); if (q) { const long = q.placeholder, mq = matchMedia('(max-width:820px)'), f = () => { q.placeholder = mq.matches ? 'Caută' : long; }; mq.addEventListener('change', f); f(); } }

// Meniu mobil, meniuri derulante
$$('[data-toggle]').forEach(b => b.addEventListener('click', () => {
  b.setAttribute('aria-expanded', document.getElementById(b.dataset.toggle).classList.toggle('open'));
}));
document.addEventListener('click', ev => {
  $$('details.menu[open]').forEach(d => { if (!d.contains(ev.target)) d.open = false; });
  const side = $('#meniu.open');
  if (side && !side.contains(ev.target) && !ev.target.closest('[data-toggle]')) { side.classList.remove('open'); $('[data-toggle]').setAttribute('aria-expanded', 'false'); }
});
document.addEventListener('keydown', ev => {
  if (ev.key === 'Escape') $$('details.menu[open]').forEach(d => { d.open = false; $('summary', d).focus(); });
  if (ev.key === '/' && !ev.ctrlKey && !ev.metaKey && !/^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName)) { const g = $('#gq'); if (g) { ev.preventDefault(); g.focus(); g.select(); } }
});

// Confirmări și protecție la trimitere dublă
$$('form[data-confirm]').forEach(f => f.addEventListener('submit', ev => { if (!confirm(f.dataset.confirm)) ev.preventDefault(); }));
$$('form[data-guard]').forEach(f => f.addEventListener('submit', () => setTimeout(() => $$('button', f).forEach(b => { b.disabled = true; }))));
window.addEventListener('pageshow', ev => { if (ev.persisted) $$('form[data-guard] button').forEach(b => { b.disabled = false; }); });

// Selectare și drag & drop fișiere
$$('[data-drop]').forEach(z => {
  const inp = $('input[type=file]', z), form = z.closest('form'), list = $('.picked', form), go = $('[data-on-picked]', form);
  const show = () => {
    list.replaceChildren(...[...inp.files].map(f => { const li = document.createElement('li'), s = document.createElement('small'); li.textContent = f.name; s.textContent = f.size >= 1048576 ? (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB'; li.append(s); return li; }));
    if (go) go.hidden = !inp.files.length;
  };
  inp.addEventListener('change', show);
  // pagina documentului: fișierele se încarcă imediat ce sunt alese sau trase aici
  if (form.hasAttribute('data-autoupload')) {
    if (go) go.remove();
    inp.addEventListener('change', () => {
      if (!inp.files.length) return;
      z.classList.add('busy'); $('span', z).textContent = inp.files.length === 1 ? 'Se încarcă fișierul…' : `Se încarcă ${nr(inp.files.length, 'fișier', 'fișiere')}…`;
      form.requestSubmit();
    });
    window.addEventListener('pageshow', ev => { if (ev.persisted) { z.classList.remove('busy'); $('span', z).textContent = 'Trage fișiere aici sau alege-le'; inp.value = ''; show(); } });
  }
  ['dragenter', 'dragover'].forEach(t => z.addEventListener(t, () => z.classList.add('over')));
  ['dragleave', 'drop'].forEach(t => z.addEventListener(t, () => z.classList.remove('over')));
});

// Autocompletare corespondenți
$$('[data-ac]').forEach(inp => {
  const box = inp.parentElement, hid = $('input[type=hidden]', box), ul = $('ul', box);
  let items = [], sel = -1, timer, seq = 0;
  const close = () => { ul.hidden = true; sel = -1; inp.setAttribute('aria-expanded', 'false'); inp.removeAttribute('aria-activedescendant'); };
  const pick = i => { inp.value = items[i].name; hid.value = items[i].id; close(); };
  const mark = () => { [...ul.children].forEach((li, i) => li.setAttribute('aria-selected', i === sel)); if (sel >= 0) { inp.setAttribute('aria-activedescendant', 'ac-' + sel); ul.children[sel].scrollIntoView({ block: 'nearest' }); } };
  inp.addEventListener('input', () => {
    hid.value = ''; clearTimeout(timer);
    const q = inp.value.trim(), n = ++seq;
    if (q.length < 2) return close();
    timer = setTimeout(async () => {
      try {
        const r = await fetch(inp.dataset.ac + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } });
        if (!r.ok || n !== seq) return;
        items = await r.json();
        if (n !== seq) return;
        ul.replaceChildren(...items.map((it, i) => { const li = document.createElement('li'); li.id = 'ac-' + i; li.setAttribute('role', 'option'); li.textContent = it.name; if (it.tax_id) { const s = document.createElement('small'); s.textContent = it.tax_id; li.append(s); } li.addEventListener('mousedown', ev => { ev.preventDefault(); pick(i); }); return li; }));
        ul.hidden = !items.length; sel = -1; inp.setAttribute('aria-expanded', String(!!items.length));
      } catch { close(); }
    }, 180);
  });
  inp.addEventListener('keydown', ev => {
    if (ul.hidden) return;
    if (ev.key === 'ArrowDown') { sel = (sel + 1) % items.length; mark(); ev.preventDefault(); }
    else if (ev.key === 'ArrowUp') { sel = (sel - 1 + items.length) % items.length; mark(); ev.preventDefault(); }
    else if (ev.key === 'Enter' && sel >= 0) { pick(sel); ev.preventDefault(); }
    else if (ev.key === 'Escape') close();
  });
  inp.addEventListener('blur', () => { seq++; close(); });
});

// Modificarea documentului: salvare automată, fără buton
$$('form[data-autosave]').forEach(form => {
  const status = $('[data-autosave-status]', form), version = $('[name=version]', form);
  $('[data-autosave-submit]', form)?.remove();
  const data = () => { const d = new URLSearchParams(new FormData(form)); d.delete('_csrf'); d.delete('version'); return d.toString(); };
  let saved = data(), busy = null, again = false, failed = false;
  const say = (text, cls = '') => { status.textContent = text; status.className = 'autosave ' + cls; };
  // keepalive: salvarea se termină chiar dacă utilizatorul pleacă de pe pagină
  const save = async () => {
    const now = data();
    if (now === saved) return;
    if (busy) { again = true; return busy; }
    say('Se salvează…', 'busy');
    let done; busy = new Promise(r => { done = r; });
    try {
      const body = new URLSearchParams(new FormData(form));
      const r = await fetch(form.action || location.href, { method: 'POST', body, keepalive: true, headers: { 'X-Autosave': '1', Accept: 'application/json' } });
      const j = await r.json().catch(() => ({ ok: false, error: 'Salvarea nu a reușit (răspuns neașteptat de la server). Reîncarcă pagina.' }));
      failed = !j.ok;
      if (j.ok) { saved = now; version.value = j.version; say('Salvat automat la ' + j.at + '.', 'ok'); }
      else say(j.error, 'err');
    } catch { failed = true; say('Fără conexiune la server. Modificările nu sunt salvate încă; se reîncearcă la următoarea schimbare.', 'err'); }
    busy = null; done();
    if (again) { again = false; await save(); }
  };
  form.addEventListener('change', () => save());
  form.addEventListener('focusout', () => setTimeout(save)); // după alegerea din autocompletare
  form.addEventListener('submit', ev => { ev.preventDefault(); save(); }); // Enter într-un câmp salvează pe loc
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') save(); });
  window.addEventListener('pagehide', () => save());
  // la plecarea printr-un link, pagina următoare se deschide după ce salvarea s-a terminat (cel mult 4 secunde)
  document.addEventListener('click', async ev => {
    const a = ev.target.closest('a[href]');
    if (!a || a.target || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button || (data() === saved && !busy)) return;
    ev.preventDefault();
    await Promise.race([(async () => { if (busy) await busy; await save(); if (busy) await busy; })(), new Promise(r => setTimeout(r, 4000))]);
    // salvarea a fost refuzată (ex. câmp obligatoriu gol): rămâi pe pagină, cu mesajul vizibil
    if (failed && data() !== saved) { status.scrollIntoView({ block: 'center' }); return; }
    location.href = a.href;
  });
});

// Termen propus după tipul documentului
$$('[data-types]').forEach(s => {
  const due = $('[name=due_date]', s.form); let auto = due.value === '';
  due.addEventListener('input', () => { auto = false; });
  s.addEventListener('change', () => {
    if (!auto) return;
    const n = +s.selectedOptions[0].dataset.days;
    if (!n) { due.value = ''; return; }
    const d = new Date(); d.setDate(d.getDate() + n);
    due.value = [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
  });
});

// Repartizare: persoanele se filtrează după departament
$$('[data-dep]').forEach(dep => {
  if (dep.tagName !== 'SELECT') return;
  const ppl = $('[data-people]', dep.form), all = [...ppl.options];
  dep.addEventListener('change', () => { ppl.replaceChildren(...all.filter(o => !o.value || !dep.value || o.dataset.dep === dep.value)); ppl.value = ''; });
});

$$('[data-shows]').forEach(c => c.addEventListener('change', () => { document.getElementById(c.dataset.shows).hidden = !c.checked; }));

// Previzualizare fișiere într-o fereastră: PDF, imagini (zoom, rotire), tabele, documente, text; căutare în conținut
const dlg = $('#viewer');
if (dlg) {
  const items = $$('[data-view]'), body = $('[data-v-body]', dlg), title = $('[data-v-title]', dlg), count = $('[data-v-count]', dlg);
  const findBox = $('[data-v-findbox]', dlg), find = $('[data-v-find]', dlg), hits = $('[data-v-hits]', dlg), imgTools = $('[data-v-imgtools]', dlg), pct = $('[data-v-pct]', dlg);
  const btn = n => $(`[data-v="${n}"]`, dlg), ext = $('[data-v-ext]', dlg), dl = $('[data-v-dl]', dlg);
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
  const cache = new Map();
  let cur = -1, mode = 'orig', seq = 0, img = null, marks = [], markAt = -1, rows = null;

  // căutare fără diacritice și fără majuscule; un caracter din text = un caracter în forma pliată
  const fold = s => s.split('').map(c => { const f = c.normalize('NFD').replace(/\p{Mn}/gu, '').toLowerCase(); return f.length === 1 ? f : c.toLowerCase().charAt(0) || c; }).join('');
  const highlight = (node, q) => {
    const text = node.textContent, f = fold(text); let i = f.indexOf(q), last = 0, n = 0;
    if (!q || i < 0) { node.replaceChildren(text); return 0; }
    const out = [];
    while (i >= 0) { out.push(text.slice(last, i)); const m = el('mark', null, text.slice(i, i + q.length)); out.push(m); marks.push(m); n++; last = i + q.length; i = f.indexOf(q, last); }
    out.push(text.slice(last)); node.replaceChildren(...out); return n;
  };
  const runFind = () => {
    const q = fold(find.value.trim()); marks = []; markAt = -1;
    $$('[data-searchable]', body).forEach(n => highlight(n, q));
    if (rows) { rows.forEach(r => { r.hidden = q !== '' && !fold(r.textContent).includes(q); }); marks = marks.filter(m => !m.closest('tr[hidden]')); }
    hits.textContent = q ? (marks.length ? nr(marks.length, 'rezultat', 'rezultate') : 'niciun rezultat') : '';
    if (marks.length) step(1);
  };
  const step = d => { if (!marks.length) return; marks[markAt]?.classList.remove('on'); markAt = (markAt + d + marks.length) % marks.length; marks[markAt].classList.add('on'); marks[markAt].scrollIntoView({ block: 'center', inline: 'nearest' }); hits.textContent = `${markAt + 1} din ${marks.length}`; };

  const message = (msg, withDl = true) => { const box = el('div', 'viewer-msg'); box.append(el('p', null, msg)); if (withDl) { const a = el('a', 'btn primary', 'Descarcă fișierul'); a.href = items[cur].dataset.dl; box.append(a); } return box; };

  const renderData = r => {
    rows = null;
    if (r.kind === 'none') return [message(r.message)];
    if (r.kind === 'text') { const pre = el('pre', 'viewer-text', r.text); pre.dataset.searchable = ''; const out = [pre]; if (r.extracted) out.unshift(el('p', 'viewer-note', 'Text extras automat din fișier; aspectul original nu se păstrează.')); return out; }
    if (r.kind === 'paras') {
      const art = el('article', 'viewer-doc');
      if (!r.paras.length) return [message('Documentul nu conține text.')];
      r.paras.forEach(([t, h]) => { const p = el(h ? 'h3' : 'p', null, t); p.dataset.searchable = ''; art.append(p); });
      return [art];
    }
    // tabele: o filă pentru fiecare foaie
    const wrap = el('div', 'viewer-sheets'), tabs = el('div', 'viewer-tabs'), holder = el('div', 'viewer-grid');
    const show = i => {
      $$('button', tabs).forEach((b, j) => b.setAttribute('aria-selected', i === j));
      const s = r.sheets[i]; if (!s || !s.rows.length) { holder.replaceChildren(message('Foaia este goală.', false)); rows = []; return; }
      const width = Math.max(...s.rows.map(x => x.length)), t = el('table', 'viewer-table'), head = el('thead'), tb = el('tbody');
      const tr = (cells, n, tag) => { const row = el('tr'); row.append(el('th', 'rn', n)); for (let c = 0; c < width; c++) { const td = el(tag, null, cells[c] ?? ''); td.dataset.searchable = ''; row.append(td); } return row; };
      head.append(tr(s.rows[0], '', 'th')); s.rows.slice(1).forEach((x, i) => tb.append(tr(x, String(i + 2), 'td')));
      t.append(head, tb); holder.replaceChildren(t); rows = [...tb.rows];
      if (find.value.trim()) runFind();
    };
    if (!r.sheets.length) return [message('Fișierul nu conține date.')];
    if (r.sheets.length > 1) { r.sheets.forEach((s, i) => { const b = el('button', null, s.name || `Foaia ${i + 1}`); b.type = 'button'; b.setAttribute('role', 'tab'); b.addEventListener('click', () => show(i)); tabs.append(b); }); wrap.append(tabs); }
    wrap.append(holder); queueMicrotask(() => show(0));
    return [wrap];
  };

  // imagine: potrivire în fereastră, zoom, rotire, deplasare prin tragere
  const layoutImg = () => {
    if (!img || !img.im.naturalWidth) return;
    const { im, box } = img, rot = img.rot % 180 !== 0, nw = im.naturalWidth, nh = im.naturalHeight;
    const W = body.clientWidth - 24, H = body.clientHeight - 24, bw = rot ? nh : nw, bh = rot ? nw : nh;
    const s = img.fit ? Math.min(1, W / bw, H / bh) : img.scale; img.scale = s;
    im.style.width = nw * s + 'px'; im.style.height = nh * s + 'px'; im.style.transform = `translate(-50%, -50%) rotate(${img.rot}deg)`;
    box.style.width = bw * s + 'px'; box.style.height = bh * s + 'px';
    pct.textContent = Math.round(s * 100) + '%';
  };
  const zoom = (f, cx, cy) => {
    if (!img) return;
    const old = img.scale, s = Math.min(8, Math.max(0.05, old * f));
    const x = (body.scrollLeft + (cx ?? body.clientWidth / 2)) / old, y = (body.scrollTop + (cy ?? body.clientHeight / 2)) / old;
    img.fit = false; img.scale = s; layoutImg();
    body.scrollLeft = x * s - (cx ?? body.clientWidth / 2); body.scrollTop = y * s - (cy ?? body.clientHeight / 2);
  };
  body.addEventListener('wheel', ev => { if (!img || !(ev.ctrlKey || ev.metaKey)) return; ev.preventDefault(); const r = body.getBoundingClientRect(); zoom(ev.deltaY < 0 ? 1.15 : 1 / 1.15, ev.clientX - r.left, ev.clientY - r.top); }, { passive: false });
  let drag = null;
  body.addEventListener('pointerdown', ev => { if (!img || ev.button !== 0) return; drag = { x: ev.clientX, y: ev.clientY, l: body.scrollLeft, t: body.scrollTop }; body.setPointerCapture(ev.pointerId); body.classList.add('grab'); });
  body.addEventListener('pointermove', ev => { if (drag) { body.scrollLeft = drag.l - (ev.clientX - drag.x); body.scrollTop = drag.t - (ev.clientY - drag.y); } });
  ['pointerup', 'pointercancel'].forEach(t => body.addEventListener(t, () => { drag = null; body.classList.remove('grab'); }));
  body.addEventListener('dblclick', ev => { if (!img) return; const r = body.getBoundingClientRect(); if (img.fit) zoom(1 / img.scale, ev.clientX - r.left, ev.clientY - r.top); else { img.fit = true; layoutImg(); } });
  new ResizeObserver(() => { if (img?.fit) layoutImg(); }).observe(body);

  const load = async (it, url) => {
    if (cache.has(url)) return cache.get(url);
    const r = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error(r.status);
    const data = await r.json(); cache.set(url, data); return data;
  };

  const render = async () => {
    const it = items[cur], k = it.dataset.kind, n = ++seq, original = mode === 'orig' && k !== 'data';
    img = null; rows = null; marks = []; hits.textContent = '';
    body.className = 'viewer-body'; body.scrollTo(0, 0);
    imgTools.hidden = !(original && k === 'img');
    findBox.hidden = original;
    btn('text').hidden = k === 'data'; btn('text').setAttribute('aria-pressed', mode === 'text');
    if (original && k === 'pdf') { const f = el('iframe', 'viewer-frame'); f.title = it.textContent; f.src = it.dataset.src; body.replaceChildren(f); return; }
    if (original && k === 'img') {
      const im = el('img'), box = el('div', 'viewer-img'); im.alt = it.textContent; im.draggable = false;
      img = { im, box, fit: true, scale: 1, rot: 0 }; box.append(im); body.classList.add('img'); body.replaceChildren(box);
      im.addEventListener('load', layoutImg); im.addEventListener('error', () => body.replaceChildren(message('Imaginea nu poate fi afișată.'))); im.src = it.dataset.src; return;
    }
    body.replaceChildren(el('p', 'viewer-loading', 'Se încarcă…'));
    try {
      const data = await load(it, it.dataset.api + (mode === 'text' ? '?text=1' : ''));
      if (n !== seq) return;
      body.replaceChildren(...renderData(data));
      if (find.value.trim()) runFind();
    } catch { if (n === seq) body.replaceChildren(message('Previzualizarea nu a putut fi încărcată.')); }
  };

  const open = i => {
    cur = (i + items.length) % items.length; mode = 'orig';
    const it = items[cur];
    title.textContent = it.textContent; title.title = it.textContent;
    count.textContent = items.length > 1 ? `${cur + 1} / ${items.length}` : '';
    btn('prev').hidden = btn('next').hidden = items.length < 2;
    ext.hidden = !it.dataset.src; if (it.dataset.src) ext.href = it.dataset.src;
    dl.href = it.dataset.dl;
    if (!dlg.open) { dlg.showModal(); document.documentElement.classList.add('modal-open'); }
    history.replaceState(null, '', '#fisier-' + it.dataset.view);
    render();
  };
  const close = () => dlg.close();
  dlg.addEventListener('close', () => { seq++; body.replaceChildren(); img = null; document.documentElement.classList.remove('modal-open'); history.replaceState(null, '', location.pathname + location.search); });

  items.forEach((a, i) => a.addEventListener('click', ev => { if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button) return; ev.preventDefault(); open(i); }));
  $$('[data-view-first]').forEach(b => b.addEventListener('click', () => open(0)));
  btn('prev').addEventListener('click', () => open(cur - 1));
  btn('next').addEventListener('click', () => open(cur + 1));
  btn('close').addEventListener('click', close);
  btn('text').addEventListener('click', () => { mode = mode === 'text' ? 'orig' : 'text'; render(); });
  btn('zin').addEventListener('click', () => zoom(1.25));
  btn('zout').addEventListener('click', () => zoom(0.8));
  btn('fit').addEventListener('click', () => { if (!img) return; if (img.fit) zoom(1 / img.scale); else { img.fit = true; layoutImg(); } });
  btn('rot').addEventListener('click', () => { if (img) { img.rot = (img.rot + 90) % 360; layoutImg(); } });
  dlg.addEventListener('click', ev => { if (ev.target === dlg) close(); }); // clic pe fundal
  let t; find.addEventListener('input', () => { clearTimeout(t); t = setTimeout(runFind, 150); });
  find.addEventListener('keydown', ev => { if (ev.key === 'Enter') { ev.preventDefault(); step(ev.shiftKey ? -1 : 1); } });
  dlg.addEventListener('keydown', ev => {
    const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName);
    if ((ev.ctrlKey || ev.metaKey) && ev.key === 'f' && !findBox.hidden) { ev.preventDefault(); find.focus(); find.select(); return; }
    if (typing || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    const k = ev.key, act = { ArrowLeft: () => open(cur - 1), ArrowRight: () => open(cur + 1), '+': () => zoom(1.25), '=': () => zoom(1.25), '-': () => zoom(0.8), '0': () => btn('fit').click(), r: () => btn('rot').click(), t: () => { if (!btn('text').hidden) btn('text').click(); }, '/': () => { if (!findBox.hidden) find.focus(); } }[k];
    if (act && !(['ArrowLeft', 'ArrowRight'].includes(k) && items.length < 2)) { ev.preventDefault(); act(); }
  });
  // legătură directă: /documente/12#fisier-34 deschide fișierul
  const fromHash = () => { const m = location.hash.match(/^#fisier-(\d+)$/), i = m ? items.findIndex(a => a.dataset.view === m[1]) : -1; if (i >= 0 && i !== cur) open(i); else if (i >= 0 && !dlg.open) open(i); };
  fromHash(); window.addEventListener('hashchange', fromHash);
}

// Coduri QR generate local
$$('[data-qr]').forEach(el => {
  const q = qrcode(0, 'M'); q.addData(el.dataset.qr); q.make();
  const n = q.getModuleCount(); let p = '';
  for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) if (q.isDark(r, c)) p += `M${c + 2} ${r + 2}h1v1h-1z`;
  el.innerHTML = `<svg viewBox="0 0 ${n + 4} ${n + 4}" role="img" aria-label="Cod QR" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h${n + 4}v${n + 4}H0z"/><path d="${p}"/></svg>`;
});
$$('[data-print]').forEach(b => b.addEventListener('click', () => print()));
$$('[data-back]').forEach(b => b.addEventListener('click', () => { history.length > 1 ? history.back() : location.assign('/'); }));

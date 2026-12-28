'use strict';
const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];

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

// Previzualizare fișiere
const frame = $('.preview');
if (frame) {
  $$('[data-preview]').forEach(a => a.addEventListener('click', () => { frame.hidden = false; const b = $('[data-open-preview]'); if (b) b.hidden = true; frame.scrollIntoView({ block: 'nearest' }); }));
  $$('[data-open-preview]').forEach(b => b.addEventListener('click', () => { frame.hidden = false; frame.src = b.dataset.openPreview; b.hidden = true; }));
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

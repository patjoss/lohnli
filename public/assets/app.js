// Daten aus <script type="application/json" id="…"> (CSP ohne Inline-Skripte)
const jsonData = id => { const el = document.getElementById(id); try { return el ? JSON.parse(el.textContent) : null; } catch (e) { return null; } };

// Passkeys (WebAuthn) – Client
(function () {
  const b64u = {
    enc: buf => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''),
    dec: s => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4)), c => c.charCodeAt(0)),
  };
  const csrf = () => (document.querySelector('meta[name=csrf]') || {}).content || '';
  async function post(action, body) {
    const r = await fetch('index.php?a=' + action, {
      method: 'POST', credentials: 'same-origin',
      headers: {'Content-Type': 'application/json', 'X-CSRF': csrf()},
      body: JSON.stringify(body || {}),
    });
    const j = await r.json().catch(() => ({error: 'Serverfehler (' + r.status + ')'}));
    if (!r.ok || j.error) throw new Error(j.error || 'Fehler');
    return j;
  }
  function msg(el, text, err) {
    if (!el) { if (err) alert(text); return; }
    el.textContent = text; el.className = 'pk-msg ' + (err ? 'err' : 'ok'); el.hidden = false;
  }

  window.pkSupported = () => !!(window.PublicKeyCredential && navigator.credentials);

  window.pkRegister = async function (name, msgEl, base) {
    base = base || 'pk_reg';
    try {
      const o = await post(base + '_options');
      o.challenge = b64u.dec(o.challenge);
      o.user.id = b64u.dec(o.user.id);
      o.excludeCredentials = (o.excludeCredentials || []).map(c => ({...c, id: b64u.dec(c.id)}));
      const cred = await navigator.credentials.create({publicKey: o});
      const j = await post(base + '_finish', {
        name: name || '',
        clientDataJSON: b64u.enc(cred.response.clientDataJSON),
        attestationObject: b64u.enc(cred.response.attestationObject),
      });
      msg(msgEl, 'Passkey gespeichert.', false);
      setTimeout(() => { if (typeof j.next === 'string') location.href = './' + j.next; else location.reload(); }, 700);
    } catch (e) {
      msg(msgEl, e.name === 'NotAllowedError' ? 'Abgebrochen.' : (e.name === 'InvalidStateError' ? 'Dieses Gerät hat bereits einen Passkey.' : e.message), true);
    }
  };

  window.pkLogin = async function (msgEl, next) {
    try {
      const o = await post('pk_login_options');
      o.challenge = b64u.dec(o.challenge);
      const a = await navigator.credentials.get({publicKey: o, mediation: 'optional'});
      await post('pk_login_finish', {
        id: b64u.enc(a.rawId),
        clientDataJSON: b64u.enc(a.response.clientDataJSON),
        authenticatorData: b64u.enc(a.response.authenticatorData),
        signature: b64u.enc(a.response.signature),
      });
      location.href = './' + (next ? '?' + next : '');
    } catch (e) {
      msg(msgEl, e.name === 'NotAllowedError' ? 'Abgebrochen oder kein Passkey gefunden.' : e.message, true);
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-pk-only]').forEach(el => { if (!pkSupported()) el.hidden = true; });
    // Mobile Navigation
    const t = document.querySelector('.nav-toggle');
    if (t) t.addEventListener('click', () => document.body.classList.toggle('nav-open'));
    // Bestätigungen
    document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));
    document.querySelectorAll('button[data-confirm-btn]').forEach(b => b.addEventListener('click', e => { if (!confirm(b.dataset.confirmBtn)) e.preventDefault(); }));
    // QR-Codes (Personenseite, Karte, Aushang)
    document.querySelectorAll('[data-qr]').forEach(el => { if (window.QRCode) new QRCode(el, {text: el.dataset.qr, width: +el.dataset.size || 200, height: +el.dataset.size || 200, correctLevel: QRCode.CorrectLevel.M}); });
    // Erinnerung: Felder je nach Regel
    const rr = document.getElementById('remRule');
    if (rr) { const w = document.getElementById('remWd'), d = document.getElementById('remDay'); const u = () => { w.hidden = ['dom', 'lastday'].includes(rr.value); d.hidden = rr.value !== 'dom'; }; rr.addEventListener('change', u); u(); }
  });
  // Drucken, automatisch absenden, Passkeys, Zahlungsdatei – ohne Inline-Handler
  document.addEventListener('click', ev => {
    const t = ev.target.closest('[data-print], [data-pk-login], [data-pk-register], [data-pain-submit]');
    if (!t) return;
    if (t.hasAttribute('data-print')) { window.print(); return; }
    if (t.hasAttribute('data-pk-login')) { window.pkLogin(document.getElementById('pkmsg'), t.dataset.next || ''); return; }
    if (t.hasAttribute('data-pk-register')) { window.pkRegister((document.getElementById('pkname') || {}).value, document.getElementById('pkmsg'), t.dataset.pkRegister); return; }
    if (t.hasAttribute('data-pain-submit')) {
      const ids = [...document.querySelectorAll('.sel:checked')].map(c => c.value).join(',');
      if (!ids) { ev.preventDefault(); alert('Bitte mindestens eine Abrechnung markieren.'); return; }
      document.getElementById('ids').value = ids;
    }
  });
  document.addEventListener('change', ev => { if (ev.target.matches('select[data-autosubmit]')) ev.target.form.submit(); });
})();

// Moderne Upload-Fläche: Ziehen & Ablegen, Kamera, Vorschaubilder
(function () {
  const fmt = b => b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  const svg = p => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
  const IC = {
    up: svg('<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/>'),
    cam: svg('<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>'),
    file: svg('<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/>'),
    x: svg('<path d="M6 6l12 12M18 6L6 18"/>'),
  };
  function enhance(input) {
    if (input.dataset.enhanced) return;
    input.dataset.enhanced = 1;
    const multi = input.multiple;
    const t = input.dataset;
    const box = document.createElement('div');
    box.className = 'drop';
    box.innerHTML =
      '<div class="drop-zone"><span class="drop-ic">' + IC.up + '</span>' +
      '<b>' + (t.title || (multi ? 'Dateien hierher ziehen' : 'Datei hierher ziehen')) + '</b>' +
      '<span class="drop-sub">' + (t.sub || 'oder auswählen') + '</span>' +
      '<span class="drop-btns"><button type="button" class="btn sm drop-pick">' + IC.file + ' ' + (t.pick || 'Auswählen') + '</button>' +
      '<button type="button" class="btn sm drop-cam">' + IC.cam + ' ' + (t.cam || 'Foto aufnehmen') + '</button></span></div>' +
      '<div class="drop-list"></div>';
    input.parentNode.insertBefore(box, input);
    box.appendChild(input);
    input.classList.add('drop-input');
    const cam = document.createElement('input');
    cam.type = 'file'; cam.accept = 'image/*'; cam.setAttribute('capture', 'environment'); cam.className = 'drop-input';
    box.appendChild(cam);
    const list = box.querySelector('.drop-list');
    let files = [];
    const sync = () => {
      const dt = new DataTransfer();
      files.forEach(f => dt.items.add(f));
      input.files = dt.files;
      list.innerHTML = '';
      box.classList.toggle('has-files', files.length > 0);
      files.forEach((f, i) => {
        const row = document.createElement('div');
        row.className = 'drop-item';
        const thumb = f.type.startsWith('image/') ? '<img alt="" src="' + URL.createObjectURL(f) + '">' : '<span class="drop-fic">' + IC.file + '<small>' + (f.name.split('.').pop() || '').toUpperCase().slice(0, 4) + '</small></span>';
        row.innerHTML = thumb + '<span class="drop-meta"><b></b><small>' + fmt(f.size) + '</small></span><button type="button" class="drop-rm" title="Entfernen">' + IC.x + '</button>';
        row.querySelector('b').textContent = f.name;
        row.querySelector('.drop-rm').onclick = () => { files.splice(i, 1); sync(); };
        list.appendChild(row);
      });
    };
    const add = fl => { const arr = Array.from(fl || []); files = multi ? files.concat(arr) : arr.slice(0, 1); sync(); };
    box.querySelector('.drop-pick').onclick = () => input.click();
    box.querySelector('.drop-cam').onclick = () => cam.click();
    box.querySelector('.drop-zone').addEventListener('click', e => { if (!e.target.closest('button')) input.click(); });
    input.addEventListener('change', () => { if (input.files.length && !input._syncing) { const arr = Array.from(input.files); files = multi ? files.concat(arr.filter(f => !files.includes(f))) : arr.slice(0, 1); input._syncing = true; sync(); input._syncing = false; } });
    cam.addEventListener('change', () => { add(cam.files); cam.value = ''; });
    ['dragenter', 'dragover'].forEach(ev => box.addEventListener(ev, e => { e.preventDefault(); box.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => box.addEventListener(ev, e => { e.preventDefault(); box.classList.remove('over'); }));
    box.addEventListener('drop', e => add(e.dataTransfer.files));
    // Pflichtfeld: Formular erst senden, wenn eine Datei gewählt ist
    if (input.required) { input.required = false; input.form && input.form.addEventListener('submit', e => { if (!files.length) { e.preventDefault(); box.classList.add('need'); setTimeout(() => box.classList.remove('need'), 1200); } }); }
  }
  document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('input[type=file][data-drop]').forEach(enhance));
})();

// Werte mit einem Klick kopieren (AHVeasy-Eingabehilfe)
document.addEventListener('click', ev => {
  const b = ev.target.closest('[data-copy]');
  if (!b) return;
  const v = b.dataset.copy, done = () => { b.classList.add('done'); setTimeout(() => b.classList.remove('done'), 1200); };
  if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(v).then(done);
  else { const t = document.createElement('textarea'); t.value = v; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
});

// Abrechnungen: Suche über alle Jahre
document.addEventListener('DOMContentLoaded', () => {
  const q = document.getElementById('listSearch');
  if (!q) return;
  const yrs = [...document.querySelectorAll('details.yr')];
  const initial = yrs.map(d => d.open);
  const run = () => {
    const words = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    let n = 0;
    yrs.forEach((d, i) => {
      let hit = 0;
      d.querySelectorAll('tr.lrow').forEach(tr => {
        const ok = words.every(w => tr.dataset.s.includes(w) || d.dataset.year === w);
        tr.hidden = !ok; if (ok) hit++;
      });
      n += hit;
      d.hidden = words.length > 0 && hit === 0;
      d.open = words.length ? hit > 0 : initial[i];
    });
    document.getElementById('listCount').textContent = words.length ? n + ' Treffer' : '';
    document.getElementById('listNone').hidden = !words.length || n > 0;
  };
  q.addEventListener('input', run);
  q.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); if (e.key === 'Escape') { q.value = ''; run(); } });
});

// Abrechnungen: Vergleich als Diagramm (Jahre übereinander, Monate vergleichen, Jahressummen)
document.addEventListener('DOMContentLoaded', () => {
  const D = jsonData('cmp-data'), box = document.getElementById('cmpChart');
  if (!D || !box) return;
  const PAL = ['#0f766e', '#6366f1', '#d97706', '#db2777', '#0284c7', '#65a30d', '#7c3aed', '#94a3b8'];
  const years = [...new Set(D.rows.map(r => r[0]))].sort((a, b) => b - a);
  const color = y => PAL[years.indexOf(y) % PAL.length];
  const st = {mode: 'years', metric: 3, emp: 0, years: new Set(years.slice(0, 3)), months: new Set([...Array(12).keys()].map(i => i + 1))};
  const $ = id => document.getElementById(id);
  const isH = () => st.metric === 5;
  const fmt = v => isH() ? v.toFixed(2).replace(/\.?0+$/, '') + ' h' : v.toLocaleString('de-CH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  const fmtAx = v => isH() ? v + ' h' : v >= 1000 ? (v / 1000).toLocaleString('de-CH') + "'000" : String(v);
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const short = m => D.months[m - 1].slice(0, 3);

  // Werte pro Jahr und Monat (null = keine Abrechnung)
  const val = (y, m) => {
    let s = null;
    D.rows.forEach(r => { if (r[0] === y && r[1] === m && (!st.emp || r[2] === st.emp)) s = (s || 0) + r[st.metric]; });
    return s === null ? null : Math.round(s * 100) / 100;
  };
  const total = (y, months) => months.reduce((a, m) => a + (val(y, m) || 0), 0);
  const nice = max => { if (max <= 0) return 1; const p = Math.pow(10, Math.floor(Math.log10(max))); for (const f of [1, 2, 2.5, 5, 10]) if (f * p >= max) return f * p; return 10 * p; };

  function chips() {
    $('cmpYears').innerHTML = years.map(y => `<button type="button" class="chip-btn ${st.years.has(y) ? 'on' : ''}" data-y="${y}" style="--c:${color(y)}"><i></i>${y}</button>`).join('');
    $('cmpMonths').innerHTML = D.months.map((n, i) => `<button type="button" class="chip-btn ${st.months.has(i + 1) ? 'on' : ''}" data-m="${i + 1}">${esc(n.slice(0, 3))}</button>`).join('')
      + '<button type="button" class="chip-btn link" data-mall="1">alle</button>';
    $('cmpMonths').hidden = st.mode !== 'months';
  }

  function frame(W, H, P, max, xLabels, xPos) {
    let s = '';
    const step = nice(max) / 4, top = step * 4;
    for (let i = 0; i <= 4; i++) {
      const v = step * i, y = H - P.b - (H - P.t - P.b) * v / top;
      s += `<line x1="${P.l}" x2="${W - P.r}" y1="${y}" y2="${y}" class="g${i ? '' : ' base'}"/><text x="${P.l - 8}" y="${y + 4}" class="ax" text-anchor="end">${fmtAx(Math.round(v * 100) / 100)}</text>`;
    }
    xLabels.forEach((l, i) => { s += `<text x="${xPos(i)}" y="${H - P.b + 18}" class="ax" text-anchor="middle">${esc(l)}</text>`; });
    return [s, v => H - P.b - (H - P.t - P.b) * v / top];
  }

  function draw() {
    const W = 760, H = 300, P = {l: 56, r: 16, t: 14, b: 30};
    const sel = years.filter(y => st.years.has(y)).sort((a, b) => a - b);
    const months = [...st.months].sort((a, b) => a - b);
    let svg = '', sum = '';
    if (!sel.length) { box.innerHTML = '<div class="empty small">Mindestens ein Jahr wählen.</div>'; $('cmpSum').innerHTML = ''; return; }

    if (st.mode === 'years') {
      const all = [...Array(12).keys()].map(i => i + 1);
      const max = Math.max(1, ...sel.flatMap(y => all.map(m => val(y, m) || 0)));
      const x = i => P.l + 14 + (W - P.l - P.r - 28) * i / 11;
      const [g, yy] = frame(W, H, P, max, all.map(short), x);
      svg += g;
      sel.forEach(y => {
        let d = '', pen = false;
        all.forEach((m, i) => { const v = val(y, m); if (v === null) { pen = false; return; } d += (pen ? 'L' : 'M') + x(i).toFixed(1) + ' ' + yy(v).toFixed(1); pen = true; });
        const w = y === D.cur ? 3 : 2;
        svg += `<path d="${d}" fill="none" stroke="${color(y)}" stroke-width="${w}" stroke-linejoin="round" stroke-linecap="round"/>`;
        all.forEach((m, i) => { const v = val(y, m); if (v !== null) svg += `<circle cx="${x(i)}" cy="${yy(v)}" r="${y === D.cur ? 4 : 3}" fill="${color(y)}" stroke="#fff" stroke-width="1.5"><title>${D.months[m - 1]} ${y}: ${fmt(v)}</title></circle>`; });
      });
    } else if (st.mode === 'months') {
      if (!months.length) { box.innerHTML = '<div class="empty small">Mindestens einen Monat wählen.</div>'; $('cmpSum').innerHTML = ''; return; }
      const max = Math.max(1, ...sel.flatMap(y => months.map(m => val(y, m) || 0)));
      const gw = (W - P.l - P.r) / months.length, x = i => P.l + gw * (i + .5);
      const [g, yy] = frame(W, H, P, max, months.map(m => months.length > 6 ? short(m) : D.months[m - 1]), x);
      svg += g;
      const bw = Math.min(28, (gw * .78) / sel.length);
      months.forEach((m, i) => sel.forEach((y, j) => {
        const v = val(y, m); if (v === null) return;
        const bx = x(i) - bw * sel.length / 2 + j * bw, by = yy(v);
        svg += `<rect x="${bx + 1}" y="${by}" width="${bw - 2}" height="${Math.max(0, yy(0) - by)}" rx="3" fill="${color(y)}"><title>${D.months[m - 1]} ${y}: ${fmt(v)}</title></rect>`;
      }));
    } else {
      const all = [...Array(12).keys()].map(i => i + 1);
      const tots = sel.map(y => total(y, all));
      const max = Math.max(1, ...tots);
      const gw = (W - P.l - P.r) / sel.length, x = i => P.l + gw * (i + .5);
      const [g, yy] = frame(W, H, P, max, sel.map(String), x);
      svg += g;
      const bw = Math.min(90, gw * .55);
      sel.forEach((y, i) => {
        const v = tots[i], by = yy(v), n = all.filter(m => val(y, m) !== null).length;
        svg += `<rect x="${x(i) - bw / 2}" y="${by}" width="${bw}" height="${yy(0) - by}" rx="4" fill="${color(y)}"><title>${y}: ${fmt(v)} (${n} Monate)</title></rect>`
             + `<text x="${x(i)}" y="${by - 7}" class="val" text-anchor="middle">${fmt(v)}</text>`;
      });
    }
    box.innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Vergleich">${svg}</svg>`;

    // Zusammenfassung: Summe pro Jahr über die gewählten Monate, Veränderung zum Vorjahr
    const ms = st.mode === 'months' ? months : [...Array(12).keys()].map(i => i + 1);
    const label = st.mode === 'months' && months.length < 12 ? months.map(short).join(', ') : 'ganzes Jahr';
    sum = sel.slice().reverse().map(y => {
      const t = total(y, ms), n = ms.filter(m => val(y, m) !== null).length;
      // Veränderung zum Vorjahr nur über Monate, die in beiden Jahren abgerechnet sind
      const both = years.includes(y - 1) ? ms.filter(m => val(y, m) !== null && val(y - 1, m) !== null) : [];
      const prev = both.length ? total(y - 1, both) : 0;
      const dlt = prev ? (total(y, both) - prev) / prev * 100 : null;
      return `<div class="cs"><i style="background:${color(y)}"></i><b>${y}</b><span>${fmt(t)}</span><small>${n} Mt. · Ø ${fmt(n ? t / n : 0)}${dlt === null ? '' : ` · <em class="${dlt >= 0 ? 'up' : 'down'}">${dlt >= 0 ? '+' : ''}${dlt.toFixed(1)} % zum Vorjahr</em>${both.length < n ? ` <span title="nur Monate, die in beiden Jahren abgerechnet sind">(${both.length} gl. Mt.)</span>` : ''}`}</small></div>`;
    }).join('');
    $('cmpSum').innerHTML = `<div class="small mut" style="margin-bottom:6px">Summe ${esc(label)}</div><div class="cs-row">${sum}</div>`;
  }

  document.querySelectorAll('.cmp-mode a').forEach(a => a.addEventListener('click', e => {
    e.preventDefault(); st.mode = a.dataset.mode;
    document.querySelectorAll('.cmp-mode a').forEach(b => b.classList.toggle('on', b === a));
    chips(); draw();
  }));
  $('cmpMetric').addEventListener('change', e => { st.metric = +e.target.value; draw(); });
  if ($('cmpEmp')) $('cmpEmp').addEventListener('change', e => { st.emp = +e.target.value; draw(); });
  document.getElementById('cmp').addEventListener('click', e => {
    const b = e.target.closest('.chip-btn'); if (!b) return;
    if (b.dataset.y) { const y = +b.dataset.y; st.years.has(y) ? st.years.delete(y) : st.years.add(y); }
    else if (b.dataset.mall) { st.months = st.months.size === 12 ? new Set() : new Set([...Array(12).keys()].map(i => i + 1)); }
    else if (b.dataset.m) { const m = +b.dataset.m; st.months.has(m) ? st.months.delete(m) : st.months.add(m); }
    chips(); draw();
  });
  chips(); draw();
});

// Register (z. B. Personenseite): Panels mit data-panel="a b", Auswahl über #Anker oder Klick
document.addEventListener('DOMContentLoaded', () => {
  const nav = document.querySelector('[data-tabs]');
  if (!nav) return;
  const btns = [...nav.querySelectorAll('[data-tab]')];
  const panels = [...document.querySelectorAll('[data-panel]')];
  const show = (k, push) => {
    btns.forEach(b => b.classList.toggle('on', b.dataset.tab === k));
    panels.forEach(p => { p.hidden = !p.dataset.panel.split(' ').includes(k); });
    if (push) history.replaceState(null, '', '#t-' + k);
    try { sessionStorage.setItem('ptab:' + location.search, k); } catch (e) {}
  };
  btns.forEach(b => b.addEventListener('click', () => show(b.dataset.tab, true)));
  const h = location.hash.slice(1);
  let k = null, target = null;
  if (nav.dataset.force) k = nav.dataset.force;
  else if (h.startsWith('t-')) k = h.slice(2);
  else if (h && (target = document.getElementById(h))) { const p = target.closest('[data-panel]'); if (p) k = p.dataset.panel.split(' ')[0]; }
  if (!k || !btns.some(b => b.dataset.tab === k)) { try { k = sessionStorage.getItem('ptab:' + location.search); } catch (e) {} }
  const def = nav.dataset.default;
  if (!k || !btns.some(b => b.dataset.tab === k)) k = def && btns.some(b => b.dataset.tab === def) ? def : btns[0].dataset.tab;
  show(k, false);
  if (target) setTimeout(() => target.scrollIntoView({block: 'start'}), 0);
  // Ungültiges Feld in verstecktem Register: Register öffnen
  document.addEventListener('invalid', ev => { const p = ev.target.closest('[data-panel]'); if (p && p.hidden) show(p.dataset.panel.split(' ')[0], true); }, true);
});

// Dialoge: <button data-open="id"> öffnet, [data-close] oder Klick auf den Hintergrund schliesst
document.addEventListener('click', ev => {
  const o = ev.target.closest('[data-open]');
  if (o) { const d = document.getElementById(o.dataset.open); if (d && d.showModal) { ev.preventDefault(); d.showModal(); } return; }
  const c = ev.target.closest('[data-close]');
  if (c) { const d = c.closest('dialog'); if (d) d.close(); return; }
  if (ev.target.tagName === 'DIALOG' && ev.target.classList.contains('dlg')) ev.target.close();
});

// Dokument-Kacheln: Suche und fehlende Vorschau
document.addEventListener('input', ev => {
  const q = ev.target.closest('[data-docsearch]');
  if (!q) return;
  const box = document.getElementById(q.dataset.docsearch);
  const words = q.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
  let n = 0;
  box.querySelectorAll('.dt-group').forEach(g => {
    let hit = 0;
    g.querySelectorAll('.dtile').forEach(t => { const ok = words.every(w => t.dataset.s.includes(w)); t.hidden = !ok; if (ok) hit++; });
    g.hidden = hit === 0; n += hit;
  });
  const none = box.querySelector('.dt-none'); if (none) none.hidden = n > 0 || !words.length;
});
document.addEventListener('error', ev => {
  const img = ev.target;
  if (img.tagName === 'IMG' && img.classList.contains('thumb')) { img.remove(); }
}, true);

// Mitarbeitende: Suche und Inaktive ein-/ausblenden
document.addEventListener('DOMContentLoaded', () => {
  const box = document.getElementById('peopleCards');
  if (!box) return;
  const q = document.getElementById('peopleSearch'), sw = document.getElementById('showInactive');
  const cnt = document.getElementById('peopleCount'), empty = document.getElementById('peopleEmpty');
  const cards = [...box.querySelectorAll('.pcard')];
  try { if (sw && sessionStorage.getItem('peopleInactive') === '1') sw.checked = true; } catch (e) {}
  const run = () => {
    const t = (q ? q.value : '').trim().toLowerCase().split(/\s+/).filter(Boolean);
    const inact = sw ? sw.checked : false;
    let n = 0;
    cards.forEach(c => {
      const ok = (inact || c.dataset.active === '1') && t.every(w => c.dataset.s.includes(w));
      c.hidden = !ok; if (ok) n++;
    });
    if (cnt) cnt.textContent = t.length ? n + ' von ' + cards.length : '';
    if (empty) empty.hidden = n > 0;
  };
  if (q) q.addEventListener('input', run);
  if (sw) sw.addEventListener('change', () => { try { sessionStorage.setItem('peopleInactive', sw.checked ? '1' : '0'); } catch (e) {} run(); });
  run();
});


// PDF-Fenster: PDFs (und Bilder) im Popup statt in neuem Tab – mit Drucken, Herunterladen und Mail
(() => {
  const ADMIN = /[?&]a=(keypdf|pdf|spesenpdf|draftpdf|hourspdf|lapdf|pz_notice|contractpdf|certpdf|ahveasypdf|svapdf|yearpdf|doc|receipt)(&|$)/;
  const EMP = /h\.php\?.*[?&](pdf|report|spesen|la|doc|receipt)=/;
  const LANGABLE = /[?&]a=(keypdf|pdf|draftpdf|hourspdf|pz_notice)(&|$)/;
  const MAILABLE = /[?&]a=(keypdf|pdf|spesenpdf|draftpdf|hourspdf|lapdf|pz_notice|contractpdf|certpdf|ahveasypdf|svapdf|yearpdf|doc)(&|$)/;
  const isEmp = () => document.body.classList.contains('emp');
  let pm; const PDFMAIL = () => (pm === undefined ? (pm = jsonData('pdfmail-data')) : pm);
  const L = {
    de: {print: 'Drucken', dl: 'Herunterladen', mail: 'Per E-Mail', tab: 'In neuem Tab öffnen', close: 'Schliessen', to: 'Empfänger', note: 'Nachricht (optional)', send: 'Senden', cancel: 'Abbrechen', load: 'Wird geladen …'},
    en: {print: 'Print', dl: 'Download', mail: 'Email', tab: 'Open in new tab', close: 'Close', to: 'To', note: 'Message (optional)', send: 'Send', cancel: 'Cancel', load: 'Loading …'},
    fr: {print: 'Imprimer', dl: 'Télécharger', mail: 'Par e-mail', tab: 'Ouvrir dans un nouvel onglet', close: 'Fermer', to: 'Destinataire', note: 'Message (facultatif)', send: 'Envoyer', cancel: 'Annuler', load: 'Chargement …'},
    it: {print: 'Stampare', dl: 'Scaricare', mail: 'Per e-mail', tab: 'Aprire in una nuova scheda', close: 'Chiudere', to: 'Destinatario', note: 'Messaggio (facoltativo)', send: 'Inviare', cancel: 'Annullare', load: 'Caricamento …'},
    es: {print: 'Imprimir', dl: 'Descargar', mail: 'Por correo', tab: 'Abrir en una pestaña nueva', close: 'Cerrar', to: 'Destinatario', note: 'Mensaje (opcional)', send: 'Enviar', cancel: 'Cancelar', load: 'Cargando …'},
    pt: {print: 'Imprimir', dl: 'Transferir', mail: 'Email', tab: 'Abrir num novo separador', close: 'Fechar', to: 'Para', note: 'Mensagem (opcional)', send: 'Enviar', cancel: 'Cancelar', load: 'A carregar …'},
  };
  const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
  const ic = p => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
  const I = {
    print: ic('<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>'),
    dl: ic('<path d="M12 4v11M7 10l5 5 5-5M4 20h16"/>'),
    mail: ic('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>'),
    tab: ic('<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>'),
    x: ic('<path d="M6 6l12 12M18 6L6 18"/>'),
  };
  let dlg = null;
  const build = () => {
    const t = L[document.documentElement.lang] || L.de;
    dlg = document.createElement('dialog');
    dlg.className = 'pdfv';
    dlg.innerHTML = `<div class="pdfv-bar">
        <b class="pdfv-title"></b>
        <label class="pdfv-lang" hidden title="Sprache des Dokuments"><select data-pv-lang></select></label>
        <button type="button" class="btn sm" data-pv="print" title="${t.print}">${I.print}<span>${t.print}</span></button>
        <a class="btn sm" data-pv="dl" title="${t.dl}">${I.dl}<span>${t.dl}</span></a>
        <button type="button" class="btn sm" data-pv="mail" title="${t.mail}">${I.mail}<span>${t.mail}</span></button>
        <a class="btn sm ghost" data-pv="tab" target="_blank" rel="noopener" title="${t.tab}">${I.tab}</a>
        <button type="button" class="btn sm ghost" data-pv="close" title="${t.close}">${I.x}</button>
      </div>
      <form class="pdfv-mail" method="post" hidden>
        <input type="hidden" name="_csrf"><input type="hidden" name="a" value="pdf_mail"><input type="hidden" name="url"><input type="hidden" name="back"><input type="hidden" name="title">
        <div class="field"><label>${t.to}</label><input type="email" name="to" required list="pdfvList" autocomplete="email"><datalist id="pdfvList"></datalist></div>
        <div class="field grow"><label>${t.note}</label><input name="note" maxlength="500"></div>
        <button class="btn pri">${I.mail} ${t.send}</button><button type="button" class="btn ghost" data-pv="mailx">${t.cancel}</button>
      </form>
      <div class="pdfv-body"><div class="pdfv-load">${t.load}</div><iframe title="PDF"></iframe></div>`;
    document.body.appendChild(dlg);
    const fr = dlg.querySelector('iframe');
    fr.addEventListener('load', () => dlg.classList.add('ready'));
    dlg.addEventListener('click', ev => {
      const b = ev.target.closest('[data-pv]');
      if (ev.target === dlg) { dlg.close(); return; }
      if (!b) return;
      const k = b.dataset.pv;
      if (k === 'close') dlg.close();
      else if (k === 'print') { try { fr.contentWindow.focus(); fr.contentWindow.print(); } catch (e) { window.open(fr.src, '_blank'); } }
      else if (k === 'mail') { const f = dlg.querySelector('.pdfv-mail'); f.hidden = !f.hidden; if (!f.hidden) f.to.focus(); }
      else if (k === 'mailx') dlg.querySelector('.pdfv-mail').hidden = true;
    });
    dlg.addEventListener('close', () => { fr.src = 'about:blank'; dlg.classList.remove('ready'); });
    dlg.addEventListener('change', ev => {
      if (ev.target.matches('[data-pv-lang]')) setLang(ev.target.value);
      if (ev.target.name === 'to' && PDFMAIL()) {   // an eine Mitarbeiterin: Dokument in ihrer Sprache
        const l = PDFMAIL().elang[ev.target.value.trim().toLowerCase()];
        const sel = dlg.querySelector('[data-pv-lang]');
        if (l && sel && !dlg.querySelector('.pdfv-lang').hidden && sel.value !== l) { sel.value = l; setLang(l); }
      }
    });
  };
  let cur = null;
  const setLang = l => {
    if (!cur) return;
    cur.searchParams.set('lang', l);
    const dl = new URL(cur); dl.searchParams.set('dl', '1');
    dlg.classList.remove('ready');
    dlg.querySelector('iframe').src = cur.href;
    dlg.querySelector('[data-pv=dl]').href = dl.href;
    dlg.querySelector('[data-pv=tab]').href = cur.href;
    const f = dlg.querySelector('.pdfv-mail'); if (f) f.url.value = cur.search;
  };
  const open = (href, title) => {
    if (!dlg) build();
    const u = new URL(href, location.href);
    const P = PDFMAIL();
    const langBox = dlg.querySelector('.pdfv-lang');
    langBox.hidden = isEmp() || !P || !LANGABLE.test(u.search);
    if (!langBox.hidden) {
      const sel = langBox.querySelector('select');
      if (!sel.options.length) sel.innerHTML = Object.entries(P.langs).map(([k, n]) => `<option value="${k}">${esc(n)}</option>`).join('');
      if (!u.searchParams.get('lang')) u.searchParams.set('lang', P.lang);
      sel.value = u.searchParams.get('lang');
    }
    cur = u;
    const dl = new URL(u); dl.searchParams.set('dl', '1');
    dlg.classList.remove('ready');
    dlg.querySelector('.pdfv-title').textContent = title || '';
    dlg.querySelector('iframe').src = u.href;
    dlg.querySelector('[data-pv=dl]').href = dl.href;
    dlg.querySelector('[data-pv=tab]').href = u.href;
    const canMail = !isEmp() && PDFMAIL() && MAILABLE.test(u.search);
    dlg.querySelector('[data-pv=mail]').hidden = !canMail;
    const f = dlg.querySelector('.pdfv-mail');
    f.hidden = true;
    if (canMail) {
      const P = PDFMAIL(), csrf = document.querySelector('meta[name=csrf]');
      f._csrf.value = csrf ? csrf.content : '';
      f.url.value = u.search; f.title.value = title || '';
      f.back.value = (location.search || '?p=home') + location.hash;
      const e = u.searchParams.get('e');
      f.to.value = (e && P.emps[e]) || '';
      f.note.value = '';
      dlg.querySelector('#pdfvList').innerHTML = P.list.map(([m, n]) => `<option value="${esc(m)}">${esc(n)}</option>`).join('');
    }
    dlg.showModal();
  };
  document.addEventListener('click', ev => {
    if (ev.defaultPrevented || ev.button !== 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) return;
    const a = ev.target.closest('a[href]');
    if (!a || a.hasAttribute('data-noview') || a.hasAttribute('download') || (a.closest('.pdfv'))) return;
    const href = a.getAttribute('href');
    if (/[?&]dl=1/.test(href)) return;
    if (!(isEmp() ? EMP.test(a.href) : ADMIN.test(href))) return;
    ev.preventDefault();
    let title = a.getAttribute('title') || a.textContent.trim();
    const tr = a.closest('tr');
    if (tr && a.textContent.trim() === '') {   // Symbol-Link in einer Tabelle: Person/Monat aus der Zeile ergänzen
      const ctx = [...tr.querySelectorAll('td')].map(td => { const c = td.cloneNode(true); c.querySelectorAll('.avatar, .chip, button, form').forEach(x => x.remove()); return c.textContent.replace(/\s+/g, ' ').trim(); }).filter(t => t && !/^[\d'’.,:\s–-]+$/.test(t) && t.length < 40).slice(0, 2);
      if (ctx.length) title += ' · ' + ctx.join(' ');
    }
    if (a.classList.contains('entry') && a.querySelector('b')) title = a.querySelector('b').textContent.trim();
    if (a.classList.contains('dt-prev')) { const t = a.closest('.dtile')?.querySelector('.t'); if (t) title = t.textContent.trim(); }
    open(a.href, title.replace(/\s+/g, ' ').slice(0, 90));
  });
})();

// Mitarbeiterbereich: Art der Absenz (Ferien / Krank / Unfall)
document.addEventListener('DOMContentLoaded', () => {
  const f = document.getElementById('absform');
  if (!f) return;
  const doc = f.querySelector('.abs-doc');
  const upd = () => {
    const k = (f.querySelector('input[name=kind]:checked') || {}).value || 'ferien';
    if (doc) doc.hidden = k === 'ferien';
    f.querySelectorAll('input[type=date]').forEach(i => { i.min = k === 'ferien' ? i.dataset.minVac : i.dataset.minAbs; });
  };
  f.addEventListener('change', ev => { if (ev.target.name === 'kind') upd(); });
  // Bis-Datum folgt dem Von-Datum
  const a = f.vac_from, b = f.vac_to;
  if (a && b) a.addEventListener('change', () => { if (!b.value || b.value < a.value) b.value = a.value; });
  upd();
});

// Spesen ablehnen: Dialog mit Eintrag füllen
document.addEventListener('click', ev => {
  const b = ev.target.closest('[data-exprej]');
  if (!b) return;
  const d = document.getElementById('dlg-exprej');
  if (!d) return;
  const f = d.querySelector('form');
  f.elements['id'].value = b.dataset.exprej; f.elements['back'].value = b.dataset.back || (location.search + location.hash);
  d.querySelector('[data-exprej-info]').textContent = b.dataset.info || '';
  f.reason.value = '';
  d.showModal(); f.reason.focus();
});

// Schlüssel: weitere Zeile; Quittung nach dem Erfassen direkt öffnen
document.addEventListener('click', ev => {
  const b = ev.target.closest('[data-keyrow-add]');
  if (!b) return;
  const box = b.closest('form').querySelector('[data-keyrows]');
  const row = box.querySelector('.key-row').cloneNode(true);
  row.querySelectorAll('input').forEach(i => { i.value = i.type === 'number' ? '1' : ''; i.required = false; });
  box.appendChild(row); row.querySelector('input').focus();
});
document.addEventListener('DOMContentLoaded', () => {
  const a = document.querySelector('a[data-autoopen]');
  if (!a) return;
  setTimeout(() => a.click(), 250);
  try { const u = new URL(location.href); u.searchParams.delete('kq'); u.searchParams.delete('kd'); history.replaceState(null, '', u.pathname + u.search + u.hash); } catch (e) {}
});

// Sprachauswahl im Mitarbeiterbereich (Auswahlmenü): Register behalten
document.addEventListener('change', ev => {
  const s = ev.target.closest('select[data-lang-nav]');
  if (!s) return;
  const on = document.querySelector('[data-tabs] [data-tab].on');
  location.href = s.value + (on ? '#t-' + on.dataset.tab : '');
});

// Zeiterfassung: Sobald «Von» gesetzt ist, springt «Bis» auf dieselbe Zeit (früher geht nicht)
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('input[type=time][name=time_from]').forEach(from => {
    const to = from.form && from.form.querySelector('input[type=time][name=time_to]');
    if (!to) return;
    if (from.value) to.min = from.value;
    from.addEventListener('change', () => {
      to.min = from.value || '';
      if (from.value) to.value = from.value;
    });
  });
});

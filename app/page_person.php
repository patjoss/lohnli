<?php
$id = (int)($_GET['id'] ?? 0);
$e = $id ? employee($id) : null;
if ($id && !$e) redirect('?p=people');
$vals = $e ?: array_map(fn($d) => $d[0], employee_def());
$groups = [];
foreach (employee_def() as $k => $def) $groups[$def[2]][$k] = $def;
page_head($e ? emp_first($e) : 'Neue Person', 'people');
?>
<?php
$lay = employee_layout();
$cy = (int)date('Y');
if ($e) {
    $yt = year_totals($cy, $e['id']);
    $last = db()->prepare('SELECT * FROM payslips WHERE employee_id=? ORDER BY year DESC, month DESC LIMIT 1'); $last->execute([$e['id']]); $last = $last->fetch() ?: null;
    $ab = db()->prepare("SELECT kind, COUNT(*) n FROM absences WHERE employee_id=? AND date BETWEEN ? AND ? GROUP BY kind"); $ab->execute([$e['id'], "$cy-01-01", "$cy-12-31"]);
    $abs = array_column($ab->fetchAll(), 'n', 'kind');
    $years = $e['emp_entry'] ? (new DateTime($e['emp_entry']))->diff(new DateTime())->y : 0;
}
$ptabs = $e ? ['stamm' => ['Stammdaten', 'users'], 'lohn' => ['Lohn & Zeiten', 'coins'], 'vertrag' => ['Arbeitsvertrag', 'edit'], 'docs' => ['Dokumente', 'folder'], 'qr' => ['QR-Code', 'qr'], 'hist' => ['Änderungen', 'clock'], 'status' => ['Status', 'shield']]
            : ['stamm' => ['Stammdaten', 'users'], 'lohn' => ['Lohn & Zeiten', 'coins']];
?>
<div class="page-head person-head">
  <div class="grow">
    <?php if ($e): ?><div class="person"><?= avatar($e, 56) ?><div><h1><?= h($e['emp_name']) ?></h1>
      <div class="chips-row">
        <?= $e['active'] ? '<span class="chip ok">aktiv</span>' : '<span class="chip">inaktiv</span>' ?>
        <?php if ($e['emp_exit']): ?><span class="chip warn">Austritt <?= fmt_date($e['emp_exit']) ?></span><?php endif; ?>
        <span class="chip"><?= h($e['emp_job'] ?: 'Mitarbeiterin') ?></span>
        <span class="chip">seit <?= fmt_date($e['emp_entry']) ?: '–' ?><?= $years ? ' · ' . $years . ' J.' : '' ?></span>
        <span class="chip">CHF <?= chf((float)$e['rate_hour']) ?>/Std.</span>
        <span class="chip"><?= h(LANGS[$e['emp_lang']] ?? $e['emp_lang']) ?></span>
      </div></div></div>
    <?php else: ?><h1>Neue Person</h1><p class="sub">Danach erhält sie einen eigenen QR-Code für die Stundenerfassung.</p><?php endif; ?>
  </div>
  <?php if ($e): ?><div class="btn-row" style="margin:0">
    <a class="btn" href="<?= h(emp_url($e)) ?>" target="_blank"><?= icon('link') ?> Erfassungsseite</a>
    <button type="button" class="btn" data-open="dlg-linkmail" title="Link zur Erfassungsseite per E-Mail senden"><?= icon('mail') ?> Link senden</button>
    <a class="btn pri" href="?p=month&e=<?= $e['id'] ?>"><?= icon('calendar') ?> Monat</a>
  </div><?php endif; ?>
</div>

<?php if ($e): ?>
    <dialog class="dlg" id="dlg-linkmail">
      <form method="post" class="dlg-body"><?= hidden(['a' => 'emp_link_mail', 'id' => $e['id']]) ?>
        <div class="dlg-head"><h2><?= icon('mail') ?> Erfassungsseite per E-Mail</h2><button type="button" class="icon-btn" data-close aria-label="Schliessen"><?= icon('x', 20) ?></button></div>
        <p class="small mut">Die Mail enthält den persönlichen Link (ohne Passwort) und den Tipp, die Seite auf den Home-Bildschirm zu legen.</p>
        <div class="field"><label>Empfänger</label><input type="email" name="to" required value="<?= h($e['emp_email']) ?>" placeholder="name@example.com"></div>
        <div class="field"><label>Sprache</label><select name="lang"><?php foreach (LANGS as $l => $n): ?><option value="<?= $l ?>" <?= $l === lang_ok($_GET['lang'] ?? $e['emp_lang']) ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select></div>
        <div class="btn-row"><button type="button" class="btn ghost" data-close>Abbrechen</button><button class="btn pri"><?= icon('mail') ?> Senden</button></div>
      </form>
    </dialog>
<div class="kpis person-kpis">
  <div class="kpi"><span class="k-ic"><?= icon('clock') ?></span><div><b><?= hrs($yt['hours']) ?></b><span>Stunden <?= $cy ?></span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('coins') ?></span><div><b><?= chf($yt['gross']) ?></b><span>Bruttolohn <?= $cy ?></span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('doc') ?></span><div><b><?= $last ? mb_substr(MONTHS_DE[(int)$last['month']], 0, 3) . '. ' . $last['year'] : '–' ?></b><span>Letzte Abrechnung<?= $last ? ' · CHF ' . chf((float)$last['payout']) : '' ?></span></div></div>
  <div class="kpi"><span class="k-ic"><?= icon('calendar') ?></span><div><b><?= (int)($abs['ferien'] ?? 0) ?> / <?= (int)($abs['krank'] ?? 0) + (int)($abs['unfall'] ?? 0) ?></b><span>Ferien- / Krankheitstage <?= $cy ?></span></div></div>
</div>
<?php endif; ?>

<nav class="ptabs" data-tabs>
  <?php foreach ($ptabs as $k => [$l, $ic]): ?><button type="button" data-tab="<?= $k ?>"><?= icon($ic, 17) ?><span><?= h($l) ?></span></button><?php endforeach; ?>
</nav>

<?php if (!$e): ?>
<form method="post" class="settings-form person-form" id="empform"><?= hidden(['a' => 'emp_save', 'id' => 0]) ?>
  <div data-panel="stamm"><?= render_sections(array_slice($lay, 0, 3), employee_def(), fn($k) => $vals[$k] ?? employee_def()[$k][0], 'emp') ?></div>
  <div data-panel="lohn"><?= render_sections(array_slice($lay, 3), employee_def(), fn($k) => $vals[$k] ?? employee_def()[$k][0], 'emp') ?></div>
  <div class="savebar" data-panel="stamm lohn"><a class="btn ghost" href="?p=people">Abbrechen</a><button class="btn pri"><?= icon('check') ?> Person anlegen</button></div>
</form>
<?php else: $purl = '?p=person&id=' . $e['id']; ?>
<div data-panel="stamm"><?= pz_editor('stamm', (int)$e['id'], $purl, 'stammdaten') ?></div>
<?php $nAll = admin_recipients(); $nSel = array_map('intval', array_filter(explode(',', (string)$e['notify_admins']))); $nSel = array_intersect($nSel, array_keys($nAll)) ?: array_keys($nAll); ?>
<div class="card" id="mails" data-panel="stamm">
  <div class="card-head"><h2><?= icon('mail') ?> Mails an Admins</h2></div>
  <p class="small mut">Wer eine Mail erhält, wenn <?= h(emp_first($e)) ?> Stunden, Spesen oder Absenzen erfasst.<?= setting('notify_on_entry') !== '1' ? ' Mails zu Stunden sind in den Einstellungen (Erinnerungen) ausgeschaltet – Spesen und Absenzen werden immer gemeldet.' : '' ?></p>
  <?php if (!$nAll): ?><p class="small">Noch kein Admin mit Mailadresse.</p><?php else: ?>
  <form method="post"><?= hidden(['a' => 'emp_notify', 'id' => $e['id']]) ?>
    <?php foreach ($nAll as $uid => [$em, $fn]): ?>
    <div class="field"><label class="switch"><input type="checkbox" name="admins[]" value="<?= $uid ?>" <?= in_array($uid, $nSel, true) ? 'checked' : '' ?>><span class="track"></span><span><?= h($fn) ?> <span class="mut small"><?= h($em) ?></span></span></label></div>
    <?php endforeach; ?>
    <button class="btn pri"><?= icon('check') ?> Speichern</button>
  </form>
  <?php endif; ?>
</div>
<div data-panel="lohn"><?= pz_editor('lohn', (int)$e['id'], $purl, 'lohn') ?></div>
<?php endif; ?>

<div class="person-panels">
<?php if ($e): $lang = lang_ok($_GET['lang'] ?? $e['emp_lang']); ?>
  <div class="card" id="qrsec" data-panel="qr">
    <div class="card-head"><h2>QR-Code &amp; Erfassungslink</h2></div>
    <p class="small mut">Mit dem QR-Code öffnet <?= h(emp_first($e)) ?> ihre Erfassungsseite ohne Passwort. Die Sprache der Karte und der Seite kannst du hier wählen.</p>
    <div class="tabs">
      <?php foreach (LANGS as $l => $n): ?><a href="?p=person&id=<?= $e['id'] ?>&lang=<?= $l ?>#qrsec" class="<?= $lang === $l ? 'on' : '' ?>"><?= h($n) ?></a><?php endforeach; ?>
    </div>
    <?php $T = tr($lang); ?>
    <div class="qr-card" style="--c:<?= h($e['color']) ?>;width:100%;max-width:320px">
      <?= avatar($e, 44) ?>
      <h2><?= h($T['qr_title']) ?></h2>
      <div class="mut"><?= h(emp_first($e)) ?> · <?= h(setting('employer_name')) ?></div>
      <div id="qr" data-qr="<?= h(emp_url($e, $lang)) ?>" data-size="200"></div>
      <p class="small"><?= h($T['qr_scan']) ?></p>
    </div>
    <div class="btn-row" style="margin-top:16px;justify-content:center">
      <a class="btn pri" href="?p=poster&id=<?= $e['id'] ?>&lang=<?= $lang ?>" target="_blank"><?= icon('print') ?> A4-Aushang</a>
      <a class="btn" href="?p=qrcard&id=<?= $e['id'] ?>&lang=<?= $lang ?>" target="_blank"><?= icon('qr') ?> Karte</a>
      <a class="btn" href="<?= h(emp_url($e, $lang)) ?>" target="_blank"><?= icon('link') ?> Seite öffnen</a>
      <button type="button" class="btn" data-open="dlg-linkmail"><?= icon('mail') ?> Per E-Mail senden</button>
    </div>
    <p class="small" style="margin-top:14px"><code><?= h(emp_url($e, $lang)) ?></code></p>
    <?php $tu = $e['token_until']; $expired = $tu !== '' && $tu < date('Y-m-d'); ?>
    <form method="post" class="link-until"><?= hidden(['a' => 'emp_link_until', 'id' => $e['id']]) ?>
      <div class="field"><label>Link gültig bis <?= $expired ? '<span class="chip err">abgelaufen</span>' : ($tu !== '' ? '<span class="chip warn">bis ' . fmt_date($tu) . '</span>' : '<span class="chip">unbegrenzt</span>') ?></label>
        <div class="row"><div style="flex:0 1 240px"><input type="date" name="until" value="<?= h($tu) ?>" min="<?= date('Y-m-d') ?>"></div><div style="flex:0 0 auto"><button class="btn"><?= icon('check') ?> Speichern</button></div></div>
        <div class="hint">Leer = unbegrenzt. Danach zeigt der Link eine Fehlerseite; mit einem späteren Datum funktioniert derselbe Link wieder.</div></div>
    </form>
    <form method="post" data-confirm="Neuen Link erzeugen? Der bisherige QR-Code funktioniert danach nicht mehr."><?= hidden(['a' => 'emp_token', 'id' => $e['id']]) ?><button class="btn sm danger"><?= icon('key', 16) ?> Neuen Link erzeugen (bei Verlust)</button></form>
  </div>
  <div class="card" id="farbe" data-panel="qr">
    <div class="card-head"><h2>Farbe</h2><span class="small mut">für Karten, QR-Code, Erfassungsseite und Mails</span></div>
    <form method="post" class="row" style="align-items:center"><?= hidden(['a' => 'emp_color', 'id' => $e['id']]) ?>
      <div class="days" style="flex:1"><?php foreach (EMP_COLORS as $c): ?><label class="day"><input type="radio" name="color" value="<?= $c ?>" <?= $e['color'] === $c ? 'checked' : '' ?>><span class="swatch" style="--sw:<?= $c ?>"></span></label><?php endforeach; ?></div>
      <button class="btn"><?= icon('check') ?> Farbe speichern</button>
    </form>
  </div>
  <script src="assets/qrcode.min.js?v=1"></script>
  

  <?php $pd = db()->prepare('SELECT * FROM documents WHERE employee_id=? ORDER BY COALESCE(doc_date, created_at) DESC'); $pd->execute([$e['id']]); $pd = $pd->fetchAll();
        $contracts = array_values(array_filter($pd, fn($d) => $d['category'] === 'vertrag')); $cdefs = employee_def(); ?>
  <div class="card" id="vertrag" data-panel="vertrag">
    <div class="card-head"><h2>Arbeitsvertrag</h2><?= $contracts ? '<span class="chip ok">' . icon('check', 14) . ' unterschrieben abgelegt</span>' : '' ?></div>
    <p class="small mut">Der Vertrag wird aus den Angaben unter «Stammdaten» und «Lohn &amp; Zeiten» erstellt (Adresse, Eintritt, Lohn, Abzüge, Ferien, Spesen). Hier ergänzt du die Vertragspunkte.</p>
    <form method="post"><?= hidden(['a' => 'contract_save', 'id' => $e['id']]) ?>
      <div class="g12">
        <div class="span-6"><?= def_field('ct_hours', $cdefs['ct_hours'], (string)$e['ct_hours'], 'ct') ?></div>
        <div class="span-6"><?= def_field('ct_trial', $cdefs['ct_trial'], (string)$e['ct_trial'], 'ct') ?></div>
        <div class="span-12"><?= def_field('ct_days', $cdefs['ct_days'], (string)$e['ct_days'], 'ct') ?></div>
        <div class="span-12"><?= def_field('ct_tasks', $cdefs['ct_tasks'], (string)$e['ct_tasks'], 'ct') ?></div>
        <div class="span-6"><?= def_field('ct_keys', $cdefs['ct_keys'], (string)$e['ct_keys'], 'ct') ?></div>
        <div class="span-12"><?= def_field('ct_extra', $cdefs['ct_extra'], (string)$e['ct_extra'], 'ct') ?></div>
      </div>
      <div class="btn-row">
        <button class="btn"><?= icon('check') ?> Speichern</button>
        <button class="btn pri" name="open" value="1" formtarget="_blank"><?= icon('doc') ?> Speichern &amp; Vertrag erstellen</button>
        <a class="btn ghost" href="?a=contractpdf&e=<?= $e['id'] ?>" target="_blank"><?= icon('print') ?> PDF</a>
      </div>
    </form>
    <h3 style="margin:18px 0 8px;font-size:15px">Unterschriebenen Vertrag ablegen</h3>
    <?php if ($contracts): ?><table>
      <?php foreach ($contracts as $d): ?><tr><td><a href="?a=doc&id=<?= $d['id'] ?>" target="_blank"><?= icon('file', 16) ?> <?= h($d['title']) ?></a><div class="small mut">abgelegt am <?= fmt_date(substr($d['created_at'], 0, 10)) ?></div></td></tr><?php endforeach; ?>
    </table><?php endif; ?>
    <div class="btn-row" style="margin-top:12px"><button type="button" class="btn<?= $contracts ? '' : ' pri' ?>" data-open="dlg-vupload"><?= icon('upload') ?> <?= $contracts ? 'Weitere Version ablegen' : 'Unterschriebenen Vertrag hochladen' ?></button></div>
    <?= doc_upload_dialog('dlg-vupload', [$e], ['employee_id' => (string)$e['id'], 'category' => 'vertrag', 'visible_emp' => 1, 'title' => 'Arbeitsvertrag ' . $e['emp_name'] . ' (unterschrieben)', 'back' => '?p=person&id=' . $e['id'] . '#vertrag', 'heading' => 'Unterschriebenen Vertrag hochladen']) ?>
  </div>

  <?php require_once __DIR__ . '/keys.php'; $keys = keys_for((int)$e['id']);
    $held = array_values(array_filter($keys, fn($k) => !$k['returned_at']));
    $kBack = array_values(array_filter($keys, fn($k) => (bool)$k['returned_at']));
    $systems = array_values(array_unique(array_filter(array_column(db()->query('SELECT DISTINCT system FROM emp_keys')->fetchAll(), 'system'))));
    $kurl = fn($k, $d) => '?a=keypdf&e=' . $e['id'] . '&k=' . $k . '&date=' . $d;
    $kq = in_array($_GET['kq'] ?? '', ['issue', 'return'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['kd'] ?? '') ? [$_GET['kq'], $_GET['kd']] : null; ?>
  <div class="card" id="keys" data-panel="vertrag">
    <div class="card-head"><h2>Schlüssel</h2>
      <?= $held ? '<span class="chip info">' . array_sum(array_column($held, 'qty')) . ' im Besitz</span>' : ($keys ? '<span class="chip ok">' . icon('check', 14) . ' alle zurück</span>' : '') ?>
      <div class="btn-row" style="margin:0 0 0 auto">
        <?php if ($held): ?><button type="button" class="btn sm" data-open="dlg-keyret"><?= icon('left', 16) ?> Rückgabe erfassen</button><?php endif; ?>
        <button type="button" class="btn sm pri" data-open="dlg-keyadd"><?= icon('plus', 16) ?> Schlüssel abgeben</button>
      </div>
    </div>
    <?php if ($kq): ?><div class="notice info"><?= icon('key') ?><div>Schlüssel-<?= $kq[0] === 'return' ? 'Rückgabe' : 'Abgabe' ?> vom <?= fmt_date($kq[1]) ?> erfasst. <a href="<?= h($kurl($kq[0], $kq[1])) ?>" target="_blank" data-autoopen title="Schlüsselquittung <?= $kq[0] === 'return' ? 'Rückgabe' : 'Abgabe' ?> <?= fmt_date($kq[1]) ?>"><b>Quittung öffnen</b></a> – zum Drucken, Herunterladen oder Mailen.</div></div><?php endif; ?>
    <?php if (!$keys): ?><div class="empty small"><?= icon('key', 26) ?><p>Noch keine Schlüssel erfasst. Mit «Schlüssel abgeben» erfasst du Schlüssel-Nr., Schliessanlage und Abgabedatum und erstellst die Quittung.</p></div><?php endif; ?>
    <?php if ($held): ?>
    <div class="table-wrap"><table class="wide">
      <tr><th>Schlüssel-Nr.</th><th>Schliessanlage</th><th>Bezeichnung</th><th class="r">Anzahl</th><th>Abgegeben</th><th></th></tr>
      <?php foreach ($held as $k): ?><tr>
        <td><b><?= h($k['key_no']) ?></b></td><td><?= h($k['system']) ?></td><td><?= h($k['label']) ?><?= $k['note'] ? '<div class="small mut">' . h($k['note']) . '</div>' : '' ?></td><td class="r"><?= (int)$k['qty'] ?></td>
        <td class="nowrap"><?= fmt_date($k['issued_at']) ?></td>
        <td class="r nowrap"><a class="btn sm ghost" href="<?= h($kurl('issue', $k['issued_at'])) ?>" target="_blank" title="Schlüsselquittung Abgabe <?= fmt_date($k['issued_at']) ?>"><?= icon('doc', 16) ?></a>
          <form class="inline" method="post" data-confirm="Schlüssel-Eintrag <?= h($k['key_no']) ?> löschen? (nur bei Fehleingabe – für eine Rückgabe «Rückgabe erfassen» verwenden)"><?= hidden(['a' => 'key_del', 'e' => $e['id'], 'kid' => $k['id']]) ?><button class="btn sm ghost danger" title="Löschen (Fehleingabe)"><?= icon('trash', 16) ?></button></form></td>
      </tr><?php endforeach; ?>
    </table></div>
    <?php endif; ?>
    <?php if ($kBack): ?>
    <details class="yr" <?= $held ? '' : 'open' ?>><summary><span class="yr-t" style="font-size:14px">Zurückgegeben</span><span class="yr-m"><?= count($kBack) ?> ×</span></summary>
      <div class="table-wrap"><table class="wide">
        <tr><th>Schlüssel-Nr.</th><th>Schliessanlage</th><th>Bezeichnung</th><th class="r">Anzahl</th><th>Abgegeben</th><th>Zurück</th><th></th></tr>
        <?php foreach ($kBack as $k): ?><tr>
          <td><?= h($k['key_no']) ?></td><td><?= h($k['system']) ?></td><td><?= h($k['label']) ?></td><td class="r"><?= (int)$k['qty'] ?></td>
          <td class="nowrap"><?= fmt_date($k['issued_at']) ?></td><td class="nowrap"><?= fmt_date($k['returned_at']) ?></td>
          <td class="r nowrap"><a class="btn sm ghost" href="<?= h($kurl('return', $k['returned_at'])) ?>" target="_blank" title="Schlüsselquittung Rückgabe <?= fmt_date($k['returned_at']) ?>"><?= icon('doc', 16) ?></a></td>
        </tr><?php endforeach; ?>
      </table></div>
    </details>
    <?php endif; ?>
  </div>
  <dialog class="dlg" id="dlg-keyadd">
    <form method="post" class="dlg-body"><?= hidden(['a' => 'key_add', 'e' => $e['id']]) ?>
      <div class="dlg-head"><h2><?= icon('key') ?> Schlüssel abgeben</h2><button type="button" class="icon-btn" data-close aria-label="Schliessen"><?= icon('x', 20) ?></button></div>
      <div class="field" style="max-width:220px"><label>Abgabedatum</label><input type="date" name="issued_at" required value="<?= date('Y-m-d') ?>"></div>
      <div class="key-rows" data-keyrows>
        <div class="key-row">
          <div class="field"><label>Schlüssel-Nr.</label><input name="key_no[]" required placeholder="z. B. 12-345"></div>
          <div class="field"><label>Schliessanlage</label><input name="system[]" list="keySystems" placeholder="z. B. KABA star"></div>
          <div class="field"><label>Bezeichnung</label><input name="label[]" placeholder="z. B. Haustür / Wohnung"></div>
          <div class="field qty"><label>Anzahl</label><input type="number" name="qty[]" min="1" value="1"></div>
        </div>
      </div>
      <datalist id="keySystems"><?php foreach ($systems as $sy): ?><option value="<?= h($sy) ?>"><?php endforeach; ?></datalist>
      <button type="button" class="link-btn small" data-keyrow-add><?= icon('plus', 14) ?> weiterer Schlüssel</button>
      <div class="field" style="margin-top:12px"><label>Bemerkung (optional)</label><input name="note" maxlength="200"></div>
      <label class="switch"><input type="checkbox" name="file" value="1" checked><span class="track"></span><span>Quittung unter Dokumente ablegen (für <?= h(emp_first($e)) ?> sichtbar)</span></label>
      <div class="btn-row"><button type="button" class="btn ghost" data-close>Abbrechen</button><button class="btn pri"><?= icon('check') ?> Erfassen &amp; Quittung erstellen</button></div>
    </form>
  </dialog>
  <?php if ($held): ?>
  <dialog class="dlg" id="dlg-keyret">
    <form method="post" class="dlg-body"><?= hidden(['a' => 'key_return', 'e' => $e['id']]) ?>
      <div class="dlg-head"><h2><?= icon('key') ?> Rückgabe erfassen</h2><button type="button" class="icon-btn" data-close aria-label="Schliessen"><?= icon('x', 20) ?></button></div>
      <div class="field" style="max-width:220px"><label>Rückgabedatum</label><input type="date" name="returned_at" required value="<?= date('Y-m-d') ?>"></div>
      <label style="font-weight:600;font-size:14px">Zurückgegebene Schlüssel</label>
      <div class="key-check">
        <?php foreach ($held as $k): ?><label><input type="checkbox" name="ids[]" value="<?= $k['id'] ?>" checked> <b><?= h($k['key_no']) ?></b> <span class="mut"><?= h(trim($k['system'] . ' · ' . $k['label'], ' ·')) ?><?= (int)$k['qty'] > 1 ? ' · ' . (int)$k['qty'] . ' Stk.' : '' ?> · seit <?= fmt_date($k['issued_at']) ?></span></label><?php endforeach; ?>
      </div>
      <label class="switch"><input type="checkbox" name="file" value="1" checked><span class="track"></span><span>Quittung unter Dokumente ablegen (für <?= h(emp_first($e)) ?> sichtbar)</span></label>
      <div class="btn-row"><button type="button" class="btn ghost" data-close>Abbrechen</button><button class="btn pri"><?= icon('check') ?> Rückgabe erfassen &amp; Quittung erstellen</button></div>
    </form>
  </dialog>
  <?php endif; ?>

  <div class="card" id="dokumente" data-panel="docs">
    <div class="card-head"><h2>Dokumente</h2><a class="btn sm" href="?p=docs&fe=<?= $e['id'] ?>"><?= icon('folder', 16) ?> In «Dokumente» öffnen</a></div>
    <?= doc_tiles($pd, [$e['id'] => $e], '?p=person&id=' . $e['id'] . '#dokumente', false, 'dlg-pupload') ?>
    <?= doc_upload_dialog('dlg-pupload', [$e], ['employee_id' => (string)$e['id'], 'category' => 'sonstiges', 'back' => '?p=person&id=' . $e['id'] . '#dokumente']) ?>
  </div>

  <?php if ($e['emp_exit']):
    $xy = (int)substr($e['emp_exit'], 0, 4); $xm = (int)substr($e['emp_exit'], 5, 2);
    $tog = fn($k) => setting("_exit_{$e['id']}_$k") !== '';
    $exitItems = [
        ['final', 'Schlussabrechnung ' . MONTHS_DE[$xm] . " $xy erstellt", payslip_for($e['id'], $xy, $xm) !== null, false, "?p=month&e={$e['id']}&y=$xy&m=$xm"],
        ['la', "Lohnausweis $xy übergeben (bei Austritt sofort, nicht erst im Januar)", setting("_la_sent_{$e['id']}_$xy") !== '' || $tog('la'), setting("_la_sent_{$e['id']}_$xy") === '', "?a=lapdf&e={$e['id']}&y=$xy"],
        ['sva', 'Austritt der SVA melden (AHVeasy → Mitarbeitende → Austritt)', $tog('sva'), true, "?p=year&y=$xy#ahveasy"],
        ['cert', 'Arbeitsbestätigung übergeben', $tog('cert'), true, "?a=certpdf&e={$e['id']}"],
    ];
    if ($e['ct_keys'] === 'ja') $exitItems[] = ['keys', 'Wohnungsschlüssel zurückerhalten', $tog('keys'), true, ''];
    $exitItems[] = ['link', 'Erfassungslink deaktiviert (Person deaktivieren)', !$e['active'], false, '']; ?>
  <div class="card" id="austritt" data-panel="status">
    <div class="card-head"><h2>Austritt per <?= fmt_date($e['emp_exit']) ?></h2></div>
    <div class="checklist">
    <?php foreach ($exitItems as [$k, $title, $done, $manual, $link]): ?>
      <div class="ck <?= $done ? 'done' : '' ?>">
        <?php if ($manual): ?><form method="post" class="inline"><?= hidden(['a' => 'exit_toggle', 'id' => $e['id'], 'key' => $k]) ?><button class="ck-box"><?= $done ? icon('check', 16) : '' ?></button></form>
        <?php else: ?><span class="ck-box auto"><?= $done ? icon('check', 16) : '' ?></span><?php endif; ?>
        <div style="flex:1"><b><?= h($title) ?></b></div>
        <?php if ($link): ?><a class="btn sm ghost" href="<?= h($link) ?>" <?= str_contains($link, 'pdf') ? 'target="_blank"' : '' ?>><?= icon('right', 16) ?></a><?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card" id="status" data-panel="status">
    <div class="card-head"><h2>Status</h2></div>
    <p class="btn-row" style="margin-top:0"><a class="btn sm" href="?a=certpdf&e=<?= $e['id'] ?>" target="_blank"><?= icon('doc', 16) ?> Arbeitsbestätigung (PDF)</a></p>
    <form method="post"><?= hidden(['a' => 'emp_active', 'id' => $e['id'], 'active' => $e['active'] ? 0 : 1]) ?>
      <?php if ($e['active']): ?><p class="small mut">Bei Austritt deaktivieren: Die Person verschwindet aus der Übersicht, ihr Link funktioniert nicht mehr, die Abrechnungen bleiben erhalten.</p><button class="btn danger"><?= icon('alert') ?> Deaktivieren</button>
      <?php else: ?><button class="btn"><?= icon('check') ?> Wieder aktivieren</button><?php endif; ?>
    </form>
  </div>
<?php else: ?>

<?php endif; ?>
</div>
<?php if ($e): ?>
<div class="card" id="wiederkehrend" data-panel="lohn">
  <div class="card-head"><h2>Wiederkehrende Zulagen, Abzüge und Spesen</h2></div>
  <?= recurring_card((int)$e['id'], '?p=person&id=' . $e['id'] . '#wiederkehrend') ?>
</div>
<div class="card" id="mutationen" data-panel="hist">
  <div class="card-head"><h2>Alle Änderungen ab Datum</h2></div>
  <?= mutation_list($e, '?p=person&id=' . $e['id'] . '#mutationen') ?>
</div>
<?php endif; ?>
<?php page_foot();

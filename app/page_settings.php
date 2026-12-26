<?php
$groups = [];
foreach (settings_def() as $k => $def) $groups[$def[2]][$k] = $def;
$tabs = array_merge(['admins' => 'Admins'], array_combine(array_keys($groups), array_keys($groups)), ['system' => 'System']);
$ACCOUNT = !empty($ACCOUNT);
$tab = $ACCOUNT ? 'konto' : ($_GET['tab'] ?? 'Arbeitgeber');
if (!$ACCOUNT && !isset($tabs[$tab])) $tab = 'Arbeitgeber';
page_head($ACCOUNT ? 'Mein Konto' : 'Einstellungen', $ACCOUNT ? 'account' : 'settings');
?>
<?php if ($ACCOUNT): ?>
<div class="page-head"><div class="grow"><h1>Mein Konto</h1><p class="sub">Name, E-Mail, Passwort, Passkeys und Anmeldedienst</p></div></div>
<?php else: ?>
<div class="page-head"><div class="grow"><h1>Einstellungen</h1><p class="sub">Arbeitgeber, Versicherungen, Mail und Zugänge</p></div></div>
<div class="tabs pills">
  <?php foreach ($tabs as $k => $l): ?><a href="?p=settings&tab=<?= urlencode($k) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= h($l) ?></a><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($tab === 'Arbeitgeber') echo '<div>' . pz_editor('firma', null, '?p=settings&tab=Arbeitgeber', 'firma') . '</div>'; ?>
<?php if ($tab === 'Sozialversicherungen'): echo '<div>' . pz_editor('sv', null, '?p=settings&tab=Sozialversicherungen', 'saetze') . '</div>';
  $cy = (int)($_GET['ry'] ?? date('Y')); $ref = sv_reference($cy); $chk = sv_checks($cy); $nWarn = count(array_filter($chk, fn($c) => $c[0] === 'warn')); ?>
<div class="card" id="richtwerte">
  <div class="card-head"><h2>Richtwerte <?= $cy ?> und Prüfung</h2>
    <div class="mnav" style="margin-left:auto"><a href="?p=settings&tab=Sozialversicherungen&ry=<?= $cy - 1 ?>#richtwerte"><?= icon('left') ?></a><b><?= $cy ?></b><a href="?p=settings&tab=Sozialversicherungen&ry=<?= $cy + 1 ?>#richtwerte"><?= icon('right') ?></a></div>
    <?= $nWarn ? '<span class="chip warn">' . $nWarn . ' prüfen</span>' : '<span class="chip ok">' . icon('check', 14) . ' alles im Rahmen</span>' ?></div>
  <div class="ref-grid">
    <div><span>AHV/IV/EO</span><b><?= number_format($ref['ahv'], 2) ?> % + <?= number_format($ref['ahv'], 2) ?> %</b></div>
    <div><span>ALV (bis CHF <?= chf($ref['alv_max']) ?>)</span><b><?= number_format($ref['alv'], 2) ?> % + <?= number_format($ref['alv'], 2) ?> %</b></div>
    <div><span>Steuer vereinfachtes Verfahren</span><b><?= number_format($ref['tax_va'], 2) ?> %</b></div>
    <div><span>Vereinfachtes Verfahren: Einzellohn / Lohnsumme</span><b>CHF <?= chf($ref['va_single']) ?> / <?= chf($ref['va_total']) ?></b></div>
    <div><span>BVG-Eintrittsschwelle</span><b>CHF <?= chf($ref['bvg']) ?></b></div>
    <div><span>Rentner-Freibetrag / Jugendliche bis 25</span><b>CHF <?= chf($ref['rentner']) ?> / <?= chf($ref['youth']) ?></b></div>
    <div><span>Mindestlohn NAV (ungelernt / Erfahrung / EFZ)</span><b>CHF <?= number_format($ref['min']['ungelernt'], 2) ?> / <?= number_format($ref['min']['erfahren'], 2) ?> / <?= number_format($ref['min']['efz'], 2) ?></b></div>
    <div><span>Feiertage ZH / NBU ab</span><b><?= number_format($ref['hol_zh'], 2) ?> % / <?= $ref['nbu_hours'] ?> Std./Woche</b></div>
  </div>
  <div class="checklist" style="margin-top:12px">
    <?php foreach ($chk as [$st, $t, $d]): ?>
      <div class="ck <?= $st === 'ok' ? 'done' : '' ?>"><span class="ck-box auto" style="<?= $st === 'warn' ? 'border-color:var(--warn);color:var(--warn)' : ($st === 'info' ? 'border-color:var(--info);color:var(--info)' : '') ?>"><?= $st === 'ok' ? icon('check', 16) : icon($st === 'warn' ? 'alert' : 'eye', 14) ?></span>
        <div style="flex:1"><b style="text-decoration:none"><?= h($t) ?></b><div class="small mut"><?= h($d) ?></div></div></div>
    <?php endforeach; ?>
  </div>
  <p class="small mut" style="margin-top:10px">Richtwerte Stand <?= h($ref['stand']) ?> (Bund, SVA Zürich, NAV Hauswirtschaft). Familienausgleichskasse, Verwaltungskosten und UVG-Prämie sind kassen- bzw. policenabhängig – Werte aus euren Rechnungen. Die Sätze ändert ihr oben mit «Neuer Zeitraum» ab dem 1. Januar.</p>
</div>
<?php endif; ?>
<?php if ($tab === 'Absenzen'): ?>
<div class="card">
  <div class="card-head"><h2>Grundlagen und Vorschlag</h2>
    <form method="post" class="inline" style="margin-left:auto" data-confirm="Empfohlene Werte für den Kanton Zürich übernehmen? (KTG-Angabe bleibt, wie sie ist)"><?= hidden(['a' => 'abs_preset']) ?><button class="btn sm"><?= icon('check', 16) ?> Empfehlung Kanton Zürich übernehmen</button></form></div>
  <ul class="small" style="margin:0;padding-left:18px;line-height:1.6">
    <li><b>NAV Hauswirtschaft Kanton Zürich</b> (LS 821.12): gilt für Haushaltshilfen unabhängig vom Pensum. Lohnfortzahlung nach Zürcher Skala: 1. Dienstjahr 3 Wochen, 2. Jahr 8 Wochen, danach je 1 Woche mehr bis 6 Monate.</li>
    <li><b>Krankentaggeldversicherung</b>: Der Zürcher NAV verlangt eine KTG mit 80 % ab dem 31. Krankheitstag während höchstens 720 Tagen; Prämie mindestens zur Hälfte durch euch. In der Wartefrist zahlt ihr dieselben 80 %. Ohne KTG haftet ihr selbst für die nicht versicherten Leistungen – viele Versicherer bieten für Kleinstpensen keine KTG an; dann gilt praktisch die Skala.</li>
    <li><b>Unfall</b>: Unfalltag und 2 Folgetage zahlt ihr mit mindestens 80 % (Art. 324b OR), ab dem 3. Tag zahlt die Unfallversicherung 80 % Taggeld. Taggelder der Versicherung sind nicht AHV-pflichtig.</li>
    <li>Pro Person lassen sich alle Werte bei der Person unter «Lohn &amp; Zeiten» abweichend festlegen (z. B. vertraglich 100 % bei Unfall).</li>
    <li>Die App schlägt beim Erfassen einer Absenz das Lohn-% vor (Tag der Absenz, Wartefrist, bereits bezogene Tage im Dienstjahr). Ihr könnt es im Monat jederzeit anpassen.</li>
  </ul>
  <p class="small mut" style="margin:10px 0 0">Keine Rechtsberatung – massgebend sind Arbeitsvertrag, NAV und eure Versicherungspolicen.</p>
</div>
<?php endif; ?>
<?php if (isset($groups[$tab])): ?>
<form method="post" class="settings-form"><?= hidden(['a' => 'settings_save', 'group' => $tab, 'tab' => $tab]) ?>
  <?= render_sections(settings_layout()[$tab] ?? [[$tab, '', 'settings', array_map(fn($k) => [$k, 6], array_keys($groups[$tab]))]], settings_def(), 'setting') ?>
  <div class="savebar"><span class="mut small">Änderungen an Sätzen gelten für neue Abrechnungen.</span><button class="btn pri"><?= icon('check') ?> Speichern</button></div>
</form>
<?php if ($tab === 'Backup'): ?>
  <div class="card">
    <div class="card-head"><h2>Backup jetzt</h2></div>
    <?php require_once APP_DIR . '/backup.php';
      [$bAt, $bRes, $bSize] = explode('|', setting('_backup_last') ?: '||') + ['', '', ''];
      [$wAt, $wRes, $wSize, $wCount, $wFailed] = explode('|', setting('_backup_dav_last')) + ['', '', '', '', ''];
      $ways = array_filter([backup_uses('Mail') ? 'per Mail an <b>' . h(setting('backup_email') ?: setting('employer_email')) . '</b>' : '', backup_uses('WebDAV') ? 'auf den WebDAV-Speicher (Ordner <b>' . h(setting('backup_dav_dir') ?: '/') . '</b>)' : '']); ?>
    <p class="small"><?= setting('backup_enabled') === '1' ? 'Automatisch ' . h(setting('backup_interval')) . ' ' . implode(' und ', $ways) . '.' : 'Automatisches Backup ist ausgeschaltet.' ?></p>
    <p class="small mut">Letztes Backup per Mail: <?= $bAt ? date('d.m.Y H:i', strtotime($bAt)) . ' – ' . ($bRes === 'ok' ? '<span class="chip ok">versendet</span> ' . fmt_size((int)$bSize) : '<span class="chip err">Fehler</span> ' . h($bRes)) : 'noch nie' ?></p>
    <?php if ($wAt !== '' || backup_uses('WebDAV')): ?><p class="small mut">Letztes Backup auf WebDAV: <?= $wAt ? date('d.m.Y H:i', strtotime($wAt)) . ' – ' . ($wRes === 'ok' ? '<span class="chip ok">gesichert</span> ' . fmt_size((int)$wSize) . ', ' . (int)$wCount . ' im Ordner' . ((int)$wFailed ? ' <span class="chip warn">' . (int)$wFailed . ' alte nicht löschbar</span>' : '') : '<span class="chip err">Fehler</span> ' . h($wRes)) : 'noch nie' ?></p><?php endif; ?>
    <?php if (strlen(setting('backup_password')) < 8): ?><p class="small" style="color:var(--warn)">Zuerst unter «Backup» ein Backup-Passwort festlegen.</p><?php endif; ?>
    <div class="btn-row">
      <form method="post" class="inline"><?= hidden(['a' => 'backup_send']) ?><button class="btn pri"><?= icon('mail') ?> Jetzt per Mail senden</button></form>
      <?php if (setting('backup_dav_url') !== ''): ?><form method="post" class="inline"><?= hidden(['a' => 'backup_webdav']) ?><button class="btn pri"><?= icon('upload') ?> Jetzt auf WebDAV sichern</button></form><?php endif; ?>
      <form method="post" class="inline"><?= hidden(['a' => 'backup_download']) ?><button class="btn"><?= icon('download') ?> Herunterladen (inkl. Dokumente)</button></form>
    </div>
    <p class="hint">Das ZIP ist mit dem Backup-Passwort verschlüsselt<?= strlen(setting('backup_password')) < 8 ? ' (ohne Passwort: unverschlüsselt, nur zum Herunterladen)' : '' ?>.</p>
  </div>
  <?php require_once APP_DIR . '/backup.php'; ?>
  <div class="card" id="restore">
    <div class="card-head"><h2><?= icon('upload') ?> Backup einspielen</h2><span class="mut small">z. B. nach einem Serverwechsel</span></div>
    <form method="post" enctype="multipart/form-data" data-confirm="Alle aktuellen Daten werden durch das Backup ersetzt. Fortfahren?"><?= hidden(['a' => 'backup_restore', 'back' => '?p=settings&tab=Backup']) ?>
      <div class="row2">
        <div class="field"><label>Backup-Datei (ZIP)</label><input type="file" name="backup" accept=".zip,application/zip" required><div class="hint">Höchstens <?= h(backup_upload_limit()) ?>.</div></div>
        <div class="field"><label>Backup-Passwort</label><input type="password" name="backup_pw" autocomplete="off"><div class="hint">Das Passwort, mit dem das Backup erstellt wurde.</div></div>
      </div>
      <label class="check"><input type="checkbox" name="confirm" value="1" required> <span>Ich weiss: Datenbank, Dokumente, Quittungen und Logos werden ersetzt.</span></label>
      <div class="btn-row"><button class="btn danger"><?= icon('upload') ?> Backup einspielen</button></div>
    </form>
    <p class="hint">Der bisherige Stand wird vorher automatisch unter <code>data/restore/</code> gesichert (die letzten drei bleiben). Danach meldest du dich mit den Zugangsdaten aus dem Backup an. Passkeys funktionieren nur unter derselben Adresse – sonst mit Passwort anmelden.</p>
  </div>
<?php endif; ?>
<?php if ($tab === 'Arbeitgeber'): $elu = logo_url('employer'); ?>
<div class="card" id="elogo">
  <div class="card-head"><h2><?= icon('doc') ?> Logo des Arbeitgebers</h2><span class="mut small">erscheint auf allen PDFs (Lohnabrechnung, Arbeitszeiten, Jahresübersicht …)</span></div>
  <form method="post" enctype="multipart/form-data"><?= hidden(['a' => 'employer_logo_save']) ?>
    <div class="brand-pick">
      <span class="brand-prev light"><?= $elu ? '<img src="' . h($elu) . '" alt="">' : '<span class="mut small">kein Logo</span>' ?></span>
      <div style="flex:1;min-width:0"><input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
        <div class="hint">PNG, JPG oder WebP bis 2 MB, quadratisch oder breit (bis etwa 2.5 : 1). Unabhängig vom Logo der Anwendung (Einstellungen → System).</div>
        <?php if ($elu): ?><label class="check" style="margin-top:6px"><input type="checkbox" name="logo_remove" value="1"> <span>Logo entfernen</span></label><?php endif; ?>
        <div class="btn-row" style="margin-top:10px"><button class="btn pri"><?= icon('check') ?> Logo speichern</button></div>
      </div>
    </div>
  </form>
</div>
<?php endif; ?>
<?php if ($tab === 'Erinnerungen'): require_once __DIR__ . '/reminders.php'; $rems = reminders(); ?>
<div class="card" id="eigene">
  <div class="card-head"><h2><?= icon('alert') ?> Eigene Erinnerungen</h2><span class="mut small">z. B. am letzten Dienstag um 12:00 «Monat abrechnen»</span></div>
  <?php if ($rems): ?>
  <div class="table-wrap"><table>
    <?php foreach ($rems as $r): $ru = reminder_user($r); ?>
    <tr class="<?= empty($r['on']) ? 'mut' : '' ?>">
      <td><b><?= h(reminder_describe($r)) ?></b>
        <div class="small mut">an <?= h($ru ? $ru['name'] . ' (' . $ru['email'] . ')' : 'unbekannt') ?><?= !empty($r['on']) ? ' · nächste: ' . reminder_next($r)->format('d.m.Y H:i') : ' · pausiert' ?><?= $r['text'] !== '' ? ' · «' . h(mb_strimwidth($r['text'], 0, 60, '…')) . '»' : '' ?></div></td>
      <td class="r nowrap">
        <form method="post" class="inline"><?= hidden(['a' => 'rem_test', 'id' => $r['id']]) ?><button class="btn sm" title="Jetzt eine Testmail senden"><?= icon('mail', 16) ?> Test</button></form>
        <form method="post" class="inline"><?= hidden(['a' => 'rem_toggle', 'id' => $r['id']]) ?><button class="btn sm ghost"><?= empty($r['on']) ? 'Einschalten' : 'Pausieren' ?></button></form>
        <form method="post" class="inline" data-confirm="Erinnerung löschen?"><?= hidden(['a' => 'rem_del', 'id' => $r['id']]) ?><button class="btn sm ghost" title="Löschen" style="color:var(--err)"><?= icon('trash', 16) ?></button></form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php else: ?><p class="small mut">Noch keine eigene Erinnerung.</p><?php endif; ?>

  <details class="addbox" <?= $rems ? '' : 'open' ?>>
    <summary>Erinnerung hinzufügen</summary>
    <form method="post" class="g12"><?= hidden(['a' => 'rem_add']) ?>
      <div class="field span-3"><label>Wann</label><select name="rule" id="remRule">
        <?php foreach (REM_RULES as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'last' ? 'selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
      <div class="field span-3" id="remWd"><label>Wochentag</label><select name="wd"><?php foreach (REM_WD as $k => $l): ?><option value="<?= $k ?>" <?= $k === 2 ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field span-3" id="remDay" hidden><label>Tag</label><input type="number" name="day" min="1" max="31" value="25"></div>
      <div class="field span-3"><label>Uhrzeit</label><input type="time" name="time" value="12:00" required></div>
      <div class="field span-3"><label>Abrechnen</label><select name="month"><option value="cur">laufender Monat</option><option value="prev">Vormonat</option></select></div>
      <div class="field span-6"><label>An</label><select name="user"><?php foreach (users() as $u): if (!$u['email']) continue; ?><option value="<?= $u['id'] ?>" <?= (int)$u['id'] === (int)$ME['id'] ? 'selected' : '' ?>><?= h($u['name'] . ' – ' . $u['email']) ?></option><?php endforeach; ?></select></div>
      <div class="field span-6"><label>Eigener Text (optional)</label><input name="text" maxlength="500" placeholder="z. B. Spesen nicht vergessen"></div>
      <div class="field"><button class="btn pri"><?= icon('check') ?> Erinnerung speichern</button></div>
    </form>
  </details>
  <?php $cl = setting('_cron_last'); ?>
  <p class="hint" style="margin-top:12px">Versand über den Cronjob<?= $cl ? ' (zuletzt ' . date('d.m.Y H:i', strtotime($cl)) . ')' : '' ?>.
  <?= cron_is_hourly() ? 'Er läuft stündlich – die Mail kommt zur gewählten Uhrzeit.' : '<b style="color:var(--warn)">Damit die Mail zur gewählten Uhrzeit kommt, den Cronjob in Plesk stündlich laufen lassen</b> (Ausführen: «Stündlich», Minute 0). Sonst kommt sie beim nächsten Lauf danach.' ?></p>
</div>
<?php endif; ?>
<?php if ($tab === 'Anmeldung'): ?>
<div class="card">
  <div class="card-head"><h2>Einrichtung in Authentik</h2></div>
  <ol class="small" style="line-height:1.8;padding-left:18px;margin:0">
    <li>Authentik → <b>Applications → Providers → Create → OAuth2/OpenID Provider</b></li>
    <li>Client type <b>Confidential</b>, Signing Key wählen (RS256), Scopes <b>openid, email, profile</b></li>
    <li>Redirect URI (strict): <code><?= h(base_url()) ?>/index.php?a=oidc_cb</code></li>
    <li>Application anlegen (z. B. «Lohn») und mit dem Provider verknüpfen; Zugriff auf die berechtigten Personen beschränken</li>
    <li>Hier eintragen: <b>Issuer-URL</b> (OpenID Configuration Issuer, z. B. <code>https://auth…/application/o/lohn/</code>), <b>Client-ID</b> und <b>Client-Secret</b></li>
    <li>Mit «Erforderliche Gruppe» wird jedes Mitglied beim ersten Login automatisch als Admin angelegt; ohne Gruppe muss die Person hier unter «Admins» mit derselben E-Mail eingeladen sein</li>
    <li>Zugriff beschränken: in Authentik bei der Application unter <b>Policy / Group / User Bindings</b> die Gruppe der Berechtigten binden – und hier oben bei «Erforderliche Gruppe» denselben Gruppennamen eintragen (doppelte Prüfung)</li>
  </ol>
  <?php if (oidc_enabled()): ?><p class="btn-row" style="margin-top:14px"><a class="btn" href="?a=oidc_test"><?= icon('check') ?> Verbindung testen</a></p><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($tab === 'Mail'):
  $pe = null; foreach ($EMPS as $x) if ((string)$x['id'] === ($_GET['pe'] ?? '')) $pe = $x;
  $pe ??= $EMPS[0] ?? null;
  $pl = isset(LANGS[$_GET['pl'] ?? '']) ? $_GET['pl'] : ($pe['emp_lang'] ?? 'de'); ?>
<?php if ($pe): ?>
<div class="card">
  <div class="card-head"><h2>Vorschau der Mails</h2></div>
  <p class="small mut">Jede Person erhält die Mails in der Sprache, die bei ihr eingestellt ist (<?= h(emp_first($pe)) ?>: <b><?= h(LANGS[$pe['emp_lang']]) ?></b>). Hier kannst du jede Sprache ansehen – es wird nichts versendet.</p>
  <form method="get" class="row" style="margin-bottom:12px">
    <input type="hidden" name="p" value="settings"><input type="hidden" name="tab" value="Mail">
    <div class="field" style="flex:1 1 220px"><label>Person</label><select name="pe" data-autosubmit><?php foreach ($EMPS as $x): ?><option value="<?= $x['id'] ?>" <?= $x['id'] === $pe['id'] ? 'selected' : '' ?>><?= h($x['emp_name']) ?> (<?= h(LANGS[$x['emp_lang']]) ?>)</option><?php endforeach; ?></select></div>
    <div class="field" style="flex:0 0 auto"><label>Sprache</label><div class="tabs pills" style="margin:0">
      <?php foreach (LANGS as $l => $n): ?><a href="?p=settings&tab=Mail&pe=<?= $pe['id'] ?>&pl=<?= $l ?>" class="<?= $l === $pl ? 'on' : '' ?>"><?= h($n) ?></a><?php endforeach; ?>
    </div></div>
  </form>
  <div class="btn-row">
    <a class="btn sm" target="_blank" href="?a=mail_preview&type=slip&e=<?= $pe['id'] ?>&lang=<?= $pl ?>"><?= icon('doc', 16) ?> Lohnabrechnung</a>
    <a class="btn sm" target="_blank" href="?a=mail_preview&type=la&e=<?= $pe['id'] ?>&y=<?= date('Y') ?>&lang=<?= $pl ?>"><?= icon('doc', 16) ?> Lohnausweis</a>
    <a class="btn sm" target="_blank" href="?a=mail_preview&type=reminder&e=<?= $pe['id'] ?>&lang=<?= $pl ?>"><?= icon('clock', 16) ?> Erinnerung</a>
    <a class="btn sm" target="_blank" href="?a=mail_preview&type=report&e=<?= $pe['id'] ?>"><?= icon('chart', 16) ?> Bericht an Admins</a>
    <a class="btn sm" target="_blank" href="?a=mail_preview&type=pain&e=<?= $pe['id'] ?>"><?= icon('coins', 16) ?> Zahlungsdatei an dich</a>
  </div>
</div>
<?php endif; ?>
<div class="card">
  <div class="card-head"><h2>Testmail</h2></div>
  <form method="post" class="row"><?= hidden(['a' => 'mail_test']) ?>
    <div><input type="email" name="to" placeholder="<?= h($ME['email']) ?>"></div>
    <div style="flex:0 0 auto"><button class="btn"><?= icon('mail') ?> Senden</button></div>
  </form>
</div>
<?php endif; ?>

<?php elseif ($tab === 'konto'):
  $pks = db()->prepare('SELECT * FROM passkeys WHERE user_id=? ORDER BY id'); $pks->execute([$ME['id']]); $pks = $pks->fetchAll(); ?>
<div class="grid" >
  <div class="card">
    <div class="card-head"><h2><?= icon('key') ?> Passkeys</h2></div>
    <p class="small mut">Anmelden mit Face ID, Fingerabdruck, Windows Hello oder Handy – ohne Passwort. Am besten auf jedem Gerät einen Passkey einrichten.</p>
    <?php if ($pks): ?><table>
      <?php foreach ($pks as $k): ?>
      <tr><td><b><?= h($k['name']) ?></b><div class="small mut">erstellt <?= fmt_date($k['created_at']) ?><?= $k['last_used'] ? ' · zuletzt ' . date('d.m.Y H:i', strtotime($k['last_used'])) : '' ?></div></td>
        <td class="r"><form class="inline" method="post" data-confirm="Passkey entfernen?"><?= hidden(['a' => 'pk_del', 'id' => $k['id']]) ?><button class="btn sm ghost danger"><?= icon('trash', 16) ?></button></form></td></tr>
      <?php endforeach; ?>
    </table><?php else: ?><div class="empty">Noch kein Passkey.</div><?php endif; ?>
    <div data-pk-only style="margin-top:12px">
      <div class="row"><div><input id="pkname" placeholder="Name, z. B. iPhone"></div>
        <div style="flex:0 0 auto"><button type="button" class="btn pri" data-pk-register><?= icon('plus') ?> Passkey hinzufügen</button></div></div>
      <div id="pkmsg" class="pk-msg" hidden></div>
    </div>
  </div>
  <?php $tp = $_SESSION['totp_pending'] ?? null; $newCodes = $_SESSION['totp_codes'] ?? null; unset($_SESSION['totp_codes']);
        $left = count(json_decode((string)$ME['totp_recovery'], true) ?: []); ?>
  <div class="card" id="mfa">
    <div class="card-head"><h2><?= icon('shield') ?> Zwei-Faktor (Authenticator-App)</h2></div>
    <p class="small mut">Bei der Anmeldung mit Passwort zusätzlich ein Code aus einer App wie Google Authenticator, Microsoft Authenticator, 1Password oder Bitwarden. Passkeys sind bereits zwei Faktoren und brauchen keinen Code.</p>
    <?php if ($newCodes): ?>
      <div class="notice ok"><?= icon('check') ?><div><b>Wiederherstellungscodes</b> – jetzt notieren oder ausdrucken, sie werden nur einmal angezeigt. Jeder Code funktioniert einmal.
        <div class="recovery-codes"><?php foreach ($newCodes as $c): ?><code><?= h($c) ?></code><?php endforeach; ?></div></div></div>
    <?php endif; ?>
    <?php if ($ME['totp_secret']): ?>
      <p class="small"><span class="chip ok"><?= icon('check', 14) ?> aktiv</span> <?= $left ?> Wiederherstellungscode<?= $left === 1 ? '' : 's' ?> übrig</p>
      <form method="post" class="row"><?= hidden(['a' => 'totp_codes']) ?>
        <div><input name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="Aktueller Code" required maxlength="12"></div>
        <div style="flex:0 0 auto"><button class="btn"><?= icon('key') ?> Neue Wiederherstellungscodes</button></div>
        <?php $canRemove = !totp_required() || $pks; if ($canRemove): ?><div style="flex:0 0 auto"><button class="btn ghost danger" name="remove" value="1" data-confirm-btn="Authenticator-App entfernen?"><?= icon('trash', 16) ?> Entfernen</button></div><?php endif; ?>
      </form>
      <?php if (!$canRemove): ?><p class="hint">Für Admins ist ein zweiter Faktor Pflicht – entfernen geht erst, wenn du einen Passkey hast. Neues Handy? Mit einem Wiederherstellungscode anmelden oder einen anderen Admin bitten, deine Zwei-Faktor-Anmeldung unter «Admins» zurückzusetzen.</p><?php endif; ?>
    <?php elseif ($tp): ?>
      <p class="small">1. Code mit der App scannen&nbsp;&nbsp;2. angezeigten 6-stelligen Code eingeben</p>
      <div class="mfa-qr" data-qr="<?= h(totp_uri($tp, (string)$ME['email'])) ?>" data-size="170"></div>
      <p class="small mut" style="text-align:center">Manuell: <code class="mfa-secret"><?= h(trim(chunk_split($tp, 4, ' '))) ?></code></p>
      <form method="post" class="row"><?= hidden(['a' => 'totp_confirm']) ?>
        <div><input name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="Code aus der App" required maxlength="6" autofocus></div>
        <div style="flex:0 0 auto"><button class="btn pri"><?= icon('check') ?> Bestätigen</button></div>
      </form>
      <form method="post" style="margin-top:8px"><?= hidden(['a' => 'totp_cancel']) ?><button class="btn sm ghost">Abbrechen</button></form>
      <script src="assets/qrcode.min.js?v=1"></script>
    <?php else: ?>
      <?php if (totp_required()): ?><p class="small" style="color:<?= $pks ? 'var(--mut)' : 'var(--warn)' ?>"><?= $pks ? 'Nicht nötig: Du hast einen Passkey und erfüllst die Zwei-Faktor-Pflicht damit.' : 'Für Admins Pflicht: Authenticator-App oder Passkey einrichten.' ?></p><?php endif; ?>
      <form method="post"><?= hidden(['a' => 'totp_start']) ?><button class="btn pri"><?= icon('shield') ?> Einrichten</button></form>
    <?php endif; ?>
  </div>
  <div>
    <form method="post" class="card"><?= hidden(['a' => 'profile_save']) ?>
      <div class="card-head"><h2>Profil</h2></div>
      <div class="field"><label>Name</label><input name="name" value="<?= h($ME['name']) ?>"></div>
      <div class="field"><label>E-Mail (Login)</label><input name="email" type="email" value="<?= h($ME['email']) ?>"></div>
      <div class="field"><label>Sprache der Dokumente</label><select name="lang"><?php foreach (LANGS as $l => $n): ?><option value="<?= $l ?>" <?= ($ME['lang'] ?? 'de') === $l ? 'selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?></select>
        <div class="hint">In dieser Sprache öffnen sich Lohnabrechnungen, Arbeitszeiten, Mitteilungen und Schlüsselquittungen für dich . Im PDF-Fenster lässt sich jedes Dokument in jede Sprache umstellen.</div></div>
      <button class="btn">Speichern</button>
    </form>
    <div class="card">
      <div class="card-head"><h2><?= icon('shield') ?> Anmeldedienst (Authentik)</h2></div>
      <?php if ($ME['oidc_sub']): ?>
        <p class="small"><span class="chip ok"><?= icon('check', 14) ?> verknüpft</span> Dein Konto ist mit deinem Benutzer bei <?= h(parse_url(setting('oidc_issuer'), PHP_URL_HOST) ?: 'dem Anmeldedienst') ?> verbunden.</p>
        <p class="small mut">Kennung: <code><?= h(mb_strimwidth($ME['oidc_sub'], 0, 40, '…')) ?></code></p>
        <form method="post" data-confirm="Verknüpfung lösen? Beim nächsten Login über den Anmeldedienst wird sie über die E-Mail-Adresse neu hergestellt."><?= hidden(['a' => 'oidc_unlink']) ?><button class="btn sm"><?= icon('trash', 16) ?> Verknüpfung lösen</button></form>
      <?php elseif (oidc_enabled()): ?>
        <p class="small"><span class="chip">nicht verknüpft</span> Melde dich einmal über «<?= h(setting('oidc_label') ?: 'OIDC') ?>» an – die Verknüpfung entsteht automatisch über deine E-Mail-Adresse.</p>
      <?php else: ?>
        <p class="small mut">Anmeldung über einen Anmeldedienst (z. B. Authentik) ist nicht eingerichtet – siehe Einstellungen → Anmeldung.</p>
      <?php endif; ?>
    </div>
    <form method="post" class="card"><?= hidden(['a' => 'pw_change']) ?>
      <div class="card-head"><h2>Passwort ändern</h2></div>
      <?php if ($ME['pw_hash']): ?><div class="field"><label>Bisheriges Passwort</label><input type="password" name="old" autocomplete="current-password"></div><?php endif; ?>
      <div class="field"><label>Neues Passwort (mind. 10 Zeichen)</label><input type="password" name="new" required autocomplete="new-password"></div>
      <button class="btn">Ändern</button>
    </form>
  </div>
</div>

<?php elseif ($tab === 'admins'): ?>
<div class="grid" >
  <div class="card">
    <div class="card-head"><h2>Admins</h2></div>
    <table>
      <?php foreach (users() as $u):
        $n = db()->prepare('SELECT COUNT(*) FROM passkeys WHERE user_id=?'); $n->execute([$u['id']]); $n = (int)$n->fetchColumn(); ?>
      <tr>
        <td><span class="person"><span class="avatar sm" style="--c:#475569"><?= h(mb_strtoupper(mb_substr($u['name'], 0, 1))) ?></span><span><b><?= h($u['name']) ?></b><span class="mut small"><?= h($u['email']) ?></span></span></span></td>
        <td class="small"><?php if ($u['invite_token']): ?><span class="chip warn">eingeladen</span><?php else: ?><?= $n ? '<span class="chip ok">' . $n . ' Passkey' . ($n > 1 ? 's' : '') . '</span>' : '<span class="chip">Passwort</span>' ?><?= $u['totp_secret'] ? ' <span class="chip ok">App</span>' : (totp_required() && !$n ? ' <span class="chip warn">ohne 2. Faktor</span>' : '') ?><?php endif; ?>
          <?= $u['last_login'] ? '<div class="mut">zuletzt ' . date('d.m.Y', strtotime($u['last_login'])) . '</div>' : '' ?></td>
        <td class="r nowrap">
          <?php if ($u['invite_token']): ?><form class="inline" method="post"><?= hidden(['a' => 'user_reinvite', 'id' => $u['id']]) ?><button class="btn sm">Erneut einladen</button></form><?php endif; ?>
          <?php if (($u['totp_secret'] || $n) && (int)$u['id'] !== (int)$ME['id']): ?><form class="inline" method="post" data-confirm="Zweiten Faktor von <?= h($u['name']) ?> zurücksetzen (Authenticator-App und Passkeys)? Bei der nächsten Anmeldung mit Passwort richtet <?= h($u['name']) ?> neu ein."><?= hidden(['a' => 'totp_reset', 'id' => $u['id']]) ?><button class="btn sm">2. Faktor zurücksetzen</button></form><?php endif; ?>
          <?php if ((int)$u['id'] !== (int)$ME['id']): ?><form class="inline" method="post" data-confirm="<?= h($u['name']) ?> als Admin entfernen?"><?= hidden(['a' => 'user_del', 'id' => $u['id']]) ?><button class="btn sm ghost danger"><?= icon('trash', 16) ?></button></form><?php else: ?><span class="chip">du</span><?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>
  <form method="post" class="card"><?= hidden(['a' => 'user_invite']) ?>
    <div class="card-head"><h2>Admin einladen</h2></div>
    <p class="small mut">Die Person erhält eine Mail mit einem Link (7 Tage gültig), über den sie ihr Passwort festlegt. Danach kann sie einen Passkey einrichten. Alle Admins haben dieselben Rechte.</p>
    <div class="field"><label>Name</label><input name="name" required></div>
    <div class="field"><label>E-Mail</label><input name="email" type="email" required></div>
    <button class="btn pri"><?= icon('mail') ?> Einladung senden</button>
  </form>
</div>

<?php else: /* system */ $lu = logo_url(); ?>
<div class="grid" >
  <div class="card" style="grid-column:1/-1">
    <div class="card-head"><h2>Name &amp; Logo der Anwendung</h2><span class="mut small">Seitenleiste, Anmeldung, Browser-Tab, Mails</span></div>
    <form method="post" enctype="multipart/form-data" class="g12"><?= hidden(['a' => 'branding_save']) ?>
      <div class="field span-6"><label>Name der Anwendung</label><input name="app_name" maxlength="40" value="<?= h((string)setting('app_name')) ?>" placeholder="Lohnli">
        <div class="hint">Leer = «Lohn». Erscheint oben links, auf der Anmeldeseite, im Browser-Tab und in Mails.</div></div>
      <div class="field span-6"><label>Logo</label>
        <div class="brand-pick">
          <span class="brand-prev"><?= brand_mark(56) ?></span>
          <div style="flex:1;min-width:0"><input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/svg+xml">
          <div class="hint">PNG, JPG, WebP oder SVG, bis 2 MB. Am besten quadratisch, z. B. 512×512 px. Wird auch als App-Symbol im Browser verwendet.</div>
          <?php if ($lu): ?><label class="check" style="margin-top:6px"><input type="checkbox" name="logo_remove" value="1"> <span>Logo entfernen (Standard-Symbol)</span></label><?php endif; ?></div>
        </div></div>
      <div class="field"><button class="btn pri"><?= icon('check') ?> Speichern</button></div>
    </form>
  </div>
  <?php
    $cronFile = realpath(dirname(__DIR__) . '/public/cron.php') ?: dirname(__DIR__) . '/public/cron.php';
    $rel = preg_replace('#^/var/www/vhosts/[^/]+/#', '', $cronFile);
    $phpVer = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
    $phpBin = '/opt/plesk/php/' . $phpVer . '/bin/php';
    $cronUrl = base_url() . '/cron.php?key=' . cron_key();
    $cp = fn(string $v) => '<button type="button" class="copy code" data-copy="' . h($v) . '" title="Kopieren">' . h($v) . '</button>';
  ?>
  <div class="card" style="grid-column:1/-1">
    <div class="card-head"><h2>Cronjob (Erinnerungen &amp; Backup)</h2>
      <span class="small"><?= setting('_cron_last') ? 'Letzter Lauf: <b>' . date('d.m.Y H:i', strtotime(setting('_cron_last'))) . '</b> · ' . h(setting('_cron_via') ?: '') : '<span class="chip warn">noch nie gelaufen</span>' ?></span></div>
    <p class="small">Plesk → Websites &amp; Domains → <b>Geplante Aufgaben</b> → <b>Aufgabe hinzufügen</b>. Zeitplan: <b>Stündlich</b>, Minute <b>0</b> (damit eigene Erinnerungen zur gewählten Uhrzeit kommen; Backup und andere Mails gehen trotzdem nur einmal). Eine der drei Varianten wählen – ein Klick kopiert den Wert:</p>
    <div class="cron-vars">
      <div class="cron-var"><span class="chip ok">empfohlen</span>
        <h3>1 · «PHP-Skript ausführen»</h3>
        <dl><dt>Skriptpfad</dt><dd><?= $cp($rel) ?></dd><dt>PHP-Version</dt><dd><b><?= h($phpVer) ?></b> (wie die Website)</dd><dt>Argumente</dt><dd class="mut">leer lassen</dd></dl>
      </div>
      <div class="cron-var">
        <h3>2 · «Befehl ausführen»</h3>
        <dl><dt>Befehl</dt><dd><?= $cp($phpBin . ' ' . $cronFile) ?></dd></dl>
        <p class="small mut">Nicht nur <code>php …</code> eintragen: das ist auf dem Server oft eine ältere PHP-Version, mit der die App nicht läuft.</p>
      </div>
      <div class="cron-var">
        <h3>3 · «URL abrufen»</h3>
        <dl><dt>URL</dt><dd><?= $cp($cronUrl) ?></dd></dl>
        <p class="small mut">Funktioniert immer, solange die Website erreichbar ist. Der Schlüssel schützt vor fremden Aufrufen.</p>
      </div>
    </div>
    <div class="btn-row" style="margin-top:12px"><a class="btn" href="<?= h($cronUrl) ?>" target="_blank"><?= icon('right') ?> Jetzt einmal ausführen (Test)</a></div>
    <p class="hint">Die Ausgabe zeigt, was erledigt wurde. Danach steht oben «Letzter Lauf». Die Aufgabe in Plesk mit «Jetzt ausführen» testen und hier die Zeit prüfen.</p>
  </div>
  <div class="card">
    <div class="card-head"><h2>Daten &amp; Version</h2></div>
    <table class="small">
      <tr><td>Datenbank</td><td class="r"><code>data/lohn.sqlite</code></td></tr>
      <tr><td>Grösse</td><td class="r"><?= is_file(DATA_DIR . '/lohn.sqlite') ? number_format(filesize(DATA_DIR . '/lohn.sqlite') / 1024, 0) . ' KB' : '–' ?></td></tr>
      <tr><td>PHP</td><td class="r"><?= PHP_VERSION ?></td></tr>
      <tr><td>Schema</td><td class="r"><?= h(setting('_schema')) ?></td></tr>
    </table>
  </div>
  </div>
</div>
<?php endif;
page_foot();

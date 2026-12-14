<?php
declare(strict_types=1);

require_once __DIR__ . '/documents.php';
require_once __DIR__ . '/pain.php';
require_once __DIR__ . '/mailer.php';

function preview_month(array $e, int $y, int $m): array
{
    return compute_payslip($y, $m, entries_for($e['id'], $y, $m), array_merge(recurring_for((int)$e['id'], $y, $m), extras_for($e['id'], $y, $m)), calc_settings($e, $y, $m), absences_for((int)$e['id'], $y, $m));
}

/** Abrechnung erstellen und einfrieren */
function create_payslip(array $e, int $y, int $m, string $payDate): array
{
    if (payslip_for($e['id'], $y, $m)) throw new RuntimeException('Für diesen Monat besteht bereits eine Abrechnung.');
    $d = preview_month($e, $y, $m);
    if ($d['hours'] <= 0 && $d['payout'] <= 0) throw new RuntimeException('Keine Stunden erfasst.');
    db()->prepare('INSERT INTO payslips (employee_id, year, month, hours, gross, net, payout, ahv, alv, nbu, tax, spesen, ag_total, pay_date, data, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$e['id'], $y, $m, $d['hours'], $d['gross'], $d['net'], $d['payout'], $d['ahv'], $d['alv'], $d['nbu'], $d['tax'], $d['spesen'], $d['ag_total'],
                   $payDate, json_encode($d, JSON_UNESCAPED_UNICODE), date('c')]);
    app_log('Abrechnung ' . emp_first($e) . " $m/$y erstellt, Auszahlung CHF " . chf($d['payout']));
    return payslip_for($e['id'], $y, $m);
}

function delete_payslip(int $id): void
{
    $r = payslip_by_id($id);
    if (!$r) return;
    db()->prepare('DELETE FROM payslips WHERE id=?')->execute([$id]);
    $e = employee((int)$r['employee_id']);
    app_log('Abrechnung ' . ($e ? emp_first($e) : '?') . " {$r['month']}/{$r['year']} gelöscht");
}

/** pain.001 mit allen gewählten Abrechnungen (eine Datei, mehrere Zahlungen) */
function pain_for(array $rows): string
{
    $items = [];
    foreach ($rows as $r) $items[] = [json_decode($r['data'], true), $r];
    return pain001($items, all_settings());
}

/** Zahlungsdatei als Mail-Anhang [Name, Inhalt, Typ] oder null (IBAN fehlt/ungültig) */
function pain_attachment(array $row): ?array
{
    $d = json_decode((string)$row['data'], true) ?: [];
    if (!iban_valid(setting('employer_iban')) || !iban_valid((string)($d['employee']['emp_iban'] ?? ''))) return null;
    return ['Lohnzahlung_' . sprintf('%04d-%02d', $row['year'], $row['month']) . '_' . preg_replace('/[^A-Za-z0-9]+/', '', (string)($d['employee']['emp_name'] ?? '')) . '.xml', pain_for([$row]), 'application/xml'];
}

/** Alle aktiven Admins (E-Mail-Adressen, ohne offene Einladungen) */
function admin_emails(): array
{
    $out = [];
    foreach (users() as $u) {
        $to = strtolower(trim((string)$u['email']));
        if ($to === '' || (!$u['pw_hash'] && !$u['oidc_sub'] && $u['invite_token'])) continue;
        $out[$to] = explode(' ', (string)$u['name'])[0];
    }
    return $out;
}

/** Admins mit Mailadresse: [user_id => [email, Vorname]] */
function admin_recipients(): array
{
    $out = [];
    foreach (users() as $u) {
        $to = strtolower(trim((string)$u['email']));
        if ($to === '' || (!$u['pw_hash'] && !$u['oidc_sub'] && $u['invite_token'])) continue;
        $out[(int)$u['id']] = [$to, explode(' ', (string)$u['name'])[0]];
    }
    return $out;
}

/** Wer Mails zu Erfassungen dieser Person erhält (Stunden, Spesen, Absenzen): [email => Vorname]. Keine Auswahl = alle Admins. */
function emp_notify_emails(array $E): array
{
    $all = admin_recipients();
    $sel = array_map('intval', array_filter(explode(',', (string)($E['notify_admins'] ?? ''))));
    $pick = $sel ? array_intersect_key($all, array_flip($sel)) : [];
    if (!$pick) $pick = $all;   // Auswahl leer oder alle Gewählten gelöscht → alle
    $out = [];
    foreach ($pick as [$to, $first]) $out[$to] = $first;
    return $out;
}

/** Inhalt der Mail mit der Zahlungsdatei [Betreff, Mail-Optionen] – auch für die Vorschau */
function pain_mail_content(array $row, array $e, string $first): array
{
    $m = (int)$row['month']; $y = (int)$row['year'];
    return ['Zahlungsdatei Lohn ' . emp_first($e) . ' ' . MONTHS_DE[$m] . " $y – CHF " . chf((float)$row['payout']), [
        'accent' => $e['color'], 'hello' => "Hallo $first",
        'paras' => ['Die Lohnabrechnung ' . MONTHS_DE[$m] . " $y für " . emp_first($e) . ' ist erstellt. Im Anhang die Zahlungsdatei (pain.001) fürs E-Banking:',
                    'eBanking → Zahlungen → Datei hochladen → Datei auswählen → visieren.'],
        'rows' => [['Empfängerin', $e['emp_name']], ['Zahltag', fmt_date((string)$row['pay_date'])]],
        'total' => ['Auszahlung', 'CHF ' . chf((float)$row['payout'])],
        'button' => ['Monat öffnen', base_url() . "/index.php?p=month&e={$e['id']}&y=$y&m=$m"],
    ]];
}

/** E-Mail der angemeldeten Person, die gerade die Abrechnung erstellt (null = keine) */
function creator_email(): ?string
{
    $u = current_user();
    $to = strtolower(trim((string)($u['email'] ?? '')));
    return $to !== '' ? $to : null;
}

/** Zahlungsdatei per Mail nur an die Person, die die Abrechnung erstellt (wenn kein Bericht mit Anhang verschickt wird) */
function mail_pain_admins(array $row, array $att): bool
{
    $to = creator_email();
    if (!$to) return false;
    $e = employee((int)$row['employee_id']);
    $first = explode(' ', (string)(current_user()['name'] ?? ''))[0];
    [$subject, $o] = pain_mail_content($row, $e, $first);
    send_admin_mail($to, $subject, $o, [$att]);
    app_log('Zahlungsdatei ' . emp_first($e) . " {$row['month']}/{$row['year']} an $to gesendet");
    return true;
}

/** Status eines Monats für eine Person (für Übersicht) */
function month_status(array $e, int $y, int $m): array
{
    $slip = payslip_for($e['id'], $y, $m);
    $d = $slip ? (json_decode($slip['data'], true) ?: []) + ['hours' => (float)$slip['hours'], 'payout' => (float)$slip['payout']] : preview_month($e, $y, $m);
    $state = $slip ? ($slip['paid_at'] ? 'paid' : ($slip['pain_at'] ? 'file' : 'billed')) : ((float)$d['hours'] > 0 ? 'open' : 'empty');
    return ['slip' => $slip, 'd' => $d, 'state' => $state];
}

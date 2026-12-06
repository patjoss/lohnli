<?php
declare(strict_types=1);
/**
 * Eigene Erinnerungen per Mail (z. B. «am letzten Dienstag des Monats um 12:00: Monat abrechnen»).
 * Gespeichert als JSON in der Einstellung «reminders». Versand über cron.php (am besten stündlich).
 */

const REM_RULES = ['n1' => '1.', 'n2' => '2.', 'n3' => '3.', 'n4' => '4.', 'last' => 'letzter', 'dom' => 'Tag des Monats', 'lastday' => 'letzter Tag des Monats'];
const REM_WD = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

function reminders(): array
{
    $r = json_decode(setting('reminders') ?: '[]', true);
    return is_array($r) ? $r : [];
}

function reminders_save(array $list): void
{
    set_setting('reminders', json_encode(array_values($list), JSON_UNESCAPED_UNICODE));
}

/** Normalisiert Eingaben aus dem Formular */
function reminder_from_post(array $p): array
{
    $rule = isset(REM_RULES[$p['rule'] ?? '']) ? $p['rule'] : 'last';
    $time = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)($p['time'] ?? '')) ? $p['time'] : '12:00';
    $uid = (int)($p['user'] ?? 0);
    $ok = false;
    foreach (users() as $u) if ((int)$u['id'] === $uid) $ok = true;
    if (!$ok) throw new RuntimeException('Empfänger wählen.');
    return [
        'id' => bin2hex(random_bytes(4)), 'on' => true, 'user' => $uid, 'rule' => $rule,
        'wd' => max(1, min(7, (int)($p['wd'] ?? 2))), 'day' => max(1, min(31, (int)($p['day'] ?? 25))),
        'time' => $time, 'month' => ($p['month'] ?? '') === 'prev' ? 'prev' : 'cur',
        'text' => mb_substr(trim((string)($p['text'] ?? '')), 0, 500),
    ];
}

/** Termin der Erinnerung im Monat $y/$m */
function reminder_date(array $r, int $y, int $m): DateTimeImmutable
{
    $last = (int)date('t', mktime(0, 0, 0, $m, 1, $y));
    if ($r['rule'] === 'dom') $d = min((int)$r['day'], $last);
    elseif ($r['rule'] === 'lastday') $d = $last;
    elseif ($r['rule'] === 'last') {
        $d = $last;
        while ((int)date('N', mktime(0, 0, 0, $m, $d, $y)) !== (int)$r['wd']) $d--;
    } else {
        $n = (int)substr($r['rule'], 1);
        $d = 1;
        while ((int)date('N', mktime(0, 0, 0, $m, $d, $y)) !== (int)$r['wd']) $d++;
        $d += 7 * ($n - 1);
    }
    [$hh, $mm] = array_map('intval', explode(':', $r['time']));
    return (new DateTimeImmutable())->setDate($y, $m, $d)->setTime($hh, $mm);
}

/** Nächster Termin ab jetzt */
function reminder_next(array $r, ?DateTimeImmutable $now = null): DateTimeImmutable
{
    $now ??= new DateTimeImmutable();
    $y = (int)$now->format('Y'); $m = (int)$now->format('n');
    for ($i = 0; $i < 13; $i++) {
        $t = reminder_date($r, $y, $m);
        if ($t >= $now) return $t;
        if (++$m > 12) { $m = 1; $y++; }
    }
    return $t;
}

function reminder_describe(array $r): string
{
    $when = match ($r['rule']) {
        'dom' => 'Am ' . (int)$r['day'] . '. des Monats',
        'lastday' => 'Am letzten Tag des Monats',
        'last' => 'Am letzten ' . REM_WD[(int)$r['wd']] . ' des Monats',
        default => 'Am ' . REM_RULES[$r['rule']] . ' ' . REM_WD[(int)$r['wd']] . ' des Monats',
    };
    return $when . ' um ' . $r['time'] . ' Uhr · ' . ($r['month'] === 'prev' ? 'Vormonat' : 'laufender Monat') . ' abrechnen';
}

function reminder_user(array $r): ?array
{
    foreach (users() as $u) if ((int)$u['id'] === (int)$r['user']) return $u;
    return null;
}

/** Mail «Monat abrechnen» mit dem Stand pro Person */
function reminder_send(array $r, DateTimeImmutable $at): bool|string
{
    $u = reminder_user($r);
    if (!$u || !filter_var((string)$u['email'], FILTER_VALIDATE_EMAIL)) return 'Empfänger ohne gültige E-Mail';
    $y = (int)$at->format('Y'); $m = (int)$at->format('n');
    if ($r['month'] === 'prev') { $m--; if ($m < 1) { $m = 12; $y--; } }
    $rows = []; $open = 0;
    foreach (employees(true) as $e) {
        $slip = payslip_for($e['id'], $y, $m);
        if ($slip) { $rows[] = [emp_first($e), 'abgerechnet · CHF ' . chf((float)$slip['payout'])]; continue; }
        $p = preview_month($e, $y, $m);
        $rows[] = [emp_first($e), hrs((float)$p['hours']) . ' Std. bisher · ca. CHF ' . chf((float)$p['payout'])];
        $open++;
    }
    $mon = MONTHS_DE[$m] . " $y";
    $paras = [$open ? "Zeit, den Lohn für $mon abzurechnen." : "Alle Abrechnungen für $mon sind bereits erstellt."];
    if ($r['text'] !== '') $paras[] = $r['text'];
    $paras[] = 'Kurz die Stunden prüfen, dann unter «Monat» die Abrechnung erstellen – Lohnabrechnung und Zahlungsdatei kommen automatisch.';
    return send_admin_mail((string)$u['email'], ($open ? 'Erinnerung: Lohn ' : 'Erledigt: Lohn ') . "$mon abrechnen", [
        'hello' => 'Hallo ' . explode(' ', (string)$u['name'])[0],
        'paras' => $paras,
        'rows' => $rows,
        'button' => ['Jetzt abrechnen', base_url() . "/index.php?p=month&y=$y&m=$m"],
        'note' => 'Erinnerung: ' . reminder_describe($r) . '. Ändern unter Einstellungen → Erinnerungen.',
    ]);
}

/**
 * Fällige Erinnerungen senden. Fällig = Termin erreicht und höchstens 3 Tage her
 * (falls der Cronjob seltener läuft, kommt die Mail beim nächsten Lauf).
 */
function reminders_run(?DateTimeImmutable $now = null): array
{
    $now ??= new DateTimeImmutable();
    $out = [];
    foreach (reminders() as $r) {
        if (empty($r['on'])) continue;
        foreach ([0, -1] as $shift) {   // diesen und letzten Monat prüfen (Termin kurz vor Monatswechsel)
            $base = $now->modify('first day of this month')->modify("$shift month");
            $t = reminder_date($r, (int)$base->format('Y'), (int)$base->format('n'));
            if ($t > $now || $now->getTimestamp() - $t->getTimestamp() > 3 * 86400) continue;
            $flag = '_sent_rem_' . $r['id'] . '_' . $t->format('Y-m');
            if (setting($flag) !== '') continue;
            $res = reminder_send($r, $t);
            if ($res === true) set_setting($flag, date('c'));
            app_log('Erinnerung «' . reminder_describe($r) . '» ' . ($res === true ? 'gesendet' : 'fehlgeschlagen: ' . $res), 'cron');
            $out[] = 'rem ' . $r['id'] . ': ' . ($res === true ? 'gesendet' : $res);
        }
    }
    return $out;
}

/** Merkt sich, zu welchen Stunden der Cronjob läuft (für den Hinweis «stündlich») */
function cron_track_hour(): void
{
    $h = json_decode(setting('_cron_hours') ?: '{}', true) ?: [];
    $h[date('G')] = time();
    $h = array_filter($h, fn($t) => $t > time() - 2 * 86400);
    set_setting('_cron_hours', json_encode($h));
}

function cron_is_hourly(): bool
{
    $h = json_decode(setting('_cron_hours') ?: '{}', true) ?: [];
    return count(array_filter($h, fn($t) => $t > time() - 2 * 86400)) >= 12;
}

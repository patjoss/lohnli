<?php
declare(strict_types=1);

/**
 * Mailversand mit Anhängen – per SMTP (falls in den Einstellungen gesetzt)
 * oder über PHP mail() des Hostings.
 * $att = [[Dateiname, Inhalt, MIME-Typ], ...]
 */
function send_mail(string $to, string $subject, string $text, array $att = [], ?string $bcc = null, ?string $html = null): bool|string
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return 'Keine gültige Empfängeradresse';
    $from = setting('mail_from') ?: (filter_var(setting('smtp_user'), FILTER_VALIDATE_EMAIL) ? setting('smtp_user') : 'noreply@' . (parse_url(base_url(), PHP_URL_HOST) ?: 'localhost'));
    $fromName = setting('mail_from_name') ?: (setting('employer_name') ?: app_name());
    $encSubj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

    $headers = [
        'From: ' . $encName . ' <' . $from . '>',
        'Reply-To: ' . (setting('employer_email') ?: $from),
        'MIME-Version: 1.0',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(10)) . '@' . (explode('@', $from)[1] ?? 'localhost') . '>',
    ];
    $part = fn(string $type, string $content) => "Content-Type: $type; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content));

    // Inhalt: Text oder Text+HTML (multipart/alternative)
    if ($html !== null) {
        $ba = 'a' . bin2hex(random_bytes(8));
        $contentType = 'multipart/alternative; boundary="' . $ba . '"';
        $content = "--$ba\r\n" . $part('text/plain', $text) . "\r\n--$ba\r\n" . $part('text/html', $html) . "\r\n--$ba--\r\n";
    } else {
        $contentType = null;
        $content = null;
    }

    if ($att) {
        $bm = 'm' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/mixed; boundary="' . $bm . '"';
        $body = "--$bm\r\n" . ($contentType ? "Content-Type: $contentType\r\n\r\n$content" : $part('text/plain', $text)) . "\r\n";
        foreach ($att as [$name, $data, $mime]) {
            $body .= "--$bm\r\nContent-Type: $mime; name=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n"
                   . "Content-Disposition: attachment; filename=\"$name\"\r\n\r\n" . chunk_split(base64_encode($data)) . "\r\n";
        }
        $body .= "--$bm--\r\n";
    } elseif ($contentType) {
        $headers[] = 'Content-Type: ' . $contentType;
        $body = $content;
    } else {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $body = chunk_split(base64_encode($text));
    }

    $rcpts = [$to];
    if ($bcc && filter_var($bcc, FILTER_VALIDATE_EMAIL) && strcasecmp($bcc, $to) !== 0) $rcpts[] = $bcc;

    $host = trim(setting('smtp_host'));
    if ($host !== '') {
        $r = smtp_send($host, (int)setting('smtp_port'), setting('smtp_user'), setting('smtp_pass'), $from, $rcpts,
            "To: $to\r\nSubject: $encSubj\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body);
    } else {
        if ($bcc && count($rcpts) > 1) $headers[] = 'Bcc: ' . $bcc;
        $r = @mail($to, $encSubj, $body, implode("\r\n", $headers), '-f' . $from) ? true : 'mail() fehlgeschlagen';
    }
    app_log('Mail an ' . implode(', ', $rcpts) . " «{$subject}»: " . ($r === true ? 'ok' : $r), current_user()['name'] ?? 'System');
    return $r;
}

function smtp_send(string $host, int $port, string $user, string $pass, string $from, array $rcpts, string $data): bool|string
{
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) return "SMTP-Verbindung fehlgeschlagen: $errstr";
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $out;
    };
    $cmd = function (string $c, array $ok) use ($fp, $read): string {
        if ($c !== '') fwrite($fp, $c . "\r\n");
        $r = $read();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException(trim(($c && !str_starts_with($c, 'AUTH') ? $c . ' → ' : '') . $r));
        return $r;
    };
    try {
        $cmd('', [220]);
        $me = gethostname() ?: 'localhost';
        $ehlo = $cmd("EHLO $me", [250]);
        $tls = $port === 465;
        if (!$tls && ($port === 587 || stripos($ehlo, 'STARTTLS') !== false)) {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('STARTTLS fehlgeschlagen');
            $cmd("EHLO $me", [250]);
            $tls = true;
        }
        if ($user !== '' && !$tls) throw new RuntimeException('Der SMTP-Server bietet keine Verschlüsselung an – Passwort wird nicht unverschlüsselt gesendet. Bitte Port 465 oder 587 verwenden.');
        if ($user !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($user), [334]);
            $cmd(base64_encode($pass), [235]);
        }
        $cmd("MAIL FROM:<$from>", [250]);
        foreach ($rcpts as $r) $cmd("RCPT TO:<$r>", [250, 251]);
        $cmd('DATA', [354]);
        $data = preg_replace('/^\./m', '..', $data);
        $cmd($data . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
        return true;
    } catch (Throwable $e) {
        fclose($fp);
        return 'SMTP: ' . $e->getMessage();
    }
}

// ---------------------------------------------------------------- Mailtexte
require_once __DIR__ . '/mail_templates.php';

/** Lohnabrechnung an die Person (in ihrer Sprache, mit PDF und Dank) */
function payslip_mail_content(array $e, array $row): array
{
    $m = (int)$row['month']; $y = (int)$row['year'];
    $lang = lang_ok($e['emp_lang']);
    $T = tr($lang);
    $d = json_decode($row['data'], true) ?: [];
    $v = ['name' => emp_first($e), 'monat' => month_name($m, $lang), 'jahr' => $y];
    $subject = fill($T['m_slip_subj'], $v);
    $o = [
        'lang' => $lang, 'accent' => $e['color'],
        'preheader' => fill($T['m_slip_pre'], $v + ['betrag' => 'CHF ' . chf((float)$row['payout'])]),
        'title' => $subject,
        'hello' => fill($T['m_hello'], $v),
        'paras' => [fill($T['m_slip_intro'], $v)],
        'rows' => [
            [$T['m_l_hours'], hrs((float)$row['hours']) . ' ' . $T['h']],
            [$T['m_l_visits'], (string)(int)($d['visits'] ?? count($d['entries'] ?? []))],
            [$T['m_l_date'], fmt_date($row['pay_date'])],
        ],
        'total' => [$T['m_l_pay'], 'CHF ' . chf((float)$row['payout'])],
        'thanks' => fill($T['m_slip_thanks'], $v),
        'button' => [$T['m_btn'], emp_url($e)],
        'regards' => $T['m_regards'],
        'signature' => mail_signature($lang),
    ];
    return [$subject, $o];
}

function mail_payslip(array $row, ?array $painAtt = null): bool|string
{
    require_once __DIR__ . '/documents.php';
    $e = employee((int)$row['employee_id']);
    if (!$e) return 'Person nicht gefunden';
    [$subject, $o] = payslip_mail_content($e, $row);
    [$html, $text] = mail_build($o);
    $pdf = payslip_pdf(payslip_data_full($row), $row);
    $name = sprintf('Lohnabrechnung_%04d-%02d_%s.pdf', $row['year'], $row['month'], preg_replace('/[^A-Za-z0-9]+/', '', emp_first($e)));
    $report = setting('mail_admin_report') !== '0';
    $bcc = !$report && setting('mail_bcc_admin') === '1' ? setting('employer_email') : null;
    $r = send_mail($e['emp_email'], $subject, $text, [[$name, $pdf, 'application/pdf']], $bcc, $html);
    if ($r === true) {
        db()->prepare('UPDATE payslips SET emailed_at=? WHERE id=?')->execute([date('c'), $row['id']]);
        if ($report) payslip_admin_report($row, $e, [$name, $pdf, 'application/pdf'], $painAtt);
    }
    return $r;
}

/** Inhalt des Admin-Berichts [Betreff, Mail-Optionen] – auch für die Vorschau */
function admin_report_content(array $row, array $e, string $first, bool $withPain): array
{
    $d = json_decode((string)$row['data'], true) ?: [];
    $y = (int)$row['year']; $m = (int)$row['month'];
    $c = fn($v) => 'CHF ' . chf((float)$v);
    $rows = [
        ['Person', $e['emp_name']],
        ['Lohnperiode', MONTHS_DE[$m] . " $y"],
        ['Arbeitsstunden', hrs((float)$row['hours']) . ' Std.' . (isset($d['visits']) ? ' · ' . (int)$d['visits'] . ' Einsätze' : '')],
    ];
    if (!empty($d['abs_hours'])) $rows[] = ['Absenzen bezahlt', hrs((float)$d['abs_hours']) . ' Std. · ' . $c($d['abs_pay'] ?? 0)];
    $rows[] = ['Bruttolohn', $c($row['gross'] ?? 0)];
    foreach ([['AHV/IV/EO', 'ahv'], ['ALV', 'alv'], ['NBU', 'nbu'], ['Steuerabzug', 'tax']] as [$l, $k]) if ((float)($row[$k] ?? 0) != 0.0) $rows[] = [$l, '− ' . $c($row[$k])];
    if (!empty($d['other_ded'])) $rows[] = ['Weitere Abzüge', '− ' . $c($d['other_ded'])];
    $rows[] = ['Nettolohn', $c($row['net'] ?? 0)];
    if ((float)($row['spesen'] ?? 0) != 0.0) $rows[] = ['Spesen', '+ ' . $c($row['spesen'])];
    $rows[] = ['Zahltag', fmt_date((string)($row['pay_date'] ?? ''))];
    $rows[] = ['Konto', iban_fmt((string)($d['employee']['emp_iban'] ?? $e['emp_iban']))];
    $rows[] = ['Arbeitgeberbeiträge (ca.)', $c($row['ag_total'] ?? 0)];
    $rows[] = ['Versendet an', $e['emp_email'] ?: '–'];
    $t = year_totals($y, (int)$e['id']);
    $rows[] = ["Jahr $y bisher", $c($t['gross']) . ' brutto · ' . $c($t['payout']) . ' ausbezahlt'];
    $open = $withPain || !empty($row['pain_at']) ? '' : 'Die Zahlungsdatei fürs E-Banking ist noch nicht erstellt.';
    $subject = 'Lohnabrechnung ' . emp_first($e) . ' ' . MONTHS_DE[$m] . " $y versendet – " . $c($row['payout'] ?? 0);
    return [$subject, [
        'accent' => $e['color'],
        'hello' => "Hallo $first",
        'paras' => ['Die Lohnabrechnung ' . MONTHS_DE[$m] . " $y wurde an " . emp_first($e) . ' versendet. Zusammenfassung:'],
        'rows' => $rows,
        'total' => ['Auszahlung', $c($row['payout'] ?? 0)],
        'note' => $withPain ? 'Im Anhang: Lohnabrechnung (PDF) und Zahlungsdatei fürs E-Banking (eBanking → Zahlungen → Datei hochladen).' : $open,
        'button' => [$open ? 'Zahlungsdatei erstellen' : 'Monat öffnen', base_url() . "/index.php?p=month&e={$e['id']}&y=$y&m=$m"],
    ]];
}

/** Bericht mit Zusammenfassung an alle Admins, nachdem eine Lohnabrechnung versendet wurde (Zahlungsdatei nur an die erstellende Person) */
function payslip_admin_report(array $row, array $e, array $att, ?array $painAtt = null): void
{
    // Zahlungsdatei nur im Bericht an die Person, die die Abrechnung erstellt
    $me = $painAtt ? creator_email() : null;
    $sent = admin_emails();
    foreach ($sent as $to => $first) {
        $withPain = $me !== null && $to === $me;
        [$subject, $o] = admin_report_content($row, $e, $first, $withPain);
        send_admin_mail($to, $subject, $o, $withPain ? [$att, $painAtt] : [$att]);
    }
    app_log('Bericht zur Lohnabrechnung ' . emp_first($e) . " {$row['month']}/{$row['year']} an " . count($sent) . ' Admin(s) gesendet');
}

/** Erinnerung an die Person, Stunden zu prüfen */
function mail_reminder(array $e, int $y, int $m, float $hours): bool|string
{
    $lang = lang_ok($e['emp_lang']);
    $T = tr($lang);
    $v = ['name' => emp_first($e), 'monat' => month_name($m, $lang), 'jahr' => $y];
    $subject = fill($T['m_rem_subj'], $v);
    [$html, $text] = mail_build([
        'lang' => $lang, 'accent' => $e['color'], 'preheader' => fill($T['m_rem_intro'], $v), 'title' => $subject,
        'hello' => fill($T['m_hello'], $v), 'paras' => [fill($T['m_rem_intro'], $v)],
        'total' => [$T['m_rem_sofar'], hrs($hours) . ' ' . $T['h']],
        'button' => [$T['m_rem_btn'], emp_url($e)],
        'regards' => $T['m_regards'], 'signature' => mail_signature($lang),
    ]);
    return send_mail($e['emp_email'], $subject, $text, [], null, $html);
}

/** Entscheid über eingereichte Spesen an die Person (in ihrer Sprache) */
function mail_exp_decision(array $e, array $en, bool $ok, string $reason = ''): bool|string
{
    if (!$e['emp_email']) return 'keine E-Mail-Adresse';
    $lang = lang_ok($e['emp_lang']);
    $T = tr($lang);
    $v = ['name' => emp_first($e), 'datum' => fmt_date($en['date']), 'betrag' => chf((float)$en['expense']),
          'wofuer' => $en['expense_note'] ?: $T['exp'], 'monat' => month_name((int)substr($en['date'], 5, 2), $lang) . ' ' . substr($en['date'], 0, 4)];
    $subject = fill($T[$ok ? 'm_exp_ok_subj' : 'm_exp_no_subj'], $v);
    $paras = [fill($T[$ok ? 'm_exp_ok' : 'm_exp_no'], $v)];
    if (!$ok) $paras[] = $T['m_exp_fix'];
    [$html, $text] = mail_build([
        'lang' => $lang, 'accent' => $e['color'], 'preheader' => $subject, 'title' => $subject,
        'hello' => fill($T['m_hello'], $v), 'paras' => $paras,
        'rows' => !$ok && $reason !== '' ? [[$T['m_exp_reason'], $reason]] : [],
        'button' => [$T['m_btn'], emp_url($e)],
        'regards' => $T['m_regards'], 'signature' => mail_signature($lang),
    ]);
    return send_mail($e['emp_email'], $subject, $text, [], null, $html);
}

/** Persönlichen Link zur Erfassungsseite an die Person (oder eine andere Adresse) senden */
function mail_emp_link(array $e, string $to, ?string $lang = null): bool|string
{
    $lang = lang_ok($lang ?: $e['emp_lang']);
    $T = tr($lang);
    $v = ['name' => emp_first($e)];
    $subject = $T['m_link_subj'];
    [$html, $text] = mail_build([
        'lang' => $lang, 'accent' => $e['color'], 'preheader' => $subject, 'title' => $subject,
        'hello' => fill($T['m_hello'], $v), 'paras' => [$T['m_link_intro'], $T['m_link_tip']],
        'button' => [$T['m_link_btn'], emp_url($e, $lang)],
        'regards' => $T['m_regards'], 'signature' => mail_signature($lang),
    ]);
    return send_mail($to, $subject, $text, [], null, $html);
}

/** Lohnausweis an die Person (mit Dank für das ganze Jahr) */
function la_mail_content(array $e, int $y): array
{
    $lang = lang_ok($e['emp_lang']);
    $T = tr($lang);
    $t = year_totals($y, $e['id']);
    $z9 = $t['ahv'] + $t['alv'] + $t['nbu'];
    $v = ['name' => emp_first($e), 'jahr' => $y];
    $subject = fill($T['m_la_subj'], $v);
    return [$subject, [
        'lang' => $lang, 'accent' => $e['color'], 'preheader' => fill($T['m_la_intro'], $v), 'title' => $subject,
        'hello' => fill($T['m_hello'], $v),
        'paras' => [fill($T['m_la_intro'], $v)],
        'rows' => [[$T['m_la_hours'], hrs($t['hours']) . ' ' . $T['h']], [$T['m_la_gross'], 'CHF ' . chf($t['gross'])]],
        'total' => [$T['m_la_net'], 'CHF ' . chf($t['gross'] - $z9)],
        'thanks' => fill($T['m_la_thanks'], $v),
        'button' => [$T['m_btn'], emp_url($e)],
        'regards' => $T['m_regards'], 'signature' => mail_signature($lang),
    ]];
}

function mail_lohnausweis(array $e, int $y): bool|string
{
    require_once __DIR__ . '/documents.php';
    [$subject, $o] = la_mail_content($e, $y);
    [$html, $text] = mail_build($o);
    $name = sprintf('Lohnausweis_%d_%s.pdf', $y, preg_replace('/[^A-Za-z0-9]+/', '', emp_first($e)));
    $bcc = setting('mail_bcc_admin') === '1' ? setting('employer_email') : null;
    $r = send_mail($e['emp_email'], $subject, $text, [[$name, la_pdf($e, $y), 'application/pdf']], $bcc, $html);
    if ($r === true) { set_setting("_la_sent_{$e['id']}_$y", date('c')); app_log("Lohnausweis $y an " . emp_first($e) . ' versendet'); }
    return $r;
}

function mail_invite(array $user, string $token, string $by): bool|string
{
    $link = base_url() . '/index.php?a=invite&t=' . $token;
    return send_admin_mail($user['email'], 'Einladung zur Lohn-App', [
        'hello' => 'Hallo ' . $user['name'],
        'paras' => ["$by hat dich als Admin für die Lohn-App von " . setting('employer_name') . ' eingeladen.',
                    'Über den Knopf legst du dein Passwort fest. Danach kannst du zusätzlich einen Passkey (Face ID, Fingerabdruck) einrichten.'],
        'button' => ['Passwort festlegen', $link],
        'note' => 'Der Link ist 7 Tage gültig.',
    ]);
}

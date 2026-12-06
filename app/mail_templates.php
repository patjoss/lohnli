<?php
declare(strict_types=1);

/**
 * HTML-Mails im Stil der App (inline-CSS, Tabellen-Layout für alle Mailprogramme)
 * plus passende Textversion.
 *
 * $o = [
 *   'lang' => 'de', 'accent' => '#0f766e', 'preheader' => '…', 'title' => '…',
 *   'hello' => '…', 'paras' => ['…'], 'rows' => [[Label, Wert], …], 'total' => [Label, Wert],
 *   'button' => [Text, URL], 'thanks' => '…', 'regards' => '…', 'signature' => '…', 'note' => '…'
 * ]
 * Rückgabe: [html, text]
 */
function mail_build(array $o): array
{
    $lang = lang_ok($o['lang'] ?? 'de');
    $acc = preg_match('/^#[0-9a-f]{6}$/i', $o['accent'] ?? '') ? $o['accent'] : '#0f766e';
    $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $nl = fn($s) => nl2br($e($s));
    $font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;";
    $employer = setting('employer_name');
    $footer = sprintf(['de' => 'Automatisch versendet von «%s» –', 'en' => 'Sent automatically by «%s» –', 'fr' => 'Envoyé automatiquement par «%s» –', 'it' => 'Inviato automaticamente da «%s» –', 'es' => 'Enviado automáticamente por «%s» –', 'pt' => 'Enviado automaticamente por «%s» –'][$lang], app_name());

    $h = '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<meta name="color-scheme" content="light"><title>' . $e($o['title'] ?? '') . '</title></head>'
       . '<body style="margin:0;padding:0;background:#f1f5f4;' . $font . '">'
       . '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . $e($o['preheader'] ?? '') . '</div>'
       . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f4;padding:28px 12px"><tr><td align="center">'
       . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px">'
       // Kopf
       . '<tr><td style="padding:0 6px 14px;' . $font . 'font-size:13px;color:#64748b">'
       . '<span style="display:inline-block;width:26px;height:26px;border-radius:8px;background:' . $acc . ';color:#fff;text-align:center;line-height:26px;font-weight:700;font-size:14px;vertical-align:middle">&#10022;</span>'
       . '&nbsp; <b style="color:#0f172a;vertical-align:middle">' . $e($employer) . '</b></td></tr>'
       // Karte
       . '<tr><td style="background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 2px 12px rgba(15,23,42,.06)">'
       . '<div style="height:6px;background:' . $acc . ';border-radius:18px 18px 0 0"></div>'
       . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="padding:30px 32px 10px;' . $font . 'color:#0f172a">';
    if (!empty($o['title'])) $h .= '<h1 style="margin:0 0 18px;font-size:23px;line-height:1.25;letter-spacing:-.02em;color:#0f172a">' . $e($o['title']) . '</h1>';
    if (!empty($o['hello'])) $h .= '<p style="margin:0 0 14px;font-size:16px;line-height:1.55">' . $e($o['hello']) . '</p>';
    foreach ($o['paras'] ?? [] as $p) $h .= '<p style="margin:0 0 14px;font-size:15.5px;line-height:1.6;color:#334155">' . $nl($p) . '</p>';

    if (!empty($o['rows']) || !empty($o['total'])) {
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:10px 0 22px;background:#f8fafc;border-radius:14px">';
        foreach ($o['rows'] ?? [] as [$l, $v]) {
            $h .= '<tr><td style="padding:11px 18px;border-bottom:1px solid #e2e8f0;font-size:14px;color:#64748b">' . $e($l) . '</td>'
                . '<td align="right" style="padding:11px 18px;border-bottom:1px solid #e2e8f0;font-size:15px;font-weight:600;color:#0f172a">' . $e($v) . '</td></tr>';
        }
        if (!empty($o['total'])) {
            [$l, $v] = $o['total'];
            $h .= '<tr><td style="padding:16px 18px;font-size:15px;font-weight:700;color:' . $acc . '">' . $e($l) . '</td>'
                . '<td align="right" style="padding:16px 18px;font-size:22px;font-weight:800;color:' . $acc . ';letter-spacing:-.02em">' . $e($v) . '</td></tr>';
        }
        $h .= '</table>';
    }
    if (!empty($o['thanks'])) {
        $h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 22px"><tr>'
            . '<td style="padding:16px 18px;border-radius:14px;background:' . $acc . '14;border-left:4px solid ' . $acc . ';font-size:15.5px;line-height:1.6;color:#0f172a">'
            . '<span style="font-size:20px">&#128591;</span>&nbsp; ' . $nl($o['thanks']) . '</td></tr></table>';
    }
    if (!empty($o['button'])) {
        [$bt, $bu] = $o['button'];
        $h .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:6px 0 24px"><tr><td style="border-radius:12px;background:' . $acc . '">'
            . '<a href="' . $e($bu) . '" style="display:inline-block;padding:13px 24px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:12px">' . $e($bt) . ' &rarr;</a></td></tr></table>';
    }
    if (!empty($o['note'])) $h .= '<p style="margin:0 0 16px;font-size:13px;line-height:1.55;color:#64748b">' . $nl($o['note']) . '</p>';
    if (!empty($o['regards'])) {
        $h .= '<p style="margin:8px 0 26px;font-size:15.5px;line-height:1.6;color:#334155">' . $e($o['regards']) . '<br>'
            . '<b style="color:#0f172a;font-size:16px">' . $e($o['signature'] ?? '') . '</b></p>';
    }
    $h .= '</td></tr></table></td></tr>'
       . '<tr><td align="center" style="padding:18px 10px;' . $font . 'font-size:12px;line-height:1.5;color:#94a3b8">'
       . $e($footer . ' ' . $employer) . '<br>' . $e(setting('employer_street') . ', ' . setting('employer_zip') . ' ' . setting('employer_city')) . '</td></tr>'
       . '</table></td></tr></table></body></html>';

    // Textversion
    $t = [];
    if (!empty($o['hello'])) $t[] = $o['hello'];
    foreach ($o['paras'] ?? [] as $p) $t[] = $p;
    if (!empty($o['rows']) || !empty($o['total'])) {
        $r = [];
        foreach ($o['rows'] ?? [] as [$l, $v]) $r[] = "$l: $v";
        if (!empty($o['total'])) $r[] = $o['total'][0] . ': ' . $o['total'][1];
        $t[] = implode("\n", $r);
    }
    if (!empty($o['thanks'])) $t[] = $o['thanks'];
    if (!empty($o['button'])) $t[] = $o['button'][0] . ":\n" . $o['button'][1];
    if (!empty($o['note'])) $t[] = $o['note'];
    if (!empty($o['regards'])) $t[] = $o['regards'] . "\n" . ($o['signature'] ?? '');
    return [$h, implode("\n\n", $t) . "\n"];
}

/** Grussformel-Name in der Sprache der Mail («Anna und Marco» → «Anna and Marco») */
function mail_signature(string $lang): string
{
    $s = trim(setting('mail_signature')) ?: setting('employer_name');
    $and = ['de' => ' und ', 'en' => ' and ', 'fr' => ' et ', 'it' => ' e ', 'es' => ' y ', 'pt' => ' e '][lang_ok($lang)];
    return preg_replace('/\s+(und|and|e|&)\s+/u', $and, $s);
}

/** Admin-Mail (Deutsch) im gleichen Stil versenden */
function send_admin_mail(string $to, string $subject, array $o, array $att = []): bool|string
{
    [$html, $text] = mail_build($o + ['lang' => 'de', 'title' => $subject, 'preheader' => $subject]);
    return send_mail($to, $subject, $text, $att, null, $html);
}

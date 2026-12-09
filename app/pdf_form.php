<?php
declare(strict_types=1);

/**
 * Ausfüllen eines bestehenden PDF-Formulars (AcroForm) per inkrementellem Update.
 * Setzt /V und erzeugt passende Darstellungen (/AP), damit das Ergebnis in jedem
 * Viewer und beim Drucken gleich aussieht. Felder bleiben bearbeitbar.
 *
 * $fields = name => [obj, rect, q, onState|null, multiline]
 * $values = name => string (Text) | true (Kreuz)
 * $fontRef = Objektnummer der Schrift aus dem Formular (WinAnsi), $fontName z. B. 'Arial'
 */
function pdf_fill_form(string $template, array $fields, array $values, int $fontRef, string $fontName = 'Arial', float $size = 9): string
{
    $pdf = (string)file_get_contents($template);
    if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf, $m)) throw new RuntimeException('Formular: startxref nicht gefunden.');
    $prevXref = (int)$m[1];
    preg_match_all('/trailer\s*<<(.*?)>>\s*startxref/s', $pdf, $tm);
    $trailer = end($tm[1]) ?: '';
    preg_match('/\/Size\s+(\d+)/', $trailer, $sm);
    $next = (int)($sm[1] ?? 0);
    $root = preg_match('/\/Root\s+(\d+ \d+ R)/', $trailer, $rm) ? $rm[1] : '1 0 R';
    $info = preg_match('/\/Info\s+(\d+ \d+ R)/', $trailer, $im) ? ' /Info ' . $im[1] : '';
    $id = preg_match('/\/ID\s*(\[[^\]]*\])/', $trailer, $idm) ? ' /ID ' . $idm[1] : '';

    $metrics = require __DIR__ . '/metrics.php';
    $enc = function (string $s): string {
        $s = str_replace(['’', '–', '—'], ["'", '-', '-'], $s);
        $s = (string)@iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ''], $s);
    };
    $width = function (string $s, float $sz) use ($metrics): float {
        $s = (string)@iconv('UTF-8', 'Windows-1252//TRANSLIT', str_replace('’', "'", $s));
        $w = 0; for ($i = 0, $n = strlen($s); $i < $n; $i++) $w += $metrics['Helvetica'][ord($s[$i])];
        return $w * $sz / 1000;
    };
    $pdfName = fn(string $n) => '/' . preg_replace_callback('/[^!-~]|[#\/()<>\[\]{}%]/', fn($c) => implode('', array_map(fn($b) => sprintf('#%02X', ord($b)), str_split($c[0]))), ltrim($n, '/'));

    $out = '';
    $offsets = [];
    $base = strlen($pdf) + 1;
    $add = function (int $num, string $body) use (&$out, &$offsets, $base) {
        $offsets[$num] = $base + strlen($out);
        $out .= "$num 0 obj\n$body\nendobj\n";
    };

    foreach ($values as $name => $val) {
        if (!isset($fields[$name]) || $val === null || $val === '' || $val === false) continue;
        [$obj, $rect, $q, $on, $multi] = $fields[$name];
        $fs = (float)($fields[$name][5] ?? $size);
        if (!preg_match('/(?<!\d)' . $obj . ' 0 obj(.*?)endobj/s', $pdf, $om)) continue;
        $dict = trim($om[1]);
        $dict = preg_replace('/\/V\s*(\([^)]*\)|\/\S+)\s*/', '', $dict);   // alten Wert entfernen
        if ($on !== null) {                                                  // Ankreuzfeld
            $state = $pdfName($on);
            $dict = preg_replace('/\/AS\s*\/\S+/', '/AS ' . $state, $dict);
            $dict = preg_replace('/>>\s*$/', '/V ' . $state . "\n>>", $dict);
            $add($obj, $dict);
            continue;
        }
        $w = $rect[2] - $rect[0]; $h = $rect[3] - $rect[1];
        $lines = $multi ? explode("\n", (string)$val) : [str_replace("\n", ' ', (string)$val)];
        // Text bei Bedarf verkleinern, damit er ins Feld passt
        foreach ($lines as $ln) while ($fs > 6 && $width($ln, $fs) > $w - 4) $fs -= 0.5;
        $ops = "/Tx BMC q 1 1 " . round($w - 2, 2) . ' ' . round($h - 2, 2) . " re W n BT /$fontName $fs Tf 0 g ";
        $lead = $fs * 1.18;
        foreach ($lines as $i => $ln) {
            $x = $q === 2 ? max(2, $w - 2 - $width($ln, $fs)) : 2;
            $y = $multi ? $h - 2 - $fs * 0.9 - $i * $lead : ($h - $fs * 0.72) / 2;
            $ops .= sprintf('1 0 0 1 %.2F %.2F Tm (%s) Tj ', $x, $y, $enc($ln));
        }
        $ops .= "ET Q EMC";
        $apNum = $next++;
        $add($apNum, "<< /Type /XObject /Subtype /Form /BBox [0 0 " . round($w, 3) . ' ' . round($h, 3) . "] /Resources << /Font << /$fontName $fontRef 0 R >> >> /Length " . strlen($ops) . " >>\nstream\n$ops\nendstream");
        $valStr = '(' . $enc((string)$val) . ')';
        if ($multi) $valStr = '(' . str_replace("\n", '\\r', implode("\n", array_map($enc, $lines))) . ')';
        $dict = preg_replace('/\/AP\s*<<\s*\/N\s+\d+ \d+ R\s*>>/', '', $dict);
        // ausgefülltes Feld sichtbar machen (Flag «hidden» entfernen)
        $dict = preg_replace_callback('/\/F\s+(\d+)(?!\s+\d+\s+R)(?=\s)/', fn($fm) => '/F ' . ((int)$fm[1] & ~2), $dict);
        $dict = preg_replace('/>>\s*$/', "/AP << /N $apNum 0 R >>\n/V $valStr\n>>", $dict);
        $add($obj, $dict);
    }

    ksort($offsets);
    $xrefPos = $base + strlen($out);
    $x = "xref\n0 1\n0000000000 65535 f \n";
    foreach ($offsets as $num => $off) $x .= "$num 1\n" . sprintf('%010d 00000 n ', $off) . "\n";
    $x .= "trailer\n<< /Size $next /Root $root$info$id /Prev $prevXref >>\nstartxref\n$xrefPos\n%%EOF\n";
    return $pdf . "\n" . $out . $x;
}

/** Lohnausweis im amtlichen Formular 11 ausfüllen */
function la_official_pdf(array $e, int $y, ?string $issueDate = null): ?string
{
    $e = emp_at($e, $y, 12);
    $tpl = __DIR__ . '/assets/form11.pdf';
    if (!is_file($tpl)) return null;
    $s = all_settings();
    $t = year_totals($y, $e['id']);
    // Formular verlangt ganze Frankenbeträge; Nettolohn aus den gerundeten Werten
    $gross = round($t['gross']);
    $z9 = round($t['ahv'] + $t['alv'] + $t['nbu']);
    $net = $gross - $z9;
    $from = $t['from'] ? sprintf('01.%02d.%d', $t['from'], $y) : '';
    $to = $t['to'] ? sprintf('%02d.%02d.%d', last_day($y, $t['to']), $t['to'], $y) : '';
    if ($e['emp_entry'] && substr($e['emp_entry'], 0, 4) == $y) $from = fmt_date($e['emp_entry']);
    if ($e['emp_exit'] && substr($e['emp_exit'], 0, 4) == $y) $to = fmt_date($e['emp_exit']);
    $n = fn(float $v) => abs($v) < 0.5 ? '' : number_format(round($v), 0, '.', "'");
    $remark = trim(($e['emp_grade'] ? number_format((float)$e['emp_grade'], 2, '.', '') . '%-Stelle. ' : '')
        . ($t['tax'] > 0 ? 'Steuer im vereinfachten Abrechnungsverfahren abgerechnet (CHF ' . number_format($t['tax'], 2, '.', "'") . ').' : ''));
    $values = [
        'OptionKreuzOhneRahmen_A' => true,
        'AHVLinks_C' => $e['emp_ahv'],
        'TextLinks_C-GebDatum' => fmt_date($e['emp_birth']),
        'TextLinks_D' => (string)$y,
        'TextLinks_E-von' => $from,
        'TextLinks_E-bis' => $to,
        'TextMehrzeiligLinks_Empfaenger' => $e['emp_name'] . "\n" . $e['emp_street'] . "\n" . trim($e['emp_zip'] . ' ' . $e['emp_city']),
        'DezZahlNull_1' => $n($gross),
        'DezZahlNull_8' => $n($gross),
        'DezZahlNull_9' => $n($z9),
        'DezZahlNull_11' => $n($net),
        'TextLinks_13_1_2-Art' => $t['spesen'] >= 0.5 ? 'Auslagen / Fahrspesen' : '',
        'DezZahlNull_13_1_2' => $n($t['spesen']),
        'TextLinks_15_1' => mb_substr($remark, 0, 95),
        'TextLinks_15_2' => mb_strlen($remark) > 95 ? mb_substr($remark, 95, 95) : '',
        'TextLinks_I' => $s['employer_city'] . ', ' . fmt_date($issueDate ?: date('Y-m-d')),
        'TextMehrzeiligLinks_Bestaetigung' => $s['employer_name'] . "\n" . $s['employer_street'] . "\n" . $s['employer_zip'] . ' ' . $s['employer_city'] . ($s['employer_phone'] ? "\nTel. " . $s['employer_phone'] : ''),
    ];
    return pdf_fill_form($tpl, require __DIR__ . '/form11_fields.php', $values, 253, 'Arial');
}

/** SVA-Lohndeklaration: vereinfachtes Verfahren = Formular mit Steuerabzug ausfüllen, ordentlich = eigene Lohnbescheinigung */
function sva_pdf(int $y): string
{
    if (sva_ordinary($y)) return sva_ord_pdf($y);
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    $tpl = __DIR__ . '/assets/sva_ld_steuerabzug.pdf';
    $s = all_settings();
    $u = current_user();
    $n = fn(float $v) => number_format($v, 2, '.', "'");
    $rows = [];
    foreach (employees() as $e) {
        $t = year_totals($y, $e['id']);
        if ($t['gross'] <= 0) continue;
        $e = emp_at($e, $y, $t['to'] ?: 12);
        $rows[] = [$e, $t];
    }
    usort($rows, fn($a, $b) => strcmp(emp_last($a[0]), emp_last($b[0])));
    $iban = strtoupper(preg_replace('/\s+/', '', $s['employer_iban']));
    $v = [
        'abrechnungsnummer' => $s['sva_member_no'],
        'firmenadresse' => $s['employer_name'] . ', ' . $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city'],
        'Lohnauszahlung1' => $rows ? true : null,
        'Lohnauszahlung2' => $rows ? null : true,
        'name unfallversicherung' => $s['uvg_insurer'],
        'Zahlungsverbindung_Rückzahlung' => $s['employer_name'],
        'IBAN_Nr' => $iban !== '' ? trim(chunk_split(substr($iban, 2), 4, ' ')) : '',
        'Kontakt_Name_Vorname' => $u['name'] ?? '',
        'Kontakt_Email_Adresse' => $s['employer_email'] ?: ($u['email'] ?? ''),
        'Kontakt_Telefon' => $s['employer_phone'],
        'ort_datum' => $s['employer_city'] . ', ' . date('d.m.Y'),
    ];
    $tot = 0.0;
    foreach (array_slice($rows, 0, 6) as $i => [$e, $t]) {
        $k = '.0.' . $i;
        $from = $t['from']; $to = $t['to'];
        if ($e['emp_entry'] && substr($e['emp_entry'], 0, 4) == $y) $from = (int)substr($e['emp_entry'], 5, 2);
        if ($e['emp_exit'] && substr($e['emp_exit'], 0, 4) == $y) $to = (int)substr($e['emp_exit'], 5, 2);
        $v["Name$k"] = emp_last($e);
        $v["Vorname$k"] = emp_firstnames($e);
        $v["StrasseHausnummer$k"] = $e['emp_street'];
        $v["PLZOrt$k"] = trim($e['emp_zip'] . ' ' . $e['emp_city']);
        $v["Kanton$k"] = strtoupper($e['emp_canton'] ?: 'ZH');
        // «756.» ist vorgedruckt
        $v["AHVnr$k"] = '        ' . preg_replace('/^756\.?/', '', trim($e['emp_ahv']));
        $v["Geburtsdatum$k"] = fmt_date($e['emp_birth']);
        $v["Von$k"] = sprintf('%02d', $from ?: 1);
        $v["Bis$k"] = sprintf('%02d', $to ?: 12);
        $v["Pflichtig$k"] = $n($t['gross']);
        $v["Steuer$k"] = $n($t['gross']);
        $tot += $t['gross'];
    }
    if ($rows) {
        $v['TotalPflichtig.0'] = $n($tot);
        $v['TotalFAK.0'] = $n($tot);
        $v['TotalALV.0Manuelle Eingabe'] = $n($tot);
        $v['TotalSteuer.0'] = $n($tot);
    }
    if (count($rows) > 6) $v['bemerkung1'] = 'Weitere Mitarbeitende auf Beiblatt';
    return pdf_fill_form($tpl, require __DIR__ . '/sva_fields.php', $v, 299, 'Helv', 10);
}

/**
 * Lohnbescheinigung im ordentlichen Verfahren: AHV-, ALV- und FAK-Löhne pro Person, dazu Akontobeiträge und Saldo.
 * Die SVA hat dafür kein ausfüllbares Formular – die Werte werden in AHVeasy eingetragen, das PDF dient als Beleg.
 */
function sva_ord_pdf(int $y): string
{
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    require_once __DIR__ . '/pdf_style.php';
    $s = all_settings();
    $canton = strtoupper(trim((string)($s['employer_canton'] ?? '')) ?: 'ZH');
    $alvMax = (float)sv_reference($y)['alv_max'];
    $all = year_totals($y);
    $rows = []; $tot = ['ahv' => 0.0, 'alv' => 0.0];
    $list = [];
    foreach (employees() as $e) {
        $t = year_totals($y, $e['id']);
        if ($t['gross'] <= 0) continue;
        $list[] = [emp_at($e, $y, $t['to'] ?: 12), $t];
    }
    usort($list, fn($a, $b) => strcmp(emp_last($a[0]), emp_last($b[0])));
    foreach ($list as [$e, $t]) {
        $from = $t['from'] ?: 1; $to = $t['to'] ?: 12;
        if ($e['emp_entry'] && substr($e['emp_entry'], 0, 4) == $y) $from = (int)substr($e['emp_entry'], 5, 2);
        if ($e['emp_exit'] && substr($e['emp_exit'], 0, 4) == $y) $to = (int)substr($e['emp_exit'], 5, 2);
        $ahv = ($e['ahv_exempt'] ?? '0') === '1' ? 0.0 : $t['gross'];
        $alv = min($ahv, $alvMax);
        $tot['ahv'] += $ahv; $tot['alv'] += $alv;
        $rows[] = [emp_last($e) . ' ' . emp_firstnames($e), trim((string)$e['emp_ahv']), fmt_date($e['emp_birth']), sprintf('%02d–%02d', $from, $to), pdf_num($ahv), pdf_num($alv), pdf_num($ahv)];
    }
    $rows[] = ['_total' => ['Total', '', '', '', pdf_num($tot['ahv']), pdf_num($tot['alv']), pdf_num($tot['ahv'])]];

    $p = new MiniPdf();
    $p->title = "Lohnbescheinigung $y";
    $p->addPage();
    $yy = pdf_head($p, $s, 'SVA Zürich', "Lohnbescheinigung $y",
        $s['employer_name'] . ', ' . $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city'],
        'Abrechnungs-Nr. ' . $s['sva_member_no'] . '  ·  ordentliches Verfahren  ·  Arbeitsort ' . $canton);
    $yy = pdf_section($p, $yy, 'Löhne pro Person', 'Beträge in CHF');
    pdf_table($p, $yy, [['Name', 44, 'L'], ['AHV-Nr.', 32, 'L'], ['Geburt', 20, 'L'], ['Monate', 16, 'L'], ['AHV-Lohn', 20, 'R'], ['ALV-Lohn', 20, 'R'], ['FAK ' . $canton, 20, 'R']],
        $rows, ['size' => 8.4, 'rowh' => 6.2]);
    $yy += 6;
    $exp = sva_expected($all); $ak = sva_akonto_total($y);
    $cw = (PDF_W - 5) / 2;
    $left = [
        ['AHV/IV/EO Arbeitnehmer + Arbeitgeber', 'CHF ' . pdf_num($all['ahv'] + $all['ag']['ahv'])],
        ['ALV Arbeitnehmer + Arbeitgeber', 'CHF ' . pdf_num($all['alv'] + $all['ag']['alv'])],
        ['Verwaltungskosten', 'CHF ' . pdf_num($all['ag']['vk'])],
        ['FAK', 'CHF ' . pdf_num($all['ag']['fak'])],
        ['Total Beiträge ca.', 'CHF ' . pdf_num($exp), true],
    ];
    $right = [['Akontobeiträge bezahlt', 'CHF ' . pdf_num($ak)]];
    foreach (sva_akonto($y) as $r) $right[] = ['  ' . fmt_date($r['paid_on']) . ($r['note'] ? ' ' . mb_strimwidth((string)$r['note'], 0, 24, '…') : ''), pdf_num((float)$r['amount'])];
    $right[] = [$exp >= $ak ? 'Nachzahlung ca.' : 'Gutschrift ca.', 'CHF ' . pdf_num(abs($exp - $ak)), true];
    $h = 11 + max(count($left), count($right)) * 6.2 + 2;
    pdf_card($p, PDF_X, $yy, $cw, 'Beiträge gemäss Lohnabrechnungen', $left, false, $h);
    pdf_card($p, PDF_X + $cw + 5, $yy, $cw, 'Akonto und Saldo', $right, true, $h);
    $yy += $h + 6;
    pdf_notice($p, $yy, 'Werte für die Lohndeklaration in AHVeasy. Die SVA rechnet die Beiträge selbst und stellt die Differenz zu den Akontobeiträgen in Rechnung bzw. schreibt sie gut. Kein Steuerabzug: Die Angestellten versteuern den Lohn mit dem Lohnausweis.', 'acc');
    pdf_foot($p, "Lohnbescheinigung $y · Abrechnungs-Nr. " . $s['sva_member_no'], 'Frist: 30. Januar ' . ($y + 1));
    return $p->output();
}

<?php
declare(strict_types=1);

require_once __DIR__ . '/pdf_style.php';

/**
 * Werte für die Lohndeklaration in AHVeasy (SVA Zürich, vereinfachtes oder ordentliches Verfahren),
 * in der Reihenfolge und mit den Feldnamen der AHVeasy-Masken:
 * 1 Übersicht · 2 Mitarbeiterstamm · 3 Erfassung (Lohndaten) · 4 Rekapitulation · 5 Kontaktdaten.
 */
function ahveasy_data(int $y): array
{
    $s = all_settings();
    $u = current_user();
    $amt = fn(float $v) => number_format($v, 2, '.', '');
    $canton = strtoupper(trim((string)($s['employer_canton'] ?? '')) ?: 'ZH');
    $ord = sva_ordinary($y);   // ordentlich: keine Steuerfelder
    $people = []; $warn = [];
    $tot = ['ahv' => 0.0, 'tax' => 0.0, 'alv' => 0.0, 'taxed' => 0.0];
    foreach (employees() as $e) {
        $t = year_totals($y, $e['id']);
        if ($t['gross'] <= 0) continue;
        $e = emp_at($e, $y, $t['to'] ?: 12);
        // Beschäftigungsdauer im Jahr: Eintritt/Austritt, sonst ganzes Jahr
        $from = "$y-01-01"; $to = "$y-12-31";
        if ($e['emp_entry'] && substr($e['emp_entry'], 0, 4) == $y) $from = $e['emp_entry'];
        if ($e['emp_exit'] && substr($e['emp_exit'], 0, 4) == $y) $to = $e['emp_exit'];
        // Vollständigkeit: erwartete Monate (Eintritt bis Austritt/Dezember) gegen abgerechnete
        $mFrom = (int)substr($from, 5, 2); $mTo = (int)substr($to, 5, 2);
        $missing = [];
        for ($mm = $mFrom; $mm <= $mTo; $mm++) if (!isset($t['months'][$mm])) $missing[] = MONTHS_DE[$mm];
        if ($missing) $warn[] = emp_first($e) . ': ' . implode(', ', $missing) . ' noch nicht abgerechnet';
        $exempt = ($e['ahv_exempt'] ?? '0') === '1';
        $ahv = $exempt ? 0.0 : $t['gross'];
        $alv = min($ahv, (float)sv_reference($y)['alv_max']);
        $tot['ahv'] += $ahv; $tot['alv'] += $alv; $tot['taxed'] += $t['gross']; $tot['tax'] += $t['tax'];
        if (trim((string)$e['emp_nation']) === '') $warn[] = emp_first($e) . ': Heimatstaat fehlt (Person → Heimatstaat)';
        $addr = trim($e['emp_street'] . ', ' . trim($e['emp_zip'] . ' ' . $e['emp_city']) . ' ' . strtoupper((string)$e['emp_canton']) . ', Schweiz', ', ');
        $people[] = [
            'name' => emp_last($e) . ', ' . emp_firstnames($e),
            'first' => emp_first($e),
            'stamm' => [
                ['Name', emp_last($e)],
                ['Vorname', emp_firstnames($e)],
                ['AHV-Nummer', trim($e['emp_ahv'])],
                ['Geburtsdatum', fmt_date($e['emp_birth'])],
                ['Geschlecht', $e['emp_sex'] === 'M' ? 'männlich' : 'weiblich'],
                ['Heimatstaat', trim((string)$e['emp_nation'])],
                ['Wohnsitzadresse (Domizil)', $addr],
                ['Verwandtschaftsgrad', (string)($e['emp_relation'] ?: 'nicht verwandt / andere')],
                ['Eintrittsdatum', fmt_date($e['emp_entry'])],
                ['Austrittsdatum', $e['emp_exit'] ? fmt_date($e['emp_exit']) : '–'],
                ['Arbeitsort in', $canton],
            ],
            'lohn' => [
                ['Arbeitskanton', $canton],
                ['Beschäftigt von', fmt_date($from)],
                ['Beschäftigt bis', fmt_date($to)],
                ['AHV-pflichtiger Lohn (CHF)', $amt($ahv)],
                ...($ord ? [] : [['Steuerpflichtiger Lohn (CHF)', $amt($t['gross'])]]),
                ['ALV 1 (CHF)', $amt($alv)],
            ],
            'tax' => $t['tax'],
            'missing' => $missing,
        ];
    }
    usort($people, fn($a, $b) => strcmp($a['name'], $b['name']));
    $phone = preg_replace('/\D+/', '', (string)$s['employer_phone']);
    if (str_starts_with($phone, '41') && strlen($phone) === 11) $phone = '0' . substr($phone, 2);
    $fakZh = $canton === 'ZH';
    return [
        'year' => $y,
        'ord' => $ord,
        'canton' => $canton,
        'member' => (string)$s['sva_member_no'],
        'warn' => $warn,
        'people' => $people,
        'start' => [
            ['Lohndeklaration', (string)$y],
            ['Domiziladressen überprüft', 'Häkchen setzen – Adressen siehe Schritt 2'],
            ['Löhne automatisch auf Letztjährige setzen?', 'Nein'],
        ],
        'recap' => [
            ['AHV', $amt($tot['ahv'])],
            ...($ord ? [] : [['steuerpflichtig', $amt($tot['taxed'])]]),
            ['FAK ' . ($fakZh ? 'ZH' : $canton), $amt($tot['ahv'])],
            ['FAK (andere)', '0.00'],
            ['ALV 1', $amt($tot['alv'])],
        ],
        'tax_total' => $tot['tax'],
        'contact' => [
            ['Versicherung gemäss UVG', mb_strtoupper((string)$s['uvg_insurer'])],
            ['Name', $u['name'] ?? ''],
            ['Telefonnummer', $phone],
            ['E-Mail Adresse', $s['employer_email'] ?: ($u['email'] ?? '')],
            ['Bemerkungen', 'Keine'],
        ],
    ];
}

function ahveasy_pdf(int $y): string
{
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    $d = ahveasy_data($y);
    $s = all_settings();
    $p = new MiniPdf();
    $p->title = "AHVeasy Werte $y";
    $first = true;
    $newPage = function () use ($p, $s, $y, $d, &$first) {
        if (!$first) pdf_foot($p, "AHVeasy – Lohndeklaration $y · Abrechnungs-Nr. " . $d['member']);
        $p->addPage();
        if ($first) {
            $first = false;
            return pdf_head($p, $s, 'AHVeasy', "Lohndeklaration $y", 'Werte zum Abtippen in AHVeasy (SVA Zürich, ' . ($d['ord'] ? 'ordentliches' : 'vereinfachtes') . ' Verfahren) – in der Reihenfolge der Masken.',
                'Beträge ohne Tausendertrennzeichen, so wie sie eingegeben werden.', $d['warn'] ? ['vorläufig', 'amb'] : ['bereit', 'acc']);
        }
        pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
        pc($p, PC_MUT); $p->font('', 8); $p->text(PDF_X, 14, "AHVeasy – Lohndeklaration $y"); pc($p, PC_INK);
        return 24.0;
    };
    $yy = $newPage();
    $yy = pdf_kpis($p, $yy, [
        ['Abrechnungs-Nr.', $d['member']],
        ['Jahr', (string)$y],
        ['Mitarbeitende', (string)count($d['people'])],
        ['AHV-Lohnsumme', 'CHF ' . $d['recap'][0][1], '', true],
    ]);
    if ($d['warn']) $yy = pdf_notice($p, $yy - 2, implode("\n", $d['warn']) . "\nDie Werte sind erst nach der letzten Abrechnung des Jahres definitiv.", 'amb', 'Noch nicht vollständig');

    // Schritt-Block: nummerierter Kreis, Titel, Ort in AHVeasy, Felder mit Wertfeldern
    $step = function (int $n, string $title, string $where, array $rows, string $hint = '') use ($p, &$yy, $newPage) {
        $need = 14 + count($rows) * 7.6 + ($hint !== '' ? 6 : 0);
        if ($yy + $need > PDF_BOTTOM) $yy = $newPage();
        $p->roundRect(PDF_X, $yy - 4.6, 7, 7, 3.5, PC_ACC);
        pc($p, [1, 1, 1]); $p->font('B', 9.5); $p->text(PDF_X + 3.5, $yy + 0.6, (string)$n, 'C');
        pc($p, PC_INK); $p->font('B', 11.5); $p->text(PDF_X + 10, $yy + 0.4, $title);
        pc($p, PC_MUT); $p->font('', 7.8); $p->text(PDF_X + PDF_W, $yy + 0.4, $where, 'R');
        $yy += 5.5;
        foreach ($rows as [$k, $v]) {
            $p->lineRgb(PDF_X + 10, $yy + 7.2, PDF_X + PDF_W, $yy + 7.2, PC_LINE, 0.2);
            pc($p, PC_TXT); $p->font('', 8.8); $p->text(PDF_X + 10, $yy + 5, $k);
            $val = $v !== '' ? $v : '– fehlt –';
            $p->font('B', 9.6);
            $bw = min(100, $p->width($val) + 7);
            $p->roundRect(PDF_X + PDF_W - $bw, $yy + 0.8, $bw, 5.8, 1.6, $v !== '' ? PC_SOFT : PC_AMB_L, $v !== '' ? PC_LINE : null, 0.25);
            pc($p, $v !== '' ? PC_INK : PC_AMB); $p->text(PDF_X + PDF_W - 3.5, $yy + 4.9, $val, 'R');
            pc($p, PC_INK);
            $yy += 7.6;
        }
        if ($hint !== '') { pc($p, PC_MUT); $p->font('I', 7.6); $p->text(PDF_X + 10, $yy + 3.6, $hint); pc($p, PC_INK); $yy += 5.5; }
        $yy += 7;
    };

    $step(1, 'Übersicht', 'Lohndeklaration → Übersicht', $d['start'], 'Danach «Weiter».');
    $n = 2;
    foreach ($d['people'] as $pp) {
        $step($n, 'Mitarbeiterstamm prüfen – ' . $pp['name'], 'Mitarbeiter → Person öffnen', $pp['stamm'], 'Weicht etwas ab: in AHVeasy unter «Aktionen» bzw. mit dem Stift korrigieren.');
        $step($n + 1, 'Erfassung – Lohndaten ' . $y, 'Lohndeklaration → Erfassung → Person', $pp['lohn'],
            $pp['tax'] > 0 ? 'Abgezogene Steuer zur Kontrolle: CHF ' . number_format($pp['tax'], 2, '.', '') . ' (berechnet die SVA selbst).' : '');
        $n += 2;
    }
    $step($n, 'Rekapitulation – Übersicht der Lohnsummen', 'Lohndeklaration → Rekapitulation', $d['recap'], 'Diese Summen zeigt AHVeasy zur Kontrolle an – sie müssen übereinstimmen.');
    $step($n + 1, 'Kontaktdaten', 'Lohndeklaration → Kontaktdaten', $d['contact'], 'Zum Schluss absenden. Die Bestätigung unter «Dokumente» in der Lohn-App ablegen.');
    pdf_foot($p, "AHVeasy – Lohndeklaration $y · Abrechnungs-Nr. " . $d['member'], 'Frist: 30. Januar ' . ($y + 1) . ' · Im Kanton Zürich nur manuelle Erfassung (ELM nur mit swissdec-zertifizierter Software).');
    return $p->output();
}

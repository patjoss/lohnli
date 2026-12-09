<?php
declare(strict_types=1);

require_once __DIR__ . '/pdf.php';

/** Wöchentliches Pensum in Stunden (Option oder aus den Arbeitszeiten) */
function contract_hours(array $e): float
{
    if ((float)$e['ct_hours'] > 0) return (float)$e['ct_hours'];
    $days = count(array_filter(explode(',', (string)$e['work_days'])));
    return round((float)$e['work_hours'] * max(1, $days), 2);
}

/** Einsatztage als Text */
function contract_days(array $e): string
{
    if (trim($e['ct_days']) !== '') return trim($e['ct_days']);
    $names = [1 => 'montags', 'dienstags', 'mittwochs', 'donnerstags', 'freitags', 'samstags', 'sonntags'];
    $d = array_map(fn($i) => $names[(int)$i] ?? '', array_filter(explode(',', (string)$e['work_days'])));
    $txt = implode(', ', array_filter($d));
    return $txt !== '' ? $txt . ($e['work_start'] ? ' ab ' . $e['work_start'] . ' Uhr' : '') : '';
}

/** Ferientage aus dem Ferienzuschlag (8.33 % = 20, 10.64 % = 25, 13.04 % = 30 Tage) */
function contract_vacation_days(float $pct): int
{
    if ($pct <= 0) return 0;
    $weeks = $pct * 52 / (100 + $pct);      // Ferienwochen (8.33 % → 4)
    return (int)round($weeks * 5);
}

function contract_pdf(array $e): string
{
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    $e = emp_at($e);                 // heute gültiger Lohn
    $s = settings_at();
    $p = new MiniPdf();
    $p->title = 'Arbeitsvertrag ' . $e['emp_name'];
    $p->addPage();
    $L = 22; $W = 166; $yy = 24;
    $newPage = function () use ($p, &$yy) { $p->addPage(); $yy = 22; };
    $need = function (float $h) use (&$yy, $newPage) { if ($yy + $h > 275) $newPage(); };
    $para = function (string $txt, float $lh = 5) use ($p, &$yy, $L, $W, $need) {
        $p->font('', 10);
        $need((ceil($p->width($txt) / $W) + 1) * $lh);
        $yy = $p->wrap($L, $yy, $W, $txt, $lh) + 1.5;
    };
    $nr = 0;
    $head = function (string $title) use ($p, &$yy, $L, &$nr, $need) {
        $need(18);
        $nr++;
        $yy += 3;
        $p->font('B', 11); $p->text($L, $yy, "$nr. $title");
        $yy += 6.5;
    };

    $p->color(0.06, 0.46, 0.43); $p->rect(0, 0, 210, 4, -1); $p->color(0, 0, 0);
    $p->font('B', 18); $p->text($L, $yy, 'Arbeitsvertrag'); $yy += 6;
    $p->font('', 9.5); $p->color(.4, .4, .4); $p->text($L, $yy, 'für Hausangestellte im Stundenlohn'); $p->color(0, 0, 0);
    $yy += 13;

    // Parteien (linksbündig untereinander)
    $party = function (string $title, array $lines) use ($p, &$yy, $L) {
        $p->font('B', 10); $p->text($L, $yy, $title); $yy += 5.5;
        $p->font('', 10);
        foreach (array_filter($lines, fn($x) => trim($x) !== '') as $x) { $p->text($L, $yy, $x); $yy += 5; }
        $yy += 4;
    };
    $party('Arbeitgeber/Arbeitgeberin', [$s['employer_name'], $s['employer_street'], $s['employer_zip'] . ' ' . $s['employer_city'], $s['employer_phone'] ? 'Tel. ' . $s['employer_phone'] : '']);
    $party('Hausangestellte/Hausangestellter', [$e['emp_name'], $e['emp_street'], trim($e['emp_zip'] . ' ' . $e['emp_city']), $e['emp_ahv'] ? 'AHV-Nr. ' . $e['emp_ahv'] : '']);

    $head('Beginn des Arbeitsverhältnisses');
    $para('Das Arbeitsverhältnis beginnt am ' . (fmt_date($e['emp_entry']) ?: '______________') . ' und ist auf unbestimmte Zeit abgeschlossen.');

    $head('Tätigkeit');
    $para(($e['emp_job'] ?: 'Raumpflegerin / Raumpfleger') . '.' . (trim($e['ct_tasks']) !== '' ? ' Aufgaben: ' . rtrim(trim($e['ct_tasks']), '.') . '.' : ''));
    $para('Arbeitsort ist der Haushalt des Arbeitgebers/der Arbeitgeberin, ' . $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city'] . '.');

    $head('Arbeitspensum');
    $h = contract_hours($e);
    $days = contract_days($e);
    $para('Das Arbeitspensum beträgt grundsätzlich ' . number_format($h, 2, '.', '') . ' Stunden pro Woche' . ($days ? ' (in der Regel ' . $days . ')' : '') . '. '
        . 'Die Einsätze können je nach Ferien des Arbeitgebers/der Arbeitgeberin oder der/des Hausangestellten, Feiertagen usw. unregelmässig erfolgen und werden möglichst frühzeitig verbindlich zwischen den Parteien vereinbart. '
        . 'Die geleisteten Stunden werden laufend erfasst (Erfassung per Smartphone über einen persönlichen Link).');

    $head('Ferien');
    $vacDays = contract_vacation_days((float)$e['pct_vac']);
    $para('Die/der Hausangestellte hat Anspruch auf ' . ($vacDays ?: '__') . ' Tage Ferien pro Jahr. Die Ferien werden mit dem entsprechenden Zuschlag durch den Lohn abgegolten.');

    $head('Lohn');
    $rate = (float)$e['rate_hour'];
    $vacP = (float)$e['pct_vac'];
    $vac = round($rate * $vacP / 100, 2);
    $holP = (float)($e['pct_hol'] ?? 0);
    $hol = round($rate * $holP / 100, 2);
    $gross = round($rate + $vac + $hol, 2);
    $rows = [['Arbeitslohn pro Stunde', '', $rate], ['Ferienzuschlag', number_format($vacP, 2, '.', '') . ' %', $vac]];
    if ($holP > 0) $rows[] = ['Feiertagszuschlag', number_format($holP, 2, '.', '') . ' %', $hol];
    $ded = [];
    $exempt = ($e['ahv_exempt'] ?? '0') === '1';
    if (!$exempt) {
        $ded[] = ['AHV/IV/EO', $s['pct_ahv']];
        $ded[] = ['ALV', $s['pct_alv']];
    }
    if ((float)$e['pct_nbu'] > 0) $ded[] = ['Nichtberufsunfall (NBU)', $e['pct_nbu']];
    $ord = sva_ordinary((int)date('Y'), (int)date('n'));
    $taxP = $ord ? 0.0 : (float)$e['pct_tax'];
    if ($taxP > 0) $ded[] = ['Steuerabzug (vereinfachtes Verfahren)', $e['pct_tax']];
    $need(20 + 6 * (count($ded) + 4));
    $col = function (string $a, string $b, ?float $v, bool $bold = false) use ($p, &$yy, $L) {
        $p->font($bold ? 'B' : '', 10);
        $p->text($L + 4, $yy, $a);
        $p->text(130, $yy, $b, 'R');
        if ($v !== null) $p->text(170, $yy, number_format($v, 2, '.', "'"), 'R');
        $yy += 5.6;
    };
    foreach ($rows as [$a, $b, $v]) $col($a, $b, $v);
    $p->line($L + 4, $yy - 3.6, 170, $yy - 3.6, 0.3);
    $col('Stundenlohn brutto', '', $gross, true);
    $yy += 1.5;
    $p->font('I', 9); $p->color(.35, .35, .35); $p->text($L + 4, $yy, 'Abzüge'); $p->color(0, 0, 0); $yy += 5.2;
    $net = $gross;
    foreach ($ded as [$a, $pct]) { $d = round($gross * (float)$pct / 100, 2); $net -= $d; $col($a, number_format((float)$pct, 2, '.', '') . ' %', -$d); }
    $p->line($L + 4, $yy - 3.6, 170, $yy - 3.6, 0.3);
    $col('Stundenlohn netto', '', round($net, 2), true);
    $yy += 2;
    $para('Die Abzüge sind beispielhaft für eine Stunde berechnet; die Lohnabrechnung kann aufgrund von Rundungen leicht abweichen. Die Höhe der Abzüge richtet sich nach den jeweils gültigen Beitragssätzen. '
        . ($ord ? 'Die Sozialversicherungsbeiträge werden im ordentlichen Verfahren mit der SVA Zürich abgerechnet. Es wird keine Steuer abgezogen; der Lohn wird mit dem Lohnausweis in der eigenen Steuererklärung deklariert.'
                : 'Die Sozialversicherungsbeiträge' . ($taxP > 0 ? ' und der Steuerabzug werden' : ' werden') . ' im vereinfachten Abrechnungsverfahren mit der SVA Zürich abgerechnet.'));
    $para('Der Lohn wird jeweils Ende Monat auf das Konto ' . ($e['emp_iban'] ? iban_fmt($e['emp_iban']) : '______________________') . ' überwiesen; mit jeder Zahlung wird eine Lohnabrechnung abgegeben. Es wird kein 13. Monatslohn ausbezahlt.'
        . ((float)$e['spesen_per_visit'] > 0 ? ' Zusätzlich wird pro Einsatz eine Spesenpauschale von CHF ' . number_format((float)$e['spesen_per_visit'], 2, '.', '') . ' vergütet.' : '')
        . ($e['spesen_emp_allowed'] === '1' ? ' Auslagen (z. B. Putzmittel) werden gegen Quittung zurückerstattet.' : ''));

    $head('Lohnfortzahlung bei Krankheit');
    $para('Die Lohnfortzahlung bei Krankheit richtet sich nach dem kantonalen Normalarbeitsvertrag für Hausangestellte.');

    $head('Unfallversicherung');
    $para('Der Arbeitgeber/die Arbeitgeberin versichert die/den Hausangestellte(n) obligatorisch gegen Berufsunfall' . ($s['uvg_insurer'] ? ' (' . $s['uvg_insurer'] . ')' : '')
        . ($h >= 8 ? ' und Nichtberufsunfall' : '; Nichtberufsunfälle sind versichert, sobald das Pensum im Jahresdurchschnitt mindestens acht Stunden pro Woche beträgt') . '.');

    $head('Schwangerschaft und Mutterschaft');
    $para('Die Lohnfortzahlung bei Schwangerschaft richtet sich nach den Bestimmungen der Erwerbsersatzordnung (EO). Ab Geburt wird der Lohn durch die Ausgleichskasse während 14 Wochen zu 80 % vergütet, sofern die Voraussetzungen erfüllt sind.');

    $head('Probezeit');
    $trial = (int)$e['ct_trial'];
    $para($trial > 0 ? "Es wird eine Probezeit von $trial Monat" . ($trial > 1 ? 'en' : '') . ' vereinbart.' : 'Es wird keine Probezeit vereinbart.');

    $head('Kündigung');
    $para(($trial > 0 ? 'Während der Probezeit kann das Arbeitsverhältnis von beiden Seiten jederzeit mit einer Frist von sieben Kalendertagen gekündigt werden. Nach Ablauf der Probezeit' : 'Das Arbeitsverhältnis')
        . ' kann von beiden Seiten jeweils per Ende Monat mit den folgenden Fristen gekündigt werden: 1. Dienstjahr: 1 Monat, 2. bis und mit 9. Dienstjahr: 2 Monate, ab 10. Dienstjahr: 3 Monate.');

    if ($e['ct_keys'] === 'ja') {
        $head('Wohnungsschlüssel');
        $para('Die/der Hausangestellte erhält einen Wohnungsschlüssel. Sie/er verpflichtet sich zur sorgfältigen Aufbewahrung und gibt ihn bei Beendigung des Arbeitsverhältnisses unaufgefordert zurück. Ein Verlust ist umgehend zu melden.');
    }
    if (trim($e['ct_extra']) !== '') {
        $head('Weitere Vereinbarungen');
        $para(trim($e['ct_extra']));
    }

    $head('Allgemeine Bestimmungen');
    $para('Im Übrigen gelten die gesetzlichen Bestimmungen des Normalarbeitsvertrags Hauswirtschaft des Bundes und des kantonalen Normalarbeitsvertrags für Hausangestellte. Es gilt ausschliesslich Schweizer Recht. Gerichtsstand ist am Sitz des Arbeitgebers/der Arbeitgeberin. Änderungen und Ergänzungen sind nur schriftlich gültig.');

    // Unterschriften
    $need(45);
    $yy += 12;
    $p->font('', 10); $p->text($L, $yy, 'Ort, Datum');
    $p->line($L + 20, $yy + 0.8, 100, $yy + 0.8, 0.25);
    $p->text(115, $yy, 'Ort, Datum'); $p->line(135, $yy + 0.8, 188, $yy + 0.8, 0.25);
    $yy += 22;
    $p->line($L, $yy, 100, $yy, 0.25); $p->line(115, $yy, 188, $yy, 0.25);
    $p->font('', 9); $p->color(.35, .35, .35);
    $p->text($L, $yy + 4.5, 'Arbeitgeber/Arbeitgeberin: ' . $s['employer_name']);
    $p->text(115, $yy + 4.5, 'Hausangestellte/r: ' . $e['emp_name']);
    $p->color(0, 0, 0);

    // Fusszeile auf allen Seiten ist mit MiniPdf nicht nachträglich möglich – Hinweis am Ende
    $p->font('', 7); $p->color(.5, .5, .5);
    $p->text($L, 290, 'Arbeitsvertrag ' . $e['emp_name'] . ' · erstellt am ' . date('d.m.Y') . ' · zweifach ausfertigen, je ein Exemplar für beide Parteien');
    $p->color(0, 0, 0);
    return $p->output();
}

/** Arbeitsbestätigung (Art. 330a Abs. 2 OR): nur Art und Dauer des Arbeitsverhältnisses */
function certificate_pdf(array $e): string
{
    doc_lang_cur('de');   // Dokument nur auf Deutsch
    $s = settings_at();
    $p = new MiniPdf();
    $p->title = 'Arbeitsbestätigung ' . $e['emp_name'];
    $p->addPage();
    $L = 22; $W = 166;
    $p->color(0.06, 0.46, 0.43); $p->rect(0, 0, 210, 4, -1); $p->color(0, 0, 0);
    $p->font('B', 10); $p->text($L, 22, $s['employer_name']);
    $p->font('', 9.5); $p->text($L, 27, $s['employer_street']); $p->text($L, 31.5, $s['employer_zip'] . ' ' . $s['employer_city']);
    if ($s['employer_phone']) $p->text($L, 36, 'Tel. ' . $s['employer_phone']);
    $p->font('B', 18); $p->text($L, 62, 'Arbeitsbestätigung');
    $f = ($e['emp_sex'] ?? 'F') !== 'M';
    $name = ($f ? 'Frau ' : 'Herr ') . $e['emp_name'];
    $birth = $e['emp_birth'] ? ', geboren am ' . fmt_date($e['emp_birth']) : '';
    $from = fmt_date($e['emp_entry']) ?: '______';
    $exit = $e['emp_exit'] ?? '';
    $past = $exit && $exit <= date('Y-m-d');
    $job = $e['emp_job'] ?: ($f ? 'Raumpflegerin' : 'Raumpfleger');
    $txt = $name . $birth . ', ' . ($past ? 'war' : 'ist') . ' vom ' . $from . ($past ? ' bis ' . fmt_date($exit) : ($exit ? ' bis ' . fmt_date($exit) : ' bis heute'))
         . ' in unserem Privathaushalt in ' . $s['employer_city'] . ' als ' . $job . ' im Stundenlohn angestellt'
         . ((float)$e['ct_hours'] > 0 ? ' (durchschnittlich ' . number_format((float)$e['ct_hours'], 1, '.', '') . ' Stunden pro Woche)' : '') . '.';
    $p->font('', 11);
    $yy = $p->wrap($L, 78, $W, $txt, 6.2) + 4;
    $tasks = trim((string)($e['ct_tasks'] ?? ''));
    if ($tasks !== '') $yy = $p->wrap($L, $yy, $W, 'Zu ' . ($f ? 'ihren' : 'seinen') . ' Aufgaben gehörten: ' . rtrim($tasks, '.') . '.', 6.2) + 4;
    $p->wrap($L, $yy, $W, 'Diese Bestätigung wird auf Wunsch ' . ($f ? 'der Arbeitnehmerin' : 'des Arbeitnehmers') . ' ausgestellt.', 6.2);
    $p->font('', 10.5);
    $p->text($L, 160, $s['employer_city'] . ', ' . date('d.m.Y'));
    $p->font('', 10.5); $p->text($L, 172, $s['employer_name']);
    return $p->output();
}

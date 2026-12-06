<?php
declare(strict_types=1);
/**
 * Gemeinsames Erscheinungsbild aller PDFs: Kopf mit Logo, Kennzahlen-Kacheln,
 * Tabellen mit Zebrastreifen, Karten, Balkendiagramm, Fusszeile mit Seitenzahl.
 * Masse in mm, Farben RGB 0–1.
 */
require_once __DIR__ . '/pdf.php';

const PC_ACC   = [0.059, 0.463, 0.431];   // #0F766E
const PC_ACC_D = [0.067, 0.369, 0.349];   // #115E59
const PC_ACC_L = [0.902, 0.957, 0.945];   // #E6F4F1
const PC_INK   = [0.059, 0.090, 0.165];   // #0F172A
const PC_TXT   = [0.200, 0.255, 0.333];   // #334155
const PC_MUT   = [0.392, 0.455, 0.545];   // #64748B
const PC_LINE  = [0.886, 0.910, 0.941];   // #E2E8F0
const PC_SOFT  = [0.973, 0.980, 0.988];   // #F8FAFC
const PC_ZEBRA = [0.957, 0.969, 0.980];   // #F4F7FA
const PC_RED   = [0.725, 0.110, 0.110];
const PC_RED_L = [0.996, 0.949, 0.949];
const PC_AMB   = [0.706, 0.325, 0.035];
const PC_AMB_L = [1.000, 0.969, 0.929];

const PDF_X = 20.0;    // linker Rand
const PDF_W = 170.0;   // Satzbreite
const PDF_BOTTOM = 276.0;

function pc(MiniPdf $p, array $c): void { $p->color($c[0], $c[1], $c[2]); }

/** Logo des Arbeitgebers (PNG/JPG/WebP); gibt die belegte Breite zurück, 0 ohne Logo */
function pdf_logo(MiniPdf $p, float $x, float $y, float $size): float
{
    $f = function_exists('logo_file') ? logo_file('employer') : null;
    if (!$f || str_ends_with($f, '.svg')) return 0;
    $data = (string)@file_get_contents($f);
    $info = @getimagesizefromstring($data);
    if (!$info || !$info[1]) return 0;
    // Breite Logos dürfen bis zum 2.6-fachen der Höhe breit werden
    $maxW = $size * 2.6;
    $w = min($maxW, $size * $info[0] / $info[1]);
    return $p->image($data, $x, $y, $w, $size) ? $w : 0;
}

/**
 * Kopf für Berichte: Akzentlinie, links Logo und Arbeitgeber, rechts die Dokumentart;
 * darunter grosser Titel und Untertitel. Gibt die y-Position für den Inhalt zurück.
 */
function pdf_head(MiniPdf $p, array $s, string $kicker, string $title, string $sub = '', string $sub2 = '', ?array $badge = null): float
{
    pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
    $lw = pdf_logo($p, PDF_X, 11, 12);
    $tx = PDF_X + ($lw ? $lw + 3.5 : 0);
    pc($p, PC_INK); $p->font('B', 9.5); $p->text($tx, 15.5, (string)($s['employer_name'] ?? ''));
    pc($p, PC_MUT); $p->font('', 7.8);
    $p->text($tx, 19.6, trim(($s['employer_street'] ?? '') . ', ' . ($s['employer_zip'] ?? '') . ' ' . ($s['employer_city'] ?? ''), ', '));
    pc($p, PC_ACC); $p->font('B', 7.5);
    $p->text(PDF_X + PDF_W, 15.5, pdf_spaced(mb_strtoupper($kicker)), 'R');
    pc($p, PC_MUT); $p->font('', 7.5); $p->text(PDF_X + PDF_W, 19.6, dt('Erstellt am') . ' ' . date('d.m.Y'), 'R');
    $p->lineRgb(PDF_X, 25, PDF_X + PDF_W, 25, PC_LINE, 0.3);

    pc($p, PC_INK); $p->font('B', 20); $p->text(PDF_X, 38, $title);
    if ($badge) pdf_pill($p, PDF_X + PDF_W, 33.2, $badge[0], $badge[1] ?? 'acc', 'R');
    $y = 38;
    if ($sub !== '') { pc($p, PC_TXT); $p->font('', 9.5); $p->text(PDF_X, $y + 6.5, $sub); $y += 6.5; }
    if ($sub2 !== '') { pc($p, PC_MUT); $p->font('', 8.5); $p->text(PDF_X, $y + 5, $sub2); $y += 5; }
    pc($p, PC_INK);
    return $y + 9;
}

/** Gesperrte Grossbuchstaben (für kleine Überschriften) */
function pdf_spaced(string $s): string
{
    return implode(' ', preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY));
}

/** Kleines Etikett mit Hintergrund; $tone acc|red|amb|mut; $align L|R (x = linker bzw. rechter Rand) */
function pdf_pill(MiniPdf $p, float $x, float $y, string $text, string $tone = 'acc', string $align = 'L'): void
{
    [$bg, $fg] = match ($tone) { 'red' => [PC_RED_L, PC_RED], 'amb' => [PC_AMB_L, PC_AMB], 'mut' => [PC_ZEBRA, PC_MUT], default => [PC_ACC_L, PC_ACC_D] };
    $p->font('B', 7.5);
    $w = $p->width($text) + 6;
    if ($align === 'R') $x -= $w;
    $p->roundRect($x, $y - 3.6, $w, 5.6, 2.8, $bg);
    pc($p, $fg); $p->text($x + 3, $y + 0.4, $text); pc($p, PC_INK);
}

/** Fusszeile: Linie, Hinweis links, «Seite x von n» rechts */
function pdf_foot(MiniPdf $p, string $left = '', string $left2 = ''): void
{
    $p->lineRgb(PDF_X, 284, PDF_X + PDF_W, 284, PC_LINE, 0.3);
    pc($p, PC_MUT); $p->font('', 6.8);
    if ($left !== '') $p->text(PDF_X, 288, $left);
    if ($left2 !== '') $p->text(PDF_X, 291.3, $left2);
    $p->text(PDF_X + PDF_W, 288, dt('Seite {n} von {t}', ['n' => $p->pageNo(), 't' => '{nb}']), 'R');
    pc($p, PC_INK);
}

/**
 * Kennzahlen-Kacheln in einer Reihe. $items: [Label, Wert, Unterzeile?, hervorheben?]
 * Gibt die y-Position unter den Kacheln zurück.
 */
function pdf_kpis(MiniPdf $p, float $y, array $items, float $x = PDF_X, float $w = PDF_W, float $h = 17): float
{
    $n = count($items); $gap = 3.5;
    $cw = ($w - $gap * ($n - 1)) / $n;
    foreach (array_values($items) as $i => $it) {
        [$label, $value] = $it; $sub = $it[2] ?? ''; $hi = !empty($it[3]);
        $cx = $x + $i * ($cw + $gap);
        $p->roundRect($cx, $y, $cw, $h, 2.5, $hi ? PC_ACC : PC_SOFT, $hi ? null : PC_LINE, 0.25);
        $fit = function (string $t, string $st, float $sz) use ($p, $cw) { $p->font($st, $sz); while (mb_strlen($t) > 3 && $p->width($t) > $cw - 7) $t = mb_substr($t, 0, -2) . '…'; return $t; };
        pc($p, $hi ? [0.80, 0.94, 0.92] : PC_MUT); $lab = $fit(mb_strtoupper($label), 'B', 6.6); $p->text($cx + 4, $y + 5.4, $lab);
        pc($p, $hi ? [1, 1, 1] : PC_INK);
        $val = (string)$value; $sz = $hi ? 13.5 : 12;
        $p->font('B', $sz); while ($sz > 8 && $p->width($val) > $cw - 7) { $sz -= 0.5; $p->font('B', $sz); }
        $p->text($cx + 4, $y + 11.8, $val);
        if ($sub !== '') { pc($p, $hi ? [0.80, 0.94, 0.92] : PC_MUT); $sb = $fit($sub, '', 6.8); $p->text($cx + 4, $y + 15, $sb); }
    }
    pc($p, PC_INK);
    return $y + $h + 7;
}

/** Abschnittstitel mit kleinem Akzentbalken */
function pdf_section(MiniPdf $p, float $y, string $title, string $sub = '', string $right = ''): float
{
    pc($p, PC_ACC); $p->roundRect(PDF_X, $y - 3.6, 1.2, 4.6, 0.6, PC_ACC);
    pc($p, PC_INK); $p->font('B', 11.5); $p->text(PDF_X + 3.5, $y, $title);
    if ($sub !== '') { pc($p, PC_MUT); $p->font('', 8); $p->text(PDF_X + 3.5 + $p->width($title) * 11.5 / 8 + 3, $y, ''); $p->font('', 8); $p->text(PDF_X + 3.5, $y + 4.6, $sub); }
    if ($right !== '') { pc($p, PC_MUT); $p->font('', 8); $p->text(PDF_X + PDF_W, $y, $right, 'R'); }
    pc($p, PC_INK);
    return $y + ($sub !== '' ? 10 : 6);
}

/**
 * Tabelle. $cols: [[Titel, Breite, Ausrichtung L|R|C, Untertitel?], …] (Summe = Breite)
 * $rows: Liste von Zellen-Arrays; spezielle Zeilen: ['_total' => [...]] (fett, Linie),
 * ['_hl' => [...]] (Akzentbalken), ['_sub' => [...]] (Zwischentotal), ['_note' => 'Text'].
 * Zellen dürfen [Text, Untertext] sein (zweisprachig). Optionen: size, rowh, onBreak (fn(): float).
 */
function pdf_table(MiniPdf $p, float &$y, array $cols, array $rows, array $o = []): void
{
    $size = $o['size'] ?? 8.6; $rh = $o['rowh'] ?? 6.4; $x0 = $o['x'] ?? PDF_X;
    $w = array_sum(array_column($cols, 1));
    $hasSub = (bool)array_filter(array_column($cols, 3));
    $head = function () use ($p, &$y, $cols, $x0, $w, $hasSub) {
        $hh = $hasSub ? 9.2 : 7;
        $p->roundRect($x0, $y, $w, $hh, 1.8, PC_ACC_L);
        $cx = $x0;
        foreach ($cols as $c) {
            [$t, $cw, $al] = $c;
            $tx = $al === 'R' ? $cx + $cw - 2.5 : ($al === 'C' ? $cx + $cw / 2 : $cx + 2.5);
            pc($p, PC_ACC_D); $p->font('B', 7.2); $p->text($tx, $y + 4.6, mb_strtoupper($t), $al);
            if (!empty($c[3])) { pc($p, PC_MUT); $p->font('I', 6.4); $p->text($tx, $y + 7.7, $c[3], $al); }
            $cx += $cw;
        }
        pc($p, PC_INK);
        $y += $hh + 1.2;
    };
    $head();
    $i = 0;
    foreach ($rows as $r) {
        $kind = 'row'; $cells = $r;
        foreach (['_total', '_hl', '_sub', '_note'] as $k) if (is_array($r) && array_key_exists($k, $r)) { $kind = $k; $cells = $r[$k]; }
        $two = false;
        if (is_array($cells)) foreach ($cells as $c) if (is_array($c) && ($c[1] ?? '') !== '') $two = true;
        $h = $kind === '_hl' ? 9 : ($two ? $rh + 2.6 : $rh);
        if ($y + $h > ($o['bottom'] ?? PDF_BOTTOM) && isset($o['onBreak'])) { $y = ($o['onBreak'])(); $head(); $i = 0; }
        if ($kind === '_note') {
            pc($p, PC_MUT); $p->font('I', 7.5); $p->text($x0 + 2.5, $y + 4.2, (string)$cells); pc($p, PC_INK); $y += 6; continue;
        }
        if ($kind === '_hl') { $p->roundRect($x0, $y + 0.6, $w, $h - 0.6, 2, PC_ACC); }
        elseif ($kind === '_total' || $kind === '_sub') { $p->lineRgb($x0, $y + 0.3, $x0 + $w, $y + 0.3, $kind === '_total' ? PC_INK : PC_LINE, $kind === '_total' ? 0.4 : 0.3); }
        elseif (empty($o['nozebra']) && $i % 2 === 1) { $p->rect($x0, $y, $w, $h, -1 - 0 * pc($p, PC_ZEBRA)); }
        $cx = $x0; $base = $y + ($kind === '_hl' ? 6.1 : 4.4);
        foreach ($cols as $ci => $c) {
            [, $cw, $al] = $c;
            $val = $cells[$ci] ?? '';
            [$t, $st] = is_array($val) ? [$val[0], $val[1] ?? ''] : [(string)$val, ''];
            $tx = $al === 'R' ? $cx + $cw - 2.5 : ($al === 'C' ? $cx + $cw / 2 : $cx + 2.5);
            $bold = $kind !== 'row' || (($o['boldCol'] ?? -1) === $ci);
            pc($p, $kind === '_hl' ? [1, 1, 1] : (($o['mutCol'] ?? -1) === $ci && $kind === 'row' ? PC_MUT : PC_INK));
            $p->font($bold ? 'B' : '', $kind === '_hl' ? $size + 1.4 : $size);
            if ($al === 'L' && $p->width($t) > $cw - 4) { while (mb_strlen($t) > 3 && $p->width($t . '…') > $cw - 4) $t = mb_substr($t, 0, -1); $t .= '…'; }
            $p->text($tx, $base, $t, $al);
            if ($st !== '') { pc($p, $kind === '_hl' ? [0.80, 0.94, 0.92] : PC_MUT); $p->font('I', 6.6); $p->text($tx, $base + 3, $st, $al); }
            $cx += $cw;
        }
        pc($p, PC_INK);
        $y += $h; $i++;
    }
    $y += 3;
}

/** Karte mit Titel und Zeilen [Label, Wert]; gibt die Höhe zurück */
function pdf_card(MiniPdf $p, float $x, float $y, float $w, string $title, array $rows, bool $accent = false, float $minH = 0): float
{
    $h = max($minH, 11 + count($rows) * 6.2 + 2);
    $p->roundRect($x, $y, $w, $h, 2.5, $accent ? PC_ACC_L : PC_SOFT, $accent ? null : PC_LINE, 0.25);
    pc($p, $accent ? PC_ACC_D : PC_INK); $p->font('B', 9); $p->text($x + 4, $y + 7, $title);
    $yy = $y + 13.2;
    foreach ($rows as $r) {
        [$l, $v] = $r; $bold = !empty($r[2]);
        pc($p, PC_TXT); $p->font($bold ? 'B' : '', 8);
        $lt = $l; while (mb_strlen($lt) > 3 && $p->width($lt) > $w * 0.62) $lt = mb_substr($lt, 0, -2) . '…';
        $p->text($x + 4, $yy, $lt);
        pc($p, PC_INK); $p->font('B', 8.2); $p->text($x + $w - 4, $yy, (string)$v, 'R');
        $yy += 6.2;
    }
    pc($p, PC_INK);
    return $h;
}

/** Hinweisbox (amb|red|acc) mit umbrochenem Text; gibt die y-Position danach zurück */
function pdf_notice(MiniPdf $p, float $y, string $text, string $tone = 'amb', string $title = ''): float
{
    [$bg, $fg] = match ($tone) { 'red' => [PC_RED_L, PC_RED], 'acc' => [PC_ACC_L, PC_ACC_D], default => [PC_AMB_L, PC_AMB] };
    $p->font('', 8.3);
    $lines = max(1, (int)ceil($p->width($text) / (PDF_W - 12)) + substr_count($text, "\n"));
    $h = 7 + ($title !== '' ? 4.6 : 0) + $lines * 4.2;
    $p->roundRect(PDF_X, $y, PDF_W, $h, 2.5, $bg);
    $p->roundRect(PDF_X, $y, 1.4, $h, 0.7, $fg);
    $yy = $y + 5.8;
    if ($title !== '') { pc($p, $fg); $p->font('B', 8.8); $p->text(PDF_X + 5, $yy, $title); $yy += 4.8; }
    pc($p, PC_TXT); $p->font('', 8.3); $p->wrap(PDF_X + 5, $yy, PDF_W - 10, $text, 4.2);
    pc($p, PC_INK);
    return $y + $h + 5;
}

/** Balkendiagramm (z. B. Stunden oder Lohn pro Monat) */
function pdf_bars(MiniPdf $p, float $x, float $y, float $w, float $h, array $labels, array $values, int $hi = -1, string $fmt = '%.1f'): void
{
    $n = count($values); if (!$n) return;
    $max = max(1e-9, max($values));
    $gap = 2.2; $bw = ($w - $gap * ($n - 1)) / $n;
    $base = $y + $h - 6;
    $p->lineRgb($x, $base, $x + $w, $base, PC_LINE, 0.3);
    foreach (array_values($values) as $i => $v) {
        $bx = $x + $i * ($bw + $gap);
        $bh = $v > 0 ? max(0.8, ($h - 13) * $v / $max) : 0;
        if ($bh > 0) $p->roundRect($bx, $base - $bh, $bw, $bh, min(1.4, $bw / 3), $i === $hi ? PC_ACC : [0.62, 0.82, 0.79]);
        pc($p, PC_MUT); $p->font('', 6.4); $p->text($bx + $bw / 2, $base + 4, (string)array_values($labels)[$i], 'C');
        if ($v > 0) { pc($p, PC_TXT); $p->font('B', 6); $p->text($bx + $bw / 2, $base - $bh - 1.4, sprintf($fmt, $v), 'C'); }
    }
    pc($p, PC_INK);
}


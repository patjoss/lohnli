<?php
declare(strict_types=1);

/**
 * Jahresabschluss-Checkliste: automatische Prüfungen und Punkte zum Abhaken.
 * Gibt [[key, Titel, Detail, erledigt?, manuell?, Link], …] zurück.
 */
function year_close_items(int $y): array
{
    $emps = employees();
    // offene Monate: Stunden erfasst, aber keine Abrechnung
    $open = [];
    foreach ($emps as $e) {
        for ($m = 1; $m <= 12; $m++) {
            if (payslip_for($e['id'], $y, $m)) continue;
            $st = db()->prepare('SELECT COUNT(*) FROM entries WHERE employee_id=? AND date BETWEEN ? AND ? AND hours>0');
            $st->execute([$e['id'], ym_first($y, $m), sprintf('%04d-%02d-%02d', $y, $m, last_day($y, $m))]);
            if ((int)$st->fetchColumn() > 0) $open[] = emp_first($e) . ' ' . MONTHS_DE[$m];
        }
    }
    $laMissing = [];
    foreach ($emps as $e) {
        if (year_totals($y, $e['id'])['count'] && setting("_la_sent_{$e['id']}_$y") === '' && setting("_close_{$y}_la_{$e['id']}") === '') $laMissing[] = emp_first($e);
    }
    [$bAt, $bRes] = explode('|', setting('_backup_last') ?: '||') + ['', ''];
    [$wAt, $wRes] = explode('|', setting('_backup_dav_last')) + ['', ''];
    if ($wRes === 'ok' && ($bRes !== 'ok' || $wAt > $bAt)) [$bAt, $bRes] = [$wAt, $wRes];      // das neuere gelungene Backup zählt
    $backupOk = $bRes === 'ok' && $bAt >= ($y + 1) . '-01-01';
    $man = fn(string $k) => setting("_close_{$y}_$k");
    $next = $y + 1;
    $ord = sva_ordinary($y);
    $items = [
        ['months', "Alle Monate $y abgerechnet", $open ? 'Offen: ' . implode(', ', $open) : 'Alle Monate mit Stunden haben eine Abrechnung.', !$open, false, "?p=list"],
        ['la', "Lohnausweise $y an die Mitarbeitenden", $laMissing ? 'Noch nicht versendet: ' . implode(', ', $laMissing) . ' (per Mail oder ausgedruckt – dann hier abhaken)' : 'Versendet oder abgehakt.', !$laMissing, (bool)$laMissing, "?p=year&y=$y"],
        ['sva', "SVA: Lohndeklaration $y in AHVeasy eingereicht", 'Werte stehen unten in «AHVeasy – Werte zum Eintragen». Frist: 30. Januar ' . $next . '.', $man('sva') !== '', true, "?p=year&y=$y#ahveasy"],
        ...($ord ? [['akonto', "SVA: Akontobeiträge $next geprüft", 'Ändert sich die Lohnsumme deutlich, der SVA melden – sonst gibt es nach der Lohndeklaration eine grosse Nachzahlung. Bezahlte Akonti unter «SVA Zürich» erfassen.', $man('akonto') !== '', true, "?p=year&y=$y#akonto"]] : []),
        ['uvg', 'UVG: Lohnsumme an ' . (setting('uvg_insurer') ?: 'die Unfallversicherung') . ' gemeldet', 'UVG-Lohnsumme siehe Karte «UVG» unten.', $man('uvg') !== '', true, "?p=year&y=$y"],
        ['rates', "Beitragssätze und Löhne für $next geprüft", "Neue Sätze oder Löhne ab 1. Januar $next unter «Sätze über die Zeit» bzw. bei der Person erfassen.", $man('rates') !== '', true, '?p=settings&tab=Sozialversicherungen#saetze'],
        ['backup', 'Backup nach Jahresabschluss', $backupOk ? 'Letztes Backup ' . date('d.m.Y', strtotime($bAt)) . '.' : 'Nach dem Abschluss ein Backup senden oder herunterladen.', $backupOk || $man('backup') !== '', !$backupOk, '?p=settings&tab=Backup'],
    ];
    return $items;
}


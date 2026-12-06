<?php
/**
 * Schlüssel: abgegebene Schlüssel pro Person, Rückgabe und Schlüsselquittung (PDF, zweisprachig).
 */

function keys_for(int $eid): array
{
    $st = db()->prepare('SELECT * FROM emp_keys WHERE employee_id=? ORDER BY issued_at DESC, id');
    $st->execute([$eid]);
    return $st->fetchAll();
}

/** Texte der Quittung (Deutsch + Sprache der Person) */
function key_texts(): array
{
    return [
        'de' => ['kicker' => 'SCHLÜSSELQUITTUNG', 't_issue' => 'Schlüsselquittung – Abgabe', 't_return' => 'Schlüsselquittung – Rückgabe',
                 'i_issue' => '%s hat am %s die folgenden Schlüssel erhalten:', 'i_return' => '%s hat am %s die folgenden Schlüssel zurückgegeben:',
                 'no' => 'Schlüssel-Nr.', 'sys' => 'Schliessanlage', 'lbl' => 'Bezeichnung', 'qty' => 'Anzahl', 'since' => 'erhalten am',
                 'rules' => 'Die Schlüssel sind sorgfältig aufzubewahren und dürfen nicht an Dritte weitergegeben oder nachgemacht werden. Ein Verlust ist sofort zu melden. Bei Ende des Arbeitsverhältnisses sind alle Schlüssel unaufgefordert zurückzugeben.',
                 'held' => 'Noch im Besitz', 'all_back' => 'Damit sind alle Schlüssel zurückgegeben.', 'total' => 'Total'],
        'en' => ['t_issue' => 'Key receipt – handover', 't_return' => 'Key receipt – return',
                 'i_issue' => '%s received the following keys on %s:', 'i_return' => '%s returned the following keys on %s:',
                 'no' => 'Key no.', 'sys' => 'Locking system', 'lbl' => 'Description', 'qty' => 'Qty', 'since' => 'received on',
                 'rules' => 'Keep the keys safe; do not pass them on or have them copied. Report any loss immediately. Return all keys when the employment ends.',
                 'held' => 'Still held', 'all_back' => 'All keys have now been returned.', 'total' => 'Total'],
        'fr' => ['t_issue' => 'Quittance de clés – remise', 't_return' => 'Quittance de clés – restitution',
                 'i_issue' => '%s a reçu les clés suivantes le %s :', 'i_return' => '%s a restitué les clés suivantes le %s :',
                 'no' => 'N° de clé', 'sys' => 'Système de fermeture', 'lbl' => 'Désignation', 'qty' => 'Nombre', 'since' => 'reçue le',
                 'rules' => 'Les clés doivent être conservées avec soin et ne peuvent être ni remises à des tiers ni copiées. Toute perte doit être annoncée immédiatement. À la fin du contrat, toutes les clés doivent être restituées.',
                 'held' => 'Encore en possession', 'all_back' => 'Toutes les clés ont été restituées.', 'total' => 'Total'],
        'it' => ['t_issue' => 'Ricevuta chiavi – consegna', 't_return' => 'Ricevuta chiavi – restituzione',
                 'i_issue' => '%s ha ricevuto le seguenti chiavi il %s:', 'i_return' => '%s ha restituito le seguenti chiavi il %s:',
                 'no' => 'N. chiave', 'sys' => 'Impianto di chiusura', 'lbl' => 'Descrizione', 'qty' => 'Numero', 'since' => 'ricevuta il',
                 'rules' => 'Le chiavi vanno custodite con cura e non possono essere date a terzi né duplicate. Una perdita va comunicata subito. Alla fine del rapporto di lavoro tutte le chiavi vanno restituite.',
                 'held' => 'Ancora in possesso', 'all_back' => 'Tutte le chiavi sono state restituite.', 'total' => 'Totale'],
        'es' => ['t_issue' => 'Recibo de llaves – entrega', 't_return' => 'Recibo de llaves – devolución',
                 'i_issue' => '%s ha recibido las siguientes llaves el %s:', 'i_return' => '%s ha devuelto las siguientes llaves el %s:',
                 'no' => 'N.º de llave', 'sys' => 'Sistema de cierre', 'lbl' => 'Descripción', 'qty' => 'Cantidad', 'since' => 'recibida el',
                 'rules' => 'Las llaves deben guardarse con cuidado y no pueden entregarse a terceros ni copiarse. Cualquier pérdida debe comunicarse de inmediato. Al finalizar la relación laboral deben devolverse todas las llaves.',
                 'held' => 'Todavía en posesión', 'all_back' => 'Se han devuelto todas las llaves.', 'total' => 'Total'],
        'pt' => ['t_issue' => 'Recibo de chaves – entrega', 't_return' => 'Recibo de chaves – devolução',
                 'i_issue' => '%s recebeu as seguintes chaves em %s:', 'i_return' => '%s devolveu as seguintes chaves em %s:',
                 'no' => 'N.º da chave', 'sys' => 'Sistema de fechadura', 'lbl' => 'Descrição', 'qty' => 'Qtd.', 'since' => 'recebida em',
                 'rules' => 'Guarde as chaves com cuidado; não as entregue a terceiros nem faça cópias. Comunique imediatamente qualquer perda. No fim do contrato devolva todas as chaves.',
                 'held' => 'Ainda em posse', 'all_back' => 'Todas as chaves foram devolvidas.', 'total' => 'Total'],
    ];
}

/** Schlüsselquittung für alle am $date abgegebenen ($kind = issue) bzw. zurückgegebenen ($kind = return) Schlüssel */
function key_receipt_pdf(array $e, string $kind, string $date): string
{
    require_once __DIR__ . '/pdf_style.php';
    $kind = $kind === 'return' ? 'return' : 'issue';
    $all = keys_for((int)$e['id']);
    $sel = array_values(array_filter($all, fn($k) => ($kind === 'issue' ? $k['issued_at'] : $k['returned_at']) === $date));
    if (!$sel) throw new RuntimeException('Keine Schlüssel an diesem Datum.');
    $held = array_values(array_filter($all, fn($k) => !$k['returned_at'] || $k['returned_at'] > $date));
    if ($kind === 'issue') $held = array_values(array_filter($held, fn($k) => $k['issued_at'] !== $date && $k['issued_at'] <= $date));
    $s = settings_at((int)substr($date, 0, 4), (int)substr($date, 5, 2));
    $ee = emp_at($e, (int)substr($date, 0, 4), (int)substr($date, 5, 2));
    $T = key_texts();
    $L = doc_lang($e);
    $k1 = fn(string $k) => $T[$L][$k] ?? $T['de'][$k];
    $who = dt($ee['emp_sex'] === 'M' ? 'Herr' : 'Frau') . ' ' . $ee['emp_name'];

    $p = new MiniPdf();
    $p->title = $k1('t_' . $kind) . ' ' . $ee['emp_name'];
    $p->addPage();
    pc($p, PC_ACC); $p->rect(0, 0, 210, 2.2, -1);
    $lw = pdf_logo($p, PDF_X, 11, 13); $tx = PDF_X + ($lw ? $lw + 3.5 : 0);
    pc($p, PC_INK); $p->font('B', 10); $p->text($tx, 15.5, $s['employer_name']);
    pc($p, PC_MUT); $p->font('', 8); $p->text($tx, 19.8, $s['employer_street'] . ', ' . $s['employer_zip'] . ' ' . $s['employer_city']);
    if ($s['employer_phone']) $p->text($tx, 23.6, 'Tel. ' . $s['employer_phone']);
    pc($p, PC_ACC); $p->font('B', 7.5); $p->text(PDF_X + PDF_W, 15.5, pdf_spaced(mb_strtoupper(dt('Schlüsselquittung'))), 'R');
    pc($p, PC_MUT); $p->font('', 6.6); $p->text(PDF_X, 47, $s['employer_name'] . ' · ' . $s['employer_street'] . ' · ' . $s['employer_zip'] . ' ' . $s['employer_city']);
    pc($p, PC_INK); $p->font('', 10.5);
    $p->text(PDF_X, 53, dt($ee['emp_sex'] === 'M' ? 'Herr' : 'Frau'));
    $p->font('B', 10.5); $p->text(PDF_X, 58, $ee['emp_name']); $p->font('', 10.5);
    $p->text(PDF_X, 63, $ee['emp_street']); $p->text(PDF_X, 68, $ee['emp_zip'] . ' ' . $ee['emp_city']);

    $y = 92;
    pc($p, PC_INK); $p->font('B', 17); $p->text(PDF_X, $y, $k1('t_' . $kind));
    $y += 12;
    pc($p, PC_TXT); $p->font('', 10.5);
    $y = $p->wrap(PDF_X, $y, PDF_W, sprintf($k1('i_' . $kind), $who, fmt_date($date)), 5.2);
    $y += 4;
    $cols = [['#', 10, 'L'], [$k1('no'), 36, 'L'], [$k1('sys'), 52, 'L'], [$k1('lbl'), 54, 'L'], [$k1('qty'), 18, 'R']];
    $rows = []; $n = 0; $q = 0;
    foreach ($sel as $k) { $n++; $q += (int)$k['qty']; $rows[] = [(string)$n, (string)$k['key_no'], (string)$k['system'], trim($k['label'] . ($k['note'] ? ' – ' . $k['note'] : '')), (string)$k['qty']]; }
    if (count($sel) > 1) $rows[] = ['_total' => ['', $k1('total'), '', '', (string)$q]];
    pdf_table($p, $y, $cols, $rows, ['size' => 9.5, 'rowh' => 8, 'boldCol' => 1]);
    $y += 6;
    if ($kind === 'issue') {
        $y = pdf_notice($p, $y, $k1('rules'), 'acc');
        $y += 4;
    }
    if ($held) {
        $y = pdf_section($p, $y + 4, $k1('held'));
        $y += 2;
        $hr = [];
        foreach ($held as $k) $hr[] = [(string)$k['key_no'], (string)$k['system'], (string)$k['label'], (string)$k['qty'], fmt_date($k['issued_at'])];
        pdf_table($p, $y, [[$k1('no'), 36, 'L'], [$k1('sys'), 50, 'L'], [$k1('lbl'), 46, 'L'], [$k1('qty'), 16, 'R'], [$k1('since'), 22, 'R']], $hr, ['size' => 8.6]);
    } elseif ($kind === 'return') {
        pc($p, PC_ACC_D); $p->font('B', 10); $p->text(PDF_X, $y + 2, $k1('all_back'));
    }
    pdf_foot($p, $k1('t_' . $kind) . ' · ' . $ee['emp_name'] . ' · ' . fmt_date($date));
    return $p->output();
}

/** Quittung als Dokument der Person ablegen (für sie sichtbar) */
function key_receipt_file(array $e, string $kind, string $date, string $by): int
{
    $pdf = key_receipt_pdf($e, $kind, $date);
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.pdf';
    file_put_contents(doc_dir() . '/' . $name, $pdf);
    $title = 'Schlüsselquittung ' . ($kind === 'return' ? 'Rückgabe' : 'Abgabe') . ' ' . fmt_date($date);
    db()->prepare('INSERT INTO documents (employee_id, category, title, year, doc_date, file, file_name, mime, size, note, uploaded_by, created_at, visible_emp) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1)')
        ->execute([(int)$e['id'], 'schluessel', $title, (int)substr($date, 0, 4), $date, $name,
                   'Schluesselquittung_' . ($kind === 'return' ? 'Rueckgabe' : 'Abgabe') . '_' . $date . '.pdf', 'application/pdf', strlen($pdf), '', $by, date('c')]);
    return (int)db()->lastInsertId();
}

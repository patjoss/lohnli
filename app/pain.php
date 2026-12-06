<?php
declare(strict_types=1);

/**
 * pain.001.001.09 (Swiss Payment Standards) – eine oder mehrere Lohnzahlungen in CHF.
 * Schweizer Banken akzeptieren das Format im E-Banking unter «Zahlungsdatei hochladen» (getestet mit der ZKB).
 */
function x(string $s, int $max = 70): string
{
    $s = str_replace('’', "'", $s);
    $s = mb_substr(trim(preg_replace('/\s+/', ' ', $s)), 0, $max);
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function split_street(string $street): array
{
    if (preg_match('/^(.*?)\s+(\d+\s*[a-zA-Z]?)$/u', trim($street), $m)) return [$m[1], str_replace(' ', '', $m[2])];
    return [trim($street), ''];
}

function addr_xml(string $street, string $zip, string $city): string
{
    [$st, $nb] = split_street($street);
    $o = '<PstlAdr>';
    if ($st !== '') $o .= '<StrtNm>' . x($st) . '</StrtNm>';
    if ($nb !== '') $o .= '<BldgNb>' . x($nb, 16) . '</BldgNb>';
    $o .= '<PstCd>' . x($zip, 16) . '</PstCd><TwnNm>' . x($city, 35) . '</TwnNm><Ctry>CH</Ctry></PstlAdr>';
    return $o;
}

/** $items = [[data, payslipRow], ...]; gruppiert nach Ausführungsdatum */
function pain001(array $items, array $s): string
{
    $iban = fn(string $i) => strtoupper(preg_replace('/\s+/', '', $i));
    $msgId = 'LOHN-' . date('YmdHis');
    $byDate = [];
    $total = 0.0;
    foreach ($items as [$d, $row]) { $byDate[$row['pay_date']][] = [$d, $row]; $total += (float)$d['payout']; }
    $bic = trim($s['employer_bic']);

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
    . '<Document xmlns="urn:iso:std:iso:20022:tech:xsd:pain.001.001.09">'
    . '<CstmrCdtTrfInitn>'
    . '<GrpHdr><MsgId>' . $msgId . '</MsgId><CreDtTm>' . date('Y-m-d\TH:i:s') . '</CreDtTm><NbOfTxs>' . count($items) . '</NbOfTxs><CtrlSum>' . number_format($total, 2, '.', '') . '</CtrlSum>'
    . '<InitgPty><Nm>' . x($s['employer_name']) . '</Nm></InitgPty></GrpHdr>';
    $pi = 0;
    foreach ($byDate as $date => $list) {
        $pi++;
        $sum = array_sum(array_map(fn($i) => (float)$i[0]['payout'], $list));
        $xml .= '<PmtInf><PmtInfId>' . $msgId . '-' . $pi . '</PmtInfId><PmtMtd>TRF</PmtMtd><NbOfTxs>' . count($list) . '</NbOfTxs><CtrlSum>' . number_format($sum, 2, '.', '') . '</CtrlSum>'
            . '<PmtTpInf><CtgyPurp><Cd>SALA</Cd></CtgyPurp></PmtTpInf>'
            . '<ReqdExctnDt><Dt>' . $date . '</Dt></ReqdExctnDt>'
            . '<Dbtr><Nm>' . x($s['employer_name']) . '</Nm>' . addr_xml($s['employer_street'], $s['employer_zip'], $s['employer_city']) . '</Dbtr>'
            . '<DbtrAcct><Id><IBAN>' . $iban($s['employer_iban']) . '</IBAN></Id></DbtrAcct>'
            . '<DbtrAgt><FinInstnId>' . ($bic !== '' ? '<BICFI>' . x($bic, 11) . '</BICFI>' : '') . '</FinInstnId></DbtrAgt>';
        foreach ($list as $ti => [$d, $row]) {
            $e2e = sprintf('LOHN-%04d%02d-%d', $d['year'], $d['month'], $row['employee_id']);
            $text = strtr($s['pay_text'] ?: 'Lohn {monat} {jahr}', ['{monat}' => MONTHS_DE[(int)$d['month']], '{jahr}' => (string)$d['year']]);
            $xml .= '<CdtTrfTxInf><PmtId><InstrId>' . $msgId . '-' . $pi . '-' . ($ti + 1) . '</InstrId><EndToEndId>' . $e2e . '</EndToEndId></PmtId>'
                . '<Amt><InstdAmt Ccy="CHF">' . number_format((float)$d['payout'], 2, '.', '') . '</InstdAmt></Amt>'
                . '<Cdtr><Nm>' . x($d['employee']['emp_name']) . '</Nm>' . addr_xml($d['employee']['emp_street'], $d['employee']['emp_zip'], $d['employee']['emp_city']) . '</Cdtr>'
                . '<CdtrAcct><Id><IBAN>' . $iban($d['employee']['emp_iban']) . '</IBAN></Id></CdtrAcct>'
                . '<RmtInf><Ustrd>' . x($text, 140) . '</Ustrd></RmtInf>'
                . '</CdtTrfTxInf>';
        }
        $xml .= '</PmtInf>';
    }
    return $xml . '</CstmrCdtTrfInitn></Document>';
}

/** IBAN-Prüfziffer (mod 97) */
function iban_valid(string $iban): bool
{
    $i = strtoupper(preg_replace('/\s+/', '', $iban));
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $i)) return false;
    $r = substr($i, 4) . substr($i, 0, 4);
    $num = '';
    foreach (str_split($r) as $c) $num .= ctype_alpha($c) ? (string)(ord($c) - 55) : $c;
    $mod = 0;
    foreach (str_split($num, 7) as $chunk) $mod = (int)(($mod . $chunk) % 97);
    return $mod === 1;
}

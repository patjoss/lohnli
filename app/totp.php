<?php
declare(strict_types=1);

/**
 * Zwei-Faktor-Anmeldung mit einer Authenticator-App (TOTP nach RFC 6238: SHA-1, 6 Ziffern, 30 Sekunden)
 * sowie Wiederherstellungscodes für den Fall, dass das Handy verloren geht.
 */
const TOTP_B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function b32_encode(string $bin): string
{
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= TOTP_B32[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function b32_decode(string $s): string
{
    $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s));
    $bits = '';
    foreach (str_split($s) as $c) $bits .= str_pad(decbin(strpos(TOTP_B32, $c)), 5, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function totp_new_secret(): string { return b32_encode(random_bytes(20)); }

function totp_code(string $secret, int $step): string
{
    $h = hash_hmac('sha1', pack('J', $step), b32_decode($secret), true);
    $o = ord($h[19]) & 0x0f;
    $n = (unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000;
    return str_pad((string)$n, 6, '0', STR_PAD_LEFT);
}

/** Prüft einen Code (±30 Sekunden); gibt den Zeitschritt zurück oder false. Bereits benutzte Schritte gelten nicht (kein Replay). */
function totp_verify(string $secret, string $code, int $lastStep = 0, ?int $now = null): int|false
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6 || $secret === '') return false;
    $t = intdiv($now ?? time(), 30);
    foreach ([0, -1, 1] as $d) {
        $s = $t + $d;
        if ($s > $lastStep && hash_equals(totp_code($secret, $s), $code)) return $s;
    }
    return false;
}

function totp_uri(string $secret, string $account): string
{
    $issuer = app_name();
    return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret
        . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
}

/** Neue Wiederherstellungscodes: [Klartext für die Anzeige, Hashes für die Datenbank] */
function totp_recovery_new(int $n = 8): array
{
    $plain = [];
    for ($i = 0; $i < $n; $i++) { $c = strtolower(b32_encode(random_bytes(5))); $plain[] = substr($c, 0, 4) . '-' . substr($c, 4, 4); }
    return [$plain, array_map(fn($c) => password_hash($c, PASSWORD_DEFAULT), $plain)];
}

/** Code oder Wiederherstellungscode eines Kontos prüfen und verbrauchen */
function totp_check_user(array $u, string $code): bool
{
    $code = trim(strtolower($code));
    if ($code === '') return false;
    if (preg_match('/^[a-z2-7]{4}-?[a-z2-7]{4}$/', $code)) {      // Wiederherstellungscode
        $norm = substr(str_replace('-', '', $code), 0, 4) . '-' . substr(str_replace('-', '', $code), 4);
        $list = json_decode((string)$u['totp_recovery'], true) ?: [];
        foreach ($list as $i => $hash) {
            if (password_verify($norm, $hash)) {
                unset($list[$i]);
                db()->prepare('UPDATE users SET totp_recovery=? WHERE id=?')->execute([json_encode(array_values($list)), $u['id']]);
                app_log('Wiederherstellungscode verwendet (noch ' . count($list) . ')', $u['name']);
                return true;
            }
        }
        return false;
    }
    $step = totp_verify((string)$u['totp_secret'], $code, (int)$u['totp_last']);
    if ($step === false) return false;
    db()->prepare('UPDATE users SET totp_last=? WHERE id=?')->execute([$step, $u['id']]);
    return true;
}

/** Pflicht: jedes Admin-Konto braucht einen zweiten Faktor – Authenticator-App oder Passkey */
function totp_required(): bool { return setting('login_2fa_required') === '1'; }

function user_passkeys(int $uid): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM passkeys WHERE user_id=?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/** Nach korrektem Passwort: zweiten Schritt starten (Code eingeben oder App erst einrichten) */
function mfa_begin(array $u, string $next): never
{
    session_start_safe();
    session_regenerate_id(true);
    unset($_SESSION['uid'], $_SESSION['strong']);
    // Modus: code (App vorhanden), passkey (nur Passkey vorhanden – Passwort allein genügt nicht), enroll (noch nichts)
    $mode = !empty($u['totp_secret']) ? 'code' : (user_passkeys((int)$u['id']) > 0 ? 'passkey' : 'enroll');
    $_SESSION['mfa'] = ['uid' => (int)$u['id'], 'at' => time(), 'next' => $next, 'mode' => $mode,
        'enroll' => $mode === 'enroll' ? totp_new_secret() : null];
    redirect('./?a=mfa');
}

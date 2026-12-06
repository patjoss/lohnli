<?php
declare(strict_types=1);

/**
 * Passkeys (WebAuthn) ohne externe Bibliothek.
 * Unterstützt ES256 (P-256) und RS256, Attestation "none".
 */

function b64u_enc(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_dec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

function wa_rp_id(): string { return (string)parse_url(base_url(), PHP_URL_HOST); }
function wa_origin(): string
{
    $u = parse_url(base_url());
    return $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '');
}

// ------------------------------------------------------------------ CBOR (minimal)
final class Cbor
{
    public static function decode(string $data, int &$pos = 0): mixed
    {
        $ib = ord($data[$pos++]);
        $major = $ib >> 5; $info = $ib & 0x1f;
        $len = self::len($data, $pos, $info);
        switch ($major) {
            case 0: return $len;
            case 1: return -1 - $len;
            case 2: $v = substr($data, $pos, $len); $pos += $len; return new CborBytes($v);
            case 3: $v = substr($data, $pos, $len); $pos += $len; return $v;
            case 4: $a = []; for ($i = 0; $i < $len; $i++) $a[] = self::decode($data, $pos); return $a;
            case 5: $m = []; for ($i = 0; $i < $len; $i++) { $k = self::decode($data, $pos); $m[is_object($k) ? $k->b : $k] = self::decode($data, $pos); } return $m;
            case 6: return self::decode($data, $pos);
            case 7:
                if ($info === 20) return false;
                if ($info === 21) return true;
                if ($info === 22 || $info === 23) return null;
                return $len;
        }
        throw new RuntimeException('CBOR: unbekannter Typ');
    }

    private static function len(string $d, int &$pos, int $info): int
    {
        if ($info < 24) return $info;
        $n = [24 => 1, 25 => 2, 26 => 4, 27 => 8][$info] ?? throw new RuntimeException('CBOR: Länge');
        $v = 0;
        for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($d[$pos++]);
        return $v;
    }
}
final class CborBytes { public function __construct(public string $b) {} }

// ------------------------------------------------------------------ ASN.1 / PEM
function der_len(int $l): string
{
    if ($l < 128) return chr($l);
    $s = ltrim(pack('N', $l), "\0");
    return chr(0x80 | strlen($s)) . $s;
}
function der(int $tag, string $v): string { return chr($tag) . der_len(strlen($v)) . $v; }
function der_uint(string $b): string { $b = ltrim($b, "\0"); if ($b === '' || ord($b[0]) & 0x80) $b = "\0" . $b; return der(0x02, $b); }

function cose_to_pem(array $k): string
{
    $kty = $k[1] ?? null;
    if ($kty === 2) { // EC2 P-256
        if (($k[-1] ?? null) !== 1) throw new RuntimeException('Nur P-256 wird unterstützt');
        $x = $k[-2]->b; $y = $k[-3]->b;
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
    } elseif ($kty === 3) { // RSA
        $n = $k[-1]->b; $e = $k[-2]->b;
        $rsa = der(0x30, der_uint($n) . der_uint($e));
        $algo = der(0x30, der(0x06, hex2bin('2a864886f70d010101')) . "\x05\x00");
        $spki = der(0x30, $algo . der(0x03, "\0" . $rsa));
    } else {
        throw new RuntimeException('Schlüsseltyp nicht unterstützt');
    }
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

// ------------------------------------------------------------------ authData
function wa_parse_authdata(string $ad): array
{
    if (strlen($ad) < 37) throw new RuntimeException('authData zu kurz');
    $r = ['rpIdHash' => substr($ad, 0, 32), 'flags' => ord($ad[32]), 'signCount' => unpack('N', substr($ad, 33, 4))[1]];
    if ($r['flags'] & 0x40) { // AT: attested credential data
        $pos = 37 + 16;
        $l = unpack('n', substr($ad, $pos, 2))[1]; $pos += 2;
        $r['credId'] = substr($ad, $pos, $l); $pos += $l;
        $r['cose'] = Cbor::decode($ad, $pos);
    }
    return $r;
}

function wa_check_client(string $cdj, string $type): void
{
    $c = json_decode($cdj, true);
    if (!is_array($c) || ($c['type'] ?? '') !== $type) throw new RuntimeException('Falscher Typ');
    session_start_safe();
    $exp = $_SESSION['wa_challenge'] ?? '';
    unset($_SESSION['wa_challenge']);
    if ($exp === '' || !hash_equals($exp, (string)($c['challenge'] ?? ''))) throw new RuntimeException('Challenge stimmt nicht');
    if (($c['origin'] ?? '') !== wa_origin()) throw new RuntimeException('Ursprung stimmt nicht (' . ($c['origin'] ?? '') . ')');
}

function wa_new_challenge(): string
{
    session_start_safe();
    return $_SESSION['wa_challenge'] = b64u_enc(random_bytes(32));
}

// ------------------------------------------------------------------ Registrierung
function wa_register_options(array $user): array
{
    $st = db()->prepare('SELECT cred_id FROM passkeys WHERE user_id=?');
    $st->execute([$user['id']]);
    return [
        'challenge' => wa_new_challenge(),
        'rp' => ['name' => 'Lohn ' . setting('employer_name'), 'id' => wa_rp_id()],
        'user' => ['id' => b64u_enc('u' . $user['id']), 'name' => $user['email'], 'displayName' => $user['name']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred'],
        'attestation' => 'none',
        'timeout' => 120000,
        'excludeCredentials' => array_map(fn($c) => ['type' => 'public-key', 'id' => $c], $st->fetchAll(PDO::FETCH_COLUMN)),
    ];
}

function wa_register_finish(array $user, array $in): void
{
    $cdj = b64u_dec((string)($in['clientDataJSON'] ?? ''));
    wa_check_client($cdj, 'webauthn.create');
    $att = Cbor::decode(b64u_dec((string)($in['attestationObject'] ?? '')));
    $ad = wa_parse_authdata($att['authData']->b);
    if (!hash_equals(hash('sha256', wa_rp_id(), true), $ad['rpIdHash'])) throw new RuntimeException('RP-ID stimmt nicht');
    if (!($ad['flags'] & 0x01)) throw new RuntimeException('Benutzer nicht anwesend');
    if (empty($ad['credId'])) throw new RuntimeException('Keine Schlüsseldaten');
    $pem = cose_to_pem($ad['cose']);
    $name = trim((string)($in['name'] ?? '')) ?: 'Passkey ' . date('d.m.Y');
    db()->prepare('INSERT INTO passkeys (user_id, cred_id, public_key, sign_count, name, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$user['id'], b64u_enc($ad['credId']), $pem, $ad['signCount'], mb_substr($name, 0, 60), date('c')]);
}

// ------------------------------------------------------------------ Anmeldung
function wa_login_options(): array
{
    return ['challenge' => wa_new_challenge(), 'rpId' => wa_rp_id(), 'userVerification' => 'preferred', 'timeout' => 120000, 'allowCredentials' => []];
}

/** Gibt die user_id zurück */
function wa_login_finish(array $in): int
{
    $credId = (string)($in['id'] ?? '');
    $st = db()->prepare('SELECT * FROM passkeys WHERE cred_id=?');
    $st->execute([$credId]);
    $pk = $st->fetch();
    if (!$pk) throw new RuntimeException('Dieser Passkey ist nicht registriert.');
    $cdj = b64u_dec((string)($in['clientDataJSON'] ?? ''));
    wa_check_client($cdj, 'webauthn.get');
    $adRaw = b64u_dec((string)($in['authenticatorData'] ?? ''));
    $ad = wa_parse_authdata($adRaw);
    if (!hash_equals(hash('sha256', wa_rp_id(), true), $ad['rpIdHash'])) throw new RuntimeException('RP-ID stimmt nicht');
    if (!($ad['flags'] & 0x01)) throw new RuntimeException('Benutzer nicht anwesend');
    $sig = b64u_dec((string)($in['signature'] ?? ''));
    $ok = openssl_verify($adRaw . hash('sha256', $cdj, true), $sig, $pk['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new RuntimeException('Signatur ungültig');
    if ($ad['signCount'] > 0 && $ad['signCount'] <= (int)$pk['sign_count']) throw new RuntimeException('Zähler ungültig (Passkey kopiert?)');
    db()->prepare('UPDATE passkeys SET sign_count=?, last_used=? WHERE id=?')->execute([$ad['signCount'], date('c'), $pk['id']]);
    return (int)$pk['user_id'];
}

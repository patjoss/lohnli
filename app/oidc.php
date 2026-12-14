<?php
declare(strict_types=1);

/**
 * Anmeldung über OpenID Connect (z. B. Authentik) – Authorization Code Flow mit PKCE.
 * Das ID-Token wird mit den JWKS-Schlüsseln des Anbieters geprüft (RS256/ES256).
 * Angemeldet werden bestehende Admins (Zuordnung über E-Mail bzw. «sub»); ist eine
 * «Erforderliche Gruppe» gesetzt, werden deren Mitglieder beim ersten Login als Admin angelegt.
 */
require_once __DIR__ . '/webauthn.php';   // b64u_*, der()-Helfer

function oidc_enabled(): bool
{
    return setting('oidc_enabled') === '1' && setting('oidc_issuer') !== '' && setting('oidc_client_id') !== '';
}

function oidc_redirect_uri(): string { return base_url() . '/index.php?a=oidc_cb'; }

function http_req(string $method, string $url, ?array $form = null, array $headers = []): array
{
    $body = $form !== null ? http_build_query($form) : null;
    $headers = array_merge(['Accept: application/json'], $body !== null ? ['Content-Type: application/x-www-form-urlencoded'] : [], $headers);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, (string)$body); }
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        if ($res === false) throw new RuntimeException('Verbindung zum Anmeldedienst fehlgeschlagen: ' . $err);
    } else {
        $ctx = stream_context_create(['http' => ['method' => $method, 'timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0,
            'header' => implode("\r\n", $headers) . "\r\n", 'content' => (string)$body]]);
        $res = @file_get_contents($url, false, $ctx);
        if ($res === false) throw new RuntimeException('Verbindung zum Anmeldedienst fehlgeschlagen.');
        $code = (int)(preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0] ?? '', $m) ? $m[1] : 0);
    }
    $json = json_decode((string)$res, true);
    return [$code, is_array($json) ? $json : []];
}

function oidc_discovery(): array
{
    $cache = json_decode(setting('_oidc_disc'), true);
    $iss = rtrim(setting('oidc_issuer'), '/');
    if (is_array($cache) && ($cache['_iss'] ?? '') === $iss && ($cache['_at'] ?? 0) > time() - 3600) return $cache;
    if (!str_starts_with($iss, 'https://')) throw new RuntimeException('Die Issuer-URL muss mit https:// beginnen.');
    [$code, $d] = http_req('GET', $iss . '/.well-known/openid-configuration');
    if ($code !== 200 || empty($d['authorization_endpoint'])) throw new RuntimeException("OIDC-Konfiguration nicht gefunden ($iss/.well-known/openid-configuration).");
    foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $k)
        if (!str_starts_with((string)($d[$k] ?? ''), 'https://')) throw new RuntimeException("OIDC-Konfiguration unvollständig oder ohne HTTPS ($k).");
    $d['_iss'] = $iss; $d['_at'] = time();
    set_setting('_oidc_disc', json_encode($d));
    return $d;
}

function oidc_start(): never
{
    $d = oidc_discovery();
    session_start_safe();
    $_SESSION['oidc'] = ['state' => b64u_enc(random_bytes(16)), 'nonce' => b64u_enc(random_bytes(16)), 'verifier' => b64u_enc(random_bytes(32)), 'next' => (string)($_GET['next'] ?? '')];
    $q = [
        'response_type' => 'code', 'client_id' => setting('oidc_client_id'), 'redirect_uri' => oidc_redirect_uri(),
        'scope' => 'openid email profile', 'state' => $_SESSION['oidc']['state'], 'nonce' => $_SESSION['oidc']['nonce'],
        'code_challenge' => b64u_enc(hash('sha256', $_SESSION['oidc']['verifier'], true)), 'code_challenge_method' => 'S256',
    ];
    header('Location: ' . $d['authorization_endpoint'] . (str_contains($d['authorization_endpoint'], '?') ? '&' : '?') . http_build_query($q));
    exit;
}

/** Callback verarbeiten; gibt die user_id zurück */
function oidc_callback(): int
{
    session_start_safe();
    $sess = $_SESSION['oidc'] ?? null;
    unset($_SESSION['oidc']);
    if (!$sess || !hash_equals($sess['state'], (string)($_GET['state'] ?? ''))) throw new RuntimeException('Ungültiger Anmeldeversuch (state). Bitte erneut versuchen.');
    if (!empty($_GET['error'])) throw new RuntimeException('Anmeldung abgebrochen: ' . mb_substr((string)($_GET['error_description'] ?? $_GET['error']), 0, 200));
    $d = oidc_discovery();
    [$code, $tok] = http_req('POST', $d['token_endpoint'], [
        'grant_type' => 'authorization_code', 'code' => (string)($_GET['code'] ?? ''), 'redirect_uri' => oidc_redirect_uri(),
        'client_id' => setting('oidc_client_id'), 'client_secret' => setting('oidc_client_secret'), 'code_verifier' => $sess['verifier'],
    ]);
    if ($code !== 200 || empty($tok['id_token'])) throw new RuntimeException('Token-Abruf fehlgeschlagen: ' . ($tok['error_description'] ?? $tok['error'] ?? "HTTP $code"));
    $claims = oidc_verify_jwt($tok['id_token'], $d);
    if (($claims['nonce'] ?? '') !== $sess['nonce']) throw new RuntimeException('Ungültiger Anmeldeversuch (nonce).');

    $email = strtolower(trim((string)($claims['email'] ?? '')));
    // Fallback für fehlende Angaben im ID-Token: userinfo (höchstens einmal abrufen)
    $ui = null;
    $userinfo = function () use (&$ui, $tok, $d): array {
        if ($ui === null) {
            $ui = [];
            if (!empty($tok['access_token']) && !empty($d['userinfo_endpoint'])) {
                try { [$c, $j] = http_req('GET', $d['userinfo_endpoint'], null, ['Authorization: Bearer ' . $tok['access_token']]); if ($c === 200) $ui = $j; }
                catch (Throwable) {}
            }
        }
        return $ui;
    };
    if ($email === '') $email = strtolower(trim((string)($userinfo()['email'] ?? '')));
    // Authentik meldet «email_verified» standardmässig als false. Ist eine berechtigte Gruppe
    // gesetzt, entscheidet die Gruppenmitgliedschaft; sonst muss die E-Mail bestätigt sein.
    if (trim(setting('oidc_group')) === '' && isset($claims['email_verified']) && $claims['email_verified'] === false)
        throw new RuntimeException('Die E-Mail-Adresse ist beim Anmeldedienst nicht bestätigt. Tipp: unter Einstellungen → Anmeldung eine «Erforderliche Gruppe» eintragen.');
    $sub = (string)$claims['sub'];

    // Nur Mitglieder der berechtigten Gruppe (Authentik liefert «groups» im Scope «profile»)
    $need = trim(setting('oidc_group'));
    if ($need !== '') {
        $groups = $claims['groups'] ?? null;
        if (!is_array($groups)) $groups = $userinfo()['groups'] ?? null;
        if (!is_array($groups)) throw new RuntimeException('Der Anmeldedienst liefert keine Gruppen – bitte im Provider den Scope «profile» (mit groups) zuweisen.');
        $norm = array_map(fn($g) => mb_strtolower(trim((string)(is_array($g) ? ($g['name'] ?? '') : $g))), $groups);
        if (!in_array(mb_strtolower($need), $norm, true)) {
            app_log("OIDC-Anmeldung abgelehnt: $email ist nicht in der Gruppe «{$need}»", 'System');
            throw new RuntimeException("Kein Zugriff: Dein Konto ist nicht in der Gruppe «{$need}».");
        }
    }

    $st = db()->prepare('SELECT * FROM users WHERE oidc_sub=?');
    $st->execute([$sub]);
    $u = $st->fetch();
    if (!$u && $email !== '') {
        // Ein noch nicht verknüpftes Konto wird über die E-Mail übernommen – nur wenn die Adresse bestätigt
        // ist oder die Gruppe geprüft wurde (sonst könnte jemand seine Mail im Anmeldedienst ändern)
        if ($need === '' && ($claims['email_verified'] ?? null) !== true)
            throw new RuntimeException('Die E-Mail-Adresse ist beim Anmeldedienst nicht bestätigt. Tipp: unter Einstellungen → Anmeldung eine «Erforderliche Gruppe» eintragen.');
        $st = db()->prepare('SELECT * FROM users WHERE lower(email)=? AND (oidc_sub IS NULL OR oidc_sub=?)');
        $st->execute([$email, $sub]);
        $u = $st->fetch();
        if ($u) db()->prepare('UPDATE users SET oidc_sub=?, invite_token=NULL, invite_until=NULL WHERE id=?')->execute([$sub, $u['id']]);
    }
    if (!$u && $need !== '') {
        // Mitglied der berechtigten Gruppe ohne Konto: Admin automatisch anlegen
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Der Anmeldedienst liefert keine E-Mail-Adresse – Konto kann nicht angelegt werden.');
        $st = db()->prepare('SELECT COUNT(*) FROM users WHERE lower(email)=?');
        $st->execute([$email]);
        if ((int)$st->fetchColumn() > 0) throw new RuntimeException("Für $email besteht bereits ein Konto, das mit einem anderen Authentik-Benutzer verknüpft ist.");
        $name = trim((string)($claims['name'] ?? $claims['given_name'] ?? $claims['preferred_username'] ?? '')) ?: strstr($email, '@', true);
        db()->prepare('INSERT INTO users (name, email, oidc_sub, created_at) VALUES (?,?,?,?)')->execute([mb_substr($name, 0, 80), $email, $sub, date('c')]);
        $id = (int)db()->lastInsertId();
        app_log("Admin automatisch angelegt (Authentik-Gruppe «{$need}»): $name, $email", 'System');
        return $id;
    }
    if (!$u) throw new RuntimeException("Kein Admin-Konto für $email. Bitte zuerst unter Einstellungen → Admins einladen (gleiche E-Mail) oder eine «Erforderliche Gruppe» festlegen.");
    return (int)$u['id'];
}

function oidc_verify_jwt(string $jwt, array $disc): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new RuntimeException('ID-Token ungültig.');
    $head = json_decode(b64u_dec($parts[0]), true) ?: [];
    $claims = json_decode(b64u_dec($parts[1]), true) ?: [];
    $sig = b64u_dec($parts[2]);
    $alg = $head['alg'] ?? '';
    if (!in_array($alg, ['RS256', 'ES256'], true)) throw new RuntimeException("Signaturverfahren $alg nicht unterstützt (bitte RS256 oder ES256 im Anmeldedienst wählen).");

    if ($alg === 'ES256') {
        // JWS-Signatur (r||s) in DER umwandeln
        if (strlen($sig) !== 64) throw new RuntimeException('ES256-Signatur ungültig.');
        $sig = der(0x30, der_uint(substr($sig, 0, 32)) . der_uint(substr($sig, 32)));
    }
    // Zwischengespeicherte Schlüssel gehören zur jwks_uri. Hat der Anmeldedienst den Schlüssel
    // gewechselt (neuer Signing Key, neue Application/Issuer), werden sie einmal neu geladen.
    $verified = false;
    $hadCache = oidc_jwks_cached($disc['jwks_uri']) !== null;
    foreach ([false, true] as $fresh) {
        $keys = oidc_jwks($disc['jwks_uri'], $fresh);
        foreach ($keys['keys'] ?? [] as $k) {
            if (isset($head['kid']) && ($k['kid'] ?? null) !== $head['kid']) continue;
            if (isset($k['use']) && $k['use'] !== 'sig') continue;
            if (($k['kty'] ?? '') !== ($alg === 'RS256' ? 'RSA' : 'EC') || (isset($k['alg']) && $k['alg'] !== $alg)) continue;
            try { $pem = jwk_to_pem($k); } catch (Throwable) { continue; }
            if (openssl_verify($parts[0] . '.' . $parts[1], $sig, $pem, OPENSSL_ALGO_SHA256) === 1) { $verified = true; break 2; }
        }
        if ($fresh || !$hadCache) break;
    }
    if (!$verified) throw new RuntimeException('Signatur des ID-Tokens ungültig (kein passender Signaturschlüssel).');

    $iss = rtrim((string)($claims['iss'] ?? ''), '/');
    if ($iss !== rtrim((string)$disc['issuer'], '/')) throw new RuntimeException('Aussteller (iss) stimmt nicht.');
    $aud = (array)($claims['aud'] ?? []);
    if (!in_array(setting('oidc_client_id'), $aud, true)) throw new RuntimeException('Token gilt nicht für diese App (aud).');
    if (!is_numeric($claims['exp'] ?? null) || $claims['exp'] < time() - 60) throw new RuntimeException('Token abgelaufen.');
    if (is_numeric($claims['iat'] ?? null) && $claims['iat'] > time() + 300) throw new RuntimeException('Token aus der Zukunft (Uhrzeit des Servers prüfen).');
    if (count($aud) > 1 && ($claims['azp'] ?? setting('oidc_client_id')) !== setting('oidc_client_id')) throw new RuntimeException('Token gilt nicht für diese App (azp).');
    if (empty($claims['sub'])) throw new RuntimeException('Token ohne Benutzerkennung (sub).');
    return $claims;
}

/** Signaturschlüssel des Anbieters; $fresh = neu laden statt Zwischenspeicher */
function oidc_jwks(string $uri, bool $fresh = false): array
{
    if (!$fresh && ($c = oidc_jwks_cached($uri)) !== null) return $c;
    [$code, $keys] = http_req('GET', $uri);
    if ($code !== 200 || !isset($keys['keys'])) throw new RuntimeException('Signaturschlüssel (JWKS) nicht abrufbar.');
    set_setting('_oidc_jwks', json_encode(['_uri' => $uri, 'keys' => $keys['keys']]));
    return $keys;
}

function oidc_jwks_cached(string $uri): ?array
{
    $c = json_decode(setting('_oidc_jwks'), true);
    // Ältere Einträge ohne «_uri» stammen evtl. von einem früheren Anbieter → nicht verwenden
    return is_array($c) && ($c['_uri'] ?? '') === $uri && !empty($c['keys']) ? $c : null;
}

function jwk_to_pem(array $k): string
{
    if (($k['kty'] ?? '') === 'RSA') {
        return cose_to_pem([1 => 3, -1 => new CborBytes(b64u_dec($k['n'])), -2 => new CborBytes(b64u_dec($k['e']))]);
    }
    if (($k['kty'] ?? '') === 'EC' && ($k['crv'] ?? '') === 'P-256') {
        return cose_to_pem([1 => 2, -1 => 1, -2 => new CborBytes(b64u_dec($k['x'])), -3 => new CborBytes(b64u_dec($k['y']))]);
    }
    throw new RuntimeException('Schlüsseltyp nicht unterstützt.');
}

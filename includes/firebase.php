<?php
/**
 * Optional patient sign-in with Firebase Authentication (phone number + SMS code sent by Google).
 * Admin → Hospital settings: firebase_enabled, firebase_api_key, firebase_project_id, firebase_auth_domain (the web app
 * config from the Firebase console; the web API key is public by design, it ships to the browser). account.php loads
 * the Firebase JS SDK only when this is on; the browser sends back a Firebase ID token, checked here against Google's
 * public certificates with no Firebase library. The WhatsApp / SMS-gateway code stays the fallback.
 */

/** Pinned Firebase JS SDK version, loaded as ES modules from www.gstatic.com */
const FIREBASE_SDK_VERSION = '10.14.1';

/** Google's certificates for Firebase ID tokens (key ID => X.509 PEM) */
const FIREBASE_CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

/** Firebase sign-in is switched on and the web config is filled in */
function firebase_ready(): bool
{
    return setting('firebase_enabled') === '1'
        && setting('firebase_api_key') !== ''
        && (bool)preg_match('/^[a-z0-9][a-z0-9-]{3,62}$/', setting('firebase_project_id'))
        && setting('firebase_auth_domain') !== '';
}

/** The web config the browser needs (all public) */
function firebase_web_config(): array
{
    return [
        'apiKey' => setting('firebase_api_key'),
        'authDomain' => setting('firebase_auth_domain'),
        'projectId' => setting('firebase_project_id'),
    ];
}

/** Where the downloaded certificates are cached. FC_FIREBASE_CERTS_FILE (tests) points elsewhere. */
function firebase_certs_file(): string
{
    if (getenv('FC_FIREBASE_CERTS_FILE')) return getenv('FC_FIREBASE_CERTS_FILE');
    $dir = fc_cache_dir(); // data/, or the temp directory on Vercel (read-only disk)
    return $dir . ($dir === sys_get_temp_dir() ? '/fc-firebase-certs.json' : '/firebase-certs.json');
}

/**
 * Google's current signing certificates, from the cache file while its Cache-Control max-age lasts, otherwise
 * downloaded again. On a failed download an expired cache is still used (Google rotates keys slowly). [] if none.
 * @return array<string,string> kid => PEM certificate
 */
function firebase_google_certs(?int $now = null): array
{
    $now ??= time();
    $file = firebase_certs_file();
    $cached = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
    $cachedCerts = is_array($cached['certs'] ?? null) ? $cached['certs'] : [];
    if ($cachedCerts && (int)($cached['expires'] ?? 0) > $now) return $cachedCerts;
    if (!function_exists('curl_init')) return $cachedCerts;

    $maxAge = 3600;
    $ch = curl_init(FIREBASE_CERTS_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$maxAge) {
            if (stripos($line, 'cache-control:') === 0 && preg_match('/max-age=(\d+)/i', $line, $m)) $maxAge = (int)$m[1];
            return strlen($line);
        },
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $certs = $code === 200 && is_string($body) ? json_decode($body, true) : null;
    if (!is_array($certs) || !$certs) return $cachedCerts;
    $certs = array_filter($certs, fn($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH);
    $tmp = $file . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, json_encode(['expires' => $now + max(60, min($maxAge, 86400)), 'certs' => $certs])) !== false) @rename($tmp, $file);
    return $certs;
}

function firebase_b64url_decode(string $s): ?string
{
    if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $s)) return null;
    $out = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    return $out === false ? null : $out;
}

/**
 * Check a Firebase ID token as Firebase's docs describe (verify ID tokens using a third-party JWT library):
 * RS256, a kid among Google's certificates, a valid signature, exp in the future, iat and auth_time in the past,
 * aud = project ID, iss = https://securetoken.google.com/<project ID>, a non-empty sub, and a phone_number claim.
 * @param array<string,string>|null $certs kid => PEM (null: Google's, cached)
 * @return array|null the claims, or null when anything is wrong
 */
function firebase_verify_id_token(string $jwt, string $projectId, ?array $certs = null, ?int $now = null): ?array
{
    $now ??= time();
    $leeway = 60; // small clock difference between Google and this server
    if ($projectId === '' || strlen($jwt) > 8192) return null;
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) return null;
    [$h64, $p64, $s64] = $parts;
    $header = json_decode((string)firebase_b64url_decode($h64), true);
    $claims = json_decode((string)firebase_b64url_decode($p64), true);
    $sig = firebase_b64url_decode($s64);
    if (!is_array($header) || !is_array($claims) || $sig === null) return null;
    if (($header['alg'] ?? null) !== 'RS256' || !is_string($header['kid'] ?? null)) return null;

    $certs ??= firebase_google_certs($now);
    $pem = $certs[$header['kid']] ?? null;
    if (!is_string($pem)) return null;
    $key = @openssl_pkey_get_public($pem);
    if ($key === false) return null;
    if (openssl_verify($h64 . '.' . $p64, $sig, $key, OPENSSL_ALGO_SHA256) !== 1) return null;

    foreach (['exp', 'iat', 'auth_time'] as $k) if (!is_int($claims[$k] ?? null)) return null;
    if ($claims['exp'] <= $now) return null;
    if ($claims['iat'] > $now + $leeway) return null;
    if ($claims['auth_time'] > $now + $leeway) return null;
    if (($claims['aud'] ?? null) !== $projectId) return null;
    if (($claims['iss'] ?? null) !== 'https://securetoken.google.com/' . $projectId) return null;
    if (!is_string($claims['sub'] ?? null) || $claims['sub'] === '' || strlen($claims['sub']) > 128) return null;
    if (!is_string($claims['phone_number'] ?? null) || $claims['phone_number'] === '') return null;
    return $claims;
}

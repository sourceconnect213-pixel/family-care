<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Optional Firebase phone sign-in: firebase_verify_id_token() (RS256 signature, kid, exp, iat, auth_time, aud, iss,
// sub, phone_number) with a test key and self-signed certificate made here, and account.php's 'firebase' action with
// Google's certificates replaced by a cache file this test writes (FC_FIREBASE_CERTS_FILE), so nothing goes online.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());

const FB_PROJECT = 'care-test-project';

function fb_b64(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/** A key pair and a self-signed X.509 certificate, like the ones Google publishes */
function fb_keypair(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = openssl_csr_new(['commonName' => 'securetoken.system.gserviceaccount.com'], $key, ['digest_alg' => 'sha256']);
    $cert = openssl_csr_sign($csr, null, $key, 2, ['digest_alg' => 'sha256']);
    openssl_x509_export($cert, $pem);
    return [$key, $pem];
}

[$fbKey, $fbCert] = fb_keypair();
[$otherKey] = fb_keypair();
$certs = ['kid-test-1' => $fbCert];

function fb_claims(array $over = []): array
{
    $now = time();
    return array_merge([
        'iss' => 'https://securetoken.google.com/' . FB_PROJECT,
        'aud' => FB_PROJECT,
        'auth_time' => $now - 5,
        'user_id' => 'uid-123',
        'sub' => 'uid-123',
        'iat' => $now - 5,
        'exp' => $now + 3600,
        'phone_number' => '+94771234567',
        'firebase' => ['identities' => ['phone' => ['+94771234567']], 'sign_in_provider' => 'phone'],
    ], $over);
}

function fb_token(array $claims, $key, array $header = []): string
{
    $h = fb_b64(json_encode($header + ['alg' => 'RS256', 'kid' => 'kid-test-1', 'typ' => 'JWT']));
    $p = fb_b64(json_encode($claims));
    openssl_sign("$h.$p", $sig, $key, OPENSSL_ALGO_SHA256);
    return "$h.$p." . fb_b64($sig);
}

test('a valid token is accepted and its claims returned', function () use ($fbKey, $certs) {
    $c = firebase_verify_id_token(fb_token(fb_claims(), $fbKey), FB_PROJECT, $certs);
    assert_true(is_array($c), 'accepted');
    assert_same('+94771234567', $c['phone_number']);
    assert_same('0771234567', normalize_phone($c['phone_number']));
});

test('wrong aud, wrong iss, expired, future iat or auth_time, empty sub and missing phone are all rejected', function () use ($fbKey, $certs) {
    $cases = [
        'aud' => fb_claims(['aud' => 'someone-else']),
        'iss' => fb_claims(['iss' => 'https://securetoken.google.com/someone-else']),
        'expired' => fb_claims(['exp' => time() - 1]),
        'future iat' => fb_claims(['iat' => time() + 600]),
        'future auth_time' => fb_claims(['auth_time' => time() + 600]),
        'empty sub' => fb_claims(['sub' => '']),
        'string exp' => fb_claims(['exp' => (string)(time() + 3600)]),
    ];
    $noPhone = fb_claims();
    unset($noPhone['phone_number']);
    $cases['missing phone'] = $noPhone;
    $noSub = fb_claims();
    unset($noSub['sub']);
    $cases['missing sub'] = $noSub;
    foreach ($cases as $name => $claims) {
        assert_same(null, firebase_verify_id_token(fb_token($claims, $fbKey), FB_PROJECT, $certs), $name);
    }
});

test('a bad signature, an unknown kid, alg none or HS256, and junk are rejected', function () use ($fbKey, $otherKey, $certs, $fbCert) {
    assert_same(null, firebase_verify_id_token(fb_token(fb_claims(), $otherKey), FB_PROJECT, $certs), 'signed by another key');
    assert_same(null, firebase_verify_id_token(fb_token(fb_claims(), $fbKey, ['kid' => 'kid-unknown']), FB_PROJECT, $certs), 'unknown kid');
    [$h, $p, $s] = explode('.', fb_token(fb_claims(), $fbKey));
    $tampered = fb_b64(json_encode(fb_claims(['phone_number' => '+94770000000'])));
    assert_same(null, firebase_verify_id_token("$h.$tampered.$s", FB_PROJECT, $certs), 'claims changed after signing');
    $none = fb_b64(json_encode(['alg' => 'none', 'kid' => 'kid-test-1'])) . '.' . fb_b64(json_encode(fb_claims())) . '.';
    assert_same(null, firebase_verify_id_token($none, FB_PROJECT, $certs), 'alg none');
    // HS256 "signed" with the public certificate as the secret: the classic algorithm confusion
    $hh = fb_b64(json_encode(['alg' => 'HS256', 'kid' => 'kid-test-1']));
    $pp = fb_b64(json_encode(fb_claims()));
    $hs = "$hh.$pp." . fb_b64(hash_hmac('sha256', "$hh.$pp", $fbCert, true));
    assert_same(null, firebase_verify_id_token($hs, FB_PROJECT, $certs), 'HS256');
    foreach (['', 'abc', 'a.b', 'a.b.c', '...', fb_token(fb_claims(), $fbKey) . '.x'] as $junk) {
        assert_same(null, firebase_verify_id_token($junk, FB_PROJECT, $certs), "junk '$junk'");
    }
    assert_same(null, firebase_verify_id_token(fb_token(fb_claims(), $fbKey), '', $certs), 'no project');
});

test('certificates come from the cache file while it is fresh', function () use ($fbKey, $certs) {
    $file = tempnam(sys_get_temp_dir(), 'fc-fbcerts-');
    on_test_exit(fn() => @unlink($file));
    file_put_contents($file, json_encode(['expires' => time() + 3600, 'certs' => $certs]));
    putenv("FC_FIREBASE_CERTS_FILE=$file");
    assert_same($certs, firebase_google_certs());
    assert_true(is_array(firebase_verify_id_token(fb_token(fb_claims(), $fbKey), FB_PROJECT)), 'verified with cached certs');
});

// ---- account.php ----
$certFile = tempnam(sys_get_temp_dir(), 'fc-fbcerts-');
on_test_exit(fn() => @unlink($certFile));
file_put_contents($certFile, json_encode(['expires' => time() + 86400, 'certs' => $certs]));
putenv("FC_FIREBASE_CERTS_FILE=$certFile");
putenv('FC_SMS_MOCK_URL=http://127.0.0.1:9/'); // nothing may really be sent

function fb_settings(array $values): void
{
    $st = db()->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    foreach ($values as $k => $v) $st->execute([$v, $k]);
}

fb_settings(['firebase_enabled' => '1', 'firebase_api_key' => 'AIzaTestKey', 'firebase_project_id' => FB_PROJECT, 'firebase_auth_domain' => FB_PROJECT . '.firebaseapp.com']);
$base = start_server();

function fb_post(Client $c, array $fields): Response
{
    return $c->post('account.php', $fields + ['csrf' => $c->get('account.php')->csrf(), 'action' => 'firebase']);
}

test('switched on, the sign-in page loads the Firebase script with the web config; the old form still works without it', function () use ($base) {
    $body = (new Client($base))->get('account.php')->body;
    assert_contains($body, 'assets/js/account-firebase.js');
    assert_contains($body, 'type="module"');
    assert_contains($body, 'data-sdk="' . FIREBASE_SDK_VERSION . '"');
    assert_contains($body, '&quot;projectId&quot;:&quot;' . FB_PROJECT . '&quot;');
    assert_contains($body, 'name="action" value="send"');
    assert_contains($body, 'Send my code');
});

test('a valid Firebase token for the typed number signs the patient in and registers them', function () use ($base, $fbKey) {
    $c = new Client($base);
    $r = fb_post($c, ['name' => 'Firebase Patient', 'phone' => '077 123 4567', 'id_token' => fb_token(fb_claims(), $fbKey)]);
    assert_same(302, $r->code);
    $page = $c->get('account.php')->body;
    assert_contains($page, 'Hello, Firebase Patient');
    assert_true(db()->query("SELECT last_login_at FROM patients WHERE phone = '0771234567'")->fetchColumn() !== null, 'last login saved');
});

test('a token for another number, a stale sign-in or a bad token is refused', function () use ($base, $fbKey, $otherKey) {
    db()->exec('DELETE FROM login_attempts');
    $c = new Client($base);
    $r = fb_post($c, ['name' => 'Wrong Number', 'phone' => '0771234500', 'id_token' => fb_token(fb_claims(), $fbKey)]);
    assert_same(200, $r->code);
    assert_contains($r->body, 'could not sign you in');
    $r = fb_post($c, ['name' => 'Stale', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(['auth_time' => time() - 1200]), $fbKey)]);
    assert_contains($r->body, 'could not sign you in');
    $r = fb_post($c, ['name' => 'Forged', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(), $otherKey)]);
    assert_contains($r->body, 'could not sign you in');
    assert_not_contains($c->get('account.php')->body, 'Hello,');
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM patients WHERE phone = '0771234500'")->fetchColumn());
});

test('five bad tokens from one device block even a good one for 15 minutes', function () use ($base, $fbKey, $otherKey) {
    db()->exec('DELETE FROM login_attempts');
    $c = new Client($base);
    for ($i = 0; $i < 5; $i++) fb_post($c, ['name' => 'Guesser', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(), $otherKey)]);
    $r = fb_post($c, ['name' => 'Guesser', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(), $fbKey)]);
    assert_contains($r->body, 'Too many');
    assert_not_contains($c->get('account.php')->body, 'Hello,');
    db()->exec('DELETE FROM login_attempts');
});

test('the name is still required', function () use ($base, $fbKey) {
    $c = new Client($base);
    $r = fb_post($c, ['name' => 'A', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(), $fbKey)]);
    assert_same(200, $r->code);
    assert_not_contains($c->get('account.php')->body, 'Hello,');
});

test('switched off, no Firebase script is loaded and even a valid token is refused', function () use ($base, $fbKey) {
    fb_settings(['firebase_enabled' => '0']);
    try {
        $c = new Client($base);
        $body = $c->get('account.php')->body;
        assert_not_contains($body, 'account-firebase.js');
        assert_not_contains($body, 'firebasejs');
        assert_not_contains($body, 'data-firebase');
        $r = fb_post($c, ['name' => 'Firebase Patient', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(), $fbKey)]);
        assert_same(200, $r->code);
        assert_contains($r->body, 'switched off');
        assert_not_contains($c->get('account.php')->body, 'Hello,');
    } finally {
        fb_settings(['firebase_enabled' => '1']);
    }
});

test('the Firebase action needs the CSRF token', function () use ($base, $fbKey) {
    $c = new Client($base);
    $c->get('account.php');
    $r = $c->post('account.php', ['csrf' => 'nope', 'action' => 'firebase', 'name' => 'X Y', 'phone' => '0771234567', 'id_token' => fb_token(fb_claims(), $fbKey)]);
    assert_same(400, $r->code);
    assert_not_contains($c->get('account.php')->body, 'Hello,');
});

test('admin Hospital settings saves the Firebase settings and keeps the WhatsApp token box a password field', function () use ($base, $seed) {
    $c = new Client($base);
    $login = $c->get('admin/login.php');
    assert_same(302, $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]])->code, 'sign in');
    $page = $c->get('admin/settings.php');
    assert_same(200, $page->code);
    foreach (['firebase_enabled', 'firebase_api_key', 'firebase_project_id', 'firebase_auth_domain'] as $k) assert_contains($page->body, 'name="' . $k . '"');
    assert_contains($page->body, 'type="password" name="wa_token"');
    preg_match_all('/<(?:input|textarea|select)[^>]*name="([a-z_]+)"[^>]*>/', $page->body, $m);
    $fields = ['csrf' => $page->csrf()];
    foreach (array_unique($m[1]) as $name) if ($name !== 'csrf') $fields[$name] = setting($name);
    $fields = array_merge($fields, ['firebase_enabled' => '1', 'firebase_api_key' => 'AIzaSaved', 'firebase_project_id' => ' My-Project ', 'firebase_auth_domain' => 'my-project.firebaseapp.com', 'otp_channel' => 'whatsapp', 'wa_token' => '']);
    assert_same(302, $c->post('admin/settings.php', $fields)->code);
    $saved = db()->query("SELECT skey, svalue FROM settings WHERE skey LIKE 'firebase_%' OR skey = 'otp_channel'")->fetchAll(PDO::FETCH_KEY_PAIR);
    assert_same('1', $saved['firebase_enabled']);
    assert_same('AIzaSaved', $saved['firebase_api_key']);
    assert_same('my-project', $saved['firebase_project_id']);
    assert_same('whatsapp', $saved['otp_channel'], 'the sign-in channel select saves');
    assert_contains($c->get('admin/settings.php')->body, '<option value="1" selected>');
    fb_settings(['firebase_api_key' => 'AIzaTestKey', 'firebase_project_id' => FB_PROJECT, 'otp_channel' => 'sms']);
});

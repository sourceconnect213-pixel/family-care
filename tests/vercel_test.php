<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Hosting on Vercel: the front controller (api/index.php), sessions and uploaded files in the database, media.php from
// the database, photos without GD, the 4 MB upload limit, cache files in the temp directory, FC_DB_EMULATE_PREPARES.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$root = dirname(__DIR__);
$seed = seed_sample_data(db());
$tmp = [];
on_test_exit(function () use (&$tmp) {
    foreach ($tmp as $f) @unlink($f);
    try { db()->exec("DELETE FROM files WHERE fkey LIKE 'site/%' OR fkey LIKE 'doctors/%' OR fkey LIKE 'private/%'"); } catch (Throwable $e) {}
});

/* ------------------------------------------------------------ helpers ------------------------------------------------------------ */

/** php -S with api/index.php as the router (as on Vercel); returns the base URL */
function start_router(array $env = []): string
{
    global $root;
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
    $port = (int)explode(':', stream_socket_get_name($sock, false))[1];
    fclose($sock);
    $env = $env + getenv();
    $env['FC_I18N_STRICT'] = '1';
    $proc = proc_open(['php', '-S', "127.0.0.1:$port", "$root/api/index.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root, $env);
    on_test_exit(function () use ($proc) {
        proc_terminate($proc);
        proc_close($proc);
    });
    for ($i = 0; $i < 100; $i++) {
        $c = @fsockopen('127.0.0.1', $port, $errno, $err, 0.2);
        if ($c) { fclose($c); return "http://127.0.0.1:$port/"; }
        usleep(100000);
    }
    throw new RuntimeException('router server did not start');
}

/** A raw request (path sent as is, extra headers); returns [status, headers (lower-case name => [values]), body] */
function raw_get(string $base, string $path, array $headers = [], ?array $post = null): array
{
    $h = [];
    $ch = curl_init(rtrim($base, '/') . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30, CURLOPT_PATH_AS_IS => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$h) {
            if (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $h[strtolower(trim($k))][] = trim($v);
            }
            return strlen($line);
        },
    ]);
    if ($post !== null) curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
    $body = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $h, $body];
}

/** Run PHP code in a child process (functions.php loaded); returns its JSON output decoded */
function child_run(string $code, array $env = [], array $phpArgs = []): mixed
{
    global $root, $tmp;
    $script = tempnam(sys_get_temp_dir(), 'fc-vc-') . '.php';
    $tmp[] = $script;
    file_put_contents($script, '<?php require ' . var_export("$root/includes/functions.php", true) . '; ' . $code);
    $p = proc_open([PHP_BINARY, ...$phpArgs, $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env + getenv());
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    proc_close($p);
    $r = json_decode($out, true);
    if ($r === null) throw new RuntimeException("child output: $out $err");
    return $r;
}

function jpeg_with_exif(int $orientation): string
{
    global $tmp;
    $im = imagecreatetruecolor(400, 200);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 20, 20));
    ob_start();
    imagejpeg($im);
    $jpeg = ob_get_clean();
    $tiff = "II*\0\x08\0\0\0" . "\x01\0" . "\x12\x01\x03\0\x01\0\0\0" . chr($orientation) . "\0\0\0" . "\0\0\0\0" . 'GPS-SECRET-LOCATION';
    $app1 = "\xFF\xE1" . pack('n', 2 + 6 + strlen($tiff)) . "Exif\0\0" . $tiff;
    $f = tempnam(sys_get_temp_dir(), 'fc-exif-') . '.jpg';
    $tmp[] = $f;
    file_put_contents($f, substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2));
    return $f;
}

/* ------------------------------------------------------------ front controller ------------------------------------------------------------ */

$base = start_router();

test('front controller: real pages run, folders get index.php, /admin gets its slash', function () use ($base) {
    foreach (['/', '/index.php', '/doctors.php', '/opd.php', '/admin/login.php', '/portal/login.php', '/doctors.php?q=a'] as $p) {
        [$code] = raw_get($base, $p);
        assert_same(200, $code, $p);
    }
    [$code, $h] = raw_get($base, '/admin/');
    assert_same(302, $code, '/admin/ asks for a sign-in');
    assert_contains($h['location'][0] ?? '', 'login.php');
    [$code, $h] = raw_get($base, '/admin?x=1');
    assert_same(301, $code);
    assert_same('/admin/?x=1', $h['location'][0] ?? '');
    [$code] = raw_get($base, '/portal/');
    assert_same(302, $code);
});

test('front controller: base_url() sees the page\'s own folder', function () use ($base) {
    [, , $root] = raw_get($base, '/');
    assert_contains($root, 'href="assets/css/fc-base.css');
    [, , $admin] = raw_get($base, '/admin/login.php');
    assert_contains($admin, 'href="../assets/css/fc-base.css');
    [, , $portal] = raw_get($base, '/portal/login.php');
    assert_contains($portal, 'href="../assets/css/fc-base.css');
});

test('front controller: static assets are served; scripts, data and tricks answer 404', function () use ($base) {
    [$code, $h] = raw_get($base, '/assets/css/fc-base.css');
    assert_same(200, $code);
    assert_contains($h['content-type'][0] ?? '', 'text/css');
    foreach (['/includes/config.php', '/includes/db.php', '/includes/', '/tests/run.php', '/tools/check-pages.php', '/docs/', '/data/family_care.sqlite',
        '/uploads/private/x.pdf', '/api/index.php', '/api/php.ini', '/vendor/x.php', '/node_modules/x.js', '/.git/config', '/.htaccess', '/admin/.htaccess',
        '/../includes/config.php', '/%2e%2e/includes/config.php', '/..%2fincludes/config.php', '/admin/%2e%2e/includes/config.php', '/admin/../includes/db.php',
        '/%252e%252e/includes/config.php', '/doctors.php%00.css', '/doctors.php%00', "/admin%5c..%5cincludes/config.php", '/admin/_layout.php', '/admin/_a5.php',
        '/portal/_layout.php', '/nope.php', '/admin/nope.php', '/a/b/c.php', '/doctors.php/extra', '/README.md', '/assets/../includes/config.php',
        '/INCLUDES/config.php', '/includes//config.php'] as $p) {
        [$code, , $body] = raw_get($base, $p);
        assert_same(404, $code, $p);
        assert_not_contains($body, '<?php');
        assert_not_contains($body, 'DB_PASS');
    }
    // an unknown page in the root folder gets the site's own 404 page
    [$code, , $body] = raw_get($base, '/nope.php');
    assert_contains($body, 'Page not found');
});

test('front controller on Vercel: HTTPS and the visitor address come from Vercel\'s headers; sessions live in the database', function () use ($seed) {
    $vbase = start_router(['VERCEL' => '1']);
    [$code, $h, $body] = raw_get($vbase, '/admin/login.php', ['X-Forwarded-Proto: https']);
    assert_same(200, $code);
    $cookie = implode("\n", $h['set-cookie'] ?? []);
    assert_contains($cookie, 'fcsess=');
    assert_contains(strtolower($cookie), 'secure');
    assert_contains(strtolower($cookie), 'httponly');
    assert_contains(strtolower($cookie), 'samesite=lax');
    preg_match('/fcsess=([^;]+)/', $cookie, $m);
    $sid = $m[1];
    $row = db()->prepare('SELECT data FROM sessions WHERE id = ?');
    $row->execute([$sid]);
    $data = (string)$row->fetchColumn();
    $row->closeCursor(); // SQLite: an open cursor would keep this connection on an old snapshot
    assert_contains($data, 'csrf');
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $body, $c);
    // a wrong password, from 203.0.113.9 as Vercel reports it: the attempt is counted for that address
    db()->exec('DELETE FROM login_attempts');
    raw_get($vbase, '/admin/login.php', ['X-Forwarded-Proto: https', 'X-Real-IP: 203.0.113.9', 'X-Forwarded-For: 203.0.113.9', "Cookie: fcsess=$sid"],
        ['csrf' => $c[1], 'username' => $seed['admin'][0], 'password' => 'wrong-password']);
    assert_same(['203.0.113.9'], db()->query('SELECT ip FROM login_attempts')->fetchAll(PDO::FETCH_COLUMN));
    // a real sign-in keeps working across requests with the session in the database
    [, $h2, $b2] = raw_get($vbase, '/admin/login.php', ['X-Forwarded-Proto: https']);
    preg_match('/fcsess=([^;]+)/', implode("\n", $h2['set-cookie']), $m2);
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $b2, $c2);
    [$code, $h3] = raw_get($vbase, '/admin/login.php', ['X-Forwarded-Proto: https', "Cookie: fcsess={$m2[1]}"],
        ['csrf' => $c2[1], 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);
    assert_same(302, $code, 'signed in');
    preg_match('/fcsess=([^;]+)/', implode("\n", $h3['set-cookie'] ?? []), $m3); // the id is renewed at sign-in
    [$code, , $dash] = raw_get($vbase, '/admin/index.php', ['X-Forwarded-Proto: https', 'Cookie: fcsess=' . ($m3[1] ?? $m2[1])]);
    assert_same(200, $code, 'the dashboard opens with the database session');
    assert_contains($dash, 'Sign out');
    // without Vercel, the same header changes nothing
    global $base;
    [, $h4] = raw_get($base, '/admin/login.php', ['X-Forwarded-Proto: https']);
    assert_true(!str_contains(strtolower(implode("\n", $h4['set-cookie'] ?? [])), 'secure'), 'no Secure cookie over plain HTTP off Vercel');
});

/* ------------------------------------------------------------ database sessions ------------------------------------------------------------ */

test('database sessions: write, read, update, binary data, validateId, destroy and gc', function () {
    $h = new DbSessionHandler(db());
    $id = bin2hex(random_bytes(16));
    assert_same('', $h->read($id));
    assert_same(false, $h->validateId($id));
    assert_true($h->write($id, 'csrf|s:4:"abcd";'));
    assert_same('csrf|s:4:"abcd";', (new DbSessionHandler(db()))->read($id));
    assert_true($h->validateId($id));
    $h->write($id, 'name|s:5:"Ruwan";');
    assert_same('name|s:5:"Ruwan";', (new DbSessionHandler(db()))->read($id));
    $bin = "obj|O:1:\"X\":1:{s:4:\"\0X\0p\";s:3:\"\xff\xfe\0\";}b64:";
    $h->write($id, $bin);
    assert_same($bin, (new DbSessionHandler(db()))->read($id), 'NUL bytes and invalid UTF-8 survive');
    assert_same(1, (int)db()->query("SELECT COUNT(*) FROM sessions WHERE id = " . db()->quote($id))->fetchColumn());
    assert_true($h->updateTimestamp($id, $bin));
    $h->destroy($id);
    assert_same('', (new DbSessionHandler(db()))->read($id));
    $old = bin2hex(random_bytes(16));
    $h->write($old, 'a|i:1;');
    db()->prepare('UPDATE sessions SET updated_at = ? WHERE id = ?')->execute([time() - 100000, $old]);
    assert_same('', (new DbSessionHandler(db()))->read($old), 'an expired session reads as empty');
    assert_true($h->gc(3600) >= 1);
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM sessions WHERE id = " . db()->quote($old))->fetchColumn());
});

test('database sessions are on with FC_SESSIONS=db or on Vercel, off otherwise', function () {
    assert_same(false, child_run('echo json_encode(session_db_enabled());'));
    assert_same(true, child_run('echo json_encode(session_db_enabled());', ['FC_SESSIONS' => 'db']));
    assert_same(true, child_run('echo json_encode(session_db_enabled());', ['VERCEL' => '1']));
    assert_same(false, child_run('echo json_encode(session_db_enabled());', ['VERCEL' => '1', 'FC_SESSIONS' => 'files']));
});

/* ------------------------------------------------------------ database storage ------------------------------------------------------------ */

test('storage backend: local by default, the database on Vercel or with FC_STORAGE=db', function () {
    assert_same('local', child_run('echo json_encode(storage_backend());'));
    assert_same('db', child_run('echo json_encode(storage_backend());', ['VERCEL' => '1']));
    assert_same('db', child_run('echo json_encode(storage_backend());', ['FC_STORAGE' => 'db']));
    assert_same('local', child_run('echo json_encode(storage_backend());', ['VERCEL' => '1', 'FC_STORAGE' => 'local']));
});

$dbStorageRoundTrip = '
    $out = [];
    $bin = "\0\x01\xff\xfe" . str_repeat("\0", 10) . "PNG\r\n\x1a\n" . random_bytes(64);
    $big = random_bytes(1024 * 1024 + 7);
    foreach (["private/aaaaaaaaaaaaaaaaaaaaaaaa.pdf" => $bin, "site/bbbbbbbbbbbbbbbbbbbb.mp4" => $big] as $key => $bytes) {
        $f = tempnam(sys_get_temp_dir(), "fc-st-");
        file_put_contents($f, $bytes);
        $put = storage_put($key, $f, "application/octet-stream");
        unlink($f);
        $out[$key] = ["put" => $put, "exists" => storage_exists($key), "same" => storage_get($key) === $bytes, "size" => strlen((string)storage_get($key)) === strlen($bytes)];
        $out[$key]["deleted"] = storage_delete($key) && !storage_exists($key) && storage_get($key) === null;
    }
    $out["local_untouched"] = !is_file(STORAGE_LOCAL_ROOT . "/private/aaaaaaaaaaaaaaaaaaaaaaaa.pdf");
    $out["url"] = storage_public_url("site/bbbbbbbbbbbbbbbbbbbb.mp4");
    $out["private_url"] = storage_public_url("private/aaaaaaaaaaaaaaaaaaaaaaaa.pdf");
    echo json_encode($out);';

test('database storage: binary bytes with NULs and a 1 MB file round trip; private files get no address', function () use ($dbStorageRoundTrip) {
    $r = child_run($dbStorageRoundTrip, ['FC_STORAGE' => 'db']);
    foreach (['private/aaaaaaaaaaaaaaaaaaaaaaaa.pdf', 'site/bbbbbbbbbbbbbbbbbbbb.mp4'] as $k) {
        assert_same(['put' => true, 'exists' => true, 'same' => true, 'size' => true, 'deleted' => true], $r[$k], $k);
    }
    assert_true($r['local_untouched'], 'nothing written to uploads/');
    assert_same('media.php?f=site/bbbbbbbbbbbbbbbbbbbb.mp4', $r['url']);
    assert_same(null, $r['private_url']);
});

test('database storage with FC_DB_EMULATE_PREPARES=1 (Supabase transaction pooler) round trips the same', function () use ($dbStorageRoundTrip) {
    $r = child_run($dbStorageRoundTrip, ['FC_STORAGE' => 'db', 'FC_DB_EMULATE_PREPARES' => '1']);
    assert_same(true, $r['site/bbbbbbbbbbbbbbbbbbbb.mp4']['same']);
    assert_same(true, $r['private/aaaaaaaaaaaaaaaaaaaaaaaa.pdf']['same']);
});

test('FC_DB_EMULATE_PREPARES: emulated prepares; FC_DB_ROLE_DEFAULTS=1 skips the per-connection SETs (PostgreSQL)', function () {
    if (!db_is_pgsql()) {
        assert_true(true);
        return;
    }
    $r = child_run('$p = db_connect(); echo json_encode([$p->getAttribute(PDO::ATTR_EMULATE_PREPARES), $p->query("SHOW search_path")->fetchColumn()]);', ['FC_DB_EMULATE_PREPARES' => '1']);
    assert_same([true, DB_SCHEMA], $r);
    $r = child_run('$p = db_connect(); echo json_encode($p->query("SHOW search_path")->fetchColumn());', ['FC_DB_EMULATE_PREPARES' => '1', 'FC_DB_ROLE_DEFAULTS' => '1']);
    assert_true($r !== DB_SCHEMA, 'the role default is trusted, no SET');
    $r = child_run('$p = db_connect(); echo json_encode($p->query("SHOW search_path")->fetchColumn());', ['FC_DB_ROLE_DEFAULTS' => '1', 'FC_DB_EMULATE_PREPARES' => '']);
    assert_same(DB_SCHEMA, $r, 'without emulated prepares the SETs stay');
});

/* ------------------------------------------------------------ media.php from the database ------------------------------------------------------------ */

test('media.php serves database files with long caching, ETag, 304 and Range; never private/', function () {
    $vbase = start_router(['VERCEL' => '1']);
    $photo = random_bytes(3000);
    putenv('FC_STORAGE=db');
    try {
        $f = tempnam(sys_get_temp_dir(), 'fc-m-');
        global $tmp;
        $tmp[] = $f;
        file_put_contents($f, $photo);
        assert_true(storage_put('site/0123456789abcdef0123.jpg', $f, 'image/jpeg'));
        assert_true(storage_put('private/0123456789abcdef0123.pdf', $f, 'application/pdf'));
    } finally {
        putenv('FC_STORAGE');
    }
    [$code, $h, $body] = raw_get($vbase, '/media.php?f=site/0123456789abcdef0123.jpg');
    assert_same(200, $code);
    assert_same($photo, $body);
    assert_same('image/jpeg', $h['content-type'][0] ?? '');
    $cc = $h['cache-control'][0] ?? '';
    foreach (['public', 'max-age=31536000', 's-maxage=31536000', 'immutable'] as $part) assert_contains($cc, $part);
    assert_true(!isset($h['set-cookie']), 'no session cookie on a cacheable file');
    $etag = $h['etag'][0] ?? '';
    assert_true($etag !== '', 'ETag');
    [$code] = raw_get($vbase, '/media.php?f=site/0123456789abcdef0123.jpg', ["If-None-Match: $etag"]);
    assert_same(304, $code);
    [$code, $h, $body] = raw_get($vbase, '/media.php?f=site/0123456789abcdef0123.jpg', ['Range: bytes=10-19']);
    assert_same(206, $code);
    assert_same(substr($photo, 10, 10), $body);
    assert_same('bytes 10-19/3000', $h['content-range'][0] ?? '');
    [$code] = raw_get($vbase, '/media.php?f=site/0123456789abcdef0123.jpg', ['Range: bytes=5000-']);
    assert_same(416, $code);
    foreach (['private/0123456789abcdef0123.pdf', 'site/ffffffffffffffffffff.jpg', 'site/../private/0123456789abcdef0123.pdf', 'other/0123456789abcdef0123.jpg'] as $k) {
        [$code, , $body] = raw_get($vbase, '/media.php?f=' . rawurlencode($k));
        assert_same(404, $code, $k);
        assert_true($body !== $photo, $k);
    }
});

/* ------------------------------------------------------------ photos without GD ------------------------------------------------------------ */

test('without GD a photo is stored as its checked original, metadata gone, upright; photo_url and delete_photo follow', function () {
    $f = jpeg_with_exif(6);
    $r = child_run('
        $f = ' . var_export($f, true) . ';
        $res = save_photo(["name" => "p.jpg", "tmp_name" => $f, "error" => 0, "size" => filesize($f)], "doctors", null, 800);
        $name = $res[0];
        $full = $name ? storage_get(photo_key($name, "doctors")) : null;
        $card = $name ? storage_get(photo_key(photo_card_name($name), "doctors")) : null;
        $tmp = tempnam(sys_get_temp_dir(), "o"); file_put_contents($tmp, (string)$full);
        $o = (int)(@exif_read_data($tmp)["Orientation"] ?? 0); $size = @getimagesize($tmp); unlink($tmp);
        $text = file_put_contents($tmp2 = tempnam(sys_get_temp_dir(), "t") . ".jpg", "not an image");
        $bad = save_photo(["name" => "x.jpg", "tmp_name" => $tmp2, "error" => 0, "size" => 12], "doctors", null, 800); unlink($tmp2);
        $url = photo_url($name, "doctors", true);
        delete_photo($name, "doctors");
        echo json_encode(["gd" => photo_gd_available(), "err" => $res[1], "name" => $name, "same" => $full === $card,
            "gps" => str_contains((string)$full, "GPS-SECRET"), "orientation" => $o, "w" => $size[0] ?? 0, "url" => $url, "bad" => $bad[1],
            "gone" => !storage_exists(photo_key($name, "doctors")) && !storage_exists(photo_key(photo_card_name($name), "doctors"))]);',
        ['FC_STORAGE' => 'db'], ['-d', 'disable_functions=imagecreatefromstring,imagescale,imagejpeg,imagecreatetruecolor']);
    assert_same(false, $r['gd'], 'GD switched off in the child');
    assert_same(null, $r['err']);
    assert_true((bool)preg_match(PHOTO_NAME_PATTERN, (string)$r['name']), 'a photo name');
    assert_true($r['same'], 'the card copy is the same bytes');
    assert_same(false, $r['gps'], 'EXIF (GPS) stripped');
    assert_same(6, $r['orientation'], 'orientation kept');
    assert_same(400, $r['w'], 'still a valid JPEG');
    assert_same('media.php?f=doctors/' . photo_card_name($r['name']), $r['url']);
    assert_same('Photo must be a JPG, PNG or WebP image.', $r['bad'], 'the checks still apply');
    assert_true($r['gone'], 'delete_photo removed both copies');
});

test('photo_jpeg_strip_metadata leaves non-JPEG and broken bytes alone', function () {
    assert_same('not a jpeg', photo_jpeg_strip_metadata('not a jpeg'));
    assert_same("\xFF\xD8\xFF\xE1\x00", photo_jpeg_strip_metadata("\xFF\xD8\xFF\xE1\x00"));
});

/* ------------------------------------------------------------ limits and cache files ------------------------------------------------------------ */

test('uploads are capped at 4 MB on Vercel and keep their limits elsewhere; forms say so', function () {
    assert_same([3, 5, 10, 25], child_run('echo json_encode([upload_mb(3), upload_mb(5), upload_mb(10), upload_mb(25)]);'));
    assert_same([3, 4, 4, 4], child_run('echo json_encode([upload_mb(3), upload_mb(5), upload_mb(10), upload_mb(25)]);', ['VERCEL' => '1']));
    global $base;
    [, , $body] = raw_get($base, '/careers.php');
    if (str_contains($body, 'f-job-cv')) assert_contains($body, 'up to 5 MB');
    $vbase = start_router(['VERCEL' => '1']);
    [, , $body] = raw_get($vbase, '/careers.php');
    if (str_contains($body, 'f-job-cv')) assert_contains($body, 'up to 4 MB');
    $r = child_run('echo json_encode(save_photo(["name" => "a.jpg", "tmp_name" => ' . var_export(jpeg_with_exif(1), true) . ', "error" => 0, "size" => 4300000], "site", null, 1600));', ['VERCEL' => '1', 'FC_STORAGE' => 'db']);
    assert_same('Photo must be smaller than 4 MB.', $r[1]);
});

test('cache files go to data/ as before, to the temp directory on Vercel', function () use ($root) {
    $local = child_run('echo json_encode(fc_cache_dir());', ['FC_FIREBASE_CERTS_FILE' => '']);
    assert_true($local === "$root/data" || $local === sys_get_temp_dir(), 'data/ when writable');
    assert_same(sys_get_temp_dir(), child_run('echo json_encode(fc_cache_dir());', ['VERCEL' => '1']));
    assert_same(sys_get_temp_dir() . '/fc-firebase-certs.json', child_run('putenv("FC_FIREBASE_CERTS_FILE"); echo json_encode(firebase_certs_file());', ['VERCEL' => '1']));
});

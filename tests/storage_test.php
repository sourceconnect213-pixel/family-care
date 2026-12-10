<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// File storage (includes/storage.php, includes/s3.php): local uploads/ by default, Cloudflare R2 when R2_BUCKET is set.
// R2 is tested against a fake S3 server (tests/fixtures/fake_s3.php) that checks every request's SigV4 signature.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$root = dirname(__DIR__);
$prepend = __DIR__ . '/fixtures/r2_config.php';

/* ------------------------------------------------------------ helpers ------------------------------------------------------------ */

function free_port(): int
{
    $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
    $port = (int)explode(':', stream_socket_get_name($sock, false))[1];
    fclose($sock);
    return $port;
}

function rm_tree(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
}

/** Start the fake S3 server; returns [endpoint URL, directory holding its buckets] */
function start_fake_s3(): array
{
    $dir = sys_get_temp_dir() . '/fc-fake-s3-' . bin2hex(random_bytes(4));
    mkdir($dir);
    $port = free_port();
    $proc = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__ . '/fixtures/fake_s3.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes, __DIR__, getenv() + ['FAKE_S3_DIR' => $dir]);
    on_test_exit(function () use ($proc, $dir) {
        proc_terminate($proc);
        proc_close($proc);
        rm_tree($dir);
    });
    for ($i = 0; $i < 100; $i++) {
        $c = @fsockopen('127.0.0.1', $port, $errno, $err, 0.2);
        if ($c) { fclose($c); return ["http://127.0.0.1:$port", $dir]; }
        usleep(100000);
    }
    throw new RuntimeException('fake S3 server did not start');
}

/** Run PHP code in a child process with R2 switched on (via tests/fixtures/r2_config.php); returns its JSON output decoded */
function r2_run(string $code, array $env, array $args = []): mixed
{
    global $root, $prepend;
    // a script file, not -r: auto_prepend_file applies only to files. It stops at once if R2 is somehow not on, so a
    // broken test can never write into the real uploads/ folder.
    $script = tempnam(sys_get_temp_dir(), 'fc-r2-') . '.php';
    file_put_contents($script, '<?php require ' . var_export("$root/includes/functions.php", true) . ';'
        . ' if (!storage_is_r2()) { fwrite(STDERR, "R2 is not on in the child"); exit(1); } ' . $code);
    on_test_exit(function () use ($script) { @unlink($script); @unlink(substr($script, 0, -4)); });
    $p = proc_open([PHP_BINARY, '-d', "auto_prepend_file=$prepend", $script, ...$args],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env + getenv());
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    proc_close($p);
    $r = json_decode($out, true);
    if ($r === null && trim($out) !== 'null') throw new AssertionFailed("child output: $out $err");
    return $r;
}

function fake_log(string $dir): string
{
    return (string)@file_get_contents("$dir/requests.log");
}

/* ------------------------------------------------------------ (a) SigV4 ------------------------------------------------------------ */

test('SigV4 matches the AWS published example: GET object with a Range header', function () {
    $sig = s3_sign('GET', '/test.txt', [], ['Host' => 'examplebucket.s3.amazonaws.com', 'Range' => 'bytes=0-9',
        'x-amz-content-sha256' => S3_EMPTY_SHA256, 'x-amz-date' => '20130524T000000Z'], S3_EMPTY_SHA256,
        'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1', 's3', '20130524T000000Z');
    assert_same('f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $sig['signature']);
    assert_same('AWS4-HMAC-SHA256 Credential=AKIAIOSFODNN7EXAMPLE/20130524/us-east-1/s3/aws4_request, '
        . 'SignedHeaders=host;range;x-amz-content-sha256;x-amz-date, Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $sig['authorization']);
    assert_same("GET\n/test.txt\n\nhost:examplebucket.s3.amazonaws.com\nrange:bytes=0-9\nx-amz-content-sha256:" . S3_EMPTY_SHA256
        . "\nx-amz-date:20130524T000000Z\n\nhost;range;x-amz-content-sha256;x-amz-date\n" . S3_EMPTY_SHA256, $sig['canonical_request']);
});

test('SigV4 matches the AWS published example: PUT object with a signed body hash', function () {
    $body = 'Welcome to Amazon S3.';
    $hash = hash('sha256', $body);
    assert_same('44ce7dd67c959e0d3524ffac1771dfbba87d2b6b4b4e99e42034a8b803f8b072', $hash);
    assert_same('test%24file.text', s3_uri_encode('test$file.text'));
    $sig = s3_sign('PUT', '/test%24file.text', [], ['Host' => 'examplebucket.s3.amazonaws.com', 'Date' => 'Fri, 24 May 2013 00:00:00 GMT',
        'x-amz-date' => '20130524T000000Z', 'x-amz-storage-class' => 'REDUCED_REDUNDANCY', 'x-amz-content-sha256' => $hash], $hash,
        'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1', 's3', '20130524T000000Z');
    assert_same('98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd', $sig['signature']);
});

/* ------------------------------------------------------------ (c) local mode ------------------------------------------------------------ */

test('without R2_BUCKET files stay in uploads/ with the same addresses as before', function () {
    assert_true(!storage_is_r2(), 'local by default');
    $name = bin2hex(random_bytes(10)) . '.jpg';
    $src = tempnam(sys_get_temp_dir(), 'fc-st-');
    file_put_contents($src, 'local bytes');
    on_test_exit(function () use ($src, $name) { @unlink($src); @unlink(SITE_UPLOAD_DIR . "/$name"); });
    assert_true(storage_put("site/$name", $src, 'image/jpeg'));
    assert_true(is_file(SITE_UPLOAD_DIR . "/$name"), 'in uploads/site');
    assert_true(is_file($src), 'a file that was not uploaded in this request is copied, not moved');
    assert_true(storage_exists("site/$name"));
    assert_same('local bytes', storage_get("site/$name"));
    assert_same(base_url("uploads/site/$name"), storage_public_url("site/$name"));
    assert_true(storage_delete("site/$name"));
    assert_true(!is_file(SITE_UPLOAD_DIR . "/$name") && !storage_exists("site/$name"));
    assert_same(null, storage_get("site/$name"));
    assert_true(storage_delete("site/$name"), 'deleting what is not there is fine');
});

test('storage keys are only ours: no other folders, no "..", no hidden files, private/ never public', function () {
    foreach (['doctors/abc.jpg', 'site/0123456789abcdef0123_600.webp', 'private/0123456789abcdef01234567.pdf'] as $k) assert_true(storage_valid_key($k), $k);
    foreach (['../config.php', 'site/../private/a.pdf', 'other/a.jpg', 'site/.htaccess', 'site/a/b.jpg', 'site/', '/site/a.jpg', 'site/a.jpg/', "site/a\n.jpg", 'private/..'] as $k) {
        assert_true(!storage_valid_key($k), var_export($k, true));
        assert_same(null, storage_get($k));
        assert_same(false, storage_exists($k));
    }
    assert_same(null, storage_public_url('private/0123456789abcdef01234567.pdf'));
    $src = tempnam(sys_get_temp_dir(), 'fc-st-');
    on_test_exit(fn() => @unlink($src));
    assert_same(false, storage_put('../evil.php', $src, 'text/plain'));
    assert_true(!is_file(dirname(__DIR__) . '/evil.php'));
});

/* ------------------------------------------------------------ (b) R2 against the fake server ------------------------------------------------------------ */

[$endpoint, $s3dir] = start_fake_s3();
$r2env = ['FC_TEST_R2_ENDPOINT' => $endpoint];

test('the fake server refuses a request that is not signed with the right secret', function () use ($endpoint) {
    $ch = curl_init("$endpoint/uploads/site/x.jpg");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: AWS4-HMAC-SHA256 Credential=TESTKEYID/20240101/auto/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature=' . str_repeat('0', 64),
        'x-amz-date: 20240101T000000Z', 'x-amz-content-sha256: ' . S3_EMPTY_SHA256]]);
    $body = curl_exec($ch);
    assert_same(403, curl_getinfo($ch, CURLINFO_HTTP_CODE));
    assert_contains($body, 'SignatureDoesNotMatch');
    $ch = curl_init("$endpoint/uploads/site/x.jpg");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['x-amz-content-sha256: UNSIGNED-PAYLOAD']]);
    curl_exec($ch);
    assert_same(403, curl_getinfo($ch, CURLINFO_HTTP_CODE));
});

test('R2: put, head, get, delete round trip through storage_*, signed, into the bucket and not uploads/', function () use ($r2env, $s3dir) {
    $name = bin2hex(random_bytes(12)) . '.pdf';
    $before = fake_log($s3dir);
    $r = r2_run('$k = "private/" . $argv[1]; $src = tempnam(sys_get_temp_dir(), "x"); file_put_contents($src, "%PDF-1.4 secret report");
        $out = ["r2" => storage_is_r2(), "put" => storage_put($k, $src, "application/pdf"), "kept" => is_file($src), "exists" => storage_exists($k),
            "get" => storage_get($k), "missing" => storage_exists("private/aaaaaaaaaaaaaaaaaaaaaaaa.pdf"), "public" => storage_public_url($k)];
        unlink($src);
        $out["del"] = storage_delete($k); $out["after"] = storage_exists($k); $out["get2"] = storage_get($k); $out["del2"] = storage_delete($k);
        echo json_encode($out);', $r2env, [$name]);
    assert_same(['r2' => true, 'put' => true, 'kept' => true, 'exists' => true, 'get' => '%PDF-1.4 secret report', 'missing' => false, 'public' => null,
        'del' => true, 'after' => false, 'get2' => null, 'del2' => true], $r);
    assert_true(!is_file(PRIVATE_UPLOAD_DIR . "/$name"), 'nothing written to uploads/private');
    $log = substr(fake_log($s3dir), strlen($before));
    foreach (["PUT /uploads/private/$name 200", "HEAD /uploads/private/$name 200", "GET /uploads/private/$name 200", "DELETE /uploads/private/$name 204",
        "HEAD /uploads/private/$name 404", "GET /uploads/private/$name 404"] as $line) assert_contains($log, $line);
    assert_not_contains($log, ' 403');
});

test('R2: the stored object keeps its bytes and content type', function () use ($r2env, $s3dir) {
    $name = bin2hex(random_bytes(10)) . '.webp';
    r2_run('$src = tempnam(sys_get_temp_dir(), "x"); file_put_contents($src, str_repeat("\x00\xff", 5000)); echo json_encode(storage_put("site/" . $argv[1], $src, "image/webp")); unlink($src);', $r2env, [$name]);
    assert_same(str_repeat("\x00\xff", 5000), file_get_contents("$s3dir/uploads/site/$name"));
    assert_same('image/webp', file_get_contents("$s3dir/uploads/site/$name.type"));
});

test('R2: save_photo() resizes locally, stores both copies in the bucket; photo_url() and delete_photo() follow', function () use ($r2env, $s3dir) {
    $r = r2_run('$im = imagecreatetruecolor(1200, 600); $f = tempnam(sys_get_temp_dir(), "x") . ".jpg"; imagejpeg($im, $f);
        [$name, $err] = save_photo(["name" => "a.jpg", "tmp_name" => $f, "error" => 0, "size" => filesize($f)], "doctors", null, 800); unlink($f);
        echo json_encode(["name" => $name, "err" => $err, "full" => photo_url($name, "doctors"), "card" => photo_url($name, "doctors", true),
            "local" => is_file(UPLOAD_DIR . "/" . $name), "bad" => photo_url("../x.jpg", "doctors")]);', $r2env);
    assert_same(null, $r['err']);
    $name = $r['name'];
    assert_true(is_file("$s3dir/uploads/doctors/$name") && is_file("$s3dir/uploads/doctors/" . photo_card_name($name)), 'both copies in the bucket');
    assert_same(800, getimagesizefromstring(file_get_contents("$s3dir/uploads/doctors/$name"))[0], 'scaled before upload');
    assert_same(600, getimagesizefromstring(file_get_contents("$s3dir/uploads/doctors/" . photo_card_name($name)))[0]);
    assert_same(false, $r['local'], 'nothing in uploads/doctors');
    assert_true(str_ends_with($r['full'], "media.php?f=doctors/$name"), 'served through media.php without a public domain: ' . $r['full']);
    assert_true(str_ends_with($r['card'], 'media.php?f=doctors/' . photo_card_name($name)), $r['card']);
    assert_same(null, $r['bad']);
    $pub = r2_run('echo json_encode([photo_url($argv[1], "doctors"), photo_url($argv[1], "doctors", true)]);',
        $r2env + ['FC_TEST_R2_PUBLIC_URL' => 'https://media.example.test/', 'FC_TEST_R2_PRIVATE_BUCKET' => 'private-files'], [$name]);
    assert_same(["https://media.example.test/doctors/$name", 'https://media.example.test/doctors/' . photo_card_name($name)], $pub);
    $del = r2_run('delete_photo($argv[1], "doctors"); echo json_encode([storage_exists("doctors/" . $argv[1]), storage_exists("doctors/" . photo_card_name($argv[1]))]);', $r2env, [$name]);
    assert_same([false, false], $del, "gone as seen through storage_exists()");
    clearstatcache();
    assert_true(!is_file("$s3dir/uploads/doctors/$name") && !is_file("$s3dir/uploads/doctors/" . photo_card_name($name)), 'both copies deleted');
});

test('R2 with a public domain: private files go to R2_PRIVATE_BUCKET, and are refused when there is none', function () use ($r2env, $s3dir) {
    $name = bin2hex(random_bytes(12)) . '.pdf';
    $code = '$src = tempnam(sys_get_temp_dir(), "x"); file_put_contents($src, "%PDF cv"); echo json_encode([storage_put("private/" . $argv[1], $src, "application/pdf"), storage_get("private/" . $argv[1])]); unlink($src);';
    $before = fake_log($s3dir);
    assert_same([false, null], r2_run($code, $r2env + ['FC_TEST_R2_PUBLIC_URL' => 'https://media.example.test'], [$name]));
    assert_true(!is_file("$s3dir/uploads/private/$name"), 'never stored in the public bucket');
    assert_not_contains(substr(fake_log($s3dir), strlen($before)), "PUT /uploads/private/$name");
    assert_same([true, '%PDF cv'], r2_run($code, $r2env + ['FC_TEST_R2_PUBLIC_URL' => 'https://media.example.test', 'FC_TEST_R2_PRIVATE_BUCKET' => 'private-files'], [$name]));
    assert_true(is_file("$s3dir/private-files/private/$name"), 'stored in the private bucket');
    assert_true(!is_file("$s3dir/uploads/private/$name"));
});

test('R2 unreachable or wrong secret: storage_* fail cleanly (false / null), nothing pretends to work', function () use ($r2env) {
    $code = '$src = tempnam(sys_get_temp_dir(), "x"); file_put_contents($src, "x"); $t = microtime(true);
        echo json_encode([storage_put("site/0123456789abcdef0123.jpg", $src, "image/jpeg"), storage_get("site/0123456789abcdef0123.jpg"),
            storage_exists("site/0123456789abcdef0123.jpg"), storage_delete("site/0123456789abcdef0123.jpg"), microtime(true) - $t < 15]); unlink($src);';
    assert_same([false, null, false, false, true], r2_run($code, ['FC_TEST_R2_ENDPOINT' => 'http://127.0.0.1:' . free_port()]));
    assert_same([false, null, false, false, true], r2_run($code, $r2env + ['FC_TEST_R2_SECRET' => 'wrong']));
});

/* ------------------------------------------------------------ the site on R2, over HTTP ------------------------------------------------------------ */

$seed = seed_sample_data(db());
$site = start_server(['-d', "auto_prepend_file=$prepend"], $r2env);
$admin = new Client($site);
$admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);
$PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

test('R2 site: a lab report uploaded by staff goes to the bucket; the patient downloads it; delete removes it', function () use ($admin, $site, $s3dir, $PDF) {
    $f = tempnam(sys_get_temp_dir(), 'fc-lab-') . '.pdf';
    file_put_contents($f, $PDF);
    on_test_exit(fn() => @unlink($f));
    $r = $admin->post('admin/lab_reports.php', ['csrf' => $admin->get('admin/lab_reports.php')->csrf(), 'action' => 'upload',
        'patient_name' => 'R2 Patient', 'phone' => '077 765 4321', 'test_name' => 'Lipid profile'], ['report' => $f]);
    assert_same(302, $r->code, 'uploaded');
    $row = db()->query("SELECT * FROM lab_reports WHERE patient_name = 'R2 Patient'")->fetch();
    assert_true((bool)$row, 'row stored');
    assert_same($PDF, (string)@file_get_contents("$s3dir/uploads/private/{$row['file']}"), 'the PDF is in the bucket');
    assert_true(!is_file(PRIVATE_UPLOAD_DIR . '/' . $row['file']), 'not on local disk');

    $c = new Client($site);
    $r = $c->post('reports.php', ['csrf' => $c->get('reports.php')->csrf(), 'ref' => $row['ref'], 'phone' => '0777654321']);
    assert_same(200, $r->code);
    assert_same('application/pdf', $r->headers['content-type'][0] ?? '');
    assert_same('private, no-store', $r->headers['cache-control'][0] ?? '');
    assert_same((string)strlen($PDF), $r->headers['content-length'][0] ?? '');
    assert_same($PDF, $r->body);
    $r = $c->post('reports.php', ['csrf' => $c->get('reports.php')->csrf(), 'ref' => $row['ref'], 'phone' => '0770000000']);
    assert_true(($r->headers['content-type'][0] ?? '') !== 'application/pdf', 'wrong phone gets no file');
    assert_same(404, $c->get('media.php?f=private/' . $row['file'])->code, 'private files are never served by media.php');

    $r = $admin->post('admin/lab_reports.php', ['csrf' => $admin->get('admin/lab_reports.php')->csrf(), 'action' => 'delete', 'id' => $row['id']]);
    assert_same(302, $r->code);
    assert_true(!is_file("$s3dir/uploads/private/{$row['file']}"), 'deleted from the bucket');
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM lab_reports WHERE patient_name = 'R2 Patient'")->fetchColumn());
});

test('R2 site: a CV in the bucket downloads for staff only', function () use ($admin, $site, $r2env) {
    $name = bin2hex(random_bytes(12)) . '.pdf';
    r2_run('$src = tempnam(sys_get_temp_dir(), "x"); file_put_contents($src, "%PDF cv bytes"); echo json_encode(storage_put("private/" . $argv[1], $src, "application/pdf")); unlink($src);', $r2env, [$name]);
    db()->prepare("INSERT INTO enquiries (kind, name, phone, attachment, attachment_name, status, ip, created_at) VALUES ('job', 'CV Person', '0771112222', ?, 'my cv.pdf', 'new', '127.0.0.1', ?)")
        ->execute([$name, date('Y-m-d H:i:s')]);
    $id = (int)db()->query("SELECT id FROM enquiries WHERE name = 'CV Person'")->fetchColumn();
    $r = $admin->get("admin/download.php?id=$id");
    assert_same(200, $r->code);
    assert_same('%PDF cv bytes', $r->body);
    assert_contains($r->headers['content-disposition'][0] ?? '', 'filename="my cv.pdf"');
    $anon = (new Client($site))->get("admin/download.php?id=$id");
    assert_true($anon->body !== '%PDF cv bytes', 'not for visitors');
    $r = $admin->post('admin/inbox.php', ['csrf' => $admin->get("admin/inbox.php?id=$id")->csrf(), 'id' => $id, 'action' => 'delete']);
    assert_same(302, $r->code);
    assert_same(404, $admin->get("admin/download.php?id=$id")->code);
    assert_same(null, r2_run('echo json_encode(storage_get("private/" . $argv[1]));', $r2env, [$name]), 'deleted from the bucket with the message');
});

test('R2 site: media.php streams photos and videos from the bucket with long caching and Range support', function () use ($site, $r2env) {
    $name = bin2hex(random_bytes(10));
    $jpeg = "\xFF\xD8\xFF" . str_repeat('j', 2000);
    $video = str_repeat('v', 5000);
    r2_run('foreach ([[$argv[1] . ".jpg", $argv[2], "image/jpeg"], [$argv[1] . ".mp4", $argv[3], "video/mp4"]] as [$n, $b, $t]) {
        $src = tempnam(sys_get_temp_dir(), "x"); file_put_contents($src, $b); storage_put("site/$n", $src, $t); unlink($src); } echo "null";', $r2env, [$name, $jpeg, $video]);
    $c = new Client($site);
    $r = $c->get("media.php?f=site/$name.jpg");
    assert_same(200, $r->code);
    assert_same($jpeg, $r->body);
    assert_same('image/jpeg', $r->headers['content-type'][0] ?? '');
    assert_same('public, max-age=31536000, immutable', $r->headers['cache-control'][0] ?? '');
    assert_true(!isset($r->headers['set-cookie']), 'no session cookie on a cacheable file');
    $r = $c->get("media.php?f=site/$name.mp4");
    assert_same(200, $r->code);
    assert_same('video/mp4', $r->headers['content-type'][0] ?? '');
    assert_same($video, $r->body);
    $ch = curl_init($site . "media.php?f=site/$name.mp4");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Range: bytes=10-19'], CURLOPT_HEADER => true]);
    $resp = curl_exec($ch);
    assert_same(206, curl_getinfo($ch, CURLINFO_HTTP_CODE));
    assert_contains($resp, 'Content-Range: bytes 10-19/5000');
    assert_same(str_repeat('v', 10), substr($resp, curl_getinfo($ch, CURLINFO_HEADER_SIZE)));
    foreach (['site/' . str_repeat('0', 20) . '.jpg', "site/$name.php", 'site/../private/x.pdf', "doctors/$name.pdf", 'x', ''] as $f) {
        assert_same(404, $c->get('media.php?f=' . rawurlencode($f))->code, $f);
    }
});

test('local site: media.php answers 404 (photos are plain files under uploads/)', function () {
    $local = start_server();
    assert_same(404, (new Client($local))->get('media.php?f=site/' . str_repeat('a', 20) . '.jpg')->code);
});

test('tools/upload-to-r2.php: dry run by default, --apply copies, a second run skips what is there', function () use ($root, $prepend, $r2env, $s3dir) {
    $src = sys_get_temp_dir() . '/fc-up-' . bin2hex(random_bytes(4));
    on_test_exit(fn() => rm_tree($src));
    foreach (['doctors', 'site', 'private'] as $d) mkdir("$src/$d", 0777, true);
    $photo = bin2hex(random_bytes(10)) . '.jpg';
    $pdf = bin2hex(random_bytes(12)) . '.pdf';
    file_put_contents("$src/doctors/$photo", 'photo bytes');
    file_put_contents("$src/private/$pdf", '%PDF report');
    file_put_contents("$src/site/.gitkeep", '');
    file_put_contents("$src/private/.htaccess", 'Require all denied');
    $run = function (array $args) use ($root, $prepend, $r2env, $src): array {
        $p = proc_open([PHP_BINARY, '-d', "auto_prepend_file=$prepend", 'tools/upload-to-r2.php', "--dir=$src", ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $r2env + getenv());
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        return [proc_close($p), $out];
    };
    [$code, $out] = $run([]);
    assert_same(0, $code, $out);
    assert_contains($out, "would copy doctors/$photo");
    assert_contains($out, "would copy private/$pdf");
    assert_contains($out, '2 to copy');
    assert_not_contains($out, '.gitkeep');
    assert_true(!is_file("$s3dir/uploads/doctors/$photo"), 'the dry run copies nothing');
    [$code, $out] = $run(['--apply']);
    assert_same(0, $code, $out);
    assert_contains($out, '2 copied');
    assert_same('photo bytes', file_get_contents("$s3dir/uploads/doctors/$photo"));
    assert_same('%PDF report', file_get_contents("$s3dir/uploads/private/$pdf"));
    assert_same('application/pdf', file_get_contents("$s3dir/uploads/private/$pdf.type"));
    assert_true(is_file("$src/doctors/$photo"), 'the local files are kept');
    [$code, $out] = $run(['--apply']);
    assert_contains($out, '0 copied, 2 already there');
    // without R2 settings it refuses to start
    $p = proc_open([PHP_BINARY, 'tools/upload-to-r2.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, getenv());
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    assert_same(1, proc_close($p));
    assert_contains($out, 'R2 is not set up');
});

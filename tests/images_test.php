<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins photo saving: resized variants, format kept, metadata dropped, path safety, and the admin upload.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$tmp = [];
$saved = [];
on_test_exit(function () use (&$tmp, &$saved) {
    foreach ($tmp as $f) @unlink($f);
    foreach ($saved as [$n, $d]) delete_photo($n, $d);
});

function make_image(string $type, int $w, int $h, string $suffix): string
{
    global $tmp;
    $im = imagecreatetruecolor($w, $h);
    if ($type === 'png') {
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 10, 120, 200, 64));
    } else {
        imagefill($im, 0, 0, imagecolorallocate($im, 10, 120, 200));
    }
    $f = tempnam(sys_get_temp_dir(), 'fc-img-') . $suffix;
    $tmp[] = $f;
    match ($type) { 'png' => imagepng($im, $f), 'webp' => imagewebp($im, $f), default => imagejpeg($im, $f) };
    return $f;
}

function upload(string $path, ?int $size = null): array
{
    return ['name' => basename($path), 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => $size ?? filesize($path)];
}

function keep(array $r, string $dir): array
{
    global $saved;
    if ($r[0]) $saved[] = [$r[0], $dir];
    return $r;
}

function path_of(string $name, string $dir, bool $card = false): string
{
    $base = $dir === 'site' ? SITE_UPLOAD_DIR : UPLOAD_DIR;
    return $base . '/' . ($card ? preg_replace('/\.(\w+)$/', '_600.$1', $name) : $name);
}

test('a 3000x1500 JPEG becomes 1600x800 plus a 600x300 card file', function () {
    [$name, $err] = keep(save_photo(upload(make_image('jpg', 3000, 1500, '.jpg')), 'site', null, 1600), 'site');
    assert_same(null, $err);
    assert_true((bool)preg_match('/^[a-f0-9]{20}\.jpg$/', $name), 'name');
    assert_same([1600, 800], array_slice(getimagesize(path_of($name, 'site')), 0, 2));
    assert_same([600, 300], array_slice(getimagesize(path_of($name, 'site', true)), 0, 2));
    assert_true(str_ends_with(photo_url($name, 'site', true), '_600.jpg'));
    assert_true(str_ends_with(photo_url($name, 'site'), $name));
});

test('a small photo is never enlarged and still gets a card file', function () {
    [$name] = keep(save_photo(upload(make_image('jpg', 300, 200, '.jpg')), 'site', null, 1600), 'site');
    assert_same([300, 200], array_slice(getimagesize(path_of($name, 'site')), 0, 2));
    assert_same([300, 200], array_slice(getimagesize(path_of($name, 'site', true)), 0, 2));
});

test('a PNG stays a PNG and keeps its transparency', function () {
    [$name, $err] = keep(save_photo(upload(make_image('png', 1000, 500, '.png')), 'doctors', null, 800), 'doctors');
    assert_same(null, $err);
    assert_true(str_ends_with($name, '.png'));
    assert_same([800, 400], array_slice(getimagesize(path_of($name, 'doctors')), 0, 2));
    $im = imagecreatefrompng(path_of($name, 'doctors', true));
    assert_true(((imagecolorat($im, 5, 5) >> 24) & 0x7F) > 0, 'alpha kept');
});

test('a WebP stays a WebP', function () {
    [$name, $err] = keep(save_photo(upload(make_image('webp', 1000, 500, '.webp')), 'site', null, 1600), 'site');
    assert_same(null, $err);
    assert_true(str_ends_with($name, '.webp'));
    assert_same(600, getimagesize(path_of($name, 'site', true))[0]);
});

test('a text file named .jpg is refused', function () {
    $f = tempnam(sys_get_temp_dir(), 'fc-txt-') . '.jpg';
    global $tmp;
    $tmp[] = $f;
    file_put_contents($f, 'not an image');
    assert_same([null, 'Photo must be a JPG, PNG or WebP image.'], save_photo(upload($f), 'site', null, 1600));
    assert_same(['old.jpg', 'Photo must be a JPG, PNG or WebP image.'], save_photo(upload($f), 'site', 'old.jpg', 1600));
});

test('size limits keep today\'s messages: 5 MB for site, 3 MB for doctors', function () {
    $f = make_image('jpg', 100, 100, '.jpg');
    assert_same(['x', 'Photo must be smaller than 5 MB.'], save_photo(upload($f, 5 * 1024 * 1024 + 1), 'site', 'x', 1600));
    assert_same(['x', 'Photo must be smaller than 3 MB.'], save_photo(upload($f, 3 * 1024 * 1024 + 1), 'doctors', 'x', 800));
});

test('no file chosen keeps the current photo', function () {
    assert_same(['keep.jpg', null], save_photo(['error' => UPLOAD_ERR_NO_FILE], 'site', 'keep.jpg', 1600));
    assert_same([null, null], save_photo([], 'site', null, 1600));
});

test('replacing deletes the old photo only after the new one is saved', function () {
    [$old] = keep(save_photo(upload(make_image('jpg', 200, 200, '.jpg')), 'site', null, 1600), 'site');
    [$new] = keep(save_photo(upload(make_image('jpg', 200, 200, '.jpg')), 'site', $old, 1600), 'site');
    assert_true($new !== $old);
    assert_true(!is_file(path_of($old, 'site')) && !is_file(path_of($old, 'site', true)), 'old removed');
    assert_true(is_file(path_of($new, 'site')));
});

test('delete_photo removes both files and ignores unsafe names', function () {
    [$name] = keep(save_photo(upload(make_image('jpg', 800, 800, '.jpg')), 'doctors', null, 800), 'doctors');
    delete_photo($name, 'doctors');
    assert_true(!is_file(path_of($name, 'doctors')) && !is_file(path_of($name, 'doctors', true)));
    assert_same(null, photo_url($name, 'doctors'));
    $victim = SITE_UPLOAD_DIR . '/victim.txt';
    file_put_contents($victim, 'x');
    delete_photo('../site/victim.txt', 'doctors');
    delete_photo('victim.txt', 'site');
    assert_true(is_file($victim), 'unsafe names untouched');
    unlink($victim);
    assert_same(null, photo_url('../../config.php', 'site'));
    assert_same(null, photo_url(null, 'site'));
});

test('a photo with no card file falls back to the full file', function () {
    [$name] = keep(save_photo(upload(make_image('jpg', 800, 800, '.jpg')), 'site', null, 1600), 'site');
    unlink(path_of($name, 'site', true));
    assert_true(str_ends_with(photo_url($name, 'site', true), $name));
});

test('EXIF orientation is applied and metadata is dropped', function () {
    $im = imagecreatetruecolor(400, 200);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 20, 20));
    ob_start();
    imagejpeg($im);
    $jpeg = ob_get_clean();
    // splice in an APP1 EXIF segment: orientation 6 (rotate 90 clockwise) and a GPS-like marker string
    $tiff = "II*\0\x08\0\0\0" . "\x01\0" . "\x12\x01\x03\0\x01\0\0\0\x06\0\0\0" . "\0\0\0\0";
    $app1 = "\xFF\xE1" . pack('n', 2 + 6 + strlen($tiff)) . "Exif\0\0" . $tiff;
    $withExif = substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
    global $tmp;
    $f = tempnam(sys_get_temp_dir(), 'fc-exif-') . '.jpg';
    $tmp[] = $f;
    file_put_contents($f, $withExif);
    if (function_exists('exif_read_data')) assert_same(6, (int)(@exif_read_data($f)['Orientation'] ?? 0), 'fixture has orientation');
    [$name, $err] = keep(save_photo(upload($f), 'site', null, 1600), 'site');
    assert_same(null, $err);
    $out = file_get_contents(path_of($name, 'site'));
    assert_true(!str_contains($out, 'Exif'), 'EXIF stripped');
    if (function_exists('exif_read_data')) assert_same([200, 400], array_slice(getimagesize(path_of($name, 'site')), 0, 2), 'rotated upright');
});

test('doctor_avatar shows the card file', function () {
    [$name] = keep(save_photo(upload(make_image('jpg', 900, 900, '.jpg')), 'doctors', null, 800), 'doctors');
    assert_contains(doctor_avatar(['name' => 'Dr. A B', 'photo' => $name]), '_600.jpg');
});

test('the old site image helpers delegate to the photo functions', function () {
    [$name] = keep(save_site_image(upload(make_image('jpg', 700, 700, '.jpg'))), 'site');
    assert_true(str_ends_with((string)site_image_url($name), $name));
    delete_site_image($name);
    assert_same(null, site_image_url($name));
});

test('uploading the home photo in Admin saves both files and the photo description', function () use ($seed) {
    $base = start_server();
    $c = new Client($base);
    $login = $c->get('admin/login.php');
    $r = $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);
    assert_same(302, $r->code, 'sign in');
    $page = $c->get('admin/content.php');
    assert_contains($page->body, 'Photo description (for people using screen readers)');
    $file = make_image('jpg', 2400, 1200, '.jpg');
    $r = $c->post('admin/content.php', ['csrf' => $page->csrf(), 'hero_image_alt' => 'The front of the hospital', 'about_image_alt' => ''], ['hero_image' => $file]);
    assert_same(302, $r->code);
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $get = fn(string $k) => $pdo->query("SELECT svalue FROM settings WHERE skey = '$k'")->fetchColumn();
    $name = $get('hero_image');
    global $saved;
    $saved[] = [$name, 'site'];
    assert_true((bool)preg_match('/^[a-f0-9]{20}\.jpg$/', $name), 'setting holds the name');
    assert_same(1600, getimagesize(path_of($name, 'site'))[0]);
    assert_same(600, getimagesize(path_of($name, 'site', true))[0]);
    assert_same('The front of the hospital', $get('hero_image_alt'));
});

test('a huge image on a small memory limit is stored as the original bytes, not a fatal error', function () {
    global $tmp, $saved;
    // a real small JPEG whose header claims 9000x9000: far more than GD could decode under 64M
    $f = make_image('jpg', 40, 40, '.jpg');
    $bytes = file_get_contents($f);
    $pos = strpos($bytes, "\xFF\xC0");
    assert_true($pos !== false, 'SOF marker');
    $bytes = substr_replace($bytes, pack('nn', 9000, 9000), $pos + 5, 4);
    file_put_contents($f, $bytes);
    assert_same(9000, getimagesize($f)[0], 'fixture header');
    $script = tempnam(sys_get_temp_dir(), 'fc-child-') . '.php';
    $tmp[] = $script;
    file_put_contents($script, '<?php require ' . var_export(dirname(__DIR__) . '/includes/functions.php', true) . ';
        $f = ["name" => "big.jpg", "tmp_name" => $argv[1], "error" => 0, "size" => filesize($argv[1])];
        echo json_encode(save_photo($f, "site", null, 1600));');
    $p = proc_open([PHP_BINARY, '-d', 'memory_limit=64M', $script, $f], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), getenv());
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    proc_close($p);
    $r = json_decode($out, true);
    assert_true(is_array($r), "child output: $out $err");
    assert_same(null, $r[1]);
    $saved[] = [$r[0], 'site'];
    assert_same($bytes, file_get_contents(path_of($r[0], 'site')), 'main is the original');
    assert_same($bytes, file_get_contents(path_of($r[0], 'site', true)), 'card is the original');
});

test('a normal-size photo is still re-encoded by GD', function () {
    [$name] = keep(save_photo(upload(make_image('jpg', 1200, 600, '.jpg')), 'site', null, 1600), 'site');
    assert_same(file_get_contents(path_of($name, 'site')) !== file_get_contents(path_of($name, 'site', true)), true, 'two different encodings');
    assert_same(600, getimagesize(path_of($name, 'site', true))[0]);
});

test('a department banner loads at once (above the fold); the home photo, now in About below the board, loads lazily', function () {
    [$hero] = keep(save_photo(upload(make_image('jpg', 1200, 800, '.jpg')), 'site', null, 1600), 'site');
    [$banner] = keep(save_photo(upload(make_image('jpg', 1600, 600, '.jpg')), 'site', null, 1600), 'site');
    db()->prepare("UPDATE settings SET svalue = ? WHERE skey = 'hero_image'")->execute([$hero]);
    db()->exec("UPDATE settings SET svalue = '' WHERE skey = 'about_image'"); // the home photo stands in for About's own
    $spec = (int)specialties_in_use()[0]['id'];
    db()->prepare('UPDATE specialties SET image = ? WHERE id = ?')->execute([$banner, $spec]);
    $base = start_server();
    $c = new Client($base);
    foreach (['index.php' => [$hero, true], "specialty.php?id=$spec" => [$banner, false]] as $page => [$name, $lazy]) {
        $body = $c->get($page)->body;
        assert_true((bool)preg_match('~<img[^>]*' . preg_quote($name, '~') . '[^>]*>~', $body, $m), "$page shows the photo");
        if ($lazy) assert_contains($m[0], 'loading="lazy"'); else assert_not_contains($m[0], 'loading="lazy"');
    }
});
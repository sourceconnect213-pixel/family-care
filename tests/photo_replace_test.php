<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// A doctor's old photo is deleted only after the form is saved with the new one (final review, Task 2 item):
// a form that fails (a missing name, a bad file) keeps the old photo on disk and in the database, and leaves no
// orphan new file behind. The portal shows doctors a photo error meant for them, not the admin's wording.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$demo = $seed['demo_doctor_id'];
$tmp = [];
$before = glob(UPLOAD_DIR . '/*') ?: [];
on_test_exit(function () use (&$tmp, $before) {
    foreach ($tmp as $f) @unlink($f);
    // remove every photo this test made (the uploads folder is the real one)
    foreach (array_diff(glob(UPLOAD_DIR . '/*') ?: [], $before) as $f) @unlink($f);
});

function jpeg(): string
{
    global $tmp;
    $im = imagecreatetruecolor(300, 300);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 90, 160));
    $f = tempnam(sys_get_temp_dir(), 'fc-img-') . '.jpg';
    imagejpeg($im, $f);
    return $tmp[] = $f;
}

function not_an_image(): string
{
    global $tmp;
    $f = tempnam(sys_get_temp_dir(), 'fc-txt-') . '.jpg';
    file_put_contents($f, 'not a picture');
    return $tmp[] = $f;
}

/** Fresh read of the doctor's photo column (the web server changed it, not this process) */
function photo_of(int $id): ?string
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare('SELECT photo FROM doctors WHERE id = ?');
    $st->execute([$id]);
    $v = $st->fetchColumn();
    return $v === false || $v === null ? null : (string)$v;
}

/** Give the demo doctor a photo saved the normal way */
function give_photo(int $id): string
{
    [$name, $err] = save_photo(['name' => 'a.jpg', 'tmp_name' => jpeg(), 'error' => UPLOAD_ERR_OK, 'size' => 1000], 'doctors', null, 800);
    assert_same(null, $err);
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->prepare('UPDATE doctors SET photo = ? WHERE id = ?')->execute([$name, $id]);
    return $name;
}

function photo_files(): array
{
    return glob(UPLOAD_DIR . '/*.{jpg,png,webp}', GLOB_BRACE) ?: [];
}

function login(string $base, string $area, array $cred): Client
{
    $c = new Client($base);
    $r = $c->post("$area/login.php", ['csrf' => $c->get("$area/login.php")->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    assert_same(302, $r->code, "$area sign-in");
    return $c;
}

function admin_save(Client $c, int $id, array $fields, array $files): Response
{
    $page = $c->get("admin/doctor_edit.php?id=$id");
    return $c->post('admin/doctor_edit.php', $fields + [
        'csrf' => $page->csrf(), 'action' => 'save', 'id' => (string)$id, 'name' => 'Demo doctor (preview only)',
        'fee' => '1500', 'active' => '1', 'booking_mode' => 'channel',
    ], $files);
}

test('admin: a new photo on a form with an error keeps the old photo and leaves no new file', function () use ($base, $seed, $demo) {
    $old = give_photo($demo);
    $files = photo_files();
    $c = login($base, 'admin', $seed['admin']);
    $r = admin_save($c, $demo, ['name' => ''], ['photo' => jpeg()]);
    assert_same(200, $r->code, 'the form is shown again');
    assert_contains($r->body, 'Enter the doctor');
    assert_same($old, photo_of($demo));
    assert_true(is_file(UPLOAD_DIR . "/$old"), 'the old photo is still on disk');
    assert_same($files, photo_files(), 'no new file left behind');
});

test('admin: "Remove photo" on a form with an error keeps the photo', function () use ($base, $seed, $demo) {
    $old = photo_of($demo);
    $c = login($base, 'admin', $seed['admin']);
    $r = admin_save($c, $demo, ['name' => '', 'remove_photo' => '1'], []);
    assert_same(200, $r->code);
    assert_same($old, photo_of($demo));
    assert_true(is_file(UPLOAD_DIR . "/$old"), 'the photo is still on disk');
});

test('admin: a saved new photo replaces the old one, and the old files are deleted', function () use ($base, $seed, $demo) {
    $old = photo_of($demo);
    $c = login($base, 'admin', $seed['admin']);
    $r = admin_save($c, $demo, [], ['photo' => jpeg()]);
    assert_same(302, $r->code);
    $new = photo_of($demo);
    assert_true($new !== null && $new !== $old, 'a new photo name');
    assert_true(is_file(UPLOAD_DIR . "/$new") && is_file(UPLOAD_DIR . '/' . photo_card_name($new)), 'the new files exist');
    assert_true(!is_file(UPLOAD_DIR . "/$old") && !is_file(UPLOAD_DIR . '/' . photo_card_name($old)), 'the old files are gone');
    // and "Remove photo" on a good form removes it
    $r = admin_save($c, $demo, ['remove_photo' => '1'], []);
    assert_same(302, $r->code);
    assert_same(null, photo_of($demo));
    assert_true(!is_file(UPLOAD_DIR . "/$new"), 'the removed photo is deleted');
});

test('portal: "Remove my photo" with a bad file keeps the photo, and the error is worded for the doctor', function () use ($base, $seed, $demo) {
    $old = give_photo($demo);
    $files = photo_files();
    $c = login($base, 'portal', $seed['doctor']);
    $page = $c->get('portal/profile.php');
    $r = $c->post('portal/profile.php', ['csrf' => $page->csrf(), 'qualifications' => 'MBBS', 'bio' => 'Bio', 'remove_photo' => '1'], ['photo' => not_an_image()]);
    assert_same(200, $r->code);
    assert_contains($r->body, 'Photo must be a JPG, PNG or WebP image.');
    assert_same($old, photo_of($demo));
    assert_true(is_file(UPLOAD_DIR . "/$old"), 'the photo is still on disk');
    assert_same($files, photo_files(), 'no file added or removed');
});

test('portal: a saved new photo replaces the old one', function () use ($base, $seed, $demo) {
    $old = photo_of($demo);
    $c = login($base, 'portal', $seed['doctor']);
    $page = $c->get('portal/profile.php');
    $r = $c->post('portal/profile.php', ['csrf' => $page->csrf(), 'qualifications' => 'MBBS', 'bio' => 'Bio'], ['photo' => jpeg()]);
    assert_same(302, $r->code);
    $new = photo_of($demo);
    assert_true($new !== null && $new !== $old && is_file(UPLOAD_DIR . "/$new"), 'the new photo is saved');
    assert_true(!is_file(UPLOAD_DIR . "/$old"), 'the old photo is deleted');
});

test('the portal turns the admin-only "uploads folder" message into one for doctors', function () {
    $admin = "Couldn't save the photo. Check that the uploads folder is writable.";
    assert_same("Couldn't save the photo. Please ask the hospital admin.", photo_error_for_doctor($admin));
    assert_same('Photo must be smaller than 3 MB.', photo_error_for_doctor('Photo must be smaller than 3 MB.'));
    assert_contains(file_get_contents(dirname(__DIR__) . '/portal/profile.php'), 'photo_error_for_doctor(');
});

function avatar_of(int $id): string
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    return (string)$pdo->query("SELECT avatar FROM doctors WHERE id = $id")->fetchColumn();
}

test('admin and portal: a valid avatar is stored, an unknown one is refused with an error and stores nothing', function () use ($base, $seed, $demo) {
    $c = login($base, 'admin', $seed['admin']);
    assert_same(302, admin_save($c, $demo, ['avatar' => 'female'], [])->code);
    assert_same('female', avatar_of($demo));
    $r = admin_save($c, $demo, ['avatar' => 'robot'], []);
    assert_same(200, $r->code);
    assert_contains($r->body, 'Choose one of the pictures');
    assert_same('female', avatar_of($demo));
    $r = admin_save($c, $demo, ['avatar' => ['x']], []);
    assert_contains($r->body, 'Choose one of the pictures');
    assert_not_contains($r->body, 'Array to string');
    $p = login($base, 'portal', $seed['doctor']);
    $page = $p->get('portal/profile.php');
    assert_same(302, $p->post('portal/profile.php', ['csrf' => $page->csrf(), 'qualifications' => 'MBBS', 'bio' => 'Bio', 'avatar' => 'male'], [])->code);
    assert_same('male', avatar_of($demo));
    $r = $p->post('portal/profile.php', ['csrf' => $page->csrf(), 'qualifications' => 'MBBS', 'bio' => 'Bio', 'avatar' => 'robot'], []);
    assert_same(200, $r->code);
    assert_contains($r->body, 'Choose one of the pictures');
    assert_same('male', avatar_of($demo));
});

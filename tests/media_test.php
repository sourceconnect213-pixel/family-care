<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Photos and videos (spec §12): the video link allow-list, uploaded video checks, the admin page, the gallery and the home band.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$tmp = [];
on_test_exit(function () use (&$tmp) {
    foreach ($tmp as $f) @unlink($f);
    foreach (db()->query("SELECT file, poster FROM media WHERE title LIKE 'Test %'")->fetchAll() as $r) {
        if ($r['file'] && preg_match(MEDIA_VIDEO_PATTERN, $r['file'])) @unlink(SITE_UPLOAD_DIR . '/' . $r['file']);
        delete_photo($r['poster'], 'site');
    }
});

function media_tmp(string $bytes, string $suffix): string
{
    global $tmp;
    $f = tempnam(sys_get_temp_dir(), 'fc-media-') . $suffix;
    $tmp[] = $f;
    file_put_contents($f, $bytes);
    return $f;
}

function staff_client(string $base, array $cred): Client
{
    $c = new Client($base);
    $r = $c->post('admin/login.php', ['csrf' => $c->get('admin/login.php')->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    assert_same(302, $r->code, "sign in as {$cred[0]}");
    return $c;
}

test('link parser accepts YouTube and Facebook only', function () {
    foreach (['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://youtu.be/dQw4w9WgXcQ', 'https://m.youtube.com/watch?v=dQw4w9WgXcQ',
        'https://youtube.com/shorts/dQw4w9WgXcQ', 'https://www.youtube.com/watch?feature=share&v=dQw4w9WgXcQ'] as $u) {
        $r = media_parse_link($u);
        assert_same('youtube', $r['host'] ?? null, $u);
        assert_same('dQw4w9WgXcQ', $r['id'], $u);
    }
    $fb = media_parse_link('https://www.facebook.com/watch/?v=123');
    assert_same('facebook', $fb['host'] ?? null);
    assert_same('123', $fb['id']);
    assert_same('https://www.facebook.com/watch/?v=123', $fb['url']);
    assert_same('facebook', media_parse_link('https://fb.watch/abcDEF12/')['host'] ?? null);
    assert_same('facebook', media_parse_link('https://www.facebook.com/carehospital/videos/987654321/')['host'] ?? null);
    // Share → Copy link, and the m. and web. hosts phones hand out, with and without www.
    foreach (['https://www.facebook.com/share/v/1AbC_d-9xY/' => 'https://www.facebook.com/share/v/1AbC_d-9xY/',
        'https://facebook.com/share/r/1AbC_d-9xY' => 'https://www.facebook.com/share/r/1AbC_d-9xY/',
        'https://m.facebook.com/share/v/1AbC_d-9xY/' => 'https://www.facebook.com/share/v/1AbC_d-9xY/',
        'https://web.facebook.com/share/r/1AbC_d-9xY/?mibextid=abc' => 'https://www.facebook.com/share/r/1AbC_d-9xY/',
        'https://www.web.facebook.com/share/v/1AbC_d-9xY/' => 'https://www.facebook.com/share/v/1AbC_d-9xY/',
        'https://m.facebook.com/watch/?v=123' => 'https://www.facebook.com/watch/?v=123',
        'https://web.facebook.com/carehospital/videos/987654321/' => 'https://www.facebook.com/watch/?v=987654321',
        'https://www.m.facebook.com/reel/555' => 'https://www.facebook.com/watch/?v=555'] as $u => $clean) {
        $r = media_parse_link($u);
        assert_same('facebook', $r['host'] ?? null, $u);
        assert_same($clean, $r['url'], $u);
        assert_same($r, media_parse_link($r['url']), "$u: the stored address parses back the same");
    }
    foreach (['javascript:alert(1)', 'https://evil.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com/watch', 'https://youtube.com/watch?v=short',
        'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', 'https://evilyoutube.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com@evil.com/watch?v=dQw4w9WgXcQ',
        'ftp://youtube.com/watch?v=dQw4w9WgXcQ', 'https://facebook.com.evil.com/watch/?v=123', 'https://www.facebook.com/somepage', '',
        'https://evilfacebook.com/share/v/1AbC_d-9xY/', 'https://facebook.com.evil.com/share/v/1AbC_d-9xY/', 'https://m.facebook.com.evil.com/watch/?v=123',
        'https://evil.web.facebook.com/share/v/1AbC_d-9xY/', 'https://mfacebook.com/watch/?v=123', 'javascript://m.facebook.com/share/v/1AbC_d-9xY/',
        'https://www.facebook.com/share/x/1AbC_d-9xY/', 'https://www.facebook.com/share/v/a<b>/', 'https://www.facebook.com/share/v/1AbC/extra/',
        'data:text/html,<script>alert(1)</script>', '//youtube.com/watch?v=dQw4w9WgXcQ'] as $u) {
        assert_same(null, media_parse_link($u), $u);
    }
});

test('uploaded video: MIME and size checks, temp file not kept', function () {
    $before = scandir(SITE_UPLOAD_DIR);
    $text = media_tmp('this is plain text, not a video', '.mp4');
    $r = media_save_video(['name' => 'clip.mp4', 'type' => 'video/mp4', 'tmp_name' => $text, 'error' => UPLOAD_ERR_OK, 'size' => filesize($text)]);
    assert_same(false, $r['ok']);
    assert_same(null, $r['name']);
    assert_true(is_string($r['error']) && $r['error'] !== '', 'an error message');
    // a real MP4 header under a .webm name: the extension must match what the file really is
    $mp4 = media_tmp("\0\0\0\x20ftypisom\0\0\x02\0isomiso2avc1mp41" . str_repeat("\0", 64), '.webm');
    assert_same(false, media_save_video(['name' => 'clip.webm', 'tmp_name' => $mp4, 'error' => UPLOAD_ERR_OK, 'size' => filesize($mp4)])['ok']);
    $big = media_save_video(['name' => 'clip.mp4', 'tmp_name' => $mp4, 'error' => UPLOAD_ERR_OK, 'size' => media_video_limit() + 1]);
    assert_same(false, $big['ok']);
    assert_contains($big['error'], 'smaller than');
    assert_same(false, media_save_video(['name' => 'clip.mp4', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0])['ok']);
    assert_same(false, media_save_video(['name' => 'clip.mp4', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0])['ok']);
    // a file that was not uploaded through PHP is never moved into the uploads folder
    assert_same(false, media_save_video(['name' => 'clip.mp4', 'tmp_name' => $mp4, 'error' => UPLOAD_ERR_OK, 'size' => filesize($mp4)])['ok']);
    assert_same($before, scandir(SITE_UPLOAD_DIR), 'nothing new in uploads/site');
    assert_true(media_video_limit() <= 25 * 1024 * 1024 && media_video_limit() > 0);
});

test('admin media: staff can add a video link, CSRF required, bad link shows field error', function () use ($base, $seed) {
    $c = staff_client($base, $seed['staff']);
    assert_contains($c->get('admin/index.php')->body, 'media.php');
    $page = $c->get('admin/media.php?new=1');
    assert_same(200, $page->code);
    assert_contains($page->body, 'YouTube');
    assert_contains($page->body, round(media_video_limit() / 1048576, 1) . ' MB');
    $count = fn() => (int)db()->query("SELECT COUNT(*) FROM media WHERE title LIKE 'Test %'")->fetchColumn();
    $link = ['kind' => 'video_link', 'title' => 'Test tour', 'caption' => 'A walk round the wards', 'published' => '1', 'on_home' => '1'];

    $r = $c->post('admin/media.php', $link + ['url' => 'https://youtu.be/dQw4w9WgXcQ']);
    assert_same(400, $r->code, 'no CSRF token');
    assert_same(0, $count());

    foreach (['javascript:alert(1)', 'https://evilyoutube.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com.evil.com/watch?v=dQw4w9WgXcQ', 'https://youtube.com/watch'] as $bad) {
        $r = $c->post('admin/media.php', $link + ['url' => $bad, 'csrf' => $page->csrf()]);
        assert_same(200, $r->code, $bad);
        assert_contains($r->body, 'id="e-url"');
        assert_contains($r->body, 'aria-invalid="true"');
        assert_same(0, $count(), "nothing stored for $bad");
    }

    $r = $c->post('admin/media.php', $link + ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'csrf' => $page->csrf()]);
    assert_same(302, $r->code);
    $row = db()->query("SELECT * FROM media WHERE title = 'Test tour'")->fetch();
    assert_same('video_link', $row['kind']);
    assert_same('dQw4w9WgXcQ', $row['video_id']);
    assert_same('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $row['url']);
    assert_same(1, (int)$row['on_home']);
});

test('admin media: an uploaded video needs a poster and is saved under a random name', function () use ($base, $seed) {
    $c = staff_client($base, $seed['staff']);
    $page = $c->get('admin/media.php?new=1');
    $mp4 = media_tmp("\0\0\0\x20ftypisom\0\0\x02\0isomiso2avc1mp41" . str_repeat("\0", 64), '.mp4');
    $fields = ['csrf' => $page->csrf(), 'kind' => 'video_file', 'title' => 'Test clip', 'caption' => '', 'published' => '1'];
    $r = $c->post('admin/media.php', $fields, ['video' => $mp4]);
    assert_same(200, $r->code);
    assert_contains($r->body, 'id="e-poster"');
    assert_same(false, db()->query("SELECT 1 FROM media WHERE title = 'Test clip'")->fetchColumn());

    $im = imagecreatetruecolor(320, 180);
    $poster = media_tmp('', '.jpg');
    imagejpeg($im, $poster);
    $text = media_tmp('not a video', '.mp4');
    $r = $c->post('admin/media.php', $fields, ['video' => $text, 'poster' => $poster]);
    assert_contains($r->body, 'id="e-video"');
    assert_same(false, db()->query("SELECT 1 FROM media WHERE title = 'Test clip'")->fetchColumn());

    $r = $c->post('admin/media.php', $fields, ['video' => $mp4, 'poster' => $poster]);
    assert_same(302, $r->code);
    $row = db()->query("SELECT * FROM media WHERE title = 'Test clip'")->fetch();
    assert_true((bool)preg_match(MEDIA_VIDEO_PATTERN, $row['file']), 'random name');
    assert_true(is_file(SITE_UPLOAD_DIR . '/' . $row['file']));
    assert_true(photo_url($row['poster'], 'site') !== null, 'poster saved through save_photo');
});

test('admin media: up and down change the order, delete removes the item', function () use ($base, $seed) {
    $pdo = db();
    $c = staff_client($base, $seed['staff']);
    $ids = fn() => array_map('intval', $pdo->query('SELECT id FROM media ORDER BY sort_order, id')->fetchAll(PDO::FETCH_COLUMN));
    $list = $c->get('admin/media.php');
    assert_contains($list->body, "confirm(");
    [$first, $second] = $ids();
    $c->post('admin/media.php', ['csrf' => $list->csrf(), 'action' => 'down', 'id' => (string)$first]);
    assert_same([$second, $first], array_slice($ids(), 0, 2));
    $c->post('admin/media.php', ['csrf' => $list->csrf(), 'action' => 'up', 'id' => (string)$first]);
    assert_same([$first, $second], array_slice($ids(), 0, 2));
    $tour = (int)$pdo->query("SELECT id FROM media WHERE title = 'Test tour'")->fetchColumn();
    $c->post('admin/media.php', ['csrf' => $list->csrf(), 'action' => 'delete', 'id' => (string)$tour]);
    assert_same(false, $pdo->query("SELECT 1 FROM media WHERE id = $tour")->fetchColumn());
});

test('gallery: published items only, video players not loaded until tap', function () use ($base) {
    $pdo = db();
    $add = $pdo->prepare("INSERT INTO media (kind, title, caption, url, video_id, on_home, published, sort_order, created_at) VALUES ('video_link', ?, '', ?, ?, 0, ?, 99, ?)");
    $add->execute(['Test hidden video', 'https://www.youtube.com/watch?v=hiddenhidd1', 'hiddenhidd1', 0, date('Y-m-d H:i:s')]);
    $add->execute(['Test shown video', 'https://www.youtube.com/watch?v=shownshown1', 'shownshown1', 1, date('Y-m-d H:i:s')]);
    $add->execute(['Test facebook video', 'https://www.facebook.com/watch/?v=123', '123', 1, date('Y-m-d H:i:s')]);
    foreach (['', '?lang=si'] as $q) {
        $r = (new Client($base))->get('gallery.php' . $q);
        assert_same(200, $r->code);
        assert_contains($r->body, 'Test shown video');
        assert_not_contains($r->body, 'Test hidden video');
        assert_not_contains($r->body, '<iframe');
        assert_not_contains($r->body, '<video src=');
        assert_contains($r->body, 'data-video-id="shownshown1"');
        assert_true((bool)preg_match('/<button[^>]*data-video-id="shownshown1"/', $r->body), 'a button with data-video-id');
        assert_contains($r->body, 'https://i.ytimg.com/vi/shownshown1/hqdefault.jpg');
        assert_contains($r->body, 'href="https://www.facebook.com/watch/?v=123"');
        assert_contains($r->body, '<dialog');
    }
    assert_contains((new Client($base))->get('gallery.php?lang=si')->body, 'ඡායාරූප සහ වීඩියෝ');
    // a photo opens its full image without JavaScript (no sample photos ship: add one the way the admin does)
    $im = imagecreatetruecolor(800, 600);
    $jpg = tempnam(sys_get_temp_dir(), 'fc-ph-') . '.jpg';
    imagejpeg($im, $jpg);
    $saved = save_site_image(['tmp_name' => $jpg, 'error' => UPLOAD_ERR_OK, 'size' => filesize($jpg), 'name' => 'x.jpg']);
    @unlink($jpg);
    $pdo->prepare("INSERT INTO media (kind, title, file, on_home, published, sort_order, created_at) VALUES ('photo', 'Test photo', ?, 0, 1, 99, ?)")->execute([$saved['name'] ?? $saved[0] ?? '', date('Y-m-d H:i:s')]);
    assert_true((bool)preg_match('#<a[^>]+href="[^"]*uploads/site/[a-f0-9]{20}\.jpg"[^>]*data-lightbox#', (new Client($base))->get('gallery.php')->body), 'photo links to its full image');
    $pdo->exec("DELETE FROM media WHERE title IN ('Test hidden video', 'Test shown video', 'Test facebook video', 'Test photo')");
});

test('gallery is linked from the footer and the menu sheet', function () use ($base) {
    $body = (new Client($base))->get('index.php')->body;
    assert_true(substr_count($body, 'gallery.php"') >= 2, 'footer and menu sheet');
});

test('home band only when items are ticked', function () use ($base) {
    $pdo = db();
    $saved = $pdo->query('SELECT id, on_home FROM media')->fetchAll();
    $pdo->exec('UPDATE media SET on_home = 0');
    $home = (new Client($base))->get('index.php')->body;
    assert_not_contains($home, 'id="media-title"');
    $add = $pdo->prepare("INSERT INTO media (kind, title, caption, url, video_id, on_home, published, sort_order, created_at) VALUES ('video_link', ?, '', ?, ?, 1, 1, ?, ?)");
    for ($i = 1; $i <= 8; $i++) $add->execute(["Test band $i", 'https://youtu.be/band' . str_pad((string)$i, 7, 'x'), 'band' . str_pad((string)$i, 7, 'x'), $i, date('Y-m-d H:i:s')]);
    $home = (new Client($base))->get('index.php')->body;
    assert_contains($home, 'id="media-title"');
    assert_contains($home, 'Photos &amp; videos');
    assert_same(6, substr_count($home, 'data-video-id="band'));
    assert_contains($home, 'Test band 6');
    assert_not_contains($home, 'Test band 7');
    assert_true((bool)preg_match('/<section[^>]*aria-labelledby="media-title".*?gallery\.php/s', $home), 'links to the gallery');
    assert_same(6, count(media_items(true)));
    $pdo->exec("DELETE FROM media WHERE title LIKE 'Test band %'");
    $st = $pdo->prepare('UPDATE media SET on_home = ? WHERE id = ?');
    foreach ($saved as $r) $st->execute([$r['on_home'], $r['id']]);
});

test('sample data adds no photos or videos: the hospital adds its own', function () {
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM media WHERE title NOT LIKE 'Test %'")->fetchColumn());
});

test('uploads .htaccess serves mp4 and webm as static files and runs no scripts', function () {
    $h = (string)file_get_contents(dirname(__DIR__) . '/uploads/.htaccess');
    assert_contains($h, 'php_flag engine off');
    assert_contains($h, 'video/mp4');
    assert_contains($h, 'video/webm');
});

<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Builds the github.io preview (English at the root, Sinhala under si/) and checks the pages it saves.
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$root = dirname(__DIR__);
$site = sys_get_temp_dir() . '/fc-preview-test-' . getmypid();
on_test_exit(function () use ($site) {
    if (!is_dir($site)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($site);
});
$p = proc_open([PHP_BINARY, "$root/tools/build-preview.php", $site], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, getenv());
$buildOut = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
$buildCode = proc_close($p);

/** Every saved file (path relative to the site) */
function preview_files(string $site): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS)) as $f) {
        $files[] = substr($f->getPathname(), strlen($site) + 1);
    }
    sort($files);
    return $files;
}

/** [attribute, value] for every href, src and action in a page */
function preview_links(string $html): array
{
    preg_match_all('/\b(href|src|action)="([^"]*)"/', $html, $m, PREG_SET_ORDER);
    return array_map(fn($x) => [$x[1], html_entity_decode($x[2])], $m);
}

test('the preview builds, in English and in Sinhala', function () use ($buildCode, $buildOut, $site) {
    assert_same(0, $buildCode, $buildOut);
    assert_contains($buildOut, 'Preview built in');
    assert_true(is_file("$site/index.html") && is_file("$site/si/index.html"));
    $html = array_filter(preview_files($site), fn($f) => str_ends_with($f, '.html') && !str_contains($f, '/'));
    foreach (array_filter($html, fn($f) => !str_starts_with($f, 'admin')) as $f) {
        assert_true(is_file("$site/si/$f") || is_file("$site/$f") === false, "si/$f is missing");
    }
    assert_true(count(glob("$site/si/*.html")) >= 40, 'too few Sinhala pages');
});

test('no saved file has an unmapped .php link or the build server address', function () use ($site) {
    foreach (preview_files($site) as $f) {
        if (preg_match('/\.(png|jpe?g|woff2?|gif|ico)$/', $f)) continue;
        $body = (string)file_get_contents("$site/$f");
        assert_not_contains($body, '127.0.0.1');
        if (!str_ends_with($f, '.html')) continue;
        foreach (preview_links($body) as [$attr, $v]) {
            assert_true(!preg_match('/\.php(\?|#|$)/', $v), "$f: $attr=\"$v\"");
        }
    }
});

test('si/index.html is Sinhala and links back to the English page', function () use ($site) {
    $si = (string)file_get_contents("$site/si/index.html");
    assert_contains($si, '<html lang="si">');
    assert_contains($si, 'class="lang-switch" href="../index.html" hreflang="en"');
    assert_not_contains($si, 'fc-preview');
    assert_contains($si, "document.addEventListener('submit'");
    $en = (string)file_get_contents("$site/index.html");
    assert_contains($en, '<html lang="en">');
    assert_contains($en, 'class="lang-switch" href="si/index.html" hreflang="si"');
    assert_not_contains($en, 'fc-preview');
    assert_contains((string)file_get_contents("$site/admin/index.html"), 'class="fc-preview" role="note" lang="en"');
    assert_contains((string)file_get_contents("$site/portal/index.html"), 'class="fc-preview"');
});

test('Sinhala pages keep to si/: only the English switch, admin, portal and shared assets leave it', function () use ($site) {
    foreach (glob("$site/si/*.html") as $path) {
        $f = 'si/' . basename($path);
        $html = (string)file_get_contents($path);
        preg_match_all('/<(?:a|link)\b[^>]*\bhreflang="en"[^>]*>/', $html, $sw);
        $english = [];
        foreach ($sw[0] as $tag) if (preg_match('/href="([^"]*)"/', $tag, $h)) $english[] = $h[1];
        assert_true(count($english) >= 1, "$f: no English switch");
        foreach (preview_links($html) as [$attr, $v]) {
            if (preg_match('#^(https?:|mailto:|tel:|\#|data:)#', $v)) continue;
            $file = preg_replace('/[?#].*$/', '', $v);
            if (str_starts_with($file, '../')) {
                $ok = preg_match('#^\.\./(assets/|uploads/|admin/|portal/)#', $file)
                    || in_array($v, $english, true); // the English version of this page: the language switch and its hreflang link
                assert_true((bool)$ok, "$f: $attr=\"$v\" leaves si/");
            } else {
                assert_true(!str_contains($file, '/'), "$f: $attr=\"$v\"");
            }
            assert_true(is_file(dirname($path) . '/' . $file), "$f: $attr=\"$v\" does not exist");
        }
    }
});

test('English pages link every local file that exists, and their Sinhala switch goes to si/', function () use ($site) {
    foreach (glob("$site/*.html") as $path) {
        $f = basename($path);
        $html = (string)file_get_contents($path);
        foreach (preview_links($html) as [$attr, $v]) {
            if (preg_match('#^(https?:|mailto:|tel:|\#|data:)#', $v)) continue;
            $file = preg_replace('/[?#].*$/', '', $v);
            assert_true(is_file("$site/$file"), "$f: $attr=\"$v\" does not exist");
        }
        if (preg_match('/class="lang-switch" href="([^"]*)"/', $html, $m)) {
            assert_true(str_starts_with($m[1], 'si/') && is_file("$site/" . $m[1]), "$f: switch $m[1]");
        }
    }
});

test('Sinhala preview files point their shared files one level up (css, js, calendar file stays in si/)', function () use ($site) {
    $si = (string)file_get_contents("$site/si/index.html");
    assert_contains($si, 'href="../assets/css/fc-base.css');
    assert_contains($si, 'src="../assets/js/site.js');
    assert_not_contains($si, 'href="assets/');
    assert_not_contains($si, 'src="assets/');
    assert_contains((string)file_get_contents("$site/si/booking-preview.html"), 'href="booking-preview.ics"');
    assert_true(is_file("$site/si/booking-preview.ics"));
    assert_contains((string)file_get_contents("$site/si/index.html"), '../admin/login.html');
});

test('the home page shows its home photo (in About) with a description, and every uploads/ file a page uses was copied', function () use ($site) {
    $home = (string)file_get_contents("$site/index.html");
    assert_true((bool)preg_match('#<img src="uploads/site/' . sample_photo_name('home') . '"[^>]*\balt="[^"]+"#', $home), 'home photo with alt, in About');
    foreach (array_filter(preview_files($site), fn($f) => str_ends_with($f, '.html')) as $f) {
        $dir = dirname("$site/$f");
        $html = (string)file_get_contents("$site/$f");
        preg_match_all('#(?:src|srcset|href)="([^"]*uploads/[^"]*)"#', $html, $m);
        foreach ($m[1] as $v) {
            foreach (preg_split('/,\s*/', html_entity_decode($v)) as $part) {
                $file = preg_replace('/\s+\d+w$/', '', trim($part));
                assert_true(is_file("$dir/$file"), "$f: $file is missing");
            }
        }
    }
    assert_true(!is_dir("$site/assets/sample"), 'assets/sample is source only');
    assert_true(is_file("$site/assets/img/avatars/doctor-coat.webp"), 'image sub-folders are copied');
});

test('department, academy and article pages show their sample banner', function () use ($site) {
    // Paediatrician has no department page yet (no doctor listed), so its photo is seeded but not shown
    $depts = '';
    foreach (glob("$site/dept-*.html") as $f) $depts .= file_get_contents($f);
    foreach (['dept-opd', 'dept-obgyn', 'dept-ultrasound'] as $x) assert_contains($depts, 'uploads/site/' . sample_photo_name($x));
    assert_contains((string)file_get_contents("$site/academy.html"), 'uploads/site/' . sample_photo_name('academy-nursing'));
    $posts = '';
    foreach (glob("$site/post-*.html") as $f) $posts .= file_get_contents($f);
    assert_contains($posts, sample_photo_name('post-dengue'));
    assert_contains($posts, sample_photo_name('post-numbers'));
});

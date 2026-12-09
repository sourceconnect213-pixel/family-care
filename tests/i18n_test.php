<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins the language layer: language choice and cookie, t()/tn() lookup order, date/time names, lang_url, strict mode.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';

const ZWJ = "\u{200D}";
$doctorsSi = "\u{0DC0}\u{0DDB}\u{0DAF}\u{0DCA}" . ZWJ . "\u{0DBA}\u{0DC0}\u{0DBB}\u{0DD4}\u{0DB1}\u{0DCA}";

/** Re-resolve the language from the given $_GET / $_COOKIE */
function lang_as(?string $get, ?string $cookie = null): string
{
    $_GET = $get === null ? [] : ['lang' => $get];
    $_COOKIE = $cookie === null ? [] : ['lang' => $cookie];
    i18n_reset();
    return current_lang();
}

test('catalog bytes: Sinhala nav.doctors keeps its zero-width joiner', function () use ($doctorsSi) {
    lang_as('si');
    assert_same(bin2hex($doctorsSi), bin2hex(t('nav.doctors')));
    lang_as(null);
});

test('default language is English', function () {
    assert_same('en', lang_as(null));
    assert_same('Doctors', t('nav.doctors'));
});

test('?lang=xx is ignored; a bad cookie is ignored', function () {
    assert_same('en', lang_as('xx'));
    assert_same('en', lang_as(null, 'xx'));
    assert_same('si', lang_as('xx', 'si'));
});

test('?lang=si and the cookie both give Sinhala; the query wins over the cookie', function () use ($doctorsSi) {
    assert_same('si', lang_as('si'));
    assert_same($doctorsSi, t('nav.doctors'));
    assert_same('si', lang_as(null, 'si'));
    assert_same('en', lang_as('en', 'si'));
});

test('a Sinhala key with no Sinhala text shows the English text, never the key or empty', function () {
    $dir = sys_get_temp_dir() . '/fc-lang-' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir . '/en.php', "<?php return ['only.en' => 'English only', 'both' => 'Both en'];");
    file_put_contents($dir . '/si.php', "<?php return ['both' => 'Both si', 'empty.si' => ''];");
    on_test_exit(function () use ($dir) {
        array_map('unlink', glob($dir . '/*'));
        rmdir($dir);
    });
    $GLOBALS['FC_LANG_DIR'] = $dir;
    lang_as('si');
    assert_same('English only', t('only.en'));
    assert_same('Both si', t('both'));
    lang_as(null);
    assert_same('Both en', t('both'));
    unset($GLOBALS['FC_LANG_DIR']);
    lang_as(null);
});

test('a database override wins in Sinhala, blank or null overrides do not', function () {
    $pdo = db();
    $now = date('Y-m-d H:i:s');
    $ins = $pdo->prepare('INSERT INTO translations (tkey, si, reviewed, updated_at) VALUES (?,?,?,?)');
    $ins->execute(['nav.home', 'OVERRIDE', 1, $now]);
    $ins->execute(['nav.news', null, 0, $now]);
    $ins->execute(['nav.contact', '', 0, $now]);
    lang_as('si');
    assert_same('OVERRIDE', t('nav.home'));
    assert_same('පුවත්', t('nav.news'));
    assert_same('අප අමතන්න', t('nav.contact'));
    lang_as(null);
    assert_same('Home', t('nav.home'));
    $pdo->exec("DELETE FROM translations");
    lang_as(null);
});

test('placeholders are replaced and not escaped; tn picks one or other', function () {
    lang_as(null);
    assert_same('1 doctor', tn('doctors.count', 1));
    assert_same('3 doctors', tn('doctors.count', 3));
    assert_same('0 doctors', tn('doctors.count', 0));
    lang_as('si');
    assert_same('වෛද්‍යවරු 3', tn('doctors.count', 3));
    lang_as(null);
});

test('fmt_time in English and Sinhala', function () {
    lang_as(null);
    assert_same('4.00 pm', fmt_time('16:00'));
    assert_same('12.00 pm', fmt_time('12:00'));
    assert_same('12.30 am', fmt_time('00:30'));
    lang_as('si');
    assert_same('ප.ව. 4.00', fmt_time('16:00'));
    assert_same('පෙ.ව. 9.00', fmt_time('09:00'));
    assert_same('ප.ව. 12.00', fmt_time('12:00'));
    assert_same('පෙ.ව. 12.30', fmt_time('00:30'));
    lang_as(null);
});

test('fmt_date names in Sinhala; English unchanged', function () {
    lang_as(null);
    assert_same('Tuesday, 1 December', fmt_date('2026-12-01', 'l, j F'));
    lang_as('si');
    assert_same('අඟහරුවාදා, 1 දෙසැම්බර්', fmt_date('2026-12-01', 'l, j F'));
    assert_same('අඟ 1 දෙසැ 2026', fmt_date('2026-12-01', 'D j M Y'));
    assert_same('1 දෙසැම්බර් 2026', fmt_date('2026-12-01', 'j F Y'));
    assert_same('1 දෙසැ, ප.ව. 4.00', fmt_date('2026-12-01 16:00', 'j M, g.i a'));
    assert_same('අඟහරුවාදා, 1 දෙසැම්බර් 2026, පෙ.ව. 9.00', fmt_date('2026-12-01 09:00', 'l, j F Y, g.i a'));
    assert_same('ප.ව.', fmt_date('2026-12-01 16:00', 'a'));
    assert_same('1', fmt_date('2026-12-01', 'j'));
    assert_same('දෙසැ', fmt_date('2026-12-01', 'M'));
    assert_same('Y 2026', fmt_date('2026-12-01', '\Y Y'));
    foreach (['ඉරි' => '2026-11-29', 'සඳු' => '2026-11-30'] as $short => $d) assert_same($short, fmt_date($d, 'D'));
    lang_as(null);
});

test('every Sinhala key exists in English, and all dates/months are filled', function () {
    $en = require dirname(__DIR__) . '/includes/lang/en.php';
    $si = require dirname(__DIR__) . '/includes/lang/si.php';
    assert_same([], array_values(array_diff(array_keys($si), array_keys($en))));
    assert_same([], array_values(array_diff(array_keys($en), array_keys($si))), 'seed is complete');
    foreach ($si as $k => $v) assert_true(trim($v) !== '', "empty $k");
});

test('spec_name uses name_si only in Sinhala and only when set', function () {
    $s = ['name' => 'Cardiology', 'name_si' => 'හෘද රෝග'];
    lang_as(null);
    assert_same('Cardiology', spec_name($s));
    lang_as('si');
    assert_same('හෘද රෝග', spec_name($s));
    assert_same('Cardiology', spec_name(['name' => 'Cardiology', 'name_si' => '']));
    assert_same('Cardiology', spec_name(['name' => 'Cardiology', 'name_si' => null]));
    lang_as(null);
});

test('in_lang forces a language and restores it, even after an exception', function () {
    lang_as('si');
    assert_same('Doctors', in_lang('en', fn() => t('nav.doctors')));
    assert_same('4.00 pm', in_lang('en', fn() => fmt_time('16:00')));
    try {
        in_lang('en', function () { throw new RuntimeException('x'); });
    } catch (RuntimeException $e) {
    }
    assert_same('si', current_lang());
    assert_same('7', in_lang('en', fn() => in_lang('si', fn() => '7')));
    lang_as(null);
});

test('admin and portal scripts are always English', function () {
    $keep = $_SERVER['SCRIPT_FILENAME'];
    $root = dirname(__DIR__);
    foreach (['admin/index.php', 'portal/index.php'] as $s) {
        $_SERVER['SCRIPT_FILENAME'] = "$root/$s";
        assert_same('en', lang_as('si', 'si'), $s);
    }
    $_SERVER['SCRIPT_FILENAME'] = "$root/doctors.php";
    assert_same('si', lang_as('si'));
    $_SERVER['SCRIPT_FILENAME'] = $keep;
    lang_as(null);
});

test('lang_url keeps the other parameters and uses a relative link', function () {
    $keep = $_SERVER['SCRIPT_FILENAME'];
    $_SERVER['SCRIPT_FILENAME'] = dirname(__DIR__) . '/book.php';
    $_GET = ['schedule' => '3', 'date' => '2026-12-01'];
    $url = lang_url('si');
    assert_true(str_ends_with($url, 'book.php?schedule=3&date=2026-12-01&lang=si'), $url);
    assert_true($url[0] !== '/' && !str_contains($url, '://'), $url);
    $_GET = ['schedule' => '3', 'lang' => 'si', 'date' => '2026-12-01'];
    assert_same(substr($url, 0, strpos($url, 'book.php')) . 'book.php?schedule=3&lang=en&date=2026-12-01', lang_url('en'));
    $_SERVER['SCRIPT_FILENAME'] = $keep;
    lang_as(null);
});

test('HTTP: ?lang=si sets the cookie, the cookie alone keeps Sinhala, ?lang=xx is ignored', function () use ($doctorsSi) {
    $base = start_server();
    $c = new Client($base);
    $r = $c->get('tests/fixtures/i18n_page.php');
    assert_contains($r->body, "lang=en\ndoctors=Doctors");
    assert_same([], array_values(array_filter($r->headers['set-cookie'] ?? [], fn($h) => str_starts_with($h, 'lang='))));

    $r = $c->get('tests/fixtures/i18n_page.php?lang=xx');
    assert_contains($r->body, 'lang=en');
    assert_same([], array_values(array_filter($r->headers['set-cookie'] ?? [], fn($h) => str_starts_with($h, 'lang='))));

    $r = $c->get('tests/fixtures/i18n_page.php?lang=si');
    assert_contains($r->body, "lang=si\ndoctors=$doctorsSi");
    $cookie = array_values(array_filter($r->headers['set-cookie'] ?? [], fn($h) => str_starts_with($h, 'lang=si')));
    assert_same(1, count($cookie), 'one lang cookie');
    $lc = strtolower($cookie[0]);
    foreach (['max-age=31536000', 'path=/', 'samesite=lax', 'httponly'] as $attr) assert_contains($lc, $attr);
    assert_not_contains($lc, 'secure');

    $r = $c->get('tests/fixtures/i18n_page.php');
    assert_contains($r->body, 'lang=si');
    $r = $c->get('tests/fixtures/i18n_page.php?lang=xx');
    assert_contains($r->body, 'lang=si');
    $r = $c->get('tests/fixtures/i18n_page.php?lang=en');
    assert_contains($r->body, 'lang=en');
});

test('HTTP: strict mode returns the key and marks the page; off by default', function () {
    $base = start_server();
    $r = (new Client($base))->get('tests/fixtures/i18n_page.php?missing=1');
    assert_contains($r->body, 'unknown=no.such.key');
    assert_contains($r->body, '<!--i18n-missing:no.such.key-->');
    assert_same(1, substr_count($r->body, '<!--i18n-missing:'));
    $r = (new Client($base))->get('tests/fixtures/i18n_page.php');
    assert_not_contains($r->body, 'i18n-missing');
});

test('in strict mode off, an unknown key returns the key with no marker', function () {
    putenv('FC_I18N_STRICT');
    lang_as(null);
    assert_same('no.such.key', t('no.such.key'));
    assert_same(0, ob_get_level());
});

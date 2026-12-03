<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The remaining public pages (spec §6): services, health checks, careers, contact, IHT Academy, website pages, news,
// article and the 404, in both languages, with every form still storing its enquiry and keeping its protections.
// Runs the pages over HTTP with strict translations on, so a missing key shows up as an i18n-missing marker.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

seed_sample_data(db());
$pdo = db();
$pdo->exec("INSERT INTO posts (title, summary, body, youtube_url, kind, published, published_on) VALUES
    ('Video article', 'Watch this', 'A short <b>video</b> about handwashing.', 'https://youtu.be/dQw4w9WgXcQ', 'tip', 1, '2020-01-01')");
$videoId = (int)$pdo->lastInsertId();
// SMS on, sent to a closed local port: every attempt is logged in sms_log (as failed) and nothing leaves the machine
$pdo->exec("UPDATE settings SET svalue = 'notify_lk' WHERE skey = 'sms_provider'");
$pdo->exec("UPDATE settings SET svalue = '1' WHERE skey = 'notify_enquiries'");
putenv('FC_SMS_MOCK_URL=http://127.0.0.1:9/');
putenv('FC_I18N_STRICT=1');
$base = start_server();

function rows(string $sql, array $params = []): array
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function enquiries(string $kind): array
{
    return rows('SELECT * FROM enquiries WHERE kind = ? AND ip != ?', [$kind, '127.0.0.1x']);
}

function xp(string $html): DOMXPath
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    return new DOMXPath($doc);
}

$firstPost = (int)rows('SELECT MIN(id) AS id FROM posts')[0]['id'];
$pages = [
    'services.php', 'health-checks.php', 'careers.php', 'contact.php', 'academy.php', 'news.php',
    "post.php?id=$firstPost", "post.php?id=$videoId", 'page.php?slug=' . rows('SELECT slug FROM pages WHERE published = 1 AND slug != ? ORDER BY sort_order LIMIT 1', ['careers'])[0]['slug'],
];

test('every page returns 200 in English and Sinhala, with no missing translation and no old stylesheet', function () use ($base, $pages) {
    foreach (['en', 'si'] as $lang) {
        foreach ($pages as $p) {
            $r = (new Client($base))->get($p . (str_contains($p, '?') ? '&' : '?') . "lang=$lang");
            assert_same(200, $r->code, "$p ($lang)");
            assert_not_contains($r->body, 'i18n-missing');
            assert_not_contains($r->body, 'style.css');
            assert_contains($r->body, 'assets/css/fc-pages.css');
            assert_contains($r->body, '<html lang="' . $lang . '"');
        }
    }
});

test('no public template uses a class that only the deleted style.css defined', function () {
    assert_true(!file_exists(dirname(__DIR__) . '/assets/css/style.css'), 'style.css is deleted');
    $files = array_merge(glob(dirname(__DIR__) . '/*.php'), glob(dirname(__DIR__) . '/includes/*.php'));
    foreach ($files as $f) {
        $src = (string)file_get_contents($f);
        foreach (['doc-card', 'doc-grid', 'btn--navy', 'page-hero', 'section--mist', 'card-form', 'btn--ghost', 'btn--large'] as $old) {
            assert_true(!preg_match('/class="[^"]*\b' . preg_quote($old, '/') . '\b/', $src), basename($f) . " still uses .$old");
        }
    }
});

test('each form rejects missing consent with the translated message and stores nothing', function () use ($base) {
    $person = ['name' => 'Pages Tester', 'phone' => '0771234567', 'email' => ''];
    $cases = [
        ['contact.php', 'contact', ['type' => 'contact', 'message' => 'Is there parking?']],
        ['health-checks.php', 'health_check', ['ref' => '']],
        ['academy.php', 'course', ['ref' => '']],
        ['careers.php', 'job', ['ref' => '']],
    ];
    foreach (['en' => 'Tick the box to let us store your details and contact you.', 'si' => in_lang('si', fn() => t('form.err_consent'))] as $lang => $msg) {
        foreach ($cases as [$page, $kind, $extra]) {
            $c = new Client($base);
            $c->get("$page?lang=$lang");
            $r = $c->post($page, $person + $extra + ['csrf' => $c->get($page)->csrf(), 'form' => $kind]);
            assert_same(200, $r->code, "$page ($lang)");
            assert_contains($r->body, e($msg));
            assert_contains($r->body, 'role="alert"');
            assert_contains($r->body, 'aria-invalid="true"');
        }
    }
    assert_same(0, (int)rows('SELECT COUNT(*) AS n FROM enquiries WHERE name = ?', ['Pages Tester'])[0]['n']);
    assert_true(in_lang('si', fn() => t('form.err_consent')) !== 'Tick the box to let us store your details and contact you.', 'Sinhala text exists');
});

test('contact, feedback, health check and course forms still store their enquiry', function () use ($base) {
    $person = ['name' => 'Stored Person', 'phone' => '0772223333', 'email' => '', 'consent' => '1'];
    $c = new Client($base);
    $c->get('contact.php?lang=si');
    $r = $c->post('contact.php', $person + ['csrf' => $c->get('contact.php')->csrf(), 'form' => 'contact', 'type' => 'feedback', 'message' => 'Thank you all']);
    assert_same(302, $r->code);
    assert_same(1, count(rows("SELECT id FROM enquiries WHERE kind = 'feedback' AND name = 'Stored Person'")));

    $r = $c->post('health-checks.php', $person + ['csrf' => $c->get('health-checks.php')->csrf(), 'form' => 'health_check', 'ref' => '', 'message' => 'Any day']);
    assert_same(302, $r->code);
    $hc = rows("SELECT * FROM enquiries WHERE kind = 'health_check' AND name = 'Stored Person'");
    assert_same(1, count($hc));
    assert_same('Not sure yet', $hc[0]['ref_title'], 'stored in English for the admin inbox, even from a Sinhala visit');

    $r = $c->post('academy.php', $person + ['csrf' => $c->get('academy.php')->csrf(), 'form' => 'course', 'ref' => '']);
    assert_same(302, $r->code);
    assert_same(1, count(rows("SELECT id FROM enquiries WHERE kind = 'course' AND name = 'Stored Person'")));
});

test('a job application keeps its CV protections: real PDF stored, PHP renamed .pdf rejected', function () use ($base) {
    $pdf = tempnam(sys_get_temp_dir(), 'fc-cv-') . '.pdf';
    file_put_contents($pdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    $fake = tempnam(sys_get_temp_dir(), 'fc-cv-') . '.pdf';
    file_put_contents($fake, "<?php echo 'x'; ?>\n");
    on_test_exit(function () use ($pdf, $fake) { @unlink($pdf); @unlink($fake); });
    $person = ['name' => 'Cv Person', 'phone' => '0774445555', 'email' => '', 'consent' => '1', 'form' => 'job', 'message' => 'Nurse'];
    $c = new Client($base);
    $r = $c->post('careers.php', $person + ['csrf' => $c->get('careers.php')->csrf()], ['cv' => $fake]);
    assert_same(200, $r->code);
    assert_contains($r->body, 'Upload your CV as a PDF or Word document.');
    assert_same(0, count(rows("SELECT id FROM enquiries WHERE name = 'Cv Person'")));
    $r = $c->post('careers.php', $person + ['csrf' => $c->get('careers.php')->csrf()], ['cv' => $pdf]);
    assert_same(302, $r->code);
    $row = rows("SELECT * FROM enquiries WHERE name = 'Cv Person'");
    assert_same(1, count($row));
    on_test_exit(fn() => @unlink(dirname(__DIR__) . '/uploads/private/' . $row[0]['attachment']));
    assert_true((bool)preg_match('/^[a-f0-9]{24}\.pdf$/', (string)$row[0]['attachment']));
});

test('the official-number SMS for an enquiry is English even when the visitor reads Sinhala', function () use ($base) {
    $c = new Client($base);
    $c->get('contact.php?lang=si');
    $r = $c->post('contact.php', ['name' => 'Sinhala Visitor', 'phone' => '0779998888', 'email' => '', 'consent' => '1', 'csrf' => $c->get('contact.php')->csrf(),
        'form' => 'contact', 'type' => 'contact', 'message' => 'Parking?']);
    assert_same(302, $r->code);
    $sms = [];
    for ($i = 0; $i < 30 && !$sms; $i++) {
        $sms = rows("SELECT message FROM sms_log WHERE kind = 'official_enquiry' AND message LIKE '%Sinhala Visitor%'");
        if (!$sms) usleep(100000);
    }
    assert_same(1, count($sms), 'the SMS was attempted');
    assert_true(str_starts_with($sms[0]['message'], 'New contact message'), $sms[0]['message']);
    assert_true(!preg_match('/[\x{0D80}-\x{0DFF}]/u', $sms[0]['message']), 'no Sinhala letters in the SMS');
});

test('the IHT Academy page uses the IHT classes, and its filter works with and without JavaScript', function () use ($base) {
    $r = (new Client($base))->get('academy.php');
    assert_contains($r->body, 'class="iht-hero"');
    assert_contains($r->body, 'iht-apply');
    $x = xp($r->body);
    $chips = $x->query('//a[contains(@class,"chip")][@data-level]');
    $cards = $x->query('//article[contains(@class,"course")][@data-level]');
    assert_true($chips->length >= 2 && $cards->length >= 1, 'level chips and course cards carry data-level');
    // Without JavaScript the chips are links that filter on the server
    $level = $x->query('//a[contains(@class,"chip")][@data-level!=""]')->item(0);
    $href = $level->getAttribute('href');
    assert_contains($href, 'academy.php?level=');
    $f = xp((new Client($base))->get(explode('#', $href)[0])->body);
    foreach ($f->query('//article[contains(@class,"course")]') as $card) {
        $hidden = $card->hasAttribute('hidden');
        assert_same($card->getAttribute('data-level') !== $level->getAttribute('data-level'), $hidden, 'only the chosen level shows');
    }
    // The page script binds to the same attributes
    $js = (string)file_get_contents(dirname(__DIR__) . '/assets/js/site.js');
    assert_contains($js, ".chips .chip[data-level]");
    assert_contains($js, "'.course'");
});

test('an article with a YouTube link embeds youtube-nocookie.com with a title', function () use ($base, $videoId) {
    $r = (new Client($base))->get("post.php?id=$videoId");
    assert_contains($r->body, 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
    assert_contains($r->body, 'title="Video article"');
    assert_not_contains($r->body, '<b>video</b>');
    assert_contains($r->body, '&lt;b&gt;video&lt;/b&gt;');
});

test('a long unbroken URL in an article stays inside the reading column', function () use ($base, $firstPost) {
    $r = (new Client($base))->get("post.php?id=$firstPost");
    assert_contains($r->body, SAMPLE_LONG_URL);
    $css = (string)file_get_contents(dirname(__DIR__) . '/assets/css/fc-pages.css') . (string)file_get_contents(dirname(__DIR__) . '/assets/css/fc-components.css');
    assert_true((bool)preg_match('/\.article\s*\{[^}]*overflow-wrap:\s*anywhere/', $css), '.article wraps');
    assert_true((bool)preg_match('/\.prose\s*\{[^}]*overflow-wrap:\s*anywhere/', $css), '.prose wraps');
});

test('unknown pages and articles give a 404 with the new layout and a way forward', function () use ($base) {
    foreach (['en', 'si'] as $lang) {
        foreach (["page.php?slug=nope&lang=$lang", "post.php?id=99999&lang=$lang", "specialty.php?id=99999&lang=$lang"] as $p) {
            $r = (new Client($base))->get($p);
            assert_same(404, $r->code, $p);
            assert_contains($r->body, 'class="section not-found"');
            assert_contains($r->body, 'not-found__links');
            assert_contains($r->body, 'href="doctors.php"');
            assert_not_contains($r->body, 'btn--navy');
            assert_not_contains($r->body, 'i18n-missing');
        }
    }
});

test('the preview banner sits above the phone bottom bar', function () {
    $src = (string)file_get_contents(dirname(__DIR__) . '/tools/build-preview.php');
    assert_contains($src, 'body.has-bottom-bar .fc-preview{bottom:calc(96px');
    assert_not_contains($src, 'bottom:66px');
});

<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins the page chrome every public page shares (spec §5): the one-row header, the menu sheet,
// the footer and the phone bottom bar, in English and Sinhala; plus the alert icons from render_flash().
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

seed_sample_data(db());
// Distinct numbers, so each one is checked on its own
db()->prepare("UPDATE settings SET svalue = ? WHERE skey = ?")->execute(['+94 11 222 3333', 'emergency_phone']);
db()->prepare("UPDATE settings SET svalue = ? WHERE skey = ?")->execute(['+94 11 444 5555', 'phone']);
db()->prepare("UPDATE settings SET svalue = ? WHERE skey = ?")->execute(['https://www.facebook.com/example', 'facebook_url']);
db()->prepare("UPDATE settings SET svalue = ? WHERE skey = ?")->execute(['javascript:alert(1)', 'instagram_url']); // not http(s): never linked

$base = start_server();
$en = (new Client($base))->get('index.php');
$si = (new Client($base))->get('index.php?lang=si');

/** XPath over a page (HTML5 elements are fine; libxml's warnings about them are ignored) */
function page_xpath(string $html): DOMXPath
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    return new DOMXPath($doc);
}

/** Text of the first node matching $query, whitespace collapsed ('' if none) */
function xtext(DOMXPath $x, string $query): string
{
    $n = $x->query($query)->item(0);
    return $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent)) : '';
}

function assert_xpath(DOMXPath $x, string $query, string $msg = ''): void
{
    assert_true($x->query($query)->length > 0, ($msg !== '' ? "$msg: " : '') . "nothing matches $query");
}

test('English home page: <html lang="en">, a Sinhala hreflang alternate and the language link', function () use ($en) {
    assert_same(200, $en->code);
    $x = page_xpath($en->body);
    assert_xpath($x, '/html[@lang="en"]');
    assert_xpath($x, '//head/link[@rel="alternate"][@hreflang="si"][contains(@href, "lang=si")]');
    assert_xpath($x, '//head/link[@rel="alternate"][@hreflang="en"][contains(@href, "lang=en")]');
    assert_same('සිංහල', xtext($x, '//header//a[contains(@href, "lang=si")]'), 'language link');
    assert_xpath($x, '//header//a[contains(@href, "lang=si")][@lang="si"][@hreflang="si"]', 'the link is marked as Sinhala');
});

test('the header and footer have no health-checks link', function () use ($en) {
    $x = page_xpath($en->body);
    assert_same(0, $x->query('//header//a[contains(@href, "health-checks")] | //footer//a[contains(@href, "health-checks")]')->length);
});

test('the header nav links to the five main pages, in the spec order', function () use ($en) {
    $x = page_xpath($en->body);
    $hrefs = [];
    foreach ($x->query('//header//nav[contains(@class, "site-nav")]//a') as $a) $hrefs[] = $a->getAttribute('href');
    assert_same(['doctors.php', 'opd.php', 'services.php', 'academy.php', 'contact.php'], $hrefs);
    assert_same('IHT Training', xtext($x, '//header//nav//a[@href="academy.php"]'));
});

test('the header has a red "Channel a doctor" link to doctors.php', function () use ($en) {
    $x = page_xpath($en->body);
    assert_same('Channel a doctor', xtext($x, '//header//a[@href="doctors.php"][contains(concat(" ", @class, " "), " btn--red ")]'));
});

test('the sticky header is followed by its compact-state sentinel', function () use ($en) {
    $x = page_xpath($en->body);
    assert_xpath($x, '//header[contains(@class, "site-header")]/following-sibling::*[1][contains(concat(" ", @class, " "), " header-sentinel ")][@aria-hidden="true"]');
});

test('the menu button is a link to #menu and the sheet with id="menu" exists', function () use ($en) {
    $x = page_xpath($en->body);
    assert_xpath($x, '//header//a[@href="#menu"]');
    assert_xpath($x, '//*[@id="menu"][contains(concat(" ", @class, " "), " sheet ")]');
});

test('the menu sheet lists the main pages, then the secondary pages, then the emergency number', function () use ($en) {
    $x = page_xpath($en->body);
    $hrefs = [];
    foreach ($x->query('//*[@id="menu"]//a') as $a) $hrefs[] = $a->getAttribute('href');
    $main = ['index.php', 'doctors.php', 'opd.php', 'services.php', 'academy.php', 'contact.php'];
    $secondary = ['page.php?slug=about', 'page.php?slug=laboratory', 'page.php?slug=cosmetics', 'page.php?slug=facilities',
        'timetable.php', 'news.php', 'careers.php', 'check.php'];
    $links = array_values(array_filter($hrefs, fn($h) => in_array($h, [...$main, ...$secondary, 'tel:+94112223333'], true)));
    assert_same([...$main, ...$secondary, 'tel:+94112223333'], $links);
    assert_same('About us', xtext($x, '//*[@id="menu"]//a[@href="page.php?slug=about"]'), 'admin page titles feed the list');
    assert_same('Health tips', xtext($x, '//*[@id="menu"]//a[@href="news.php"]'));
    assert_same('My booking', xtext($x, '//*[@id="menu"]//a[@href="check.php"]'));
    assert_contains(xtext($x, '//*[@id="menu"]//a[@href="tel:+94112223333"]'), '+94 11 222 3333');
});

test('the sheet close link points at a real element, never "#", so closing does not jump to the top', function () use ($en) {
    $x = page_xpath($en->body);
    $href = $x->query('//*[@id="menu"]//a[contains(@class, "sheet__close")]')->item(0)?->getAttribute('href');
    assert_true($href !== null && str_starts_with($href, '#') && strlen($href) > 1 && $href !== '#menu', "close link href: $href");
    assert_xpath($x, '//*[@id="' . substr($href, 1) . '"]', 'close target');
});

test('the emergency number from settings is on the page as a tel: link', function () use ($en) {
    assert_contains($en->body, '+94 11 222 3333');
    assert_contains($en->body, 'href="tel:+94112223333"');
});

test('the phone bottom bar has "Channel a doctor" and "Emergency call", and the body makes room for it', function () use ($en) {
    $x = page_xpath($en->body);
    assert_xpath($x, '//body[contains(concat(" ", @class, " "), " has-bottom-bar ")]');
    // the brief: Emergency is the red-filled button, first; Channel a doctor is outlined and never red
    assert_same('Emergency call', xtext($x, '//*[contains(concat(" ", @class, " "), " bottom-bar ")]/a[1][@href="tel:+94112223333"][contains(concat(" ", @class, " "), " btn--red ")][not(contains(concat(" ", @class, " "), " btn--line "))]'));
    assert_same('Channel a doctor', xtext($x, '//*[contains(concat(" ", @class, " "), " bottom-bar ")]/a[2][@href="doctors.php"][contains(concat(" ", @class, " "), " btn--line ")][not(contains(concat(" ", @class, " "), " btn--red "))]'));
});

test('the footer has the phones, address, hours, page links, the IHT line and both sign-in links', function () use ($en) {
    $x = page_xpath($en->body);
    assert_xpath($x, '//footer//a[@href="admin/login.php"]');
    assert_xpath($x, '//footer//a[@href="portal/login.php"]');
    assert_xpath($x, '//footer//a[@href="tel:+94114445555"]');
    assert_xpath($x, '//footer//a[@href="tel:+94112223333"]');
    $footer = xtext($x, '//footer');
    assert_contains($footer, setting('address'));
    assert_contains($footer, 'Laboratory: 24 hours');
    assert_contains($footer, setting('academy_name'));
    foreach (['doctors.php', 'opd.php', 'timetable.php', 'check.php', 'academy.php', 'contact.php', 'page.php?slug=about'] as $href) {
        assert_xpath($x, '//footer//a[@href="' . $href . '"]');
    }
});

test('the header has the emergency number as a tel: link with a spoken label', function () use ($en, $si) {
    assert_same('Emergency call +94 11 222 3333', xtext(page_xpath($en->body), '//header//a[contains(@class, "site-header__emergency")][@href="tel:+94112223333"]'));
    assert_same('හදිසි ඇමතුම +94 11 222 3333', xtext(page_xpath($si->body), '//header//a[contains(@class, "site-header__emergency")][@href="tel:+94112223333"]'));
});

test('the footer phone band lists the emergency number first, before the channelling number', function () use ($en) {
    $x = page_xpath($en->body);
    $hrefs = [];
    foreach ($x->query('//footer//*[contains(@class, "site-footer__hotlines")]//a') as $a) $hrefs[] = $a->getAttribute('href');
    assert_same(['tel:+94112223333', 'tel:+94114445555'], array_slice($hrefs, 0, 2));
});

test('the footer links only the social pages entered as http(s) addresses', function () use ($en, $si) {
    foreach ([[$en, 'Follow us'], [$si, 'අපව අනුගමනය කරන්න']] as [$page, $heading]) {
        $x = page_xpath($page->body);
        assert_same($heading, xtext($x, '//footer//h2[@id="footer-follow"]'));
        assert_same('Facebook', xtext($x, '//footer//ul[contains(@class, "site-footer__social")]'));
        assert_xpath($x, '//footer//a[@href="https://www.facebook.com/example"][@rel="noopener"]');
    }
    assert_same(0, page_xpath($en->body)->query('//a[contains(@href, "javascript:")]')->length);
});

test('with no social pages entered, the footer has no "Follow us" heading', function () use ($base) {
    $pdo = db();
    $pdo->exec("UPDATE settings SET svalue = '' WHERE skey IN ('facebook_url', 'instagram_url')");
    try {
        $body = (new Client($base))->get('index.php')->body;
    } finally {
        $pdo->exec("UPDATE settings SET svalue = 'https://www.facebook.com/example' WHERE skey = 'facebook_url'");
    }
    assert_same(0, page_xpath($body)->query('//*[@id="footer-follow"]')->length);
});

test('the page links the three new stylesheets and the web fonts, and no longer links style.css', function () use ($en) {
    $x = page_xpath($en->body);
    $sheets = [];
    foreach ($x->query('//head/link[@rel="stylesheet"]') as $l) $sheets[] = preg_replace('/\?.*$/', '', $l->getAttribute('href'));
    $fonts = 'https://fonts.googleapis.com/css2';
    assert_same([$fonts, 'assets/css/fc-base.css', 'assets/css/fc-components.css', 'assets/css/fc-pages.css'], $sheets);
    $font = $x->query('//head/link[@rel="stylesheet"]')->item(0)->getAttribute('href');
    assert_contains($font, 'family=Atkinson+Hyperlegible+Next:wght@400;700;800');
    assert_contains($font, 'family=Noto+Sans+Sinhala:wght@400;600;700');
    assert_contains($font, 'display=swap');
    assert_xpath($x, '//head/link[@rel="preconnect"][@href="https://fonts.googleapis.com"]');
    assert_xpath($x, '//head/link[@rel="preconnect"][@href="https://fonts.gstatic.com"][@crossorigin]');
    assert_not_contains($en->body, 'style.css');
});

test('Sinhala home page: <html lang="si">, the language link reads English, and no key is missing', function () use ($en, $si) {
    assert_same(200, $si->code);
    $x = page_xpath($si->body);
    assert_xpath($x, '/html[@lang="si"]');
    assert_same('English', xtext($x, '//header//a[contains(@href, "lang=en")]'));
    assert_xpath($x, '//header//a[contains(@href, "lang=en")][@lang="en"][@hreflang="en"]');
    assert_same(t('nav.doctors'), xtext(page_xpath($en->body), '//header//nav//a[@href="doctors.php"]'));
    assert_same(in_lang('si', fn() => t('nav.doctors')), xtext($x, '//header//nav//a[@href="doctors.php"]'));
    assert_not_contains($en->body, 'i18n-missing');
    assert_not_contains($si->body, 'i18n-missing');
});

test('the current section is marked with aria-current in the header nav', function () use ($base) {
    $x = page_xpath((new Client($base))->get('doctors.php')->body);
    assert_xpath($x, '//header//nav//a[@href="doctors.php"][@aria-current="page"]');
    assert_same(0, $x->query('//header//nav//a[@href="opd.php"][@aria-current]')->length);
    $x = page_xpath((new Client($base))->get('timetable.php')->body);
    assert_xpath($x, '//*[@id="menu"]//a[@href="timetable.php"][@aria-current="page"]', 'secondary pages are marked in the sheet');
});

test('every public page renders the new chrome with no missing key', function () use ($base) {
    $c = new Client($base);
    foreach (['index.php', 'doctors.php', 'opd.php', 'services.php', 'academy.php', 'contact.php',
        'timetable.php', 'news.php', 'careers.php', 'check.php', 'page.php?slug=about', 'doctor.php?id=999999'] as $p) {
        foreach (['', 'lang=si'] as $q) {
            $url = $p . ($q === '' ? '' : (str_contains($p, '?') ? '&' : '?') . $q);
            $r = $c->get($url);
            assert_true(in_array($r->code, [200, 404], true), "$url returned {$r->code}");
            assert_contains($r->body, 'id="menu"');
            assert_contains($r->body, 'class="site-footer');
            assert_not_contains($r->body, 'i18n-missing');
        }
    }
});

test('render_flash marks each kind of message with its own icon, not colour alone', function () {
    $_SESSION['flash'] = [['success', 'Saved.'], ['error', 'Enter your name.'], ['info', 'Heads up.']];
    $html = render_flash();
    assert_true((bool)preg_match('~class="alert alert--success"[^>]*>\s*<svg class="icon icon--check"~', $html), 'success has a tick');
    assert_true((bool)preg_match('~class="alert alert--error"[^>]*>\s*<svg class="icon icon--alert"~', $html), 'error has the alert icon');
    assert_true((bool)preg_match('~class="alert alert--info"[^>]*>\s*<svg class="icon icon--info"~', $html), 'info has the info icon');
    assert_contains($html, 'Enter your name.');
    assert_same([], $_SESSION['flash'] ?? []);
});

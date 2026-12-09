<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The site ships with no phone, email or address (the real ones are not known yet): nothing may show an empty
// tel: link, a "Call" with no number or an empty address. Filled in under Admin → Settings, everything comes back.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';

$base = start_server();
db()->exec("UPDATE settings SET svalue = '' WHERE skey = 'whatsapp'"); // v16 fills in the hospital's WhatsApp; this test needs none
$pages = ['index.php', 'contact.php', 'services.php', 'academy.php', 'page.php?slug=about', 'no-such-page.php'];

test('with no phone, email or address the footer, header and home page show none of them', function () use ($base, $pages) {
    $c = new Client($base);
    foreach ($pages as $p) {
        $body = $c->get($p)->body;
        assert_true(!str_contains($body, 'tel:'), "$p has a tel: link");
        assert_true(!str_contains($body, '000 0000'), "$p shows a placeholder number");
        assert_true(!str_contains($body, 'mailto:'), "$p has a mailto: link");
        assert_true(!str_contains($body, '<address'), "$p has an empty address");
        assert_true(!str_contains($body, 'footer-call'), "$p has the Call us heading");
    }
    $x = (new DOMDocument());
    libxml_use_internal_errors(true);
    $x->loadHTML('<?xml encoding="utf-8"?>' . $c->get('index.php')->body);
    $xp = new DOMXPath($x);
    $bar = $xp->query('//nav[contains(@class, "bottom-bar")]//a');
    assert_same(1, $bar->length, 'bottom bar has only Channel a doctor');
    assert_same('doctors.php', $bar->item(0)->getAttribute('href'));
    assert_true(str_contains($bar->item(0)->getAttribute('class'), 'btn--line') && !str_contains($bar->item(0)->getAttribute('class'), 'btn--red'), 'Channel stays outlined, no red without an emergency number');
    assert_same(0, $xp->query('//*[contains(@class, "home-action--emergency") or contains(@class, "sheet__emergency")]')->length);
});

test('with the details filled in under Admin → Settings the links come back', function () use ($base) {
    $st = db()->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    foreach (['phone' => '+94 11 222 3333', 'emergency_phone' => '+94 11 444 5555', 'email' => 'hello@example.test', 'address' => 'Kandy Road, Kelaniya'] as $k => $v) $st->execute([$v, $k]);
    $c = new Client($base);
    $home = $c->get('index.php')->body;
    foreach (['href="tel:+94112223333"', 'href="tel:+94114445555"', 'mailto:hello@example.test', '<address class="site-footer__address">Kandy Road, Kelaniya', '<address class="home-find__address">Kandy Road, Kelaniya', 'footer-call', 'home-action--emergency', 'sheet__emergency'] as $needle) {
        assert_contains($home, $needle);
    }
    assert_contains($home, 'Emergency call');
    assert_contains($c->get('contact.php')->body, 'href="tel:+94112223333"');
});

test('with every contact empty, no page has an empty definition list', function () use ($base) {
    db()->exec("UPDATE settings SET svalue = '' WHERE skey IN ('phone', 'emergency_phone', 'email', 'address')");
    $c = new Client($base);
    $dept = db()->query('SELECT id FROM specialties ORDER BY id LIMIT 1')->fetchColumn();
    foreach (['academy.php', "specialty.php?id=$dept", 'contact.php'] as $p) {
        $body = $c->get($p)->body;
        assert_same(0, preg_match('#<dl[^>]*>\s*</dl>#', $body), "$p has an empty <dl>");
    }
});

<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The brief's remaining home parts: popular searches, "What our patients say" slider (admin-managed, hidden when
// empty), the phone band that signs patients in by SMS code; lab prices; 404 search; doctor reviews and verified tick.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();
$admin = new Client($base);
$admin->post('admin/login.php', ['csrf' => $admin->get('admin/login.php')->csrf(), 'username' => $seed['admin'][0], 'password' => $seed['admin'][1]]);

test('the home page shows popular searches linking to departments', function () use ($base) {
    $body = (new Client($base))->get('index.php')->body;
    assert_contains($body, 'Popular searches:');
    assert_true((bool)preg_match('/class="popular__chip" href="[^"]*specialty\.php\?id=\d+"/', $body), 'a chip to a department');
});

test('the reviews slider shows the reviews, with arrows, dots and a pause button for JavaScript', function () use ($base) {
    $body = (new Client($base))->get('index.php')->body;
    assert_contains($body, 'What our patients say');
    assert_contains($body, 'data-reviews');
    assert_same(2, substr_count($body, 'class="review"'));
    assert_contains($body, 'class="reviews__pause"');
    assert_same(2, substr_count($body, 'class="reviews__dot"'));
    assert_contains((new Client($base))->get('index.php?lang=si')->body, 'අපගේ රෝගීන් පවසන දේ');
});

test('staff add, hide and delete a review; the section disappears with none shown', function () use ($base, $admin) {
    $page = $admin->get('admin/testimonials.php?new=1');
    assert_same(200, $page->code);
    $admin->post('admin/testimonials.php', ['csrf' => $page->csrf(), 'action' => 'save', 'name' => 'N. Fernando', 'detail' => 'Kiribathgoda',
        'quote' => 'Quick channelling and kind nurses.', 'lang' => '', 'sort_order' => '0', 'active' => '1']);
    assert_contains((new Client($base))->get('index.php')->body, 'Quick channelling and kind nurses.');
    db()->exec('UPDATE testimonials SET active = 0');
    assert_not_contains((new Client($base))->get('index.php')->body, 'What our patients say');
    $id = (int)db()->query("SELECT id FROM testimonials WHERE name = 'N. Fernando'")->fetchColumn();
    $admin->post('admin/testimonials.php', ['csrf' => $admin->get("admin/testimonials.php?id=$id")->csrf(), 'id' => $id, 'action' => 'delete']);
    assert_same(0, (int)db()->query("SELECT COUNT(*) FROM testimonials WHERE id = $id")->fetchColumn());
    db()->exec('UPDATE testimonials SET active = 1');
});

test('a review in one language shows only on that language\'s site', function () use ($base) {
    db()->exec("INSERT INTO testimonials (name, quote, lang, active, sort_order, created_at) VALUES ('S. Kumari', 'සිංහල අදහස', 'si', 1, 0, '2026-01-01 00:00:00')");
    assert_not_contains((new Client($base))->get('index.php')->body, 'සිංහල අදහස');
    assert_contains((new Client($base))->get('index.php?lang=si')->body, 'සිංහල අදහස');
});

test('reception and lab logins cannot manage reviews', function () use ($base) {
    db()->prepare("INSERT INTO admins (username, name, password_hash, created_at, role) VALUES ('rev.desk', 'Desk', ?, ?, 'reception')")->execute([password_hash('preview-only', PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    $c = new Client($base);
    $c->post('admin/login.php', ['csrf' => $c->get('admin/login.php')->csrf(), 'username' => 'rev.desk', 'password' => 'preview-only']);
    assert_same(302, $c->get('admin/testimonials.php')->code);
});

test('the phone band posts name and mobile to the account sign-in with a +94 prefix', function () use ($base) {
    $body = (new Client($base))->get('index.php')->body;
    assert_contains($body, 'Your appointments, bills and reports on your phone');
    assert_true((bool)preg_match('/<form class="app-band__form" method="post" action="[^"]*account\.php">/', $body));
    assert_contains($body, '>+94<');
    assert_same('0771234567', normalize_phone('77 123 4567'), 'a number typed after +94');
});

test('the doctor page shows a verified tick with an SLMC number, and reviews about the doctor', function () use ($base, $seed) {
    $id = (int)$seed['demo_doctor_id'];
    db()->prepare("UPDATE doctors SET reg_no = '12345' WHERE id = ?")->execute([$id]);
    $body = (new Client($base))->get("doctor.php?id=$id")->body;
    assert_contains($body, 'class="verified"');
    assert_contains($body, 'Registered with the Sri Lanka Medical Council');
    assert_contains($body, 'class="doctor-reviews"');
});

test('health checks shows the lab price list with a WhatsApp booking button', function () use ($base) {
    $body = (new Client($base))->get('health-checks.php')->body;
    assert_contains($body, 'Lab test prices');
    assert_contains($body, 'Full blood count (FBC)');
    assert_contains($body, e(fmt_price(650)));
    assert_true((bool)preg_match('#href="https://wa\.me/94\d{9}\?text=#', $body), 'WhatsApp link');
});

test('the 404 page offers a search box', function () use ($base) {
    $r = (new Client($base))->get('doctor.php?id=999999');
    assert_same(404, $r->code);
    assert_contains($r->body, 'class="home-search not-found__search"');
});

test('wide screens get a My account link in the header', function () use ($base) {
    assert_contains((new Client($base))->get('index.php')->body, 'class="site-header__account"');
});

<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Admin panel and doctor portal on the public design system (Phase 2, Task 1): shell, menu, stacked tables.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();

function signed_in(string $base, string $area, array $cred): Client
{
    $c = new Client($base);
    $login = $c->get("$area/login.php");
    $r = $c->post("$area/login.php", ['csrf' => $login->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    assert_same(302, $r->code, "sign in as {$cred[0]}");
    if ($area === 'portal' && $c->get('portal/index.php')->location === 'password.php') {
        $form = $c->get('portal/password.php');
        $c->post('portal/password.php', ['csrf' => $form->csrf(), 'current' => $cred[1], 'new' => 'admin-ui-pass-1', 'new2' => 'admin-ui-pass-1']);
    }
    return $c;
}

test('admin pages use the shared tokens, the public font and the menu sheet', function () use ($base, $seed) {
    $body = signed_in($base, 'admin', $seed['admin'])->get('admin/index.php')->body;
    foreach (['fc-base.css', 'Atkinson+Hyperlegible+Next', 'id="admin-menu"', 'href="#admin-menu"', 'aria-controls="admin-menu"', 'translations.php'] as $s) assert_contains($body, $s);
});

test('staff see the menu without main-admin-only items', function () use ($base, $seed) {
    $body = signed_in($base, 'admin', $seed['staff'])->get('admin/index.php')->body;
    assert_contains($body, 'id="admin-menu"');
    foreach (['translations.php', 'settings.php', 'sms.php', 'doctor_accounts.php'] as $s) assert_not_contains($body, $s);
});

test('admin tables stack into labelled cards', function () use ($base, $seed) {
    $body = signed_in($base, 'admin', $seed['admin'])->get('admin/appointments.php')->body;
    assert_contains($body, 'table--stack');
    assert_contains($body, 'data-label="Patient"');
});

test('doctor portal uses the same shell', function () use ($base, $seed) {
    $body = signed_in($base, 'portal', $seed['doctor'])->get('portal/index.php')->body;
    assert_contains($body, 'fc-base.css');
    assert_contains($body, 'id="admin-menu"');
});

test('sign-in pages render on the new design system', function () use ($base) {
    foreach (['admin/login.php', 'portal/login.php'] as $p) assert_contains((new Client($base))->get($p)->body, 'fc-base.css');
});

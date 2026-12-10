<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Staff accounts managed by the main admin: add with any role, edit name and username, reset passwords (which signs
// the person out), remove (they can't sign in, records keep their name), and the last main admin is protected.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();

function q(string $sql, array $params = []): mixed
{
    $pdo = db_connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_NUM);
    return $rows[0][0] ?? null;
}

function signed_in(string $base, string $user, string $pass): ?Client
{
    $c = new Client($base);
    $login = $c->get('admin/login.php');
    $r = $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $user, 'password' => $pass]);
    return $r->code === 302 && $r->location !== 'login.php' ? $c : null;
}

function account_post(Client $c, array $data): string
{
    $page = $c->get('admin/account.php');
    $r = $c->post('admin/account.php', ['csrf' => $page->csrf()] + $data);
    assert_same(302, $r->code, 'account form redirects');
    return $c->get('admin/account.php')->body;
}

test('the add form offers every role the main admin may give, and each role can be created', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $page = $main->get('admin/account.php')->body;
    foreach (['reception' => 'Reception', 'lab' => 'Lab &amp; nurses', 'staff' => 'Staff', 'main' => 'Main admin'] as $k => $l) {
        assert_contains($page, '<option value="' . $k . '"');
    }
    assert_not_contains($page, '<option value="dev"'); // only the development team gives that role
    foreach (['reception', 'lab'] as $role) {
        $body = account_post($main, ['action' => 'add', 'name' => "New $role", 'username' => "new.$role", 'password' => 'longenough1', 'role' => $role]);
        assert_contains($body, 'account created');
        assert_same($role, q('SELECT role FROM admins WHERE username = ?', ["new.$role"]));
        assert_true(signed_in($base, "new.$role", 'longenough1') !== null, "$role can sign in");
    }
});

test('the main admin edits another account\'s name and username; the old username stops working', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $id = (int)q("SELECT id FROM admins WHERE username = 'new.lab'");
    $body = account_post($main, ['action' => 'edit', 'admin_id' => (string)$id, 'name' => 'Nimali Perera', 'username' => 'nimali']);
    assert_contains($body, 'Nimali Perera now signs in as');
    assert_same('nimali', q("SELECT username FROM admins WHERE id = $id"));
    assert_same('Nimali Perera', q("SELECT name FROM admins WHERE id = $id"));
    assert_true(signed_in($base, 'new.lab', 'longenough1') === null, 'old username no longer signs in');
    assert_true(signed_in($base, 'nimali', 'longenough1') !== null, 'new username signs in with the same password');
});

test('editing refuses a taken username, a bad username and an empty name', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $id = (int)q("SELECT id FROM admins WHERE username = 'nimali'");
    assert_contains(account_post($main, ['action' => 'edit', 'admin_id' => (string)$id, 'name' => 'X', 'username' => 'desk']), 'That username is taken.');
    assert_contains(account_post($main, ['action' => 'edit', 'admin_id' => (string)$id, 'name' => 'X', 'username' => 'No Spaces!']), 'Username: 3–30 small letters');
    assert_contains(account_post($main, ['action' => 'edit', 'admin_id' => (string)$id, 'name' => '  ', 'username' => 'nimali2']), 'Enter a name');
    assert_same('nimali', q("SELECT username FROM admins WHERE id = $id"), 'nothing changed');
});

test('the main admin can rename themselves and stays signed in', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $id = (int)q("SELECT id FROM admins WHERE username = 'admin'");
    $body = account_post($main, ['action' => 'edit', 'admin_id' => (string)$id, 'name' => 'Chief Admin', 'username' => 'chief']);
    assert_contains($body, 'You now sign in as');
    assert_same(200, $main->get('admin/index.php')->code, 'still signed in');
    account_post($main, ['action' => 'edit', 'admin_id' => (string)$id, 'name' => 'Main admin', 'username' => 'admin']);
});

test('resetting a password signs that person out at once; the new password works', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $desk = signed_in($base, ...$seed['staff']);
    assert_same(200, $desk->get('admin/appointments.php')->code, 'desk is signed in');
    $id = (int)q("SELECT id FROM admins WHERE username = 'desk'");
    assert_contains(account_post($main, ['action' => 'reset', 'admin_id' => (string)$id, 'password' => 'brandnew99']), 'signed out everywhere');
    $r = $desk->get('admin/appointments.php');
    assert_same(302, $r->code, 'the old session is over');
    assert_same('login.php', $r->location);
    assert_true(signed_in($base, 'desk', 'preview-only') === null, 'old password refused');
    assert_true(signed_in($base, 'desk', 'brandnew99') !== null, 'new password works');
});

test('changing your own password keeps this browser signed in and signs out your other devices', function () use ($base) {
    $phone = signed_in($base, 'desk', 'brandnew99');
    $pc = signed_in($base, 'desk', 'brandnew99');
    $page = $pc->get('admin/account.php');
    $pc->post('admin/account.php', ['csrf' => $page->csrf(), 'action' => 'password', 'current' => 'brandnew99', 'new' => 'deskpass123', 'new2' => 'deskpass123']);
    assert_contains($pc->get('admin/account.php')->body, 'Password changed.');
    assert_same(302, $phone->get('admin/appointments.php')->code, 'the other device is signed out');
});

test('removing an account: it cannot sign in, disappears from the list, its records keep the name, the username is free again', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $nimali = signed_in($base, 'nimali', 'longenough1');
    $id = (int)q("SELECT id FROM admins WHERE username = 'nimali'");
    db()->prepare("INSERT INTO invoices (invoice_no, kind, created_by, created_at) VALUES ('T-REMOVED-1', 'lab', ?, ?)")->execute([$id, date('Y-m-d H:i:s')]);
    $body = account_post($main, ['action' => 'delete', 'admin_id' => (string)$id]);
    assert_contains($body, 'account is removed');
    assert_not_contains($body, 'value="nimali"');
    assert_same(302, $nimali->get('admin/lab_orders.php')->code, 'their open session ends');
    assert_true(signed_in($base, 'nimali', 'longenough1') === null, 'cannot sign in');
    assert_same('Nimali Perera', q("SELECT ad.name FROM invoices i JOIN admins ad ON ad.id = i.created_by WHERE i.invoice_no = 'T-REMOVED-1'"), 'records keep the name');
    assert_contains(account_post($main, ['action' => 'add', 'name' => 'Another Nimali', 'username' => 'nimali', 'password' => 'longenough1', 'role' => 'lab']), 'account created');
});

test('the main admin cannot remove themselves or the last main admin; staff cannot edit accounts', function () use ($base, $seed) {
    $main = signed_in($base, ...$seed['admin']);
    $id = (int)q("SELECT id FROM admins WHERE username = 'admin'");
    assert_contains(account_post($main, ['action' => 'delete', 'admin_id' => (string)$id]), e('You can\'t remove your own account.'));
    assert_true(q("SELECT removed_at FROM admins WHERE id = $id") === null);
    $desk = signed_in($base, 'desk', 'deskpass123');
    $page = $desk->get('admin/account.php');
    $desk->post('admin/account.php', ['csrf' => $page->csrf(), 'action' => 'edit', 'admin_id' => (string)$id, 'name' => 'Hacked', 'username' => 'hacked']);
    assert_contains($desk->get('admin/account.php')->body, 'Only the main admin can manage staff accounts.');
    assert_same('admin', q("SELECT username FROM admins WHERE id = $id"));
});

test('the setup page stays closed while a main admin exists, even after accounts are removed', function () use ($base) {
    $r = (new Client($base))->get('admin/setup.php');
    assert_same(302, $r->code);
    assert_same('login.php', $r->location);
});

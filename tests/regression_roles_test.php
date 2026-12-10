<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins today's admin roles and doctor-login behaviour.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();

/**
 * One value from a query, on a new connection each time: this process's own connection can keep showing the
 * database as it was before the web server changed it, which would make these checks lie.
 */
function scalar(string $sql, array $params = []): mixed
{
    $pdo = db_connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_NUM);
    return $rows[0][0] ?? null;
}

function login_row(int $id): array
{
    return [scalar('SELECT username FROM doctors WHERE id = ?', [$id]), scalar('SELECT password_hash FROM doctors WHERE id = ?', [$id]), scalar('SELECT login_enabled FROM doctors WHERE id = ?', [$id])];
}

function admin_client(string $base, array $cred): Client
{
    $c = new Client($base);
    $login = $c->get('admin/login.php');
    $r = $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $cred[0], 'password' => $cred[1]]);
    assert_same(302, $r->code, 'sign in as ' . $cred[0]);
    return $c;
}

/** Follow a redirect and return the page it leads to */
function follow(Client $c, Response $r, string $dir): Response
{
    assert_same(302, $r->code, 'expected a redirect');
    return $c->get($dir . $r->location);
}

test('staff are sent away from main-admin-only pages with a message', function () use ($base, $seed) {
    $pages = ['settings.php', 'sms.php', 'doctor_accounts.php', 'translations.php'];
    $staff = admin_client($base, $seed['staff']);
    foreach ($pages as $page) {
        $r = $staff->get("admin/$page");
        assert_same(302, $r->code, $page);
        assert_same('index.php', $r->location, $page);
        assert_contains($staff->get('admin/index.php')->body, 'Only the main admin can open that page.');
    }
    $main = admin_client($base, $seed['admin']);
    foreach ($pages as $page) assert_same(200, $main->get("admin/$page")->code, "main admin opens $page");
});

test('staff cannot add accounts, change a doctor login or delete a doctor', function () use ($base, $seed) {
    $staff = admin_client($base, $seed['staff']);
    $demo = $seed['demo_doctor_id'];

    $page = $staff->get('admin/account.php');
    $r = $staff->post('admin/account.php', ['csrf' => $page->csrf(), 'action' => 'add', 'username' => 'sneaky', 'name' => 'Sneaky', 'password' => 'longenough1', 'role' => 'main']);
    assert_contains(follow($staff, $r, 'admin/')->body, 'Only the main admin can manage staff accounts.');
    assert_same(0, (int)scalar('SELECT COUNT(*) FROM admins WHERE username = ?', ['sneaky']), 'no account was added');

    $before = login_row($demo);
    $page = $staff->get("admin/doctor_edit.php?id=$demo");
    $r = $staff->post('admin/doctor_edit.php', ['csrf' => $page->csrf(), 'id' => (string)$demo, 'action' => 'login', 'username' => 'hijacked', 'password' => 'longenough1', 'login_enabled' => '1']);
    assert_contains(follow($staff, $r, 'admin/')->body, e('Only the main admin can change doctors\' logins.'));
    assert_same($before, login_row($demo), 'login unchanged');

    db()->exec("INSERT INTO doctors (name, active, created_at) VALUES ('Dr. Delete Me', 1, '2026-01-01 00:00:00')");
    $victim = (int)db()->lastInsertId();
    $page = $staff->get('admin/doctors.php');
    $r = $staff->post('admin/doctors.php', ['csrf' => $page->csrf(), 'action' => 'delete', 'id' => (string)$victim]);
    assert_contains(follow($staff, $r, 'admin/')->body, 'Only the main admin can delete doctors.');
    assert_same(1, (int)scalar("SELECT COUNT(*) FROM doctors WHERE id = $victim"), 'doctor still exists');

    // control: the main admin can delete that same doctor
    $main = admin_client($base, $seed['admin']);
    $page = $main->get('admin/doctors.php');
    $main->post('admin/doctors.php', ['csrf' => $page->csrf(), 'action' => 'delete', 'id' => (string)$victim]);
    assert_same(0, (int)scalar("SELECT COUNT(*) FROM doctors WHERE id = $victim"), 'main admin deleted the doctor');
});

test('the last main admin cannot be demoted', function () use ($base, $seed) {
    $main = admin_client($base, $seed['admin']);
    $id = (int)scalar("SELECT id FROM admins WHERE username = 'admin'");
    assert_same(1, (int)scalar("SELECT COUNT(*) FROM admins WHERE role = 'main'"), 'only one main admin');
    $page = $main->get('admin/account.php');
    $r = $main->post('admin/account.php', ['csrf' => $page->csrf(), 'action' => 'role', 'admin_id' => (string)$id, 'role' => 'staff']);
    assert_contains(follow($main, $r, 'admin/')->body, 'There must always be at least one main admin.');
    assert_same('main', scalar("SELECT role FROM admins WHERE id = $id"));
});

test('"Create logins for all doctors" makes one slip per doctor without a login and stores no plain password', function () use ($base, $seed) {
    $waiting = (int)scalar("SELECT COUNT(*) FROM doctors WHERE active = 1 AND (login_enabled = 0 OR password_hash IS NULL OR password_hash = '')");
    assert_true($waiting >= 5, 'the hospital doctors have no logins yet');
    $main = admin_client($base, $seed['admin']);
    $page = $main->get('admin/doctor_accounts.php');
    assert_contains($page->body, "Create logins for all $waiting doctors without one");
    $r = $main->post('admin/doctor_accounts.php', ['csrf' => $page->csrf(), 'action' => 'issue_all']);
    assert_same(200, $r->code);

    assert_same($waiting, preg_match_all('/<article class="slip">/', $r->body), 'one slip per doctor without a login');
    assert_same($waiting, preg_match_all('/Temporary password<\/dt><dd class="slip__code">([^<]+)</', $r->body, $m));
    $passwords = $m[1];
    assert_same($waiting, count(array_unique($passwords)), 'every slip has its own password');
    assert_not_contains($r->body, 'Demo doctor');

    // Passwords are shown once: not on the next visit, and not in the database file
    assert_not_contains($main->get('admin/doctor_accounts.php')->body, $passwords[0]);
    $bytes = '';
    if (db_is_pgsql()) { // every row of every table, as text
        $pdo = db_connect([PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        foreach ($pdo->query('SELECT tablename FROM pg_tables WHERE schemaname = current_schema()')->fetchAll(PDO::FETCH_COLUMN) as $t) {
            $bytes .= json_encode($pdo->query("SELECT * FROM $t")->fetchAll(), JSON_UNESCAPED_UNICODE);
        }
    } else {
        foreach (['', '-wal'] as $suffix) {
            if (is_file(DB_SQLITE_PATH . $suffix)) $bytes .= file_get_contents(DB_SQLITE_PATH . $suffix);
        }
    }
    assert_true(strlen($bytes) > 10000, 'read the database file');
    foreach ($passwords as $pw) assert_true(!str_contains($bytes, $pw), 'a temporary password is stored in the database file');

    assert_same(0, (int)scalar("SELECT COUNT(*) FROM doctors WHERE active = 1 AND (login_enabled = 0 OR password_hash IS NULL OR password_hash = '')"), 'every active doctor can now sign in');
    assert_same($waiting, (int)scalar('SELECT COUNT(*) FROM doctors WHERE must_change_password = 1'));

    // Nothing left to create
    $again = $main->post('admin/doctor_accounts.php', ['csrf' => $page->csrf(), 'action' => 'issue_all']);
    assert_contains($again->body, 'No logins were created.');

        preg_match_all('/Username<\/dt><dd class="slip__code">([^<]+)</', $r->body, $u);
    $GLOBALS['slip'] = [$u[1][0], $passwords[0]];
});

test('a doctor with a temporary password must change it before using the portal', function () use ($base) {
    [$username, $temp] = $GLOBALS['slip'];
    $c = new Client($base);
    $login = $c->get('portal/login.php');
    $r = $c->post('portal/login.php', ['csrf' => $login->csrf(), 'username' => $username, 'password' => $temp]);
    assert_same(302, $r->code);
    assert_same('index.php', $r->location);

    foreach (['index.php', 'timetable.php', 'profile.php'] as $page) {
        $r = $c->get("portal/$page");
        assert_same(302, $r->code, $page);
        assert_same('password.php', $r->location, $page);
    }
    $form = $c->get('portal/password.php');
    assert_same(200, $form->code);
    assert_contains($form->body, 'Temporary password');

    // a wrong confirmation changes nothing
    $c->post('portal/password.php', ['csrf' => $form->csrf(), 'current' => $temp, 'new' => 'my-new-password', 'new2' => 'different-one']);
    assert_same('password.php', $c->get('portal/index.php')->location, 'still locked');

    $r = $c->post('portal/password.php', ['csrf' => $form->csrf(), 'current' => $temp, 'new' => 'my-new-password', 'new2' => 'my-new-password']);
    assert_same(302, $r->code);
    assert_same('index.php', $r->location);
    foreach (['index.php', 'timetable.php', 'profile.php'] as $page) assert_same(200, $c->get("portal/$page")->code, "$page opens after changing the password");

assert_same(0, (int)scalar('SELECT must_change_password FROM doctors WHERE username = ?', [$username]));
});

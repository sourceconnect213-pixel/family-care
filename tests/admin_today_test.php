<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Admin dashboard "Today" check-in (Phase 2, Task 2): one-tap status buttons per patient, cancelled rows are untouchable from here.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();

function today_client(string $base, array $cred): Client
{
    $c = new Client($base);
    $login = $c->get('admin/login.php');
    assert_same(302, $c->post('admin/login.php', ['csrf' => $login->csrf(), 'username' => $cred[0], 'password' => $cred[1]])->code, 'sign in');
    return $c;
}

// Three known patients in the demo doctor's session today: booked, booked and cancelled
$pdo = db();
$sid = (int)$pdo->query('SELECT id FROM schedules WHERE doctor_id = ' . (int)$seed['demo_doctor_id'] . ' AND weekday = ' . weekday_of(date('Y-m-d')))->fetchColumn();
$ins = $pdo->prepare("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, source, created_at) VALUES (?,?,?,?,?,?,?,?, 'admin', ?)");
$ids = [];
foreach ([['TDYAAA', 901, 'Checkin Alpha', 'booked'], ['TDYBBB', 902, 'Checkin Beta', 'booked'], ['TDYCCC', 903, 'Checkin Gamma', 'cancelled']] as [$ref, $n, $name, $st]) {
    $ins->execute([$ref, $seed['demo_doctor_id'], $sid, date('Y-m-d'), $n, $name, '0771110' . $n, $st, date('Y-m-d H:i:s')]);
    $ids[$ref] = (int)$pdo->lastInsertId();
}
$status = fn(string $ref) => $pdo->query("SELECT status FROM appointments WHERE ref = '$ref'")->fetchColumn();
$page = "admin/index.php?schedule=$sid";

test('Today lists the session patients with three status buttons each, none for cancelled', function () use ($base, $seed, $page) {
    $body = today_client($base, $seed['admin'])->get($page)->body;
    foreach (['Checkin Alpha', 'Checkin Beta', 'Checkin Gamma', 'href="tel:07711109', 'New website'] as $s) assert_contains($body, $s);
    $n = substr_count($body, 'name="status" value="arrived"'); // sample bookings may share the session
    assert_true($n >= 2, 'arrived buttons');
    assert_same($n, substr_count($body, 'name="status" value="completed"'), 'completed buttons');
    assert_same($n, substr_count($body, 'name="status" value="no_show"'), 'no-show buttons');
    assert_contains($body, 'Arrived: Checkin Alpha');
    assert_not_contains($body, 'Arrived: Checkin Gamma');
    assert_contains($body, 'aria-current="true"');
    assert_contains($body, 'aria-pressed="false"');
});

test('pressing Arrived changes the row and returns to the same session', function () use ($base, $seed, $page, $sid, $ids, $status) {
    $c = today_client($base, $seed['admin']);
    $r = $c->post('admin/appointments.php', ['csrf' => $c->get($page)->csrf(), 'action' => 'status', 'id' => $ids['TDYAAA'], 'status' => 'arrived', 'back' => "index.php?schedule=$sid"]);
    assert_same(302, $r->code);
    assert_same("index.php?schedule=$sid", $r->location);
    assert_same('arrived', $status('TDYAAA'));
    assert_contains($c->get($page)->body, 'badge--arrived');
});

test('a forged check-in for a cancelled booking from the dashboard leaves it cancelled', function () use ($base, $seed, $page, $sid, $ids, $status) {
    $c = today_client($base, $seed['admin']);
    $r = $c->post('admin/appointments.php', ['csrf' => $c->get($page)->csrf(), 'action' => 'status', 'id' => $ids['TDYCCC'], 'status' => 'arrived', 'back' => "index.php?schedule=$sid"]);
    assert_same("index.php?schedule=$sid", $r->location);
    assert_same('cancelled', $status('TDYCCC'));
    assert_contains($c->get($page)->body, 'That booking is cancelled, so its status was not changed.');
});

test('the full list can still reopen a cancelled booking, and other back targets are refused', function () use ($base, $seed, $page, $sid, $ids, $status) {
    $c = today_client($base, $seed['admin']);
    $csrf = $c->get($page)->csrf();
    $r = $c->post('admin/appointments.php', ['csrf' => $csrf, 'action' => 'status', 'id' => $ids['TDYCCC'], 'status' => 'booked', 'back' => 'appointments.php']);
    assert_same('booked', $status('TDYCCC'));
    foreach (['index.php?schedule=1&x=<', '../index.php', 'index.php/../x', 'https://evil.test/'] as $bad) {
        assert_same('appointments.php', $c->post('admin/appointments.php', ['csrf' => $csrf, 'action' => 'status', 'id' => $ids['TDYBBB'], 'status' => 'booked', 'back' => $bad])->location, $bad);
    }
});

test('check-in forms and the session switch keep the desk at the check-in panel', function () use ($base, $seed, $page, $sid) {
    $body = today_client($base, $seed['admin'])->get($page)->body;
    assert_contains($body, 'action="appointments.php#checkin"');
    assert_contains($body, 'href="index.php?schedule=' . $sid . '#checkin"');
});

test('an unknown schedule id falls back to the default selection; staff can check in', function () use ($base, $seed, $sid, $ids, $status) {
    $c = today_client($base, $seed['staff']);
    $body = $c->get('admin/index.php?schedule=999999')->body;
    assert_contains($body, 'id="checkin"');
    $r = $c->post('admin/appointments.php', ['csrf' => $c->get("admin/index.php?schedule=$sid")->csrf(), 'action' => 'status', 'id' => $ids['TDYBBB'], 'status' => 'completed', 'back' => "index.php?schedule=$sid"]);
    assert_same("index.php?schedule=$sid", $r->location);
    assert_same('completed', $status('TDYBBB'));
});

test('the default session is the one running now, not the earliest', function () use ($seed, $pdo, $ins) {
    $day = '2026-11-30'; // a fixed Monday: the roster differs by weekday, so the day is pinned as well as the time
    $sid = (int)$pdo->query('SELECT id FROM schedules WHERE doctor_id = ' . (int)$seed['demo_doctor_id'] . ' AND weekday = ' . weekday_of($day))->fetchColumn();
    $ins->execute(['TDYDDD', $seed['demo_doctor_id'], $sid, $day, 904, 'Pinned Delta', '0771110904', 'booked', $day . ' 06:00:00']);
    foreach (['17:30' => true, '07:00' => false] as $t => $demo) {
        putenv('FC_NOW=' . strtotime("$day $t"));
        $url = start_server();
        putenv('FC_NOW');
        $body = today_client($url, $seed['admin'])->get('admin/index.php')->body;
        assert_same($demo, str_contains($body, 'Arrived: Pinned Delta'), "default session at $t");
    }
});

test('new-message indicators do not rely on red', function () {
    $css = file_get_contents(dirname(__DIR__) . '/assets/css/admin.css');
    foreach (['.alert--new', '.tile--alert', '.badge--new', '.has-new::after'] as $sel) {
        preg_match('/' . preg_quote($sel, '/') . '[^{]*\{([^}]*)\}/', $css, $m);
        assert_true(isset($m[1]) && !str_contains($m[1], '--red'), "$sel is not red");
    }
});

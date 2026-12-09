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
    // all dates (?q=): today's list is empty on days with no sample bookings
    $body = signed_in($base, 'admin', $seed['admin'])->get('admin/appointments.php?q=')->body;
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

// Doctor portal "My patients today": one button per status, big queue number, own patients only
$pdo = db();
$sid = (int)$pdo->query('SELECT id FROM schedules WHERE doctor_id = ' . (int)$seed['demo_doctor_id'] . ' AND weekday = ' . weekday_of(date('Y-m-d')))->fetchColumn();
$ins = $pdo->prepare("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, source, created_at) VALUES (?,?,?,?,?,?,?,?, 'admin', ?)");
foreach ([['PRTAAA', 951, 'Portal Alpha', 'booked'], ['PRTCCC', 953, 'Portal Gamma', 'cancelled']] as [$ref, $n, $name, $st]) {
    $ins->execute([$ref, $seed['demo_doctor_id'], $sid, date('Y-m-d'), $n, $name, '0772220' . $n, $st, date('Y-m-d H:i:s')]);
}
$apptId = fn(string $ref) => (int)$pdo->query("SELECT id FROM appointments WHERE ref = '$ref'")->fetchColumn();
$apptStatus = fn(int $id) => $pdo->query("SELECT status FROM appointments WHERE id = $id")->fetchColumn();
$todayUrl = 'portal/index.php?date=' . date('Y-m-d');

test('portal today list has one button per status for each live row and a big queue number', function () use ($base, $seed, $todayUrl) {
    $body = signed_in($base, 'portal', $seed['doctor'])->get($todayUrl)->body;
    assert_contains($body, 'Portal Alpha');
    assert_contains($body, 'Mark Portal Alpha as arrived');
    assert_not_contains($body, 'Mark Portal Gamma');
    assert_contains($body, 'queue-no');
    $n = substr_count($body, 'name="status" value="booked"');
    assert_true($n >= 1, 'booked buttons');
    foreach (['arrived', 'completed', 'no_show'] as $k) assert_same($n, substr_count($body, 'name="status" value="' . $k . '"'), "$k buttons");
    assert_contains($body, 'aria-pressed="true"');
    assert_not_contains($body, '<select');
});

test('portal Arrived button updates the row', function () use ($base, $seed, $todayUrl, $apptId, $apptStatus) {
    $c = signed_in($base, 'portal', $seed['doctor']);
    $id = $apptId('PRTAAA');
    $r = $c->post('portal/index.php', ['csrf' => $c->get($todayUrl)->csrf(), 'id' => $id, 'date' => date('Y-m-d'), 'status' => 'arrived']);
    assert_same(302, $r->code);
    assert_same('arrived', $apptStatus($id));
});

test('portal cannot change another doctor\'s or a cancelled appointment', function () use ($base, $seed, $todayUrl, $apptId, $apptStatus, $pdo) {
    $c = signed_in($base, 'portal', $seed['doctor']);
    $row = $pdo->query('SELECT id AS schedule_id, doctor_id FROM schedules WHERE doctor_id <> ' . (int)$seed['demo_doctor_id'] . ' LIMIT 1')->fetch();
    assert_true((bool)$row, 'another doctor has a session');
    $pdo->prepare("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, source, created_at) VALUES ('PRTOTH', ?, ?, ?, 1, 'Other Doctor Patient', '0773330001', 'booked', 'admin', ?)")
        ->execute([$row['doctor_id'], $row['schedule_id'], date('Y-m-d'), date('Y-m-d H:i:s')]);
    $other = $apptId('PRTOTH');
    $csrf = $c->get($todayUrl)->csrf();
    $c->post('portal/index.php', ['csrf' => $csrf, 'id' => $other, 'date' => date('Y-m-d'), 'status' => 'completed']);
    assert_same('booked', $apptStatus($other));
    $cx = $apptId('PRTCCC');
    $c->post('portal/index.php', ['csrf' => $csrf, 'id' => $cx, 'date' => date('Y-m-d'), 'status' => 'arrived']);
    assert_same('cancelled', $apptStatus($cx));
});

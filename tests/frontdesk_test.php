<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Front desk: roles, patients, channelling and lab invoices, loyalty discount, payments, the lab report payment gate, day totals.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$base = start_server();

foreach (['reception' => 'reception', 'nurse' => 'lab', 'devteam' => 'dev'] as $user => $role) {
    db()->prepare('INSERT INTO admins (username, name, password_hash, created_at, role) VALUES (?,?,?,?,?)')
        ->execute([$user, ucfirst($user), password_hash('preview-only', PASSWORD_DEFAULT), date('Y-m-d H:i:s'), $role]);
}

/** A fresh-connection read: the web server writes the same SQLite file */
function one(string $sql, array $params = []): mixed
{
    $pdo = db_connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_NUM)[0][0] ?? null;
}

function signed_in(string $base, string $user): Client
{
    $c = new Client($base);
    $r = $c->post('admin/login.php', ['csrf' => $c->get('admin/login.php')->csrf(), 'username' => $user, 'password' => 'preview-only']);
    assert_same(302, $r->code, "sign in as $user");
    return $c;
}

/* ---------- roles ---------- */

test('the lab login opens only the lab pages; everything else sends it to lab orders', function () use ($base) {
    $lab = signed_in($base, 'nurse');
    foreach (['lab_orders.php', 'lab_reports.php', 'lab_tests.php', 'account.php'] as $p) assert_same(200, $lab->get("admin/$p")->code, $p);
    foreach (['index.php', 'reception.php', 'appointments.php', 'doctors.php', 'settings.php', 'day.php'] as $p) {
        $r = $lab->get("admin/$p");
        assert_same(302, $r->code, $p);
        assert_same('lab_orders.php', $r->location, $p);
    }
});

test('the reception login opens the front desk pages but not settings, doctors or lab tests', function () use ($base) {
    $desk = signed_in($base, 'reception');
    foreach (['reception.php', 'day.php', 'appointments.php', 'lab_orders.php'] as $p) assert_same(200, $desk->get("admin/$p")->code, $p);
    foreach (['settings.php', 'doctors.php', 'lab_tests.php', 'lab_reports.php'] as $p) assert_same(302, $desk->get("admin/$p")->code, $p);
});

test('the development team login has full access, like the main admin', function () use ($base) {
    $dev = signed_in($base, 'devteam');
    foreach (['index.php', 'settings.php', 'doctor_accounts.php', 'reception.php', 'lab_tests.php', 'day.php'] as $p) assert_same(200, $dev->get("admin/$p")->code, $p);
    assert_true(admin_can('settings.php', 'dev') && admin_can('reception.php', 'main'));
    assert_true(!admin_can('settings.php', 'lab') && !admin_can('reception.php', 'lab'));
});

/* ---------- patients and invoices ---------- */

test('a patient is found or created by phone, once, with a CH number', function () {
    $a = find_or_create_patient(['name' => 'Nimal Perera', 'phone' => '0771112223', 'age' => 40]);
    $b = find_or_create_patient(['name' => 'Nimal P', 'phone' => '077 111 2223']);
    assert_same((int)$a['id'], (int)$b['id']);
    assert_true((bool)preg_match('/^CH\d{6}$/', $a['patient_no']), $a['patient_no']);
    assert_same((int)$a['id'], (int)patient_by_phone('0771112223')['id']);
});

test('the loyalty tick takes 10% off and updates the total; payments set part paid, then paid', function () {
    $p = find_or_create_patient(['name' => 'Loyal Patient', 'phone' => '0712223334']);
    $id = create_invoice('channel', (int)$p['id'], [['description' => 'Doctor fee', 'price' => 2000], ['description' => 'Hospital charge', 'price' => 500]]);
    $inv = get_invoice($id);
    assert_same(2500.0, (float)$inv['total']);
    assert_same('unpaid', $inv['status']);
    assert_true((bool)preg_match('/^C-\d{6}-\d{3}$/', $inv['invoice_no']), $inv['invoice_no']);
    set_invoice_loyalty($id, true);
    $inv = get_invoice($id);
    assert_same(250.0, (float)$inv['discount']);
    assert_same(2250.0, (float)$inv['total']);
    assert_same('That is more than the amount due (Rs. 2,250).', add_payment($id, 3000, 'cash', null));
    assert_same(null, add_payment($id, 1000, 'cash', null));
    assert_same('part', get_invoice($id)['status']);
    assert_same(1250.0, patient_due((int)$p['id']));
    assert_same(null, add_payment($id, 1250, 'online', null));
    assert_same('paid', get_invoice($id)['status']);
    assert_same(0.0, patient_due((int)$p['id']));
    set_invoice_loyalty($id, false); // untick after paying: Rs. 250 is due again
    assert_same('part', get_invoice($id)['status']);
});

test('taking a payment back reopens the amount due', function () {
    $p = find_or_create_patient(['name' => 'Refund Patient', 'phone' => '0713334445']);
    $id = create_invoice('channel', (int)$p['id'], [['description' => 'Fee', 'price' => 1000]]);
    add_payment($id, 1000, 'cash', null);
    $pid = (int)invoice_payments($id)[0]['id'];
    assert_same($id, delete_payment($pid));
    assert_same('unpaid', get_invoice($id)['status']);
});

test('an online booking registers the patient and makes a Rs. 5,000 channelling invoice in the same transaction', function () use ($seed) {
    $demo = (int)$seed["demo_doctor_id"];
    $s = null;
    for ($i = 9; $i < 16 && !$s; $i++) { // a day well ahead, clear of the other tests' bookings
        $date = date('Y-m-d', strtotime("today +$i days"));
        $st = db()->prepare('SELECT * FROM schedules WHERE doctor_id = ? AND weekday = ? AND active = 1');
        $st->execute([$demo, (int)date('w', strtotime($date))]);
        $s = $st->fetch() ?: null;
    }
    assert_true((bool)$s, 'a schedule');
    $_SERVER["REMOTE_ADDR"] = "203.0.113.77"; // a fresh address: the per-device booking limit counts the sample bookings
    $res = book_appointment((int)$s['id'], $date, ['name' => 'Online Patient', 'phone' => '0754445556', 'age' => 33, 'gender' => '', 'nic' => '', 'notes' => 'Chest pain'], 'online');
    assert_true($res['ok'], $res['error'] ?? '');
    $appt = $res['appointment'];
    $inv = appointment_invoice((int)$appt['id']);
    assert_true((bool)$inv, 'invoice made');
    assert_same(5000.0, (float)$inv['total']);
    assert_contains((string)invoice_items((int)$inv['id'])[0]['description'], 'consultation and medicine');
    $p = patient_by_phone('0754445556');
    assert_same((int)$p['id'], (int)db()->query('SELECT patient_id FROM appointments WHERE id = ' . (int)$appt['id'])->fetchColumn());
});

test('a lab invoice holds the ticked tests; its report stays locked until the bill is fully paid', function () use ($base) {
    $p = find_or_create_patient(['name' => 'Lab Gate', 'phone' => '0765556667']);
    $tid = (int)db()->query("SELECT id FROM lab_tests WHERE active = 1 ORDER BY id LIMIT 1")->fetchColumn()
        ?: (db()->exec("INSERT INTO lab_tests (name, price, active, sort_order) VALUES ('Full blood count', 800, 1, 0)") ? (int)db()->lastInsertId() : 0);
    assert_same('Tick at least one lab test.', create_lab_invoice((int)$p['id'], [], null, null));
    $inv = create_lab_invoice((int)$p['id'], [$tid, $tid], null, null);
    assert_true(is_int($inv), (string)$inv);
    assert_same(1, count(invoice_items($inv)));
    assert_true(str_starts_with(get_invoice($inv)['invoice_no'], 'L-'));
    $report = ['invoice_id' => $inv];
    assert_true(!lab_report_unlocked($report), 'unpaid: locked');
    add_payment($inv, (float)get_invoice($inv)['total'] / 2, 'cash', null);
    assert_true(!lab_report_unlocked($report), 'part paid: locked');
    add_payment($inv, (float)get_invoice($inv)['total'] - (float)get_invoice($inv)['paid'], 'online', null);
    assert_true(lab_report_unlocked($report), 'paid: open');
    assert_true(lab_report_unlocked(['invoice_id' => null]), 'old reports without an invoice stay open');
});

test('day totals count patients and split cash and online', function () {
    $s = day_summary(date('Y-m-d'));
    foreach (['patients', 'collected', 'billed'] as $k) assert_true(array_key_exists($k, $s), $k);
    assert_true((float)$s['collected'] > 0, 'payments today');
});

/* ---------- pages ---------- */

test('reception finds a registered patient by phone and shows their due amount and invoices', function () use ($base) {
    $desk = signed_in($base, 'reception');
    $r = $desk->get('admin/reception.php?q=' . urlencode('0712223334'));
    assert_same(200, $r->code);
    assert_contains($r->body, 'Loyal Patient');
    $pid = (int)one("SELECT id FROM patients WHERE phone = '0712223334'");
    $page = $desk->get("admin/patient.php?id=$pid");
    assert_same(200, $page->code);
    assert_contains($page->body, 'C-');
});

test('the invoice page ticks loyalty and takes a payment; the A5 print shows the invoice number and print time', function () use ($base) {
    $p = find_or_create_patient(['name' => 'Desk Pay', 'phone' => '0726667778']);
    $id = create_invoice('channel', (int)$p['id'], [['description' => 'Fee', 'price' => 3000]]);
    $desk = signed_in($base, 'reception');
    $page = $desk->get("admin/invoice.php?id=$id");
    assert_same(200, $page->code);
    $desk->post('admin/invoice.php', ['csrf' => $page->csrf(), 'id' => $id, 'action' => 'loyalty', 'loyalty' => '1']);
    assert_same(2700.0, (float)one('SELECT total FROM invoices WHERE id = ?', [$id]));
    $desk->post('admin/invoice.php', ['csrf' => $desk->get("admin/invoice.php?id=$id")->csrf(), 'id' => $id, 'action' => 'pay', 'amount' => '2700', 'method' => 'cash']);
    assert_same('paid', one('SELECT status FROM invoices WHERE id = ?', [$id]));
    $print = $desk->get("admin/invoice.php?id=$id&print=1");
    assert_contains($print->body, (string)one('SELECT invoice_no FROM invoices WHERE id = ?', [$id]));
    assert_contains($print->body, 'A5');
    assert_true(one('SELECT printed_at FROM invoices WHERE id = ?', [$id]) !== null, 'print time saved');
});

test('the lab login cannot open invoices or patients', function () use ($base) {
    $lab = signed_in($base, 'nurse');
    assert_same(302, $lab->get('admin/invoice.php?id=1')->code);
    assert_same(302, $lab->get('admin/patient.php?id=1')->code);
});

/* ---------- walk-in: details, doctor and payment in one step ---------- */

/** The first open channelling session from today on: [schedule id, date] */
function open_session(): array
{
    for ($i = 0; $i < 14; $i++) {
        $d = date('Y-m-d', strtotime("+$i day"));
        foreach (sessions_on($d) as $r) if (!in_array($r['state'], ['leave', 'walkin', 'full'], true) && ($i > 0 || strtotime("$d {$r['schedule']['end_time']}") > time())) return [(int)$r['schedule']['id'], $d];
    }
    throw new RuntimeException('no open session in the sample data');
}

test('an unregistered patient is booked in one step, registered with it, and paid in full or left unpaid', function () use ($base) {
    $desk = signed_in($base, 'reception');
    [$sch, $date] = open_session();
    $page = $desk->get('admin/reception.php?q=0764440001&date=' . $date);
    assert_contains($page->body, 'they are registered with the booking');
    assert_contains($page->body, 'name="payment" value="cash"');
    foreach (['0764440001' => 'cash', '0764440002' => 'online', '0764440003' => ''] as $phone => $pay) {
        $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
            'patient_name' => "Walk in $phone", 'phone' => $phone, 'age' => '40', 'gender' => 'female', 'payment' => $pay]);
        assert_same(302, $r->code);
        assert_true((bool)preg_match('/^invoice\.php\?id=(\d+)$/', (string)$r->location, $m), 'the booking opens its invoice: ' . $r->location);
        $inv = get_invoice((int)$m[1]);
        assert_same("Walk in $phone", (string)one('SELECT name FROM patients WHERE phone = ?', [$phone]), 'registered with the booking');
        assert_same((int)one('SELECT id FROM patients WHERE phone = ?', [$phone]), (int)$inv['patient_id']);
        if ($pay === '') {
            assert_same('unpaid', $inv['status']);
            assert_same(0, (int)one('SELECT COUNT(*) FROM payments WHERE invoice_id = ?', [$inv['id']]));
        } else {
            assert_same('paid', $inv['status']);
            assert_same([$pay, (float)$inv['total']], [(string)one('SELECT method FROM payments WHERE invoice_id = ?', [$inv['id']]), (float)one('SELECT amount FROM payments WHERE invoice_id = ?', [$inv['id']])]);
        }
        $body = $desk->get('admin/' . $r->location)->body;
        assert_contains($body, 'Print the invoice and the doctor slip here.');
        assert_contains($body, 'slip.php?appointment=' . (int)$inv['appointment_id'] . '&amp;print=1');
    }
});

test('a loyalty customer is booked with the discount ticked, then paid; a discount after full payment is refused', function () use ($base) {
    $desk = signed_in($base, 'reception');
    [$sch, $date] = open_session();
    $pt = find_or_create_patient(['name' => 'Loyal Walk In', 'phone' => '0764440009', 'age' => '50', 'gender' => 'male', 'nic' => '']);
    db()->prepare('UPDATE patients SET loyalty = 1 WHERE id = ?')->execute([$pt['id']]);
    $page = $desk->get('admin/reception.php?q=0764440009&date=' . $date);
    assert_contains($page->body, '<input type="checkbox" name="loyalty" value="1" checked>');
    $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
        'patient_name' => 'Loyal Walk In', 'phone' => '0764440009', 'loyalty' => '1', 'payment' => 'online']);
    preg_match('/id=(\d+)/', (string)$r->location, $m);
    $inv = get_invoice((int)$m[1]);
    assert_same([10, 'paid'], [(int)$inv['discount_pct'], $inv['status']]);
    assert_same(round((float)$inv['subtotal'] * 0.9, 2), (float)$inv['paid'], 'paid the discounted total');
    // a cash walk-in without the discount, fully paid: ticking loyalty afterwards would overpay it
    $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
        'patient_name' => 'Loyal Walk In', 'phone' => '0764440009', 'payment' => 'cash']);
    preg_match('/id=(\d+)/', (string)$r->location, $m);
    $id = (int)$m[1];
    $r = $desk->post('admin/invoice.php', ['csrf' => $page->csrf(), 'id' => $id, 'action' => 'loyalty', 'loyalty' => '1']);
    assert_contains($desk->get('admin/' . $r->location)->body, 'Take the payment back first');
    assert_same([0, 'paid'], [(int)get_invoice($id)['discount_pct'], get_invoice($id)['status']]);
});

test('New patient tab: no search, a patient is registered and booked in an extra session when the doctor has none', function () use ($base) {
    $desk = signed_in($base, 'reception');
    $date = date('Y-m-d', strtotime('+20 days'));
    $doc = (int)one("SELECT id FROM doctors WHERE active = 1 AND booking_mode = 'channel' ORDER BY id LIMIT 1");
    $opd = (int)one("SELECT id FROM doctors WHERE active = 1 AND booking_mode = 'walkin' ORDER BY id LIMIT 1");
    $page = $desk->get('admin/walkin.php?date=' . $date);
    assert_same(200, $page->code);
    assert_contains($page->body, 'href="reception.php">Find a patient</a>');
    assert_contains($page->body, 'aria-current="page">New patient</a>');
    assert_contains($page->body, 'value="new:' . $doc . '"');
    assert_contains($page->body, 'name="extra_time"');
    assert_contains($desk->get('admin/reception.php')->body, 'href="walkin.php">New patient</a>');

    $book = fn(string $phone, int $doctor, string $pay) => $desk->post('admin/walkin.php', ['csrf' => $page->csrf(), 'action' => 'book',
        'schedule' => 'new:' . $doctor, 'extra_time' => '18:30', 'date' => $date, 'patient_name' => "Extra $phone", 'phone' => $phone,
        'age' => '33', 'gender' => 'male', 'payment' => $pay]);
    $r = $book('0765550001', $doc, 'cash');
    assert_same(302, $r->code);
    assert_true((bool)preg_match('/^invoice\.php\?id=(\d+)$/', (string)$r->location, $m), 'opens the invoice: ' . $r->location);
    $inv = get_invoice((int)$m[1]);
    assert_same('paid', $inv['status']);
    $appt = db()->query('SELECT * FROM appointments WHERE id = ' . (int)$inv['appointment_id'])->fetch();
    $sch = get_schedule((int)$appt['schedule_id']);
    assert_same([$date, '18:30', 1, $doc], [$sch['on_date'], $sch['start_time'], (int)$appt['number'], (int)$appt['doctor_id']]);
    assert_same('Extra 0765550001', (string)one('SELECT name FROM patients WHERE phone = ?', ['0765550001']), 'registered with the booking');
    $body = $desk->get('admin/' . $r->location)->body;
    assert_contains($body, 'Print the invoice and the doctor slip here.');
    assert_contains($desk->get('admin/slip.php?appointment=' . (int)$appt['id'] . '&print=1')->body, 'Extra 0765550001');

    // the same doctor and time again: the same extra session, token 2, unpaid
    $r = $book('0765550002', $doc, '');
    preg_match('/id=(\d+)/', (string)$r->location, $m);
    $appt2 = db()->query('SELECT a.* FROM appointments a JOIN invoices i ON i.appointment_id = a.id WHERE i.id = ' . (int)$m[1])->fetch();
    assert_same([(int)$sch['id'], 2, 'unpaid'], [(int)$appt2['schedule_id'], (int)$appt2['number'], get_invoice((int)$m[1])['status']]);

    // an OPD (walk-in) doctor can be booked this way too
    $r = $book('0765550003', $opd, 'online');
    assert_true((bool)preg_match('/^invoice\.php\?id=\d+$/', (string)$r->location), 'OPD doctor booked: ' . $r->location);

    // admin pages list the extra session for that day; the weekly timetable, doctor pages and online booking do not
    $ids = fn(array $rows) => array_map(fn($x) => (int)$x['schedule']['id'], $rows);
    assert_true(in_array((int)$sch['id'], $ids(sessions_on($date, true)), true));
    assert_true(!in_array((int)$sch['id'], $ids(sessions_on($date)), true));
    assert_true(!in_array((int)$sch['id'], array_map(fn($x) => (int)$x['id'], doctor_schedules($doc, false)), true));
    assert_true(!str_contains((string)(new Client($base))->get('timetable.php')->body, '6.30 pm'), 'not on the public timetable');
    $online = book_appointment((int)$sch['id'], $date, ['name' => 'Web', 'phone' => '0765550009', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => ''], 'online');
    assert_true(!$online['ok'], 'online booking can not use an extra session');
    assert_contains($desk->get('admin/walkin.php?date=' . $date)->body, 'extra session)</option>');
    $other = date('Y-m-d', strtotime("$date +7 days"));
    assert_same('invalid', session_state($sch, $other)['state'], 'an extra session runs on its own date only');
});

test('New patient tab: a mistake keeps what was typed; a failed extra-session booking leaves no session behind', function () use ($base) {
    $desk = signed_in($base, 'reception');
    $date = date('Y-m-d', strtotime('+21 days'));
    $doc = (int)one("SELECT id FROM doctors WHERE active = 1 AND booking_mode = 'channel' ORDER BY id DESC LIMIT 1");
    $page = $desk->get('admin/walkin.php?date=' . $date);
    $r = $desk->post('admin/walkin.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => 'new:' . $doc, 'extra_time' => '10:00',
        'date' => $date, 'patient_name' => 'Typed Name Kept', 'phone' => '12', 'age' => '41']);
    assert_same('walkin.php?date=' . $date, $r->location);
    $again = $desk->get('admin/' . $r->location)->body;
    assert_contains($again, 'value="Typed Name Kept"');
    assert_contains($again, 'value="41"');
    // no time for the extra session
    $r = $desk->post('admin/walkin.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => 'new:' . $doc, 'extra_time' => '',
        'date' => $date, 'patient_name' => 'No Time', 'phone' => '0765550011']);
    assert_contains($desk->get('admin/' . $r->location)->body, 'Give the time the doctor will see the patient.');
    // doctor on leave that day: refused, and the extra session made for it is gone
    db()->prepare('INSERT INTO leaves (doctor_id, leave_date, reason, created_at) VALUES (?,?,?,?)')->execute([$doc, $date, 'Away', date('Y-m-d H:i:s')]);
    $before = (int)one('SELECT COUNT(*) FROM schedules');
    $r = $desk->post('admin/walkin.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => 'new:' . $doc, 'extra_time' => '11:00',
        'date' => $date, 'patient_name' => 'On Leave', 'phone' => '0765550012']);
    assert_same('walkin.php?date=' . $date, $r->location);
    assert_same($before, (int)one('SELECT COUNT(*) FROM schedules'));
    assert_same(0, (int)one('SELECT COUNT(*) FROM patients WHERE phone = ?', ['0765550012']));
});

test('a found patient shows Book a doctor with no booking, then big print buttons for the booking', function () use ($base) {
    $desk = signed_in($base, 'reception');
    $pt = find_or_create_patient(['name' => 'Lab Only Patient', 'phone' => '0766660001', 'age' => '16', 'gender' => 'male', 'nic' => '']);
    $page = $desk->get('admin/reception.php?q=0766660001');
    assert_contains($page->body, 'No doctor booked yet, so there is no channelling invoice or doctor slip to print.');
    assert_contains($page->body, 'href="#book">Book a doctor</a>');
    assert_contains($desk->get('admin/patient.php?id=' . (int)$pt['id'])->body, 'href="reception.php?q=0766660001#book">Book a doctor</a>');
    [$sch, $date] = open_session();
    $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
        'patient_name' => 'Lab Only Patient', 'phone' => '0766660001', 'payment' => 'cash']);
    preg_match('/id=(\d+)/', (string)$r->location, $m);
    $appt = (int)get_invoice((int)$m[1])['appointment_id'];
    foreach (['admin/reception.php?q=0766660001', 'admin/patient.php?id=' . (int)$pt['id']] as $url) {
        $body = $desk->get($url)->body;
        assert_contains($body, 'href="invoice.php?id=' . (int)$m[1] . '&amp;print=1">Print channelling invoice</a>');
        assert_contains($body, 'href="slip.php?appointment=' . $appt . '&amp;print=1">Print doctor slip</a>');
    }
});

test('reception types the doctor fee at booking; an amount that is not a price is refused before booking', function () use ($base) {
    $desk = signed_in($base, 'reception');
    [$sch, $date] = open_session();
    $page = $desk->get('admin/reception.php?date=' . $date);
    assert_contains($page->body, 'name="doctor_fee"');
    assert_contains($page->body, 'data-fee="');
    $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
        'patient_name' => 'Fee Patient', 'phone' => '0767770001', 'doctor_fee' => '2,500', 'payment' => 'cash']);
    preg_match('/id=(\d+)/', (string)$r->location, $m);
    $inv = get_invoice((int)$m[1]);
    $fee = array_values(array_filter(invoice_items((int)$inv['id']), fn($it) => str_starts_with($it['description'], 'Doctor fee:')));
    assert_same(2500.0, (float)$fee[0]['price']);
    assert_same(round(2500 + (float)setting('hospital_fee'), 2), (float)$inv['total']);
    assert_same(['paid', (float)$inv['total']], [$inv['status'], (float)$inv['paid']], 'paid the changed total');
    $before = (int)one('SELECT COUNT(*) FROM appointments');
    $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
        'patient_name' => 'Fee Patient', 'phone' => '0767770002', 'doctor_fee' => 'abc']);
    assert_contains($desk->get('admin/' . $r->location)->body, 'Enter the doctor fee as an amount');
    assert_same($before, (int)one('SELECT COUNT(*) FROM appointments'), 'nothing booked');
});

test('Change prices on the invoice updates the total; a total below what is paid is refused', function () use ($base) {
    $desk = signed_in($base, 'reception');
    [$sch, $date] = open_session();
    $page = $desk->get('admin/reception.php?date=' . $date);
    $r = $desk->post('admin/reception.php', ['csrf' => $page->csrf(), 'action' => 'book', 'schedule' => $sch, 'date' => $date,
        'patient_name' => 'Price Change', 'phone' => '0767770003']);
    preg_match('/id=(\d+)/', (string)$r->location, $m);
    $id = (int)$m[1];
    $items = invoice_items($id);
    $body = $desk->get('admin/invoice.php?id=' . $id)->body;
    assert_contains($body, 'Change prices');
    assert_contains($body, 'name="price[' . (int)$items[0]['id'] . ']"');
    $prices = [];
    foreach ($items as $i => $it) $prices[(int)$it['id']] = $i === 0 ? '3000' : '200';
    $post = fn(array $p) => $desk->post('admin/invoice.php', ['csrf' => $page->csrf(), 'id' => $id, 'action' => 'prices', 'price' => $p]);
    $post($prices);
    $want = 3000 + 200 * (count($items) - 1);
    assert_same([(float)$want, 'unpaid'], [(float)get_invoice($id)['total'], get_invoice($id)['status']]);
    // paid in full, then a lower price would leave it overpaid: refused
    add_payment($id, (float)$want, 'cash', null);
    $prices[(int)$items[0]['id']] = '1000';
    $r = $post($prices);
    assert_contains($desk->get('admin/' . $r->location)->body, 'Take the payment back first');
    assert_same((float)$want, (float)get_invoice($id)['total']);
    // a higher price is fine: the rest is due
    $prices[(int)$items[0]['id']] = '3500';
    $post($prices);
    assert_same(['part', (float)$want + 500], [get_invoice($id)['status'], (float)get_invoice($id)['total']]);
    $prices[(int)$items[0]['id']] = '-5';
    $r = $post($prices);
    assert_contains($desk->get('admin/' . $r->location)->body, 'Enter each price as an amount');
});

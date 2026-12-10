<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Change date from My booking (task 10): check.php → book.php with replace=<ref> on every step → one transaction that
// books the new time and cancels the old booking. Never two bookings, never none.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$demo = (int)$seed['demo_doctor_id'];
// SMS to the hospital on, sent to a closed local port: every attempt is logged in sms_log and nothing leaves the machine
db()->exec("UPDATE settings SET svalue = 'notify_lk' WHERE skey = 'sms_provider'");
db()->exec("UPDATE settings SET svalue = '1' WHERE skey = 'sms_to_official'");
db()->exec("UPDATE settings SET svalue = '0771000000' WHERE skey = 'official_number'");
putenv('FC_SMS_MOCK_URL=http://127.0.0.1:9/');
$base = start_server();

/** Rows on a new connection: this process's own can show the data from before the web server wrote */
function rows(string $sql, array $params = []): array
{
    $pdo = db_connect([PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function day(int $n): string
{
    return date('Y-m-d', strtotime("today +$n days"));
}

function sched(int $doctorId, string $date): array
{
    $st = db()->prepare('SELECT * FROM schedules WHERE doctor_id = ? AND weekday = ?');
    $st->execute([$doctorId, (int)date('w', strtotime($date))]);
    return $st->fetch();
}

function status_of(string $ref): string
{
    return (string)rows('SELECT status FROM appointments WHERE ref = ?', [$ref])[0]['status'];
}

function all_appointments(): int
{
    return (int)rows('SELECT COUNT(*) AS n FROM appointments')[0]['n'];
}

function xp(string $html): DOMXPath
{
    $d = new DOMDocument();
    @$d->loadHTML('<?xml encoding="utf-8"?>' . $html);
    return new DOMXPath($d);
}

/** The hidden fields of the form that holds the given button, as a browser would send them */
function hidden_fields(string $html, string $buttonValue): array
{
    $out = [];
    foreach (xp($html)->query('//form[.//button[@value="' . $buttonValue . '"]]//input[@type="hidden"]') as $in) $out[$in->getAttribute('name')] = $in->getAttribute('value');
    return $out;
}

function patient(string $phone, string $name = 'Move Patient'): array
{
    return ['patient_name' => $name, 'phone' => $phone, 'nic' => '', 'age' => '40', 'gender' => 'male', 'notes' => '', 'agree' => '1'];
}

/** Step 2 then review (step 3), with replace when given */
function review(Client $c, int $sid, string $date, array $patient, string $replace = ''): Response
{
    rows("UPDATE appointments SET created_at = '2000-01-01 00:00:00' WHERE ip = '127.0.0.1'"); // the 10-an-hour device limit
    $rq = $replace !== '' ? '&replace=' . $replace : '';
    $csrf = $c->get("book.php?schedule=$sid&date=$date$rq")->csrf();
    $fields = ['csrf' => $csrf, 'schedule' => (string)$sid, 'date' => $date, 'action' => 'review', 'website' => ''] + $patient;
    if ($replace !== '') $fields['replace'] = $replace;
    return $c->post("book.php?schedule=$sid&date=$date$rq", $fields);
}

function confirm(Client $c, string $step3): Response
{
    return $c->post('book.php', hidden_fields($step3, 'confirm') + ['action' => 'confirm']);
}

function ref_from(?string $location): string
{
    assert_true((bool)preg_match('/^booking\.php\?ref=(FC[A-Z0-9]{6})&new=1$/', (string)$location, $m), 'redirect to the confirmation: ' . $location);
    return $m[1];
}

/** A plain booking made through the site */
function book(string $base, int $sid, string $date, string $phone): string
{
    $c = new Client($base);
    return ref_from(confirm($c, review($c, $sid, $date, patient($phone))->body)->location);
}

/** My booking: look the booking up, then press "Change date" */
function start_change(Client $c, string $ref, string $phone): Response
{
    $page = $c->get('check.php');
    return $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => $phone, 'action' => 'change']);
}

$err = fn(string $ref): string => e(t('book.err_replace', ['ref' => $ref]));

test('My booking shows "Change date" next to Cancel only for a booking that can still be cancelled', function () use ($base, $demo) {
    $d = day(8);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110001');
    $c = new Client($base);
    $page = $c->get('check.php');
    $found = $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => '0701110001']);
    $x = xp($found->body);
    $btn = $x->query('//*[contains(@class,"confirm__actions")]//button[@type="submit"][@form]')->item(0);
    assert_true($btn !== null && trim($btn->textContent) === 'Change date', 'a Change date button in the actions');
    $form = $x->query('//form[@id="' . $btn->getAttribute('form') . '"]')->item(0);
    assert_true($form !== null && strtolower($form->getAttribute('method')) === 'post', 'its form posts');
    assert_same(1, $x->query('//form[@id="' . $btn->getAttribute('form') . '"]//input[@name="csrf"]')->length, 'with the CSRF token');
    assert_same('change', $x->query('//form[@id="' . $btn->getAttribute('form') . '"]//input[@name="action"]')->item(0)->getAttribute('value'));
    // The existing hook stays single: one submit button inside a form in the actions (Cancel booking)
    assert_same(1, $x->query('//*[contains(@class,"confirm__actions")]//form//button[@type="submit"]')->length);

    $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => '0701110001', 'action' => 'cancel']);
    $again = $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => '0701110001']);
    assert_not_contains($again->body, 'Change date');
    $refused = start_change($c, $ref, '0701110001');
    assert_same(200, $refused->code, 'a cancelled booking cannot be changed');
    assert_same('cancelled', status_of($ref));
});

test('Change date opens step 1 for the same doctor; every step carries replace, with name and phone filled in', function () use ($base, $demo) {
    $d = day(9);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110002');
    $c = new Client($base);
    $go = start_change($c, $ref, '070 111 0002');
    assert_same(302, $go->code);
    assert_same("book.php?doctor=$demo&replace=$ref", $go->location);
    $one = $c->get((string)$go->location);
    assert_same(200, $one->code);
    assert_contains($one->body, e(t('book.replacing', ['ref' => $ref])));
    $new = day(3); // one of the first week's date chips
    $sid = (int)sched($demo, $new)['id'];
    assert_contains($one->body, "book.php?doctor=$demo&amp;date=$new&amp;replace=$ref"); // the date chip
    $day = $c->get("book.php?doctor=$demo&date=$new&replace=$ref");
    assert_contains($day->body, "book.php?schedule=$sid&amp;date=$new&amp;replace=$ref"); // the session's Book button
    $two = $c->get("book.php?schedule=$sid&date=$new&replace=$ref");
    $x = xp($two->body);
    assert_same('Move Patient', $x->query('//input[@name="patient_name"]')->item(0)->getAttribute('value'));
    assert_same('0701110002', $x->query('//input[@name="phone"]')->item(0)->getAttribute('value'));
    assert_same($ref, $x->query('//form[contains(@class,"book-form")]//input[@name="replace"]')->item(0)->getAttribute('value'));
    $three = review($c, $sid, $new, patient('0701110002'), $ref);
    assert_same($ref, hidden_fields($three->body, 'confirm')['replace'] ?? '', 'step 3 carries replace');
    assert_same($ref, hidden_fields($three->body, 'edit')['replace'] ?? '', 'and so does Edit details');
    // Another browser that never looked the booking up gets no name or phone
    $other = (new Client($base))->get("book.php?schedule=$sid&date=$new&replace=$ref");
    assert_not_contains($other->body, '0701110002');
    assert_same('booked', status_of($ref), 'nothing changes before the confirm');
});

test('confirming moves the booking: the new one stands, the old one is cancelled, same phone', function () use ($base, $demo) {
    $d = day(10);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110003');
    $before = all_appointments();
    $c = new Client($base);
    start_change($c, $ref, '0701110003');
    $new = day(13);
    $sid = (int)sched($demo, $new)['id'];
    $three = review($c, $sid, $new, patient('0701110003'), $ref);
    $done = confirm($c, $three->body);
    $newRef = ref_from($done->location);
    assert_same('cancelled', status_of($ref));
    $row = rows('SELECT * FROM appointments WHERE ref = ?', [$newRef])[0];
    assert_same('booked', $row['status']);
    assert_same('0701110003', $row['phone']);
    assert_same($new, $row['appt_date']);
    assert_same($before + 1, all_appointments());
    // The hospital hears who cancelled the old one and why (sent after the response: give the server a moment)
    for ($i = 0, $sms = []; $i < 30 && !$sms; $i++, usleep(100000)) {
        $sms = rows("SELECT message FROM sms_log WHERE kind = 'official_cancelled' AND message LIKE ?", ["%Ref $ref%"]);
    }
    assert_contains($sms[0]['message'] ?? '', "Cancelled by patient (changed to $newRef)");
    $page = $c->get((string)$done->location);
    assert_contains($page->body, e("Your booking is moved. Old number $ref is cancelled."));
    // Pressing Confirm again books nothing more and cancels nothing more
    $again = confirm($c, $three->body);
    assert_same(302, $again->code);
    assert_same($before + 1, all_appointments());
    assert_same('booked', status_of($newRef));
    $si = $c->get("booking.php?ref=$newRef&new=1&lang=si");
    assert_contains($si->body, e(in_lang('si', fn() => t('confirm.moved', ['old' => $ref]))));
    assert_not_contains($si->body, 'i18n-missing');
});

test('a different mobile number on the new booking is refused and nothing changes', function () use ($base, $demo, $err) {
    $d = day(12);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110004');
    $before = all_appointments();
    $c = new Client($base);
    start_change($c, $ref, '0701110004');
    $new = day(14);
    $three = review($c, (int)sched($demo, $new)['id'], $new, patient('0709999999'), $ref);
    $r = confirm($c, $three->body);
    assert_same(200, $r->code);
    assert_contains($r->body, $err($ref));
    assert_same($before, all_appointments());
    assert_same('booked', status_of($ref));
});

test('replace that this browser never looked up is refused, even with the right phone', function () use ($base, $demo) {
    $d = day(15);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110005');
    $before = all_appointments();
    $c = new Client($base);
    $new = day(16);
    $sid = (int)sched($demo, $new)['id'];
    $r = review($c, $sid, $new, patient('0701110005'), $ref);
    assert_contains($r->body, e(t('book.err_replace_expired'))); // no binding reads as a timed-out one
    $forged = $c->post('book.php', ['csrf' => $r->csrf(), 'schedule' => (string)$sid, 'date' => $new, 'action' => 'confirm', 'replace' => $ref, 'token' => 'x'] + patient('0701110005'));
    assert_contains($forged->body, e(t('book.err_replace_expired')));
    assert_same($before, all_appointments());
    assert_same('booked', status_of($ref));
});

test('book_appointment refuses to replace a cancelled, past or other-phone booking and books nothing', function () use ($base, $demo) {
    $d = day(17);
    $sid = (int)sched($demo, $d)['id'];
    $new = day(18);
    $newSid = (int)sched($demo, $new)['id'];
    $p = ['name' => 'Move Patient', 'phone' => '0701110006', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => ''];

    $other = book($base, $sid, $d, '0701110007');
    $before = all_appointments();
    $res = book_appointment($newSid, $new, $p, 'online', $other);
    assert_same(false, $res['ok'], 'another phone');
    assert_same($before, all_appointments());
    assert_same('booked', status_of($other));

    $gone = book($base, $sid, $d, '0701110006');
    rows("UPDATE appointments SET status = 'cancelled' WHERE ref = ?", [$gone]);
    $before = all_appointments();
    $res = book_appointment($newSid, $new, $p, 'online', $gone);
    assert_same(false, $res['ok'], 'already cancelled');
    assert_same($before, all_appointments());

    $past = date('Y-m-d', strtotime('yesterday'));
    $ps = sched($demo, $past);
    rows("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, source, created_at)
        VALUES ('FCPAST22', ?, ?, ?, 999, 'Move Patient', '0701110006', 'booked', 'online', '2000-01-01 00:00:00')", [$demo, (int)$ps['id'], $past]);
    $before = all_appointments();
    $res = book_appointment($newSid, $new, $p, 'online', 'FCPAST22');
    assert_same(false, $res['ok'], 'in the past');
    assert_same($before, all_appointments());
    assert_same('booked', status_of('FCPAST22'));

    $res = book_appointment($newSid, $new, $p, 'online', 'FCNOSUCH');
    assert_same(false, $res['ok'], 'no such booking');
    assert_same($before, all_appointments());
});

test('a session that filled up meanwhile refuses the move and the old booking stays', function () use ($base, $demo) {
    $d = day(19);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110008');
    $c = new Client($base);
    start_change($c, $ref, '0701110008');
    $new = day(20);
    $s = sched($demo, $new);
    $three = review($c, (int)$s['id'], $new, patient('0701110008'), $ref);
    $before = all_appointments();
    rows('UPDATE schedules SET max_patients = 0 WHERE id = ?', [$s['id']]);
    try {
        $r = confirm($c, $three->body);
    } finally {
        rows('UPDATE schedules SET max_patients = ? WHERE id = ?', [$s['max_patients'], $s['id']]);
    }
    assert_same(200, $r->code);
    assert_contains($r->body, e(t('book.err_full')));
    assert_same($before, all_appointments());
    assert_same('booked', status_of($ref));
});

function session_file(Client $c): string
{
    $jar = (new ReflectionProperty($c, 'jar'))->getValue($c);
    assert_true((bool)preg_match('/fcsess\t(\w+)/', (string)file_get_contents($jar), $m), 'a session cookie');
    $dir = ini_get('session.save_path') ?: sys_get_temp_dir();
    return rtrim(preg_replace('/^\d+;(\d+;)?/', '', $dir), '/') . '/sess_' . $m[1];
}

/** Age this client's change-date binding in its session file, as booking_test.php ages a draft */
function age_binding(Client $c, int $seconds): void
{
    $file = session_file($c);
    $aged = preg_replace('/(book_replace\|a:1:\{.*?s:2:"at";i:)\d+;/s', '${1}' . (time() - $seconds) . ';', (string)file_get_contents($file), 1, $n);
    assert_same(1, $n, 'binding found in the session');
    file_put_contents($file, $aged);
}

test('if cancelling the old booking fails after the new one is inserted, the whole move rolls back', function () use ($base, $demo) {
    $d = day(21);
    $new = day(22);
    $newSid = (int)sched($demo, $new)['id'];
    $p = ['name' => 'Move Patient', 'phone' => '0701110010', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => ''];
    // ABORT: the cancel UPDATE throws. IGNORE: it changes no row, which must count as a failure too.
    foreach (["ABORT, 'blocked'", 'IGNORE'] as $raise) {
        $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110010');
        if (db_is_pgsql()) {
            // the same two failures in PL/pgSQL: an error, or a row silently left unchanged
            $act = $raise === 'IGNORE' ? 'RETURN NULL;' : "RAISE EXCEPTION 'blocked';";
            rows("CREATE FUNCTION t10_fn() RETURNS trigger LANGUAGE plpgsql AS \$\$ BEGIN IF NEW.status = 'cancelled' AND OLD.ref = '$ref' THEN $act END IF; RETURN NEW; END \$\$");
            rows('CREATE TRIGGER t10_block BEFORE UPDATE OF status ON appointments FOR EACH ROW EXECUTE FUNCTION t10_fn()');
        } else {
            rows("CREATE TRIGGER t10_block BEFORE UPDATE OF status ON appointments WHEN NEW.status = 'cancelled' AND OLD.ref = '$ref' BEGIN SELECT RAISE($raise); END");
        }
        $before = all_appointments();
        try {
            $res = book_appointment($newSid, $new, $p, 'online', $ref);
        } finally {
            rows(db_is_pgsql() ? 'DROP TRIGGER t10_block ON appointments' : 'DROP TRIGGER t10_block');
            if (db_is_pgsql()) rows('DROP FUNCTION t10_fn()');
        }
        assert_same(false, $res['ok'], "RAISE($raise)");
        assert_same($before, all_appointments(), "RAISE($raise): the new booking is rolled back");
        assert_same(0, count(rows("SELECT id FROM appointments WHERE appt_date = ? AND phone = '0701110010'", [$new])), "RAISE($raise)");
        assert_same('booked', status_of($ref), "RAISE($raise): the old booking stands");
    }
});

test('a booking checked in (arrived) cannot be moved, even with a change already started', function () use ($base, $demo, $err) {
    $d = day(23);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110011');
    $c = new Client($base);
    assert_same(302, start_change($c, $ref, '0701110011')->code);
    $new = day(24);
    $three = review($c, (int)sched($demo, $new)['id'], $new, patient('0701110011'), $ref);
    rows("UPDATE appointments SET status = 'arrived' WHERE ref = ?", [$ref]); // the front desk checks the patient in
    $before = all_appointments();
    $r = confirm($c, $three->body);
    assert_same(200, $r->code);
    assert_contains($r->body, $err($ref));
    assert_same($before, all_appointments());
    assert_same('arrived', status_of($ref));
    // My booking no longer offers it either
    $again = start_change(new Client($base), $ref, '0701110011');
    assert_same(200, $again->code);
    assert_not_contains($again->body, 'Change date');
});

test('a change-date binding older than 10 minutes is timed out and removed', function () use ($base, $demo) {
    $d = day(25);
    $ref = book($base, (int)sched($demo, $d)['id'], $d, '0701110012');
    $c = new Client($base);
    start_change($c, $ref, '0701110012');
    age_binding($c, 601);
    $new = day(26);
    $sid = (int)sched($demo, $new)['id'];
    $two = $c->get("book.php?schedule=$sid&date=$new&replace=$ref");
    assert_contains($two->body, e(t('book.err_replace_expired')));
    assert_not_contains($two->body, '0701110012'); // no prefill once timed out
    assert_not_contains((string)file_get_contents(session_file($c)), "\"$ref\""); // and the entry is gone
    $si = in_lang('si', fn() => t('book.err_replace_expired'));
    assert_true($si !== t('book.err_replace_expired') && !str_contains($si, 'i18n'), 'a Sinhala message');
    $before = all_appointments();
    $three = review($c, $sid, $new, patient('0701110012'), $ref);
    assert_contains($three->body, e(t('book.err_replace_expired')));
    assert_same([], hidden_fields($three->body, 'confirm'), 'no step 3');
    assert_same($before, all_appointments());
    assert_same('booked', status_of($ref));
});

test('a plain cancel still works for any status the caller read, and not over a status changed meanwhile', function () use ($base, $demo) {
    $d = day(27);
    $sid = (int)sched($demo, $d)['id'];
    $ref = book($base, $sid, $d, '0701110013');
    rows("UPDATE appointments SET status = 'arrived' WHERE ref = ?", [$ref]);
    assert_true(cancel_appointment(get_appointment_by_ref($ref), 'hospital'), 'the front desk cancels an arrived booking');
    assert_same('cancelled', status_of($ref));
    $ref2 = book($base, $sid, $d, '0701110014');
    $stale = get_appointment_by_ref($ref2);
    rows("UPDATE appointments SET status = 'arrived' WHERE ref = ?", [$ref2]);
    assert_same(false, cancel_appointment($stale, 'patient'));
    assert_same('arrived', status_of($ref2));
});

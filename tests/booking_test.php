<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The one-flow booking (spec §6): step 1 choose a time, step 2 your details, step 3 check and confirm, then the
// confirmation, the calendar file and My booking. Rulings R18 (single-use confirm token) and R19 (RFC 5545 calendar).
// The 32-process race test lives in regression_booking_test.php (R3) and runs with the "booking" filter too.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$demo = (int)$seed['demo_doctor_id'];
// SMS on, sent to a closed local port: every attempt is logged in sms_log (as failed) and nothing leaves the machine
db()->exec("UPDATE settings SET svalue = 'notify_lk' WHERE skey = 'sms_provider'");
db()->exec("UPDATE settings SET svalue = '1' WHERE skey = 'sms_to_patient'");
db()->exec("UPDATE settings SET svalue = '0' WHERE skey = 'sms_to_official'");
putenv('FC_SMS_MOCK_URL=http://127.0.0.1:9/');
$base = start_server();

/** Rows on a new connection: this process's own can show the data from before the web server wrote */
function rows(string $sql, array $params = []): array
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function day(int $n): string
{
    return date('Y-m-d', strtotime("today +$n days"));
}

/** The demo doctor's schedule row for the weekday of $date */
function sched(int $doctorId, string $date): array
{
    $st = db()->prepare('SELECT * FROM schedules WHERE doctor_id = ? AND weekday = ?');
    $st->execute([$doctorId, (int)date('w', strtotime($date))]);
    return $st->fetch();
}

function booked(int $scheduleId, string $date): int
{
    return (int)rows("SELECT COUNT(*) AS n FROM appointments WHERE schedule_id = ? AND appt_date = ? AND status <> 'cancelled'", [$scheduleId, $date])[0]['n'];
}

function all_appointments(): int
{
    return (int)rows('SELECT COUNT(*) AS n FROM appointments')[0]['n'];
}

const PATIENT = ['patient_name' => 'Test Patient', 'phone' => '0771234567', 'nic' => '', 'age' => '34', 'gender' => 'female', 'notes' => '', 'agree' => '1'];

/** Step 2, then POST action=review with PATIENT (+ overrides). A step 2 without a form (walk-in) takes the CSRF token from My booking. */
function review(Client $c, int $sid, string $date, array $over = []): Response
{
    // Every test books from 127.0.0.1: move earlier bookings out of the "10 an hour from one device" window
    rows("UPDATE appointments SET created_at = '2000-01-01 00:00:00' WHERE ip = '127.0.0.1'");
    $csrf = $c->get("book.php?schedule=$sid&date=$date")->csrf() ?: $c->get('check.php')->csrf();
    return $c->post('book.php', ['csrf' => $csrf, 'schedule' => (string)$sid, 'date' => $date, 'action' => 'review', 'website' => ''] + $over + PATIENT);
}

/** The hidden fields of the step 3 form, as a browser would send them */
function confirm_fields(string $html): array
{
    $x = xp($html);
    $out = [];
    foreach ($x->query('//form[.//button[@name="action"][@value="confirm"]]//input[@type="hidden"]') as $in) $out[$in->getAttribute('name')] = $in->getAttribute('value');
    return $out;
}

function confirm(Client $c, array $fields, array $over = []): Response
{
    return $c->post('book.php', array_merge($fields, $over, ['action' => 'confirm']));
}

function xp(string $html): DOMXPath
{
    $d = new DOMDocument();
    @$d->loadHTML('<?xml encoding="utf-8"?>' . $html);
    return new DOMXPath($d);
}

/** The label of the current step in the step indicator ('' if there is none) */
function current_step(string $html): string
{
    $n = xp($html)->query('//ol[@class="steps"]/li[@aria-current="step"]//*[@class="steps__label"]')->item(0);
    return $n ? trim($n->textContent) : '';
}

function ref_from(?string $location): string
{
    assert_true((bool)preg_match('/^booking\.php\?ref=(FC[A-Z0-9]{6})&new=1$/', (string)$location, $m), 'redirect to the confirmation: ' . $location);
    return $m[1];
}

function sms_count(string $ref): int
{
    // The SMS goes out after the response (after_response()); give the server a moment
    for ($i = 0; $i < 30; $i++) {
        $n = (int)rows("SELECT COUNT(*) AS n FROM sms_log s JOIN appointments a ON a.id = s.appointment_id WHERE a.ref = ? AND s.kind = 'patient_booked'", [$ref])[0]['n'];
        if ($n > 0) break;
        usleep(100000);
    }
    usleep(200000);
    return (int)rows("SELECT COUNT(*) AS n FROM sms_log s JOIN appointments a ON a.id = s.appointment_id WHERE a.ref = ? AND s.kind = 'patient_booked'", [$ref])[0]['n'];
}

/* ---------- Step 1: choose a time ---------- */

test('step 1 for the demo doctor lists the open dates and the sessions on the first open date', function () use ($base, $demo) {
    $first = next_open_session($demo);
    $r = (new Client($base))->get("book.php?doctor=$demo");
    assert_same(200, $r->code);
    assert_same('Choose a time', current_step($r->body));
    assert_contains($r->body, 'Demo doctor (preview only)');
    assert_contains($r->body, 'book.php?schedule=' . (int)$first['schedule']['id'] . '&amp;date=' . $first['date']);
    assert_contains($r->body, 'Book No. ' . (int)$first['next']);
    assert_contains($r->body, e(fmt_time($first['schedule']['start_time'])));
    assert_contains($r->body, "book.php?doctor=$demo&amp;date=" . day(5)); // a chip for a later date
});

test('step 1 with a date shows that day\'s session and marks the date as chosen', function () use ($base, $demo) {
    $d = day(6);
    $s = sched($demo, $d);
    $r = (new Client($base))->get("book.php?doctor=$demo&date=$d");
    assert_same(200, $r->code);
    assert_contains($r->body, "book.php?schedule={$s['id']}&amp;date=$d");
    $chosen = xp($r->body)->query('//a[@aria-current="date"]')->item(0);
    assert_true($chosen !== null && str_contains($chosen->getAttribute('href'), "date=$d"), 'the chosen date chip');
    assert_contains($r->body, e(fmt_date($d, 'l j F')));
});

test('slots: details are in the HTML for no-JS, with a toggle button', function () use ($base, $demo) {
    $d = day(6);
    $s = sched($demo, $d);
    $doc = get_doctor($demo);
    $r = (new Client($base))->get("book.php?doctor=$demo&date=$d");
    $x = xp($r->body);
    $more = $x->query('//li[contains(@class,"slot")][@data-expand]//*[contains(@class,"slot__more")]')->item(0);
    assert_true($more !== null, 'a .slot__more in an expandable slot');
    assert_true(!$more->hasAttribute('hidden'), '.slot__more shows without JavaScript');
    $left = (int)$s['max_patients'] - booked((int)$s['id'], $d);
    assert_contains($more->textContent, tn('book.places_left', $left));
    assert_contains($more->textContent, t('doctor.fee', ['fee' => money($doc['fee'])]));
    $toggle = $x->query('//button[contains(@class,"slot__toggle")]')->item(0);
    assert_true($toggle !== null, 'a .slot__toggle button');
    assert_same('false', $toggle->getAttribute('aria-expanded'));
    assert_same($more->getAttribute('id'), $toggle->getAttribute('aria-controls'));
    assert_true($x->query('//ul[contains(@class,"date-chips")][@data-indicator]')->length === 1, 'the date strip has data-indicator');
});

test('step 2 and 3 carry the inline-check messages and the progress hook', function () use ($base, $demo) {
    $d = day(6);
    $s = sched($demo, $d);
    $c = new Client($base);
    $x = xp($c->get("book.php?schedule={$s['id']}&date=$d")->body);
    $name = $x->query('//input[@id="f-patient_name"]')->item(0);
    $phone = $x->query('//input[@id="f-phone"]')->item(0);
    assert_same(t('book.err_name'), $name->getAttribute('data-error-required'));
    assert_same(t('book.err_name'), $name->getAttribute('data-error-length'));
    assert_same(t('book.err_phone'), $phone->getAttribute('data-error-required'));
    assert_same(t('book.err_phone'), $phone->getAttribute('data-error-pattern'));
    $three = xp(review($c, (int)$s['id'], $d)->body);
    assert_true($three->query('//form[@data-progress][.//button[@value="confirm"]]')->length === 1, 'the confirm form has data-progress');
});

test('step 1 for an unknown doctor is a 404 that links to the doctors list', function () use ($base) {
    $r = (new Client($base))->get('book.php?doctor=999999');
    assert_same(404, $r->code);
    assert_contains($r->body, 'href="doctors.php"');
});

/* ---------- Step 2: your details ---------- */

test('step 2 shows step 2 of 3, the details form and the phone summary bar instead of the usual bottom bar', function () use ($base, $demo) {
    $d = day(7);
    $s = sched($demo, $d);
    $r = (new Client($base))->get("book.php?schedule={$s['id']}&date=$d");
    assert_same(200, $r->code);
    assert_same('Your details', current_step($r->body));
    assert_contains($r->body, 'name="action" value="review"');
    assert_contains($r->body, 'Review booking');
    assert_not_contains($r->body, 'Confirm booking');
    assert_contains($r->body, 'name="website"'); // spam trap
    $bars = xp($r->body)->query('//*[contains(concat(" ", @class, " "), " bottom-bar ")]');
    assert_same(1, $bars->length, 'one bottom bar');
    $bar = $bars->item(0);
    assert_true(str_contains($bar->getAttribute('class'), 'bottom-bar--summary'), 'the summary variant');
    assert_contains($bar->textContent, 'Demo doctor (preview only)');
    assert_contains($bar->textContent, 'No. 1');
    assert_contains($bar->textContent, fmt_date($d, 'D j M'));
});

test('review with valid details books nothing and shows the summary with Confirm booking', function () use ($base, $demo) {
    $d = day(8);
    $s = sched($demo, $d);
    $c = new Client($base);
    $r = review($c, (int)$s['id'], $d);
    assert_same(200, $r->code);
    assert_same(0, booked((int)$s['id'], $d), 'nothing booked by review');
    assert_same('Confirm', current_step($r->body));
    assert_contains($r->body, 'Confirm booking');
    assert_contains($r->body, 'Edit details');
    assert_contains($r->body, 'Test Patient');
    assert_contains($r->body, 'No. 1');
    assert_contains($r->body, e(fmt_time(estimated_time($s, 1))));
    // An online booking costs the online channelling price (consultation and medicine), paid at reception
    assert_contains($r->body, e(fmt_price((float)setting('online_channel_price'))));
    assert_contains($r->body, 'Pay at the reception counter');
    $f = confirm_fields($r->body);
    assert_true(strlen($f['token'] ?? '') >= 32, 'a confirm token');
    assert_same('Test Patient', $f['patient_name'] ?? null);
    assert_same('0771234567', $f['phone'] ?? null);
});

test('review with phone 123 shows the phone error on step 2 and keeps the name', function () use ($base, $demo) {
    $d = day(8);
    $s = sched($demo, $d);
    $r = review(new Client($base), (int)$s['id'], $d, ['patient_name' => 'Kept Name', 'phone' => '123']);
    assert_same(200, $r->code);
    assert_same('Your details', current_step($r->body));
    assert_contains($r->body, 'Enter a 10-digit mobile number, for example 0771234567.');
    assert_contains($r->body, 'value="Kept Name"');
    assert_contains($r->body, 'aria-invalid="true"');
    assert_not_contains($r->body, 'Confirm booking');
    assert_same(0, booked((int)$s['id'], $d));
});

/* ---------- Confirm (R18) ---------- */

test('confirm books exactly one appointment, redirects to booking.php and sends the SMS once', function () use ($base, $demo) {
    $d = day(9);
    $s = sched($demo, $d);
    $c = new Client($base);
    $r = review($c, (int)$s['id'], $d);
    $before = all_appointments();
    $done = confirm($c, confirm_fields($r->body));
    assert_same(302, $done->code);
    $ref = ref_from($done->location);
    assert_same($before + 1, all_appointments(), 'one appointment');
    $row = rows('SELECT * FROM appointments WHERE ref = ?', [$ref])[0];
    assert_same('Test Patient', $row['patient_name']);
    assert_same('0771234567', $row['phone']);
    assert_same('online', $row['source']);
    assert_same(1, (int)$row['number']);
    assert_same('34', (string)$row['age']);
    assert_same('female', $row['gender']);
    assert_same(1, sms_count($ref), 'patient SMS');
    assert_same(200, $c->get((string)$done->location)->code);
});

test('a second confirm with the same token books nothing and goes to the booking already made', function () use ($base, $demo) {
    $d = day(10);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d)->body);
    $ref = ref_from(confirm($c, $fields)->location);
    $again = confirm($c, $fields); // double-click, refresh, or Back then Confirm
    assert_same(302, $again->code);
    assert_true(str_starts_with((string)$again->location, "booking.php?ref=$ref"), 'to the same booking: ' . $again->location);
    assert_same(1, booked((int)$s['id'], $d), 'still one booking');
    assert_same(1, sms_count($ref), 'still one SMS');
});

test('confirm without a token books nothing and asks to review again, with the details kept', function () use ($base, $demo) {
    $d = day(11);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'No Token'])->body);
    foreach ([['token' => ''], ['token' => str_repeat('a', 64)]] as $over) {
        $r = confirm($c, $fields, $over);
        assert_same(200, $r->code);
        assert_same('Your details', current_step($r->body));
        assert_contains($r->body, 'Your booking is not made yet.');
        assert_contains($r->body, 'value="No Token"');
    }
    unset($fields['token']);
    assert_same(200, confirm($c, $fields)->code);
    assert_same(0, booked((int)$s['id'], $d), 'nothing booked');
});

test('Back to an older review page after editing and confirming books nothing twice', function () use ($base, $demo) {
    $d = day(12);
    $s = sched($demo, $d);
    $c = new Client($base);
    $old = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'First Try'])->body);
    $new = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'Second Try'])->body);
    assert_true(($old['token'] ?? '') !== ($new['token'] ?? ''), 'a new token for the new review');
    $ref = ref_from(confirm($c, $new)->location);
    $back = confirm($c, $old);
    assert_same(302, $back->code);
    assert_true(str_starts_with((string)$back->location, "booking.php?ref=$ref"), 'to the booking already made: ' . $back->location);
    assert_same(1, booked((int)$s['id'], $d));
    assert_same('Second Try', rows('SELECT patient_name FROM appointments WHERE ref = ?', [$ref])[0]['patient_name']);
});

test('after booking and cancelling, the same patient can book that session again from the same browser', function () use ($base, $demo) {
    $d = day(28);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'Again Patient'])->body);
    $ref = ref_from(confirm($c, $fields)->location);
    // Sending the review again while the booking stands goes to that booking
    $resent = review($c, (int)$s['id'], $d, ['patient_name' => 'Again Patient']);
    assert_same(302, $resent->code);
    assert_true(str_starts_with((string)$resent->location, "booking.php?ref=$ref"), 'to the booking: ' . $resent->location);
    $page = $c->get('check.php');
    $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => '0771234567', 'action' => 'cancel']);
    assert_same('cancelled', rows('SELECT status FROM appointments WHERE ref = ?', [$ref])[0]['status']);
    $again = review($c, (int)$s['id'], $d, ['patient_name' => 'Again Patient']);
    assert_same(200, $again->code);
    assert_same('Confirm', current_step($again->body));
    $old = confirm($c, $fields); // the old review page's token books nothing
    assert_same(200, $old->code);
    assert_contains($old->body, 'Your booking is not made yet.');
    $ref2 = ref_from(confirm($c, confirm_fields($again->body))->location);
    assert_true($ref2 !== $ref, 'a new booking');
    assert_same(1, booked((int)$s['id'], $d));
});

test('confirm re-checks a tampered date: an impossible date, another weekday and a date outside the window book nothing', function () use ($base, $demo) {
    $d = day(13);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d)->body);
    $before = all_appointments();

    $impossible = confirm($c, $fields, ['date' => date('Y', strtotime('+1 year')) . '-02-30']);
    assert_same(404, $impossible->code);

    $weekday = confirm($c, $fields, ['date' => day(14)]);
    assert_same(200, $weekday->code);
    assert_contains($weekday->body, 'The doctor does not hold this session on that date.');

    $far = day(13 + 7 * 9); // same weekday, past the booking window
    $outside = confirm($c, $fields, ['date' => $far]);
    assert_same(200, $outside->code);
    assert_contains($outside->body, 'Booking for this session has closed.');
    assert_contains($outside->body, 'value="Test Patient"');

    assert_same($before, all_appointments(), 'nothing booked');
    // The real token still works afterwards
    ref_from(confirm($c, $fields)->location);
    assert_same($before + 1, all_appointments());
});

test('confirm re-checks a tampered schedule, phone and patient details', function () use ($base, $demo) {
    $d = day(15);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d)->body);
    $before = all_appointments();

    $gamage = (int)db()->query("SELECT id FROM doctors WHERE name = 'Dr. V.P. Gamage'")->fetchColumn();
    $walkin = sched($gamage, $d);
    $r = confirm($c, $fields, ['schedule' => (string)$walkin['id']]);
    assert_contains($r->body, 'This is an OPD doctor. No booking is needed: just walk in during duty hours.');

    $other = confirm($c, $fields, ['phone' => '0779876543']);
    assert_contains($other->body, 'Your booking is not made yet.');

    $bad = confirm($c, $fields, ['phone' => '123']);
    assert_contains($bad->body, 'Enter a 10-digit mobile number, for example 0771234567.');

    $noAgree = $fields;
    unset($noAgree['agree']);
    assert_contains(confirm($c, $noAgree)->body, 'Tick the box to confirm these details are correct.');

    assert_same($before, all_appointments(), 'nothing booked');
});

test('confirm without the CSRF token, or with the spam trap filled, books nothing', function () use ($base, $demo) {
    $d = day(16);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d)->body);
    $before = all_appointments();
    assert_same(400, confirm($c, $fields, ['csrf' => ''])->code);
    $trap = confirm($c, $fields, ['website' => 'http://spam.example']);
    assert_same(302, $trap->code);
    assert_same('index.php', $trap->location);
    assert_same($before, all_appointments(), 'nothing booked');
});

test('if the session fills between review and confirm, step 2 says so, keeps the details, links to step 1 and books nothing', function () use ($base, $demo) {
    $d = day(17);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'Kept Patient', 'notes' => 'Bring reports'])->body);
    db()->prepare('UPDATE schedules SET max_patients = 0 WHERE id = ?')->execute([$s['id']]); // full
    try {
        $r = confirm($c, $fields);
        assert_same(200, $r->code);
        assert_same('Your details', current_step($r->body));
        assert_contains($r->body, 'This session just filled up.');
        assert_contains($r->body, 'value="Kept Patient"');
        assert_contains($r->body, 'Bring reports');
        assert_contains($r->body, "href=\"book.php?doctor=$demo&amp;date=$d\"");
        assert_contains($r->body, 'Choose another time');
        assert_same(0, booked((int)$s['id'], $d), 'nothing booked');
    } finally {
        db()->prepare('UPDATE schedules SET max_patients = 20 WHERE id = ?')->execute([$s['id']]);
    }
});

/* ---------- Kept details (Review Focus 2): name and phone only, once, for 10 minutes ---------- */

/** The input value attribute of a step 2 field */
function field_value(string $html, string $name): string
{
    $n = xp($html)->query('//input[@name="' . $name . '"]')->item(0);
    return $n ? $n->getAttribute('value') : '';
}

/** A full session, then a confirm that finds it full: leaves the draft in the client's session. Returns [schedule id, fields]. */
function failed_confirm(Client $c, int $demo, int $dayN, string $notes = 'Bring reports'): array
{
    $d = day($dayN);
    $s = sched($demo, $d);
    $fields = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'Kept Patient', 'phone' => '0779876543', 'notes' => $notes])->body);
    db()->prepare('UPDATE schedules SET max_patients = 0 WHERE id = ?')->execute([$s['id']]);
    try {
        confirm($c, $fields);
    } finally {
        db()->prepare('UPDATE schedules SET max_patients = 20 WHERE id = ?')->execute([$s['id']]);
    }
    return [(int)$s['id'], $fields];
}

function step2_url(int $demo, int $dayN): string
{
    $d = day($dayN);
    return 'book.php?schedule=' . sched($demo, $d)['id'] . "&date=$d";
}

test('after a plain review, another step 2 form is empty', function () use ($base, $demo) {
    $c = new Client($base);
    $d = day(19);
    review($c, (int)sched($demo, $d)['id'], $d, ['patient_name' => 'Reviewed Only', 'notes' => 'Private symptoms']);
    $next = $c->get(step2_url($demo, 20));
    assert_same('', field_value($next->body, 'patient_name'));
    assert_same('', field_value($next->body, 'phone'));
    assert_not_contains($next->body, 'Reviewed Only');
    assert_not_contains($next->body, 'Private symptoms');
});

test('after a failed confirm the first step 2 form has name and phone but not notes, and the second is empty', function () use ($base, $demo) {
    $c = new Client($base);
    failed_confirm($c, $demo, 21);
    $first = $c->get(step2_url($demo, 22));
    assert_same('Kept Patient', field_value($first->body, 'patient_name'));
    assert_same('0779876543', field_value($first->body, 'phone'));
    assert_not_contains($first->body, 'Bring reports');
    $second = $c->get(step2_url($demo, 23));
    assert_same('', field_value($second->body, 'patient_name'));
    assert_same('', field_value($second->body, 'phone'));
});

test('a kept draft older than 10 minutes is not used', function () use ($base, $demo) {
    $c = new Client($base);
    failed_confirm($c, $demo, 24);
    // Age the draft in this client's session file
    $jar = (new ReflectionProperty($c, 'jar'))->getValue($c);
    assert_true((bool)preg_match('/fcsess\t(\w+)/', (string)file_get_contents($jar), $m), 'a session cookie');
    $dir = ini_get('session.save_path') ?: sys_get_temp_dir();
    $file = rtrim(preg_replace('/^\d+;(\d+;)?/', '', $dir), '/') . '/sess_' . $m[1];
    assert_true(is_file($file), 'the session file ' . $file);
    $raw = (string)file_get_contents($file);
    $old = time() - 601;
    $aged = preg_replace('/(book_draft\|a:2:\{.*?s:2:"at";i:)\d+;/s', '${1}' . $old . ';', $raw, 1, $n);
    assert_same(1, $n, 'draft found in the session');
    file_put_contents($file, $aged);
    $next = $c->get(step2_url($demo, 25));
    assert_same('', field_value($next->body, 'patient_name'));
    assert_same('', field_value($next->body, 'phone'));
});

test('a successful booking clears a kept draft', function () use ($base, $demo) {
    $c = new Client($base);
    failed_confirm($c, $demo, 26);
    // A new review and confirm on another day succeeds (the draft is still there: nothing has read step 2 in between)
    $d = day(27);
    $s = sched($demo, $d);
    $f = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'Booked Person', 'phone' => '0712223344'])->body);
    // review() read step 2 first, which consumed the draft; put one back to prove booking clears it
    failed_confirm($c, $demo, 28);
    $r = confirm($c, $f);
    assert_same(302, $r->code);
    ref_from($r->location);
    $next = $c->get(step2_url($demo, 29));
    assert_same('', field_value($next->body, 'patient_name'));
    assert_same('', field_value($next->body, 'phone'));
});

test('a walk-in doctor gets the walk-in message on step 1, step 2 and review, and nothing is booked', function () use ($base) {
    $gamage = (int)db()->query("SELECT id FROM doctors WHERE name = 'Dr. V.P. Gamage'")->fetchColumn();
    $d = day(3);
    $s = sched($gamage, $d);
    $c = new Client($base);
    $before = all_appointments();
    $msg = 'This is an OPD doctor. No booking is needed: just walk in during duty hours.';
    $one = $c->get("book.php?doctor=$gamage");
    assert_contains($one->body, $msg);
    assert_contains($one->body, 'href="opd.php"');
    assert_contains($c->get("book.php?schedule={$s['id']}&date=$d")->body, $msg);
    $r = review($c, (int)$s['id'], $d);
    assert_contains($r->body, $msg);
    assert_not_contains($r->body, 'Confirm booking');
    assert_same($before, all_appointments());
});

test('the old one-step POST to book.php?schedule=&date= with agree=1 and no action lands on review and books nothing', function () use ($base, $demo) {
    $d = day(19);
    $s = sched($demo, $d);
    $c = new Client($base);
    $path = "book.php?schedule={$s['id']}&date=$d";
    $form = $c->get($path);
    $r = $c->post($path, ['csrf' => $form->csrf(), 'patient_name' => 'Old Form', 'phone' => '0771234567', 'agree' => '1']);
    assert_same(200, $r->code);
    assert_same('Confirm', current_step($r->body));
    assert_contains($r->body, 'Confirm booking');
    assert_same(0, booked((int)$s['id'], $d), 'not booked');
});

test('Edit details goes back to step 2 with the values', function () use ($base, $demo) {
    $d = day(20);
    $s = sched($demo, $d);
    $c = new Client($base);
    $fields = confirm_fields(review($c, (int)$s['id'], $d, ['patient_name' => 'Edit Me', 'nic' => '901234567V', 'notes' => 'Follow-up'])->body);
    $r = $c->post('book.php', $fields + ['action' => 'edit']);
    assert_same(200, $r->code);
    assert_same('Your details', current_step($r->body));
    assert_contains($r->body, 'value="Edit Me"');
    assert_contains($r->body, 'value="901234567V"');
    assert_contains($r->body, '>Follow-up</textarea>');
    assert_true((bool)preg_match('/value="female"[^>]*checked/', $r->body), 'gender kept');
    assert_not_contains($r->body, 'aria-invalid="true"');
    assert_same(0, booked((int)$s['id'], $d));
});

test('patient details are escaped in the hidden fields and the summary', function () use ($base, $demo) {
    $d = day(21);
    $s = sched($demo, $d);
    $c = new Client($base);
    $evil = 'Eve "><script>alert(1)</script>';
    $r = review($c, (int)$s['id'], $d, ['patient_name' => $evil, 'notes' => "</textarea><img src=x onerror=alert(2)>"]);
    assert_not_contains($r->body, '<script>alert(1)');
    assert_not_contains($r->body, '<img src=x');
    $f = confirm_fields($r->body);
    assert_same($evil, $f['patient_name'] ?? null);
    $edit = $c->post('book.php', $f + ['action' => 'edit']);
    assert_not_contains($edit->body, '<script>alert(1)');
    assert_not_contains($edit->body, '<img src=x');
});

/* ---------- Confirmation, calendar and My booking ---------- */

test('the confirmation shows the number, reference, estimated time, fees, Add to calendar and Print', function () use ($base, $demo) {
    $d = day(22);
    $s = sched($demo, $d);
    $c = new Client($base);
    $ref = ref_from(confirm($c, confirm_fields(review($c, (int)$s['id'], $d)->body))->location);
    $r = $c->get("booking.php?ref=$ref&new=1");
    assert_same(200, $r->code);
    assert_contains($r->body, e("You're booked"));
    assert_contains($r->body, $ref);
    $num = xp($r->body)->query('//*[contains(@class, "ticket__number")]//strong')->item(0);
    assert_same('1', $num ? trim($num->textContent) : null);
    assert_contains($r->body, e(fmt_time(estimated_time($s, 1))));
    assert_contains($r->body, e(fmt_price((float)setting('online_channel_price'))));
    assert_contains($r->body, "href=\"ics.php?ref=$ref\"");
    assert_contains($r->body, 'Add to calendar');
    assert_contains($r->body, 'Print or save as PDF');
    assert_contains($r->body, 'data-print');
});

test('ticket: number as plain text, add-to-calendar and my booking links', function () use ($base, $demo) {
    $d = day(18);
    $s = sched($demo, $d);
    $c = new Client($base);
    $done = confirm($c, confirm_fields(review($c, (int)$s['id'], $d)->body));
    $ref = ref_from($done->location);
    $r = $c->get((string)$done->location); // reached right after booking: the number flips in once
    assert_contains($r->body, 'class="ticket ');
    assert_contains($r->body, '<strong class="token-num" data-to="1" data-flip>1</strong>');
    assert_contains($r->body, 'class="ticket__perf" aria-hidden="true"');
    assert_contains($r->body, "href=\"ics.php?ref=$ref\"");
    assert_contains($r->body, "href=\"check.php?ref=$ref\"");
    $again = $c->get((string)$done->location); // a reload shows the number at once
    assert_contains($again->body, '<strong class="token-num" data-to="1">1</strong>');
    assert_not_contains($again->body, 'data-flip');
});

test('ics.php returns an RFC 5545 calendar for the new booking', function () use ($base, $demo) {
    $d = day(23);
    $s = sched($demo, $d);
    $c = new Client($base);
    $ref = ref_from(confirm($c, confirm_fields(review($c, (int)$s['id'], $d)->body))->location);
    db()->prepare("UPDATE settings SET svalue = ? WHERE skey = 'address'")->execute(["No. 5, Kandy Road; Kelaniya\\North\nSri Lanka"]);
    try {
        $r = $c->get("ics.php?ref=$ref");
    } finally {
        db()->prepare("UPDATE settings SET svalue = 'Kandy Road, Kelaniya, Sri Lanka' WHERE skey = 'address'")->execute();
    }
    assert_same(200, $r->code);
    assert_same('text/calendar; charset=utf-8', $r->headers['content-type'][0] ?? null);
    assert_contains($r->headers['content-disposition'][0] ?? '', "attachment; filename=\"$ref.ics\"");
    $body = $r->body;
    assert_true(str_starts_with($body, "BEGIN:VCALENDAR\r\n"), 'starts with BEGIN:VCALENDAR');
    assert_true(str_ends_with($body, "END:VCALENDAR\r\n"), 'ends with END:VCALENDAR and CRLF');
    assert_same(0, preg_match("/(?<!\r)\n/", $body), 'every line ends with CRLF');
    assert_not_contains($body, 'i18n-missing');
    foreach (explode("\r\n", rtrim($body, "\r\n")) as $line) assert_true(strlen($line) <= 75, "line over 75 octets: $line");
    $lines = explode("\r\n", preg_replace("/\r\n[ \t]/", '', rtrim($body, "\r\n")));
    $start = strtotime("$d {$s['start_time']}");
    foreach (['VERSION:2.0', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VTIMEZONE', 'TZID:Asia/Colombo', 'BEGIN:STANDARD',
              'TZOFFSETFROM:+0530', 'TZOFFSETTO:+0530', 'END:STANDARD', 'END:VTIMEZONE', 'BEGIN:VEVENT', 'END:VEVENT',
              'DTSTART;TZID=Asia/Colombo:' . date('Ymd\THis', $start),
              'DTEND;TZID=Asia/Colombo:' . date('Ymd\THis', $start + 1800),
              'SUMMARY:Appointment No. 1\, Demo doctor (preview only)',
              'LOCATION:No. 5\, Kandy Road\; Kelaniya\\\\North\nSri Lanka'] as $want) {
        assert_true(in_array($want, $lines, true), "missing line: $want");
    }
    assert_same(1, count(array_keys($lines, 'BEGIN:VTIMEZONE', true)), 'one VTIMEZONE');
    assert_same(1, count(preg_grep('/^PRODID:./', $lines)), 'PRODID');
    assert_same(1, count(preg_grep('/^UID:' . strtolower($ref) . '@[a-z0-9.-]+$/i', $lines)), 'UID ref@host');
    assert_same(1, count(preg_grep('/^DTSTAMP:\d{8}T\d{6}Z$/', $lines)), 'DTSTAMP in UTC');
    assert_same(1, count(preg_grep('/^DESCRIPTION:.*' . preg_quote($ref, '/') . '/', $lines)), 'DESCRIPTION with the reference');
});

test('ics.php folds a long Sinhala summary at 75 octets without splitting a character', function () use ($base, $demo) {
    $long = 'වෛද්‍ය කුමාරසිංහ මුදියන්සේලාගේ සමන්ත ප්‍රියදර්ශන ජයවර්ධන බණ්ඩාරනායක';
    db()->prepare('UPDATE doctors SET name = ? WHERE id = ?')->execute([$long, $demo]);
    try {
        $d = day(24);
        $s = sched($demo, $d);
        $c = new Client($base);
        $ref = ref_from(confirm($c, confirm_fields(review($c, (int)$s['id'], $d)->body))->location);
        $r = $c->get("ics.php?ref=$ref&lang=si");
    } finally {
        db()->prepare("UPDATE doctors SET name = 'Demo doctor (preview only)' WHERE id = ?")->execute([$demo]);
    }
    assert_same(200, $r->code);
    $physical = explode("\r\n", rtrim($r->body, "\r\n"));
    $folded = 0;
    foreach ($physical as $line) {
        assert_true(strlen($line) <= 75, 'line over 75 octets: ' . strlen($line));
        assert_true(mb_check_encoding($line, 'UTF-8'), 'a line splits a UTF-8 character: ' . bin2hex($line));
        if (str_starts_with($line, ' ')) $folded++;
    }
    assert_true($folded >= 2, 'the long summary is folded');
    $summary = in_lang('si', fn() => t('ics.summary', ['n' => 1, 'doctor' => $long]));
    assert_true($summary !== 'ics.summary' && $summary !== t('ics.summary', ['n' => 1, 'doctor' => $long]), 'a Sinhala summary text');
    $unfolded = explode("\r\n", preg_replace("/\r\n[ \t]/", '', rtrim($r->body, "\r\n")));
    assert_true(in_array('SUMMARY:' . strtr($summary, ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\n" => '\n']), $unfolded, true), 'unfolds to the Sinhala summary');
});

test('ics.php sends a visitor without the booking to check.php', function () use ($base, $demo) {
    $d = day(25);
    $s = sched($demo, $d);
    $owner = new Client($base);
    $ref = ref_from(confirm($owner, confirm_fields(review($owner, (int)$s['id'], $d)->body))->location);
    $other = new Client($base);
    foreach (["ics.php?ref=$ref", 'ics.php?ref=FCZZZZZZ', 'ics.php'] as $path) {
        $r = $other->get($path);
        assert_same(302, $r->code, $path);
        assert_true(str_starts_with((string)$r->location, 'check.php'), "$path → " . $r->location);
    }
});

test('My booking finds a booking by reference and phone, asks before cancelling, then cancels', function () use ($base, $demo) {
    $d = day(26);
    $s = sched($demo, $d);
    $owner = new Client($base);
    $ref = ref_from(confirm($owner, confirm_fields(review($owner, (int)$s['id'], $d, ['phone' => '0712223344'])->body))->location);

    $c = new Client($base);
    $page = $c->get('check.php');
    $found = $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => strtolower($ref), 'phone' => '071 222 3344']);
    assert_contains($found->body, $ref);
    assert_contains($found->body, 'Cancel booking');
    $ask = $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => '0712223344', 'action' => 'ask']);
    assert_contains($ask->body, 'Yes, cancel booking');
    assert_contains($ask->body, 'Keep my booking');
    assert_same('booked', rows('SELECT status FROM appointments WHERE ref = ?', [$ref])[0]['status'], 'asking cancels nothing');
    $done = $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => $ref, 'phone' => '0712223344', 'action' => 'cancel']);
    assert_contains($done->body, "Booking $ref is cancelled.");
    assert_not_contains($done->body, 'Cancel booking');
    assert_same('cancelled', rows('SELECT status FROM appointments WHERE ref = ?', [$ref])[0]['status']);
});

/* ---------- Sinhala ---------- */

test('every booking page in Sinhala uses t() strings with no missing keys', function () use ($base, $demo) {
    $d = day(27);
    $s = sched($demo, $d);
    $c = new Client($base);
    $one = $c->get("book.php?doctor=$demo&lang=si");
    $two = $c->get("book.php?schedule={$s['id']}&date=$d");
    $bad = review($c, (int)$s['id'], $d, ['phone' => '123']);
    $three = review($c, (int)$s['id'], $d);
    $done = confirm($c, confirm_fields($three->body));
    $ref = ref_from($done->location);
    $conf = $c->get((string)$done->location);
    $check = $c->get('check.php');
    $pages = ['step 1' => $one, 'step 2' => $two, 'step 2 error' => $bad, 'step 3' => $three, 'confirmation' => $conf, 'my booking' => $check];
    foreach ($pages as $name => $r) {
        assert_same(200, $r->code, $name);
        assert_not_contains($r->body, 'i18n-missing');
        assert_contains($r->body, '<html lang="si">');
    }
    assert_same('ඔබේ විස්තර', current_step($two->body));
    $phoneError = in_lang('si', fn() => t('book.err_phone'));
    assert_contains($bad->body, e($phoneError));
    assert_not_contains($bad->body, 'Enter a 10-digit mobile number');
    foreach (['Review booking', 'Confirm booking', 'Edit details', 'Add to calendar', e("You're booked"), 'Estimated time'] as $en) {
        foreach ($pages as $name => $r) assert_not_contains($r->body, $en);
    }
    assert_contains($conf->body, $ref);
});

test('the cancellation text does not say "Call" when the hospital has no phone number', function () {
    // the cancellation in the My booking test above ran with no hospital phone set
    $m = rows("SELECT message FROM sms_log WHERE kind = 'patient_cancelled'");
    assert_true(count($m) >= 1, 'a cancellation text was logged');
    foreach ($m as $r) {
        assert_contains($r['message'], 'has been cancelled. - ');
        assert_true(!str_contains($r['message'], 'Call'), 'no call instruction');
    }
});

<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins today's booking behaviour: no double numbers under load, the online booking journey, walk-in doctors.
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

$seed = seed_sample_data(db());
$demo = $seed['demo_doctor_id'];
// The sample data books the next few days; these dates are further out so they start empty
$raceDate = date('Y-m-d', strtotime('+10 days'));
$onlineDate = date('Y-m-d', strtotime('+5 days'));

/** Rows on a new connection: this process's own can show the data from before the web server wrote */
function rows(string $sql, array $params = []): array
{
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function demo_schedule(int $doctorId, string $date): array
{
    $st = db()->prepare('SELECT * FROM schedules WHERE doctor_id = ? AND weekday = ?');
    $st->execute([$doctorId, (int)date('w', strtotime($date))]);
    return $st->fetch();
}

test('32 simultaneous bookings on a 25-place session give exactly 25 bookings numbered 1 to 25', function () use ($demo, $raceDate) {
    $sch = demo_schedule($demo, $raceDate);
    db()->prepare('UPDATE schedules SET max_patients = 25 WHERE id = ?')->execute([$sch['id']]);
    assert_same(0, booked_count((int)$sch['id'], $raceDate), 'session starts empty');

    $procs = [];
    for ($i = 1; $i <= 32; $i++) {
        $procs[$i] = proc_open([PHP_BINARY, __DIR__ . '/fixtures/book_once.php', (string)$sch['id'], $raceDate, (string)$i],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__));
        $procs[$i] = [$procs[$i], $pipes];
    }
    $results = [];
    foreach ($procs as $i => [$proc, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($proc);
        $results[$i] = json_decode(trim($out), true);
        assert_true(is_array($results[$i]), "process $i printed no result: $out $err");
    }

    $ok = array_filter($results, fn($r) => $r['ok']);
    assert_same(25, count($ok), 'successful bookings');
    foreach ($results as $r) {
        if (!$r['ok']) assert_same('This session just filled up. Pick another session.', $r['error']);
    }
    $numbers = array_column($ok, 'number');
    sort($numbers);
    assert_same(range(1, 25), $numbers, 'numbers handed out');

    $stored = rows('SELECT number FROM appointments WHERE schedule_id = ? AND appt_date = ? ORDER BY number', [$sch['id'], $raceDate]);
    assert_same(range(1, 25), array_map(fn($r) => (int)$r['number'], $stored), 'rows stored');
});

test('online booking, then checking and cancelling it with the reference and phone', function () use ($demo, $onlineDate) {
    $sch = demo_schedule($demo, $onlineDate);
    $c = new Client(start_server());
    $path = "book.php?schedule={$sch['id']}&date=$onlineDate";

    // Two steps since the redesign (ruling R2): action=review shows the summary, action=confirm books
    $form = $c->get($path);
    assert_same(200, $form->code);
    assert_contains($form->body, 'Review booking');
    $review = $c->post($path, ['csrf' => $form->csrf(), 'patient_name' => 'Regression Patient', 'phone' => '0771234567', 'agree' => '1', 'action' => 'review']);
    assert_same(200, $review->code);
    assert_contains($review->body, 'Confirm booking');
    assert_same(0, (int)rows('SELECT COUNT(*) AS n FROM appointments WHERE schedule_id = ? AND appt_date = ?', [$sch['id'], $onlineDate])[0]['n'], 'review books nothing');
    assert_true((bool)preg_match('/name="token" value="([a-f0-9]{64})"/', $review->body, $tok), 'confirm token on the review page');
    $r = $c->post($path, ['csrf' => $form->csrf(), 'schedule' => (string)$sch['id'], 'date' => $onlineDate, 'patient_name' => 'Regression Patient',
        'phone' => '0771234567', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => '', 'agree' => '1', 'token' => $tok[1], 'action' => 'confirm']);
    assert_same(302, $r->code);
    assert_true((bool)preg_match('/^booking\.php\?ref=(FC[A-Z0-9]{6})&new=1$/', (string)$r->location, $m), 'redirect to the confirmation: ' . $r->location);
    $ref = $m[1];

    $row = rows('SELECT * FROM appointments WHERE ref = ?', [$ref])[0];
    assert_same('Regression Patient', $row['patient_name']);
    assert_same('0771234567', $row['phone']);
    assert_same('booked', $row['status']);
    assert_same('online', $row['source']);
    assert_same(1, (int)$row['number']);

    $conf = $c->get((string)$r->location);
    assert_same(200, $conf->code);
    assert_contains($conf->body, e("You're booked"));
    assert_contains($conf->body, $ref);

    // A different visitor (no session) must give the right phone number
    $other = new Client(start_server());
    $lookup = $other->get('check.php');
    $wrong = $other->post('check.php', ['csrf' => $lookup->csrf(), 'ref' => $ref, 'phone' => '0779999999']);
    assert_contains($wrong->body, 'No booking matches that reference and mobile number.');
    assert_not_contains($wrong->body, 'Cancel booking');

    $found = $other->post('check.php', ['csrf' => $lookup->csrf(), 'ref' => $ref, 'phone' => '077 123 4567']);
    assert_contains($found->body, $ref);
    assert_contains($found->body, 'Regression Patient');
    assert_contains($found->body, 'Cancel booking');

    $cancel = $other->post('check.php', ['csrf' => $lookup->csrf(), 'ref' => $ref, 'phone' => '0771234567', 'action' => 'cancel']);
    assert_contains($cancel->body, "Booking $ref is cancelled.");
    assert_not_contains($cancel->body, 'Cancel booking');
    assert_same('cancelled', rows('SELECT status FROM appointments WHERE ref = ?', [$ref])[0]['status']);
});

test('a second POST with the same token still takes the used-token path', function () use ($demo) {
    $date = date('Y-m-d', strtotime('+12 days'));
    $sch = demo_schedule($demo, $date);
    $c = new Client(start_server());
    $path = "book.php?schedule={$sch['id']}&date=$date";
    $form = $c->get($path);
    $fields = ['csrf' => $form->csrf(), 'schedule' => (string)$sch['id'], 'date' => $date, 'patient_name' => 'Twice Patient',
        'phone' => '0779876543', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => '', 'agree' => '1'];
    $review = $c->post($path, $fields + ['action' => 'review']);
    assert_true((bool)preg_match('/name="token" value="([a-f0-9]{64})"/', $review->body, $tok), 'confirm token on the review page');
    $first = $c->post($path, $fields + ['token' => $tok[1], 'action' => 'confirm']);
    assert_same(302, $first->code);
    $second = $c->post($path, $fields + ['token' => $tok[1], 'action' => 'confirm']);
    assert_same(302, $second->code);
    assert_same($first->location, $second->location, 'the second confirm goes to the booking already made');
    assert_same(1, (int)rows("SELECT COUNT(*) AS n FROM appointments WHERE schedule_id = ? AND appt_date = ? AND phone = '0779876543'", [$sch['id'], $date])[0]['n'], 'one appointment row');
});

test('check.php says no booking matches for a made-up reference', function () {
    $c = new Client(start_server());
    $page = $c->get('check.php');
    $r = $c->post('check.php', ['csrf' => $page->csrf(), 'ref' => 'FCZZZZZZ', 'phone' => '0771234567']);
    assert_contains($r->body, 'No booking matches that reference and mobile number. Check both and try again.');
});

test('a walk-in (OPD) doctor cannot be booked', function () {
    $gamage = db()->query("SELECT id FROM doctors WHERE name = 'Dr. V.P. Gamage'")->fetchColumn();
    assert_true((bool)$gamage, 'OPD doctor exists');
    $sch = db()->query("SELECT * FROM schedules WHERE doctor_id = $gamage AND weekday = " . (int)date('w', strtotime('+3 days')))->fetch();
    $date = date('Y-m-d', strtotime('+3 days'));
    $before = (int)rows('SELECT COUNT(*) AS n FROM appointments')[0]['n'];

    $res = book_appointment((int)$sch['id'], $date, ['name' => 'Walker', 'phone' => '0771234567', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => ''], 'online');
    assert_same(false, $res['ok']);
    assert_contains($res['error'], 'walk in');

    $page = (new Client(start_server()))->get("book.php?schedule={$sch['id']}&date=$date");
    assert_contains($page->body, 'This is an OPD doctor. No booking is needed: just walk in during duty hours.');
    assert_same($before, (int)rows('SELECT COUNT(*) AS n FROM appointments')[0]['n'], 'nothing was booked');
});

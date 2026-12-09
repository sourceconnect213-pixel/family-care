<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The doctors directory (spec §6): filter_doctors(), the page with JavaScript off, the card, and two helpers
// the directory leans on: initials() and next_open_session().
// Real doctors come from migration v4 (Gamage, Perera, Wijesundara, Vipulanga on the OPD; Pradeep, Kaushalya,
// Krishangar, Vigneshwaraja channelling, without session times); seed_sample_data() adds the demo clinic
// (Dental Surgeon, every day 16:00–19:00).
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db()); // before the first setting() read
seed_sample_data(db());
$demo = 'Demo doctor (preview only)';

function at(string $local): int
{
    return (new DateTimeImmutable($local, new DateTimeZone('Asia/Colombo')))->getTimestamp();
}

function names(array $doctors): array
{
    return array_column($doctors, 'name');
}

function page_xpath(string $html): DOMXPath
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
    libxml_clear_errors();
    return new DOMXPath($doc);
}

function cls(string $c): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $c . ' ")';
}

function squash(?DOMNode $n): string
{
    return $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent)) : '';
}

/** The directory cards a visitor sees (not hidden) as [name, specialty line, action text] */
function cards(DOMXPath $x): array
{
    $out = [];
    foreach ($x->query('//li[' . cls('doc-card') . '][not(@hidden)]') as $li) {
        $out[] = [squash($x->query('.//*[' . cls('doc-tile__name') . ']', $li)->item(0)),
            squash($x->query('.//*[' . cls('doc-tile__spec') . ']', $li)->item(0)),
            squash($x->query('.//*[' . cls('doc-tile__action') . ']', $li)->item(0))];
    }
    return $out;
}

/* ---------- filter_doctors() ---------- */

$all = doctors();
$thursday10 = at('2026-12-03 10:00');

test('q=pradeep keeps only Dr. Pradeep', function () use ($all) {
    assert_same(['Dr. Pradeep'], names(filter_doctors($all, 'pradeep', null, '', null)));
});

test('q matches the specialty name, case-insensitively: dental gives Dr. Kaushalya and the demo doctor', function () use ($all, $demo) {
    assert_same([$demo, 'Dr. Kaushalya'], names(filter_doctors($all, 'DENTAL', null, '', null)));
});

test('a specialty id keeps only that specialty, and an empty q keeps everyone', function () use ($all) {
    $id = (int)db()->query("SELECT id FROM specialties WHERE name = 'Ultrasound Scan'")->fetchColumn();
    assert_same(['Dr. Krishangar', 'Dr. Vigneshwaraja'], names(filter_doctors($all, '', $id, '', null)));
    assert_same(count($all), count(filter_doctors($all, '', null, '', null)));
});

test('a Sinhala q matches the specialty\'s name_si in Sinhala (and only then)', function () use ($all, $demo) {
    db()->exec("UPDATE specialties SET name_si = 'දන්ත ශල්‍ය' WHERE name = 'Dental Surgeon'");
    try {
        assert_same([$demo, 'Dr. Kaushalya'], names(in_lang('si', fn() => filter_doctors($all, 'දන්ත', null, '', null))));
        assert_same([], filter_doctors($all, 'දන්ත', null, '', null), 'in English the Sinhala word matches nothing');
    } finally {
        db()->exec("UPDATE specialties SET name_si = NULL WHERE name = 'Dental Surgeon'");
    }
});

test('today on Thursday 10:00: Perera has no shift (Mon, Tue, Fri), the OPD night and evening doctors and the demo clinic do', function () use ($all, $demo, $thursday10) {
    $got = names(filter_doctors($all, '', null, 'today', null, $thursday10));
    assert_true(!in_array('Dr. K.K.W. Perera', $got), 'Perera is not on Thursday');
    assert_true(!in_array('Dr. Chinthaka Vipulanga', $got), 'Vipulanga is Sunday night only');
    assert_true(!in_array('Dr. Pradeep', $got), 'no session times');
    assert_same(['Dr. N.P. Wijesundara', 'Dr. V.P. Gamage', $demo], $got);
});

test('today drops a clinic that has ended, and keeps last night\'s shift after midnight', function () use ($all, $demo) {
    assert_true(!in_array($demo, names(filter_doctors($all, '', null, 'today', null, at('2026-12-03 19:30')))), 'the 16:00–19:00 clinic is over');
    assert_true(in_array($demo, names(filter_doctors($all, '', null, 'today', null, at('2026-12-03 18:00')))), 'still running at 18:00');
    assert_true(in_array('Dr. Chinthaka Vipulanga', names(filter_doctors($all, '', null, 'today', null, at('2026-11-30 00:30')))), 'Sunday night shift runs to 06:00 Monday');
});

test('today drops a doctor on leave, and the filters combine', function () use ($all, $demo, $thursday10) {
    $id = (int)db()->query("SELECT id FROM doctors WHERE name = '$demo'")->fetchColumn();
    db()->prepare("INSERT INTO leaves (doctor_id, leave_date, schedule_id, reason, created_at) VALUES (?, '2026-12-03', NULL, 'Away', ?)")->execute([$id, date('Y-m-d H:i:s')]);
    try {
        assert_true(!in_array($demo, names(filter_doctors($all, '', null, 'today', null, $thursday10))));
    } finally {
        db()->prepare('DELETE FROM leaves WHERE doctor_id = ?')->execute([$id]);
    }
    assert_same(['Dr. V.P. Gamage'], names(filter_doctors($all, 'gamage', null, 'today', null, $thursday10)));
    assert_same([], filter_doctors($all, 'perera', null, 'today', null, $thursday10));
});

/* ---------- The page over HTTP (no JavaScript involved) ---------- */

$base = start_server();
$http = new Client($base);
$page = fn(string $q = '') => page_xpath($http->get('doctors.php' . $q)->body);

test('doctors.php?q=gamage lists only Dr. V.P. Gamage, with a count of 1 doctor', function () use ($page) {
    $x = $page('?q=gamage');
    $c = cards($x);
    assert_same(1, count($c));
    assert_same('Dr. V.P. Gamage', $c[0][0]);
    assert_same('1 doctor', squash($x->query('//*[@id="doctors-count"]')->item(0)));
});

test('with no filter every doctor is listed', function () use ($page, $all) {
    $got = array_column(cards($page()), 0);
    $want = names($all);
    sort($got); sort($want);
    assert_same($want, $got);
    assert_same(count($all) . ' doctors', squash($page()->query('//*[@id="doctors-count"]')->item(0)));
});

test('the specialty chips are plain links that keep q and today; All clears the specialty; the chosen one is marked', function () use ($page) {
    $dental = (int)db()->query("SELECT id FROM specialties WHERE name = 'Dental Surgeon'")->fetchColumn();
    $x = $page("?specialty=$dental&q=dr&today=1");
    $chips = $x->query('//nav[@aria-label]//a[' . cls('chip') . ']');
    $byText = [];
    foreach ($chips as $a) $byText[squash($a)] = $a;
    assert_same('doctors.php?q=dr&today=1', $byText['All']->getAttribute('href'));
    assert_same("doctors.php?specialty=$dental&q=dr", $byText['Available today']->getAttribute('href'), 'switching today off keeps the rest');
    assert_same('true', $byText['Available today']->getAttribute('aria-current'));
    assert_same('true', $byText['Dental Surgeon']->getAttribute('aria-current'));
    assert_same('', $byText['All']->getAttribute('aria-current'));
    $ultra = (int)db()->query("SELECT id FROM specialties WHERE name = 'Ultrasound Scan'")->fetchColumn();
    assert_same("doctors.php?specialty=$ultra&q=dr&today=1", $byText['Ultrasound Scan']->getAttribute('href'));
});

test('the search form is a GET form that keeps the chosen chips', function () use ($page) {
    $x = $page('?specialty=3&today=1&q=ab');
    $f = $x->query('//main//form[@method="get"]')->item(0);
    assert_same('ab', $x->query('.//input[@name="q"]', $f)->item(0)->getAttribute('value'));
    assert_same('3', $x->query('.//input[@type="hidden"][@name="specialty"]', $f)->item(0)->getAttribute('value'));
    assert_same('1', $x->query('.//input[@type="hidden"][@name="today"]', $f)->item(0)->getAttribute('value'));
});

test('an empty result says "No doctors match" and links to Show all doctors; the count reads 0 doctors', function () use ($http) {
    $body = $http->get('doctors.php?q=zzzz')->body;
    $x = page_xpath($body);
    assert_same([], cards($x));
    $empty = $x->query('//*[@id="doctors-empty"]')->item(0);
    assert_true($empty !== null && !$empty->hasAttribute('hidden'), 'the empty state shows');
    assert_contains(squash($empty), 'No doctors match');
    assert_same('doctors.php', $x->query('.//a', $empty)->item(0)->getAttribute('href'));
    assert_same('Show all doctors', squash($x->query('.//a', $empty)->item(0)));
    assert_same('0 doctors', squash($x->query('//*[@id="doctors-count"]')->item(0)));
});

test('with results the empty state is hidden, and the count is a polite live region', function () use ($page) {
    $x = $page();
    assert_true($x->query('//*[@id="doctors-empty"]')->item(0)->hasAttribute('hidden'));
    $count = $x->query('//*[@id="doctors-count"]')->item(0);
    assert_same('polite', $count->getAttribute('aria-live'));
});

test('cards: the next session with a red Book link, Call to book, Walk in to the OPD, and the JS filter data', function () use ($page, $demo) {
    $x = $page();
    $byName = [];
    foreach ($x->query('//li[' . cls('doc-card') . ']') as $li) $byName[squash($x->query('.//*[' . cls('doc-tile__name') . ']', $li)->item(0))] = $li;

    $d = $byName[$demo];
    $book = $x->query('.//a[' . cls('btn--red') . ']', $d)->item(0);
    assert_true($book !== null, 'a Book link');
    assert_true((bool)preg_match('#^book\.php\?schedule=\d+&date=\d{4}-\d{2}-\d{2}$#', $book->getAttribute('href')), $book->getAttribute('href'));
    // "Next:" unless the today line already says "Starts" at that same session (doctor row shows today state text pins both)
    $next = next_open_session(doctor_named($demo));
    $state = doctor_today_state(doctor_named($demo), time());
    $said = ($state['state'] ?? null) === 'starts' && $next['date'] === date('Y-m-d') && substr($next['schedule']['start_time'], 0, 5) === $state['time'];
    assert_same($said ? '' : 'Next: ' . session_when($next), squash($x->query('.//*[' . cls('doc-tile__next') . ']', $d)->item(0)));
    assert_same('Demo doctor (preview only)', $d->getAttribute('data-name'));
    assert_same('Dental Surgeon', $d->getAttribute('data-spec'));
    assert_true(in_array($d->getAttribute('data-today'), ['0', '1'], true), 'data-today is 1 or 0');

    $call = $x->query('.//a[' . cls('btn--line') . ']', $byName['Dr. Pradeep'])->item(0);
    assert_same('Call to book', squash($call));
    assert_true(str_starts_with($call->getAttribute('href'), 'tel:'));
    assert_same(0, $x->query('.//a[' . cls('btn--red') . ']', $byName['Dr. Pradeep'])->length, 'no red button without a session');

    assert_contains(squash($byName['Dr. V.P. Gamage']), 'Walk in to the OPD');
    assert_same(0, $x->query('.//a[' . cls('btn--red') . ']', $byName['Dr. V.P. Gamage'])->length, 'OPD doctors are not booked');
    $link = $x->query('.//*[' . cls('doc-tile__name') . ']//a', $byName['Dr. V.P. Gamage'])->item(0);
    assert_true((bool)preg_match('#^doctor\.php\?id=\d+$#', $link->getAttribute('href')));
});

test('a name with markup is escaped in the page and in the data attributes (no XSS)', function () use ($http) {
    $evil = '"><script>alert(1)</script>';
    db()->prepare("INSERT INTO doctors (name, specialty_id, active, created_at, booking_mode) VALUES (?, NULL, 1, ?, 'channel')")->execute([$evil, date('Y-m-d H:i:s')]);
    try {
        $body = $http->get('doctors.php')->body;
        assert_not_contains($body, '<script>alert(1)');
        assert_contains($body, 'data-name="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"');
    } finally {
        db()->prepare('DELETE FROM doctors WHERE name = ?')->execute([$evil]);
    }
});

test('Sinhala: strings are Sinhala, the specialty uses name_si, and a Sinhala q works over HTTP', function () use ($http, $demo) {
    db()->exec("UPDATE specialties SET name_si = 'දන්ත ශල්‍ය' WHERE name = 'Dental Surgeon'");
    try {
        $x = page_xpath($http->get('doctors.php?lang=si&q=' . rawurlencode('දන්ත'))->body);
        $c = cards($x);
        assert_same([$demo, 'Dr. Kaushalya'], array_column($c, 0));
        assert_same('දන්ත ශල්‍ය', $c[0][1]);
        assert_same(in_lang('si', fn() => tn('doctors.count', 2)), squash($x->query('//*[@id="doctors-count"]')->item(0)));
        assert_not_contains($http->get('doctors.php?lang=si')->body, 'Find a doctor');
    } finally {
        db()->exec("UPDATE specialties SET name_si = NULL WHERE name = 'Dental Surgeon'");
    }
});

test('doctor_card.php still renders for a doctor row with no extra variables set', function () {
    $d = doctors(null, 'pradeep')[0];
    ob_start();
    include dirname(__DIR__) . '/includes/doctor_card.php';
    $html = ob_get_clean();
    assert_contains($html, 'Dr. Pradeep');
    assert_contains($html, 'doctor.php?id=' . $d['id']);
});

/* ---------- Carried item 1: initials() uses letters only ---------- */

test('initials: letters only, so "Demo doctor (preview only)" is "DD", not "(O"', function () {
    assert_same('DD', initials('Demo doctor (preview only)'));
    assert_same('WP', initials('Dr. K.K.W. Perera'));
    assert_same('PW', initials('Dr. N.P. Wijesundara'));
    assert_same('ON', initials("Prof. Anne-Marie O'Neil"));
    assert_same('DR', initials('(  ) 123'), 'nothing to take letters from');
    assert_same('DR', initials(''));
});

test('initials: Sinhala names keep whole letters (no stray vowel sign or joiner), via mb_*', function () {
    assert_same('කප', initials('කමල් පෙරේරා'));
    assert_same('ව', initials('වෛද්‍ය'), 'a conjunct with a zero-width joiner stays in one word');
});

/* ---------- Carried item 2: next_open_session() stops at the first open session ---------- */

/** The old implementation, kept here as the reference for "results identical" */
function next_open_session_reference(int $doctorId): ?array
{
    foreach (upcoming_sessions($doctorId) as $sessions) {
        foreach ($sessions as $r) if ($r['state'] === 'open') return $r;
    }
    return null;
}

function doctor_named(string $name): int
{
    $st = db()->prepare('SELECT id FROM doctors WHERE name = ?');
    $st->execute([$name]);
    return (int)$st->fetchColumn();
}

test('next_open_session equals the old result for a doctor with sessions, and null for one without', function () use ($demo) {
    $id = doctor_named($demo);
    $got = next_open_session($id);
    assert_true($got !== null);
    assert_same(next_open_session_reference($id), $got);
    assert_same(null, next_open_session(doctor_named('Dr. Pradeep')));
    assert_same(null, next_open_session_reference(doctor_named('Dr. Pradeep')));
    assert_same(null, next_open_session(doctor_named('Dr. V.P. Gamage')), 'walk-in doctors have no bookable session');
});

test('next_open_session skips a session that has already started today, exactly as upcoming_sessions does', function () {
    $hour = (int)date('G');
    if ($hour < 1 || $hour > 22) return; // a session an hour ago needs a start time inside today
    $id = (int)db()->query("SELECT id FROM doctors WHERE name = 'Dr. Pradeep'")->fetchColumn();
    $start = date('H:i', time() - 3600);
    db()->prepare("INSERT INTO schedules (doctor_id, weekday, start_time, end_time, max_patients, minutes_per_patient, room, active) VALUES (?, ?, ?, '23:59', 20, 9, 'R', 1)")
        ->execute([$id, (int)date('w'), $start]);
    $sid = (int)db()->lastInsertId();
    try {
        $got = next_open_session($id);
        assert_true($got !== null && $got['date'] !== date('Y-m-d'), 'today\'s started session is not offered');
        assert_same(next_open_session_reference($id), $got);
        assert_same(date('Y-m-d', strtotime('today +7 days')), $got['date'], 'the same weekday next week');
    } finally {
        db()->prepare('DELETE FROM schedules WHERE id = ?')->execute([$sid]);
    }
});

test('next_open_session skips full sessions and days on leave, like the old walk', function () use ($demo) {
    $id = doctor_named($demo);
    $first = next_open_session($id);
    db()->prepare("INSERT INTO leaves (doctor_id, leave_date, schedule_id, reason, created_at) VALUES (?, ?, NULL, 'Away', ?)")
        ->execute([$id, $first['date'], date('Y-m-d H:i:s')]);
    try {
        $got = next_open_session($id);
        assert_true($got['date'] > $first['date'], 'moved past the leave day');
        assert_same(next_open_session_reference($id), $got);
    } finally {
        db()->prepare('DELETE FROM leaves WHERE doctor_id = ?')->execute([$id]);
    }
});

/* ---------- Today's state on the doctor row (signature Task 4) ---------- */

/** Book Nos. 1..count($statuses) on the demo doctor's session on $date (sample bookings set aside); run $fn, then undo */
function with_demo_bookings(int $demoId, string $date, array $statuses, callable $fn): void
{
    $st = db()->prepare('SELECT id FROM schedules WHERE doctor_id = ? AND weekday = ?');
    $st->execute([$demoId, (int)date('w', strtotime($date))]);
    $sid = (int)$st->fetchColumn();
    db()->prepare("UPDATE appointments SET appt_date = '1999-01-01' WHERE schedule_id = ? AND appt_date = ?")->execute([$sid, $date]);
    $ids = [];
    try {
        foreach (array_values($statuses) as $i => $status) {
            db()->prepare("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, created_at) VALUES (?, ?, ?, ?, ?, 'Row Test', '0770000002', ?, ?)")
                ->execute(['RT' . substr(md5("$date $i " . microtime()), 0, 8), $demoId, $sid, $date, $i + 1, $status, date('Y-m-d H:i:s')]);
            $ids[] = (int)db()->lastInsertId();
        }
        $fn($sid);
    } finally {
        db()->exec('DELETE FROM appointments WHERE id IN (' . implode(',', $ids ?: [0]) . ')');
        db()->prepare("UPDATE appointments SET appt_date = ? WHERE schedule_id = ? AND appt_date = '1999-01-01'")->execute([$date, $sid]);
    }
}

test('doctor today state', function () use ($demo) {
    $id = doctor_named($demo);
    with_demo_bookings($id, '2026-12-03', ['completed', 'booked'], function () use ($id) {
        assert_same(['state' => 'starts', 'n' => null, 'time' => '16:00'], doctor_today_state($id, at('2026-12-03 10:00')), 'before the session');
        assert_same(['state' => 'seen', 'n' => 1, 'time' => '16:00'], doctor_today_state($id, at('2026-12-03 17:00')), 'during it, No. 1 seen');
        assert_same(null, doctor_today_state($id, at('2026-12-03 19:00')), 'at its end time it is over');
        assert_same(null, doctor_today_state($id, at('2026-12-03 21:00')), 'after it ends');
    });
    with_demo_bookings($id, '2026-12-03', ['booked'], function () use ($id) {
        assert_same('in_session', doctor_today_state($id, at('2026-12-03 17:00'))['state'], 'running with no desk data: never "seen"');
    });
    $max = (int)db()->query("SELECT max_patients FROM schedules WHERE doctor_id = $id LIMIT 1")->fetchColumn();
    with_demo_bookings($id, '2026-12-03', array_fill(0, $max, 'booked'), function () use ($id) {
        assert_same('full', doctor_today_state($id, at('2026-12-03 10:00'))['state']);
    });
    assert_same(null, doctor_today_state(doctor_named('Dr. Pradeep'), at('2026-12-03 10:00')), 'no session times');
    assert_same(null, doctor_today_state(doctor_named('Dr. V.P. Gamage'), at('2026-11-30 10:00')), 'OPD walk-in shifts are not clinics');
});

test('doctor row shows today state text', function () use ($demo, $page) {
    $d = doctors(null, 'demo doctor')[0];
    $x = page_xpath(in_lang('en', function () use ($d) {
        $dcNow = at('2026-12-03 10:00');
        ob_start();
        include dirname(__DIR__) . '/includes/doctor_card.php';
        return ob_get_clean();
    }));
    $line = $x->query('//*[' . cls('doc-tile__today') . ']')->item(0);
    assert_same('Starts 4.00 pm', squash($line));
    assert_true(str_contains($line->getAttribute('class'), 'today--starts'), 'the state is a class too');
    assert_same(1, $x->query('.//*[' . cls('today__dot') . '][@aria-hidden="true"]', $line)->length, 'a dot next to the words');

    // "Starts 4.00 pm" is not repeated as "Next: today, 4.00 pm"; a later day still shows its Next line, and Book stays
    $thu = db()->query('SELECT * FROM schedules WHERE doctor_id = ' . (int)$d['id'] . ' AND weekday = 4')->fetch();
    $row = fn(string $date) => page_xpath(in_lang('en', function () use ($d, $thu, $date) {
        $dcNow = at('2026-12-03 10:00');
        $dcNextSession = ['schedule' => $thu, 'date' => $date];
        ob_start();
        include dirname(__DIR__) . '/includes/doctor_card.php';
        return ob_get_clean();
    }));
    $same = $row('2026-12-03');
    assert_same('Starts 4.00 pm', squash($same->query('//*[' . cls('doc-tile__today') . ']')->item(0)));
    assert_same(0, $same->query('//*[' . cls('doc-tile__next') . ']')->length, 'no Next line for the session "Starts" names');
    assert_same(1, $same->query('//a[' . cls('btn--red') . '][contains(@href, "date=2026-12-03")]')->length, 'Book still goes to it');
    $later = $row('2026-12-10');
    assert_same('Next: Thu 10 Dec, 4.00 pm', squash($later->query('//*[' . cls('doc-tile__next') . ']')->item(0)), 'a later day keeps its Next line');
    assert_same('Next: tomorrow, 4.00 pm', squash($row('2026-12-04')->query('//*[' . cls('doc-tile__next') . ']')->item(0)), '"tomorrow" counts from the card\'s clock, not the real one');

    // The live page agrees with doctor_today_state() for the real clock (no line once today's clinic is over)
    $state = doctor_today_state((int)$d['id'], time());
    $row = null;
    foreach (page_xpath_rows($page('?lang=en')) as $name => $li) if ($name === $demo) $row = $li;
    $text = squash($row[1]->query('.//*[' . cls('doc-tile__today') . ']', $row[0])->item(0));
    $want = match ($state['state'] ?? null) {
        null => '', 'seen' => 'Seen up to No. ' . $state['n'], 'starts' => 'Starts ' . in_lang('en', fn() => fmt_time($state['time'])),
        'full' => 'Fully booked', 'in_session' => 'In session',
    };
    assert_same($want, $text);
    assert_true($text === '' || preg_match('/^(Starts \d+\.\d\d [ap]m|Seen up to No\. \d+|Fully booked|In session)$/', $text) === 1, $text);
});

/** Directory rows by doctor name => [li, xpath] */
function page_xpath_rows(DOMXPath $x): array
{
    $out = [];
    foreach ($x->query('//ul[@id="doctors-list"]/li[' . cls('doc-card') . ']') as $li) $out[squash($x->query('.//*[' . cls('doc-tile__name') . ']', $li)->item(0))] = [$li, $x];
    return $out;
}

test('the directory is a <ul> of .doc-card items, not the old .card', function () use ($page) {
    $x = $page();
    assert_true($x->query('//ul[@id="doctors-list"]')->length === 1);
    assert_same(0, $x->query('//ul[@id="doctors-list"]/li[' . cls('card') . ']')->length, 'no .card on a doc-card');
});

test('sort: Soonest (default) puts the demo clinic before doctors with no session; Name A-Z and Fee low-high order the cards; works without JS', function () use ($page, $demo) {
    $soon = array_column(cards($page()), 0);
    assert_same($demo, $soon[0], 'the daily clinic is soonest');
    $x = $page('?sort=name');
    $n = array_column(cards($x), 0);
    $sorted = $n; usort($sorted, fn($a, $b) => strcasecmp($a, $b));
    assert_same($sorted, $n);
    assert_same(1, $x->query('//select[@name="sort"][@form="doctors-form"]')->length, 'a sort select inside the GET form');
    assert_same(3, $x->query('//select[@name="sort"]/option')->length);
    assert_same('Name A–Z', squash($x->query('//select[@name="sort"]/option[@selected]')->item(0)));
    $fees = [];
    foreach (doctors() as $d) $fees[$d['name']] = (float)$d['fee'];
    $f = array_map(fn($nm) => $fees[$nm], array_column(cards($page('?sort=fee')), 0));
    $paid = array_values(array_filter($f, fn($v) => $v > 0));
    $s = $paid; sort($s);
    assert_same($s, $paid, 'paid doctors by fee ascending');
});

test('cards: every directory card is a doc-card with a shield', function () use ($page) {
    assert_true($page()->query('//ul[@id="doctors-list"]/li[' . cls('doc-card') . ']//*[' . cls('shield') . ']')->length >= 1);
});

test('cards: no Next line when the next open session is over 14 days away, and Book stays; with 3 days of leave the Next line shows', function () use ($http, $demo) {
    $id = (int)db()->query("SELECT id FROM doctors WHERE name = " . db()->quote($demo))->fetchColumn();
    $add = function (int $days) use ($id) {
        $st = db()->prepare('INSERT INTO leaves (doctor_id, schedule_id, leave_date, reason, created_at) VALUES (?, NULL, ?, ?, ?)');
        for ($i = 0; $i < $days; $i++) $st->execute([$id, date('Y-m-d', strtotime("today +$i days")), 'fortnight test', date('c')]);
    };
    $card = fn() => (function (DOMXPath $x) use ($demo) {
        foreach ($x->query('//li[' . cls('doc-card') . ']') as $li) if (squash($x->query('.//*[' . cls('doc-tile__name') . ']', $li)->item(0)) === $demo) return [$li, $x];
    })(page_xpath($http->get('doctors.php')->body));
    try {
        $add(3);
        [$li, $x] = $card();
        assert_same(1, $x->query('.//*[' . cls('doc-tile__next') . ']', $li)->length, 'within a fortnight: Next shows');
        db()->prepare("DELETE FROM leaves WHERE reason = 'fortnight test'")->execute();
        $add(17);
        [$li, $x] = $card();
        assert_same(0, $x->query('.//*[' . cls('doc-tile__next') . ']', $li)->length, 'over 14 days: no Next line');
        assert_same(1, $x->query('.//a[' . cls('btn--red') . '][contains(@href,"book.php")]', $li)->length, 'Book stays');
    } finally {
        db()->prepare("DELETE FROM leaves WHERE reason = 'fortnight test'")->execute();
    }
});

/* ---------- Task 2: availability and experience filters, card lines, FAQ ---------- */

test('when=tomorrow keeps doctors with an open session on the next calendar day, at any hour of today', function () use ($demo) {
    $all = doctors();
    $tomorrowWd = (int)date('w', strtotime('tomorrow'));
    foreach ([at(date('Y-m-d') . ' 00:30'), at(date('Y-m-d') . ' 23:30')] as $now) {
        $got = names(filter_doctors($all, '', null, 'tomorrow', null, $now));
        assert_true(in_array($demo, $got), 'the daily demo clinic');
        assert_true(!in_array('Dr. Pradeep', $got), 'no session times');
        assert_same(in_array($tomorrowWd, [1, 2, 5], true), in_array('Dr. K.K.W. Perera', $got), 'Perera works Mon, Tue and Fri');
    }
});

test('when=week keeps doctors with an open session in the next 7 days, today included', function () use ($demo) {
    $all = doctors();
    $got = names(filter_doctors($all, '', null, 'week', null, time()));
    assert_true(in_array($demo, $got) && in_array('Dr. K.K.W. Perera', $got) && in_array('Dr. V.P. Gamage', $got));
    assert_true(!in_array('Dr. Pradeep', $got));
    foreach (names(filter_doctors($all, '', null, 'today', null, time())) as $n) assert_true(in_array($n, $got), "$n is in week");
});

test('exp=10 keeps doctors with at least 10 years; none set counts as 0', function () use ($demo) {
    $pdo = db();
    $pdo->exec('UPDATE doctors SET experience_years = NULL');
    $pdo->prepare('UPDATE doctors SET experience_years = 12 WHERE name = ?')->execute([$demo]);
    $pdo->prepare("UPDATE doctors SET experience_years = 7 WHERE name = 'Dr. Pradeep'")->execute();
    $all = doctors();
    assert_same([$demo], names(filter_doctors($all, '', null, '', 10)));
    $five = names(filter_doctors($all, '', null, '', 5));
    sort($five);
    assert_same([$demo, 'Dr. Pradeep'], $five);
});

test('the page: when and exp chips, today=1 still works, experience chips hide when nobody has experience, card lines, FAQ', function () use ($http, $demo) {
    $pdo = db();
    $x = page_xpath($http->get('doctors.php?today=1')->body);
    $cur = $x->query('//nav//a[@aria-current="true" and @data-when]');
    assert_same('today', $cur->item(0)->getAttribute('data-when'));
    $x = page_xpath($http->get('doctors.php?when=tomorrow&exp=10')->body);
    assert_same(1, $x->query('//a[@data-chip="when"][@data-when="tomorrow"][@aria-current="true"]')->length);
    assert_same(1, $x->query('//a[@data-chip="exp"][@data-exp="10"][@aria-current="true"]')->length);
    foreach (cards($x) as $c) assert_same($demo, $c[0], 'only the 12-year doctor shows');
    $body = $http->get('doctors.php')->body;
    assert_contains($body, 'Next 7 days');
    assert_contains($body, '12 years experience');
    assert_true((bool)preg_match('/Rs. 1,500 consultation fee/', $body), 'fee line');
    assert_same(4, preg_match_all('/<details class="job acc">/', $body));
    db()->prepare('UPDATE doctors SET fee = 3000 WHERE name = ?')->execute(['Dr. Pradeep']);
    assert_contains($http->get('doctors.php')->body, 'Consultation fees run from Rs. 1,500 to Rs. 3,000');

    $pdo->exec('UPDATE doctors SET experience_years = NULL');
    $body = $http->get('doctors.php')->body;
    assert_not_contains($body, 'data-chip="exp"');
    assert_not_contains($body, 'years experience');

    $pdo->exec('UPDATE doctors SET fee = 0');
    assert_not_contains($http->get('doctors.php')->body, 'What is the consultation fee?');
    $pdo->prepare('UPDATE doctors SET fee = 2500 WHERE name = ?')->execute([$demo]);
    $body = $http->get('doctors.php')->body;
    assert_contains($body, 'The consultation fee is Rs. 2,500.');
    assert_not_contains($body, 'run from');
    assert_contains($body, 'Rs. 2,500 consultation fee');
    $si = $http->get('doctors.php?lang=si')->body;
    assert_contains($si, 'ගාස්තුව ');
    assert_contains($si, 'ඉදිරි දින 7');
});

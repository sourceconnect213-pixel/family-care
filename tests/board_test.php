<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The "OPD" board (spec §4.4): which OPD shifts and clinics it lists, at fixed times,
// using the real seeded roster (migration v4) and the demo channelling doctor (16:00–19:00 every day).
//   Gamage    every day 17:00–21:00          Perera  Mon, Tue 08:00–17:00; Fri 14:00–17:00
//   Wijesundara Wed, Sat, Sun 08:00–17:00; Mon–Sat 21:00–06:00 (night)    Vipulanga  Sun 21:00–06:00 (night)
require __DIR__ . '/lib/harness.php';
require __DIR__ . '/lib/http.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db()); // before the first setting() read
$seed = seed_sample_data(db());
// These tests check the no-photo layout first and add their own photos; the sample photos would hide that
foreach (['hero_image', 'about_image', 'hero_image_alt', 'about_image_alt'] as $k) set_setting($k, '');
$demo = 'Demo doctor (preview only)';

/** A fixed moment in the hospital's own time zone */
function at(string $local): int
{
    return (new DateTimeImmutable($local, new DateTimeZone('Asia/Colombo')))->getTimestamp();
}

/** The board as [kind, doctor, time] triples, in the order shown */
function board_rows(array $board): array
{
    return array_map(fn($r) => [$r['kind'], $r['schedule']['doctor_name'], $r['time']], $board['rows']);
}

function doctor_id(string $name): int
{
    $st = db()->prepare('SELECT id FROM doctors WHERE name = ?');
    $st->execute([$name]);
    return (int)$st->fetchColumn();
}

/** Run $fn with a leave entry in place; the entry is removed afterwards */
function with_leave(string $doctor, string $date, callable $fn): void
{
    db()->prepare("INSERT INTO leaves (doctor_id, leave_date, schedule_id, reason, created_at) VALUES (?, ?, NULL, 'Away', ?)")
        ->execute([doctor_id($doctor), $date, date('Y-m-d H:i:s')]);
    $id = (int)db()->lastInsertId();
    try {
        $fn();
    } finally {
        db()->prepare('DELETE FROM leaves WHERE id = ?')->execute([$id]);
    }
}

test('Monday 10:00: Perera on duty now, the demo clinic, Gamage next at 17:00, Wijesundara tonight at 21:00, in time order', function () use ($demo) {
    $b = today_board(at('2026-11-30 10:00'));
    assert_same([
        ['now', 'Dr. K.K.W. Perera', null],
        ['clinic', $demo, '16:00'],
        ['next', 'Dr. V.P. Gamage', '17:00'],
        ['tonight', 'Dr. N.P. Wijesundara', '21:00'],
    ], board_rows($b));
    assert_same('2026-11-30', $b['clinic_date']);
    assert_same(false, $b['clinics_tomorrow']);
    assert_same('2026-11-30', $b['rows'][0]['date'], 'the shift started today');
    assert_same('walkin', $b['rows'][0]['state']);
});

test('Monday 00:30: Sunday\'s night doctor, Vipulanga, is on duty now (Review Focus 4)', function () use ($demo) {
    $b = today_board(at('2026-11-30 00:30'));
    assert_same([
        ['now', 'Dr. Chinthaka Vipulanga', null],
        ['next', 'Dr. K.K.W. Perera', '08:00'],
        ['clinic', $demo, '16:00'],
        ['tonight', 'Dr. N.P. Wijesundara', '21:00'],
    ], board_rows($b));
    assert_same('2026-11-29', $b['rows'][0]['date'], 'the shift is the one that started on Sunday evening');
});

test('Thursday 10:00: no OPD shift is listed as on duty, so there is no "now" row', function () use ($demo) {
    $b = today_board(at('2026-12-03 10:00'));
    assert_same([
        ['clinic', $demo, '16:00'],
        ['next', 'Dr. V.P. Gamage', '17:00'],
        ['tonight', 'Dr. N.P. Wijesundara', '21:00'],
    ], board_rows($b));
});

test('Monday 20:00, after the last clinic: tomorrow\'s clinics, and the night shift is "next", not also "tonight"', function () use ($demo) {
    $b = today_board(at('2026-11-30 20:00'));
    assert_same(true, $b['clinics_tomorrow']);
    assert_same('2026-12-01', $b['clinic_date']);
    assert_same([
        ['now', 'Dr. V.P. Gamage', null],
        ['next', 'Dr. N.P. Wijesundara', '21:00'],
        ['clinic', $demo, '16:00'],
    ], board_rows($b));
    assert_same('2026-12-01', $b['rows'][2]['date'], 'the clinic row is for tomorrow');
});

test('a clinic in progress stays on today\'s board; at its end time the board moves to tomorrow', function () {
    $during = today_board(at('2026-11-30 18:59'));
    assert_same(false, $during['clinics_tomorrow']);
    assert_same('2026-11-30', end($during['rows'])['date']);
    assert_same(true, today_board(at('2026-11-30 19:00'))['clinics_tomorrow']);
});

test('at 17:00 the handover has happened: Gamage is on duty (and not also "next"), Perera is gone', function () use ($demo) {
    assert_same([
        ['now', 'Dr. V.P. Gamage', null],
        ['clinic', $demo, '16:00'],
        ['next', 'Dr. N.P. Wijesundara', '21:00'],
    ], board_rows(today_board(at('2026-11-30 17:00'))));
});

test('a leave entry for Gamage on Monday removes his row; the night shift moves up to "next"', function () use ($demo) {
    with_leave('Dr. V.P. Gamage', '2026-11-30', function () use ($demo) {
        assert_same([
            ['now', 'Dr. K.K.W. Perera', null],
            ['clinic', $demo, '16:00'],
            ['next', 'Dr. N.P. Wijesundara', '21:00'],
        ], board_rows(today_board(at('2026-11-30 10:00'))));
    });
});

test('a leave entry for the doctor on duty removes the "now" row', function () {
    with_leave('Dr. K.K.W. Perera', '2026-11-30', function () {
        $kinds = array_column(today_board(at('2026-11-30 10:00'))['rows'], 'kind');
        assert_true(!in_array('now', $kinds, true), 'kinds: ' . implode(', ', $kinds));
    });
});

test('a clinic whose doctor is on leave stays, marked "leave", so the board can say "Not in"', function () use ($demo) {
    with_leave($demo, '2026-11-30', function () use ($demo) {
        $clinic = array_values(array_filter(today_board(at('2026-11-30 10:00'))['rows'], fn($r) => $r['kind'] === 'clinic'));
        assert_same(1, count($clinic));
        assert_same($demo, $clinic[0]['schedule']['doctor_name']);
        assert_same('leave', $clinic[0]['state']);
    });
});

test('with no clinics at all, the board lists the OPD shifts and says clinics are for tomorrow', function () use ($seed) {
    db()->prepare('UPDATE schedules SET active = 0 WHERE doctor_id = ?')->execute([$seed['demo_doctor_id']]);
    try {
        $b = today_board(at('2026-11-30 10:00'));
        assert_same(true, $b['clinics_tomorrow']);
        assert_same('2026-12-01', $b['clinic_date']);
        assert_same(['now', 'next', 'tonight'], array_column($b['rows'], 'kind'));
    } finally {
        db()->prepare('UPDATE schedules SET active = 1 WHERE doctor_id = ?')->execute([$seed['demo_doctor_id']]);
    }
});

/* ---------- "Seen up to No. N": the highest number the desk marked completed (spec §11.1) ---------- */

/** The demo doctor's session on $date (it runs every day) */
function demo_schedule(int $demoId, string $date): int
{
    $st = db()->prepare('SELECT id FROM schedules WHERE doctor_id = ? AND weekday = ?');
    $st->execute([$demoId, (int)date('w', strtotime($date))]);
    return (int)$st->fetchColumn();
}

/** Book Nos. 1..count($statuses) on a session with these statuses (the sample bookings set aside); run $fn, then undo */
function with_bookings(int $demoId, string $date, array $statuses, callable $fn, string $name = 'Board Test Patient', string $phone = '0770000001'): void
{
    $sid = demo_schedule($demoId, $date);
    db()->prepare("UPDATE appointments SET appt_date = '1999-01-01' WHERE schedule_id = ? AND appt_date = ?")->execute([$sid, $date]);
    $ids = [];
    try {
        foreach (array_values($statuses) as $i => $status) {
            db()->prepare("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute(['BT' . substr(md5("$date $i " . microtime()), 0, 8), $demoId, $sid, $date, $i + 1, $name, $phone, $status, date('Y-m-d H:i:s')]);
            $ids[] = (int)db()->lastInsertId();
        }
        $fn($sid, $ids);
    } finally {
        db()->exec('DELETE FROM appointments WHERE id IN (' . implode(',', $ids ?: [0]) . ')');
        db()->prepare("UPDATE appointments SET appt_date = ? WHERE schedule_id = ? AND appt_date = '1999-01-01'")->execute([$date, $sid]);
    }
}

test('seen up to: highest completed number, null with no desk data', function () use ($seed) {
    $today = date('Y-m-d');
    with_bookings($seed['demo_doctor_id'], $today, ['completed', 'completed', 'no_show', 'booked'], function ($sid, $ids) use ($today) {
        assert_same(2, session_seen_up_to($sid, $today), 'the no-show at 3 is not "seen"');
        db()->prepare("UPDATE appointments SET status = 'completed' WHERE id = ?")->execute([$ids[3]]);
        assert_same(4, session_seen_up_to($sid, $today));
        db()->exec("UPDATE appointments SET status = 'booked' WHERE id IN (" . implode(',', $ids) . ')');
        assert_same(null, session_seen_up_to($sid, $today));
    });
});

test('board: running clinic shows Seen up to No. N, or In session when nobody was marked', function () use ($seed, $demo) {
    $t = at('2026-11-30 17:00');
    $tagOf = function () use ($t, $demo): string {
        $x = html_xpath(board_html(today_board($t), $t));
        foreach (row_texts($x) as $r) if ($r[1] === $demo) return $r[3];
        return '(no demo row)';
    };
    with_bookings($seed['demo_doctor_id'], '2026-11-30', ['completed', 'completed', 'no_show', 'booked'], function () use ($tagOf, $t) {
        assert_same('Seen up to No. 2', $tagOf());
        $html = board_html(today_board($t), $t);
        assert_contains($html, '<span class="token-num" data-to="2">2</span>'); // the number that rolls in
    });
    with_bookings($seed['demo_doctor_id'], '2026-11-30', ['booked', 'arrived'], function () use ($tagOf) {
        $tag = $tagOf();
        assert_same('In session', $tag);
        assert_not_contains($tag, 'No. 0');
    });
});

/* ---------- board_html(): how each row reads (hand-built rows, so no clock or booking state is involved) ---------- */

function sched(array $over = []): array
{
    return $over + ['id' => 7, 'doctor_id' => 21, 'weekday' => 1, 'start_time' => '16:00', 'end_time' => '19:00', 'active' => 1,
        'max_patients' => 20, 'minutes_per_patient' => 9, 'room' => null, 'doctor_name' => 'Dr. Test', 'photo' => null,
        'booking_mode' => 'channel', 'specialty' => 'Dental Surgeon'];
}

function brow(string $kind, array $sched, string $date, string $state, ?int $next = null): array
{
    return ['kind' => $kind, 'time' => $kind === 'now' ? null : $sched['start_time'], 'schedule' => $sched, 'date' => $date,
        'state' => $state, 'booked' => 0, 'next' => $next, 'leave' => null];
}

function opd(string $name, string $start, string $end, int $doctorId = 11): array
{
    return sched(['id' => 100 + $doctorId, 'doctor_id' => $doctorId, 'doctor_name' => $name, 'start_time' => $start, 'end_time' => $end,
        'booking_mode' => 'walkin', 'specialty' => 'OPD']);
}

function board_of(array $rows, bool $tomorrow = false): array
{
    return ['clinic_date' => $tomorrow ? '2026-12-01' : '2026-11-30', 'clinics_tomorrow' => $tomorrow, 'rows' => $rows];
}

function html_xpath(string $html): DOMXPath
{
    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?>' . (str_contains($html, '<html') ? $html : "<html><body>$html</body></html>"));
    libxml_clear_errors();
    return new DOMXPath($doc);
}

/** Text of the first match, whitespace collapsed ('' when nothing matches) */
function text_at(DOMXPath $x, string $query, ?DOMNode $ctx = null): string
{
    $n = $x->query($query, $ctx)->item(0);
    return $n ? trim(preg_replace('/\s+/u', ' ', $n->textContent)) : '';
}

function has_class(string $c): string
{
    return 'contains(concat(" ", normalize-space(@class), " "), " ' . $c . ' ")';
}

/** text_at() without the visually hidden (.sr-only) parts */
function visible_text(DOMXPath $x, string $query, ?DOMNode $ctx = null): string
{
    $n = $x->query($query, $ctx)->item(0);
    if (!$n) return '';
    $n = $n->cloneNode(true);
    foreach (iterator_to_array((new DOMXPath($n->ownerDocument))->query('.//*[' . has_class('sr-only') . ']', $n)) as $h) $h->parentNode->removeChild($h);
    return trim(preg_replace('/\s+/u', ' ', $n->textContent));
}

/** Each board row as [time cell, doctor, line under the name, tag] */
function row_texts(DOMXPath $x): array
{
    $out = [];
    foreach ($x->query('//li[' . has_class('board__row') . ']') as $li) {
        $out[] = [text_at($x, './/*[' . has_class('board__time') . ']', $li), text_at($x, './/*[' . has_class('board__name') . ']', $li),
            text_at($x, './/*[' . has_class('board__what') . ']', $li), visible_text($x, './/*[' . has_class('board__tag') . ']', $li)];
    }
    return $out;
}

$monday10 = at('2026-11-30 10:00');

test('the board is titled "OPD" with the date of $now', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([]), $monday10));
    assert_same('OPD', text_at($x, '//h2[' . has_class('board__title') . ']'));
    assert_same('Monday 30 November', text_at($x, '//*[' . has_class('board__date') . ']'));
});

test('OPD rows: "Now" or the start time, the doctor, until when (night duty says so), and On duty, Next or Tonight', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([
        brow('now', opd('Dr. K.K.W. Perera', '08:00', '17:00'), '2026-11-30', 'walkin'),
        brow('next', opd('Dr. V.P. Gamage', '17:00', '21:00', 12), '2026-11-30', 'walkin'),
        brow('tonight', opd('Dr. N.P. Wijesundara', '21:00', '06:00', 13), '2026-11-30', 'walkin'),
    ]), $monday10));
    assert_same([
        ['Now', 'Dr. K.K.W. Perera', 'OPD, walk in, until 5.00 pm', 'On duty'],
        ['5.00 pm', 'Dr. V.P. Gamage', 'OPD, walk in, until 9.00 pm', 'Next'],
        ['9.00 pm', 'Dr. N.P. Wijesundara', 'OPD night duty, until 6.00 am', 'Tonight'],
    ], row_texts($x));
    assert_true($x->query('//*[' . has_class('board__tag--now') . ']')->length === 1, 'the on-duty tag has its own style (pulse dot)');
    $href = $x->query('//a[' . has_class('board__name') . ']')->item(0)->getAttribute('href');
    assert_true(str_ends_with($href, 'doctor.php?id=11'), "doctor link: $href");
});

test('last night\'s shift, still on after midnight, reads "OPD night duty, until 6.00 am"', function () {
    $x = html_xpath(board_html(board_of([brow('now', opd('Dr. Chinthaka Vipulanga', '21:00', '06:00'), '2026-11-29', 'walkin')]), at('2026-11-30 00:30')));
    assert_same([['Now', 'Dr. Chinthaka Vipulanga', 'OPD night duty, until 6.00 am', 'On duty']], row_texts($x));
});

test('an open clinic has a white "Book No. 4" button to book.php?schedule=&date= that names the doctor and time', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([brow('clinic', sched(), '2026-11-30', 'open', 4)]), $monday10));
    assert_same([['4.00 pm', 'Dr. Test', 'Dental Surgeon', 'Book No. 4']], row_texts($x));
    $a = $x->query('//a[' . has_class('board__tag--book') . ']')->item(0);
    assert_true($a !== null, 'Book link');
    assert_true(str_ends_with($a->getAttribute('href'), 'book.php?schedule=7&date=2026-11-30'), 'href: ' . $a->getAttribute('href'));
    assert_same('', $a->getAttribute('aria-label'), 'no aria-label: the name is the link text');
    assert_same('Book No. 4 with Dr. Test, 4.00 pm', text_at($x, '.', $a), 'the visible words first, then the doctor and time');
    assert_same('with Dr. Test, 4.00 pm', text_at($x, './/*[' . has_class('sr-only') . ']', $a));
});

test('a clinic on tomorrow\'s board books tomorrow\'s date', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([brow('clinic', sched(), '2026-12-01', 'open', 1)], true), $monday10));
    $href = $x->query('//a[' . has_class('board__tag--book') . ']')->item(0)->getAttribute('href');
    assert_true(str_ends_with($href, 'book.php?schedule=7&date=2026-12-01'), "href: $href");
});

test('full, on leave and closed clinics say Full, Not in, Booking closed (not started) or In session (started)', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([
        brow('clinic', sched(['id' => 1, 'start_time' => '09:00', 'end_time' => '12:00', 'doctor_name' => 'Dr. Started']), '2026-11-30', 'closed'),
        brow('clinic', sched(['id' => 2, 'start_time' => '10:15', 'end_time' => '12:00', 'doctor_name' => 'Dr. Soon']), '2026-11-30', 'closed'),
        brow('clinic', sched(['id' => 3, 'doctor_name' => 'Dr. Full']), '2026-11-30', 'full'),
        brow('clinic', sched(['id' => 4, 'doctor_name' => 'Dr. Away']), '2026-11-30', 'leave'),
    ]), $monday10));
    assert_same(['In session', 'Booking closed', 'Full', 'Not in'], array_column(row_texts($x), 3));
    assert_same(0, $x->query('//a[contains(@href, "book.php")]')->length, 'none of them can be booked');
});

test('tomorrow\'s clinics are headed "Tomorrow\'s clinics", after today\'s OPD rows', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([
        brow('now', opd('Dr. V.P. Gamage', '17:00', '21:00'), '2026-11-30', 'walkin'),
        brow('clinic', sched(), '2026-12-01', 'open', 1),
    ], true), $monday10));
    $items = [];
    foreach ($x->query('//ol[' . has_class('board__list') . ']/li') as $li) $items[] = trim(preg_replace('/\s+/u', ' ', $li->textContent));
    assert_same(3, count($items));
    assert_contains($items[0], 'Dr. V.P. Gamage');
    assert_same("Tomorrow's clinics", $items[1]);
    assert_contains($items[2], 'Dr. Test');
});

test('with no clinic rows the board says so and links the weekly timetable', function () use ($monday10) {
    $x = html_xpath(board_html(board_of([brow('now', opd('Dr. V.P. Gamage', '17:00', '21:00'), '2026-11-30', 'walkin')], true), $monday10));
    assert_contains(text_at($x, '//*[' . has_class('board__note') . ']'), 'No more specialist clinics today or tomorrow.');
    assert_true($x->query('//*[' . has_class('board__note') . ']//a[substring(@href, string-length(@href) - 12) = "timetable.php"]')->length === 1, 'timetable link');
    assert_true(!str_contains($x->document->saveHTML(), "Tomorrow's clinics"), 'no heading over an empty list');
});

test('more than five clinics: the first five are listed, with a link to see all of them', function () use ($monday10) {
    $rows = [];
    foreach (range(1, 7) as $i) $rows[] = brow('clinic', sched(['id' => $i, 'start_time' => sprintf('%02d:00', 10 + $i), 'end_time' => '23:00', 'doctor_name' => "Dr. $i"]), '2026-11-30', 'open', 1);
    $x = html_xpath(board_html(board_of($rows), $monday10));
    assert_same(['Dr. 1', 'Dr. 2', 'Dr. 3', 'Dr. 4', 'Dr. 5'], array_column(row_texts($x), 1));
    assert_same('See all 7 clinics', text_at($x, '//*[' . has_class('board__note') . ']//a[contains(@href, "timetable.php")]'));
});

test('in Sinhala the times are Sinhala and a clinic shows the specialty\'s Sinhala name', function () use ($monday10) {
    db()->exec("UPDATE specialties SET name_si = 'දන්ත ශල්‍ය' WHERE name = 'Dental Surgeon'");
    try {
        $html = in_lang('si', fn() => board_html(board_of([brow('clinic', sched(), '2026-11-30', 'open', 4)]), $monday10));
        assert_contains($html, 'ප.ව. 4.00');
        assert_contains($html, 'දන්ත ශල්‍ය');
        assert_contains(board_html(board_of([brow('clinic', sched(), '2026-11-30', 'open', 4)]), $monday10), 'Dental Surgeon');
    } finally {
        db()->exec("UPDATE specialties SET name_si = NULL WHERE name = 'Dental Surgeon'");
    }
});

/* ---------- The home page over HTTP (sample data; nothing here depends on the time of day) ---------- */

$base = start_server();
$home = fn(string $q = '') => html_xpath((new Client($base))->get('index.php' . $q)->body);
$photos = [];
on_test_exit(function () use (&$photos) {
    foreach ($photos as $n) delete_photo($n, 'site');
});

/** Save a generated JPEG as a site photo; returns its stored name */
function site_photo(array &$photos): string
{
    $f = tempnam(sys_get_temp_dir(), 'fc-home-') . '.jpg';
    $im = imagecreatetruecolor(1200, 800);
    imagefill($im, 0, 0, imagecolorallocate($im, 40, 120, 90));
    imagejpeg($im, $f);
    [$name, $err] = save_photo(['name' => 'p.jpg', 'tmp_name' => $f, 'error' => UPLOAD_ERR_OK, 'size' => filesize($f)], 'site', null, 1600);
    @unlink($f);
    assert_same(null, $err);
    $photos[] = $name;
    return $name;
}

function set_setting(string $key, string $value): void
{
    db()->prepare('UPDATE settings SET svalue = ? WHERE skey = ?')->execute([$value, $key]);
}

test('home: the headline, the lead, and a search form that sends ?q= to doctors.php', function () use ($home) {
    $x = $home();
    assert_same('A doctor is here for you, day and night.', text_at($x, '//main//h1'));
    assert_same('Walk in to our OPD any time, or book a numbered appointment with a specialist.', text_at($x, '//main//h1/following-sibling::p[1]'));
    $form = $x->query('//main//form[@action="doctors.php"][@method="get"]')->item(0);
    assert_true($form !== null, 'search form');
    $input = $x->query('.//input[@name="q"]', $form)->item(0);
    assert_true($input !== null, 'q input');
    assert_true($x->query('.//label[@for="' . $input->getAttribute('id') . '"]', $form)->length === 1, 'the input has a label');
    assert_same('Search', text_at($x, './/button[@type="submit"]', $form));
});

test('home: the actions under the hero are Channel a doctor, My booking and Emergency', function () use ($home) {
    $x = $home();
    $hero = '//main//*[' . has_class('home-today') . ']';
    assert_contains(text_at($x, "$hero//a[@href=\"doctors.php\"][" . has_class('home-action--channel') . ']'), 'Channel a doctor');
    assert_contains(text_at($x, "$hero//a[@href=\"check.php\"]"), 'My booking');
    $sos = text_at($x, "$hero//a[starts-with(@href, \"tel:\")][" . has_class('home-action--emergency') . ']');
    assert_contains($sos, 'Emergency, 24 hours');
    assert_contains($sos, setting('emergency_phone'));
});

test('home: the board is the first section in main, under the headline and search, before the actions; only one', function () use ($home) {
    $x = $home();
    assert_same(1, $x->query('//*[' . has_class('board') . ']')->length);
    assert_same('OPD', text_at($x, '//*[' . has_class('board') . ']//h2'));
    $first = $x->query('//main//section')->item(0);
    assert_true($first !== null && str_contains(' ' . $first->getAttribute('class') . ' ', ' board '), 'first section in main: ' . ($first ? $first->getAttribute('class') : 'none'));
    assert_same(1, $x->query('//main//h1/following::*[' . has_class('board') . ']')->length, 'the headline comes first');
    assert_same(1, $x->query('//*[' . has_class('board') . ']/following::*[' . has_class('home-action--emergency') . ']')->length, 'the actions follow the board');
});

test('board rows carry data-key and the feed returns tags without patient data', function () use ($base, $home, $seed) {
    $t = at('2026-11-30 10:00');
    $html = board_html(today_board($t), $t);
    $sid = demo_schedule($seed['demo_doctor_id'], '2026-11-30');
    assert_contains($html, 'data-key="' . $sid . '-2026-11-30"');
    assert_contains($html, 'data-tag');

    $today = date('Y-m-d');
    with_bookings($seed['demo_doctor_id'], $today, ['completed', 'booked'], function () use ($base, $home) {
        $keys = [];
        foreach ($home()->query('//*[' . has_class('board') . ']//*[@data-key]') as $li) $keys[] = $li->getAttribute('data-key');
        $r = (new Client($base))->get('board_feed.php?lang=en');
        assert_same(200, $r->code);
        assert_contains(implode(',', $r->headers['content-type'] ?? []), 'application/json');
        assert_contains(implode(',', $r->headers['cache-control'] ?? []), 'max-age=30');
        assert_true(!isset($r->headers['set-cookie']), 'a cached reply sets no cookie');
        $j = json_decode($r->body, true);
        assert_true(is_array($j) && isset($j['rows'], $j['at']) && is_array($j['rows']), 'JSON with rows and at: ' . substr($r->body, 0, 200));
        assert_same($keys, array_keys($j['rows']), 'the feed has the board\'s rows');
        foreach ($j['rows'] as $row) assert_contains($row['tag'], 'data-tag');
        assert_not_contains($r->body, 'Feed Secret Patient');
        assert_not_contains($r->body, '0779998887');
    }, 'Feed Secret Patient', '0779998887');
});

test('home: no invented numbers; doctors and specialties are counted, and the OPD is 24 hours', function () use ($base, $home) {
    $body = (new Client($base))->get('index.php')->body;
    assert_not_contains($body, '15+');
    assert_not_contains($body, 'Years caring');
    $x = $home();
    $items = [];
    foreach ($x->query('//ul[' . has_class('home-numbers') . ']/li') as $li) $items[] = trim(preg_replace('/\s+/u', ' ', $li->textContent));
    assert_same(5, count($items));
    assert_same('9 doctors', $items[0], '4 OPD, 4 specialists and the demo doctor');
    assert_same('3 specialties', $items[1], 'scan, VOG and dental; the OPD has its own line');
    assert_contains($items[2], '24 hours');
    assert_true((bool)preg_match('/^\d+\+ years of care$/', $items[3]), 'years since the dispensary opened (1986), worked out: ' . $items[3]);
    assert_contains($items[4], '1986', 'the year the dispensary opened, a real number');
});

test('home: the hero has no photo; the home photo shows in the About band, ahead of the About photo', function () use ($home, &$photos) {
    assert_same(0, $home()->query('//*[' . has_class('home-photo') . ']')->length);
    set_setting('hero_image', site_photo($photos));
    set_setting('hero_image_alt', 'The front of the hospital');
    set_setting('about_image', site_photo($photos));
    set_setting('about_image_alt', 'Our nurses at the counter');
    try {
        $x = $home();
        assert_same(0, $x->query('//*[' . has_class('home-hero') . ' or ' . has_class('home-today') . ']//img')->length, 'no photo in the hero or the board strip');
        $imgs = $x->query('//*[' . has_class('home-about__media') . ']//img');
        assert_same(1, $imgs->length, 'one photo in About');
        $img = $imgs->item(0);
        assert_same('The front of the hospital', $img->getAttribute('alt'), 'the uploaded home photo wins over the About photo');
        assert_contains($img->getAttribute('srcset'), '_600.jpg 600w');
        assert_same('1200', $img->getAttribute('width'));
        assert_same('800', $img->getAttribute('height'));
    } finally {
        foreach (['hero_image', 'hero_image_alt', 'about_image', 'about_image_alt'] as $k) set_setting($k, '');
    }
});

test('home: About shows the logo on a wash panel without a photo, and the about photo with its description', function () use ($home, &$photos) {
    $x = $home();
    assert_true($x->query('//*[' . has_class('home-about__media--logo') . ']//img[contains(@src, "assets/img/logo.png")][@alt=""]')->length === 1, 'logo panel');
    set_setting('about_image', site_photo($photos));
    set_setting('about_image_alt', 'Our nurses at the counter');
    try {
        $x = $home();
        assert_same(0, $x->query('//*[' . has_class('home-about__media--logo') . ']')->length);
        assert_same(1, $x->query('//*[' . has_class('home-about__media') . ']//img[@alt="Our nurses at the counter"]')->length);
    } finally {
        set_setting('about_image', '');
        set_setting('about_image_alt', '');
    }
});

test('home: Our specialists lists channelling doctors with a shield; Book goes to the next open session, else Call to book', function () use ($home, $seed) {
    $x = $home();
    $cards = [];
    foreach ($x->query('//*[@id="specialists-title"]/following::ul[1]/li') as $li) $cards[text_at($x, './/h3', $li)] = $li;
    assert_true(isset($cards['Demo doctor (preview only)'], $cards['Dr. Pradeep']), 'cards: ' . implode(', ', array_keys($cards)));
    assert_true(!isset($cards['Dr. K.K.W. Perera']), 'walk-in OPD doctors are not specialists');
    foreach ($cards as $name => $li) assert_true($x->query('.//*[' . has_class('shield') . ']', $li)->length === 1, "$name has a shield");

    $book = $x->query('.//a[' . has_class('btn--red') . ']', $cards['Demo doctor (preview only)'])->item(0);
    assert_true($book !== null, 'Book button');
    assert_same('Book', trim($book->textContent));
    assert_true((bool)preg_match('/^book\.php\?schedule=(\d+)&date=(\d{4}-\d{2}-\d{2})$/', $book->getAttribute('href'), $m), 'href: ' . $book->getAttribute('href'));
    $st = db()->prepare('SELECT doctor_id, weekday FROM schedules WHERE id = ?');
    $st->execute([$m[1]]);
    $s = $st->fetch();
    assert_same($seed['demo_doctor_id'], (int)$s['doctor_id'], 'a session of the demo doctor');
    assert_same((int)$s['weekday'], (int)date('w', strtotime($m[2])), 'on a day the session runs');
    // "Next:" unless the today line already says "Starts" at that same session (doctors_test pins both at a fixed clock)
    $next = next_open_session($seed['demo_doctor_id']);
    $state = doctor_today_state($seed['demo_doctor_id'], time());
    $said = ($state['state'] ?? null) === 'starts' && $next['date'] === date('Y-m-d') && substr($next['schedule']['start_time'], 0, 5) === $state['time'];
    assert_same($said ? '' : 'Next: ' . session_when($next), text_at($x, './/p[' . has_class('doc-tile__next') . ']', $cards['Demo doctor (preview only)']));
    assert_same($m[2], $next['date'], 'Book goes to the next open session');

    $call = $x->query('.//a[starts-with(@href, "tel:")]', $cards['Dr. Pradeep'])->item(0);
    assert_true($call !== null, 'Call to book link');
    assert_contains($call->textContent, 'Call to book');
    assert_same(0, $x->query('.//a[contains(@href, "book.php")]', $cards['Dr. Pradeep'])->length);
});

test('home: specialties are tiles to their department page; services are one plain list of general services', function () use ($home) {
    $x = $home();
    $section = '//section[@aria-labelledby="services-title"]';
    assert_same('Dental Surgeon 2 doctors', text_at($x, '//a[' . has_class('spec-tile') . '][@href="specialty.php?id=8"]'));
    assert_same(10, $x->query("$section//a[starts-with(@href, \"services.php#service-\")]")->length);
    assert_same(0, $x->query("$section//*[@role=\"tab\" or @role=\"tablist\"]")->length, 'no A-Z tabs');
});

test('home: the IHT band and the latest three health tips', function () use ($home) {
    db()->prepare("INSERT INTO posts (title, kind, summary, body, published_on, published) VALUES ('Staying well in the heat', 'tip', 'Drink water.', 'Drink water.', ?, 1)")
        ->execute([date('Y-m-d')]);
    $id = (int)db()->lastInsertId();
    try {
        $x = $home();
        assert_true($x->query('//main//a[@href="academy.php"][contains(., "See IHT courses")]')->length === 1, 'IHT link');
        assert_contains(text_at($x, '//main'), setting('academy_name'));
        $titles = [];
        foreach ($x->query('//section[@aria-labelledby="tips-title"]//article//h3') as $h) $titles[] = trim($h->textContent);
        assert_same(['Staying well in the heat', 'Dengue: when to see a doctor', 'Know your numbers: blood sugar and blood pressure'], $titles);
    } finally {
        db()->prepare('DELETE FROM posts WHERE id = ?')->execute([$id]);
    }
});

test('home: Find us has the address, the opening hours and directions', function () use ($home) {
    $x = $home();
    $find = text_at($x, '//section[@aria-labelledby="find-title"]');
    assert_contains($find, setting('address'));
    assert_contains($find, 'OPD: open 24 hours, every day');
    assert_same('Get directions', text_at($x, '//section[@aria-labelledby="find-title"]//a[@href="' . setting('map_url') . '"]'));
});

test('home in Sinhala: the headline and the board title are Sinhala', function () use ($home) {
    $x = $home('?lang=si');
    $h1 = text_at($x, '//main//h1');
    assert_same(in_lang('si', fn() => t('home.h1')), $h1);
    assert_true($h1 !== 'A doctor is here for you, day and night.' && preg_match('/\p{Sinhala}/u', $h1) === 1, "Sinhala h1: $h1");
    assert_true(preg_match('/\p{Sinhala}/u', text_at($x, '//*[' . has_class('board') . ']//h2')) === 1, 'Sinhala board title');
});

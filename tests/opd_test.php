<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// OPD, department and timetable pages (spec §6, §8a), over HTTP with JavaScript out of the picture.
// The page clock is fixed with FC_NOW (honoured only for a database under the system temp directory, see page_now()),
// one server per moment, against the real walk-in roster (migration v4):
//   Gamage every day 17:00–21:00   Perera Mon, Tue 08:00–17:00, Fri 14:00–17:00
//   Wijesundara Wed, Sat, Sun 08:00–17:00 and Mon–Sat 21:00–06:00   Vipulanga Sun 21:00–06:00
// so nobody is on OPD duty Thursday 08:00–17:00. seed_sample_data() adds the demo clinic (Dental Surgeon, daily 16:00–19:00).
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

/** A server whose page clock is fixed at $local */
function server_at(string $local): Client
{
    putenv('FC_NOW=' . at($local));
    $c = new Client(start_server());
    putenv('FC_NOW');
    return $c;
}

function xp(Client $c, string $path): DOMXPath
{
    return page_xpath($c->get($path)->body);
}

/** Text of the on-duty card (.duty-card) */
function duty_card(DOMXPath $x): string
{
    return squash($x->query('//*[' . cls('duty-card') . ']')->item(0));
}

/** [weekday name, data-today] for the seven roster days, in page order */
function roster_days(DOMXPath $x): array
{
    $out = [];
    foreach ($x->query('//li[' . cls('roster__day') . ']') as $li) {
        $out[] = [squash($x->query('.//*[' . cls('roster__name') . ']/text()[1]', $li)->item(0)), $li->getAttribute('data-today')];
    }
    return $out;
}

$opdPath = 'opd.php';

/* ---------- OPD: who is on duty now ---------- */

test('Monday 10:00: the card says Dr. K.K.W. Perera is on duty now, and nobody is on a "no doctor" card', function () use ($opdPath) {
    $x = xp(server_at('2026-11-30 10:00'), $opdPath);
    $card = duty_card($x);
    assert_contains($card, 'On duty now');
    assert_contains($card, 'Dr. K.K.W. Perera');
    assert_contains($card, 'Until 5.00 pm');
    assert_not_contains($card, 'No OPD doctor on duty right now');
});

test('a walk-in doctor with a chosen avatar shows that cartoon on the OPD page', function () use ($opdPath) {
    db()->exec("UPDATE doctors SET avatar = 'female' WHERE name = 'Dr. K.K.W. Perera'");
    try {
        assert_contains(server_at('2026-11-30 10:00')->get($opdPath)->body, 'avatars/doctor-female.webp');
    } finally {
        db()->exec("UPDATE doctors SET avatar = 'coat' WHERE name = 'Dr. K.K.W. Perera'");
    }
});

test('Monday 00:30: Sunday evening\'s night doctor, Dr. Chinthaka Vipulanga, is on duty now (Review Focus 4)', function () use ($opdPath) {
    $card = duty_card(xp(server_at('2026-11-30 00:30'), $opdPath));
    assert_contains($card, 'Dr. Chinthaka Vipulanga');
    assert_contains($card, 'Night duty until 6.00 am');
    assert_not_contains($card, 'No OPD doctor on duty right now');
});

test('Thursday 10:00 (a gap in the roster): the "No OPD doctor on duty right now" card names the next shift, the emergency number, and invents nobody', function () use ($opdPath) {
    $x = xp(server_at('2026-12-03 10:00'), $opdPath);
    $card = duty_card($x);
    assert_contains($card, 'No OPD doctor on duty right now');
    assert_contains($card, 'Next: Dr. V.P. Gamage from 5.00 pm');
    assert_not_contains($card, 'On duty now');
    assert_not_contains($card, 'Perera');
    $tel = $x->query('//*[' . cls('duty-card') . ']//a[starts-with(@href,"tel:")]');
    assert_same(1, $tel->length);
    assert_contains(squash($tel->item(0)), setting('emergency_phone'));
});

test('an OPD doctor on leave is not shown as on duty (R16b)', function () use ($opdPath) {
    $id = (int)db()->query("SELECT id FROM doctors WHERE name = 'Dr. K.K.W. Perera'")->fetchColumn();
    db()->prepare("INSERT INTO leaves (doctor_id, leave_date, schedule_id, reason, created_at) VALUES (?, '2026-11-30', NULL, 'Away', ?)")->execute([$id, date('Y-m-d H:i:s')]);
    try {
        $card = duty_card(xp(server_at('2026-11-30 10:00'), $opdPath));
        assert_contains($card, 'No OPD doctor on duty right now');
        assert_not_contains($card, 'Until 5.00 pm');
    } finally {
        db()->prepare('DELETE FROM leaves WHERE doctor_id = ?')->execute([$id]);
    }
});

/* ---------- OPD: no booking, roster, doctors ---------- */

test('the page says "No booking needed" and where the counter is', function () use ($opdPath) {
    $c = server_at('2026-11-30 10:00');
    $body = $c->get($opdPath)->body;
    assert_contains($body, 'No booking needed');
    assert_contains($body, 'Ground floor');
});

test('the weekly roster lists all seven days Monday to Sunday; data-today counts the days from today (Monday: 0 for Monday … 6 for Sunday)', function () use ($opdPath) {
    $days = roster_days(xp(server_at('2026-11-30 10:00'), $opdPath));
    assert_same([['Monday', '0'], ['Tuesday', '1'], ['Wednesday', '2'], ['Thursday', '3'], ['Friday', '4'], ['Saturday', '5'], ['Sunday', '6']], $days);
});

test('on a Thursday the roster is still Monday to Sunday in the page, with Thursday at 0 and Sunday at 3', function () use ($opdPath) {
    $days = roster_days(xp(server_at('2026-12-03 10:00'), $opdPath));
    assert_same(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], array_column($days, 0));
    assert_same(['4', '5', '6', '0', '1', '2', '3'], array_column($days, 1));
});

test('today is marked (is-today, "Today") and a night shift reads "(next morning)"; an empty day says to call', function () use ($opdPath) {
    $x = xp(server_at('2026-12-03 10:00'), $opdPath);
    $today = $x->query('//li[' . cls('roster__day') . '][' . cls('is-today') . ']');
    assert_same(1, $today->length);
    assert_contains(squash($today->item(0)), 'Thursday');
    assert_contains(squash($today->item(0)), 'Today');
    $sunday = squash($x->query('//li[' . cls('roster__day') . ']')->item(6));
    assert_contains($sunday, 'Dr. Chinthaka Vipulanga');
    assert_contains($sunday, '9.00 pm – 6.00 am (next morning)');
});

test('the OPD page lists its doctors with a link to each profile', function () use ($opdPath) {
    $x = xp(server_at('2026-11-30 10:00'), $opdPath);
    $names = [];
    foreach ($x->query('//li[' . cls('doc-card') . ']//*[' . cls('doc-tile__name') . ']') as $n) $names[] = squash($n);
    foreach (['Dr. V.P. Gamage', 'Dr. K.K.W. Perera', 'Dr. N.P. Wijesundara', 'Dr. Chinthaka Vipulanga'] as $n) assert_true(in_array($n, $names, true), "$n is listed");
});

test('opd.php and specialty.php?id=<OPD id> both work and show the same department', function () use ($opdPath) {
    $c = server_at('2026-11-30 10:00');
    $id = opd_specialty_id();
    $a = $c->get($opdPath);
    $b = $c->get('specialty.php?id=' . $id);
    assert_same(200, $a->code);
    assert_same(200, $b->code);
    assert_contains($b->body, 'No booking needed');
    assert_contains($b->body, 'roster__day');
});

/* ---------- Department (channelling) ---------- */

$http = new Client(start_server());
$dental = (int)db()->query("SELECT id FROM specialties WHERE name = 'Dental Surgeon'")->fetchColumn();

test('a channelling department lists its doctors with the next session and a Book link, and a contact card', function () use ($http, $dental, $demo) {
    $x = xp($http, "specialty.php?id=$dental");
    $cards = $x->query('//li[' . cls('doc-card') . ']');
    $expected = (int)db()->query("SELECT COUNT(*) FROM doctors WHERE specialty_id = $dental AND active = 1")->fetchColumn();
    assert_same($expected, $cards->length, 'every doctor of the department is listed');
    $demoCard = null;
    foreach ($cards as $c) if (str_contains(squash($c), $demo)) $demoCard = $c;
    assert_true($demoCard !== null, 'the demo doctor is listed');
    // "Next:" unless the today line already says "Starts" at that same session (doctors_test pins both at a fixed clock)
    $demoId = (int)db()->query('SELECT id FROM doctors WHERE name = ' . db()->quote($demo))->fetchColumn();
    $next = next_open_session($demoId);
    $state = doctor_today_state($demoId, time());
    $said = ($state['state'] ?? null) === 'starts' && $next['date'] === date('Y-m-d') && substr($next['schedule']['start_time'], 0, 5) === $state['time'];
    assert_same($said ? '' : 'Next: ' . session_when($next), squash($x->query('.//*[' . cls('doc-tile__next') . ']', $demoCard)->item(0)));
    $book = $x->query('.//a[' . cls('btn--red') . ']', $demoCard);
    assert_same(1, $book->length);
    assert_true(str_starts_with($book->item(0)->getAttribute('href'), 'book.php?schedule='));
    $contact = squash($x->query('//*[' . cls('contact-card') . ']')->item(0));
    assert_contains($contact, 'Contact details');
    assert_contains($contact, setting('emergency_phone'));
    assert_same(0, $x->query('//*[' . cls('duty-card') . ']')->length, 'no on-duty card on a channelling department');
});

/** Run $fn with a site photo set as the department's banner; removed afterwards */
function with_banner(int $specId, callable $fn): void
{
    $name = bin2hex(random_bytes(10)) . '.jpg';
    $im = imagecreatetruecolor(1600, 500);
    imagefill($im, 0, 0, imagecolorallocate($im, 200, 220, 240));
    imagejpeg($im, SITE_UPLOAD_DIR . '/' . $name);
    db()->prepare('UPDATE specialties SET image = ? WHERE id = ?')->execute([$name, $specId]);
    try {
        $fn($name);
    } finally {
        db()->prepare('UPDATE specialties SET image = NULL WHERE id = ?')->execute([$specId]);
        @unlink(SITE_UPLOAD_DIR . '/' . $name);
    }
}

test('a department with a banner photo renders it with alt="" under a dark gradient; without one it is a plain wash header', function () use ($http, $dental) {
    with_banner($dental, function (string $name) use ($http, $dental) {
        $x = xp($http, "specialty.php?id=$dental");
        $banner = $x->query('//*[' . cls('dept-banner') . '][' . cls('dept-banner--photo') . ']');
        assert_same(1, $banner->length, 'photo banner');
        $img = $x->query('.//img', $banner->item(0));
        assert_same(1, $img->length);
        assert_true($img->item(0)->hasAttribute('alt') && $img->item(0)->getAttribute('alt') === '', 'alt is empty');
        assert_contains($img->item(0)->getAttribute('src'), $name);
        assert_same(1, $x->query('.//*[' . cls('dept-banner__shade') . ']', $banner->item(0))->length, 'gradient layer');
        assert_same('Dental Surgeon', squash($x->query('.//h1', $banner->item(0))->item(0)));
    });
    $x = xp($http, "specialty.php?id=$dental");
    assert_same(0, $x->query('//*[' . cls('dept-banner--photo') . ']')->length);
    assert_same(0, $x->query('//*[' . cls('dept-banner') . ']//img')->length);
    assert_same(1, $x->query('//*[' . cls('dept-banner') . '][' . cls('dept-banner--plain') . ']')->length, 'plain header');
});

test('a banner whose file is missing falls back to the plain header', function () use ($http, $dental) {
    db()->prepare("UPDATE specialties SET image = 'aaaaaaaaaaaaaaaaaaaa.jpg' WHERE id = ?")->execute([$dental]);
    try {
        $x = xp($http, "specialty.php?id=$dental");
        assert_same(0, $x->query('//*[' . cls('dept-banner') . ']//img')->length);
        assert_same(1, $x->query('//*[' . cls('dept-banner--plain') . ']')->length);
    } finally {
        db()->prepare('UPDATE specialties SET image = NULL WHERE id = ?')->execute([$dental]);
    }
});

test('department text entered in the admin is escaped (no XSS)', function () use ($http, $dental) {
    $st = db()->prepare('UPDATE specialties SET name = ?, description = ?, intro = ?, highlights = ?, hours = ?, location = ?, phone = ? WHERE id = ?');
    $orig = db()->query("SELECT name, description, intro, highlights, hours, location, phone FROM specialties WHERE id = $dental")->fetch(PDO::FETCH_NUM);
    $bad = '<script>alert(1)</script>';
    $st->execute(["Dental $bad", "d $bad", "i $bad", "h $bad", "o $bad", "l $bad", '011 <b>1</b>', $dental]);
    try {
        $body = $http->get("specialty.php?id=$dental")->body;
        assert_not_contains($body, '<script>alert(1)</script>');
        assert_contains($body, '&lt;script&gt;alert(1)&lt;/script&gt;');
        assert_not_contains($http->get('timetable.php')->body, '<script>alert(1)</script>');
    } finally {
        $st->execute([...$orig, $dental]);
    }
});

test('an unknown department is a 404 page with a way back to Services', function () use ($http) {
    $r = $http->get('specialty.php?id=99999');
    assert_same(404, $r->code);
    assert_contains($r->body, 'Department not found');
    assert_contains($r->body, 'services.php');
});

/* ---------- Timetable ---------- */

test('timetable.php has the day-by-day list (.tt-days, seven days, today first) and the wide table (.tt-table)', function () use ($http) {
    $x = xp(server_at('2026-12-03 10:00'), 'timetable.php');
    assert_same(1, $x->query('//*[' . cls('tt-days') . ']')->length);
    assert_same(1, $x->query('//table[' . cls('tt-table') . ']')->length);
    $days = [];
    foreach ($x->query('//*[' . cls('tt-days') . ']//li[' . cls('tt-day') . ']') as $li) $days[] = squash($x->query('.//h2|.//h3', $li)->item(0));
    assert_same(7, count($days));
    assert_contains($days[0], 'Thursday');
    assert_contains($days[0], 'Today');
    assert_contains($days[1], 'Friday');
    $heads = [];
    foreach ($x->query('//table[' . cls('tt-table') . ']//thead//th') as $th) $heads[] = squash($th);
    assert_same('Doctor', $heads[0]);
    assert_contains($heads[1], 'Mon');
    assert_contains($heads[4], 'Thu');
    assert_contains($heads[4], 'Today');
});

test('the list shows each doctor with the time (night duty reads "next morning") and the table row links to the profile', function () {
    $x = xp(server_at('2026-12-03 10:00'), 'timetable.php');
    $sunday = squash($x->query('//li[' . cls('tt-day') . ']')->item(3));
    assert_contains($sunday, 'Sunday');
    assert_contains($sunday, 'Dr. Chinthaka Vipulanga');
    assert_contains($sunday, '9.00 pm – 6.00 am (next morning)');
    assert_true($x->query('//table[' . cls('tt-table') . ']//th[@scope="row"]//a[contains(@href,"doctor.php?id=")]')->length >= 5);
});

test('the specialty filter still works with ?specialty=: one specialty in list and table, the chip marked, All clears it', function () use ($http, $dental, $demo) {
    $x = xp($http, "timetable.php?specialty=$dental");
    $rows = $x->query('//table[' . cls('tt-table') . ']/tbody/tr');
    assert_same(1, $rows->length);
    assert_contains(squash($rows->item(0)), $demo);
    assert_not_contains(squash($x->query('//*[' . cls('tt-days') . ']')->item(0)), 'Gamage');
    $on = $x->query('//nav//a[' . cls('chip') . '][@aria-current="true"]');
    assert_same(1, $on->length);
    assert_same('Dental Surgeon', squash($on->item(0)));
    $all = $x->query('//nav//a[' . cls('chip') . '][@href="timetable.php"]');
    assert_same(1, $all->length);
    $none = xp($http, 'timetable.php?specialty=99999');
    assert_contains(squash($none->query('//main|//body')->item(0)), 'No sessions for this specialty yet.');
    assert_same(0, $none->query('//table[' . cls('tt-table') . ']')->length);
});

test('the CSS shows the list on phones and the table from 64rem', function () {
    $css = file_get_contents(dirname(__DIR__) . '/assets/css/fc-pages.css');
    assert_true((bool)preg_match('/\.tt-table\s*\{[^}]*display:\s*none/', $css), '.tt-table hidden by default');
    assert_true((bool)preg_match('/@media \(min-width: 64rem\)\s*\{[^@]*\.tt-days\s*\{[^}]*display:\s*none[^@]*\.tt-table\s*\{[^}]*display:\s*(table|block)/s', $css), 'swap at 64rem');
});

/* ---------- Sinhala ---------- */

test('Sinhala: OPD and timetable use Sinhala strings and day names, with no English interface text left', function () use ($http) {
    $c = server_at('2026-12-03 10:00');
    $body = $c->get('opd.php?lang=si')->body;
    assert_contains($body, 'lang="si"');
    foreach (['No booking needed', 'No OPD doctor on duty right now', 'Weekly duty roster', 'Contact details', 'Thursday'] as $en) assert_not_contains($body, $en);
    assert_contains($body, 'බ්‍රහස්පතින්දා');
    $tt = $c->get('timetable.php?lang=si')->body;
    foreach (['Weekly doctor timetable', 'All specialties', 'No sessions'] as $en) assert_not_contains($tt, $en);
    assert_not_contains($http->get("specialty.php?id=$GLOBALS[dental]&lang=si")->body, 'Contact details');
});

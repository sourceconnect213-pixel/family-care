<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The 24-hour dial on the home page (v3 Task 3): angles, server-rendered SVG, the empty day, midnight, both languages.
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db());
seed_sample_data(db());

function dial_lang(string $lang): void
{
    $_GET = ['lang' => $lang];
    $_COOKIE = [];
    i18n_reset();
}

function dial_xpath(string $svg): DOMXPath
{
    $d = new DOMDocument();
    assert_true($d->loadXML($svg), 'the dial is well-formed XML');
    $x = new DOMXPath($d);
    $x->registerNamespace('s', 'http://www.w3.org/2000/svg');
    return $x;
}

function dial_n(DOMXPath $x, string $class): int
{
    return $x->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' $class ')]")->length;
}

function dial_class(DOMXPath $x, string $class): DOMElement
{
    return $x->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' $class ')]")->item(0);
}

/** The sweep in degrees of an arc path "M x y A r r 0 large 1 x y" */
function arc_sweep(string $d): float
{
    preg_match('/^M ([\d.-]+) ([\d.-]+) A ([\d.-]+) [\d.-]+ 0 ([01]) 1 ([\d.-]+) ([\d.-]+)$/', $d, $m);
    $a = fn($x, $y) => fmod(rad2deg(atan2($x - 160, 160 - $y)) + 360, 360);
    $s = fmod($a((float)$m[5], (float)$m[6]) - $a((float)$m[1], (float)$m[2]) + 360, 360);
    if ($s < 0.5 && $m[4] === '1') $s = 360;
    return round($s, 1);
}

$day = ['now' => '18:30', 'opd' => true, 'count' => 2, 'sessions' => [
    ['doctor' => 'Dr. A', 'from' => '16:00', 'to' => '20:00'],
    ['doctor' => 'Dr. B', 'from' => '17:00', 'to' => '19:00'],
]];

test('dial_angle: minutes of the day as degrees clockwise from the top', function () {
    assert_same(0.0, dial_angle('00:00'));
    assert_same(90.0, dial_angle('06:00'));
    assert_same(277.5, dial_angle('18:30'));
    assert_same(360.0, dial_angle('24:00'));
});

test('dial_svg: two arcs, the OPD ring, the hand at now, and the times in the label', function () use ($day) {
    dial_lang('en');
    $svg = dial_svg($day);
    $x = dial_xpath($svg);
    assert_same(2, dial_n($x, 'dial__arc'));
    assert_same(1, dial_n($x, 'dial__opd'));
    assert_same(1, dial_n($x, 'dial__hand'));
    assert_same('rotate(277.5 160 160)', dial_class($x, 'dial__hand')->getAttribute('transform'));
    assert_contains($svg, 'viewBox="0 0 320 320"');
    assert_contains($svg, 'role="img"');
    $label = $x->query('/*')->item(0)->getAttribute('aria-label');
    foreach (['4.00 pm', '8.00 pm', '5.00 pm', '7.00 pm', 'OPD open all day'] as $s) assert_contains($label, $s);
    assert_contains($svg, '2 doctors today');
});

test('dial_svg: a day with no sessions still has the OPD ring and the hand, and says so', function () {
    dial_lang('en');
    $svg = dial_svg(['now' => '03:00', 'opd' => true, 'count' => 0, 'sessions' => []]);
    $x = dial_xpath($svg);
    assert_same(0, dial_n($x, 'dial__arc'));
    assert_same(1, dial_n($x, 'dial__opd'));
    assert_same(1, dial_n($x, 'dial__hand'));
    assert_contains($x->query('/*')->item(0)->getAttribute('aria-label'), t('dial.none'));
    assert_contains(t('dial.none'), 'no specialist sessions');
});

test('dial_svg: a session to 24:00 sweeps 30 degrees; one that crosses midnight is clipped at 24:00', function () {
    dial_lang('en');
    $x = dial_xpath(dial_svg(['now' => '12:00', 'opd' => true, 'count' => 1, 'sessions' => [['doctor' => 'A', 'from' => '22:00', 'to' => '24:00']]]));
    assert_same(30.0, arc_sweep(dial_class($x, 'dial__arc')->getAttribute('d')));
    $data = ['now' => '12:00', 'opd' => true, 'count' => 1, 'sessions' => [['doctor' => 'A', 'from' => '22:00', 'to' => '02:00']]];
    $x = dial_xpath(dial_svg($data));
    assert_same(30.0, arc_sweep(dial_class($x, 'dial__arc')->getAttribute('d')), 'to < from is clipped at 24:00');
    $x = dial_xpath(dial_svg(['now' => '12:00', 'opd' => true, 'count' => 1, 'sessions' => [['doctor' => 'A', 'from' => '00:00', 'to' => '24:00']]]));
    assert_same(360.0, arc_sweep(dial_class($x, 'dial__arc')->getAttribute('d')), 'a whole day is one full circle, not zero');
    $x = dial_xpath(dial_svg(['now' => '12:00', 'opd' => true, 'count' => 1, 'sessions' => [['doctor' => 'A', 'from' => '06:00', 'to' => '19:00']]]));
    assert_contains(dial_class($x, 'dial__arc')->getAttribute('d'), ' 0 1 1 '); // 195 degrees: the large-arc flag
});

test('dial_data: the demo clinic today, in start order, an overnight session clipped, leave and OPD shifts left out', function () {
    $t = (new DateTimeImmutable('2026-11-30 10:00', new DateTimeZone('Asia/Colombo')))->getTimestamp();
    $d = dial_data($t);
    assert_same('10:00', $d['now']);
    assert_same(true, $d['opd']);
    assert_true(count(array_filter($d['sessions'], fn($s) => $s['doctor'] === 'Demo doctor (preview only)' && $s['from'] === '16:00' && $s['to'] === '19:00' && $s['specialty'] !== '')) === 1, 'demo clinic');
    assert_same(0, count(array_filter($d['sessions'], fn($s) => $s['doctor'] === 'Dr. V.P. Gamage')), 'OPD shifts are not specialist sessions');
    $from = array_column($d['sessions'], 'from');
    $sorted = $from;
    sort($sorted);
    assert_same($sorted, $from);
    assert_true($d['count'] >= 4, 'distinct doctors today, OPD included: ' . $d['count']);
});

test('dial strings exist in English and Sinhala, and the label is never empty', function () use ($day) {
    foreach (['en', 'si'] as $lang) {
        dial_lang($lang);
        $x = dial_xpath(dial_svg($day));
        assert_true(trim($x->query('/*')->item(0)->getAttribute('aria-label')) !== '', "label in $lang");
        $x = dial_xpath(dial_svg(['now' => '03:00', 'opd' => true, 'count' => 0, 'sessions' => []]));
        assert_true(trim($x->query('/*')->item(0)->getAttribute('aria-label')) !== '', "empty-day label in $lang");
    }
    dial_lang('si');
    assert_contains(dial_svg($day), 'අද වෛද්‍යවරුන් 2');
});

test('dial_list shows every session of the day in plain text, an ended one too; arcs carry a title', function () {
    dial_lang('en');
    $data = ['now' => '23:00', 'opd' => true, 'count' => 1, 'sessions' => [['doctor' => 'Dr. A', 'specialty' => 'Dentist', 'from' => '08:00', 'to' => '10:00']]];
    $list = dial_list($data);
    assert_contains($list, 'Dr. A, Dentist, 8.00 am to 10.00 am');
    assert_not_contains($list, 'hidden');
    assert_contains(dial_svg($data), '<title>Dr. A, Dentist, 8.00 am to 10.00 am</title>');
    assert_same('', dial_list(['sessions' => []]));
});

test('dial: "1 doctor today" in the singular; the page carries its zone and date for the preview clock', function () {
    dial_lang('en');
    assert_contains(dial_svg(['now' => '03:00', 'opd' => true, 'count' => 1, 'sessions' => []]), '1 doctor today');
    $a = dial_attrs(time());
    assert_contains($a, 'data-tz="Asia/Colombo"');
    assert_contains($a, 'data-date="' . date('Y-m-d') . '"');
});

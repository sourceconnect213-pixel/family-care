<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Today's OPD doctor cards on the home page (opd_today_cards / opd_card_html) and the board's order:
// OPD shifts first, then the specialist clinics under their own heading. Uses the seeded roster (see board_test.php).
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/includes/functions.php';
require dirname(__DIR__) . '/tools/lib/sample_data.php';

set_test_contact(db());
seed_sample_data(db());

function at_local(string $local): int
{
    return (new DateTimeImmutable($local, new DateTimeZone('Asia/Colombo')))->getTimestamp();
}

function card_states(array $rows): array
{
    return array_map(fn($r) => [$r['schedule']['doctor_name'], $r['state']], $rows);
}

test('Monday 10:00: Perera on duty now, Gamage and Wijesundara later today, no specialist doctors', function () {
    assert_same([
        ['Dr. K.K.W. Perera', 'now'],
        ['Dr. V.P. Gamage', 'later'],
        ['Dr. N.P. Wijesundara', 'later'],
    ], card_states(opd_today_cards(at_local('2026-11-30 10:00'))));
});

test('Monday 18:00: Perera finished, Gamage on duty, Wijesundara later', function () {
    assert_same([
        ['Dr. K.K.W. Perera', 'done'],
        ['Dr. V.P. Gamage', 'now'],
        ['Dr. N.P. Wijesundara', 'later'],
    ], card_states(opd_today_cards(at_local('2026-11-30 18:00'))));
});

test('Tuesday 02:00: last night\'s doctor (Wijesundara) is shown on duty first', function () {
    $rows = card_states(opd_today_cards(at_local('2026-12-01 02:00')));
    assert_same(['Dr. N.P. Wijesundara', 'now'], $rows[0]);
});

test('a doctor on leave shows "Not in", and the card names the doctor, the times and the state', function () {
    $id = (int)db()->query("SELECT id FROM doctors WHERE name = 'Dr. V.P. Gamage'")->fetchColumn();
    db()->prepare("INSERT INTO leaves (doctor_id, leave_date, schedule_id, reason, created_at) VALUES (?, '2026-11-30', NULL, 'Away', ?)")->execute([$id, date('Y-m-d H:i:s')]);
    $lid = (int)db()->lastInsertId();
    try {
        $rows = opd_today_cards(at_local('2026-11-30 10:00'));
        $g = array_values(array_filter($rows, fn($r) => $r['schedule']['doctor_name'] === 'Dr. V.P. Gamage'))[0];
        assert_same('off', $g['state']);
        $html = opd_card_html($g);
        assert_contains($html, 'Dr. V.P. Gamage');
        assert_contains($html, t('board.not_in'));
        assert_contains($html, 'doctor.php?id=' . $id);
        $now = opd_card_html($rows[0]);
        assert_contains($now, t('status.on_duty'));
        assert_contains($now, 'class="pulse"');
    } finally {
        db()->prepare('DELETE FROM leaves WHERE id = ?')->execute([$lid]);
    }
});

test('the board lists the OPD shifts first, then the clinics under "Specialist clinics today"', function () {
    $now = at_local('2026-11-30 10:00');
    $kinds = array_map(fn($r) => $r['kind'], board_rows_shown(today_board($now)));
    assert_same(['now', 'next', 'tonight', 'clinic'], $kinds);
    $html = board_html(today_board($now), $now);
    assert_contains($html, e(t('board.clinics')));
    assert_true(strpos($html, 'Dr. N.P. Wijesundara') < strpos($html, e(t('board.clinics'))), 'OPD rows come before the clinics heading');
});

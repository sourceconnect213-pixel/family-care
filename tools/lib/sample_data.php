<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Sample data shared by the preview builder and the tests.
 * Needs includes/functions.php loaded. SMS stays off, so no real message is ever sent.
 */

/** A 70-character URL with no spaces, to prove long words wrap inside cards */
const SAMPLE_LONG_URL = 'https://example.org/health-information/patient-leaflets/long-link-1234';

/** @return array{demo_doctor_id:int, admin:array, staff:array, doctor:array} */
function seed_sample_data(PDO $pdo): array
{
    // Sample data includes a main admin with a published password: it must never reach a real database
    if (!db_is_scratch()) {
        throw new RuntimeException('seed_sample_data() only runs on a scratch database in the temp directory (FC_DB_PATH under ' . sys_get_temp_dir() . ').');
    }
    $pdo->prepare("INSERT INTO admins (username, name, password_hash, created_at, role, last_login_at) VALUES (?,?,?,?, 'main', ?)")
        ->execute(['admin', 'Main admin', password_hash('preview-only', PASSWORD_DEFAULT), date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
    $pdo->prepare("INSERT INTO admins (username, name, password_hash, created_at, role) VALUES (?,?,?,?, 'staff')")
        ->execute(['desk', 'Front desk', password_hash('preview-only', PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
    // The real specialists have no session times yet, so the booking demo uses one clearly marked demo doctor
    $dental = (int)$pdo->query("SELECT id FROM specialties WHERE name = 'Dental Surgeon'")->fetchColumn() ?: null;
    $pdo->prepare("INSERT INTO doctors (name, specialty_id, qualifications, bio, fee, active, created_at, booking_mode, username, login_enabled, password_hash)
        VALUES ('Demo doctor (preview only)', ?, 'Not a real doctor', ?, 1500, 1, ?, 'channel', 'demo', 1, ?)")
        ->execute([$dental, 'This profile only exists in the online preview, to show how booking works. Patient leaflet: ' . SAMPLE_LONG_URL, date('Y-m-d H:i:s'), password_hash('preview-only', PASSWORD_DEFAULT)]);
    $demoId = (int)$pdo->lastInsertId();
    $sst = $pdo->prepare("INSERT INTO schedules (doctor_id, weekday, start_time, end_time, max_patients, minutes_per_patient, room, active) VALUES (?, ?, '16:00', '19:00', 20, 9, 'Room 2', 1)");
    foreach ([0, 1, 2, 3, 4, 5, 6] as $w) $sst->execute([$demoId, $w]);
    // An article body with a very long unbroken URL (the layout must wrap it)
    $pdo->prepare("UPDATE posts SET body = COALESCE(body, '') || ? WHERE id = (SELECT MIN(id) FROM posts)")
        ->execute(["\n\nMore reading: " . SAMPLE_LONG_URL]);
    $pdo->exec("UPDATE settings SET svalue = 'FCare' WHERE skey = 'sms_sender_id'");
    $pdo->exec("UPDATE settings SET svalue = '0770000000' WHERE skey = 'official_number'");

    $names = ['Nimali Perera', 'Kasun Fernando', 'Dilani Jayasinghe', 'Ruwan Silva', 'Ishara Bandara', 'Chamara Wijesinghe',
              'Sanduni Rathnayake', 'Tharindu Gunawardena', 'Malini de Alwis', 'Pradeep Herath', 'Ayesha Nazeer', 'Kavindu Senanayake'];
    $notes = ['', '', 'Fever for 3 days', '', 'Follow-up visit, bringing reports', '', 'Child, 6 years', ''];
    $i = 0;
    foreach (doctors() as $doc) {
        foreach (array_slice(upcoming_sessions((int)$doc['id']), 0, 3, true) as $date => $sessions) {
            foreach ($sessions as $r) {
                if ($r['state'] !== 'open') continue;
                $n = 2 + ($i % 6);
                for ($k = 0; $k < $n; $k++, $i++) {
                    book_appointment((int)$r['schedule']['id'], $date, [
                        'name' => $names[$i % count($names)], 'phone' => '07' . str_pad((string)(10000000 + $i * 7919 % 89999999), 8, '0'),
                        'nic' => '', 'age' => (string)(5 + $i * 7 % 70), 'gender' => ['female', 'male'][$i % 2], 'notes' => $notes[$i % count($notes)],
                    ], $i % 3 ? 'online' : 'admin');
                }
            }
        }
    }
    // upcoming_sessions() skips today's sessions once online booking has closed; book those at the front desk so the
    // Today screens have patients whatever the hour
    foreach (sessions_on(date('Y-m-d')) as $r) {
        if ($r['state'] !== 'closed' || $r['booked']) continue;
        for ($k = 0; $k < 3; $k++, $i++) {
            book_appointment((int)$r['schedule']['id'], $r['date'], [
                'name' => $names[$i % count($names)], 'phone' => '07' . str_pad((string)(10000000 + $i * 7919 % 89999999), 8, '0'),
                'nic' => '', 'age' => (string)(5 + $i * 7 % 70), 'gender' => ['female', 'male'][$i % 2], 'notes' => '',
            ], 'admin');
        }
    }
    // A few already seen / finished so the screens show different states
    $pdo->exec("UPDATE appointments SET seen_by_doctor = 1 WHERE id % 3 = 0");
    $pdo->exec("UPDATE appointments SET status = 'arrived' WHERE id % 7 = 0");
    $pdo->exec("UPDATE appointments SET status = 'cancelled' WHERE id % 11 = 0");
    // Sample website messages for the Inbox
    $eq = $pdo->prepare("INSERT INTO enquiries (kind, ref_title, name, phone, email, subject, message, status, ip, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)");
    foreach ([
        ['health_check', 'Full body check', 'Ruwan Silva', '0771234501', null, null, 'Can I come this Saturday morning?', 'new'],
        ['course', 'Diploma in Nursing', 'Kavindi Perera', '0761234502', 'kavindi@example.com', null, 'A/L 2025, Biology stream', 'new'],
        ['job', 'General application (talent pool)', 'Sanduni Rathnayake', '0751234503', null, null, 'Registered nurse, 3 years experience.', 'in_progress'],
        ['contact', null, 'Ishara Bandara', '0711234504', null, 'Parking', 'Is there parking for patients?', 'done'],
    ] as $i => $m) $eq->execute([...$m, '127.0.0.1', date('Y-m-d H:i:s', time() - $i * 5400)]);

    // Sample SMS log (nothing is really sent)
    foreach ($pdo->query('SELECT ref FROM appointments ORDER BY id DESC LIMIT 4')->fetchAll(PDO::FETCH_COLUMN) as $ref) {
        $a = get_appointment_by_ref($ref);
        sms_log((int)$a['id'], sms_number($a['phone']), 'patient_booked', "Appointment confirmed. {$a['doctor_name']}, No. {$a['number']}. Ref {$a['ref']}", 'sent', 'Preview sample');
        sms_log((int)$a['id'], '94770000000', 'official_booked', "New channelling: {$a['doctor_name']} - No. {$a['number']}, {$a['patient_name']}. Ref {$a['ref']}", 'sent', 'Preview sample');
    }

    return [
        'demo_doctor_id' => $demoId,
        'admin' => ['admin', 'preview-only'],
        'staff' => ['desk', 'preview-only'],
        'doctor' => ['demo', 'preview-only'],
    ];
}

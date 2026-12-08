<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Sample data shared by the preview builder and the tests.
 * Needs includes/functions.php loaded. SMS stays off, so no real message is ever sent.
 */

/** A 70-character URL with no spaces, to prove long words wrap inside cards */
const SAMPLE_LONG_URL = 'https://example.org/health-information/patient-leaflets/long-link-1234';

const SAMPLE_PHOTOS = ['home', 'about', 'dept-opd', 'dept-paediatrics', 'dept-obgyn', 'dept-ultrasound', 'academy-nursing', 'post-dengue', 'post-numbers'];

/** Fixed upload name for a sample photo: 20 hex characters like a real upload (photo_url() refuses any other name), but the same every run */
function sample_photo_name(string $x): string
{
    return substr(md5("fc-sample-$x"), 0, 20) . '.jpg';
}

/** Copies assets/sample/<x>.jpg (and its _600 card) into the site uploads under sample_photo_name(); repeat runs overwrite, never pile up */
function sample_photo(string $x): string
{
    if (!is_dir(SITE_UPLOAD_DIR)) mkdir(SITE_UPLOAD_DIR, 0775, true);
    $name = sample_photo_name($x);
    foreach ([$x . '.jpg' => $name, $x . '_600.jpg' => photo_card_name($name)] as $from => $to) {
        copy(dirname(__DIR__, 2) . "/assets/sample/$from", SITE_UPLOAD_DIR . "/$to");
    }
    return $name;
}

/** Sample photos for the preview. Alt text describes the picture only: it is a stock-style image, not the real hospital */
function seed_sample_photos(PDO $pdo): void
{
    $set = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    $set->execute([sample_photo('home'), 'hero_image']);
    $set->execute(['Patients wait in a bright reception while a nurse helps someone at the counter (sample picture)', 'hero_image_alt']);
    $set->execute([sample_photo('about'), 'about_image']);
    $set->execute(['A two-storey white and light-blue hospital building with a ramp, palm trees and a three-wheeler outside (sample picture)', 'about_image_alt']);
    foreach (['OPD' => 'dept-opd', 'Paediatrician' => 'dept-paediatrics', 'Obstetrician & Gynaecologist' => 'dept-obgyn', 'Ultrasound Scan' => 'dept-ultrasound'] as $n => $x) {
        $pdo->prepare('UPDATE specialties SET image = ? WHERE name = ?')->execute([sample_photo($x), $n]);
    }
    $pdo->prepare('UPDATE courses SET image = ? WHERE title = ?')->execute([sample_photo('academy-nursing'), 'Diploma in Nursing']);
    foreach (['Dengue: when to see a doctor' => 'post-dengue', 'Know your numbers: blood sugar and blood pressure' => 'post-numbers'] as $n => $x) {
        $pdo->prepare('UPDATE posts SET image = ? WHERE title = ?')->execute([sample_photo($x), $n]);
    }
    // Photos & videos (gallery.php and the home band): four sample photos and one video link placeholder.
    // seed_sample_data() refuses a live database, so these never reach one.
    $add = $pdo->prepare('INSERT INTO media (kind, title, caption, file, url, video_id, on_home, published, sort_order, created_at) VALUES (?,?,?,?,?,?,1,1,?,?)');
    $n = 0;
    foreach ([
        'home' => ['Reception and waiting area', 'Patients are welcomed at the front desk (sample picture).'],
        'dept-opd' => ['OPD consultation room', 'Where walk-in patients see the doctor (sample picture).'],
        'dept-paediatrics' => ['Children\'s clinic', 'A calm room for young patients and parents (sample picture).'],
        'dept-ultrasound' => ['Ultrasound scan room', 'Scans are done here by appointment (sample picture).'],
    ] as $x => [$title, $caption]) $add->execute(['photo', $title, $caption, sample_photo_name($x), null, null, ++$n, date('Y-m-d H:i:s')]);
    $add->execute(['video_link', 'A short tour (sample video)', 'A placeholder video until the hospital adds its own.', null, 'https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'aqz-KE-bpKQ', ++$n, date('Y-m-d H:i:s')]);
}

/** Six sample health checks (name, price, tag, report hours, tests one per line) for the preview and the tests */
function seed_sample_packages(PDO $pdo): void
{
    $st = $pdo->prepare('INSERT INTO packages (name, price, tests, note, report_hours, tag, sort_order, active) VALUES (?,?,?,?,?,?,?,1)');
    foreach ([
        ['Full Body Check', 9500, "Full blood count\nFasting blood sugar\nLipid profile\nLiver function tests\nSerum creatinine\nUrine full report\nECG", 'Fasting for 10 hours before the test.', 24, 'fullbody'],
        ['Diabetes Care Check', 4200, "Fasting blood sugar\nHbA1c\nUrine albumin\nSerum creatinine\nLipid profile", 'Bring your current medicine list.', 6, 'diabetes'],
        ['Heart Health Check', 7800, "ECG\nLipid profile\nFasting blood sugar\nBlood pressure review\nCardiac risk consultation", '', 24, 'heart'],
        ['Kidney and Liver Check', 5600, "Serum creatinine\nBlood urea\nSerum electrolytes\nLiver function tests\nUrine full report", 'Drink water normally before the test.', 12, null],
        ['Women\'s Health Check', 8600, "Full blood count\nThyroid function (TSH)\nFasting blood sugar\nUrine full report\nPap smear\nBreast examination", 'Best done between periods.', 48, 'women'],
        ['Senior Citizen Check', 8900, "Full blood count\nFasting blood sugar\nLipid profile\nKidney function tests\nECG\nBone health screen", 'A relative is welcome to stay with you.', 24, 'seniors'],
    ] as $i => [$name, $price, $tests, $note, $hours, $tag]) $st->execute([$name, $price, $tests, $note, $hours, $tag, $i + 1]);
}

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
    // Optional profile details, so the preview shows the experience line, section bar, service chips and education list
    $det = $pdo->prepare('UPDATE doctors SET experience_years = ?, reg_no = ?, services = ?, education = ? WHERE id = ?');
    $det->execute([12, '12345', "Root canal treatment\nScaling and polishing\nChild dental care\nTooth extraction", "MBBS (Colombo)\nMS (Dental Surgery), PGIM Colombo", $demoId]);
    foreach ($pdo->query("SELECT id FROM doctors WHERE booking_mode = 'channel' AND id <> $demoId ORDER BY id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN) as $k => $did) {
        $det->execute([[8, 21][$k], (string)(20000 + $did), "Consultation\nFollow-up care", "MBBS (Colombo)", $did]);
    }
    $sst = $pdo->prepare("INSERT INTO schedules (doctor_id, weekday, start_time, end_time, max_patients, minutes_per_patient, room, active) VALUES (?, ?, '16:00', '19:00', 20, 9, 'Room 2', 1)");
    foreach ([0, 1, 2, 3, 4, 5, 6] as $w) $sst->execute([$demoId, $w]);
    // An article body with a very long unbroken URL (the layout must wrap it)
    $pdo->prepare("UPDATE posts SET body = COALESCE(body, '') || ? WHERE id = (SELECT MIN(id) FROM posts)")
        ->execute(["\n\nMore reading: " . SAMPLE_LONG_URL]);
    seed_sample_photos($pdo);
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

    seed_sample_packages($pdo);

    return [
        'demo_doctor_id' => $demoId,
        'admin' => ['admin', 'preview-only'],
        'staff' => ['desk', 'preview-only'],
        'doctor' => ['demo', 'preview-only'],
    ];
}

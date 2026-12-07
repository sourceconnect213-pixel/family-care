<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Not a *_test.php file. Builds a database as it was at schema version N, or upgrades it the way
// production does (db() runs db_migrate()) and prints what is in it as JSON.
// Usage: php upgrade_scenario.php build <N>   |   php upgrade_scenario.php upgrade      (FC_DB_PATH = the database)
require dirname(__DIR__, 2) . '/includes/db.php';

$mode = $argv[1] ?? '';

if ($mode === 'build') {
    $n = (int)$argv[2];
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $auto = 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (skey VARCHAR(64) PRIMARY KEY, svalue TEXT)');
    foreach ([1 => 'db_migrate_v1', 2 => 'db_migrate_v2', 3 => 'db_migrate_v3', 4 => 'db_migrate_v4'] as $v => $fn) {
        if ($n >= $v) $fn($pdo, $auto, 'TEXT', 'TEXT', '');
    }
    if ($n >= 5) db_migrate_v5($pdo);
    if ($n >= 6) db_migrate_v6($pdo);
    if ($n >= 7) {
        // v7 asks db() for taken usernames, and db() would migrate this half-built file. A high version number
        // makes that nested db() leave the file alone; v7 then sets the version back to 7.
        $pdo->exec("UPDATE settings SET svalue = '99' WHERE skey = 'schema_version'");
        db_migrate_v7($pdo);
    }
    if ($n >= 8) db_migrate_v8($pdo);
    if ($n >= 9) db_migrate_v9($pdo);

    $now = '2026-01-01 10:00:00';
    $adm = $pdo->prepare('INSERT INTO admins (username, name, password_hash, created_at' . ($n >= 6 ? ', role' : '') . ') VALUES (?,?,?,?' . ($n >= 6 ? ',?' : '') . ')');
    $adm->execute(['boss', 'The Boss', 'x', $now, ...($n >= 6 ? ['main'] : [])]);
    $adm->execute(['helper', 'The Helper', 'x', $now, ...($n >= 6 ? ['staff'] : [])]);

    $cols = 'name, specialty_id, fee, active, created_at' . ($n >= 2 ? ', username, login_enabled, password_hash' : '');
    $pdo->prepare("INSERT INTO doctors ($cols) VALUES (?,?,?,?,?" . ($n >= 2 ? ',?,?,?' : '') . ')')
        ->execute(['Dr. Real Person', null, 1000, 1, $now, ...($n >= 2 ? ['real.person', 1, 'x'] : [])]);
    $docId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO schedules (doctor_id, weekday, start_time, end_time, max_patients, minutes_per_patient, room, active) VALUES (?,3,'16:00','19:00',20,10,'Room 1',1)")->execute([$docId]);
    $schId = (int)$pdo->lastInsertId();
    $appt = $pdo->prepare("INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, status, source, created_at) VALUES (?,?,?,?,?,?,?,'booked','online',?)");
    $appt->execute(['FCUPG0001', $docId, $schId, '2030-01-02', 1, 'Upgrade Patient', '0771111111', $now]);

    if ($n < 4) { // a booking made against a sample doctor that v4 replaces
        $s = $pdo->query("SELECT d.id AS did, sc.id AS sid FROM doctors d JOIN schedules sc ON sc.doctor_id = d.id WHERE d.name = 'Dr. Sample Doctor A' LIMIT 1")->fetch();
        $appt->execute(['FCUPG0002', $s['did'], $s['sid'], '2030-01-07', 1, 'Sample Patient', '0772222222', $now]);
    }
    exit;
}

if ($mode === 'upgrade') {
    $pdo = db();
    echo json_encode([
        'version' => (int)$pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn(),
        'admins' => $pdo->query('SELECT username, role FROM admins ORDER BY id')->fetchAll(),
        'doctors' => $pdo->query('SELECT name, username, active FROM doctors ORDER BY id')->fetchAll(),
        'appointments' => $pdo->query('SELECT a.ref, a.patient_name, a.number, d.name AS doctor, d.active AS doctor_active
            FROM appointments a JOIN doctors d ON d.id = a.doctor_id ORDER BY a.id')->fetchAll(),
    ]), "\n";
    exit;
}

fwrite(STDERR, "usage: build <N> | upgrade\n");
exit(2);

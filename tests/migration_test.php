<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins the schema version (DB_SCHEMA_VERSION, now 22): fresh databases have it, and an older database keeps its data when upgraded.
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/includes/functions.php';

test('a fresh database is at version ' . DB_SCHEMA_VERSION . ' with the translations table and specialties.name_si', function () {
    assert_same((string)DB_SCHEMA_VERSION, setting('schema_version'));
    $pdo = db();
    $pdo->query('SELECT tkey, si, reviewed, updated_at FROM translations')->fetchAll();
    $pdo->query('SELECT name_si FROM specialties')->fetchAll();
    assert_same('', setting('hero_image_alt'));
    assert_same('', setting('about_image_alt'));
    assert_true(true);
});

foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9] as $from) {
    test("a version $from database keeps its booking when upgraded to the current version", function () use ($from) {
        $script = __DIR__ . '/fixtures/upgrade_scenario.php';
        $env = scratch_database_env();
        $run = function (array $args) use ($script, $env): string {
            $p = proc_open([PHP_BINARY, $script, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env + getenv());
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            if (proc_close($p) !== 0) throw new RuntimeException("scenario failed: $err $out");
            return $out;
        };
        $run(['build', (string)$from]);
        $r = json_decode($run(['upgrade']), true);
        assert_same(DB_SCHEMA_VERSION, $r['version']);
        $byRef = array_column($r['appointments'], null, 'ref');
        assert_same('Upgrade Patient', $byRef['FCUPG0001']['patient_name'] ?? null);
    });
}

/**
 * A migration that ran halfway (a timeout or a dropped connection after an ALTER, or two requests upgrading at the
 * same moment) must finish on the next request instead of failing on the same ALTER forever.
 */
foreach ([
    6 => ['from' => 5, 'sql' => ["ALTER TABLE admins ADD COLUMN role VARCHAR(10) NOT NULL DEFAULT 'staff'", 'ALTER TABLE admins ADD COLUMN last_login_at VARCHAR(19)']],
    7 => ['from' => 6, 'sql' => ['ALTER TABLE doctors ADD COLUMN must_change_password INT NOT NULL DEFAULT 0']],
    8 => ['from' => 7, 'sql' => ['CREATE TABLE translations (tkey VARCHAR(100) PRIMARY KEY, si TEXT NULL, reviewed INT NOT NULL DEFAULT 0, updated_at VARCHAR(19))', 'ALTER TABLE specialties ADD COLUMN name_si VARCHAR(255)']],
] as $v => $case) {
    test("a version {$case['from']} database whose v$v changes are already partly applied still upgrades to the current version", function () use ($case) {
        $script = __DIR__ . '/fixtures/upgrade_scenario.php';
        $env = scratch_database_env();
        $run = function (array $args) use ($script, $env): string {
            $p = proc_open([PHP_BINARY, $script, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env + getenv());
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            if (proc_close($p) !== 0) throw new RuntimeException("scenario failed: $err $out");
            return $out;
        };
        $run(['build', (string)$case['from']]);
        $pdo = scratch_database_connect($env);
        foreach ($case['sql'] as $sql) $pdo->exec($sql);
        $pdo = null;
        $r = json_decode($run(['upgrade']), true);
        assert_true(is_array($r), 'the upgrade printed JSON');
        assert_same(DB_SCHEMA_VERSION, $r['version']);
        $byRef = array_column($r['appointments'], null, 'ref');
        assert_same('Upgrade Patient', $byRef['FCUPG0001']['patient_name'] ?? null);
        // accounts from before roles existed keep full access, even when the role column came from a half-finished run
        if ($case['from'] === 5) assert_same(['main', 'main'], array_column($r['admins'], 'role'));
    });
}

test('v9 renames F Care Hospital to Care Hospital', function () {
    $pdo = db();
    $get = fn(string $k) => $pdo->query("SELECT svalue FROM settings WHERE skey = '$k'")->fetchColumn();
    $set = $pdo->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    $set->execute(['F Care Hospital', 'hospital_name']);
    $set->execute(['Visit F Care today', 'tagline']);
    $pdo->prepare('INSERT INTO pages (slug, title, summary, body, updated_at) VALUES (?,?,?,?,?)')->execute(['v9-test', 'About', 'x', 'F Care Hospital looks after families.', '2026-01-01 00:00:00']);
    db_migrate_v9($pdo);
    assert_same('Care Hospital', $get('hospital_name'));
    assert_same('Visit Care Hospital today', $get('tagline'));
    $body = $pdo->query("SELECT body FROM pages WHERE slug = 'v9-test'")->fetchColumn();
    assert_true(str_contains($body, 'Care Hospital looks after'), 'page body renamed');
    $left = array_keys(array_filter($pdo->query('SELECT skey, svalue FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR), fn($v) => str_contains((string)$v, 'F Care')));
    assert_same([], $left);
    assert_same('9', $get('schema_version'));
    $set->execute(['City Care', 'hospital_name']);
    db_migrate_v9($pdo);
    assert_same('City Care', $get('hospital_name'));
    $pdo->exec("DELETE FROM pages WHERE slug = 'v9-test'");
});

test('v10 creates media', function () {
    $pdo = db();
    db_migrate_v10($pdo); // the v9 test above set the version back to 9; running v10 again is harmless
    assert_same('10', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
    $pdo->exec("INSERT INTO media (kind, title, created_at) VALUES ('photo', 'v10 check', '2026-01-01 00:00:00')");
    $row = $pdo->query("SELECT id, kind, title, caption, file, poster, url, video_id, on_home, published, sort_order, created_at FROM media WHERE title = 'v10 check'")->fetch();
    assert_same(0, (int)$row['on_home']);
    assert_same(1, (int)$row['published']);
    $refused = false;
    try { $pdo->exec("INSERT INTO media (kind, title) VALUES ('script', 'x')"); } catch (PDOException $e) { $refused = true; }
    assert_true($refused, 'an unknown kind is refused');
    db_migrate_v10($pdo);
    assert_same('v10 check', $pdo->query("SELECT title FROM media WHERE title = 'v10 check'")->fetchColumn());
    $pdo->exec("DELETE FROM media WHERE title = 'v10 check'");
});

test('v11 adds doctors.avatar defaulting to coat', function () {
    $pdo = db();
    db_migrate_v11($pdo);
    assert_same('11', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
    $col = null;
    if (db_is_pgsql()) {
        $col = $pdo->query("SELECT column_default AS dflt_value FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'doctors' AND column_name = 'avatar'")->fetch() ?: null;
        if ($col) $col['dflt_value'] = preg_replace('/::[a-z ]+(\(\d+\))?$/', '', (string)$col['dflt_value']);
    } else {
        foreach ($pdo->query('PRAGMA table_info(doctors)') as $c) if ($c['name'] === 'avatar') $col = $c;
    }
    assert_true($col !== null, 'avatar column exists');
    assert_same("'coat'", $col['dflt_value']);
    assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM doctors WHERE avatar <> 'coat'")->fetchColumn());
    db_migrate_v11($pdo); // harmless to run twice
});

test('v13 turns the old sample health checks off and leaves real ones alone', function () {
    $pdo = db();
    $pdo->exec("INSERT INTO packages (name, price, note, active) VALUES ('Old sample', 1, 'x (Sample package and price: edit in Admin → Health checks.)', 1), ('Real check', 2, 'Fasting needed', 1)");
    $was = setting('schema_version');
    try {
        db_migrate_v13($pdo);
        db_migrate_v13($pdo); // harmless to run twice
    } finally {
        $pdo->prepare("UPDATE settings SET svalue = ? WHERE skey = 'schema_version'")->execute([$was]);
    }
    assert_same(0, (int)$pdo->query("SELECT active FROM packages WHERE name = 'Old sample'")->fetchColumn());
    assert_same(1, (int)$pdo->query("SELECT active FROM packages WHERE name = 'Real check'")->fetchColumn());
    $pdo->exec("DELETE FROM packages WHERE name IN ('Old sample', 'Real check')");
});

test('v14 adds the four optional doctor columns, harmless to run twice', function () {
    $pdo = db();
    try {
        db_migrate_v14($pdo);
        db_migrate_v14($pdo);
    } finally {
        $pdo->exec("UPDATE settings SET svalue = '" . DB_SCHEMA_VERSION . "' WHERE skey = 'schema_version'");
    }
    foreach (['experience_years', 'reg_no', 'services', 'education'] as $c) assert_true(db_has_column($pdo, 'doctors', $c), $c);
});

test('v15 adds the empty social media settings once and keeps a filled one, version 15', function () {
    $pdo = db();
    $pdo->exec("UPDATE settings SET svalue = 'https://facebook.com/x' WHERE skey = 'facebook_url'");
    $pdo->exec("DELETE FROM settings WHERE skey = 'tiktok_url'");
    db_migrate_v15($pdo);
    db_migrate_v15($pdo);
    $get = fn($k) => $pdo->query("SELECT svalue FROM settings WHERE skey = '$k'")->fetchColumn();
    assert_same('https://facebook.com/x', $get('facebook_url'));
    assert_same('', $get('tiktok_url'));
    assert_same(1, (int)$pdo->query("SELECT COUNT(*) FROM settings WHERE skey = 'youtube_url'")->fetchColumn());
    assert_same('15', $get('schema_version'));
    $pdo->exec("UPDATE settings SET svalue = '' WHERE skey = 'facebook_url'");
    db_migrate_v16($pdo);
});

test('v16 adds the front desk tables, renames Ultrasound Scan to Radiologist, version 16, harmless twice', function () {
    $pdo = db();
    db_migrate_v16($pdo);
    db_migrate_v16($pdo);
    foreach (['patients', 'otp_codes', 'lab_tests', 'invoices', 'invoice_items', 'payments', 'doctor_faqs'] as $t) {
        $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
    }
    foreach ([['appointments', 'patient_id'], ['lab_reports', 'invoice_id'], ['doctors', 'title'], ['doctors', 'pending']] as [$t, $c]) assert_true(db_has_column($pdo, $t, $c), "$t.$c");
    assert_same(0, (int)$pdo->query("SELECT COUNT(*) FROM specialties WHERE name = 'Ultrasound Scan'")->fetchColumn());
    assert_same(1, (int)$pdo->query("SELECT COUNT(*) FROM specialties WHERE name = 'Radiologist'")->fetchColumn());
    assert_same('5000', setting('online_channel_price'));
    assert_same('16', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
    db_migrate_v17($pdo);
});

test('v17 adds the reviews table and sign-in codes by SMS, version 17, harmless twice', function () {
    $pdo = db();
    $pdo->exec("DELETE FROM settings WHERE skey = 'otp_channel'");
    db_migrate_v17($pdo);
    db_migrate_v17($pdo);
    $pdo->query('SELECT id, name, detail, quote, lang, doctor_id, active, sort_order FROM testimonials')->fetchAll();
    assert_same('sms', $pdo->query("SELECT svalue FROM settings WHERE skey = 'otp_channel'")->fetchColumn());
    assert_same(1, (int)$pdo->query("SELECT COUNT(*) FROM settings WHERE skey = 'otp_channel'")->fetchColumn());
    assert_same('17', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
    db_migrate_v18($pdo);
});

test('v18 adds admins.print_name and the empty hospital years-of-experience setting once, version 18, harmless twice', function () {
    $pdo = db();
    $pdo->exec("DELETE FROM settings WHERE skey = 'experience_years_hospital'");
    db_migrate_v18($pdo);
    db_migrate_v18($pdo);
    assert_true(db_has_column($pdo, 'admins', 'print_name'), 'admins.print_name');
    assert_same('', $pdo->query("SELECT svalue FROM settings WHERE skey = 'experience_years_hospital'")->fetchColumn());
    assert_same(1, (int)$pdo->query("SELECT COUNT(*) FROM settings WHERE skey = 'experience_years_hospital'")->fetchColumn());
    assert_same('18', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
});

test('v19 adds the Firebase sign-in settings once, switched off, version 19, harmless twice', function () {
    $pdo = db();
    $pdo->exec("DELETE FROM settings WHERE skey LIKE 'firebase_%'");
    $pdo->exec("INSERT INTO settings (skey, svalue) VALUES ('firebase_project_id', 'kept-project')");
    db_migrate_v19($pdo);
    db_migrate_v19($pdo);
    $fb = $pdo->query("SELECT skey, svalue FROM settings WHERE skey LIKE 'firebase_%' ORDER BY skey")->fetchAll(PDO::FETCH_KEY_PAIR);
    assert_same(['firebase_api_key' => '', 'firebase_auth_domain' => '', 'firebase_enabled' => '0', 'firebase_project_id' => 'kept-project'], $fb);
    assert_same('19', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
});

test('v20 adds the sessions and files tables (Vercel: sessions and uploads in the database), version 20, harmless twice', function () {
    $pdo = db();
    db_migrate_v20($pdo);
    db_migrate_v20($pdo);
    $pdo->query('SELECT id, data, updated_at FROM sessions')->fetchAll();
    $pdo->query('SELECT fkey, content, content_type, size, created_at FROM files')->fetchAll();
    assert_same('20', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
    assert_same((string)DB_SCHEMA_VERSION, setting('schema_version'));
    if (db_is_pgsql()) {
        // Row Level Security covers the new tables too (db_pg_secure() after the migration)
        $rls = $pdo->query("SELECT relname, relrowsecurity FROM pg_class WHERE relname IN ('sessions', 'files') AND relnamespace = current_schema()::regnamespace ORDER BY relname")->fetchAll(PDO::FETCH_KEY_PAIR);
        assert_same(['files' => true, 'sessions' => true], $rls);
    }
});

test('v21 adds admins.removed_at (removed staff accounts keep their records), version 21, harmless twice', function () {
    $pdo = db();
    db_migrate_v21($pdo);
    db_migrate_v21($pdo);
    assert_true(db_has_column($pdo, 'admins', 'removed_at'));
    assert_same('21', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
});

test('v22 adds schedules.on_date (one-day extra sessions), version 22, harmless twice', function () {
    $pdo = db();
    db_migrate_v22($pdo);
    db_migrate_v22($pdo);
    assert_true(db_has_column($pdo, 'schedules', 'on_date'));
    assert_same('22', $pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn());
});

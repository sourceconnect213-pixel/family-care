<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins schema version 8: fresh databases have it, and an older database keeps its data when upgraded.
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/includes/functions.php';

test('a fresh database is at version 8 with the translations table and specialties.name_si', function () {
    assert_same('8', setting('schema_version'));
    $pdo = db();
    $pdo->query('SELECT tkey, si, reviewed, updated_at FROM translations')->fetchAll();
    $pdo->query('SELECT name_si FROM specialties')->fetchAll();
    assert_same('', setting('hero_image_alt'));
    assert_same('', setting('about_image_alt'));
    assert_true(true);
});

foreach ([1, 2, 3, 4, 5, 6, 7] as $from) {
    test("a version $from database keeps its booking when upgraded to version 8", function () use ($from) {
        $script = __DIR__ . '/fixtures/upgrade_scenario.php';
        $base = tempnam(sys_get_temp_dir(), 'fc-mig-');
        $db = $base . '.sqlite';
        on_test_exit(function () use ($base, $db) {
            foreach (['', '-wal', '-shm'] as $s) @unlink($db . $s);
            @unlink($base);
        });
        $run = function (array $args) use ($script, $db): string {
            $p = proc_open([PHP_BINARY, $script, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), ['FC_DB_PATH' => $db] + getenv());
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            if (proc_close($p) !== 0) throw new RuntimeException("scenario failed: $err $out");
            return $out;
        };
        $run(['build', (string)$from]);
        $r = json_decode($run(['upgrade']), true);
        assert_same(8, $r['version']);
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
    test("a version {$case['from']} database whose v$v changes are already partly applied still upgrades to version 8", function () use ($case) {
        $script = __DIR__ . '/fixtures/upgrade_scenario.php';
        $base = tempnam(sys_get_temp_dir(), 'fc-mig-');
        $db = $base . '.sqlite';
        on_test_exit(function () use ($base, $db) {
            foreach (['', '-wal', '-shm'] as $s) @unlink($db . $s);
            @unlink($base);
        });
        $run = function (array $args) use ($script, $db): string {
            $p = proc_open([PHP_BINARY, $script, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), ['FC_DB_PATH' => $db] + getenv());
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            if (proc_close($p) !== 0) throw new RuntimeException("scenario failed: $err $out");
            return $out;
        };
        $run(['build', (string)$case['from']]);
        $pdo = new PDO('sqlite:' . $db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ($case['sql'] as $sql) $pdo->exec($sql);
        $pdo = null;
        $r = json_decode($run(['upgrade']), true);
        assert_true(is_array($r), 'the upgrade printed JSON');
        assert_same(8, $r['version']);
        $byRef = array_column($r['appointments'], null, 'ref');
        assert_same('Upgrade Patient', $byRef['FCUPG0001']['patient_name'] ?? null);
        // accounts from before roles existed keep full access, even when the role column came from a half-finished run
        if ($case['from'] === 5) assert_same(['main', 'main'], array_column($r['admins'], 'role'));
    });
}

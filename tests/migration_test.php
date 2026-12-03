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

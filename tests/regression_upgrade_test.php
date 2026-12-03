<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins: a database built at any older schema version keeps its bookings, admins and doctors when upgraded.
require __DIR__ . '/lib/harness.php';

$script = __DIR__ . '/fixtures/upgrade_scenario.php';

/** Run the scenario script against its own database file; returns its stdout */
function run_scenario(string $script, string $db, array $args): string
{
    $p = proc_open([PHP_BINARY, $script, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), ['FC_DB_PATH' => $db] + getenv());
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $code = proc_close($p);
    if ($code !== 0) throw new RuntimeException("scenario " . implode(' ', $args) . " failed ($code): $err $out");
    return $out;
}

foreach ([1, 2, 3, 4, 5, 6, 7] as $n) {
    test("a version $n database keeps its data when upgraded", function () use ($script, $n) {
        $base = tempnam(sys_get_temp_dir(), 'fc-upg-');
        $db = $base . '.sqlite';
        on_test_exit(function () use ($base, $db) {
            foreach (['', '-wal', '-shm'] as $s) @unlink($db . $s);
            @unlink($base);
        });
        run_scenario($script, $db, ['build', (string)$n]);
        $r = json_decode(run_scenario($script, $db, ['upgrade']), true);
        assert_true(is_array($r), 'upgrade should print JSON');
        assert_true($r['version'] >= 7, 'schema should be at least version 7');

        // bookings survive, with their numbers
        $byRef = array_column($r['appointments'], null, 'ref');
        assert_same('Upgrade Patient', $byRef['FCUPG0001']['patient_name'] ?? null);
        assert_same('Dr. Real Person', $byRef['FCUPG0001']['doctor'] ?? null);
        assert_same(1, (int)$byRef['FCUPG0001']['number']);
        if ($n < 4) {
            // v4 replaces the sample doctors; one that has a booking is hidden, never deleted
            assert_same('Sample Patient', $byRef['FCUPG0002']['patient_name'] ?? null, 'booking on a sample doctor');
            assert_same(0, (int)$byRef['FCUPG0002']['doctor_active'], 'sample doctor with a booking is hidden');
        }

        // existing admins become main (from version 6 the stored role is kept)
        $roles = array_column($r['admins'], 'role', 'username');
        assert_same(2, count($roles));
        assert_same('main', $roles['boss']);
        assert_same($n < 6 ? 'main' : 'staff', $roles['helper']);

        // doctor usernames: kept when they already had one, otherwise every doctor gets one
        $users = array_column($r['doctors'], 'username', 'name');
        assert_same($n >= 2 ? 'real.person' : 'dr.person', $users['Dr. Real Person']);
        foreach ($r['doctors'] as $d) assert_true((string)$d['username'] !== '', $d['name'] . ' should have a username');
        assert_same(count($r['doctors']), count(array_unique(array_column($r['doctors'], 'username'))), 'usernames are unique');
    });
}

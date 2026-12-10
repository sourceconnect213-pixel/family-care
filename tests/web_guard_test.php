<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// The test suite and the build tools must never run from the web, and sample data must never reach a real
// database (final review C1): every PHP file under tests/ and tools/ starts with a CLI guard, both folders carry a
// deny-all .htaccess, seed_sample_data() refuses a database outside the temp directory, and a request through
// `php -S` to a guarded file answers 404 without creating or touching any database.
require __DIR__ . '/lib/harness.php';
require_once dirname(__DIR__) . '/includes/db.php';
require __DIR__ . '/lib/http.php';

$root = dirname(__DIR__);

/** Every PHP file under tests/ and tools/ that is part of the repository (not node_modules or build output) */
function guarded_php_files(string $root): array
{
    $out = [];
    foreach (['tests', 'tools'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS),
            fn($f) => !in_array($f->getFilename(), ['node_modules', 'out'], true)
        ));
        foreach ($it as $f) if (preg_match('/\.(php|phtml)$/', $f->getFilename())) $out[] = $f->getPathname();
    }
    sort($out);
    return $out;
}

test('every PHP file under tests/ and tools/ starts with a CLI-only guard', function () use ($root) {
    $files = guarded_php_files($root);
    assert_true(count($files) > 20, 'found the test and tool files');
    $bad = [];
    foreach ($files as $f) {
        $lines = file($f, FILE_IGNORE_NEW_LINES);
        // the guard is the first statement: line 2, straight after "<?php"
        $ok = ($lines[0] ?? '') === '<?php' && preg_match("/^if \\(PHP_SAPI !== 'cli'( && PHP_SAPI !== 'cli-server')?\\) \\{ http_response_code\\(404\\); exit; \\}$/", $lines[1] ?? '');
        if (!$ok) $bad[] = substr($f, strlen($root) + 1);
    }
    assert_same([], $bad, 'files without the guard on line 2');
});

test('tests/ and tools/ deny every web request (Apache 2.4 and 2.2)', function () use ($root) {
    foreach (['tests', 'tools'] as $dir) {
        $f = "$root/$dir/.htaccess";
        assert_true(is_file($f), "$dir/.htaccess exists");
        $h = file_get_contents($f);
        assert_contains($h, 'Require all denied');
        assert_contains($h, 'Deny from all');
    }
});

test('seed_sample_data() refuses a database outside the temp directory', function () use ($root) {
    $code = 'require "includes/functions.php"; require "tools/lib/sample_data.php";'
        . ' try { seed_sample_data(getenv("FC_GUARD_USE_DB") ? db() : new PDO("sqlite::memory:")); echo "SEEDED"; } catch (RuntimeException $e) { echo "REFUSED: ", $e->getMessage(); }';
    $run = function (array $env) use ($code, $root) {
        $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($proc);
        return $out;
    };
    $env = getenv();
    // No FC_DB_PATH at all: the real data/family_care.sqlite would be the active database. db() is never called,
    // so nothing is created or migrated; the refusal comes first. With PostgreSQL, no FC_DB_SCHEMA means the live
    // schema, care.
    unset($env['FC_DB_PATH'], $env['FC_DB_SCHEMA']);
    $out = $run($env);
    assert_contains($out, 'REFUSED: seed_sample_data() only runs on a scratch database');
    assert_not_contains($out, 'SEEDED');
    // A database in a folder outside the temp directory
    $out = $run(['FC_DB_PATH' => "$root/tools/out/not-temp/guard.sqlite"] + $env);
    assert_contains($out, 'REFUSED: seed_sample_data() only runs on a scratch database');
    assert_true(!file_exists("$root/tools/out/not-temp"), 'no folder or database was created');
    if (db_is_pgsql()) {
        // A schema whose name is not fc_scratch_…, on the same server
        $out = $run(['FC_DB_SCHEMA' => 'fc_live_guard'] + $env);
        assert_contains($out, 'REFUSED: seed_sample_data() only runs on a scratch database');
    }
    // A database in the temp directory (what tests/run.php, check-pages and build-preview use) is accepted
    $out = $run(['FC_DB_PATH' => (string)getenv('FC_DB_PATH'), 'FC_GUARD_USE_DB' => '1'] + (db_is_pgsql() ? ['FC_DB_SCHEMA' => DB_SCHEMA] : []) + $env);
    assert_contains($out, 'SEEDED');
});

test('a web request to a test or tool file answers 404 and writes nothing', function () use ($root) {
    // The server's database is a path outside the temp directory that does not exist: if any guarded file got
    // past its guard and opened the database, the file would appear.
    $dbDir = "$root/tools/out/web-guard-" . getmypid();
    $dbPath = "$dbDir/live.sqlite";
    $saved = getenv('FC_DB_PATH');
    $savedSchema = getenv('FC_DB_SCHEMA');
    putenv("FC_DB_PATH=$dbPath");
    if (db_is_pgsql()) putenv('FC_DB_SCHEMA=fc_live_guard'); // not a scratch schema; it does not exist
    try {
        $base = start_server();
    } finally {
        putenv("FC_DB_PATH=$saved");
        if ($savedSchema !== false) putenv("FC_DB_SCHEMA=$savedSchema");
    }
    on_test_exit(function () use ($dbDir) {
        foreach (glob("$dbDir/*") ?: [] as $f) @unlink($f);
        @rmdir($dbDir);
    });
    $c = new Client($base);
    foreach ([
        'tests/run.php', 'tests/specialty_si_test.php', 'tests/web_guard_test.php', 'tests/lib/harness.php', 'tests/lib/http.php',
        'tests/fixtures/book_once.php', 'tests/fixtures/upgrade_scenario.php', 'tests/fixtures/i18n_page.php',
        'tools/lib/sample_data.php', 'tools/build-preview.php', 'tools/check-pages.php',
    ] as $path) {
        $r = $c->get($path);
        assert_same(404, $r->code, $path);
        assert_same('', trim($r->body), "$path prints nothing");
    }
    assert_true(!file_exists($dbPath) && !is_dir($dbDir), 'no database was created');
    if (db_is_pgsql()) assert_same(false, db()->query("SELECT 1 FROM pg_namespace WHERE nspname = 'fc_live_guard'")->fetchColumn(), 'no schema was created');
});

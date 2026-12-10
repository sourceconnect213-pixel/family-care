<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// tools/sqlite-to-pgsql.php: a SQLite database of this site moves to PostgreSQL row for row, ids and all.
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/includes/functions.php';

/** A SQLite file at the current schema version, filled with the sample data (patients, bookings, invoices, staff) */
function sample_sqlite(): string
{
    $base = tempnam(sys_get_temp_dir(), 'fc-imp-');
    $file = $base . '.sqlite';
    on_test_exit(function () use ($base, $file) {
        foreach (['', '-wal', '-shm'] as $s) @unlink($file . $s);
        @unlink($base);
    });
    $env = ['FC_DB_DRIVER' => 'sqlite', 'FC_DB_PATH' => $file] + getenv();
    unset($env['FC_DB_SCHEMA']);
    $p = proc_open([PHP_BINARY, '-r', 'require "includes/functions.php"; require "tools/lib/sample_data.php"; seed_sample_data(db());'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), $env);
    $err = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    if (proc_close($p) !== 0) throw new RuntimeException("seeding failed: $err");
    return $file;
}

function import_sql(string $file, string $schema): string
{
    $p = proc_open([PHP_BINARY, 'tools/sqlite-to-pgsql.php', $file, $schema], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), getenv());
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    if (proc_close($p) !== 0) throw new RuntimeException("sqlite-to-pgsql failed: $err");
    return $out;
}

test('the import script is one transaction that inserts parents before children and continues every id counter', function () {
    $file = sample_sqlite();
    $sql = import_sql($file, 'care');
    assert_true(str_starts_with(explode("\n", $sql, 2)[1], 'BEGIN;'), 'starts a transaction');
    assert_contains($sql, "SET LOCAL search_path TO care;");
    assert_contains($sql, "COMMIT;\n");
    $pos = fn(string $t) => strpos($sql, "INSERT INTO $t (");
    assert_true($pos('specialties') < $pos('doctors') && $pos('doctors') < $pos('schedules') && $pos('schedules') < $pos('appointments'), 'parents first');
    // every foreign key in the file: the parent's rows come before the child's
    $src = new PDO('sqlite:' . $file);
    $checked = 0;
    foreach ($src->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
        foreach ($src->query("PRAGMA foreign_key_list('$t')")->fetchAll(PDO::FETCH_ASSOC) as $fk) {
            if ($fk['table'] === $t || $pos($t) === false || $pos($fk['table']) === false) continue;
            assert_true($pos($fk['table']) < $pos($t), "{$fk['table']} before $t");
            $checked++;
        }
    }
    assert_true($checked >= 3, 'foreign keys were checked');
    assert_contains($sql, "SELECT setval(pg_get_serial_sequence('care.appointments', 'id')");
});

test('a schema name that is not plain is refused', function () {
    $p = proc_open([PHP_BINARY, 'tools/sqlite-to-pgsql.php', sample_sqlite(), 'care; DROP TABLE x'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__), getenv());
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    assert_same(1, proc_close($p));
    assert_same('', $out);
});

if (db_is_pgsql()) {
    test('PostgreSQL: every row arrives unchanged, and new rows get the next ids', function () {
        $file = sample_sqlite();
        $pdo = db();
        $pdo->exec(import_sql($file, DB_SCHEMA));
        $src = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $num = fn($v) => $v === null ? null : (is_numeric($v) ? rtrim(rtrim(number_format((float)$v, 4, '.', ''), '0'), '.') : (string)$v);
        $tables = $src->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        $rows = 0;
        foreach ($tables as $t) {
            $key = ['settings' => 'skey', 'translations' => 'tkey', 'files' => 'fkey'][$t] ?? 'id';
            $a = array_map(fn($r) => array_map($num, $r), $src->query("SELECT * FROM \"$t\" ORDER BY $key")->fetchAll());
            $b = array_map(fn($r) => array_map($num, $r), $pdo->query("SELECT * FROM $t ORDER BY $key")->fetchAll());
            assert_same($a, $b, $t);
            $rows += count($a);
        }
        assert_true((int)$pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn() > 0, 'the sample has patients');
        assert_true((int)$pdo->query('SELECT COUNT(*) FROM invoices')->fetchColumn() > 0, 'the sample has invoices');
        assert_true($rows > 100);
        $max = (int)$pdo->query('SELECT MAX(id) FROM specialties')->fetchColumn();
        $pdo->exec("INSERT INTO specialties (name, sort_order) VALUES ('After import', 99)");
        assert_same($max + 1, (int)$pdo->lastInsertId());
    });

    test('PostgreSQL: every table has Row Level Security on', function () {
        $off = db()->query('SELECT relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = current_schema() AND c.relkind = \'r\' AND NOT c.relrowsecurity')->fetchAll(PDO::FETCH_COLUMN);
        assert_same([], $off);
        assert_true((int)db()->query("SELECT COUNT(*) FROM pg_tables WHERE schemaname = current_schema()")->fetchColumn() >= 27);
    });
}

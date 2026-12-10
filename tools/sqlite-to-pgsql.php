<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Moves a SQLite database of this site into PostgreSQL (Supabase): prints one SQL script that empties the tables of
 * the target schema and fills them with every row of the SQLite file, then sets each id counter past the highest id.
 *
 *   php tools/sqlite-to-pgsql.php <file.sqlite> [schema] > import.sql
 *
 * The source is opened read-only and is never changed. It must be at the current schema version: upgrade a COPY
 * first (FC_DB_PATH=<copy> php -r 'require "includes/db.php"; db();'). The target schema must already have the
 * tables at the same version (the site creates them on first visit, or db() run once against it).
 * The script runs in one transaction, so a failed import changes nothing.
 */
require dirname(__DIR__) . '/includes/db.php';

$src = $argv[1] ?? '';
$schema = $argv[2] ?? 'care';
if ($src === '' || !is_file($src)) {
    fwrite(STDERR, "Usage: php tools/sqlite-to-pgsql.php <file.sqlite> [schema] > import.sql\n");
    exit(1);
}
if (!preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $schema)) {
    fwrite(STDERR, "The schema must be a plain lower-case name.\n");
    exit(1);
}

$in = new PDO('sqlite:' . $src, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
]);
$version = (int)$in->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn();
if ($version !== DB_SCHEMA_VERSION) {
    fwrite(STDERR, "The file is at schema version $version; this site is at " . DB_SCHEMA_VERSION . ". Upgrade a copy first.\n");
    exit(1);
}

$tables = $in->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

// Parents before children, so every foreign key finds its row
$deps = [];
foreach ($tables as $t) {
    $deps[$t] = [];
    foreach ($in->query('PRAGMA foreign_key_list(' . $in->quote($t) . ')') as $fk) if ($fk['table'] !== $t) $deps[$t][] = $fk['table'];
}
$order = [];
$seen = [];
$visit = function (string $t) use (&$visit, &$order, &$seen, $deps) {
    if (isset($seen[$t])) return;
    $seen[$t] = true;
    foreach ($deps[$t] as $d) if (isset($deps[$d])) $visit($d);
    $order[] = $t; // after everything it points to
};
foreach ($tables as $t) $visit($t);

$lit = function (mixed $v): string {
    if ($v === null) return 'NULL';
    if (is_object($v)) return "decode('" . bin2hex($v->b) . "', 'hex')"; // binary file content
    if (is_int($v) || is_float($v)) return (string)$v;
    return "'" . str_replace("'", "''", (string)$v) . "'";
};

echo "-- Care Hospital: import of " . basename($src) . " (schema version $version), " . gmdate('Y-m-d H:i') . " UTC\n";
echo "BEGIN;\nSET LOCAL search_path TO $schema;\n";
echo 'TRUNCATE ' . implode(', ', array_reverse($order)) . " RESTART IDENTITY CASCADE;\n";
$counts = [];
foreach ($order as $t) {
    // sessions are not moved (everyone signs in again); stored files (BLOB) become bytea
    $rows = $t === 'sessions' ? [] : $in->query("SELECT * FROM \"$t\"")->fetchAll();
    if ($t === 'files') foreach ($rows as &$r) $r['content'] = new class((string)$r['content']) { public function __construct(public string $b) {} };
    unset($r);
    $counts[$t] = count($rows);
    foreach (array_chunk($rows, 200) as $chunk) {
        $cols = array_keys($chunk[0]);
        $values = array_map(fn($r) => '(' . implode(', ', array_map($lit, array_values($r))) . ')', $chunk);
        echo "INSERT INTO $t (" . implode(', ', $cols) . ") VALUES\n" . implode(",\n", $values) . ";\n";
    }
}
// Every id counter continues after the highest imported id
foreach ($order as $t) {
    $hasId = false;
    foreach ($in->query('PRAGMA table_info(' . $in->quote($t) . ')') as $c) if ($c['name'] === 'id' && (int)$c['pk'] === 1 && stripos((string)$c['type'], 'INT') !== false) $hasId = true; // an id counter, not sessions.id
    if ($hasId) echo "SELECT setval(pg_get_serial_sequence('$schema.$t', 'id'), COALESCE((SELECT MAX(id) FROM $t), 1), (SELECT MAX(id) FROM $t) IS NOT NULL);\n";
}
echo "COMMIT;\n";
echo '-- rows: ' . json_encode($counts) . "\n";

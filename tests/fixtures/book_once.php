<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Not a *_test.php file. Books one appointment and prints the result as JSON.
// Usage: php book_once.php <schedule id> <date> <index>   (FC_DB_PATH selects the database)
require dirname(__DIR__, 2) . '/includes/functions.php';

[, $schedule, $date, $i] = $argv;
$res = book_appointment((int)$schedule, $date, [
    'name' => "Race patient $i", 'phone' => '07' . str_pad($i, 8, '0', STR_PAD_LEFT),
    'nic' => '', 'age' => '', 'gender' => '', 'notes' => '',
], 'admin');
echo json_encode([
    'ok' => $res['ok'],
    'number' => $res['appointment']['number'] ?? null,
    'error' => $res['error'] ?? null,
]), "\n";

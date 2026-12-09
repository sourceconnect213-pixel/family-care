<?php
/**
 * The home board's live refresh (spec §7.1, §11.4): {"rows": {"<schedule id>-<date>": {"tag": "<board_tag() html>"}}, "at": "<ISO time>"}
 * for the rows the board shows, in ?lang=. Public and cache-safe for 30 s: only what the board already shows, never
 * patient data, and no cookie. assets/js/site.js polls it every 60 s while the page is visible. The static preview
 * has no copy of it (tools/build-preview.php saves pages only), so there the board keeps its build-time numbers.
 */
require __DIR__ . '/includes/functions.php';

$now = time();
$rows = [];
foreach (board_rows_shown(today_board($now)) as $r) $rows[board_key($r)] = ['tag' => board_tag($r, $now)];
$json = json_encode(['rows' => (object)$rows, 'at' => date('c', $now)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// The same reply suits every visitor: drop the session and language cookies and the session's no-cache headers
header_remove('Set-Cookie');
header_remove('Pragma');
header_remove('Expires');
header('Cache-Control: public, max-age=30');
header('Content-Type: application/json; charset=utf-8');
echo $json;

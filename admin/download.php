<?php
// Sends a CV attached to an inbox message. Staff only.
require __DIR__ . '/../includes/functions.php';
require_admin();

$st = db()->prepare('SELECT attachment, attachment_name FROM enquiries WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$row = $st->fetch();
$file = $row && preg_match('/^[a-f0-9]{24}\.(pdf|docx?)$/', (string)$row['attachment']) ? PRIVATE_UPLOAD_DIR . '/' . $row['attachment'] : null;
if (!$file || !is_file($file)) {
    http_response_code(404);
    exit('File not found.');
}
$types = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$ext = pathinfo($file, PATHINFO_EXTENSION);
$name = preg_replace('/[^\w.\- ]+/', '_', $row['attachment_name'] ?: 'cv.' . $ext);
header('Content-Type: ' . $types[$ext]);
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, no-store');
readfile($file);

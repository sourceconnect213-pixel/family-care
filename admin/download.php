<?php
// Sends a CV attached to an inbox message. Staff only.
require __DIR__ . '/../includes/functions.php';
require_admin();

$st = db()->prepare('SELECT attachment, attachment_name FROM enquiries WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$row = $st->fetch();
$file = $row && preg_match('/^[a-f0-9]{24}\.(pdf|docx?)$/', (string)$row['attachment']) ? (string)$row['attachment'] : null;
$types = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$ext = $file ? pathinfo($file, PATHINFO_EXTENSION) : '';
$name = $file ? preg_replace('/[^\w.\- ]+/', '_', $row['attachment_name'] ?: 'cv.' . $ext) : '';
// uploads/private or the R2 bucket (includes/storage.php); sent only after require_admin() above
if (!$file || !storage_send_download("private/$file", ['Content-Type: ' . $types[$ext], 'Content-Disposition: attachment; filename="' . $name . '"', 'Cache-Control: private, no-store'])) {
    http_response_code(404);
    exit('File not found.');
}

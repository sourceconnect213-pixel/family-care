<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Copies the files under uploads/ (doctors/, site/, private/) to the Cloudflare R2 bucket set in includes/config.local.php,
 * keeping their paths as keys, so the site finds them once R2 is switched on. See README, "File storage: Cloudflare R2".
 *
 *   php tools/upload-to-r2.php            dry run: lists what would be copied, changes nothing
 *   php tools/upload-to-r2.php --apply    copies every file the bucket does not have yet (safe to run again)
 *   --dir=PATH                            read from PATH instead of uploads/
 *
 * Files are copied, never deleted here: keep uploads/ until the site has run on R2 for a while.
 */

require dirname(__DIR__) . '/includes/config.php';
require dirname(__DIR__) . '/includes/storage.php';

$apply = in_array('--apply', $argv, true);
$dir = dirname(__DIR__) . '/uploads';
foreach ($argv as $a) if (str_starts_with($a, '--dir=')) $dir = rtrim(substr($a, 6), '/');

if (!storage_is_r2()) {
    fwrite(STDERR, "R2 is not set up: define R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY and R2_BUCKET in includes/config.local.php\n");
    exit(1);
}
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
    'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

echo ($apply ? 'Copying' : 'Dry run (add --apply to copy)') . ": $dir -> bucket " . R2_BUCKET
    . (defined('R2_PRIVATE_BUCKET') && R2_PRIVATE_BUCKET !== '' ? ' (private/ -> ' . R2_PRIVATE_BUCKET . ')' : '') . "\n";
$copied = $skipped = $failed = 0;
foreach (['doctors', 'site', 'private'] as $folder) {
    foreach (glob("$dir/$folder/*") ?: [] as $file) {
        $key = $folder . '/' . basename($file);
        if (!is_file($file) || !storage_valid_key($key)) continue; // .gitkeep, .htaccess and anything that is not an upload
        if (!storage_private_safe($key)) {
            echo "REFUSED $key: R2_PUBLIC_URL is set, so private files need R2_PRIVATE_BUCKET\n";
            $failed++;
            continue;
        }
        if (storage_exists($key)) {
            echo "skip    $key (already in the bucket)\n";
            $skipped++;
            continue;
        }
        if (!$apply) {
            echo "would copy $key (" . filesize($file) . " bytes)\n";
            $copied++;
            continue;
        }
        $type = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        if (storage_put($key, $file, $type)) {
            echo "copied  $key\n";
            $copied++;
        } else {
            echo "FAILED  $key\n";
            $failed++;
        }
    }
}
echo ($apply ? "$copied copied" : "$copied to copy") . ", $skipped already there, $failed failed\n";
exit($failed > 0 ? 1 : 0);

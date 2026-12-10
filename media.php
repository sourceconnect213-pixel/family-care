<?php
/**
 * Photos and videos kept in Cloudflare R2 when the bucket has no public address (R2_PUBLIC_URL empty): media.php?f=site/abc.jpg
 * streams the file from the bucket with long caching (names are random and never reused). Only photo and video
 * names under doctors/ and site/ are served; private/ (CVs, lab reports) never is. With local storage the files are
 * plain static files under uploads/, so this answers 404.
 */
// only the configuration and the storage: no session, so no cookie and no "no-cache" headers on a cacheable file
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/storage.php';

$key = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm'];
$name = substr($key, strpos($key, '/') + 1);
$ok = storage_is_r2() && storage_valid_key($key) && preg_match('#^(doctors|site)/#', $key)
    && (preg_match('/^[a-f0-9]{20}(_600)?\.(jpg|png|webp)$/', $name) || preg_match('/^[a-f0-9]{20}\.(mp4|webm)$/', $name));
if (!$ok) {
    http_response_code(404);
    exit('Not found.');
}
$type = $types[pathinfo($name, PATHINFO_EXTENSION)];

// a video player asks for pieces (Range); pass a simple single range on to R2 and its 206 answer back
$range = isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=\d*-\d*$/', $_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : null;
while (ob_get_level() > 0) ob_end_clean();
$r = s3_request('GET', $key, null, $range ? ['range' => $range] : [],
    function (int $status, array $h) use ($type): bool {
        if ($status !== 200 && $status !== 206) return false;
        http_response_code($status);
        header('Content-Type: ' . $type);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Accept-Ranges: bytes');
        foreach (['content-length' => 'Content-Length', 'content-range' => 'Content-Range', 'etag' => 'ETag', 'last-modified' => 'Last-Modified'] as $k => $name) {
            if (isset($h[$k])) header("$name: " . $h[$k]);
        }
        return true;
    },
    function (string $chunk): void { echo $chunk; flush(); });
if ($r['status'] === 200 || $r['status'] === 206) exit;
if ($r['status'] === 416) {
    http_response_code(416);
    exit;
}
http_response_code($r['status'] === 404 ? 404 : 502);
header('Cache-Control: no-store');
echo $r['status'] === 404 ? 'Not found.' : 'The file could not be fetched. Please try again.';

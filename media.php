<?php
/**
 * Photos and videos kept in Cloudflare R2 when the bucket has no public address (R2_PUBLIC_URL empty), or in the
 * database (the files table, on Vercel): media.php?f=site/abc.jpg sends the file with long caching (names are random
 * and never reused), so browsers and Vercel's CDN keep it. Only photo and video names under doctors/ and site/ are
 * served; private/ (CVs, lab reports) never is. With local storage the files are plain static files under uploads/, so
 * this answers 404.
 */
// only the configuration and the storage: no session, so no cookie and no "no-cache" headers on a cacheable file
require __DIR__ . '/includes/config.php';
require __DIR__ . '/includes/storage.php';

$key = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm'];
$name = substr($key, strpos($key, '/') + 1);
$ok = !storage_is_local() && storage_valid_key($key) && preg_match('#^(doctors|site)/#', $key)
    && (preg_match('/^[a-f0-9]{20}(_600)?\.(jpg|png|webp)$/', $name) || preg_match('/^[a-f0-9]{20}\.(mp4|webm)$/', $name));
if (!$ok) {
    http_response_code(404);
    exit('Not found.');
}
$type = $types[pathinfo($name, PATHINFO_EXTENSION)];
// s-maxage: Vercel's CDN keeps the file too, so it is read from the database once, not on every visit
$cache = 'Cache-Control: public, max-age=31536000, s-maxage=31536000, immutable';

// a video player asks for pieces (Range); a simple single range is answered with 206
$range = isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=\d*-\d*$/', $_SERVER['HTTP_RANGE']) ? $_SERVER['HTTP_RANGE'] : null;
while (ob_get_level() > 0) ob_end_clean();

if (storage_is_db()) {
    require_once __DIR__ . '/includes/db.php';
    $file = storage_db_get($key);
    if ($file === null) {
        http_response_code(404);
        header('Cache-Control: no-store');
        exit('Not found.');
    }
    $bytes = $file['content'];
    $size = strlen($bytes);
    $etag = '"' . substr(sha1($key . ':' . $size . ':' . $file['created_at']), 0, 20) . '"';
    header('Content-Type: ' . $type);
    header('X-Content-Type-Options: nosniff');
    header($cache);
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', (int)$file['created_at']) . ' GMT');
    header('Accept-Ranges: bytes');
    $match = array_map('trim', explode(',', (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')));
    if (in_array($etag, $match, true) || in_array('W/' . $etag, $match, true)) {
        http_response_code(304);
        exit;
    }
    if ($range !== null && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') { // the last N bytes
            $start = max(0, $size - (int)$m[2]);
            $end = $size - 1;
        } else {
            $start = (int)$m[1];
            $end = $m[2] === '' ? $size - 1 : min((int)$m[2], $size - 1);
        }
        if ($start >= $size || $start > $end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
        header('Content-Length: ' . ($end - $start + 1));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo substr($bytes, $start, $end - $start + 1);
        exit;
    }
    header('Content-Length: ' . $size);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $bytes;
    exit;
}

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

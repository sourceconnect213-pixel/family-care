<?php
if (PHP_SAPI !== 'cli' && PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
/**
 * Not a test file: a tiny fake S3 (R2) server for tests/storage_test.php, run as
 *   FAKE_S3_DIR=/tmp/x php -S 127.0.0.1:PORT tests/fixtures/fake_s3.php
 * It checks every request the way R2 would (the Authorization header's shape, the signed payload hash against the
 * body, then the SigV4 signature itself with the test secret) and keeps objects as files under FAKE_S3_DIR/<bucket>/.
 * Each request is logged to FAKE_S3_DIR/requests.log as "METHOD /bucket/key STATUS".
 */
require dirname(__DIR__, 2) . '/includes/s3.php';

$dir = (string)getenv('FAKE_S3_DIR');
$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$h = array_change_key_case(getallheaders(), CASE_LOWER);
$body = file_get_contents('php://input');

$answer = function (int $status, string $text = '') use ($dir, $method, $path) {
    file_put_contents("$dir/requests.log", "$method $path $status\n", FILE_APPEND);
    http_response_code($status);
    if ($text !== '') { header('Content-Type: application/xml'); echo "<Error><Code>$text</Code></Error>"; }
    exit;
};

// 1. the header's shape: AWS4-HMAC-SHA256, our key, region auto, service s3, host and the x-amz headers signed
$auth = $h['authorization'] ?? '';
if (!preg_match('#^AWS4-HMAC-SHA256 Credential=TESTKEYID/(\d{8})/auto/s3/aws4_request, SignedHeaders=([a-z0-9;-]+), Signature=([0-9a-f]{64})$#', $auth, $m)) $answer(403, 'BadAuthorizationShape');
[, $date, $signedList, $signature] = $m;
$signed = explode(';', $signedList);
foreach (['host', 'x-amz-content-sha256', 'x-amz-date'] as $need) if (!in_array($need, $signed, true)) $answer(403, "NotSigned-$need");
if (!str_starts_with($h['x-amz-date'] ?? '', $date)) $answer(403, 'DateMismatch');
// 2. the payload is signed, never UNSIGNED-PAYLOAD, and the hash matches the body that arrived
if (($h['x-amz-content-sha256'] ?? '') !== hash('sha256', $body)) $answer(400, 'XAmzContentSHA256Mismatch');
// 3. the signature, recomputed from what actually arrived
$hdrs = [];
foreach ($signed as $k) {
    if (!isset($h[$k])) $answer(403, "MissingSignedHeader-$k");
    $hdrs[$k] = $h[$k];
}
$expect = s3_sign($method, $path, [], $hdrs, $h['x-amz-content-sha256'], 'TESTKEYID', 'test/secret+key', 'auto', 's3', $h['x-amz-date']);
if (!hash_equals($expect['signature'], $signature)) $answer(403, 'SignatureDoesNotMatch');

// path-style: /<bucket>/<key>
if (!preg_match('#^/([a-z0-9-]+)/(.+)$#', $path, $p) || str_contains($p[2], '..')) $answer(400, 'InvalidURI');
$file = "$dir/$p[1]/" . rawurldecode($p[2]);

switch ($method) {
    case 'PUT':
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, $body);
        file_put_contents("$file.type", $h['content-type'] ?? '');
        header('ETag: "' . md5($body) . '"');
        $answer(200);
    case 'GET':
    case 'HEAD':
        if (!is_file($file)) $answer(404, $method === 'GET' ? 'NoSuchKey' : '');
        $bytes = file_get_contents($file);
        $size = strlen($bytes);
        header('Content-Type: ' . file_get_contents("$file.type"));
        header('ETag: "' . md5($bytes) . '"');
        if ($method === 'GET' && preg_match('/^bytes=(\d+)-(\d*)$/', $h['range'] ?? '', $r)) {
            $from = (int)$r[1];
            $to = $r[2] === '' ? $size - 1 : min((int)$r[2], $size - 1);
            if ($from >= $size) $answer(416, 'InvalidRange');
            header("Content-Range: bytes $from-$to/$size");
            header('Content-Length: ' . ($to - $from + 1));
            file_put_contents("$dir/requests.log", "$method $path 206\n", FILE_APPEND);
            http_response_code(206);
            echo substr($bytes, $from, $to - $from + 1);
            exit;
        }
        header("Content-Length: $size");
        file_put_contents("$dir/requests.log", "$method $path 200\n", FILE_APPEND);
        if ($method === 'GET') echo $bytes;
        exit;
    case 'DELETE':
        @unlink($file);
        @unlink("$file.type");
        $answer(204);
}
$answer(405, 'MethodNotAllowed');

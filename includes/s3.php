<?php
/**
 * A minimal S3 client for Cloudflare R2 (AWS Signature Version 4, path-style addresses), used by includes/storage.php.
 * Only PUT, GET, HEAD and DELETE of one object. Every request signs the SHA-256 of its body (never UNSIGNED-PAYLOAD).
 * Settings come from includes/config.local.php: R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_BUCKET, and
 * optionally R2_PRIVATE_BUCKET (for private/ keys) and R2_ENDPOINT (default https://<account id>.r2.cloudflarestorage.com; the tests point it at a fake server).
 */

const S3_EMPTY_SHA256 = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

/** RFC 3986 encoding of one path segment or query part, as SigV4 wants it */
function s3_uri_encode(string $s): string
{
    return str_replace('%7E', '~', rawurlencode($s));
}

/**
 * The SigV4 Authorization header for one request (pure: no clock, no network, so it can be checked against AWS's
 * published examples). $headers are name => value; every one of them is signed, so send exactly these.
 * @return array{authorization: string, signature: string, canonical_request: string, string_to_sign: string}
 */
function s3_sign(string $method, string $path, array $query, array $headers, string $payloadHash, string $accessKey,
    string $secretKey, string $region, string $service, string $amzDate): array
{
    $date = substr($amzDate, 0, 8);
    $canon = [];
    foreach ($headers as $k => $v) $canon[strtolower(trim((string)$k))] = preg_replace('/\s+/', ' ', trim((string)$v));
    ksort($canon, SORT_STRING);
    $signed = implode(';', array_keys($canon));
    $q = [];
    foreach ($query as $k => $v) $q[s3_uri_encode((string)$k)] = s3_uri_encode((string)$v);
    ksort($q, SORT_STRING);
    $canonicalQuery = implode('&', array_map(fn($k, $v) => "$k=$v", array_keys($q), $q));
    $canonicalHeaders = '';
    foreach ($canon as $k => $v) $canonicalHeaders .= "$k:$v\n";

    $canonicalRequest = "$method\n$path\n$canonicalQuery\n$canonicalHeaders\n$signed\n$payloadHash";
    $scope = "$date/$region/$service/aws4_request";
    $stringToSign = "AWS4-HMAC-SHA256\n$amzDate\n$scope\n" . hash('sha256', $canonicalRequest);
    $k = hash_hmac('sha256', $date, 'AWS4' . $secretKey, true);
    $k = hash_hmac('sha256', $region, $k, true);
    $k = hash_hmac('sha256', $service, $k, true);
    $k = hash_hmac('sha256', 'aws4_request', $k, true);
    $signature = hash_hmac('sha256', $stringToSign, $k);
    return [
        'authorization' => "AWS4-HMAC-SHA256 Credential=$accessKey/$scope, SignedHeaders=$signed, Signature=$signature",
        'signature' => $signature, 'canonical_request' => $canonicalRequest, 'string_to_sign' => $stringToSign,
    ];
}

/** The bucket of $key: R2_PRIVATE_BUCKET for private/ keys when it is set (needed once the main bucket is public), else R2_BUCKET */
function s3_bucket_for(string $key): string
{
    if (str_starts_with($key, 'private/') && defined('R2_PRIVATE_BUCKET') && (string)R2_PRIVATE_BUCKET !== '') return (string)R2_PRIVATE_BUCKET;
    return (string)R2_BUCKET;
}

/** Base address of the bucket's API, without a trailing slash */
function s3_endpoint(): string
{
    if (defined('R2_ENDPOINT') && R2_ENDPOINT !== '') return rtrim((string)R2_ENDPOINT, '/');
    return 'https://' . (defined('R2_ACCOUNT_ID') ? R2_ACCOUNT_ID : '') . '.r2.cloudflarestorage.com';
}

/**
 * One signed request for $key in its bucket (s3_bucket_for()).
 *  - $bodyFile: a local file sent as the body (PUT);
 *  - $headers: extra headers to send and sign (Content-Type, Range);
 *  - $sink: a callable(int $status, array $headers): bool called once the response headers are in; when it returns
 *    true the body is passed to $write(string $chunk) piece by piece instead of being collected (used to stream a
 *    file to the browser without holding it in memory).
 * @return array{status: int, headers: array<string,string>, body: string, error: string}  status 0 = no answer
 */
function s3_request(string $method, string $key, ?string $bodyFile = null, array $headers = [], ?callable $sink = null, ?callable $write = null): array
{
    $endpoint = s3_endpoint();
    $u = parse_url($endpoint);
    $host = ($u['host'] ?? '') . (isset($u['port']) ? ':' . $u['port'] : '');
    $basePath = rtrim($u['path'] ?? '', '/');
    $path = $basePath . '/' . s3_uri_encode(s3_bucket_for($key)) . '/' . implode('/', array_map('s3_uri_encode', explode('/', $key)));
    $payloadHash = $bodyFile !== null ? hash_file('sha256', $bodyFile) : S3_EMPTY_SHA256;
    if ($payloadHash === false) return ['status' => 0, 'headers' => [], 'body' => '', 'error' => 'cannot read the file to upload'];
    $amzDate = gmdate('Ymd\THis\Z');

    $send = ['host' => $host, 'x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $amzDate];
    foreach ($headers as $k => $v) $send[strtolower($k)] = (string)$v;
    $sig = s3_sign($method, $path === '' ? '/' : $path, [], $send, $payloadHash, (string)R2_ACCESS_KEY_ID,
        (string)R2_SECRET_ACCESS_KEY, 'auto', 's3', $amzDate);
    $lines = ['Authorization: ' . $sig['authorization']];
    foreach ($send as $k => $v) if ($k !== 'host') $lines[] = "$k: $v";
    $lines[] = 'Expect:'; // no "100-continue" round trip before a PUT

    $status = 0;
    $respHeaders = [];
    $body = '';
    $streaming = null;
    $ch = curl_init(($u['scheme'] ?? 'https') . '://' . $host . $path);
    $fh = null;
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $lines,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 120,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$status, &$respHeaders) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $status = (int)$m[1]; $respHeaders = []; }
            elseif (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $respHeaders[strtolower(trim($k))] = trim($v);
            }
            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body, &$streaming, &$status, &$respHeaders, $sink, $write) {
            if ($streaming === null) $streaming = $sink !== null && $write !== null && $sink($status, $respHeaders);
            if ($streaming) $write($chunk);
            else $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    if ($method === 'HEAD') curl_setopt($ch, CURLOPT_NOBODY, true);
    if ($bodyFile !== null) {
        $fh = fopen($bodyFile, 'rb');
        curl_setopt_array($ch, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fh, CURLOPT_INFILESIZE => filesize($bodyFile)]);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method); // CURLOPT_UPLOAD means PUT; keep the method explicit
    }
    $ok = curl_exec($ch);
    $error = $ok === false ? curl_error($ch) : '';
    curl_close($ch);
    if ($fh) fclose($fh);
    // an empty body never reaches the write function: give the sink its chance anyway
    if ($streaming === null && $sink !== null && $write !== null && $status > 0 && $method !== 'HEAD') $sink($status, $respHeaders);
    if ($error !== '' || $status >= 500 || $status === 0 || ($status >= 400 && $status !== 404)) {
        error_log("R2 $method $key: " . ($error !== '' ? $error : "HTTP $status " . substr($body, 0, 300)));
    }
    return ['status' => $error !== '' ? 0 : $status, 'headers' => $respHeaders, 'body' => $body, 'error' => $error];
}

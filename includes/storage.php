<?php
/**
 * Where uploaded files live. By default on this server's disk under uploads/ (exactly as before); with R2_BUCKET set in
 * includes/config.local.php, in a Cloudflare R2 bucket instead (see README, "File storage: Cloudflare R2"); on Vercel,
 * where the disk does not last, in the database (table files, see README "Hosting on Vercel"). FC_STORAGE=db, local or
 * r2 chooses explicitly.
 *
 * A key is the file's path under uploads/: "doctors/<name>", "site/<name>" or "private/<name>". The database keeps only
 * the name, so the same rows work with either storage. Keys under private/ (CVs, lab reports) never get a public
 * address: they are read only through the PHP pages that check who is asking (admin/download.php, reports.php,
 * account.php).
 */
require_once __DIR__ . '/s3.php';

const STORAGE_KEY_PATTERN = '#^(doctors|site|private)/[A-Za-z0-9][A-Za-z0-9_-]*(\.[A-Za-z0-9]+)?$#';
const STORAGE_LOCAL_ROOT = __DIR__ . '/../uploads';

/** 'local' (uploads/ on this server), 'r2' (Cloudflare R2) or 'db' (the files table) */
function storage_backend(): string
{
    $choice = (string)getenv('FC_STORAGE');
    $r2 = defined('R2_BUCKET') && (string)R2_BUCKET !== '';
    if ($choice === 'db' || $choice === 'local') return $choice;
    if ($r2) return 'r2';
    return fc_on_vercel() ? 'db' : 'local';
}

/** True when files go to Cloudflare R2 (R2_BUCKET is defined and not empty, and FC_STORAGE does not choose otherwise) */
function storage_is_r2(): bool
{
    return storage_backend() === 'r2';
}

/** True when files go to the database (table files) */
function storage_is_db(): bool
{
    return storage_backend() === 'db';
}

/** True when files are plain files under uploads/ on this server */
function storage_is_local(): bool
{
    return storage_backend() === 'local';
}

/**
 * May $key be stored in R2 as configured? A bucket with a public domain (R2_PUBLIC_URL) serves every object in it, so
 * private/ files then need their own bucket (R2_PRIVATE_BUCKET); without one they are refused rather than exposed.
 */
function storage_private_safe(string $key): bool
{
    if (!str_starts_with($key, 'private/') || !defined('R2_PUBLIC_URL') || (string)R2_PUBLIC_URL === '') return true;
    return s3_bucket_for($key) !== (string)R2_BUCKET;
}

/** Is $key one of ours ("doctors/abc.jpg"): a known folder and a plain file name, no "..", no slashes inside */
function storage_valid_key(string $key): bool
{
    return (bool)preg_match(STORAGE_KEY_PATTERN, $key);
}

/** The file of $key on this server's disk (local storage) */
function storage_local_path(string $key): string
{
    return STORAGE_LOCAL_ROOT . '/' . $key;
}

/**
 * Store the file at $localTmpPath under $key. Local: an uploaded file is moved (move_uploaded_file), any other file is
 * copied and left where it is. R2: the file is uploaded and left where it is (PHP deletes uploaded temporary files at
 * the end of the request; the caller deletes its own).
 */
function storage_put(string $key, string $localTmpPath, string $contentType): bool
{
    if (!storage_valid_key($key) || !is_file($localTmpPath)) return false;
    if (storage_is_r2()) {
        if (!storage_private_safe($key)) {
            error_log("R2: refusing to store $key: R2_PUBLIC_URL makes R2_BUCKET public, so set R2_PRIVATE_BUCKET (a bucket with no public access) for private files");
            return false;
        }
        $r = s3_request('PUT', $key, $localTmpPath, ['content-type' => $contentType]);
        return $r['status'] >= 200 && $r['status'] < 300;
    }
    if (storage_is_db()) {
        $bytes = @file_get_contents($localTmpPath);
        return $bytes !== false && storage_db_put($key, $bytes, $contentType);
    }
    $dest = storage_local_path($key);
    $dir = dirname($dest);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
    $ok = is_uploaded_file($localTmpPath) ? @move_uploaded_file($localTmpPath, $dest) : @copy($localTmpPath, $dest);
    if (!$ok) @unlink($dest);
    return $ok;
}

/** The bytes stored under $key, or null when there is no such file (or R2 cannot be reached) */
function storage_get(string $key): ?string
{
    if (!storage_valid_key($key)) return null;
    if (storage_is_r2()) {
        $r = s3_request('GET', $key);
        return $r['status'] === 200 ? $r['body'] : null;
    }
    if (storage_is_db()) return storage_db_get($key)['content'] ?? null;
    $path = storage_local_path($key);
    if (!is_file($path)) return null;
    $bytes = @file_get_contents($path);
    return $bytes === false ? null : $bytes;
}

/** Does a file exist under $key? (R2: one HEAD request) */
function storage_exists(string $key): bool
{
    if (!storage_valid_key($key)) return false;
    if (storage_is_r2()) return s3_request('HEAD', $key)['status'] === 200;
    if (storage_is_db()) return storage_db_info($key) !== null;
    return is_file(storage_local_path($key));
}

/** Delete $key. True when the file is gone afterwards (also when it was never there); false when it could not be deleted */
function storage_delete(string $key): bool
{
    if (!storage_valid_key($key)) return true; // not ours: there is nothing of ours to delete
    if (storage_is_r2()) {
        $st = s3_request('DELETE', $key)['status'];
        return ($st >= 200 && $st < 300) || $st === 404;
    }
    if (storage_is_db()) {
        try {
            db()->prepare('DELETE FROM files WHERE fkey = ?')->execute([$key]);
            return true;
        } catch (PDOException $e) {
            error_log('storage: could not delete ' . $key . ': ' . $e->getMessage());
            return false;
        }
    }
    $path = storage_local_path($key);
    return !is_file($path) || @unlink($path);
}

/**
 * Public address of a photo or video (doctors/ and site/ only; null for private/ or a bad key). Local: the file under
 * uploads/ as before. R2: R2_PUBLIC_URL/<key> when the bucket has a public domain, otherwise media.php?f=<key>, which
 * streams it from the bucket. Database: media.php?f=<key>, which sends it from the files table.
 */
function storage_public_url(string $key): ?string
{
    if (!storage_valid_key($key) || str_starts_with($key, 'private/')) return null;
    if (storage_is_local()) return base_url('uploads/' . $key);
    if (storage_is_db()) return base_url('media.php?f=' . $key);
    if (defined('R2_PUBLIC_URL') && (string)R2_PUBLIC_URL !== '') return rtrim((string)R2_PUBLIC_URL, '/') . '/' . $key;
    return base_url('media.php?f=' . $key);
}

/**
 * Send a private file to the browser as a download, after the caller has checked who may have it.
 * $headers are sent once the file is known to exist (Content-Type, Content-Disposition, ...); Content-Length is added.
 * Returns false (having sent nothing) when there is no such file.
 */
function storage_send_download(string $key, array $headers): bool
{
    if (!storage_valid_key($key)) return false;
    if (storage_is_local()) {
        $path = storage_local_path($key);
        if (!is_file($path)) return false;
        foreach ($headers as $h) header($h);
        header('Content-Length: ' . filesize($path));
        readfile($path);
        return true;
    }
    $bytes = storage_get($key);
    if ($bytes === null) return false;
    foreach ($headers as $h) header($h);
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    return true;
}

/* ---------------------------------------------------------------- database backend ---------------------------------------------------------------- */

/** Store $bytes under $key in the files table (replacing a file of the same key) */
function storage_db_put(string $key, string $bytes, string $contentType): bool
{
    try {
        $pdo = db();
        $pdo->prepare('DELETE FROM files WHERE fkey = ?')->execute([$key]);
        $st = $pdo->prepare('INSERT INTO files (fkey, content, content_type, size, created_at) VALUES (?, ?, ?, ?, ?)');
        $st->bindValue(1, $key);
        $st->bindValue(2, $bytes, PDO::PARAM_LOB); // binary: bytea in PostgreSQL, BLOB elsewhere
        $st->bindValue(3, substr($contentType, 0, 100));
        $st->bindValue(4, strlen($bytes), PDO::PARAM_INT);
        $st->bindValue(5, time(), PDO::PARAM_INT);
        return $st->execute();
    } catch (PDOException $e) {
        error_log('storage: could not store ' . $key . ': ' . $e->getMessage());
        return false;
    }
}

/** [content_type, size, created_at] of $key in the files table, or null */
function storage_db_info(string $key): ?array
{
    $st = db()->prepare('SELECT content_type, size, created_at FROM files WHERE fkey = ?');
    $st->execute([$key]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/** [content, content_type, size, created_at] of $key in the files table, or null */
function storage_db_get(string $key): ?array
{
    $st = db()->prepare('SELECT content, content_type, size, created_at FROM files WHERE fkey = ?');
    $st->execute([$key]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) return null;
    // PostgreSQL hands bytea over as a stream
    if (is_resource($row['content'])) $row['content'] = stream_get_contents($row['content']);
    $row['content'] = (string)$row['content'];
    return $row;
}

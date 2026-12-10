<?php
/**
 * Photos: every upload is re-encoded (which drops camera metadata such as GPS), scaled down to a maximum
 * width, and stored with a smaller "_600" copy for cards. $dir is 'site' (uploads/site) or 'doctors' (uploads/doctors).
 */

const PHOTO_NAME_PATTERN = '/^[a-f0-9]{20}\.(jpg|png|webp)$/';

function photo_dir(string $dir): array
{
    return $dir === 'doctors' ? [UPLOAD_DIR, UPLOAD_URL] : [SITE_UPLOAD_DIR, SITE_UPLOAD_URL];
}

/** The storage key of a photo file: "doctors/abc.jpg" or "site/abc.jpg" (see includes/storage.php) */
function photo_key(string $name, string $dir): string
{
    return ($dir === 'doctors' ? 'doctors' : 'site') . '/' . $name;
}

/** "abc.jpg" → "abc_600.jpg" */
function photo_card_name(string $name): string
{
    return preg_replace('/\.(jpg|png|webp)$/', '_600.$1', $name);
}

/** save_photo()'s message when the server could not store the file (meant for the admin, who can fix the folder) */
const PHOTO_SAVE_FAILED = 'Couldn\'t save the photo. Check that the uploads folder is writable.';

/** A save_photo() error as a doctor should read it in the portal: they cannot fix the server, the admin can */
function photo_error_for_doctor(string $error): string
{
    return $error === PHOTO_SAVE_FAILED ? 'Couldn\'t save the photo. Please ask the hospital admin.' : $error;
}

/**
 * Save an uploaded photo (JPG, PNG or WebP; up to 5 MB for site photos, 3 MB for doctors; 4 MB at most on Vercel).
 * Without GD (Vercel's PHP has none) the checked original is stored as both copies, a JPEG without its metadata.
 * @return array [filename|null, error|null]; on an error the old photo ($replace) is kept
 */
function save_photo(array $f, string $dir, ?string $replace, int $maxWidth): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [$replace, null];
    $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
    $ext = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
    if (!$ext) return [$replace, 'Photo must be a JPG, PNG or WebP image.'];
    $limitMb = upload_mb($dir === 'doctors' ? 3 : 5);
    if ($f['size'] > $limitMb * 1024 * 1024) return [$replace, "Photo must be smaller than $limitMb MB."];

    [$path] = photo_dir($dir);
    if (storage_is_local() && !is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) return [$replace, PHOTO_SAVE_FAILED];
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    $card = photo_card_name($name);

    $enc = photo_encode($f['tmp_name'], $info, $ext, $maxWidth);
    if ($enc === null) { // this server's GD can't handle the file (or not enough memory): keep the original bytes
        $bytes = @file_get_contents($f['tmp_name']);
        if ($bytes === false) return [$replace, PHOTO_SAVE_FAILED];
        if ($ext === 'jpg') $bytes = photo_jpeg_strip_metadata($bytes, photo_exif_orientation($f['tmp_name']));
        $enc = [$bytes, $bytes];
    }
    [$full, $small] = $enc;
    // both copies are written to local temporary files first, then handed to the storage (uploads/ or R2)
    $type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext];
    $ok = true;
    foreach ([$name => $full, $card => $small] as $file => $bytes) {
        $tmp = tempnam(sys_get_temp_dir(), 'fc-photo-');
        $ok = $tmp !== false && @file_put_contents($tmp, $bytes) !== false && storage_put(photo_key($file, $dir), $tmp, $type);
        if ($tmp !== false) @unlink($tmp);
        if (!$ok) break;
    }
    if (!$ok) {
        storage_delete(photo_key($name, $dir));
        storage_delete(photo_key($card, $dir));
        return [$replace, PHOTO_SAVE_FAILED];
    }
    if ($replace) delete_photo($replace, $dir);
    return [$name, null];
}

/** Can this server's PHP re-encode photos? (GD; Vercel's PHP has none) */
function photo_gd_available(): bool
{
    return function_exists('imagecreatefromstring') && function_exists('imagescale') && function_exists('imagejpeg');
}

/** The EXIF orientation (1 to 8) of a JPEG file, 1 when there is none or it cannot be read */
function photo_exif_orientation(string $file): int
{
    if (!function_exists('exif_read_data')) return 1;
    $o = (int)(@exif_read_data($file)['Orientation'] ?? 1);
    return $o >= 1 && $o <= 8 ? $o : 1;
}

/**
 * A JPEG without its metadata (EXIF with GPS and camera details, XMP, ICC and maker data: the APP1 to APP15 segments),
 * for when GD cannot re-encode it. The picture data is untouched. An $orientation other than 1 is written back as a
 * minimal EXIF block holding only that, so a phone photo still shows upright. Bytes that do not parse as a JPEG are
 * returned unchanged.
 */
function photo_jpeg_strip_metadata(string $bytes, int $orientation = 1): string
{
    if (substr($bytes, 0, 2) !== "\xFF\xD8") return $bytes;
    $out = "\xFF\xD8";
    if ($orientation >= 2 && $orientation <= 8) {
        // big-endian TIFF header, one IFD with one entry: 0x0112 Orientation, SHORT, count 1
        $tiff = "MM\0*" . pack('N', 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('n', $orientation) . "\0\0" . pack('N', 0);
        $out .= "\xFF\xE1" . pack('n', 2 + 6 + strlen($tiff)) . "Exif\0\0" . $tiff;
    }
    $pos = 2;
    $len = strlen($bytes);
    while ($pos + 4 <= $len) {
        if ($bytes[$pos] !== "\xFF") return $bytes; // not a marker where one must be: leave the file as it is
        $marker = ord($bytes[$pos + 1]);
        if ($marker === 0xFF) { $pos++; continue; } // fill byte
        if ($marker === 0xDA || $marker === 0xD9) return $out . substr($bytes, $pos); // start of scan: the rest is picture data
        $segLen = unpack('n', substr($bytes, $pos + 2, 2))[1];
        if ($segLen < 2 || $pos + 2 + $segLen > $len) return $bytes;
        $drop = $marker >= 0xE1 && $marker <= 0xEF;
        if (!$drop) $out .= substr($bytes, $pos, 2 + $segLen);
        $pos += 2 + $segLen;
    }
    return $bytes;
}

/** A php.ini size ("128M", "2G", "-1") in bytes (PHP_INT_MAX when unlimited) */
function ini_bytes(string $key): int
{
    $v = trim((string)ini_get($key));
    if ($v === '' || $v === '-1') return PHP_INT_MAX;
    $n = (int)$v;
    return match (strtolower(substr($v, -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
}

/** memory_limit in bytes (PHP_INT_MAX when unlimited) */
function photo_memory_limit(): int
{
    return ini_bytes('memory_limit');
}

/** True when GD can decode and scale an image this size without running out of memory (raising the limit once if allowed) */
function photo_memory_fits(int $w, int $h): bool
{
    // source + one working copy (rotated or scaled) + the card copy, with headroom
    $need = (int)($w * $h * 4 * 2.3 * 1.3) + 4 * 1048576;
    $limit = photo_memory_limit();
    if ($limit === PHP_INT_MAX) return true;
    if ($limit - memory_get_usage() >= $need) return true;
    $target = $need + memory_get_usage();
    if ($target > 512 * 1048576) return false;
    @ini_set('memory_limit', (string)max($target, $limit));
    return photo_memory_limit() - memory_get_usage() >= $need;
}

/**
 * [full, card] re-encoded image bytes, no wider than $maxWidth and 600 (never enlarged), or null when GD
 * can't do it. The file is decoded once; the card is made from the already scaled image.
 */
function photo_encode(string $file, array $info, string $ext, int $maxWidth): ?array
{
    if (!photo_gd_available()) return null;
    if ($ext === 'webp' && !function_exists('imagewebp')) return null;
    if (!photo_memory_fits((int)$info[0], (int)$info[1])) return null;
    $bytes = @file_get_contents($file);
    $im = $bytes === false ? false : @imagecreatefromstring($bytes);
    unset($bytes);
    if (!$im) return null;

    if ($ext === 'jpg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($file);
        $angle = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($angle) {
            $rotated = imagerotate($im, $angle, 0);
            imagedestroy($im);
            if (!$rotated) return null;
            $im = $rotated;
        }
    }
    $full = photo_scale_encode($im, $maxWidth, $ext);
    if ($full === null) return null;
    $small = photo_scale_encode($im, 600, $ext);
    imagedestroy($im);
    return $small === null ? null : [$full, $small];
}

/** Bytes of $im scaled to at most $maxWidth wide (never enlarged); frees nothing but its own copy */
function photo_scale_encode(GdImage $im, int $maxWidth, string $ext): ?string
{
    $w = imagesx($im);
    $copy = null;
    if ($w > $maxWidth) {
        $copy = imagescale($im, $maxWidth, max(1, (int)round(imagesy($im) * $maxWidth / $w)));
        if (!$copy) return null;
        $im = $copy;
    }
    if ($ext === 'png' || $ext === 'webp') {
        imagealphablending($im, false);
        imagesavealpha($im, true);
    }
    ob_start();
    $ok = match ($ext) {
        'png'   => imagepng($im),
        'webp'  => imagewebp($im, null, 85),
        default => imagejpeg($im, null, 85),
    };
    $out = ob_get_clean();
    if ($copy) imagedestroy($copy);
    return $ok && $out !== '' && $out !== false ? $out : null;
}

function delete_photo(?string $name, string $dir): void
{
    if (!$name || !preg_match(PHOTO_NAME_PATTERN, $name)) return;
    storage_delete(photo_key($name, $dir));
    storage_delete(photo_key(photo_card_name($name), $dir));
}

/** URL of a photo ($card = the smaller copy, when it exists), or null when there is no such photo */
function photo_url(?string $name, string $dir, bool $card = false): ?string
{
    if (!$name || !preg_match(PHOTO_NAME_PATTERN, $name)) return null;
    // R2 or the database: no request per photo on every page; save_photo() always stores the card copy next to the full one
    if (!storage_is_local()) return storage_public_url(photo_key($card ? photo_card_name($name) : $name, $dir));
    [$path, $url] = photo_dir($dir);
    if (!is_file("$path/$name")) return null;
    if ($card && is_file("$path/" . photo_card_name($name))) $name = photo_card_name($name);
    return base_url($url . '/' . $name);
}

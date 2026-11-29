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

/** "abc.jpg" → "abc_600.jpg" */
function photo_card_name(string $name): string
{
    return preg_replace('/\.(jpg|png|webp)$/', '_600.$1', $name);
}

/**
 * Save an uploaded photo (JPG, PNG or WebP; up to 5 MB for site photos, 3 MB for doctors).
 * @return array [filename|null, error|null]; on an error the old photo ($replace) is kept
 */
function save_photo(array $f, string $dir, ?string $replace, int $maxWidth): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [$replace, null];
    $info = $f['error'] === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
    $ext = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;
    if (!$ext) return [$replace, 'Photo must be a JPG, PNG or WebP image.'];
    $limitMb = $dir === 'doctors' ? 3 : 5;
    if ($f['size'] > $limitMb * 1024 * 1024) return [$replace, "Photo must be smaller than $limitMb MB."];

    [$path] = photo_dir($dir);
    if (!is_dir($path) && !@mkdir($path, 0775, true) && !is_dir($path)) return [$replace, 'Couldn\'t save the photo. Check that the uploads folder is writable.'];
    $name = bin2hex(random_bytes(10)) . '.' . $ext;
    $card = photo_card_name($name);

    $full = photo_encode($f['tmp_name'], $info, $ext, $maxWidth);
    $small = $full === null ? null : photo_encode($f['tmp_name'], $info, $ext, 600);
    if ($full === null || $small === null) { // this server's GD can't handle the file: keep the original bytes
        $bytes = @file_get_contents($f['tmp_name']);
        if ($bytes === false) return [$replace, 'Couldn\'t save the photo. Check that the uploads folder is writable.'];
        $full = $small = $bytes;
    }
    if (@file_put_contents("$path/$name", $full) === false || @file_put_contents("$path/$card", $small) === false) {
        @unlink("$path/$name");
        @unlink("$path/$card");
        return [$replace, 'Couldn\'t save the photo. Check that the uploads folder is writable.'];
    }
    if ($replace) delete_photo($replace, $dir);
    return [$name, null];
}

/** Re-encoded image bytes no wider than $maxWidth (never enlarged), or null when GD can't do it */
function photo_encode(string $file, array $info, string $ext, int $maxWidth): ?string
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagescale')) return null;
    if ($ext === 'webp' && !function_exists('imagewebp')) return null;
    $bytes = @file_get_contents($file);
    $im = $bytes === false ? false : @imagecreatefromstring($bytes);
    if (!$im) return null;

    if ($ext === 'jpg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($file);
        $angle = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
        if ($angle) {
            $rotated = imagerotate($im, $angle, 0);
            if ($rotated) $im = $rotated;
        }
    }
    $w = imagesx($im);
    $h = imagesy($im);
    if ($w > $maxWidth) {
        $scaled = imagescale($im, $maxWidth, max(1, (int)round($h * $maxWidth / $w)));
        if (!$scaled) return null;
        $im = $scaled;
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
    return $ok && $out !== '' && $out !== false ? $out : null;
}

function delete_photo(?string $name, string $dir): void
{
    if (!$name || !preg_match(PHOTO_NAME_PATTERN, $name)) return;
    [$path] = photo_dir($dir);
    @unlink("$path/$name");
    @unlink("$path/" . photo_card_name($name));
}

/** URL of a photo ($card = the smaller copy, when it exists), or null when there is no such photo */
function photo_url(?string $name, string $dir, bool $card = false): ?string
{
    if (!$name || !preg_match(PHOTO_NAME_PATTERN, $name)) return null;
    [$path, $url] = photo_dir($dir);
    if (!is_file("$path/$name")) return null;
    if ($card && is_file("$path/" . photo_card_name($name))) $name = photo_card_name($name);
    return base_url($url . '/' . $name);
}

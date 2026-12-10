<?php
/**
 * Photos and videos the hospital adds (spec §12): Admin → Photos & videos, gallery.php and the home band.
 * A photo goes through save_photo(); an uploaded video is checked here; a video link must be YouTube or Facebook.
 * Nothing on a public page loads video bytes or a YouTube or Facebook player until the visitor taps play; a YouTube
 * tile's thumbnail image does load from i.ytimg.com with the page.
 */

const MEDIA_VIDEO_TYPES = ['mp4' => 'video/mp4', 'webm' => 'video/webm'];
const MEDIA_VIDEO_PATTERN = '/^[a-f0-9]{20}\.(mp4|webm)$/';
const MEDIA_LINK_HOSTS = ['youtube.com' => 'youtube', 'm.youtube.com' => 'youtube', 'youtu.be' => 'youtube', 'facebook.com' => 'facebook',
    'm.facebook.com' => 'facebook', 'web.facebook.com' => 'facebook', 'fb.watch' => 'facebook'];

/**
 * A YouTube or Facebook video address → ['host' => 'youtube'|'facebook', 'id' => ..., 'url' => a clean address
 * rebuilt from the id], or null for anything else. The host must be one of MEDIA_LINK_HOSTS exactly (or with www.),
 * so lookalikes such as evilyoutube.com or youtube.com.evil.com, and javascript: or data: addresses, are refused.
 */
function media_parse_link(string $url): ?array
{
    $p = parse_url(trim($url));
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || isset($p['user']) || isset($p['port'])) return null;
    $host = preg_replace('/^www\./', '', strtolower($p['host'] ?? ''));
    $path = $p['path'] ?? '';
    parse_str($p['query'] ?? '', $q);
    switch (MEDIA_LINK_HOSTS[$host] ?? null) {
        case 'youtube':
            if ($host === 'youtu.be') $id = trim($path, '/');
            elseif (rtrim($path, '/') === '/watch') $id = is_string($q['v'] ?? null) ? $q['v'] : '';
            else $id = preg_match('#^/(?:embed|shorts|live)/([^/]+)/?$#', $path, $m) ? $m[1] : '';
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) return null;
            return ['host' => 'youtube', 'id' => $id, 'url' => "https://www.youtube.com/watch?v=$id"];
        case 'facebook':
            if ($host === 'fb.watch') {
                $id = trim($path, '/');
                return preg_match('/^[A-Za-z0-9_-]{4,40}$/', $id) ? ['host' => 'facebook', 'id' => $id, 'url' => "https://fb.watch/$id/"] : null;
            }
            // Share → Copy link gives /share/v/TOKEN/ (video) or /share/r/TOKEN/ (reel); kept as that, on www.
            if (preg_match('#^/share/([vr])/([A-Za-z0-9_-]{4,40})/?$#', $path, $m)) {
                return ['host' => 'facebook', 'id' => $m[2], 'url' => "https://www.facebook.com/share/$m[1]/$m[2]/"];
            }
            // /watch/?v=ID, /video.php?v=ID, /<page>/videos/ID, /reel/ID: Facebook opens any of them as /watch/?v=ID
            if (in_array(rtrim($path, '/'), ['/watch', '/video.php'], true)) $id = is_string($q['v'] ?? null) ? $q['v'] : '';
            else $id = preg_match('#^/(?:[A-Za-z0-9.\-]+/videos|reel)/(\d+)/?$#', $path, $m) ? $m[1] : '';
            return preg_match('/^\d{1,25}$/', $id) ? ['host' => 'facebook', 'id' => $id, 'url' => "https://www.facebook.com/watch/?v=$id"] : null;
    }
    return null;
}

/** Published items in the admin's order; $homeOnly: the ones ticked "On the home page", at most 6 */
function media_items(bool $homeOnly = false): array
{
    return db()->query('SELECT * FROM media WHERE published = 1' . ($homeOnly ? ' AND on_home = 1' : '') . ' ORDER BY sort_order, id' . ($homeOnly ? ' LIMIT 6' : ''))->fetchAll();
}

/** The largest uploaded video in bytes: 25 MB (4 MB on Vercel), or the server's upload_max_filesize when that is lower */
function media_video_limit(): int
{
    return min(upload_mb(25) * 1024 * 1024, ini_bytes('upload_max_filesize'));
}

/** media_video_limit() for people: "25 MB", "2 MB", "7.5 MB" */
function media_video_limit_mb(): string
{
    return round(media_video_limit() / 1048576, 1) . ' MB';
}

/**
 * Save an uploaded video (MP4 or WebM, checked by its real type, not the name or the browser's word) under a random
 * name in uploads/site (or the R2 bucket, see includes/storage.php). A refused upload is never moved, so PHP deletes its temporary file at the end of the request;
 * a move that fails halfway leaves nothing behind.
 * @return array{ok: bool, name: ?string, error: ?string}
 */
function media_save_video(array $f): array
{
    $fail = fn(string $error): array => ['ok' => false, 'name' => null, 'error' => $error];
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    $tooBig = 'Video must be smaller than ' . media_video_limit_mb() . '. Put a longer video on YouTube and add its link instead.';
    if ($err === UPLOAD_ERR_NO_FILE) return $fail('Choose a video file (MP4 or WebM).');
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) return $fail($tooBig);
    if ($err !== UPLOAD_ERR_OK || !is_file((string)($f['tmp_name'] ?? ''))) return $fail('The video did not arrive in full. Please try again.');
    if (max((int)($f['size'] ?? 0), (int)filesize($f['tmp_name'])) > media_video_limit()) return $fail($tooBig);
    $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(MEDIA_VIDEO_TYPES[$ext]) || MEDIA_VIDEO_TYPES[$ext] !== $mime) return $fail('Video must be an MP4 or WebM file.');

    if (storage_is_local() && !is_dir(SITE_UPLOAD_DIR) && !@mkdir(SITE_UPLOAD_DIR, 0775, true) && !is_dir(SITE_UPLOAD_DIR)) return $fail('Couldn\'t save the video. Check that the uploads folder is writable.');
    $name = bin2hex(random_bytes(10)) . ".$ext";
    // only a file PHP received in this request is stored (as move_uploaded_file() always required)
    if (!is_uploaded_file($f['tmp_name']) || !storage_put("site/$name", $f['tmp_name'], MEDIA_VIDEO_TYPES[$ext])) {
        return $fail('Couldn\'t save the video. Check that the uploads folder is writable.');
    }
    return ['ok' => true, 'name' => $name, 'error' => null];
}

/** Deletes an item's own files (its photo, video and poster); names that are not ours are ignored */
function media_delete_files(array $item): void
{
    if ($item['kind'] === 'video_file' && preg_match(MEDIA_VIDEO_PATTERN, (string)$item['file'])) storage_delete('site/' . $item['file']);
    else delete_photo($item['file'], 'site');
    delete_photo($item['poster'], 'site');
}

/** The small picture shown for an item: the photo's card copy, the video's poster, the YouTube thumbnail; null for Facebook */
function media_poster_url(array $item): ?string
{
    return match ($item['kind']) {
        'photo' => photo_url($item['file'], 'site', true),
        'video_file' => photo_url($item['poster'], 'site', true),
        'video_link' => (media_parse_link((string)$item['url'])['host'] ?? null) === 'youtube'
            ? 'https://i.ytimg.com/vi/' . rawurlencode((string)$item['video_id']) . '/hqdefault.jpg' : null,
        default => null,
    };
}

/**
 * One tile of the gallery and the home band. Without JavaScript a photo links to its full image, a YouTube tile is a
 * form that opens the video on YouTube, Facebook opens in a new tab, and an uploaded video plays in the page.
 * assets/js/site.js opens photos in the lightbox and swaps a YouTube tile for the player when tapped.
 */
function media_tile(array $item): string
{
    $title = (string)$item['title'];
    $poster = media_poster_url($item);
    $img = fn(string $alt): string => $poster === null ? '<span class="media-tile__blank">' . icon('play') . '</span>'
        : '<img src="' . e($poster) . '" alt="' . e($alt) . '" loading="lazy" decoding="async" width="480" height="270">';
    $play = '<span class="media-tile__play">' . icon('play') . '</span>';
    $link = $item['kind'] === 'video_link' ? media_parse_link((string)$item['url']) : null;
    if ($item['kind'] === 'photo') {
        $full = photo_url($item['file'], 'site');
        if ($full === null) return '';
        $media = '<a class="media-tile__media" href="' . e($full) . '" data-lightbox data-caption="' . e($title) . '">' . $img($title) . '</a>';
    } elseif ($item['kind'] === 'video_file') {
        $type = MEDIA_VIDEO_TYPES[pathinfo((string)$item['file'], PATHINFO_EXTENSION)] ?? null;
        if (!$type || !preg_match(MEDIA_VIDEO_PATTERN, (string)$item['file'])) return '';
        $src = storage_public_url('site/' . $item['file']);
        $media = '<video class="media-tile__media" controls playsinline preload="none"' . ($poster ? ' poster="' . e($poster) . '"' : '')
            . ' aria-label="' . e($title) . '"><source src="' . e($src) . '" type="' . $type . '"><a href="' . e($src) . '">' . e(t('media.download')) . '</a></video>';
    } elseif ($link && $link['host'] === 'youtube') {
        $label = t('media.play', ['title' => $title]);
        $media = '<form class="media-tile__media" action="https://www.youtube.com/watch" method="get">'
            . '<input type="hidden" name="v" value="' . e($link['id']) . '">'
            . '<button type="submit" class="media-tile__btn" data-video-id="' . e($link['id']) . '" data-title="' . e($title) . '" aria-label="' . e($label) . '">'
            . $img('') . $play . '</button></form>';
    } elseif ($link) {
        $media = '<a class="media-tile__media media-tile__media--fb" href="' . e($link['url']) . '" target="_blank" rel="noopener" aria-label="'
            . e(t('media.play_facebook', ['title' => $title])) . '">' . $img('') . $play . '</a>';
    } else {
        return '';
    }
    $caption = trim((string)$item['caption']);
    return '<li class="media-tile arrive">' . $media . '<p class="media-tile__title">' . e($title) . '</p>'
        . ($caption !== '' ? '<p class="media-tile__caption">' . e($caption) . '</p>' : '') . "</li>\n";
}

/** The photo lightbox (one per page, after the tiles). It is opened only by site.js, so it stays out of the way without JavaScript. */
function media_lightbox(): string
{
    return '<dialog class="lightbox" id="lightbox" aria-label="' . e(t('media.photo')) . '">'
        . '<button class="btn btn--ink lightbox__close" type="button">' . icon('close') . e(t('media.close')) . '</button>'
        . '<figure class="lightbox__figure"><figcaption class="lightbox__caption"></figcaption></figure></dialog>';
}

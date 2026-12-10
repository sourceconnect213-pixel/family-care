<?php
/**
 * Visual editor (admin/editor.php). The admin panel shows the public site in a frame; there, every editable text is
 * marked with invisible characters around it, and assets/js/editor-frame.js turns those marks into click targets.
 * A click opens the text's editor in the admin panel (English and Sinhala side by side), which saves it with
 * fc_edit_save() and reloads the preview.
 *
 * Edit mode is on only when all of these hold, so visitors never see marks:
 *  - a main admin (or development team) opened the editor in this browser session ($_SESSION['fc_editor']);
 *  - the page is loaded inside a frame (Sec-Fetch-Dest: iframe) or asks for ?fc_edit=1;
 *  - it is a GET of a public page (never a sent form, so bookings and SMS made in the preview get clean text),
 *    and not a file, calendar or live-feed response.
 *
 * Mark: U+2063, the entry's number in bits (U+200B = 0, U+200C = 1), U+2064, the text, then U+2062.
 */

/** Hospital details shown as text on the site that the editor may change (others, like phone numbers, feed links) */
const FC_EDIT_SETTINGS = [
    'hospital_name' => 'Hospital name',
    'hospital_town' => 'Town',
    'tagline'       => 'Short welcome line',
    'address'       => 'Address',
    'opening_hours' => 'Opening hours (one per line)',
];

/** Responses that are not pages: never marked */
const FC_EDIT_SKIP = ['ics.php', 'board_feed.php', 'media.php', 'callback.php'];

function fc_edit_mode(): bool
{
    static $on = null;
    if ($on !== null) return $on;
    $on = false;
    if (PHP_SAPI === 'cli') return false;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return false;
    if (empty($_SESSION['fc_editor'])) return false;
    $inFrame = ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'iframe' || ($_GET['fc_edit'] ?? '') === '1';
    if (!$inFrame) return false;
    if (function_exists('i18n_english_only_area') && i18n_english_only_area()) return false;
    if (in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), FC_EDIT_SKIP, true)) return false;
    $me = current_admin();
    if (!$me || !in_array($me['role'], ['main', 'dev'], true)) return false;
    $on = true;
    if (!headers_sent()) header('Cache-Control: no-store');
    return true;
}

/** The texts marked on this page, by number: [['t' => 't'|'s', 'k' => key], ...] */
function &fc_edit_registry(): array
{
    static $list = [];
    return $list;
}

function fc_edit_mark(string $type, string $key, string $text): string
{
    $list = &fc_edit_registry();
    $id = array_search(['t' => $type, 'k' => $key], $list, true);
    if ($id === false) {
        $id = count($list);
        $list[] = ['t' => $type, 'k' => $key];
    }
    $bits = strtr(decbin($id), ['0' => "\u{200B}", '1' => "\u{200C}"]);
    return "\u{2063}" . $bits . "\u{2064}" . $text . "\u{2062}";
}

/** Removes every edit mark from a text (e.g. before it is stored or compared) */
function fc_edit_strip(string $text): string
{
    return preg_replace('/\x{2063}[\x{200B}\x{200C}]*\x{2064}|\x{2062}/u', '', $text) ?? $text;
}

/** For the end of the page in edit mode: the list of marked texts and the frame script */
function fc_edit_footer(): string
{
    if (!fc_edit_mode()) return '';
    $json = json_encode(fc_edit_registry(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    $v = @filemtime(dirname(__DIR__) . '/assets/js/editor-frame.js') ?: 1;
    return '<script type="application/json" id="fc-edit-data">' . $json . '</script>'
        . '<script src="' . e(base_url('assets/js/editor-frame.js')) . '?v=' . $v . '" defer></script>';
}

/**
 * What the editor panel shows for one text: its label and current English / Sinhala values (as typed, with their
 * {placeholders}), the file's defaults, and which {placeholders} must stay. Null when the key is not editable.
 */
function fc_edit_describe(string $type, string $key): ?array
{
    if ($type === 's') {
        if (!isset(FC_EDIT_SETTINGS[$key])) return null;
        return ['type' => 's', 'key' => $key, 'label' => FC_EDIT_SETTINGS[$key], 'en' => setting($key),
            'multiline' => in_array($key, ['address', 'opening_hours'], true)];
    }
    if ($type !== 't') return null;
    $en = i18n_catalog('en');
    if (!isset($en[$key])) return null;
    preg_match_all('/\{[a-z_]+\}/', $en[$key], $m);
    $si = i18n_catalog('si');
    return [
        'type' => 't', 'key' => $key, 'label' => $key,
        'en' => i18n_overrides('en')[$key] ?? $en[$key],
        'si' => i18n_overrides('si')[$key] ?? ($si[$key] ?? ''),
        'en_default' => $en[$key], 'si_default' => $si[$key] ?? '',
        'placeholders' => array_values(array_unique($m[0])),
        'multiline' => mb_strlen($en[$key]) > 80 || str_contains($en[$key], "\n"),
    ];
}

/**
 * Saves one text from the editor. Returns null when saved, or the message to show. An empty English or Sinhala
 * text goes back to the default text. {placeholders} (replaced by real values on the site) must be kept.
 */
function fc_edit_save(string $type, string $key, string $en, ?string $si): ?string
{
    $clean = fn(string $v): string => mb_substr(trim(str_replace("\r\n", "\n", fc_edit_strip($v))), 0, 2000);
    $en = $clean($en);
    $now = date('Y-m-d H:i:s');
    $pdo = db();
    if ($type === 's') {
        if (!isset(FC_EDIT_SETTINGS[$key])) return 'This text cannot be changed here.';
        if ($key === 'hospital_name' && $en === '') return 'The hospital name cannot be empty.';
        $has = $pdo->prepare('SELECT 1 FROM settings WHERE skey = ?');
        $has->execute([$key]);
        $pdo->prepare($has->fetchColumn() ? 'UPDATE settings SET svalue = ? WHERE skey = ?' : 'INSERT INTO settings (svalue, skey) VALUES (?, ?)')
            ->execute([$en, $key]);
        return null;
    }
    $d = fc_edit_describe($type, $key);
    if (!$d) return 'This text cannot be changed here. Reload the page and try again.';
    $si = $clean((string)$si);
    foreach (['English' => $en, 'Sinhala' => $si] as $name => $text) {
        $lost = array_values(array_filter($d['placeholders'], fn($p) => $text !== '' && !str_contains($text, $p)));
        if ($lost) {
            return "Not saved: the $name text must keep " . implode(', ', $lost)
                . ' exactly as it is (the website puts the real value there).';
        }
    }
    // The same as the default text: store nothing, so later improvements to the default text still show
    i18n_save_override($pdo, $key, 'en', $en === $d['en_default'] ? '' : $en, $now);
    i18n_save_override($pdo, $key, 'si', $si === $d['si_default'] ? '' : $si, $now);
    return null;
}

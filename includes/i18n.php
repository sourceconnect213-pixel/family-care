<?php
/**
 * Language layer: Sinhala ('si') and English ('en') for the public site.
 * The admin panel and doctor portal are always English.
 *
 * Lookup order: Sinhala override -> lang/si.php (Sinhala pages only) -> English override -> lang/en.php.
 * en.php is the source of truth for the list of keys.
 */

/** Language state for this request (by reference; tests reset it with i18n_reset()) */
function &i18n_ref(): array
{
    static $state = ['lang' => null, 'forced' => [], 'overrides' => null, 'catalogs' => [], 'missing' => [], 'ob' => false];
    return $state;
}

/** True when the running script is under /admin/ or /portal/ (those stay English) */
function i18n_english_only_area(): bool
{
    $root = realpath(__DIR__ . '/..') ?: '';
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    if ($root === '' || $script === '') return false;
    foreach (['admin', 'portal'] as $dir) {
        if (str_starts_with($script, $root . DIRECTORY_SEPARATOR . $dir . DIRECTORY_SEPARATOR)) return true;
    }
    return false;
}

function i18n_valid(mixed $v): bool
{
    return $v === 'si' || $v === 'en';
}

/** Work out the language from ?lang=, then the cookie, then English. Sets the cookie for a valid ?lang=. */
function i18n_resolve(bool $setCookie): string
{
    if (i18n_english_only_area()) return 'en';
    $q = $_GET['lang'] ?? null;
    if (i18n_valid($q)) {
        if ($setCookie && !headers_sent()) {
            setcookie('lang', $q, [
                'expires'  => time() + 31536000,
                'path'     => '/',
                'samesite' => 'Lax',
                'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
            ]);
        }
        return $q;
    }
    $c = $_COOKIE['lang'] ?? null;
    return i18n_valid($c) ? $c : 'en';
}

function current_lang(): string
{
    $s = &i18n_ref();
    if ($s['forced']) return end($s['forced']);
    return $s['lang'] ??= i18n_resolve(true);
}

/** Run $fn with the language forced (e.g. SMS texts are always English); restored afterwards. */
function in_lang(string $lang, callable $fn): mixed
{
    $s = &i18n_ref();
    $s['forced'][] = i18n_valid($lang) ? $lang : 'en';
    try {
        return $fn();
    } finally {
        array_pop($s['forced']);
    }
}

/** For tests only: forget the memoised language, overrides and catalogues so they are re-read from $_GET/$_COOKIE/the database. */
function i18n_reset(): void
{
    $s = &i18n_ref();
    $s['lang'] = null;
    $s['forced'] = [];
    $s['overrides'] = null;
    $s['catalogs'] = [];
    $s['missing'] = [];
    $s['lang'] = i18n_resolve(false);
}

function i18n_catalog(string $lang): array
{
    $s = &i18n_ref();
    if (!isset($s['catalogs'][$lang])) {
        $dir = $GLOBALS['FC_LANG_DIR'] ?? __DIR__ . '/lang';
        $file = $dir . '/' . $lang . '.php';
        $s['catalogs'][$lang] = is_file($file) ? i18n_load($file) : [];
    }
    return $s['catalogs'][$lang];
}

/** Read a catalogue file in its own scope (so its variables cannot touch ours) */
function i18n_load(string $file): array
{
    return (array)(require $file);
}

/** Sinhala text edited in Admin -> Translations; loaded once per request */
/**
 * Texts changed in the admin panel (Translations, Visual editor), by language: 'si' and, from v21, 'en'.
 * An empty value means "use the file".
 */
function i18n_overrides(string $lang = 'si'): array
{
    $s = &i18n_ref();
    if ($s['overrides'] === null) {
        $s['overrides'] = ['si' => [], 'en' => []];
        try {
            $hasEn = (int)setting('schema_version') >= 21;
            foreach (db()->query('SELECT tkey, si' . ($hasEn ? ', en' : '') . ' FROM translations') as $r) {
                foreach (['si', 'en'] as $l) {
                    if (trim((string)($r[$l] ?? '')) !== '') $s['overrides'][$l][$r['tkey']] = $r[$l];
                }
            }
        } catch (Throwable $e) {
            // table not there yet: fall back to the files
        }
    }
    return $s['overrides'][$lang] ?? [];
}

/**
 * Saves the admin's text for one key in one language ('si' or 'en'); an empty text goes back to the file's text.
 * The other language's override is kept. Saving the Sinhala text also marks the key as reviewed.
 */
function i18n_save_override(PDO $pdo, string $key, string $lang, string $text, string $now): void
{
    if (!in_array($lang, ['si', 'en'], true)) throw new InvalidArgumentException('language');
    $value = $text === '' ? null : $text;
    $has = $pdo->prepare('SELECT 1 FROM translations WHERE tkey = ?');
    $has->execute([$key]);
    if ($has->fetchColumn()) {
        $pdo->prepare("UPDATE translations SET $lang = ?, updated_at = ?" . ($lang === 'si' ? ', reviewed = 1' : '') . ' WHERE tkey = ?')
            ->execute([$value, $now, $key]);
    } else {
        try {
            $pdo->prepare("INSERT INTO translations (tkey, $lang, reviewed, updated_at) VALUES (?,?,?,?)")
                ->execute([$key, $value, $lang === 'si' ? 1 : 0, $now]);
        } catch (PDOException $e) {
            if (!db_is_duplicate($e)) throw $e; // saved twice at once: the other request won, save over it
            $pdo->prepare("UPDATE translations SET $lang = ?, updated_at = ? WHERE tkey = ?")->execute([$value, $now, $key]);
        }
    }
    $s = &i18n_ref();
    $s['overrides'] = null;
}

/**
 * Admin -> Translations "Mark as reviewed": sets reviewed on the key's row, or adds a row with no Sinhala text.
 * Safe on SQLite and MySQL, and when the same key is marked twice at once (a double-click): MySQL counts an UPDATE
 * that changes nothing as 0 rows, so the row's existence is checked instead, and an INSERT that lost a race to
 * another request falls back to the UPDATE.
 */
function i18n_mark_reviewed(PDO $pdo, string $key, string $now): void
{
    $update = fn() => $pdo->prepare('UPDATE translations SET reviewed = 1, updated_at = ? WHERE tkey = ?')->execute([$now, $key]);
    $has = $pdo->prepare('SELECT 1 FROM translations WHERE tkey = ?');
    $has->execute([$key]);
    if ($has->fetchColumn()) {
        $update();
        return;
    }
    try {
        $pdo->prepare('INSERT INTO translations (tkey, si, reviewed, updated_at) VALUES (?,NULL,1,?)')->execute([$key, $now]);
    } catch (PDOException $e) {
        if (!db_is_duplicate($e)) throw $e; // not a duplicate key
        $update();
    }
}

function i18n_note_missing(string $key): void
{
    if (getenv('FC_I18N_STRICT') !== '1') return;
    $s = &i18n_ref();
    $s['missing'][$key] = true;
    if (!$s['ob']) {
        $s['ob'] = true;
        ob_start(function (string $buf) {
            $keys = array_keys(i18n_ref()['missing']);
            foreach ($keys as $k) $buf .= '<!--i18n-missing:' . $k . '-->';
            return $buf;
        });
    }
}

/** Text for $key in the current language; {name} placeholders are replaced with plain text (callers escape with e()). */
function t(string $key, array $vars = []): string
{
    $text = null;
    if (current_lang() === 'si') {
        $text = i18n_overrides('si')[$key] ?? null;
        if ($text === null || $text === '') $text = i18n_catalog('si')[$key] ?? null;
    }
    if ($text === null || $text === '') $text = i18n_overrides('en')[$key] ?? null;
    if ($text === null || $text === '') $text = i18n_catalog('en')[$key] ?? null;
    if ($text === null || $text === '') {
        i18n_note_missing($key);
        return $key;
    }
    if ($vars) {
        $map = [];
        foreach ($vars as $k => $v) $map['{' . $k . '}'] = (string)$v;
        $text = strtr($text, $map);
    }
    // Visual editor (admin/editor.php): marks the text so a click on it opens its editor; never in SMS or forced texts
    if (!i18n_ref()['forced'] && function_exists('fc_edit_mode') && fc_edit_mode()) $text = fc_edit_mark('t', $key, $text);
    return $text;
}

/** A sentence that mentions the hospital phone; KEY_nophone is used while no phone is entered, so it never says "call" with nothing after it. */
function t_phone(string $key, string $phone, array $vars = []): string
{
    return $phone === '' ? t($key . '_nophone', $vars) : t($key, $vars + ['phone' => $phone]);
}

/** Plural form: KEY_one when $n is 1, otherwise KEY_other; {n} is available. */
function tn(string $key, int $n, array $vars = []): string
{
    return t($key . ($n === 1 ? '_one' : '_other'), $vars + ['n' => $n]);
}

/** Current page URL (relative, like every other internal link) with ?lang= set; other parameters kept. */
function lang_url(string $lang): string
{
    $root = realpath(__DIR__ . '/..') ?: '';
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
    $rel = ($root !== '' && str_starts_with($script, $root)) ? ltrim(str_replace(DIRECTORY_SEPARATOR, '/', substr($script, strlen($root))), '/') : basename($script);
    $q = $_GET;
    $q['lang'] = $lang;
    return base_url($rel) . '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
}

/** Specialty name in the current language (Sinhala when set, else the English name) */
function spec_name(array $specialty): string
{
    if (current_lang() === 'si' && trim((string)($specialty['name_si'] ?? '')) !== '') return $specialty['name_si'];
    return (string)$specialty['name'];
}

/** Time as "4.00 pm" in English, "ප.ව. 4.00" in Sinhala */
function i18n_time(int $ts): string
{
    if (current_lang() !== 'si') return date('g.i a', $ts);
    return t(date('a', $ts)) . ' ' . date('g.i', $ts);
}

/** date() with Sinhala day, month and am/pm names when the language is Sinhala */
function i18n_date(string $format, int $ts): string
{
    if (current_lang() !== 'si') return date($format, $ts);
    $out = '';
    $len = strlen($format);
    for ($i = 0; $i < $len; $i++) {
        $c = $format[$i];
        if ($c === '\\' && $i + 1 < $len) {
            $out .= $format[++$i];
        } elseif (substr($format, $i, 5) === 'g.i a' || substr($format, $i, 5) === 'g.i A') {
            $out .= i18n_time($ts);
            $i += 4;
        } elseif ($c === 'l') {
            $out .= t('day_' . date('w', $ts));
        } elseif ($c === 'D') {
            $out .= t('day_short_' . date('w', $ts));
        } elseif ($c === 'F') {
            $out .= t('month_' . date('n', $ts));
        } elseif ($c === 'M') {
            $out .= t('month_short_' . date('n', $ts));
        } elseif ($c === 'a' || $c === 'A') {
            $out .= t(date('a', $ts));
        } else {
            $out .= date($c, $ts);
        }
    }
    return $out;
}

// Resolve the language now so the lang cookie goes out before any page output.
current_lang();

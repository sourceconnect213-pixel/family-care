<?php
/**
 * Front controller for Vercel (see README, "Hosting on Vercel"). vercel.json sends every request that is not a static
 * file to this script, which runs the page the address names, exactly as Apache would run it:
 *   /  → index.php      /doctors.php → doctors.php      /admin/ → admin/index.php      /portal/login.php → portal/login.php
 * Only real pages run: .php files in the site root, admin/ and portal/ whose names do not start with "_" (partials).
 * Everything else answers 404: includes/, data/, tests/, tools/, docs/, uploads/, api/, hidden files, "..", encoded or
 * not, NUL bytes, and files that do not exist.
 *
 * Locally: php -S 127.0.0.1:8123 api/index.php (from the site folder). Files under assets/ are then served by
 * php -S itself; on Vercel its CDN serves them before a request ever reaches this script.
 */

/**
 * The page to run for this request, or an array [status, location] for a redirect, or null for 404 (plain), or
 * false for a static file php -S should serve itself. Sets nothing; fc_front_prepare() does.
 */
function fc_front_route(string $root, string $uri): string|array|false|null
{
    $rawPath = explode('?', $uri, 2)[0];
    if ($rawPath === '' || $rawPath[0] !== '/') return null;
    // NUL bytes, backslashes and encoded slashes have no business in an address here
    if (preg_match('/%00|%2f|%5c/i', $rawPath)) return null;
    $path = rawurldecode($rawPath);
    if (str_contains($path, "\0") || str_contains($path, '\\') || str_contains($path, '%')) return null;
    if (!mb_check_encoding($path, 'UTF-8')) return null;

    $segments = explode('/', substr($path, 1));
    $dirOnly = end($segments) === '';
    if ($dirOnly) array_pop($segments);
    foreach ($segments as $s) {
        // no "." or "..", no hidden files (.git, .env, .htaccess), no empty segments ("//")
        if ($s === '' || $s[0] === '.') return null;
    }

    $top = $segments[0] ?? '';
    $blocked = ['includes', 'data', 'tests', 'tools', 'docs', 'api', 'vendor', 'node_modules', '_site'];
    if (in_array(strtolower($top), $blocked, true)) return null;

    // static files: assets/ always; uploads/doctors and uploads/site only while files are on this disk (local storage)
    if ($top === 'assets' || $top === 'uploads') {
        $rel = implode('/', $segments);
        $file = realpath($root . '/' . $rel);
        if ($file === false || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) return null;
        if (preg_match('/\.(php\d?|phtml|phar|inc|sqlite.*|htaccess|md)$/i', $file)) return null;
        if ($top === 'uploads') {
            require_once $root . '/includes/config.php';
            require_once $root . '/includes/storage.php';
            if (!storage_is_local() || !preg_match('#^uploads/(doctors|site)/[a-f0-9]{20}(_600)?\.(jpg|png|webp|mp4|webm)$#', $rel)) return null;
        }
        return false;
    }

    if ($dirOnly || $segments === []) $segments[] = 'index.php';
    // "/admin" (a folder without its slash): the browser needs the slash to resolve the page's relative links
    if (count($segments) === 1 && in_array($segments[0], ['admin', 'portal'], true)) {
        $q = explode('?', $uri, 2)[1] ?? '';
        return [301, '/' . $segments[0] . '/' . ($q !== '' ? '?' . $q : '')];
    }
    if (count($segments) > 2) return null;
    if (count($segments) === 2 && !in_array($segments[0], ['admin', 'portal'], true)) return null;
    $name = end($segments);
    if (!preg_match('/^[a-z0-9][a-z0-9_-]*\.php$/', $name)) return null;

    $rel = implode('/', $segments);
    $file = realpath($root . '/' . $rel);
    if ($file === false || !is_file($file) || $file !== $root . '/' . $rel) return null;
    return $file;
}

/** Make the page see the request as Apache would show it: its own script name and folder; Vercel's proxy headers */
function fc_front_prepare(string $root, string $file): void
{
    $script = '/' . substr($file, strlen($root) + 1);
    $_SERVER['SCRIPT_FILENAME'] = $file;
    $_SERVER['SCRIPT_NAME'] = $script;
    $_SERVER['PHP_SELF'] = $script;
    $_SERVER['DOCUMENT_ROOT'] = $root;
    unset($_SERVER['PATH_INFO'], $_SERVER['PATH_TRANSLATED'], $_SERVER['ORIG_PATH_INFO']);

    // On Vercel the page runs behind Vercel's proxy (PHP's built-in server on localhost): the visitor's address and
    // whether they came over HTTPS are in headers Vercel itself sets (a visitor's own copies are replaced).
    if (getenv('VERCEL')) {
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            $_SERVER['HTTPS'] = 'on';
            $_SERVER['SERVER_PORT'] = '443';
        }
        $ip = trim(explode(',', (string)($_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) $_SERVER['REMOTE_ADDR'] = $ip;
    }
    chdir(dirname($file));
}

/** 404: the site's own "page not found" for addresses in the root folder, a plain answer for anything else */
function fc_front_not_found(string $root, string $uri): never
{
    http_response_code(404);
    $path = explode('?', $uri, 2)[0];
    // the friendly page only where its relative links work (one level deep) and never for a refused folder
    if (preg_match('#^/[A-Za-z0-9_-]+(\.php)?$#', $path) && is_file($root . '/index.php')) {
        fc_front_prepare($root, $root . '/index.php');
        require $root . '/includes/functions.php';
        [$nfTitle, $nfText, $nfLink, $nfLinkText] = [t('page.not_found'), t('page.not_found_text'), base_url('index.php'), t('nf.home')];
        require $root . '/includes/not_found.php';
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    exit('Not found.');
}

function fc_front_controller(): string|false
{
    $root = dirname(__DIR__);
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $route = fc_front_route($root, $uri);
    if ($route === false) {
        // php -S (local testing) serves the static file itself; anywhere else nothing should reach here for one
        if (PHP_SAPI === 'cli-server') return false;
        fc_front_not_found($root, $uri);
    }
    if ($route === null) fc_front_not_found($root, $uri);
    if (is_array($route)) {
        header('Location: ' . $route[1], true, $route[0]);
        exit;
    }
    fc_front_prepare($root, $route);
    return $route;
}

// The page runs in the global scope, as it would on its own: only its path is left in a variable here
if (($fcFrontPage = fc_front_controller()) === false) return false;
require $fcFrontPage;

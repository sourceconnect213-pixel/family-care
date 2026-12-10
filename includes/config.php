<?php
/**
 * Care Hospital – core configuration.
 * Edit these values for your server. Everything else (hospital phone,
 * address, fees, booking window) is edited from the admin panel → Settings.
 */

date_default_timezone_set('Asia/Colombo');

// Private settings for this server (database password and the like), kept out of the repository: includes/config.local.php
// defines any of the constants below; see includes/config.local.example.php. It is skipped whenever the environment
// chooses the database (the tests and tools always do), so a test can never reach the live database.
if (getenv('FC_DB_PATH') === false && getenv('FC_DB_DRIVER') === false && is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// Database: 'sqlite' needs no setup. 'pgsql' is Supabase (PostgreSQL); 'mysql' also works.
defined('DB_DRIVER') || define('DB_DRIVER', getenv('FC_DB_DRIVER') ?: 'sqlite');
defined('DB_SQLITE_PATH') || define('DB_SQLITE_PATH', getenv('FC_DB_PATH') ?: __DIR__ . '/../data/family_care.sqlite');
defined('DB_HOST') || define('DB_HOST', getenv('FC_DB_HOST') ?: 'localhost');
defined('DB_NAME') || define('DB_NAME', getenv('FC_DB_NAME') ?: 'family_care');
defined('DB_USER') || define('DB_USER', getenv('FC_DB_USER') ?: 'root');
defined('DB_PASS') || define('DB_PASS', getenv('FC_DB_PASS') ?: '');
defined('DB_PORT') || define('DB_PORT', getenv('FC_DB_PORT') ?: '5432');
defined('DB_SCHEMA') || define('DB_SCHEMA', getenv('FC_DB_SCHEMA') ?: 'care');
defined('DB_SSLMODE') || define('DB_SSLMODE', getenv('FC_DB_SSLMODE') ?: 'require');

// Where doctor photos are stored (must be writable by PHP)
define('UPLOAD_DIR', __DIR__ . '/../uploads/doctors');
define('UPLOAD_URL', 'uploads/doctors');

// Set to true while developing to see PHP errors in the browser
define('APP_DEBUG', getenv('FC_DEBUG') === '1');

/**
 * True when the site runs on Vercel (serverless, see README "Hosting on Vercel"): Vercel sets VERCEL=1. There the disk
 * is read-only except the temp directory and each request may run on a fresh instance, so sessions and uploaded files
 * are kept in the database and uploads are capped at 4 MB (Vercel refuses request bodies over 4.5 MB).
 */
function fc_on_vercel(): bool
{
    return (string)getenv('VERCEL') !== '' && (string)getenv('VERCEL') !== '0';
}

/** The upload limit to show and enforce, in MB: $mb as always, at most 4 on Vercel */
function upload_mb(int $mb): int
{
    return fc_on_vercel() ? min($mb, 4) : $mb;
}

/**
 * A folder for the site's own cache files (data/ as always). On Vercel, or wherever data/ cannot be written, the system
 * temp directory instead: losing those files only costs a fresh download.
 */
function fc_cache_dir(): string
{
    $data = dirname(__DIR__) . '/data';
    return !fc_on_vercel() && is_dir($data) && is_writable($data) ? $data : sys_get_temp_dir();
}

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

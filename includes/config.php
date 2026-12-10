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

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

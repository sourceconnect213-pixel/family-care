<?php
/**
 * Private settings for the live server. Copy this file to includes/config.local.php on the server
 * (never commit that copy: .gitignore keeps it out) and fill in the password.
 *
 * Supabase (PostgreSQL). Take the host from Supabase → Connect → "Session pooler":
 * most shared hosting has no IPv6, so use the pooler, not db.<ref>.supabase.co.
 * Use session mode (port 5432); transaction mode (6543) breaks PHP's prepared statements.
 * The server needs the pdo_pgsql PHP extension and must allow outgoing connections on port 5432.
 */

define('DB_DRIVER', 'pgsql');
define('DB_HOST', 'aws-0-ap-south-1.pooler.supabase.com'); // copy the exact host from Supabase → Connect
define('DB_PORT', '5432');
define('DB_NAME', 'postgres');
define('DB_USER', 'care_app.zjdovqayygfnovjvylmr');        // the app role, never "postgres"
define('DB_PASS', 'PUT-THE-care_app-PASSWORD-HERE');
define('DB_SCHEMA', 'care');                               // private schema, not exposed to the Supabase API
define('DB_SSLMODE', 'require');

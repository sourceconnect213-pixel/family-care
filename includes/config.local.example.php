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

/*
 * Optional: keep uploaded files (photos, videos, CVs, lab reports) in Cloudflare R2 instead of uploads/ on this server.
 * Off while R2_BUCKET is missing or empty: files then stay in uploads/ as always. See README, "File storage: Cloudflare R2".
 * Use an R2 API token with "Object Read & Write" on this bucket (and R2_PRIVATE_BUCKET, if used) only. Never make the whole bucket public:
 * private/ holds CVs and patient lab reports, which the site serves only after checking who is asking.
 */
// define('R2_ACCOUNT_ID', 'PUT-THE-CLOUDFLARE-ACCOUNT-ID-HERE');
// define('R2_ACCESS_KEY_ID', 'PUT-THE-R2-ACCESS-KEY-ID-HERE');
// define('R2_SECRET_ACCESS_KEY', 'PUT-THE-R2-SECRET-ACCESS-KEY-HERE');
// define('R2_BUCKET', 'care-hospital-uploads');
// Optional: a custom domain on R2_BUCKET so photos and videos load straight from Cloudflare. Leave it out and they are
// served through media.php instead (simplest and safest). A public domain makes EVERY object in R2_BUCKET public, so
// with R2_PUBLIC_URL set, private files must go to a second bucket with no public access (the site refuses to store
// CVs and lab reports otherwise):
// define('R2_PUBLIC_URL', 'https://media.example.lk');
// define('R2_PRIVATE_BUCKET', 'care-hospital-private');

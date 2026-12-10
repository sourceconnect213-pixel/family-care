<?php
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = db_connect([PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    db_migrate($pdo);
    return $pdo;
}

/**
 * A new connection to the active database, without running the migrations: db() uses it, and the tests use it for a
 * second connection that sees what the web server wrote. Errors throw; $options are added to the PDO options.
 */
function db_connect(array $options = []): PDO
{
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION] + $options;
    if (DB_DRIVER === 'pgsql') {
        // PostgreSQL (Supabase). Every table lives in DB_SCHEMA, which Supabase's public Data API does not expose,
        // and every table has Row Level Security on with no policies (see db_pg_secure()).
        if (!preg_match('/^[a-z_][a-z0-9_]{0,62}$/', DB_SCHEMA)) throw new RuntimeException('FC_DB_SCHEMA must be a plain lower-case name.');
        $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';sslmode=' . DB_SSLMODE;
        // FC_DB_EMULATE_PREPARES=1: no server-side prepared statements, which Supabase's transaction pooler (port 6543)
        // cannot keep between transactions. FC_DB_ROLE_DEFAULTS=1 as well: the database role already has search_path
        // and timezone as defaults (ALTER ROLE … SET), so the per-connection SETs are skipped (a pooled connection
        // must not carry session settings).
        $emulate = getenv('FC_DB_EMULATE_PREPARES') === '1';
        if ($emulate) $options += [PDO::ATTR_EMULATE_PREPARES => true];
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options + [PDO::ATTR_TIMEOUT => 10]);
        if (db_is_scratch()) $pdo->exec('CREATE SCHEMA IF NOT EXISTS ' . DB_SCHEMA);
        if (!($emulate && getenv('FC_DB_ROLE_DEFAULTS') === '1')) {
            $pdo->exec('SET search_path TO ' . DB_SCHEMA);
            $pdo->exec("SET TIME ZONE 'Asia/Colombo'");
        }
        return $pdo;
    }
    if (DB_DRIVER === 'mysql') {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+05:30'");
        return $pdo;
    }
    $dir = dirname(DB_SQLITE_PATH);
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $pdo = new PDO('sqlite:' . DB_SQLITE_PATH, null, null, $options + [PDO::ATTR_TIMEOUT => 10]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 10000');
    return $pdo;
}

function db_is_sqlite(): bool
{
    return DB_DRIVER !== 'mysql' && DB_DRIVER !== 'pgsql';
}

function db_is_pgsql(): bool
{
    return DB_DRIVER === 'pgsql';
}

/** The case-insensitive LIKE for searches people type: PostgreSQL's LIKE is case-sensitive, so it gets ILIKE */
function db_like(): string
{
    return db_is_pgsql() ? 'ILIKE' : 'LIKE';
}

/** Was this a duplicate key (a UNIQUE or PRIMARY KEY clash)? SQLite and MySQL say 23000, PostgreSQL 23505. */
function db_is_duplicate(PDOException $e): bool
{
    return in_array((string)$e->getCode(), ['23000', '23505'], true);
}

/** The column type of an auto-numbered primary key, for the active database */
function db_auto(): string
{
    if (db_is_pgsql()) return 'SERIAL PRIMARY KEY';
    return db_is_sqlite() ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
}

/** The table options that follow CREATE TABLE (…): MySQL only */
function db_engine(): string
{
    return DB_DRIVER === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
}

/**
 * True when the active database is a throwaway SQLite file inside the system temp directory (tests/run.php,
 * tools/check-pages.php and tools/build-preview.php use one). The live site's database never is, so test-only
 * behaviour (a fixed clock, sample data) can never reach it.
 */
function db_is_scratch(): bool
{
    $inTemp = function (string $path): bool {
        $dir = $path === '' ? false : realpath(dirname($path));
        $tmp = realpath(sys_get_temp_dir());
        return $dir !== false && $tmp !== false && ($dir === $tmp || str_starts_with($dir, $tmp . DIRECTORY_SEPARATOR));
    };
    if (db_is_pgsql()) {
        // A throwaway schema on a database server on this machine (tests/run.php with FC_DB_DRIVER=pgsql); never Supabase
        return in_array(DB_HOST, ['127.0.0.1', 'localhost', '::1'], true) && str_starts_with(DB_SCHEMA, 'fc_scratch_')
            && getenv('FC_DB_SCHEMA') === DB_SCHEMA;
    }
    // Both the database this process opened and the FC_DB_PATH it would pass on must be scratch files
    return db_is_sqlite() && $inTemp(DB_SQLITE_PATH) && $inTemp((string)getenv('FC_DB_PATH'));
}

function db_migrate(PDO $pdo): void
{
    $auto = db_auto();
    $text = DB_DRIVER === 'mysql' ? 'VARCHAR(255)' : 'TEXT';
    $long = 'TEXT';
    $engine = db_engine();

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        skey VARCHAR(64) PRIMARY KEY,
        svalue $long
    )$engine");

    $version = (int)$pdo->query("SELECT svalue FROM settings WHERE skey = 'schema_version'")->fetchColumn();
    if ($version < 1) db_migrate_v1($pdo, $auto, $text, $long, $engine);
    if ($version < 2) db_migrate_v2($pdo, $auto, $text, $long, $engine);
    if ($version < 3) db_migrate_v3($pdo, $auto, $text, $long, $engine);
    if ($version < 4) db_migrate_v4($pdo, $auto, $text, $long, $engine);
    if ($version < 5) db_migrate_v5($pdo);
    if ($version < 6) db_migrate_v6($pdo);
    if ($version < 7) db_migrate_v7($pdo);
    if ($version < 8) db_migrate_v8($pdo);
    if ($version < 9) db_migrate_v9($pdo);
    if ($version < 10) db_migrate_v10($pdo);
    if ($version < 11) db_migrate_v11($pdo);
    if ($version < 12) db_migrate_v12($pdo);
    if ($version < 13) db_migrate_v13($pdo);
    if ($version < 14) db_migrate_v14($pdo);
    if ($version < 15) db_migrate_v15($pdo);
    if ($version < 16) db_migrate_v16($pdo);
    if ($version < 17) db_migrate_v17($pdo);
    if ($version < 18) db_migrate_v18($pdo);
    if ($version < 19) db_migrate_v19($pdo);
    if ($version < 20) db_migrate_v20($pdo);
    if ($version < 21) db_migrate_v21($pdo);
    if ($version < 22) db_migrate_v22($pdo);
    if (db_is_pgsql() && $version < DB_SCHEMA_VERSION) db_pg_secure($pdo);
}

/** The schema version the migrations above reach */
const DB_SCHEMA_VERSION = 22;

/**
 * PostgreSQL (Supabase): Row Level Security on every table, with no policies, so Supabase's anon and authenticated
 * API roles can read or change nothing even if the schema were ever exposed. The website's own database role owns
 * the tables, so RLS does not apply to it. Runs after every migration, so new tables are covered too.
 */
function db_pg_secure(PDO $pdo): void
{
    $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = current_schema()")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) $pdo->exec('ALTER TABLE ' . $t . ' ENABLE ROW LEVEL SECURITY');
}

/** Version 1: core tables and sample data */
function db_migrate_v1(PDO $pdo, string $auto, string $text, string $long, string $engine): void
{

    $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
        id $auto,
        username $text NOT NULL UNIQUE,
        name $text NOT NULL,
        password_hash $text NOT NULL,
        created_at $text NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id $auto,
        ip VARCHAR(45) NOT NULL,
        attempted_at INT NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS specialties (
        id $auto,
        name $text NOT NULL,
        description $long,
        sort_order INT NOT NULL DEFAULT 0
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS doctors (
        id $auto,
        name $text NOT NULL,
        specialty_id INT,
        qualifications $text,
        bio $long,
        photo $text,
        fee DECIMAL(10,2) NOT NULL DEFAULT 0,
        active INT NOT NULL DEFAULT 1,
        created_at $text NOT NULL,
        FOREIGN KEY (specialty_id) REFERENCES specialties(id) ON DELETE SET NULL
    )$engine");

    // Weekly recurring sessions. weekday: 0 = Sunday … 6 = Saturday
    $pdo->exec("CREATE TABLE IF NOT EXISTS schedules (
        id $auto,
        doctor_id INT NOT NULL,
        weekday INT NOT NULL,
        start_time VARCHAR(5) NOT NULL,
        end_time VARCHAR(5) NOT NULL,
        max_patients INT NOT NULL DEFAULT 20,
        minutes_per_patient INT NOT NULL DEFAULT 10,
        room $text,
        active INT NOT NULL DEFAULT 1,
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
    )$engine");

    // Doctor not available on a date (whole day if schedule_id is NULL)
    $pdo->exec("CREATE TABLE IF NOT EXISTS leaves (
        id $auto,
        doctor_id INT NOT NULL,
        leave_date VARCHAR(10) NOT NULL,
        schedule_id INT,
        reason $text,
        created_at $text NOT NULL,
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS appointments (
        id $auto,
        ref VARCHAR(12) NOT NULL UNIQUE,
        doctor_id INT NOT NULL,
        schedule_id INT NOT NULL,
        appt_date VARCHAR(10) NOT NULL,
        number INT NOT NULL,
        patient_name $text NOT NULL,
        phone VARCHAR(20) NOT NULL,
        nic VARCHAR(20),
        age INT,
        gender VARCHAR(10),
        notes $long,
        status VARCHAR(12) NOT NULL DEFAULT 'booked',
        source VARCHAR(10) NOT NULL DEFAULT 'online',
        ip VARCHAR(45),
        created_at $text NOT NULL,
        UNIQUE (schedule_id, appt_date, number),
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE,
        FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE
    )$engine");

    foreach (['CREATE INDEX idx_appt_date ON appointments (appt_date)', 'CREATE INDEX idx_appt_phone ON appointments (phone)'] as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) { /* index already exists */ }
    }

    db_seed($pdo);

    $pdo->prepare("INSERT INTO settings (skey, svalue) VALUES ('schema_version', '1')")->execute();
}

/** Version 2: doctor logins, SMS notifications */
function db_migrate_v2(PDO $pdo, string $auto, string $text, string $long, string $engine): void
{
    $pdo->exec('ALTER TABLE doctors ADD COLUMN username VARCHAR(64)');
    $pdo->exec("ALTER TABLE doctors ADD COLUMN password_hash $text");
    $pdo->exec('ALTER TABLE doctors ADD COLUMN login_enabled INT NOT NULL DEFAULT 0');
    $pdo->exec('CREATE UNIQUE INDEX idx_doctor_username ON doctors (username)');
    // lets the doctor's page highlight bookings they haven't seen yet
    $pdo->exec('ALTER TABLE appointments ADD COLUMN seen_by_doctor INT NOT NULL DEFAULT 0');

    $pdo->exec("CREATE TABLE IF NOT EXISTS sms_log (
        id $auto,
        appointment_id INT,
        recipient VARCHAR(20) NOT NULL,
        kind VARCHAR(20) NOT NULL,
        message $long NOT NULL,
        status VARCHAR(12) NOT NULL,
        response $long,
        created_at $text NOT NULL
    )$engine");

    $st = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ([
        'sms_provider'        => 'off',   // off | notify_lk | text_lk
        'sms_user_id'         => '',
        'sms_api_key'         => '',
        'sms_sender_id'       => '',
        'official_number'     => '',
        'sms_to_patient'      => '1',
        'sms_to_official'     => '1',
    ] as $k => $v) $st->execute([$k, $v]);

    $pdo->exec("UPDATE settings SET svalue = '2' WHERE skey = 'schema_version'");
}

function db_seed(PDO $pdo): void
{
    $settings = [
        'hospital_name'      => 'Care Hospital',
        'hospital_town'      => 'Kelaniya',
        'tagline'            => 'Channel your doctor without the queue.',
        'phone'              => '',
        'emergency_phone'    => '',
        'email'              => '',
        'address'            => '',
        'opening_hours'      => "OPD: open 24 hours, every day\nLaboratory: 24 hours",
        'hospital_fee'       => '600',
        'booking_days_ahead' => '30',
        'close_before_min'   => '30',
        'map_url'            => 'https://maps.google.com/?q=Kelaniya',
    ];
    $st = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ($settings as $k => $v) $st->execute([$k, $v]);

    // Sample data so the site is not empty on first launch.
    // Replace with the hospital's real doctors from Admin → Doctors.
    $specs = [
        ['General Physician', 'Fevers, infections, long-term conditions and check-ups.'],
        ['Paediatrician', 'Care for babies, children and teenagers.'],
        ['Obstetrician & Gynaecologist', 'Pregnancy care and women\'s health.'],
        ['Cardiologist', 'Heart and blood pressure.'],
        ['ENT Surgeon', 'Ear, nose and throat.'],
        ['Dermatologist', 'Skin, hair and nails.'],
        ['Eye Surgeon', 'Vision checks, cataract and eye conditions.'],
        ['Dental Surgeon', 'Check-ups, fillings, extractions and cleaning.'],
    ];
    $st = $pdo->prepare('INSERT INTO specialties (name, description, sort_order) VALUES (?, ?, ?)');
    foreach ($specs as $i => $s) $st->execute([$s[0], $s[1], $i]);

    $now = date('Y-m-d H:i:s');
    $docs = [
        // name, specialty, qualifications, fee, sessions [weekday, start, end, max]
        ['Dr. Sample Doctor A', 1, 'MBBS (Colombo)', 1500, [[1, '17:00', '20:00', 25], [3, '17:00', '20:00', 25], [5, '17:00', '20:00', 25]]],
        ['Dr. Sample Doctor B', 2, 'MBBS, MD (Paediatrics)', 2500, [[2, '16:00', '19:00', 20], [6, '09:00', '12:00', 20]]],
        ['Dr. Sample Doctor C', 3, 'MBBS, MS (Obs & Gyn)', 3000, [[1, '09:00', '12:00', 15], [4, '16:30', '19:30', 15]]],
        ['Dr. Sample Doctor D', 4, 'MBBS, MD, MRCP (UK)', 3500, [[3, '18:00', '21:00', 15], [0, '09:00', '12:00', 15]]],
        ['Dr. Sample Doctor E', 5, 'MBBS, MS (ENT)', 3000, [[2, '09:00', '11:30', 15], [5, '09:00', '11:30', 15]]],
        ['Dr. Sample Doctor F', 8, 'BDS (Peradeniya)', 1500, [[0, '08:00', '13:00', 20], [1, '08:00', '13:00', 20], [2, '08:00', '13:00', 20], [3, '08:00', '13:00', 20], [4, '08:00', '13:00', 20], [5, '08:00', '13:00', 20], [6, '08:00', '13:00', 20]]],
    ];
    $dst = $pdo->prepare('INSERT INTO doctors (name, specialty_id, qualifications, bio, fee, active, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)');
    $sst = $pdo->prepare('INSERT INTO schedules (doctor_id, weekday, start_time, end_time, max_patients, minutes_per_patient, room, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
    foreach ($docs as $i => $d) {
        $dst->execute([$d[0], $d[1], $d[2], 'Sample profile. Edit this doctor in the admin panel.', $d[3], $now]);
        $id = (int)$pdo->lastInsertId();
        foreach ($d[4] as $s) {
            $mins = (int)round(((strtotime($s[2]) - strtotime($s[1])) / 60) / $s[3]);
            $sst->execute([$id, $s[0], $s[1], $s[2], $s[3], max(5, $mins), 'Room ' . ($i + 1)]);
        }
    }
}

/** Version 3: website content (pages, news & health tips, general services, home page) */
function db_migrate_v3(PDO $pdo, string $auto, string $text, string $long, string $engine): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS pages (
        id $auto,
        slug VARCHAR(60) NOT NULL UNIQUE,
        title $text NOT NULL,
        summary $long,
        body $long,
        image $text,
        in_top_menu INT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        published INT NOT NULL DEFAULT 1,
        updated_at $text NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS posts (
        id $auto,
        title $text NOT NULL,
        kind VARCHAR(10) NOT NULL DEFAULT 'tip',
        summary $long,
        body $long,
        image $text,
        youtube_url $text,
        published_on VARCHAR(10) NOT NULL,
        published INT NOT NULL DEFAULT 1
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS services (
        id $auto,
        name $text NOT NULL,
        description $long,
        sort_order INT NOT NULL DEFAULT 0
    )$engine");

    $now = date('Y-m-d H:i:s');
    $note = "\n\n(Sample text. Edit this page in Admin → Website pages.)";
    $pages = [
        ['about', 'About us', 'A family hospital in Kelaniya, with specialist channelling, a cosmetics section and a 24-hour laboratory under one roof.',
            "Care Hospital looks after families in Kelaniya and the surrounding area. Specialist doctors channel here every day, and our nurses, cosmetics team and laboratory staff work together so you can be seen, tested and treated in one visit.\n\nWe keep our waiting times short with numbered appointments you can book online, and we keep our charges clear: you see the doctor's fee and the hospital charge before you book.$note"],
        ['laboratory', 'Laboratory', 'Blood tests, urine tests and more, with reports the same day for most tests.',
            "Our laboratory runs routine and special tests, including full blood count, blood sugar, lipid profile, liver and kidney function, thyroid tests and urine analysis.\n\nMost reports are ready the same day. Ask at the counter about fasting before your test.$note"],
        ['cosmetics', 'Cosmetics', 'Skin care, hair care and beauty products, with friendly advice.',
            "Our cosmetics section has skin care, hair care and beauty products. Our team can help you choose what suits you.$note"],
        ['facilities', 'Facilities', 'Consultation rooms, emergency care, scanning, X-ray and parking.',
            "Air-conditioned consultation rooms, an emergency treatment unit, X-ray and ultrasound scanning, ECG, a wound dressing room, a cosmetics section and a laboratory, with parking for patients.$note"],
        ['careers', 'Careers', 'Join our team of doctors, nurses and staff.',
            "We are always glad to hear from caring doctors, nurses, cosmetics staff and support staff. Send your CV through the form on this page.$note"],
    ];
    $st = $pdo->prepare('INSERT INTO pages (slug, title, summary, body, in_top_menu, sort_order, published, updated_at) VALUES (?,?,?,?,1,?,1,?)');
    foreach ($pages as $i => $pg) $st->execute([$pg[0], $pg[1], $pg[2], $pg[3], $i, $now]);

    $services = [
        ['Cosmetics', 'Skin care, hair care and beauty products.'],
        ['Laboratory', 'Blood and urine tests, most reports the same day.'],
        ['Emergency treatment unit', 'Open 24 hours for accidents and urgent illness.'],
        ['X-ray', 'Digital X-ray with quick reports.'],
        ['Ultrasound scanning', 'Abdominal, pregnancy and other scans.'],
        ['ECG', 'Heart tracing, done on the spot.'],
        ['Ambulance service', 'Call the emergency number for an ambulance.'],
        ['Home sample collection', 'We collect blood samples at your home.'],
        ['Vaccination', 'Child and adult vaccines.'],
        ['Wound dressing', 'Dressings and minor procedures.'],
    ];
    $st = $pdo->prepare('INSERT INTO services (name, description, sort_order) VALUES (?,?,?)');
    foreach ($services as $i => $sv) $st->execute([$sv[0], $sv[1], $i]);

    $posts = [
        ['Dengue: when to see a doctor', 'Fever for two days or more during the rainy season? Get a blood test.', "If you have a fever for two days or more, with body aches, headache or vomiting, see a doctor and get a full blood count. Drink plenty of fluids, take only paracetamol for fever, and come back at once if you have bleeding, severe stomach pain or feel very weak.\n\n(Sample article. Edit or delete it in Admin → News & health tips.)", -3],
        ['Know your numbers: blood sugar and blood pressure', 'A simple check once a year can catch problems early.', "Adults over 35 should check blood sugar and blood pressure at least once a year, and more often if diabetes or high blood pressure runs in the family. Both tests take a few minutes at our laboratory.\n\n(Sample article. Edit or delete it in Admin → News & health tips.)", -10],
        ['Bringing your child for vaccines', 'What to bring and what to expect.', "Bring your child's health development record (CHDR) book. Mild fever after a vaccine is common; give paracetamol in the right dose and plenty of fluids.\n\n(Sample article. Edit or delete it in Admin → News & health tips.)", -20],
    ];
    $st = $pdo->prepare("INSERT INTO posts (title, kind, summary, body, published_on, published) VALUES (?, 'tip', ?, ?, ?, 1)");
    foreach ($posts as $po) $st->execute([$po[0], $po[1], $po[2], date('Y-m-d', strtotime("$po[3] days"))]);

    $st = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ([
        'hero_title'   => 'Care for the whole family, close to home',
        'hero_text'    => 'Channel specialist doctors in Kelaniya. Book your number online and come in at your time.',
        'hero_image'   => '',
        'about_image'  => '',
        'lab_phone'    => '',
        'whatsapp'     => '',
        'stat1_value'  => '15+',  'stat1_label' => 'Years caring for Kelaniya',
        'stat2_value'  => '{doctors}', 'stat2_label' => 'Specialist doctors',
        'stat3_value'  => '24/7', 'stat3_label' => 'Emergency care',
        'stat4_value'  => '{specialties}', 'stat4_label' => 'Specialties',
    ] as $k => $v) $st->execute([$k, $v]);

    $pdo->exec("UPDATE settings SET svalue = '3' WHERE skey = 'schema_version'");
}

/**
 * Version 4: the hospital's real doctors, OPD duty roster (walk-in, overnight shifts),
 * department pages, careers, IHT Academy courses and an enquiries inbox.
 */
function db_migrate_v4(PDO $pdo, string $auto, string $text, string $long, string $engine): void
{
    // walk-in doctors (OPD) show a duty roster instead of taking bookings
    $pdo->exec("ALTER TABLE doctors ADD COLUMN booking_mode VARCHAR(10) NOT NULL DEFAULT 'channel'");
    foreach (['intro' => $long, 'highlights' => $long, 'phone' => 'VARCHAR(40)', 'hours' => $long, 'location' => $text, 'image' => $text] as $col => $type) {
        $pdo->exec("ALTER TABLE specialties ADD COLUMN $col $type");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS packages (
        id $auto,
        name $text NOT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        tests $long,
        note $long,
        sort_order INT NOT NULL DEFAULT 0,
        active INT NOT NULL DEFAULT 1
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vacancies (
        id $auto,
        title $text NOT NULL,
        department $text,
        job_type VARCHAR(40),
        closing_date VARCHAR(10),
        description $long,
        active INT NOT NULL DEFAULT 1,
        created_at $text NOT NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS courses (
        id $auto,
        title $text NOT NULL,
        level VARCHAR(40) NOT NULL DEFAULT 'Certificate',
        duration VARCHAR(60),
        intake VARCHAR(60),
        fee VARCHAR(60),
        requirements $long,
        description $long,
        image $text,
        sort_order INT NOT NULL DEFAULT 0,
        active INT NOT NULL DEFAULT 1
    )$engine");

    // Every form on the website lands here: contact, feedback, health checks, job and course applications
    $pdo->exec("CREATE TABLE IF NOT EXISTS enquiries (
        id $auto,
        kind VARCHAR(20) NOT NULL,
        ref_id INT,
        ref_title $text,
        name $text NOT NULL,
        phone VARCHAR(20),
        email $text,
        subject $text,
        message $long,
        attachment $text,
        attachment_name $text,
        status VARCHAR(12) NOT NULL DEFAULT 'new',
        ip VARCHAR(45),
        created_at $text NOT NULL
    )$engine");
    try { $pdo->exec('CREATE INDEX idx_enq_status ON enquiries (status)'); } catch (PDOException $e) {}

    /* ---- the hospital's doctors (from the hospital's own list) ---- */
    // Remove the sample doctors, unless test bookings were made with them (then hide them)
    $pdo->exec("UPDATE doctors SET active = 0 WHERE name LIKE 'Dr. Sample Doctor %'");
    $pdo->exec("DELETE FROM doctors WHERE name LIKE 'Dr. Sample Doctor %' AND id NOT IN (SELECT doctor_id FROM appointments)");

    $specId = function (string $name, string $desc, int $sort) use ($pdo): int {
        $st = $pdo->prepare('SELECT id FROM specialties WHERE name = ?');
        $st->execute([$name]);
        if ($id = $st->fetchColumn()) {
            $pdo->prepare('UPDATE specialties SET description = ?, sort_order = ? WHERE id = ?')->execute([$desc, $sort, $id]);
            return (int)$id;
        }
        $pdo->prepare('INSERT INTO specialties (name, description, sort_order) VALUES (?,?,?)')->execute([$name, $desc, $sort]);
        return (int)$pdo->lastInsertId();
    };
    $opd    = $specId('OPD', 'Walk-in doctors for everyday illness, day and night. No appointment needed.', -10);
    $scan   = $specId('Ultrasound Scan', 'Ultrasound scans by our scan doctors.', -9);
    $vog    = $specId('Obstetrician & Gynaecologist', 'Pregnancy care and women\'s health (VOG).', -8);
    $dental = $specId('Dental Surgeon', 'Check-ups, fillings, extractions and cleaning.', -7);

    $pdo->prepare("UPDATE specialties SET intro = ?, highlights = ?, hours = ?, location = ? WHERE id = ?")->execute([
        "Our OPD is open every day, with a doctor on duty from morning until late night and through the night. You don't need an appointment: come to the OPD counter and you'll be seen in order.",
        "Fever, cough, cold and infections\nWounds, minor injuries and dressings\nBlood pressure and blood sugar checks\nMedical certificates\nReferral to our specialists and laboratory",
        "Open 24 hours, every day", 'Ground floor', $opd]);

    $now = date('Y-m-d H:i:s');
    $doctors = [
        // name, specialty, mode, sessions [weekday(s), start, end]  (end before start = finishes next morning)
        ['Dr. V.P. Gamage', $opd, 'walkin', [[[0, 1, 2, 3, 4, 5, 6], '17:00', '21:00']]],
        ['Dr. K.K.W. Perera', $opd, 'walkin', [[[1, 2], '08:00', '17:00'], [[5], '14:00', '17:00']]],
        ['Dr. N.P. Wijesundara', $opd, 'walkin', [[[3, 6, 0], '08:00', '17:00'], [[1, 2, 3, 4, 5, 6], '21:00', '06:00']]],
        ['Dr. Chinthaka Vipulanga', $opd, 'walkin', [[[0], '21:00', '06:00']]],
        ['Dr. Krishangar', $scan, 'channel', []],
        ['Dr. Vigneshwaraja', $scan, 'channel', []],
        ['Dr. Pradeep', $vog, 'channel', []],
        ['Dr. Kaushalya', $dental, 'channel', []],
    ];
    $dst = $pdo->prepare('INSERT INTO doctors (name, specialty_id, qualifications, bio, fee, active, created_at, booking_mode) VALUES (?, ?, NULL, NULL, 0, 1, ?, ?)');
    $sst = $pdo->prepare('INSERT INTO schedules (doctor_id, weekday, start_time, end_time, max_patients, minutes_per_patient, room, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)');
    $exists = $pdo->prepare('SELECT 1 FROM doctors WHERE name = ?');
    foreach ($doctors as [$name, $spec, $mode, $sessions]) {
        $exists->execute([$name]);
        if ($exists->fetchColumn()) continue;
        $dst->execute([$name, $spec, $now, $mode]);
        $id = (int)$pdo->lastInsertId();
        foreach ($sessions as [$days, $start, $end]) {
            foreach ($days as $w) $sst->execute([$id, $w, $start, $end, 50, 10, $mode === 'walkin' ? 'OPD' : null]);
        }
    }

    /* ---- IHT Academy courses (samples: edit in admin) ---- */
    $st = $pdo->prepare('INSERT INTO courses (title, level, duration, intake, fee, requirements, description, sort_order) VALUES (?,?,?,?,?,?,?,?)');
    foreach ([
        ['Diploma in Nursing', 'Diploma', '2 years', 'Next intake: to be announced', 'Ask for fees', 'G.C.E. A/L (any stream) or O/L with 6 passes including Science, English and Maths',
            "Classroom learning with hands-on training in our wards, OPD and emergency unit, taught by our doctors and senior nurses."],
        ['Certificate in Caregiving', 'Certificate', '6 months', 'Next intake: to be announced', 'Ask for fees', 'G.C.E. O/L',
            "Learn to care for elders, children and patients at home and in hospital: hygiene, feeding, mobility, vital signs and first aid."],
        ['First Aid & Basic Life Support', 'Short course', '2 days', 'Monthly', 'Ask for fees', 'Open to everyone',
            "CPR, choking, bleeding, burns and fractures. Ideal for schools, offices and families."],
    ] as $i => $c) $st->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6] . "\n\n(Sample course: edit or delete it in Admin → IHT Academy courses.)", $i]);

    $st = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ([
        'map_embed_url'      => '',
        'academy_name'       => 'Institute of Health & Technology',
        'academy_short'      => 'IHT',
        'academy_tagline'    => 'Where health care professionals equip',
        'academy_intro'      => 'The Institute of Health & Technology is the training arm of Care Hospital, Kelaniya. Our students learn in classrooms and on the hospital floor, alongside working doctors, nurses and cosmetics staff.',
        'academy_highlights' => "Hands-on training inside a working hospital\nTaught by practising doctors and nurses\nSmall classes and personal guidance\nCertificates recognised by employers",
        'academy_phone'      => '',
        'academy_email'      => '',
        'notify_enquiries'   => '1',
    ] as $k => $v) $st->execute([$k, $v]);

    // Defaults that no longer match the real OPD (only changed if nobody edited them)
    $pdo->prepare("UPDATE settings SET svalue = ? WHERE skey = 'opening_hours' AND svalue = ?")
        ->execute(["OPD: open 24 hours, every day\nLaboratory: 24 hours", "OPD: open daily, 7.00 am – 10.00 pm\nLaboratory: 24 hours"]);
    $pdo->exec("UPDATE settings SET svalue = 'Doctors' WHERE skey = 'stat2_label' AND svalue = 'Specialist doctors'");

    $pdo->exec("UPDATE settings SET svalue = '4' WHERE skey = 'schema_version'");
}

/** Version 5: the hospital is called "F Care Hospital" (as on its logo) */
function db_migrate_v5(PDO $pdo): void
{
    $old = 'Family Care Hospital';
    $new = 'F Care Hospital';
    $pdo->prepare('UPDATE settings SET svalue = REPLACE(svalue, ?, ?)')->execute([$old, $new]);
    foreach (['pages' => ['title', 'summary', 'body'], 'posts' => ['title', 'summary', 'body'], 'courses' => ['description'], 'specialties' => ['description', 'intro']] as $table => $cols) {
        foreach ($cols as $col) $pdo->prepare("UPDATE $table SET $col = REPLACE($col, ?, ?)")->execute([$old, $new]);
    }
    // placeholders that carried the old name
    $pdo->exec("UPDATE settings SET svalue = 'info@fcarehospital.lk' WHERE skey = 'email' AND svalue = 'info@familycare.lk'");
    $pdo->exec("UPDATE settings SET svalue = 'FCare' WHERE skey = 'sms_sender_id' AND svalue = 'FamilyCare'");
    $pdo->exec("UPDATE settings SET svalue = '5' WHERE skey = 'schema_version'");
}

/** Does $table have the column $column? (SQLite and MySQL) */
function db_has_column(PDO $pdo, string $table, string $column): bool
{
    if (db_is_sqlite()) {
        foreach ($pdo->query('PRAGMA table_info(' . $pdo->quote($table) . ')') as $c) if (strcasecmp($c['name'], $column) === 0) return true;
        return false;
    }
    if (db_is_pgsql()) {
        $st = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?');
        $st->execute([strtolower($table), strtolower($column)]);
        return (bool)$st->fetchColumn();
    }
    $st = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $column]);
    return (bool)$st->fetchColumn();
}

/**
 * ALTER TABLE … ADD COLUMN, skipped when the column is already there. Migrations from v6 on use it, so a run that
 * was interrupted after an ALTER (or two requests upgrading at once) finishes on the next request instead of
 * failing on "duplicate column" forever.
 */
function db_add_column(PDO $pdo, string $table, string $column, string $type): void
{
    if (db_has_column($pdo, $table, $column)) return;
    try {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $type");
    } catch (PDOException $e) {
        if (!db_has_column($pdo, $table, $column)) throw $e; // another request added it in the meantime: fine
    }
}

/** Version 6: a main admin (full control) and staff accounts (day-to-day work); last sign-in times */
function db_migrate_v6(PDO $pdo): void
{
    db_add_column($pdo, 'admins', 'role', "VARCHAR(10) NOT NULL DEFAULT 'staff'");
    // everyone who already had an account keeps full access (also when an earlier, interrupted run added the column)
    if (!$pdo->query("SELECT 1 FROM admins WHERE role = 'main' LIMIT 1")->fetchColumn()) $pdo->exec("UPDATE admins SET role = 'main'");
    db_add_column($pdo, 'admins', 'last_login_at', 'VARCHAR(19)');
    db_add_column($pdo, 'doctors', 'last_login_at', 'VARCHAR(19)');
    $pdo->exec("UPDATE settings SET svalue = '6' WHERE skey = 'schema_version'");
}

/**
 * Version 7: every doctor gets a portal username ready (login stays off until the main admin creates a
 * password), and passwords set by the admin must be changed by the doctor at first sign-in.
 */
function db_migrate_v7(PDO $pdo): void
{
    db_add_column($pdo, 'doctors', 'must_change_password', 'INT NOT NULL DEFAULT 0');
    $st = $pdo->prepare('UPDATE doctors SET username = ? WHERE id = ?');
    foreach ($pdo->query("SELECT id, name FROM doctors WHERE username IS NULL OR username = '' ORDER BY id")->fetchAll() as $d) {
        $st->execute([suggest_doctor_username($d['name'], (int)$d['id']), $d['id']]);
    }
    $pdo->exec("UPDATE settings SET svalue = '7' WHERE skey = 'schema_version'");
}

/**
 * Version 8 (public site redesign): a table for Sinhala interface text, a Sinhala name for each specialty,
 * and screen-reader descriptions for the two home page photos. Purely additive.
 */
function db_migrate_v8(PDO $pdo): void
{
    $engine = db_engine();
    $pdo->exec("CREATE TABLE IF NOT EXISTS translations (
        tkey VARCHAR(100) PRIMARY KEY,
        si TEXT NULL,
        reviewed INT NOT NULL DEFAULT 0,
        updated_at VARCHAR(19)
    )$engine");
    db_add_column($pdo, 'specialties', 'name_si', 'VARCHAR(255)');
    // Sinhala names for the four named specialties, only where none is set (the main admin can change them in Departments)
    $fill = $pdo->prepare("UPDATE specialties SET name_si = ? WHERE name = ? AND (name_si IS NULL OR name_si = '')");
    foreach ([
        'OPD' => 'OPD',
        'Ultrasound Scan' => 'අල්ට්‍රා සවුන්ඩ් ස්කෑන්',
        'Obstetrician & Gynaecologist' => 'ප්‍රසව හා නාරිවේද',
        'Dental Surgeon' => 'දන්ත ශල්‍ය',
    ] as $en => $si) $fill->execute([$si, $en]);
    $has = $pdo->prepare('SELECT 1 FROM settings WHERE skey = ?');
    $add = $pdo->prepare("INSERT INTO settings (skey, svalue) VALUES (?, '')");
    foreach (['hero_image_alt', 'about_image_alt'] as $k) {
        $has->execute([$k]);
        if (!$has->fetchColumn()) $add->execute([$k]);
    }
    $pdo->exec("UPDATE settings SET svalue = '8' WHERE skey = 'schema_version'");
}

/** Version 9: the hospital is called "Care Hospital" (the SMS sender ID stays as stored) */
function db_migrate_v9(PDO $pdo): void
{
    // longest form first, so "F Care Hospital" never becomes "Care Hospital Hospital"
    $tables = ['pages' => ['title', 'summary', 'body'], 'posts' => ['title', 'summary', 'body'], 'courses' => ['description'], 'specialties' => ['description', 'intro']];
    foreach ([['F Care Hospital', 'Care Hospital'], ['F Care', 'Care Hospital']] as [$old, $new]) {
        $pdo->prepare('UPDATE settings SET svalue = REPLACE(svalue, ?, ?) WHERE skey <> ?')->execute([$old, $new, 'sms_sender_id']);
        foreach ($tables as $table => $cols) {
            foreach ($cols as $col) $pdo->prepare("UPDATE $table SET $col = REPLACE($col, ?, ?)")->execute([$old, $new]);
        }
        $pdo->prepare('UPDATE translations SET si = REPLACE(si, ?, ?)')->execute([$old, $new]);
    }
    $pdo->exec("UPDATE settings SET svalue = '9' WHERE skey = 'schema_version'");
}

/**
 * Version 10: photos and videos the hospital adds (Admin → Photos & videos; gallery.php and the home band).
 * file: the photo, or the uploaded video; poster: an uploaded video's poster photo; url and video_id: a video link.
 */
function db_migrate_v10(PDO $pdo): void
{
    $auto = db_auto();
    $engine = db_engine();
    $pdo->exec("CREATE TABLE IF NOT EXISTS media (
        id $auto,
        kind VARCHAR(12) NOT NULL CHECK (kind IN ('photo', 'video_file', 'video_link')),
        title VARCHAR(255) NOT NULL DEFAULT '',
        caption TEXT NULL,
        file VARCHAR(64) NULL,
        poster VARCHAR(64) NULL,
        url VARCHAR(255) NULL,
        video_id VARCHAR(64) NULL,
        on_home INT NOT NULL DEFAULT 0,
        published INT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19)
    )$engine");
    $pdo->exec("UPDATE settings SET svalue = '10' WHERE skey = 'schema_version'");
}

/** Version 11: the cartoon picture a doctor without a photo shows (male, female or coat; no gender is guessed) */
function db_migrate_v11(PDO $pdo): void
{
    db_add_column($pdo, 'doctors', 'avatar', "VARCHAR(8) NOT NULL DEFAULT 'coat'");
    $pdo->exec("UPDATE settings SET svalue = '11' WHERE skey = 'schema_version'");
}

/** Version 12: lab reports staff upload and patients download with the report number and phone (reports.php) */
function db_migrate_v12(PDO $pdo): void
{
    $auto = db_auto();
    $engine = db_engine();
    $pdo->exec("CREATE TABLE IF NOT EXISTS lab_reports (
        id $auto,
        ref VARCHAR(8) NOT NULL UNIQUE,
        patient_name VARCHAR(255) NOT NULL,
        phone VARCHAR(20) NOT NULL,
        test_name VARCHAR(255) NOT NULL,
        file VARCHAR(40) NOT NULL,
        created_at INT NOT NULL
    )$engine");
    $pdo->exec("UPDATE settings SET svalue = '12' WHERE skey = 'schema_version'");
}

/** Version 13: health-check packages get a report time (hours) and a need tag (health-checks.php) */
function db_migrate_v13(PDO $pdo): void
{
    db_add_column($pdo, 'packages', 'report_hours', 'INT');
    db_add_column($pdo, 'packages', 'tag', 'VARCHAR(20)');
    // Old v4 sample packages (sample prices) must not go public as real health checks; matches only their note marker
    $pdo->exec("UPDATE packages SET active = 0 WHERE note LIKE '%(Sample package and price%'");
    $pdo->exec("UPDATE settings SET svalue = '13' WHERE skey = 'schema_version'");
}

/** Version 14: optional doctor details shown on the profile (experience, SLMC number, services, education) */
function db_migrate_v14(PDO $pdo): void
{
    db_add_column($pdo, 'doctors', 'experience_years', 'INT');
    db_add_column($pdo, 'doctors', 'reg_no', 'VARCHAR(30)');
    db_add_column($pdo, 'doctors', 'services', 'TEXT');
    db_add_column($pdo, 'doctors', 'education', 'TEXT');
    $pdo->exec("UPDATE settings SET svalue = '14' WHERE skey = 'schema_version'");
}

/** Version 15: the hospital's social media pages, linked from the footer when filled in (Admin → Settings) */
function db_migrate_v15(PDO $pdo): void
{
    $have = $pdo->query('SELECT skey FROM settings')->fetchAll(PDO::FETCH_COLUMN);
    $st = $pdo->prepare("INSERT INTO settings (skey, svalue) VALUES (?, '')");
    foreach (array_diff(array_keys(SOCIAL_LINKS), $have) as $k) $st->execute([$k]);
    $pdo->exec("UPDATE settings SET svalue = '15' WHERE skey = 'schema_version'");
}

/**
 * Version 16: the front desk system. Patient accounts (WhatsApp code sign-in), invoices for channelling and for lab
 * tests (kept apart), payments, the lab test price list, more staff roles (development team, reception, lab), doctor
 * FAQs, doctors who request their own login, and the renamed Radiologist department. Purely additive.
 */
function db_migrate_v16(PDO $pdo): void
{
    $auto = db_auto();
    $engine = db_engine();

    $pdo->exec("CREATE TABLE IF NOT EXISTS patients (
        id $auto,
        patient_no VARCHAR(12) NOT NULL UNIQUE,
        name VARCHAR(255) NOT NULL,
        phone VARCHAR(20) NOT NULL UNIQUE,
        age INT NULL,
        gender VARCHAR(10) NULL,
        nic VARCHAR(20) NULL,
        loyalty INT NOT NULL DEFAULT 1,
        created_at VARCHAR(19) NOT NULL,
        last_login_at VARCHAR(19) NULL
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS otp_codes (
        id $auto,
        phone VARCHAR(20) NOT NULL,
        name VARCHAR(255) NULL,
        code_hash VARCHAR(255) NOT NULL,
        expires_at INT NOT NULL,
        attempts INT NOT NULL DEFAULT 0,
        created_at INT NOT NULL
    )$engine");
    try { $pdo->exec('CREATE INDEX idx_otp_phone ON otp_codes (phone)'); } catch (PDOException $e) {}

    $pdo->exec("CREATE TABLE IF NOT EXISTS lab_tests (
        id $auto,
        name VARCHAR(255) NOT NULL,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        active INT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0
    )$engine");

    // kind: channel (doctor appointment) or lab (lab tests). status: unpaid, part, paid, void
    $pdo->exec("CREATE TABLE IF NOT EXISTS invoices (
        id $auto,
        invoice_no VARCHAR(16) NOT NULL UNIQUE,
        kind VARCHAR(8) NOT NULL,
        patient_id INT NULL,
        appointment_id INT NULL,
        doctor_id INT NULL,
        subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
        discount_pct INT NOT NULL DEFAULT 0,
        discount DECIMAL(10,2) NOT NULL DEFAULT 0,
        total DECIMAL(10,2) NOT NULL DEFAULT 0,
        paid DECIMAL(10,2) NOT NULL DEFAULT 0,
        status VARCHAR(8) NOT NULL DEFAULT 'unpaid',
        note TEXT NULL,
        created_by INT NULL,
        created_at VARCHAR(19) NOT NULL,
        printed_at VARCHAR(19) NULL
    )$engine");
    foreach (['CREATE INDEX idx_inv_patient ON invoices (patient_id)', 'CREATE INDEX idx_inv_created ON invoices (created_at)', 'CREATE INDEX idx_inv_appt ON invoices (appointment_id)'] as $sql) {
        try { $pdo->exec($sql); } catch (PDOException $e) {}
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS invoice_items (
        id $auto,
        invoice_id INT NOT NULL,
        lab_test_id INT NULL,
        description VARCHAR(255) NOT NULL,
        qty INT NOT NULL DEFAULT 1,
        price DECIMAL(10,2) NOT NULL DEFAULT 0,
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
    )$engine");

    // method: cash or online (bank transfer, card at the counter, online payment)
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments (
        id $auto,
        invoice_id INT NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        method VARCHAR(8) NOT NULL DEFAULT 'cash',
        admin_id INT NULL,
        created_at VARCHAR(19) NOT NULL,
        FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
    )$engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS doctor_faqs (
        id $auto,
        doctor_id INT NOT NULL,
        question VARCHAR(255) NOT NULL,
        answer TEXT NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        FOREIGN KEY (doctor_id) REFERENCES doctors(id) ON DELETE CASCADE
    )$engine");

    db_add_column($pdo, 'appointments', 'patient_id', 'INT');
    db_add_column($pdo, 'lab_reports', 'patient_id', 'INT');
    db_add_column($pdo, 'lab_reports', 'invoice_id', 'INT');
    db_add_column($pdo, 'lab_reports', 'doctor_id', 'INT');
    db_add_column($pdo, 'doctors', 'title', 'VARCHAR(120)');           // post, e.g. "Consultant Radiologist"
    db_add_column($pdo, 'doctors', 'phone', 'VARCHAR(20)');            // only for a doctor's own account request
    db_add_column($pdo, 'doctors', 'pending', 'INT NOT NULL DEFAULT 0'); // 1: asked for an account, not yet approved

    // Ultrasound scans are done by our radiologists
    $pdo->prepare("UPDATE specialties SET name = 'Radiologist', name_si = ?, description = ? WHERE name = 'Ultrasound Scan'")
        ->execute(['විකිරණවේදී', 'Ultrasound scans and imaging by our radiologists.']);
    $pdo->exec("UPDATE services SET name = 'Radiologist (ultrasound scans)' WHERE name = 'Ultrasound scanning'");

    // Who we are: a dispensary from 1986, a hospital since 2011 (only while the About page still has its sample text)
    $pdo->prepare("UPDATE pages SET summary = ?, body = ? WHERE slug = 'about' AND body LIKE '%(Sample text%'")->execute([
        'Caring for Kelaniya since 1986: a family dispensary that grew into a full hospital in 2011.',
        "Care Hospital began in 1986 as a small family dispensary in Kelaniya. Patients trusted us, the town grew, and so did we. In 2011 the dispensary became a hospital, with specialist channelling, a 24-hour OPD and laboratory, scanning by our radiologists and a pharmacy under one roof.\n\nToday our consultants, nurses and laboratory staff work together so you can be seen, tested and treated in one visit. We keep waiting times short with numbered appointments you can book online, and we keep our charges clear.",
    ]);

    $have = $pdo->query('SELECT skey FROM settings')->fetchAll(PDO::FETCH_COLUMN);
    $st = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
    foreach ([
        'online_channel_price' => '5000', // online channelling: consultation and medicine, paid at reception
        'loyalty_pct'          => '10',
        'wa_token'             => '',     // Meta WhatsApp Cloud API
        'wa_phone_id'          => '',
        'wa_template'          => '',
        'wa_lang'              => 'en',
        'founded_year'         => '1986',
        'hospital_year'        => '2011',
    ] as $k => $v) if (!in_array($k, $have, true)) $st->execute([$k, $v]);
    $pdo->exec("UPDATE settings SET svalue = '0702991777' WHERE skey = 'whatsapp' AND (svalue IS NULL OR svalue = '')");

    $pdo->exec("UPDATE settings SET svalue = '16' WHERE skey = 'schema_version'");
}

/** Social media settings and the name the footer shows for each, in footer order */
const SOCIAL_LINKS = ['facebook_url' => 'Facebook', 'youtube_url' => 'YouTube', 'instagram_url' => 'Instagram', 'tiktok_url' => 'TikTok'];

/** The need tags a health check can carry; the public chips and the admin form use this fixed list */
const PACKAGE_TAGS = ['diabetes', 'heart', 'women', 'seniors', 'fullbody'];

/** Packages in display order, optionally narrowed to a tag and a search over name and tests */
function health_packages(string $tag = '', string $q = '', bool $activeOnly = true): array
{
    $rows = db()->query('SELECT * FROM packages' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort_order, id')->fetchAll();
    return array_values(array_filter($rows, fn($p) => ($tag === '' || $p['tag'] === $tag)
        && ($q === '' || mb_stripos($p['name'] . "\n" . $p['tests'], $q) !== false)));
}

/** A package's tests, one per line, blanks dropped */
function package_tests(array $p): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$p['tests'])), 'strlen'));
}

/** "Dr. K.K.W. Perera" → "dr.perera" (adds initials or a number if that's taken) */
function suggest_doctor_username(string $name, int $exceptId = 0): string
{
    $clean = preg_replace('/^(dr|prof|mr|mrs|ms)\.?\s+/i', '', trim($name));
    $parts = preg_split('/[\s.]+/', strtolower($clean), -1, PREG_SPLIT_NO_EMPTY);
    $parts = array_values(array_filter(array_map(fn($p) => preg_replace('/[^a-z0-9]/', '', $p), $parts), 'strlen'));
    $last = end($parts) ?: 'doctor';
    $initials = implode('', array_map(fn($p) => $p[0], array_slice($parts, 0, -1)));
    $taken = db()->prepare('SELECT 1 FROM doctors WHERE username = ? AND id <> ?');
    foreach (array_filter(["dr.$last", $initials ? "dr.$initials$last" : null]) as $u) {
        $u = substr($u, 0, 30);
        $taken->execute([$u, $exceptId]);
        if (!$taken->fetchColumn()) return $u;
    }
    for ($i = 2; ; $i++) {
        $u = substr("dr.$last", 0, 27) . $i;
        $taken->execute([$u, $exceptId]);
        if (!$taken->fetchColumn()) return $u;
    }
}

/**
 * Version 17: patient reviews for the home page slider (added by staff, shown only when there are some), and the
 * channel for patient sign-in codes: a normal SMS by default, WhatsApp only when chosen in Hospital settings
 */
function db_migrate_v17(PDO $pdo): void
{
    $auto = db_auto();
    $engine = db_engine();
    $pdo->exec("CREATE TABLE IF NOT EXISTS testimonials (
        id $auto,
        name VARCHAR(120) NOT NULL,
        detail VARCHAR(120) NULL,
        quote TEXT NOT NULL,
        lang VARCHAR(2) NOT NULL DEFAULT '',
        doctor_id INT NULL,
        active INT NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 0,
        created_at VARCHAR(19) NOT NULL
    )$engine");
    $have = $pdo->query('SELECT skey FROM settings')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('otp_channel', $have, true)) $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['otp_channel', 'sms']);
    $pdo->exec("UPDATE settings SET svalue = '17' WHERE skey = 'schema_version'");
}

/**
 * Version 18: the name a staff member prints as "Issued by" on A5 invoices and slips (admins.print_name, empty: their
 * account name), and the hospital's years of experience for the home page (empty: worked out from founded_year)
 */
function db_migrate_v18(PDO $pdo): void
{
    db_add_column($pdo, 'admins', 'print_name', 'VARCHAR(60)');
    $have = $pdo->query('SELECT skey FROM settings')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('experience_years_hospital', $have, true)) $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)')->execute(['experience_years_hospital', '']);
    $pdo->exec("UPDATE settings SET svalue = '18' WHERE skey = 'schema_version'");
}

/** Version 19: optional patient sign-in with Firebase phone authentication, off until set up in Hospital settings */
function db_migrate_v19(PDO $pdo): void
{
    $have = $pdo->query('SELECT skey FROM settings')->fetchAll(PDO::FETCH_COLUMN);
    $st = $pdo->prepare('INSERT INTO settings (skey, svalue) VALUES (?, ?)');
    foreach (['firebase_enabled' => '0', 'firebase_api_key' => '', 'firebase_project_id' => '', 'firebase_auth_domain' => ''] as $k => $v) {
        if (!in_array($k, $have, true)) $st->execute([$k, $v]);
    }
    $pdo->exec("UPDATE settings SET svalue = '19' WHERE skey = 'schema_version'");
}

/**
 * Version 20: sessions and uploaded files can live in the database (Vercel: no lasting disk; see includes/session_db.php
 * and the 'db' backend of includes/storage.php). Both tables stay empty on a server that keeps them on disk.
 */
function db_migrate_v20(PDO $pdo): void
{
    $engine = db_engine();
    $blob = db_is_pgsql() ? 'BYTEA' : (DB_DRIVER === 'mysql' ? 'LONGBLOB' : 'BLOB');
    $pdo->exec("CREATE TABLE IF NOT EXISTS sessions (
        id VARCHAR(128) PRIMARY KEY,
        data TEXT NOT NULL,
        updated_at INT NOT NULL
    )$engine");
    $pdo->exec("CREATE TABLE IF NOT EXISTS files (
        fkey VARCHAR(255) PRIMARY KEY,
        content $blob NOT NULL,
        content_type VARCHAR(100) NOT NULL,
        size INT NOT NULL,
        created_at INT NOT NULL
    )$engine");
    // old sessions are found and deleted by age
    try {
        $pdo->exec('CREATE INDEX ' . (DB_DRIVER === 'mysql' ? '' : 'IF NOT EXISTS ') . 'sessions_updated_at ON sessions (updated_at)');
    } catch (PDOException $e) {
        // MySQL has no IF NOT EXISTS for indexes: the index is already there from a run that stopped halfway
    }
    $pdo->exec("UPDATE settings SET svalue = '20' WHERE skey = 'schema_version'");
}

/**
 * v21: staff accounts are removed by date instead of deleted (admins.removed_at), so invoices, payments and other
 * records keep the name of the person who made them. A removed account can't sign in and is not listed.
 * Also translations.en: English texts changed in the admin's visual editor.
 */
function db_migrate_v21(PDO $pdo): void
{
    db_add_column($pdo, 'admins', 'removed_at', 'VARCHAR(19)');
    // English texts changed in the visual editor (Sinhala ones were already in translations.si)
    db_add_column($pdo, 'translations', 'en', db_is_pgsql() || DB_DRIVER === 'sqlite' ? 'TEXT' : 'TEXT NULL');
    $pdo->exec("UPDATE settings SET svalue = '21' WHERE skey = 'schema_version'");
}

/**
 * v22: one-day extra sessions (schedules.on_date). Reception adds one when a patient needs a doctor on a day the
 * doctor has no weekly session. A row with on_date runs on that date only; weekly lists (timetable, doctor pages,
 * online booking) leave it out.
 */
function db_migrate_v22(PDO $pdo): void
{
    db_add_column($pdo, 'schedules', 'on_date', 'VARCHAR(10)');
    $pdo->exec("UPDATE settings SET svalue = '22' WHERE skey = 'schema_version'");
}

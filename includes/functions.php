<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    require_once __DIR__ . '/session_db.php';
    if (session_db_enabled()) session_db_register(); // Vercel: sessions in the database, not on the disk
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('fcsess');
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const WEEKDAYS_SHORT = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const STATUSES = ['booked' => 'Booked', 'arrived' => 'Arrived', 'completed' => 'Completed', 'cancelled' => 'Cancelled', 'no_show' => 'No show'];

/* ---------- output helpers ---------- */

function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (db()->query('SELECT skey, svalue FROM settings') as $r) $cache[$r['skey']] = $r['svalue'];
    }
    $value = $cache[$key] ?? $default;
    // Visual editor: hospital details shown as text are marked so a click edits them (includes/editor.php)
    if (defined('FC_EDIT_SETTINGS') && isset(FC_EDIT_SETTINGS[$key]) && $value !== '' && fc_edit_mode()) return fc_edit_mark('s', $key, $value);
    return $value;
}

/** Old name for fmt_price() (includes/ui.php), kept for the admin screens: one price format on every page, "Rs. 4,500" */
function money($amount): string
{
    return fmt_price((float)$amount);
}

function fmt_time(string $hhmm): string
{
    return i18n_time(strtotime($hhmm));
}

function fmt_date(string $ymd, string $format = 'l, j F Y'): string
{
    return i18n_date($format, strtotime($ymd));
}

function initials(string $name): string
{
    $name = preg_replace('/^(Dr\.?|Prof\.?|Mr\.?|Mrs\.?|Ms\.?)\s+/i', '', trim($name));
    $name = preg_replace('/\([^)]*\)/u', ' ', $name); // "(preview only)" is a note, not part of the name
    // Words are runs of letters and their marks; U+200D (the Sinhala conjunct joiner) stays inside a word
    $parts = preg_split('/[^\p{L}\p{M}\x{200D}]+/u', $name, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach (array_slice($parts, -2) as $p) {
        if (preg_match('/\p{L}/u', $p, $m)) $out .= mb_strtoupper($m[0]);
    }
    return $out ?: 'DR';
}

/** Old name for shield() (includes/ui.php), kept for existing templates: 'shield--lg' → large, anything else → medium */
function doctor_avatar(array $doc, string $class = ''): string
{
    return shield($doc, $class === 'shield--lg' ? 'lg' : 'md');
}

/** URL relative to the site root, works when the site lives in a sub-folder */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $root = realpath(__DIR__ . '/..');
        $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
        $depth = 0;
        if ($script && str_starts_with($script, $root)) {
            $rel = trim(substr(dirname($script), strlen($root)), DIRECTORY_SEPARATOR);
            $depth = $rel === '' ? 0 : count(explode(DIRECTORY_SEPARATOR, $rel));
        }
        $base = str_repeat('../', $depth);
    }
    return $base . ltrim($path, '/');
}

function redirect(string $url): never
{
    // save the session first: the browser asks for the next page at once, maybe on another Vercel instance
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

/**
 * Messages saved with flash(), each marked by an icon as well as its colour: a tick, an alert sign or an info sign.
 * $focus: the first message takes focus on the public site (data-focus, assets/js/site.js), as the answer to what was just done.
 */
function render_flash(bool $focus = false): string
{
    $icons = ['success' => 'check', 'error' => 'alert', 'info' => 'info'];
    $html = '';
    foreach ($_SESSION['flash'] ?? [] as $i => [$type, $msg]) {
        // The message is a <span>, so the admin panel (block .alert, no .icon rule) keeps icon and text on one line
        $html .= '<div class="alert alert--' . e($type) . '" role="status"' . ($focus && $i === 0 ? ' tabindex="-1" data-focus' : '') . '>'
            . icon($icons[$type] ?? 'info') . ' <span>' . e($msg) . '</span></div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/* ---------- security ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** A request value as text: '' when it is missing or not a string (?q[]=x sends an array) */
function input_str(array $from, string $key): string
{
    return is_string($from[$key] ?? null) ? $from[$key] : '';
}

function verify_csrf(): void
{
    if (!hash_equals(csrf_token(), input_str($_POST, 'csrf'))) {
        http_response_code(400);
        exit(t('chrome.session_expired'));
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/* ---------- auth ---------- */

function current_admin(): ?array
{
    if (empty($_SESSION['admin_id'])) return null;
    static $admin = false;
    if ($admin === false) {
        $st = db()->prepare('SELECT id, username, name, role, password_hash FROM admins WHERE id = ? AND removed_at IS NULL');
        $st->execute([$_SESSION['admin_id']]);
        $row = $st->fetch() ?: null;
        // A removed account, or a password changed since this sign-in (by the person or the main admin), ends the session
        if (!$row || !hash_equals(admin_session_key((string)$row['password_hash']), (string)($_SESSION['admin_key'] ?? ''))) {
            unset($_SESSION['admin_id'], $_SESSION['admin_key']);
            return $admin = null;
        }
        unset($row['password_hash']);
        $admin = $row;
    }
    return $admin;
}

/** Ties a staff session to the password it signed in with: a new password signs out every other session */
function admin_session_key(string $passwordHash): string
{
    return substr(hash('sha256', 'fc-admin|' . $passwordHash), 0, 24);
}

/** Signs a staff member in on this browser (login, setup, after changing their own password) */
function admin_sign_in(int $id, string $passwordHash): void
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $id;
    $_SESSION['admin_key'] = admin_session_key($passwordHash);
    $_SESSION['admin_seen'] = time();
}

function require_admin(): array
{
    $a = current_admin();
    if (!$a) redirect('login.php');
    // idle timeout: 2 hours
    if (time() - ($_SESSION['admin_seen'] ?? 0) > 7200) {
        unset($_SESSION['admin_id']);
        flash('info', 'You were signed out after 2 hours of inactivity.');
        redirect('login.php');
    }
    $_SESSION['admin_seen'] = time();
    // Reception and lab accounts open only their own pages; anything else sends them to their first page
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (!admin_can($page, $a['role'])) {
        flash('error', 'Your account can\'t open that page.');
        redirect(ROLE_PAGES[$a['role']][0] ?? 'index.php');
    }
    return $a;
}

/**
 * Admin roles. dev: the development team, full access (and the only role that can manage other dev accounts);
 * main: everything for the hospital; reception: the front desk (patients, invoices, payments, day summary);
 * lab: nurses and laboratory staff (lab test prices, lab orders and reports only); staff: day-to-day work.
 */
const ADMIN_ROLES = ['dev' => 'Development team', 'main' => 'Main admin', 'reception' => 'Reception', 'lab' => 'Lab & nurses', 'staff' => 'Staff'];

/** Roles that may open only some pages: the first page is where they land after signing in */
const ROLE_PAGES = [
    'reception' => ['reception.php', 'walkin.php', 'patient.php', 'invoice.php', 'slip.php', 'day.php', 'appointments.php', 'print.php', 'lab_orders.php', 'account.php', 'manual.php', 'logout.php'],
    'lab' => ['lab_orders.php', 'lab_reports.php', 'lab_tests.php', 'account.php', 'manual.php', 'logout.php'],
];

/** May this role open this admin page (a file name like "settings.php")? Main-only pages are checked by require_main() */
function admin_can(string $page, string $role): bool
{
    return !isset(ROLE_PAGES[$role]) || in_array($page, ROLE_PAGES[$role], true);
}

function is_main_admin(): bool
{
    return in_array(current_admin()['role'] ?? '', ['main', 'dev'], true);
}

function is_dev_admin(): bool
{
    return (current_admin()['role'] ?? '') === 'dev';
}

/** Pages only the main admin may open: staff accounts, doctor logins, hospital settings, SMS */
function require_main(): array
{
    $a = require_admin();
    if (!in_array($a['role'], ['main', 'dev'], true)) {
        flash('error', 'Only the main admin can open that page.');
        redirect('index.php');
    }
    return $a;
}

/**
 * Create or change a doctor's portal login.
 * @return string|null error message, or null when saved
 */
function save_doctor_login(int $doctorId, string $username, string $password, bool $enabled): ?string
{
    $pdo = db();
    $doc = get_doctor($doctorId, false);
    if (!$doc) return 'Doctor not found.';
    $username = strtolower(trim($username));
    $taken = $pdo->prepare('SELECT 1 FROM doctors WHERE username = ? AND id <> ?');
    $taken->execute([$username, $doctorId]);
    if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username)) return 'Username: 3–30 letters, numbers, dots or dashes.';
    if ($taken->fetchColumn()) return 'Another doctor already uses that username.';
    if ($password !== '' && strlen($password) < 8) return 'Password must be at least 8 characters.';
    if ($enabled && $password === '' && empty($doc['password_hash'])) return 'Set a password to turn on this doctor\'s login.';
    $pdo->prepare('UPDATE doctors SET username = ?, login_enabled = ? WHERE id = ?')->execute([$username, $enabled ? 1 : 0, $doctorId]);
    // A password chosen by the admin is temporary: the doctor picks their own at first sign-in
    if ($password !== '') $pdo->prepare('UPDATE doctors SET password_hash = ?, must_change_password = 1 WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $doctorId]);
    return null;
}

/** Patient reviews shown in the current language (or both), newest order first within sort_order; $doctorId narrows to one doctor */
function testimonials(?int $doctorId = null): array
{
    $sql = "SELECT * FROM testimonials WHERE active = 1 AND (lang = '' OR lang = ?)" . ($doctorId ? ' AND doctor_id = ?' : '') . ' ORDER BY sort_order, id DESC LIMIT 12';
    $st = db()->prepare($sql);
    $st->execute($doctorId ? [current_lang(), $doctorId] : [current_lang()]);
    return $st->fetchAll();
}

/** A doctor's questions and answers, shown on their public page and edited in the doctor portal */
function doctor_faqs(int $doctorId): array
{
    $st = db()->prepare('SELECT * FROM doctor_faqs WHERE doctor_id = ? ORDER BY sort_order, id');
    $st->execute([$doctorId]);
    return $st->fetchAll();
}

/**
 * A doctor asks for a portal account (portal/register.php). It waits, hidden from the website and unable to sign in,
 * until the main admin or the development team approves it in Admin -> Doctor logins.
 * @return array [?int id, array errors]
 */
function register_doctor_request(array $in): array
{
    $errors = [];
    $name = trim(mb_substr((string)($in['name'] ?? ''), 0, 120));
    $title = trim(mb_substr((string)($in['title'] ?? ''), 0, 120));
    $phone = normalize_phone((string)($in['phone'] ?? ''));
    $username = strtolower(trim((string)($in['username'] ?? '')));
    $password = (string)($in['password'] ?? '');
    $spec = (int)($in['specialty_id'] ?? 0);
    if (mb_strlen($name) < 3) $errors['name'] = 'Enter your full name, for example Dr. A. B. Perera.';
    if (!valid_phone($phone)) $errors['phone'] = 'Enter a 10-digit mobile number, for example 0771234567.';
    if ($spec && !get_specialty($spec)) $spec = 0;
    if (!preg_match('/^[a-z0-9._-]{3,30}$/', $username)) $errors['username'] = 'Username: 3–30 letters, numbers, dots or dashes.';
    else {
        $taken = db()->prepare('SELECT 1 FROM doctors WHERE username = ?');
        $taken->execute([$username]);
        if ($taken->fetchColumn()) $errors['username'] = 'That username is taken. Try another.';
    }
    if (strlen($password) < 8) $errors['password'] = 'Password must be at least 8 characters.';
    elseif ($password !== (string)($in['password2'] ?? '')) $errors['password2'] = 'The two passwords are not the same.';
    if ($errors) return [null, $errors];
    db()->prepare("INSERT INTO doctors (name, title, phone, specialty_id, qualifications, bio, fee, active, created_at, booking_mode, username, password_hash, login_enabled, must_change_password, pending)
        VALUES (?,?,?,?,?, '', 0, 0, ?, 'channel', ?, ?, 0, 0, 1)")->execute([
        $name, $title !== '' ? $title : null, $phone, $spec ?: null, trim(mb_substr((string)($in['qualifications'] ?? ''), 0, 200)),
        date('Y-m-d H:i:s'), $username, password_hash($password, PASSWORD_DEFAULT),
    ]);
    return [(int)db()->lastInsertId(), []];
}

/** Easy-to-read temporary password, e.g. "Kp7m-Q2xw-9Rt" */
function temp_password(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < 12; $i++) {
        if ($i === 4 || $i === 8) $out .= '-';
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

/**
 * Give doctors a username (if missing), a new temporary password and switch their login on.
 * @return array slips: [['name', 'specialty', 'username', 'password'], ...] — shown once, never stored in plain text
 */
function issue_doctor_logins(array $doctorIds): array
{
    $slips = [];
    foreach ($doctorIds as $id) {
        $doc = get_doctor((int)$id, false);
        if (!$doc) continue;
        $username = $doc['username'] ?: suggest_doctor_username($doc['name'], (int)$doc['id']);
        $password = temp_password();
        if (save_doctor_login((int)$doc['id'], $username, $password, true) === null) {
            $slips[] = ['name' => $doc['name'], 'specialty' => $doc['specialty'], 'username' => $username, 'password' => $password];
        }
    }
    return $slips;
}

/** "3 hours ago", "2 days ago", "never" */
function time_ago(?string $when): string
{
    if (!$when) return 'Never';
    $d = time() - strtotime($when);
    if ($d < 3600) return max(1, intdiv($d, 60)) . ' min ago';
    if ($d < 86400) return intdiv($d, 3600) . ' hours ago';
    if ($d < 86400 * 30) return intdiv($d, 86400) . ' days ago';
    return fmt_date($when, 'j M Y');
}

function admin_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM admins WHERE removed_at IS NULL')->fetchColumn();
}

/* ---------- data ---------- */

function specialties(): array
{
    return db()->query('SELECT * FROM specialties ORDER BY sort_order, name')->fetchAll();
}

/** Lines of a free-text doctor field: split on newlines, trimmed, blanks dropped, at most 30 */
function doctor_lines(?string $text): array
{
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)$text)), fn($l) => $l !== ''));
    return array_slice($lines, 0, 30);
}

/** The four optional doctor detail fields from a POST (admin and portal share it); adds to $errors when experience is not 0-70 */
function doctor_detail_input(array $post, array &$errors): array
{
    $str = fn($k) => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
    $exp = $str('experience_years');
    if ($exp !== '' && !(ctype_digit($exp) && (int)$exp <= 70)) {
        $errors[] = 'Experience must be 0 to 70 years, or empty.';
        $exp = '';
    }
    return [
        'experience_years' => $exp === '' ? null : (int)$exp,
        'reg_no'           => mb_substr($str('reg_no'), 0, 30),
        'services'         => mb_substr($str('services'), 0, 3000),
        'education'        => mb_substr($str('education'), 0, 3000),
    ];
}

function get_doctor(int $id, bool $activeOnly = true): ?array
{
    $sql = 'SELECT d.*, s.name AS specialty FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id WHERE d.id = ?';
    if ($activeOnly) $sql .= ' AND d.active = 1';
    $st = db()->prepare($sql);
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function doctors(?int $specialtyId = null, string $q = '', bool $activeOnly = true): array
{
    $sql = 'SELECT d.*, s.name AS specialty FROM doctors d LEFT JOIN specialties s ON s.id = d.specialty_id WHERE 1=1';
    $args = [];
    if ($activeOnly) $sql .= ' AND d.active = 1';
    if ($specialtyId) { $sql .= ' AND d.specialty_id = ?'; $args[] = $specialtyId; }
    if ($q !== '') { $sql .= ' AND (d.name ' . db_like() . ' ? OR s.name ' . db_like() . ' ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    $sql .= ' ORDER BY s.sort_order, d.name';
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function doctor_schedules(int $doctorId, bool $activeOnly = true): array
{
    // weekly sessions only: one-day extra sessions (on_date) come up in sessions_on() for their date
    $sql = 'SELECT * FROM schedules WHERE doctor_id = ? AND on_date IS NULL' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY weekday, start_time';
    $st = db()->prepare($sql);
    $st->execute([$doctorId]);
    return $st->fetchAll();
}

function get_schedule(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM schedules WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function weekday_of(string $ymd): int
{
    return (int)date('w', strtotime($ymd));
}

function is_on_leave(int $doctorId, int $scheduleId, string $date): ?array
{
    $st = db()->prepare('SELECT * FROM leaves WHERE doctor_id = ? AND leave_date = ? AND (schedule_id IS NULL OR schedule_id = ?) LIMIT 1');
    $st->execute([$doctorId, $date, $scheduleId]);
    return $st->fetch() ?: null;
}

function booked_count(int $scheduleId, string $date): int
{
    $st = db()->prepare("SELECT COUNT(*) FROM appointments WHERE schedule_id = ? AND appt_date = ? AND status <> 'cancelled'");
    $st->execute([$scheduleId, $date]);
    return (int)$st->fetchColumn();
}

/**
 * "Seen up to No. N" on the board (spec §11.1): the highest number the desk marked completed for this session.
 * A no-show below it has passed too, so nothing else counts. Null when the desk has marked nobody completed.
 */
function session_seen_up_to(int $scheduleId, string $date): ?int
{
    $st = db()->prepare("SELECT MAX(number) FROM appointments WHERE schedule_id = ? AND appt_date = ? AND status = 'completed'");
    $st->execute([$scheduleId, $date]);
    $n = $st->fetchColumn();
    return $n === null || $n === false ? null : (int)$n;
}

/**
 * State of one session on one date.
 * Returns ['state' => open|full|closed|leave|walkin|invalid, 'booked' => n, 'next' => n|null, 'leave' => reason]
 */
function session_state(array $sch, string $date): array
{
    $out = ['state' => 'open', 'booked' => 0, 'next' => null, 'leave' => null];
    if (!$sch['active'] || weekday_of($date) !== (int)$sch['weekday']) return ['state' => 'invalid'] + $out;
    $extra = !empty($sch['on_date']);
    if ($extra && $sch['on_date'] !== $date) return ['state' => 'invalid'] + $out;

    $leave = is_on_leave((int)$sch['doctor_id'], (int)$sch['id'], $date);
    if ($leave) return ['state' => 'leave', 'leave' => $leave['reason'] ?: 'Doctor not available'] + $out;
    // an extra session is made by reception to book a patient, so it takes bookings whatever the doctor's mode
    if (!$extra && doctor_mode((int)$sch['doctor_id']) === 'walkin') return ['state' => 'walkin'] + $out;

    $out['booked'] = booked_count((int)$sch['id'], $date);
    $cutoff = strtotime("$date {$sch['start_time']}") - 60 * (int)setting('close_before_min', '30');
    $lastDay = strtotime('today +' . (int)setting('booking_days_ahead', '30') . ' days');

    if (time() > $cutoff || strtotime($date) > $lastDay) {
        $out['state'] = 'closed';
    } elseif ($out['booked'] >= (int)$sch['max_patients']) {
        $out['state'] = 'full';
    } else {
        $out['next'] = next_number((int)$sch['id'], $date);
    }
    return $out;
}

/** 'walkin' doctors (OPD) don't take bookings; 'channel' doctors do */
function doctor_mode(int $doctorId): string
{
    static $cache = [];
    if (!isset($cache[$doctorId])) {
        $st = db()->prepare('SELECT booking_mode FROM doctors WHERE id = ?');
        $st->execute([$doctorId]);
        $cache[$doctorId] = (string)($st->fetchColumn() ?: 'channel');
    }
    return $cache[$doctorId];
}

/** A session whose end time is earlier than its start finishes the next morning (night duty) */
function is_overnight(array $sch): bool
{
    return $sch['end_time'] < $sch['start_time'];
}

function session_start_ts(array $sch, string $date): int
{
    return strtotime("$date {$sch['start_time']}");
}

function session_end_ts(array $sch, string $date): int
{
    return strtotime("$date {$sch['end_time']}") + (is_overnight($sch) ? 86400 : 0);
}

/** "9.00 pm – 6.00 am (next morning)" */
function session_range(array $sch): string
{
    return fmt_time($sch['start_time']) . ' – ' . fmt_time($sch['end_time']) . (is_overnight($sch) ? ' ' . t('doctor.next_morning') : '');
}

/** Doctors on duty right now, including night shifts that started yesterday */
function on_duty_now(?string $mode = 'walkin', ?int $now = null): array
{
    $now = $now ?? time();
    $out = [];
    foreach ([date('Y-m-d', $now - 86400), date('Y-m-d', $now)] as $date) {
        foreach (sessions_on($date) as $r) {
            $s = $r['schedule'];
            if ($mode && $s['booking_mode'] !== $mode) continue;
            if ($r['state'] === 'leave') continue;
            if (session_start_ts($s, $date) <= $now && $now < session_end_ts($s, $date)) $out[] = $r;
        }
    }
    return $out;
}

/** Next duty shift for walk-in doctors, for "next doctor from…" */
function next_duty(?string $mode = 'walkin', ?int $now = null): ?array
{
    $now ??= time();
    for ($i = 0; $i <= 7; $i++) {
        $date = date('Y-m-d', strtotime("+$i days", strtotime(date('Y-m-d', $now))));
        foreach (sessions_on($date) as $r) {
            $s = $r['schedule'];
            if ($mode && $s['booking_mode'] !== $mode) continue;
            if ($r['state'] !== 'leave' && session_start_ts($s, $date) > $now) return $r;
        }
    }
    return null;
}

/** Specialties that have at least one active doctor (what patients should see) */
function specialties_in_use(): array
{
    return db()->query('SELECT s.*, COUNT(d.id) AS doctor_count FROM specialties s JOIN doctors d ON d.specialty_id = s.id AND d.active = 1
        GROUP BY s.id ORDER BY s.sort_order, s.name')->fetchAll();
}

function get_specialty(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM specialties WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Lines of text → array of non-empty trimmed lines */
function lines(?string $text): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string)$text)), 'strlen'));
}

function next_number(int $scheduleId, string $date): int
{
    $st = db()->prepare('SELECT COALESCE(MAX(number), 0) + 1 FROM appointments WHERE schedule_id = ? AND appt_date = ?');
    $st->execute([$scheduleId, $date]);
    return (int)$st->fetchColumn();
}

function estimated_time(array $sch, int $number): string
{
    $t = strtotime('2000-01-01 ' . $sch['start_time']) + ($number - 1) * 60 * (int)$sch['minutes_per_patient'];
    return date('H:i', $t);
}

/** Every bookable session for a doctor in the booking window, grouped by date */
function upcoming_sessions(int $doctorId): array
{
    $schedules = doctor_schedules($doctorId);
    $days = (int)setting('booking_days_ahead', '30');
    $out = [];
    for ($i = 0; $i <= $days; $i++) {
        $date = date('Y-m-d', strtotime("today +$i days"));
        $w = weekday_of($date);
        foreach ($schedules as $s) {
            if ((int)$s['weekday'] !== $w) continue;
            $state = session_state($s, $date);
            if ($state['state'] === 'closed' && $i === 0) continue; // already started today
            $out[$date][] = ['schedule' => $s, 'date' => $date] + $state;
        }
    }
    return $out;
}

/**
 * All sessions running on a given date (for the "today" board and admin dashboard).
 * $withExtra: also the one-day extra sessions reception made for that date (admin pages only; the public site shows
 * the weekly timetable).
 */
function sessions_on(string $date, bool $withExtra = false): array
{
    $st = db()->prepare('SELECT sc.*, d.name AS doctor_name, d.photo, d.avatar, d.booking_mode, sp.name AS specialty
        FROM schedules sc JOIN doctors d ON d.id = sc.doctor_id LEFT JOIN specialties sp ON sp.id = d.specialty_id
        WHERE sc.active = 1 AND d.active = 1 AND sc.weekday = ? AND ' . ($withExtra ? '(sc.on_date IS NULL OR sc.on_date = ?)' : 'sc.on_date IS NULL') . ' ORDER BY sc.start_time, d.name');
    $st->execute($withExtra ? [weekday_of($date), $date] : [weekday_of($date)]);
    $rows = [];
    foreach ($st->fetchAll() as $s) {
        $rows[] = ['schedule' => $s, 'date' => $date] + session_state($s, $date);
    }
    return $rows;
}

function generate_ref(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    do {
        $ref = 'FC';
        for ($i = 0; $i < 6; $i++) $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        $st = db()->prepare('SELECT 1 FROM appointments WHERE ref = ?');
        $st->execute([$ref]);
    } while ($st->fetchColumn());
    return $ref;
}

function normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (str_starts_with($digits, '94') && strlen($digits) === 11) $digits = '0' . substr($digits, 2);
    if (strlen($digits) === 9 && $digits[0] === '7') $digits = '0' . $digits; // typed after a "+94" prefix: 77 123 4567
    return $digits;
}

function valid_phone(string $phone): bool
{
    return (bool)preg_match('/^0\d{9}$/', $phone);
}

function valid_nic(string $nic): bool
{
    return $nic === '' || (bool)preg_match('/^(\d{9}[VvXx]|\d{12})$/', $nic);
}

/**
 * Book an appointment. Locks the session so two people can never get the same number.
 * $replace (Change date from My booking): the reference of a booking this one takes the place of. Under the same lock it
 * must still be booked, in the future and on the same mobile number; it is cancelled in the same transaction, so the
 * patient never ends up with two bookings or none.
 * @return array ['ok' => bool, 'error' => string, 'appointment' => array]
 */
function book_appointment(int $scheduleId, string $date, array $patient, string $source = 'online', ?string $replace = null): array
{
    $pdo = db();
    $sch = get_schedule($scheduleId);
    if (!$sch || !get_doctor((int)$sch['doctor_id'])) return ['ok' => false, 'error' => t('book.err_gone')];
    if (!valid_ymd($date)) return ['ok' => false, 'error' => t('book.err_date')];

    try {
        if (db_is_sqlite()) $pdo->exec('BEGIN IMMEDIATE'); else $pdo->beginTransaction();
        if (!db_is_sqlite()) {
            // serialise bookings for this session
            $pdo->prepare('SELECT id FROM schedules WHERE id = ? FOR UPDATE')->execute([$scheduleId]);
        }

        $old = $replace !== null ? get_appointment_by_ref($replace) : null;
        if ($replace !== null && (!$old || !hash_equals($old['phone'], (string)$patient['phone']) || $old['status'] !== 'booked'
                || strtotime($old['appt_date'] . ' ' . $old['start_time']) <= time())) {
            $pdo->exec('ROLLBACK');
            return ['ok' => false, 'error' => t('book.err_replace', ['ref' => strtoupper(trim($replace))])];
        }

        $state = session_state($sch, $date);
        if ($source === 'admin' && $state['state'] === 'closed' && strtotime($date) >= strtotime('today')) {
            // front desk may add walk-ins on the day, even after online booking closes
            $state['state'] = $state['booked'] >= (int)$sch['max_patients'] ? 'full' : 'open';
        }
        if ($state['state'] !== 'open') {
            $pdo->exec(db_is_sqlite() ? 'ROLLBACK' : 'ROLLBACK');
            return ['ok' => false, 'error' => booking_state_error($state['state'])];
        }

        if ($source === 'online' && !empty($sch['on_date'])) {
            $pdo->exec('ROLLBACK');
            return ['ok' => false, 'error' => booking_state_error('invalid')];
        }
        if ($source === 'online' && doctor_mode((int)$sch['doctor_id']) === 'appointment') {
            $pdo->exec('ROLLBACK');
            return ['ok' => false, 'error' => t_phone('book.err_appointment', setting('phone'))];
        }
        if ($source === 'online') {
            $st = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE schedule_id = ? AND appt_date = ? AND phone = ? AND status <> 'cancelled'");
            $st->execute([$scheduleId, $date, $patient['phone']]);
            if ((int)$st->fetchColumn() >= 3) {
                $pdo->exec('ROLLBACK');
                return ['ok' => false, 'error' => t_phone('book.err_phone_limit', setting('phone'))];
            }
            $st = $pdo->prepare("SELECT COUNT(*) FROM appointments WHERE ip = ? AND created_at > ?");
            $st->execute([client_ip(), date('Y-m-d H:i:s', time() - 3600)]);
            if ((int)$st->fetchColumn() >= 10) {
                $pdo->exec('ROLLBACK');
                return ['ok' => false, 'error' => t_phone('book.err_device_limit', setting('phone'))];
            }
        }

        $number = next_number($scheduleId, $date);
        $ref = generate_ref();
        $st = $pdo->prepare('INSERT INTO appointments (ref, doctor_id, schedule_id, appt_date, number, patient_name, phone, nic, age, gender, notes, status, source, ip, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([
            $ref, $sch['doctor_id'], $scheduleId, $date, $number,
            $patient['name'], $patient['phone'], $patient['nic'] ?: null,
            $patient['age'] !== '' ? (int)$patient['age'] : null, $patient['gender'] ?: null,
            $patient['notes'] ?: null, 'booked', $source, client_ip(), date('Y-m-d H:i:s'),
        ]);
        // the patient (registered on their first visit) and the channelling invoice, in the same transaction
        attach_appointment_to_frontdesk((int)$pdo->lastInsertId(), $patient, $source === 'admin' ? (int)(current_admin()['id'] ?? 0) ?: null : null);
        if ($old && !cancel_appointment($old, 'patient', "changed to $ref")) {
            throw new RuntimeException("Booking {$old['ref']} changed before it could be cancelled"); // the catch rolls the new one back
        }
        $pdo->exec('COMMIT');
        $appt = get_appointment_by_ref($ref);
        after_response(fn() => notify_booking($appt));
        return ['ok' => true, 'appointment' => $appt];
    } catch (Throwable $ex) {
        try { $pdo->exec('ROLLBACK'); } catch (Throwable $ignored) {}
        error_log('Booking failed: ' . $ex->getMessage());
        return ['ok' => false, 'error' => t_phone('book.err_save', setting('phone'))];
    }
}

/**
 * Why a session that was open a moment ago can't be booked now (book_appointment() and the confirm step of book.php),
 * in the visitor's language: "This session just filled up. Pick another session." and the like.
 */
function booking_state_error(string $state): string
{
    return t(match ($state) {
        'full' => 'book.err_full',
        'closed' => 'book.err_closed',
        'leave' => 'book.err_leave',
        'invalid' => 'book.err_invalid',
        'walkin' => 'book.err_walkin',
        default => 'book.err_other',
    });
}

/** A real calendar date written as Y-m-d (so 2026-02-30 is refused rather than read as 2 March) */
function valid_ymd(string $date): bool
{
    return (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function get_appointment_by_ref(string $ref): ?array
{
    $st = db()->prepare('SELECT a.*, d.name AS doctor_name, d.fee, sp.name AS specialty, sc.start_time, sc.end_time, sc.minutes_per_patient, sc.room
        FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN schedules sc ON sc.id = a.schedule_id
        LEFT JOIN specialties sp ON sp.id = d.specialty_id WHERE a.ref = ?');
    $st->execute([strtoupper(trim($ref))]);
    return $st->fetch() ?: null;
}

function validate_patient(array $in): array
{
    $p = [
        'name'   => trim(mb_substr((string)($in['patient_name'] ?? ''), 0, 120)),
        'phone'  => normalize_phone((string)($in['phone'] ?? '')),
        'nic'    => strtoupper(trim((string)($in['nic'] ?? ''))),
        'age'    => trim((string)($in['age'] ?? '')),
        'gender' => in_array($in['gender'] ?? '', ['male', 'female', 'other'], true) ? $in['gender'] : '',
        'notes'  => trim(mb_substr((string)($in['notes'] ?? ''), 0, 500)),
    ];
    $errors = [];
    if (mb_strlen($p['name']) < 2) $errors['patient_name'] = t('book.err_name');
    if (!valid_phone($p['phone'])) $errors['phone'] = t('book.err_phone');
    if (!valid_nic($p['nic'])) $errors['nic'] = t('book.err_nic');
    if ($p['age'] !== '' && (!ctype_digit($p['age']) || (int)$p['age'] > 120)) $errors['age'] = t('book.err_age');
    return [$p, $errors];
}

/** Run work (like sending SMS) after the page has been sent to the browser */
function after_response(callable $fn): void
{
    register_shutdown_function(function () use ($fn) {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try { $fn(); } catch (Throwable $e) { error_log('Background task failed: ' . $e->getMessage()); }
    });
}

/**
 * Cancel an appointment and tell the patient and the hospital ($note goes in the hospital's message after who cancelled).
 * Only while it still has the status the caller read ($a['status']), so a check-in saved meanwhile is not overwritten:
 * returns false, and tells no one, when no row changed.
 */
function cancel_appointment(array $a, string $by, string $note = ''): bool
{
    $st = db()->prepare("UPDATE appointments SET status = 'cancelled' WHERE id = ? AND status = ?");
    $st->execute([$a['id'], $a['status']]);
    if ($st->rowCount() !== 1) return false;
    after_response(fn() => notify_cancellation($a, $note !== '' ? "$by ($note)" : $by));
    return true;
}

require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/whatsapp.php';
require_once __DIR__ . '/firebase.php';
require_once __DIR__ . '/frontdesk.php';

/* ---------- doctor login ---------- */

function current_doctor(): ?array
{
    if (empty($_SESSION['doctor_id'])) return null;
    $doc = get_doctor((int)$_SESSION['doctor_id'], false);
    return $doc && $doc['login_enabled'] ? $doc : null;
}

function require_doctor(): array
{
    $d = current_doctor();
    if (!$d || time() - ($_SESSION['doctor_seen'] ?? 0) > 7200) {
        unset($_SESSION['doctor_id']);
        if ($d) flash('info', 'You were signed out after 2 hours of inactivity.');
        redirect('login.php');
    }
    $_SESSION['doctor_seen'] = time();
    if (!empty($d['must_change_password']) && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'password.php') {
        flash('info', 'Welcome! Please choose your own password before you continue.');
        redirect('password.php');
    }
    return $d;
}

/** 5 failed sign-ins per IP per 15 minutes, shared by staff and doctor logins */
function login_blocked(string $key = '', int $limit = 5): bool
{
    db()->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([time() - 900]);
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ?');
    $st->execute([$key !== '' ? $key : client_ip()]);
    return (int)$st->fetchColumn() >= $limit;
}

/** $key: another counter in the same table (reports.php uses 'r:' + IP and 'ref:' + report number); max 45 characters */
function login_failed(string $key = '', bool $slow = true): void
{
    db()->prepare('INSERT INTO login_attempts (ip, attempted_at) VALUES (?, ?)')->execute([$key !== '' ? $key : client_ip(), time()]);
    if ($slow) usleep(400000);
}

function login_succeeded(): void
{
    db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([client_ip()]);
    session_regenerate_id(true);
}

/** Full address of the doctor portal, for telling doctors where to sign in */
function portal_url(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = $_SERVER['HTTP_HOST'] ?? 'your-website';
    $root = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/x.php'))), '/');
    return ($https ? 'https://' : 'http://') . $host . $root . '/portal/';
}

/* ---------- website content ---------- */

const SITE_UPLOAD_DIR = __DIR__ . '/../uploads/site';
const SITE_UPLOAD_URL = 'uploads/site';

/** Site photos (home, pages, courses, news, departments): see includes/images.php */
function save_site_image(array $f, ?string $replace = null): array { return save_photo($f, 'site', $replace, 1600); }

function delete_site_image(?string $name): void { delete_photo($name, 'site'); }

function site_image_url(?string $name, bool $card = false): ?string { return photo_url($name, 'site', $card); }

function pages(bool $menuOnly = false): array
{
    return db()->query('SELECT * FROM pages WHERE published = 1' . ($menuOnly ? ' AND in_top_menu = 1' : '') . ' ORDER BY sort_order, title')->fetchAll();
}

function get_page(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM pages WHERE slug = ? AND published = 1');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function services(): array
{
    return db()->query('SELECT * FROM services ORDER BY sort_order, name')->fetchAll();
}

function posts(int $limit = 0): array
{
    $sql = "SELECT * FROM posts WHERE published = 1 AND published_on <= '" . date('Y-m-d') . "' ORDER BY published_on DESC, id DESC";
    if ($limit) $sql .= ' LIMIT ' . (int)$limit;
    return db()->query($sql)->fetchAll();
}

/** YouTube video id from a normal, short or embed link */
function youtube_id(?string $url): ?string
{
    return $url && preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m) ? $m[1] : null;
}

/** Text with blank-line paragraphs → safe HTML paragraphs */
function paragraphs(?string $text): string
{
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim((string)$text)) as $p) if ($p !== '') $out .= '<p>' . nl2br(e(trim($p))) . "</p>\n";
    return $out;
}

function tel(string $phone): string
{
    return 'tel:' . preg_replace('/[^\d+]/', '', $phone);
}

/** An address typed in the admin (the map link) as a link target: only http(s), anything else gives '' (no link) */
function web_url(string $url): string
{
    $url = trim($url);
    return preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $url) ? $url : '';
}
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/images.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/forms.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/editor.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/dial.php';

/** Breadcrumb trail: [['Home', 'index.php'], ['Doctors', 'doctors.php'], ['This page']] */
function breadcrumbs(array $items): string
{
    $html = '<nav class="crumbs" aria-label="You are here"><ol>';
    foreach ($items as $i => $it) {
        $last = $i === count($items) - 1;
        $html .= '<li>' . (!$last && isset($it[1]) ? '<a href="' . e(base_url($it[1])) . '">' . e($it[0]) . '</a>' : '<span aria-current="page">' . e($it[0]) . '</span>') . '</li>';
    }
    return $html . '</ol></nav>';
}

/**
 * The page clock: time(), except that tests may fix it with the FC_NOW environment variable (a Unix time).
 * It is honoured only on a scratch database (db_is_scratch(): FC_DB_PATH inside the system temp directory, where
 * tests/run.php puts one), so a production request can never move the clock.
 */
function page_now(): int
{
    $fixed = getenv('FC_NOW');
    return ($fixed !== false && ctype_digit($fixed) && db_is_scratch()) ? (int)$fixed : time();
}

/** Weekly duty roster for walk-in doctors: [weekday => [[schedule + doctor_name], ...]] ordered Mon..Sun */
function duty_roster(?int $specialtyId = null): array
{
    $sql = "SELECT sc.*, d.name AS doctor_name FROM schedules sc JOIN doctors d ON d.id = sc.doctor_id
        WHERE sc.active = 1 AND sc.on_date IS NULL AND d.active = 1 AND d.booking_mode = 'walkin'" . ($specialtyId ? ' AND d.specialty_id = ' . (int)$specialtyId : '') . '
        ORDER BY sc.start_time, d.name';
    $out = [];
    foreach ([1, 2, 3, 4, 5, 6, 0] as $w) $out[$w] = [];
    foreach (db()->query($sql) as $s) $out[(int)$s['weekday']][] = $s;
    return $out;
}

/** Specialty id for the walk-in OPD (the specialty most walk-in doctors belong to) */
function opd_specialty_id(): ?int
{
    $id = db()->query("SELECT specialty_id FROM doctors WHERE booking_mode = 'walkin' AND active = 1 AND specialty_id IS NOT NULL
        GROUP BY specialty_id ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
    return $id ? (int)$id : null;
}

/**
 * First open session for a channelling doctor, or null. Walks the booking window day by day and stops at the
 * first open session (upcoming_sessions() computes every session of every day first). Same rules as
 * upcoming_sessions(): a session that has already started today is skipped.
 */
function next_open_session(int $doctorId): ?array
{
    $schedules = doctor_schedules($doctorId);
    if (!$schedules) return null;
    $days = (int)setting('booking_days_ahead', '30');
    for ($i = 0; $i <= $days; $i++) {
        $date = date('Y-m-d', strtotime("today +$i days"));
        $w = weekday_of($date);
        foreach ($schedules as $s) {
            if ((int)$s['weekday'] !== $w) continue;
            $state = session_state($s, $date);
            if ($state['state'] === 'closed' && $i === 0) continue; // already started today
            if ($state['state'] === 'open') return ['schedule' => $s, 'date' => $date] + $state;
        }
    }
    return null;
}

/**
 * Ids of the doctors who are around at $now: an OPD shift or a clinic that started today (or last night, for a
 * night shift) and has not ended, and is not on leave. Keys are doctor ids.
 * @return array<int, true>
 */
function doctors_available_today(?int $now = null): array
{
    $now ??= time();
    $out = [];
    foreach ([date('Y-m-d', $now - 86400), date('Y-m-d', $now)] as $date) {
        foreach (sessions_on($date) as $r) {
            if ($r['state'] === 'leave') continue;
            if (session_end_ts($r['schedule'], $date) > $now) $out[(int)$r['schedule']['doctor_id']] = true;
        }
    }
    return $out;
}

/**
 * Today's state on a doctor row (doctors.php, home specialists): today's first clinic session that has not ended at $now.
 * Before it starts: 'full' when every number is booked, else 'starts' at 'time' (H:i). While it runs: 'seen' with 'n'
 * only when the desk has marked someone completed (session_seen_up_to()), else 'full' or 'in_session'. Null when there
 * is no such session (none today, all ended, on leave, or an OPD walk-in doctor); never 'finished'.
 * @return array{state: string, n: ?int, time: string}|null
 */
function doctor_today_state(int $doctorId, int $now): ?array
{
    if (doctor_mode($doctorId) === 'walkin') return null;
    $date = date('Y-m-d', $now);
    foreach (doctor_schedules($doctorId) as $s) {
        if ((int)$s['weekday'] !== weekday_of($date) || session_end_ts($s, $date) <= $now) continue;
        if (is_on_leave($doctorId, (int)$s['id'], $date)) continue;
        $time = substr($s['start_time'], 0, 5);
        $full = booked_count((int)$s['id'], $date) >= (int)$s['max_patients'];
        $started = strtotime("$date {$s['start_time']}") <= $now;
        $seen = $started ? session_seen_up_to((int)$s['id'], $date) : null;
        if ($seen !== null) return ['state' => 'seen', 'n' => $seen, 'time' => $time];
        return ['state' => $full ? 'full' : ($started ? 'in_session' : 'starts'), 'n' => null, 'time' => $time];
    }
    return null;
}

/**
 * Day offsets (0 = today on the hospital clock $now, up to 6) on which each doctor has an open session, as doctor id => [offsets].
 * Today uses doctors_available_today() (a session still running counts); later days count a bookable clinic or an OPD duty
 * (open or walkin; not full, closed or on leave). The directory cards carry this as data-days and the page's JavaScript
 * filters on it, so PHP and JavaScript read one list.
 * @return array<int, int[]>
 */
function doctors_open_days(?int $now = null): array
{
    $now ??= time();
    $out = [];
    foreach (array_keys(doctors_available_today($now)) as $id) $out[$id][] = 0;
    $midnight = strtotime(date('Y-m-d', $now));
    for ($i = 1; $i <= 6; $i++) {
        foreach (sessions_on(date('Y-m-d', strtotime("+$i days", $midnight))) as $r) {
            if (in_array($r['state'], ['open', 'walkin'], true)) $out[(int)$r['schedule']['doctor_id']][$i] = $i;
        }
    }
    return array_map(fn($d) => array_values(array_unique($d)), $out);
}

/**
 * The doctors directory filter (doctors.php; the page's JavaScript applies the same rules to the cards).
 * $q matches the doctor's name or the specialty name in the current language (spec_name()), ignoring case;
 * $specialtyId keeps one specialty; $when is '' (any day), 'today', 'tomorrow' (the next hospital-calendar day) or 'week'
 * (an open session today or in the next 6 days); $minExp keeps doctors with experience_years >= $minExp (none set counts as 0).
 */
function filter_doctors(array $doctors, string $q, ?int $specialtyId, string $when, ?int $minExp, ?int $now = null): array
{
    $q = mb_strtolower(trim($q));
    $specs = array_column(specialties(), null, 'id');
    $days = $when !== '' ? doctors_open_days($now) : [];
    $want = ['today' => [0], 'tomorrow' => [1], 'week' => [0, 1, 2, 3, 4, 5, 6]][$when] ?? [];
    return array_values(array_filter($doctors, function (array $d) use ($q, $specialtyId, $when, $want, $minExp, $specs, $days): bool {
        if ($specialtyId && (int)$d['specialty_id'] !== $specialtyId) return false;
        if ($when !== '' && !array_intersect($want, $days[(int)$d['id']] ?? [])) return false;
        if ($minExp && (int)($d['experience_years'] ?? 0) < $minExp) return false;
        if ($q === '') return true;
        $spec = isset($specs[$d['specialty_id']]) ? spec_name($specs[$d['specialty_id']]) : '';
        return str_contains(mb_strtolower((string)$d['name']), $q) || str_contains(mb_strtolower($spec), $q);
    }));
}

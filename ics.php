<?php
/**
 * "Add to calendar": the booking as an iCalendar file (RFC 5545), for refs booked in this browser
 * ($_SESSION['my_refs']); anyone else is sent to My booking (check.php).
 *
 * Ruling R19: CRLF line endings; lines folded at 75 octets without splitting a UTF-8 character (Sinhala is 3 octets
 * a letter); one VTIMEZONE for Asia/Colombo (+05:30 all year, no daylight saving) because DTSTART names it; UID
 * (ref@host) and DTSTAMP (UTC); TEXT values escape backslash, semicolon, comma and newline. The event starts at the
 * estimated time and lasts 30 minutes. SUMMARY and DESCRIPTION are in the visitor's language (ruling R6).
 */
require __DIR__ . '/includes/functions.php';

$ref = strtoupper(trim(is_string($_GET['ref'] ?? null) ? $_GET['ref'] : ''));
if ($ref === '' || !in_array($ref, $_SESSION['my_refs'] ?? [], true)) {
    redirect('check.php' . ($ref !== '' ? '?ref=' . urlencode($ref) : ''));
}
$a = get_appointment_by_ref($ref);
if (!$a) redirect('check.php');

/** A TEXT value: backslash, semicolon, comma and line breaks escaped */
function ics_text(string $s): string
{
    return strtr(str_replace(["\r\n", "\r"], "\n", $s), ['\\' => '\\\\', ';' => '\;', ',' => '\,', "\n" => '\n']);
}

/** One content line, folded: at most 75 octets a line, continuation lines start with a space, characters kept whole */
function ics_line(string $line): string
{
    $out = '';
    $max = 75;
    while (strlen($line) > $max) {
        $chunk = mb_strcut($line, 0, $max, 'UTF-8');
        $out .= $chunk . "\r\n ";
        $line = substr($line, strlen($chunk));
        $max = 74; // the leading space counts
    }
    return $out . $line . "\r\n";
}

$start = session_start_ts($a, $a['appt_date']) + ((int)$a['number'] - 1) * 60 * (int)$a['minutes_per_patient'];
$host = preg_replace('/[^a-z0-9.-]/', '', strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0])) ?: 'localhost';
$fee = (float)$a['fee'];
$range = session_range($a) . (trim((string)$a['room']) !== '' ? ', ' . $a['room'] : '');
$description = implode("\n", array_filter([
    t('ics.desc_ref', ['ref' => $a['ref']]),
    t('book.about', ['time' => fmt_time(date('H:i', $start))]),
    t('ticket.session', ['range' => $range]),
    $fee > 0 ? t('ics.desc_fee', ['fee' => fmt_price($fee + (float)setting('hospital_fee'))]) : t('doctor.fee_ask'),
    t('confirm.note_early'),
]));

$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//' . ics_text(setting('hospital_name')) . '//Booking//EN',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'BEGIN:VTIMEZONE',
    'TZID:Asia/Colombo',
    'BEGIN:STANDARD',
    'DTSTART:19700101T000000',
    'TZOFFSETFROM:+0530',
    'TZOFFSETTO:+0530',
    'END:STANDARD',
    'END:VTIMEZONE',
    'BEGIN:VEVENT',
    'UID:' . strtolower($a['ref']) . '@' . $host,
    'DTSTAMP:' . gmdate('Ymd\THis\Z'),
    'DTSTART;TZID=Asia/Colombo:' . date('Ymd\THis', $start),
    'DTEND;TZID=Asia/Colombo:' . date('Ymd\THis', $start + 1800),
    'SUMMARY:' . ics_text(t('ics.summary', ['n' => (int)$a['number'], 'doctor' => $a['doctor_name']])),
    ...(trim(setting('address')) !== '' ? ['LOCATION:' . ics_text(setting('address'))] : []),
    'DESCRIPTION:' . ics_text($description),
    'STATUS:' . ($a['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
    'END:VEVENT',
    'END:VCALENDAR',
];

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $a['ref'] . '.ics"');
header('Cache-Control: private, no-store');
echo implode('', array_map('ics_line', $lines));

<?php
/**
 * The 24-hour dial on the home hero (v3 spec §7): a server-rendered SVG of today. The OPD ring is a full circle, every
 * specialist session an amber arc on the inner track, a white hand sits at the time now. The markup is the final state;
 * assets/js/site.js only adds `is-intro` when motion is allowed (arcs draw in, the hand sweeps from 0).
 * Behind it all, inside the ring, a faded picture of the hospital (assets/img/dial-bg.webp, DIAL_BG): decorative,
 * clipped round, cropped like object-fit: cover, kept faint (.dial__bg in fc-pages.css) so the readout stays legible.
 */

/** The faded background picture inside the dial, under assets/ */
const DIAL_BG = 'assets/img/dial-bg.webp';

/** Degrees clockwise from the top for 'H:i' (24:00 is 360) */
function dial_angle(string $hm): float
{
    [$h, $m] = array_map('intval', explode(':', $hm));
    return ($h * 60 + $m) / 1440 * 360;
}

/**
 * Today's picture: the time now, whether the OPD is open, today's specialist (channelling) sessions in start order,
 * and how many distinct doctors work today (OPD shifts included, doctors on leave left out).
 * @return array{now: string, opd: bool, sessions: list<array{doctor: string, specialty: string, from: string, to: string}>, count: int}
 */
function dial_data(int $now): array
{
    $sessions = [];
    $doctors = [];
    $specs = array_column(specialties(), null, 'name'); // for the Sinhala specialty name
    foreach (sessions_on(date('Y-m-d', $now)) as $r) {
        $s = $r['schedule'];
        if ($r['state'] === 'leave') continue;
        $doctors[(int)$s['doctor_id']] = true;
        if ($s['booking_mode'] === 'walkin') continue;
        if ($s['end_time'] === $s['start_time']) continue;
        $sessions[] = ['doctor' => $s['doctor_name'], 'specialty' => spec_name($specs[$s['specialty']] ?? ['name' => (string)$s['specialty']]), 'from' => $s['start_time'], 'to' => $s['end_time']];
    }
    return ['now' => date('H:i', $now), 'opd' => opd_specialty_id() !== null, 'sessions' => $sessions, 'count' => count($doctors)];
}

/** A point on a circle of radius $r around (160, 160), $deg clockwise from the top */
function dial_point(float $r, float $deg): string
{
    $a = deg2rad($deg);
    return round(160 + $r * sin($a), 2) . ' ' . round(160 - $r * cos($a), 2);
}

function dial_num(float $n): string
{
    return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
}

/** A session that ends before it starts crosses midnight: it is clipped at 24:00, so no arc ever sweeps backwards */
function dial_svg(array $data): string
{
    foreach ($data['sessions'] as &$s) if (dial_angle($s['to']) < dial_angle($s['from'])) $s['to'] = '24:00';
    unset($s);
    $parts = [];
    if ($data['opd']) $parts[] = t('dial.opd');
    $ranges = array_map(fn($s) => t('dial.range', ['from' => fmt_time($s['from']), 'to' => fmt_time($s['to'])]), $data['sessions']);
    $parts[] = $ranges ? t('dial.sessions', ['list' => implode(', ', $ranges)]) : t('dial.none');
    $label = t('dial.today', ['parts' => implode('; ', $parts)]);

    $ticks = '';
    for ($h = 0; $h < 24; $h++) {
        $major = $h % 6 === 0;
        $ticks .= '<line class="dial__tick' . ($major ? ' dial__tick--major' : '') . '" x1="' . str_replace(' ', '" y1="', dial_point(140, $h * 15))
            . '" x2="' . str_replace(' ', '" y2="', dial_point($major ? 150 : 146, $h * 15)) . '"/>';
        if ($major) {
            [$lx, $ly] = explode(' ', dial_point(156, $h * 15));
            $ticks .= '<text class="dial__hour" x="' . $lx . '" y="' . $ly . '" text-anchor="middle" dominant-baseline="central">' . sprintf('%02d', $h) . '</text>';
        }
    }

    $arcs = '';
    foreach ($data['sessions'] as $i => $s) {
        $from = dial_angle($s['from']);
        $sweep = min(max(dial_angle($s['to']) - $from, 0), 359.99);
        $arcs .= '<path class="dial__arc" style="--i:' . min($i, 3) . '" pathLength="1" d="M ' . dial_point(108, $from)
            . ' A 108 108 0 ' . ($sweep > 180 ? 1 : 0) . ' 1 ' . dial_point(108, $from + $sweep) . '"><title>' . e(dial_session_text($s)) . '</title></path>';
    }

    return '<svg class="dial__svg" viewBox="0 0 320 320" role="img" aria-label="' . e($label) . '">'
        . '<clipPath id="dial-bg-clip"><circle cx="160" cy="160" r="139"/></clipPath>'
        . '<image class="dial__bg" href="' . e(base_url(DIAL_BG)) . '" x="21" y="21" width="278" height="278" preserveAspectRatio="xMidYMid slice" clip-path="url(#dial-bg-clip)" aria-hidden="true"/>'
        . '<circle class="dial__ring" cx="160" cy="160" r="140"/>' . $ticks
        . ($data['opd'] ? '<circle class="dial__opd" cx="160" cy="160" r="128"/>' : '')
        . '<circle class="dial__track" cx="160" cy="160" r="108"/>' . $arcs
        . '<g class="dial__hand" transform="rotate(' . dial_num(dial_angle($data['now'])) . ' 160 160)"><line x1="160" y1="78" x2="160" y2="36"/></g>' // starts outside the readout, so it never crosses the time
        . '<text class="dial__time" x="160" y="168" text-anchor="middle">' . e(fmt_time($data['now'])) . '</text>'
        . '<text class="dial__count" x="160" y="196" text-anchor="middle">' . e(tn('dial.doctors', (int)$data['count'])) . '</text>'
        . '</svg>';
}

/** "Dr. A, Dentist, 4.00 pm to 8.00 pm" */
function dial_session_text(array $s): string
{
    return implode(', ', array_filter([$s['doctor'], $s['specialty'] ?? '', t('dial.range', ['from' => fmt_time($s['from']), 'to' => fmt_time($s['to'])])]));
}

/** Every session of today as plain text, so no information lives only in the drawing (ended ones and any beyond the board's rows too) */
function dial_list(array $data): string
{
    if (!$data['sessions']) return '';
    $items = '';
    foreach ($data['sessions'] as $s) {
        if (dial_angle($s['to']) < dial_angle($s['from'])) $s['to'] = '24:00';
        $items .= '<li>' . e(dial_session_text($s)) . '</li>';
    }
    return '<details class="dial__all"><summary>' . e(t('dial.all')) . '</summary><ul>' . $items . '</ul></details>';
}

/** Attributes for the .dial wrapper: assets/js/site.js corrects the hand and readout to the hospital clock when the page is a static copy */
function dial_attrs(int $now): string
{
    return ' data-tz="' . e(date_default_timezone_get()) . '" data-date="' . date('Y-m-d', $now) . '" data-lang="' . current_lang() . '" data-am="' . e(t('am')) . '" data-pm="' . e(t('pm')) . '"';
}

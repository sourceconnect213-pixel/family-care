<?php
/**
 * Small UI helpers shared by the public pages: icons, the shield avatar, the "OPD" board,
 * photos with their small copy, prices, and the booking step indicator.
 * Styles live in assets/css/fc-components.css (.icon, .shield, .board, .steps) and fc-pages.css.
 */

/**
 * The hospital's years of experience for the home page: the setting experience_years_hospital when filled in, else the
 * years since founded_year (the dispensary opened); 0 when neither is known (the stat is then hidden). $now: for tests.
 */
function hospital_experience_years(?int $now = null): int
{
    return experience_years_from(setting('experience_years_hospital'), setting('founded_year'), $now ?? time());
}

/** hospital_experience_years() for given setting values */
function experience_years_from(string $set, string $founded, int $now): int
{
    $set = trim($set);
    if ($set !== '' && ctype_digit($set) && (int)$set > 0) return (int)$set;
    $founded = trim($founded);
    $year = (int)date('Y', $now);
    if (!ctype_digit($founded) || (int)$founded < 1800 || (int)$founded >= $year) return 0;
    return $year - (int)$founded;
}

/** Stroke icons on a 24 px grid, drawn for this site. Names are part of the page templates' contract. */
const UI_ICONS = [
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'chat'     => '<path d="M4 20l1.4-4.2A8 8 0 1 1 8.6 19z"/><path d="M9 10h6M9 13.5h4"/>',
    'phone'    => '<path d="M6.6 3.5h2.7a1 1 0 0 1 .95.68l1.05 3.2a1 1 0 0 1-.37 1.13L9.2 9.75a12.5 12.5 0 0 0 5.05 5.05l1.24-1.73a1 1 0 0 1 1.13-.37l3.2 1.05a1 1 0 0 1 .68.95v2.7a2 2 0 0 1-2.1 2A16.6 16.6 0 0 1 4.6 5.6a2 2 0 0 1 2-2.1z"/>',
    'search'   => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/>',
    'chevron'  => '<path d="m9 5 7 7-7 7"/>',
    'menu'     => '<path d="M4 6.5h16M4 12h16M4 17.5h16"/>',
    'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
    'check'    => '<path d="m4.5 12.5 5 5L19.5 7"/>',
    'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2.5"/>',
    'pin'      => '<path d="M12 21.5s-7-6.1-7-11.8a7 7 0 0 1 14 0c0 5.7-7 11.8-7 11.8z"/><circle cx="12" cy="9.7" r="2.5"/>',
    'alert'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
    'info'     => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5M12 7.5h.01"/>',
    'download' => '<path d="M12 4v11m-5-5 5 5 5-5M5 20h14"/>',
    'play'     => '<path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/>',
    // Specialty icons (home tiles): simple outlines, one idea each
    'cross'       => '<rect x="3.5" y="3.5" width="17" height="17" rx="4"/><path d="M12 8v8M8 12h8"/>',
    'stethoscope' => '<path d="M6 3.5v6a4 4 0 0 0 8 0v-6M5 3.5h2M13 3.5h2M10 13.5v1.5a4.5 4.5 0 0 0 9 0v-2"/><circle cx="19" cy="11" r="2"/>',
    'heart'       => '<path d="M12 20s-7.5-4.5-7.5-10.3A4.2 4.2 0 0 1 12 7.2a4.2 4.2 0 0 1 7.5 2.5C19.5 15.5 12 20 12 20z"/>',
    'stomach'     => '<path d="M9 3.5v4.5c0 2.5-3 3.5-3 7.5a5.5 5.5 0 0 0 5.5 5c4.5 0 7.5-3 7.5-6.5 0-2.5-1.5-3.5-3.5-3.5-1.7 0-2.5-1-2.5-2.5V3.5M13 3.5h-4"/>',
    'brain'       => '<path d="M12 5.5a3 3 0 0 0-5.5 1.5A3.2 3.2 0 0 0 5 12.5a3.2 3.2 0 0 0 2 5A3 3 0 0 0 12 18.5zM12 5.5a3 3 0 0 1 5.5 1.5A3.2 3.2 0 0 1 19 12.5a3.2 3.2 0 0 1-2 5 3 3 0 0 1-5 1M12 5.5v13"/>',
    'kidney'      => '<path d="M15 4.5C10 3.5 5.5 6.5 5.5 11.5S9 20 13 20c3.2 0 4-2.5 2.8-4.2-1-1.4-1.8-2-1.8-3.8s1-2.5 1.8-3.8C16.8 6.5 16.5 4.8 15 4.5z"/>',
    'bone'        => '<path d="M7.5 10.5 10.5 7.5l6 6-3 3zM7.5 10.5a2.3 2.3 0 1 1-3.2-3.2 2.3 2.3 0 1 1 3.2-1M16.5 13.5a2.3 2.3 0 1 1 3.2 3.2 2.3 2.3 0 1 1-3.2 1M5 6.5l-1.5-1M19 17.5l1.5 1"/>',
    'baby'        => '<circle cx="12" cy="9" r="5.5"/><path d="M9.5 8.5h.01M14.5 8.5h.01M10 11.5c1 1 3 1 4 0M12 3.5c.5-1 1.5-1.5 2.5-1M7 20.5c0-2.5 2-4 5-4s5 1.5 5 4"/>',
    'eye'         => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
    'ear'         => '<path d="M7 9.5a5 5 0 0 1 10 0c0 3-2.5 3.8-3 6a3 3 0 0 1-5.5 1M10 9.5a2 2 0 0 1 4 0c0 1.2-1 1.5-1.5 2.5"/>',
    'skin'        => '<rect x="2.5" y="8.5" width="19" height="7" rx="3.5" transform="rotate(-45 12 12)"/><path d="M10.5 10.5h.01M13.5 13.5h.01M10.5 13.5h.01M13.5 10.5h.01"/>',
    'lungs'       => '<path d="M12 4v8M12 12c-1 1-2.5 1.5-3.5 1.5M12 12c1 1 2.5 1.5 3.5 1.5M9 8.5C6 9 4 15 4 18c0 1.5 1 2 2.5 2C8.5 20 9.5 19 9.5 17V9M15 8.5c3 .5 5 6.5 5 9.5 0 1.5-1 2-2.5 2-2 0-3-1-3-3V9"/>',
    'tooth'       => '<path d="M8 4c-2.5 0-4 1.8-4 4.5 0 2.5 1.5 3.5 2 6 .4 2.5.8 5 2 5 1.7 0 1.5-4 3-4s1.3 4 3 4c1.2 0 1.6-2.5 2-5 .5-2.5 2-3.5 2-6C20 5.8 18.5 4 16 4c-1.5 0-2.5.8-4 .8S9.5 4 8 4z"/>',
    'female'      => '<circle cx="12" cy="8.5" r="5"/><path d="M12 13.5v7M9 17.5h6"/>',
    'child'       => '<circle cx="12" cy="6" r="3"/><path d="M12 9.5v6.5M7 11.5l5-2 5 2M9.5 21l2.5-5 2.5 5"/>',
    'report'      => '<path d="M6.5 3.5h8l4 4v13h-12z"/><path d="M14.5 3.5v4h4M9.5 12.5h5M9.5 16h5"/>',
    'scan'        => '<path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2M4 12h16"/>',
];

/** Name of the icon() for a specialty, from its (English) name; 'cross' when nothing fits */
function specialty_icon(array $specialty): string
{
    $n = strtolower((string)($specialty['name'] ?? ''));
    foreach ([
        'tooth' => 'dent|tooth|oral',        'eye' => '\\beyes?\\b|ophthal|optic',  'ear' => '\\bent\\b|\\bears?\\b|otolaryn',
        'heart' => 'cardi|heart',          'skin' => 'dermat|skin',                 'female' => 'obstet|gynae|gynec|\\bvog\\b|women|maternity',
        'baby' => 'neonat|newborn|\\bbab',  'child' => '\\bpaed|\\bpedi|child',            'scan' => 'scan|ultrasound|radiolog|imaging|x-?ray',
        'brain' => 'neuro|brain',          'kidney' => 'nephro|kidney|urolog|renal', 'bone' => 'ortho|bone|joint|rheumat|spine',
        'lungs' => 'pulmon|chest|respir|lung', 'stomach' => 'gastro|stomach|liver|digest|hepat',
        'stethoscope' => 'physician|general|medic|\\bopd\\b|family',
    ] as $icon => $re) {
        if (preg_match('/\\b(?:' . $re . ')/', $n)) return $icon;
    }
    return 'cross';
}

/**
 * Inline SVG icon. Decorative (hidden from screen readers) unless $label is given; then it is an image
 * with that accessible name. $label is already-translated text (callers pass t(...)).
 * @throws InvalidArgumentException for a name outside the set
 */
function icon(string $name, string $label = ''): string
{
    if (!isset(UI_ICONS[$name])) {
        throw new InvalidArgumentException("Unknown icon '$name'. Use one of: " . implode(', ', array_keys(UI_ICONS)));
    }
    $a11y = $label === '' ? 'aria-hidden="true" focusable="false"' : 'role="img" aria-label="' . e($label) . '"';
    return '<svg class="icon icon--' . $name . '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24"'
        . ' fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" ' . $a11y . '>'
        . UI_ICONS[$name] . '</svg>';
}

/** The cartoon pictures (assets/img/avatars/doctor-<name>.webp) staff can choose for a doctor without a photo */
const DOCTOR_AVATARS = ['male', 'female', 'coat'];

const AVATAR_ERROR = 'Choose one of the pictures: male doctor, female doctor or white coat.';

/** The photo URL, else the chosen cartoon; an unknown or missing avatar value falls back to 'coat' */
function doctor_avatar_url(array $doctor): string
{
    $url = photo_url($doctor['photo'] ?? null, 'doctors', true);
    if ($url !== null) return $url;
    $a = $doctor['avatar'] ?? '';
    return base_url('assets/img/avatars/doctor-' . (in_array($a, DOCTOR_AVATARS, true) ? $a : 'coat') . '.webp');
}

/**
 * Doctor avatar in the logo's shield shape: the 600 px photo when there is one, otherwise the chosen cartoon.
 * Both are decorative (the doctor's name is always shown next to it).
 * @param string $size 'sm' | 'md' | 'lg' (class shield--sm|md|lg)
 * @throws InvalidArgumentException for another size
 */
function shield(array $doctor, string $size = 'md'): string
{
    if (!in_array($size, ['sm', 'md', 'lg'], true)) {
        throw new InvalidArgumentException("Unknown shield size '$size'. Use sm, md or lg.");
    }
    $class = 'shield shield--' . $size;
    $url = photo_url($doctor['photo'] ?? null, 'doctors', true);
    $px = $url !== null ? 600 : 480;
    return '<span class="' . $class . ($url !== null ? ' shield--photo' : ' shield--cartoon') . '"><img src="' . e($url ?? doctor_avatar_url($doctor))
        . '" alt="" width="' . $px . '" height="' . $px . '" loading="lazy" decoding="async"></span>';
}

/**
 * The "OPD" board (spec §4.4). Rows:
 *   'now'     every walk-in (OPD) shift on duty at $now, including last night's shift after midnight;
 *   'next'    the first walk-in shift starting later today;
 *   'tonight' the first walk-in overnight shift starting later today, unless it is already 'next';
 *   'clinic'  channelling sessions on clinic_date that have not ended. When none is left today,
 *             clinic_date is tomorrow and clinics_tomorrow is true.
 * OPD shifts on leave are left out; a clinic on leave stays, with state 'leave', so the board can say "Not in".
 * The 'now' rows come first, then the rest by start time (the spec's sketches interleave clinics and shifts).
 * Each row is a sessions_on() row (schedule, date, state, next, …) plus 'kind' and 'time' ('H:i' start; null for 'now').
 * @return array{clinic_date: string, clinics_tomorrow: bool, rows: list<array>}
 */
function today_board(?int $now = null): array
{
    $now ??= time();
    $today = date('Y-m-d', $now);
    $tomorrow = date('Y-m-d', strtotime("$today +1 day"));
    $start = fn(array $r): int => session_start_ts($r['schedule'], $r['date']);
    $row = fn(array $r, string $kind): array => ['kind' => $kind, 'time' => $kind === 'now' ? null : date('H:i', $start($r))] + $r;

    $onDuty = array_map(fn($r) => $row($r, 'now'), on_duty_now('walkin', $now));

    $later = [];
    $hasNext = false;
    foreach (sessions_on($today) as $r) {
        if ($r['schedule']['booking_mode'] !== 'walkin' || $r['state'] === 'leave' || $start($r) <= $now) continue;
        if (!$hasNext) {
            $later[] = $row($r, 'next');
            $hasNext = true;
        } elseif (is_overnight($r['schedule'])) {
            $later[] = $row($r, 'tonight');
            break;
        }
    }

    $clinicsOn = fn(string $date): array => array_values(array_filter(sessions_on($date),
        fn($r) => $r['schedule']['booking_mode'] !== 'walkin' && session_end_ts($r['schedule'], $date) > $now));
    $clinicDate = $today;
    $clinics = $clinicsOn($today);
    if (!$clinics) {
        $clinicDate = $tomorrow;
        $clinics = $clinicsOn($tomorrow);
    }
    foreach ($clinics as $r) $later[] = $row($r, 'clinic');

    usort($later, fn($a, $b) => $start($a) <=> $start($b)); // stable: at the same time, OPD shifts stay before clinics
    return ['clinic_date' => $clinicDate, 'clinics_tomorrow' => $clinicDate !== $today, 'rows' => [...$onDuty, ...$later]];
}

/**
 * Today's OPD (walk-in) doctors for the home page's OPD cards: every walk-in shift today, plus last night's shift
 * while it is still running, in start order. 'state' is 'now' (on duty), 'later' (starts later today), 'done'
 * (finished) or 'off' (on leave). Each row is a sessions_on() row plus 'state'.
 * @return list<array>
 */
function opd_today_cards(?int $now = null): array
{
    $now ??= time();
    $today = date('Y-m-d', $now);
    $rows = [];
    $seen = [];
    foreach ([...on_duty_now('walkin', $now), ...sessions_on($today)] as $r) {
        if ($r['schedule']['booking_mode'] !== 'walkin') continue;
        $key = board_key($r);
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $start = session_start_ts($r['schedule'], $r['date']);
        $end = session_end_ts($r['schedule'], $r['date']);
        $state = $r['state'] === 'leave' ? 'off' : ($start <= $now && $now < $end ? 'now' : ($now < $start ? 'later' : 'done'));
        $rows[] = ['state' => $state, 'start_ts' => $start] + $r;
    }
    usort($rows, fn($a, $b) => $a['start_ts'] <=> $b['start_ts']);
    return $rows;
}

/** One OPD doctor card (home OPD band): shield picture, name, shift times and a state chip */
function opd_card_html(array $r): string
{
    $s = $r['schedule'];
    $doc = ['photo' => $s['photo'] ?? null, 'avatar' => $s['avatar'] ?? null];
    $label = ['now' => t('status.on_duty'), 'later' => t('home.opd_later'), 'done' => t('status.past'), 'off' => t('board.not_in')][$r['state']];
    // the whole card is the link to the doctor's profile (a large tap target)
    return '<li><a class="opd-card opd-card--' . $r['state'] . '" href="' . e(base_url('doctor.php?id=' . (int)$s['doctor_id'])) . '">' . shield($doc, 'sm')
        . '<span class="opd-card__body"><span class="opd-card__name">' . e($s['doctor_name']) . '</span>'
        . '<span class="opd-card__time">' . e(session_range($s)) . '</span>'
        . '<span class="opd-card__state">' . ($r['state'] === 'now' ? '<span class="pulse" aria-hidden="true"></span>' : '') . e($label) . '</span></span></a></li>';
}

/** The board lists at most this many clinics, then links to the timetable for the rest */
const BOARD_MAX_CLINICS = 5;

/**
 * The board (spec §4.4) for a today_board() result: the night panel, titled "OPD" with the date,
 * one row per shift or clinic (amber time, doctor, what and until when, then a tag or a white "Book No. N"
 * button to book.php?schedule=&date=), "Tomorrow's clinics" over tomorrow's rows, and a note with a link
 * to the timetable when there are no clinics or more than BOARD_MAX_CLINICS.
 * $now decides the date shown and whether a clinic closed for booking has started ("In session").
 */
function board_html(array $board, ?int $now = null): string
{
    $now ??= time();
    $specs = array_column(specialties(), null, 'name'); // for the Sinhala specialty name (spec_name)
    $clinicCount = count(array_filter($board['rows'], fn($r) => $r['kind'] === 'clinic'));

    $items = '';
    $clinicsShown = 0;
    foreach (board_rows_shown($board) as $r) {
        $s = $r['schedule'];
        if ($r['kind'] === 'clinic') {
            if (++$clinicsShown === 1) {
                $items .= '<li class="board__sep"><h3 class="board__subtitle">' . e(t($board['clinics_tomorrow'] ? 'board.tomorrow' : 'board.clinics')) . '</h3></li>';
            }
            $what = spec_name($specs[$s['specialty'] ?? ''] ?? ['name' => (string)($s['specialty'] ?? '')]);
        } else {
            $what = t(is_overnight($s) ? 'board.night_until' : 'board.opd_until', ['time' => fmt_time($s['end_time'])]);
        }
        $time = $r['kind'] === 'now'
            ? '<span class="board__time">' . e(t('status.now')) . '</span>'
            : '<time class="board__time" datetime="' . e($r['date'] . 'T' . $r['time']) . '">' . e(fmt_time($r['time'])) . '</time>';
        $items .= '<li class="board__row board__row--' . $r['kind'] . '" data-key="' . board_key($r) . '">' . $time
            . '<span class="board__who"><a class="board__name" href="' . e(base_url('doctor.php?id=' . (int)$s['doctor_id'])) . '">' . e($s['doctor_name']) . '</a>'
            . ($what !== '' ? '<span class="board__what">' . e($what) . '</span>' : '') . '</span>'
            . board_tag($r, $now) . '</li>';
    }

    $note = '';
    if ($clinicCount === 0) {
        $note = e(t('board.no_clinics')) . ' <a class="board__link" href="' . e(base_url('timetable.php')) . '">' . e(t('board.timetable')) . '</a>';
    } elseif ($clinicCount > BOARD_MAX_CLINICS) {
        $note = '<a class="board__link" href="' . e(base_url('timetable.php')) . '">' . e(tn('board.all_clinics', $clinicCount)) . '</a>';
    }

    // data-feed: where assets/js/site.js refreshes the tags (tools/build-preview.php removes it: no PHP there)
    return '<section class="board" aria-labelledby="board-title" data-feed="' . e(base_url('board_feed.php')) . '">'
        . '<div class="board__head"><h2 class="board__title" id="board-title">' . e(t('board.title')) . '</h2>'
        . '<p class="board__date"><time datetime="' . date('Y-m-d', $now) . '">' . e(fmt_date(date('Y-m-d', $now), 'l j F')) . '</time></p></div>'
        . ($items !== '' ? '<ol class="board__list">' . $items . '</ol>' : '')
        . ($note !== '' ? '<p class="board__note">' . $note . '</p>' : '')
        . '</section>';
}

/** The rows the board lists: every OPD shift, then the first BOARD_MAX_CLINICS clinics */
function board_rows_shown(array $board): array
{
    // OPD shifts first, then the specialist clinics under their own heading (each group keeps its time order)
    $clinics = 0;
    $rows = array_filter($board['rows'], function ($r) use (&$clinics) { return $r['kind'] !== 'clinic' || ++$clinics <= BOARD_MAX_CLINICS; });
    return [...array_values(array_filter($rows, fn($r) => $r['kind'] !== 'clinic')), ...array_values(array_filter($rows, fn($r) => $r['kind'] === 'clinic'))];
}

/** A board row's key for the live refresh (board_feed.php): "<schedule id>-<date>" */
function board_key(array $r): string
{
    return (int)$r['schedule']['id'] . '-' . $r['date'];
}

/** The text of $key with its {n} as a number that rolls in on the board (assets/js/site.js) */
function token_text(string $key, int $n, array $vars = []): string
{
    return str_replace('{n}', '<span class="token-num" data-to="' . $n . '">' . $n . '</span>', e(t($key, ['n' => '{n}'] + $vars)));
}

/**
 * The right-hand tag of a board row (it carries data-tag, so the live refresh can swap it): On duty, Next, Tonight,
 * a "Book No. N" link, Full, Not in, Booking closed, Seen up to No. N (started, and the desk marked someone
 * completed) or In session (started, nobody marked yet)
 */
function board_tag(array $r, int $now): string
{
    $tag = fn(string $mod, string $html): string => '<span class="board__tag board__tag--' . $mod . '" data-tag>' . $html . '</span>';
    $s = $r['schedule'];
    if ($r['kind'] !== 'clinic') return $tag($r['kind'], e(t(['now' => 'board.on_duty', 'next' => 'board.next', 'tonight' => 'board.tonight'][$r['kind']])));
    $started = session_start_ts($s, $r['date']) <= $now;
    $seen = $started && $r['state'] === 'closed' ? session_seen_up_to((int)$s['id'], $r['date']) : null;
    return match ($r['state']) {
        'open' => '<a class="board__tag board__tag--book" data-tag href="' . e(base_url('book.php?schedule=' . (int)$s['id'] . '&date=' . $r['date'])) . '">'
            // the name starts with the visible words (WCAG 2.5.3); the doctor and time follow for screen readers only
            . token_text('board.book', (int)$r['next']) . ' <span class="sr-only">' . e(t('board.book_label', ['doctor' => $s['doctor_name'], 'time' => fmt_time($s['start_time'])])) . '</span></a>',
        'full' => $tag('full', e(t('status.full'))),
        'leave' => $tag('off', e(t('board.not_in'))),
        default => $seen !== null ? str_replace('data-tag>', 'data-tag title="' . e(t('board.seen_label')) . '">', $tag('seen', token_text('board.seen_up_to', $seen)))
            : $tag('off', e(t($started ? 'board.in_session' : 'board.closed'))),
    };
}

/**
 * <img> for an uploaded photo, or '' when there is none (so the slot can close up or show its fallback).
 * The 600 px copy and the full size go in srcset, so phones on slow connections can take the small one;
 * width and height are the real ones, so nothing jumps while it loads. A photo at the top of the page (the home
 * hero, a banner) is $eager: it loads at once with high priority instead of waiting to be scrolled to.
 */
function photo_img(?string $name, string $dir, string $alt, string $sizes, bool $eager = false): string
{
    $src = photo_url($name, $dir);
    if ($src === null) return '';
    [$path] = photo_dir($dir);
    $full = @getimagesize("$path/$name") ?: null;
    $card = photo_url($name, $dir, true);
    $small = $card !== $src ? (@getimagesize("$path/" . photo_card_name($name)) ?: null) : null;
    $attrs = ' src="' . e($src) . '"';
    if ($full && $small && $small[0] < $full[0]) {
        $attrs .= ' srcset="' . e("$card {$small[0]}w, $src {$full[0]}w") . '" sizes="' . e($sizes) . '"';
    }
    if ($full) $attrs .= ' width="' . (int)$full[0] . '" height="' . (int)$full[1] . '"';
    return '<img' . $attrs . ' alt="' . e($alt) . '"' . ($eager ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">';
}

/** A price in rupees: "Rs. 4,500" (cents only when there are some); "රු. 4,500" in Sinhala */
function fmt_price(float $amount): string
{
    return t('money', ['amount' => number_format($amount, fmod($amount, 1.0) == 0.0 ? 0 : 2)]);
}

/**
 * Booking step indicator: 1 Choose a time, 2 Your details, 3 Confirm. The current step has aria-current="step".
 * @throws InvalidArgumentException when $current is not 1, 2 or 3
 */
function step_indicator(int $current): string
{
    if ($current < 1 || $current > 3) {
        throw new InvalidArgumentException("Booking step must be 1, 2 or 3, got $current.");
    }
    $html = '<ol class="steps">';
    for ($i = 1; $i <= 3; $i++) {
        $state = $i < $current ? ' is-done' : ($i === $current ? ' is-current' : '');
        $html .= '<li class="steps__item' . $state . '"' . ($i === $current ? ' aria-current="step"' : '') . '>'
            . '<span class="steps__num">' . $i . '</span> '
            . '<span class="steps__label">' . e(t('book.step' . $i)) . '</span></li>';
    }
    return $html . '</ol>';
}

/** "today, 4.00 pm", "tomorrow, 4.00 pm" or "Thu 3 Dec, 4.00 pm" for a session row ('schedule' and 'date'), in the current language; $now is the clock (default time()) */
function session_when(array $r, ?int $now = null): string
{
    $now ??= time();
    $key = $r['date'] === date('Y-m-d', $now) ? 'home.when_today' : ($r['date'] === date('Y-m-d', strtotime('tomorrow', $now)) ? 'home.when_tomorrow' : 'home.when_date');
    return t($key, ['date' => fmt_date($r['date'], 'D j M'), 'time' => fmt_time($r['schedule']['start_time'])]);
}

/**
 * The fees of a booking: doctor's fee, hospital charge and the total to pay at the counter (book.php steps 2 and 3,
 * includes/appointment_ticket.php). A doctor whose fee is not set (0) shows "Ask at the counter for fees" instead.
 */
function booking_fees(float $doctorFee, bool $online = false, ?array $invoice = null): string
{
    $row = fn(string $label, float $amount, string $class = ''): string => '<div' . ($class !== '' ? ' class="' . $class . '"' : '') . '><dt>'
        . e($label) . '</dt><dd>' . e(fmt_price($amount)) . '</dd></div>';
    // A booking with an invoice shows what the invoice says (loyalty discount included)
    if ($invoice) {
        $out = '<dl class="fees">';
        if ((float)$invoice['discount'] > 0) $out .= $row(t('fees.discount', ['pct' => (int)$invoice['discount_pct']]), -(float)$invoice['discount']);
        $out .= $row(t('book.fee_total'), (float)$invoice['total'], 'fees__total') . '</dl>';
        return $out . (($invoice['source'] ?? '') === 'online' ? '<p class="fees__note">' . e(t('online.note', ['price' => fmt_price((float)$invoice['subtotal'])])) . '</p>' : '');
    }
    // Online channelling: one price for the consultation and the medicine, paid at reception
    $onlinePrice = (float)setting('online_channel_price', '5000');
    if ($online && $onlinePrice > 0) {
        return '<dl class="fees">' . $row(t('online.title'), $onlinePrice) . $row(t('book.fee_total'), $onlinePrice, 'fees__total') . '</dl>'
            . '<p class="fees__note">' . e(t('online.note', ['price' => fmt_price($onlinePrice)])) . '</p>';
    }
    if ($doctorFee <= 0) return '<p class="fees fees--ask">' . e(t('doctor.fee_ask')) . '</p>';
    $charge = (float)setting('hospital_fee');
    return '<dl class="fees">' . $row(t('book.fee_doctor'), $doctorFee) . $row(t('book.fee_hospital'), $charge)
        . $row(t('book.fee_total'), $doctorFee + $charge, 'fees__total') . '</dl>';
}

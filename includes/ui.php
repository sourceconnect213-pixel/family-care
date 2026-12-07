<?php
/**
 * Small UI helpers shared by the public pages: icons, the shield avatar, the "Today at Care Hospital" board,
 * photos with their small copy, prices, and the booking step indicator.
 * Styles live in assets/css/fc-components.css (.icon, .shield, .board, .steps) and fc-pages.css.
 */

/** Stroke icons on a 24 px grid, drawn for this site. Names are part of the page templates' contract. */
const UI_ICONS = [
    'calendar' => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/>',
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
    'play'     => '<path d="M8 5.5v13l10.5-6.5z" fill="currentColor"/>',
];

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
 * The "Today at Care Hospital" board (spec §4.4). Rows:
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

/** The board lists at most this many clinics, then links to the timetable for the rest */
const BOARD_MAX_CLINICS = 5;

/**
 * The board (spec §4.4) for a today_board() result: the night panel, titled "Today at Care Hospital" with the date,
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
            if (++$clinicsShown === 1 && $board['clinics_tomorrow']) {
                $items .= '<li class="board__sep"><h3 class="board__subtitle">' . e(t('board.tomorrow')) . '</h3></li>';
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

/** The rows the board lists: every shift, and the first BOARD_MAX_CLINICS clinics */
function board_rows_shown(array $board): array
{
    $clinics = 0;
    return array_values(array_filter($board['rows'], function ($r) use (&$clinics) { return $r['kind'] !== 'clinic' || ++$clinics <= BOARD_MAX_CLINICS; }));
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

/** "today, 4.00 pm", "tomorrow, 4.00 pm" or "Thu 3 Dec, 4.00 pm" for a session row ('schedule' and 'date'), in the current language */
function session_when(array $r): string
{
    $key = $r['date'] === date('Y-m-d') ? 'home.when_today' : ($r['date'] === date('Y-m-d', strtotime('tomorrow')) ? 'home.when_tomorrow' : 'home.when_date');
    return t($key, ['date' => fmt_date($r['date'], 'D j M'), 'time' => fmt_time($r['schedule']['start_time'])]);
}

/**
 * The fees of a booking: doctor's fee, hospital charge and the total to pay at the counter (book.php steps 2 and 3,
 * includes/appointment_ticket.php). A doctor whose fee is not set (0) shows "Ask at the counter for fees" instead.
 */
function booking_fees(float $doctorFee): string
{
    if ($doctorFee <= 0) return '<p class="fees fees--ask">' . e(t('doctor.fee_ask')) . '</p>';
    $charge = (float)setting('hospital_fee');
    $row = fn(string $label, float $amount, string $class = ''): string => '<div' . ($class !== '' ? ' class="' . $class . '"' : '') . '><dt>'
        . e($label) . '</dt><dd>' . e(fmt_price($amount)) . '</dd></div>';
    return '<dl class="fees">' . $row(t('book.fee_doctor'), $doctorFee) . $row(t('book.fee_hospital'), $charge)
        . $row(t('book.fee_total'), $doctorFee + $charge, 'fees__total') . '</dl>';
}

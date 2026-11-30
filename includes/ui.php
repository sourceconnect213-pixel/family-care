<?php
/**
 * Small UI helpers shared by the public pages: icons, the shield avatar and the booking step indicator.
 * Styles live in assets/css/fc-components.css (.icon, .shield, .steps).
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

/**
 * Doctor avatar in the logo's shield shape: the 600 px photo when there is one, otherwise initials.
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
    if ($url !== null) {
        return '<span class="' . $class . ' shield--photo"><img src="' . e($url) . '" alt="" loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . $class . ' shield--initials" aria-hidden="true">' . e(initials((string)($doctor['name'] ?? ''))) . '</span>';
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

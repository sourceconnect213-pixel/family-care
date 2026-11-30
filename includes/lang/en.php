<?php
// English text: the source of truth for the list of translation keys.
$s = [
    'nav.home'        => 'Home',
    'nav.doctors'     => 'Doctors',
    'nav.services'    => 'Services',
    'nav.health_checks' => 'Health checks',
    'nav.opd'         => 'OPD',
    'nav.news'        => 'News',
    'nav.health_tips' => 'Health tips',
    'nav.contact'     => 'Contact',
    'nav.careers'     => 'Careers',
    'nav.academy'     => '{short} Academy',
    'nav.timetable'   => 'Timetable',
    'nav.channel'     => 'Channel a doctor',
    'nav.check'       => 'Check or cancel a booking',
    'nav.my_booking'  => 'My booking',
    'nav.menu'        => 'Menu',
    'nav.close_menu'  => 'Close menu',
    'nav.main'        => 'Main pages',
    'nav.language'    => 'Language',
    'lang.en'         => 'English',
    'lang.si'         => 'සිංහල',
    // Page chrome: header, menu, footer and bottom bar (includes/header.php, footer.php)
    'chrome.skip'           => 'Skip to content',
    'chrome.title_home'     => 'Doctor channelling',
    'chrome.description'    => 'Channel a doctor at {hospital}. See who is on duty, check doctor times and book your appointment number online.',
    'chrome.emergency'      => 'Emergency, 24 hours',
    'chrome.emergency_call' => 'Emergency call',
    'footer.call_us'        => 'Call us',
    'footer.phone_main'     => 'Channelling and enquiries',
    'footer.phone_lab'      => 'Laboratory',
    'footer.whatsapp'       => 'WhatsApp',
    'footer.email'          => 'Email',
    'footer.find_us'        => 'Find us',
    'footer.directions'     => 'Get directions',
    'footer.hours'          => 'Opening hours',
    'footer.patients'       => 'For patients',
    'footer.hospital'       => 'The hospital',
    'footer.iht'            => 'The {academy} trains nurses, carers and health workers at {hospital}.',
    'footer.iht_link'       => 'See {short} courses',
    'footer.doctor_sign_in' => 'Doctor sign in',
    'footer.staff_sign_in'  => 'Staff sign in',
    'status.open'     => 'Open for booking',
    'status.full'     => 'Full',
    'status.closed'   => 'Closed',
    'status.past'     => 'Finished',
    'status.on_duty'  => 'On duty now',
    'status.now'      => 'Now',
    'status.today'    => 'Today',
    'status.tomorrow' => 'Tomorrow',
    'status.booked'   => 'Booked',
    'status.arrived'  => 'Arrived',
    'status.completed' => 'Completed',
    'status.cancelled' => 'Cancelled',
    'status.no_show'  => 'No show',
    'doctors.count_one'   => '{n} doctor',
    'doctors.count_other' => '{n} doctors',
    'book.step1'      => 'Choose a time',
    'book.step2'      => 'Your details',
    'book.step3'      => 'Confirm',
    'am' => 'am',
    'pm' => 'pm',
];
$days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$daysShort = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$monthsShort = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
foreach ($days as $i => $d) {
    $s["day_$i"] = $d;
    $s["day_short_$i"] = $daysShort[$i];
}
foreach ($months as $i => $m) {
    $s['month_' . ($i + 1)] = $m;
    $s['month_short_' . ($i + 1)] = $monthsShort[$i];
}
return $s;

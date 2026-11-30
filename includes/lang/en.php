<?php
// English text: the source of truth for the list of translation keys.
$s = [
    'nav.home'        => 'Home',
    'nav.doctors'     => 'Doctors',
    'nav.services'    => 'Services',
    'nav.health_checks' => 'Health checks',
    'nav.opd'         => 'Outpatient clinic',
    'nav.news'        => 'News',
    'nav.contact'     => 'Contact',
    'nav.careers'     => 'Careers',
    'nav.academy'     => 'Academy',
    'nav.timetable'   => 'Timetable',
    'nav.book'        => 'Book a doctor',
    'nav.check'       => 'Check or cancel a booking',
    'nav.menu'        => 'Menu',
    'nav.language'    => 'Language',
    'lang.en'         => 'English',
    'lang.si'         => 'සිංහල',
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

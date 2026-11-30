<?php
// Sinhala written by the developer; the main admin reviews and corrects it in Admin → Translations.
$s = [
    'nav.home'        => 'මුල් පිටුව',
    'nav.doctors'     => 'වෛද්‍යවරුන්',
    'nav.services'    => 'සේවාවන්',
    'nav.health_checks' => 'සෞඛ්‍ය පරීක්ෂණ',
    'nav.opd'         => 'බාහිර රෝගී අංශය',
    'nav.news'        => 'පුවත්',
    'nav.contact'     => 'අප අමතන්න',
    'nav.careers'     => 'රැකියා',
    'nav.academy'     => 'ඇකඩමිය',
    'nav.timetable'   => 'කාලසටහන',
    'nav.book'        => 'වෛද්‍යවරයෙකු වෙන්කරවා ගන්න',
    'nav.check'       => 'වෙන්කිරීමක් බලන්න හෝ අවලංගු කරන්න',
    'nav.menu'        => 'මෙනුව',
    'nav.language'    => 'භාෂාව',
    'lang.en'         => 'English',
    'lang.si'         => 'සිංහල',
    'status.open'     => 'වෙන්කරවා ගත හැක',
    'status.full'     => 'පිරී ඇත',
    'status.closed'   => 'වසා ඇත',
    'status.past'     => 'අවසන්',
    'status.on_duty'  => 'දැන් රාජකාරියේ',
    'status.now'      => 'දැන්',
    'status.today'    => 'අද',
    'status.tomorrow' => 'හෙට',
    'status.booked'   => 'වෙන්කර ඇත',
    'status.arrived'  => 'පැමිණ ඇත',
    'status.completed' => 'අවසන්',
    'status.cancelled' => 'අවලංගු කර ඇත',
    'status.no_show'  => 'පැමිණියේ නැත',
    'doctors.count_one'   => 'වෛද්‍යවරයෙක් {n}',
    'doctors.count_other' => 'වෛද්‍යවරු {n}',
    'book.step1'      => 'වේලාව තෝරන්න',
    'book.step2'      => 'ඔබේ විස්තර',
    'book.step3'      => 'තහවුරු කරන්න',
    'am' => 'පෙ.ව.',
    'pm' => 'ප.ව.',
];
$days = ['ඉරිදා', 'සඳුදා', 'අඟහරුවාදා', 'බදාදා', 'බ්‍රහස්පතින්දා', 'සිකුරාදා', 'සෙනසුරාදා'];
$daysShort = ['ඉරි', 'සඳු', 'අඟ', 'බදා', 'බ්‍රහ', 'සිකු', 'සෙන'];
$months = ['ජනවාරි', 'පෙබරවාරි', 'මාර්තු', 'අප්‍රේල්', 'මැයි', 'ජූනි', 'ජූලි', 'අගෝස්තු', 'සැප්තැම්බර්', 'ඔක්තෝබර්', 'නොවැම්බර්', 'දෙසැම්බර්'];
$monthsShort = ['ජන', 'පෙබ', 'මාර්', 'අප්‍රේ', 'මැයි', 'ජූනි', 'ජූලි', 'අගෝ', 'සැප්', 'ඔක්', 'නොවැ', 'දෙසැ'];
foreach ($days as $i => $d) {
    $s["day_$i"] = $d;
    $s["day_short_$i"] = $daysShort[$i];
}
foreach ($months as $i => $m) {
    $s['month_' . ($i + 1)] = $m;
    $s['month_short_' . ($i + 1)] = $monthsShort[$i];
}
return $s;

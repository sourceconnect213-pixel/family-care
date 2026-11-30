<?php
// Sinhala written by the developer; the main admin reviews and corrects it in Admin → Translations.
$s = [
    'nav.home'        => 'මුල් පිටුව',
    'nav.doctors'     => 'වෛද්‍යවරුන්',
    'nav.services'    => 'සේවාවන්',
    'nav.health_checks' => 'සෞඛ්‍ය පරීක්ෂණ',
    'nav.opd'         => 'බාහිර රෝගී අංශය',
    'nav.news'        => 'පුවත්',
    'nav.health_tips' => 'සෞඛ්‍ය උපදෙස්',
    'nav.contact'     => 'අප අමතන්න',
    'nav.careers'     => 'රැකියා',
    'nav.academy'     => '{short} ඇකඩමිය',
    'nav.timetable'   => 'කාලසටහන',
    'nav.channel'     => 'චැනල් කරන්න',
    'nav.check'       => 'වෙන්කිරීමක් බලන්න හෝ අවලංගු කරන්න',
    'nav.my_booking'  => 'මගේ වෙන්කිරීම',
    'nav.menu'        => 'මෙනුව',
    'nav.close_menu'  => 'මෙනුව වසන්න',
    'nav.main'        => 'ප්‍රධාන පිටු',
    'nav.language'    => 'භාෂාව',
    'lang.en'         => 'English',
    'lang.si'         => 'සිංහල',
    // Page chrome: header, menu, footer and bottom bar (includes/header.php, footer.php)
    'chrome.skip'           => 'ප්‍රධාන අන්තර්ගතයට යන්න',
    'chrome.title_home'     => 'වෛද්‍ය චැනල් කිරීම',
    'chrome.description'    => '{hospital} හි වෛද්‍යවරයෙකු චැනල් කරන්න. දැන් රාජකාරියේ සිටින්නේ කවුදැයි බලන්න, වෛද්‍යවරුන්ගේ වේලාවන් බලන්න, ඔබේ අංකය අන්තර්ජාලයෙන් වෙන්කරවා ගන්න.',
    'chrome.emergency'      => 'පැය 24 හදිසි සේවය',
    'chrome.emergency_call' => 'හදිසි ඇමතුම',
    'footer.call_us'        => 'අපට කතා කරන්න',
    'footer.phone_main'     => 'චැනල් කිරීම සහ විමසීම්',
    'footer.phone_lab'      => 'රසායනාගාරය',
    'footer.whatsapp'       => 'WhatsApp',
    'footer.email'          => 'ඊමේල්',
    'footer.find_us'        => 'අප වෙත පැමිණෙන්න',
    'footer.directions'     => 'යන මාර්ගය බලන්න',
    'footer.hours'          => 'විවෘත වේලාවන්',
    'footer.patients'       => 'රෝගීන් සඳහා',
    'footer.hospital'       => 'රෝහල',
    'footer.iht'            => '{academy}, {hospital} හි හෙදියන්, රැකබලා ගන්නන් සහ සෞඛ්‍ය සේවකයින් පුහුණු කරයි.',
    'footer.iht_link'       => '{short} පාඨමාලා බලන්න',
    'footer.doctor_sign_in' => 'වෛද්‍ය පිවිසුම',
    'footer.staff_sign_in'  => 'කාර්ය මණ්ඩල පිවිසුම',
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

<?php
require __DIR__ . '/includes/functions.php';

// Only a plain page of this site ("doctors.php?lang=si"): anything with a scheme, a slash or a backslash at the start goes home
$back = input_str($_POST, 'back');
if (!preg_match('/^[a-z0-9_-]+\.php(\?[A-Za-z0-9_=&%.-]*)?$/iD', $back)) $back = 'index.php';
if (!is_post()) redirect($back);
verify_csrf();

$key = 'cb:' . client_ip();
$phone = normalize_phone(input_str($_POST, 'phone'));
$name = trim(mb_substr(input_str($_POST, 'name'), 0, 120));
if (login_blocked($key)) {
    flash('error', t_phone('callback.err_rate', setting('phone')));
} else {
    login_failed($key, false); // counts every submit, good or bad
    if (!valid_phone($phone)) {
        flash('error', t('form.err_phone'));
    } else {
        db()->prepare('INSERT INTO enquiries (kind, name, phone, status, ip, created_at) VALUES (?,?,?,?,?,?)')
            ->execute(['callback', $name !== '' ? $name : $phone, $phone, 'new', client_ip(), date('Y-m-d H:i:s')]);
        notify_enquiry_sms('callback', $name !== '' ? $name : $phone, $phone);
        flash('success', t('callback.thanks', ['phone' => $phone]));
    }
}
redirect($back . '#callback');

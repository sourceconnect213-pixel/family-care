<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Pins the UI helpers: icon(), shield() (and the doctor_avatar() alias), step_indicator().
require __DIR__ . '/lib/harness.php';
require dirname(__DIR__) . '/includes/functions.php';

$saved = [];
$tmp = [];
on_test_exit(function () use (&$saved, &$tmp) {
    foreach ($saved as $n) delete_photo($n, 'doctors');
    foreach ($tmp as $f) @unlink($f);
});

/** Set the language for the next t() calls */
function ui_lang(string $lang): void
{
    $_GET = ['lang' => $lang];
    $_COOKIE = [];
    i18n_reset();
}

test('icon is decorative by default: inline svg hidden from screen readers', function () {
    $svg = icon('phone');
    assert_contains($svg, '<svg');
    assert_contains($svg, 'aria-hidden="true"');
    assert_not_contains($svg, 'role="img"');
    assert_not_contains($svg, 'aria-label');
});

test('icon with a label is an image with that name', function () {
    $svg = icon('phone', 'Call');
    assert_contains($svg, 'role="img"');
    assert_contains($svg, 'aria-label="Call"');
    assert_not_contains($svg, 'aria-hidden');
});

test('icon label is escaped', function () {
    assert_contains(icon('phone', 'Call "A&E" <now>'), 'aria-label="Call &quot;A&amp;E&quot; &lt;now&gt;"');
});

test('every icon in the set renders a stroke svg with its own class', function () {
    foreach (['calendar', 'phone', 'search', 'chevron', 'menu', 'close', 'check', 'clock', 'pin', 'alert', 'info'] as $name) {
        $svg = icon($name);
        assert_true(str_starts_with($svg, '<svg'), "$name starts with <svg");
        assert_contains($svg, 'class="icon icon--' . $name . '"');
        assert_contains($svg, 'stroke="currentColor"');
        assert_true((bool)preg_match('/<(path|rect|circle)\b/', $svg), "$name has a shape");
    }
});

test('an unknown icon name throws InvalidArgumentException', function () {
    $thrown = null;
    try {
        icon('rocket');
    } catch (Throwable $e) {
        $thrown = $e;
    }
    assert_true($thrown instanceof InvalidArgumentException, 'expected InvalidArgumentException, got ' . ($thrown ? get_class($thrown) : 'nothing'));
});

test('shield: photo wins, else the chosen cartoon, unknown falls back to coat', function () {
    $f = shield(['name' => 'Dr. Asha Fernando', 'avatar' => 'female']);
    assert_true((bool)preg_match('#<img src="[^"]*avatars/doctor-female\.webp" alt=""#', $f), 'female cartoon');
    assert_contains($f, 'shield--cartoon');
    assert_contains($f, 'class="shield shield--md');
    assert_contains(shield(['name' => 'x', 'avatar' => 'robot']), 'avatars/doctor-coat.webp');
    assert_contains(shield(['name' => 'x']), 'avatars/doctor-coat.webp');
    assert_not_contains($f, 'shield--initials');
    assert_not_contains($f, '>AF<');
});

test('shield sizes give shield--sm, shield--md, shield--lg; an unknown size throws', function () {
    $d = ['name' => 'Dr. Asha Fernando'];
    assert_contains(shield($d, 'sm'), 'class="shield shield--sm');
    assert_contains(shield($d, 'md'), 'class="shield shield--md');
    assert_contains(shield($d, 'lg'), 'class="shield shield--lg');
    $thrown = null;
    try {
        shield($d, 'xl');
    } catch (Throwable $e) {
        $thrown = $e;
    }
    assert_true($thrown instanceof InvalidArgumentException, 'unknown size throws InvalidArgumentException');
});

test('shield with a photo shows the 600 px card file with empty alt', function () use (&$saved, &$tmp) {
    $im = imagecreatetruecolor(800, 1000);
    imagefill($im, 0, 0, imagecolorallocate($im, 30, 60, 120));
    $f = tempnam(sys_get_temp_dir(), 'fc-ui-') . '.jpg';
    $tmp[] = $f;
    imagejpeg($im, $f);
    [$name, $err] = save_photo(['name' => 'doc.jpg', 'tmp_name' => $f, 'error' => UPLOAD_ERR_OK, 'size' => filesize($f)], 'doctors', null, 800);
    assert_same(null, $err);
    $saved[] = $name;
    $html = shield(['name' => 'Dr. Asha Fernando', 'photo' => $name], 'lg');
    assert_contains($html, 'class="shield shield--lg');
    assert_contains($html, '<img src="' . e(photo_url($name, 'doctors', true)) . '" alt=""');
    assert_true(str_contains($html, '_600.jpg'), 'uses the card-size file');
    assert_not_contains($html, '>AF<');
});

test('shield falls back to the cartoon when the photo file is missing', function () {
    $html = shield(['name' => 'Dr. Asha Fernando', 'photo' => str_repeat('ab', 10) . '.jpg']);
    assert_contains($html, 'shield--cartoon');
    assert_not_contains($html, 'shield--photo');
});

test('doctor_avatar is a thin alias of shield', function () {
    $d = ['name' => 'Dr. Asha Fernando', 'photo' => null];
    assert_same(shield($d, 'md'), doctor_avatar($d));
    assert_same(shield($d, 'lg'), doctor_avatar($d, 'shield--lg'));
});

test('step_indicator(2): three steps, exactly one aria-current="step", on step 2', function () {
    ui_lang('en');
    $html = step_indicator(2);
    assert_same(3, substr_count($html, '<li'));
    assert_same(1, substr_count($html, 'aria-current="step"'));
    assert_true((bool)preg_match('/<li[^>]*aria-current="step"[^>]*>.*?Your details/s', $html), 'step 2 is current');
    assert_contains($html, 'Choose a time');
    assert_contains($html, 'Confirm');
    assert_true(str_starts_with($html, '<ol class="steps"'), 'an ordered list');
});

test('step_indicator marks earlier steps done and keeps the order', function () {
    ui_lang('en');
    $html = step_indicator(3);
    assert_same(2, substr_count($html, 'is-done'));
    $a = strpos($html, 'Choose a time');
    $b = strpos($html, 'Your details');
    $c = strpos($html, 'Confirm');
    assert_true($a < $b && $b < $c, 'steps in order');
    assert_same(0, substr_count(step_indicator(1), 'is-done'));
});

test('step_indicator outside 1-3 throws', function () {
    foreach ([0, 4] as $n) {
        $thrown = null;
        try {
            step_indicator($n);
        } catch (Throwable $e) {
            $thrown = $e;
        }
        assert_true($thrown instanceof InvalidArgumentException, "step $n throws InvalidArgumentException");
    }
});

test('step_indicator in Sinhala uses the Sinhala step names', function () {
    ui_lang('si');
    $html = step_indicator(1);
    assert_contains($html, 'වේලාව තෝරන්න');
    assert_contains($html, 'ඔබේ විස්තර');
    assert_contains($html, 'තහවුරු කරන්න');
    ui_lang('en');
});

test('the step keys exist in both catalogues', function () {
    $en = require dirname(__DIR__) . '/includes/lang/en.php';
    $si = require dirname(__DIR__) . '/includes/lang/si.php';
    assert_same(['Choose a time', 'Your details', 'Confirm'], [$en['book.step1'] ?? null, $en['book.step2'] ?? null, $en['book.step3'] ?? null]);
    assert_same(['වේලාව තෝරන්න', 'ඔබේ විස්තර', 'තහවුරු කරන්න'], [$si['book.step1'] ?? null, $si['book.step2'] ?? null, $si['book.step3'] ?? null]);
});

<?php
/**
 * Doctor profile (spec §6): a mist band (.doc-hero) with shield, name, specialty, qualifications and the fee line; Book, Call to book and Directions; the next sessions as day rows (date chips)
 * that link to book.php?doctor=ID&date=Y-m-d (14 days, then "See more dates" = ?more=1 up to the booking window);
 * weekly times; About. Walk-in doctors get duty times and "No booking needed" instead of chips.
 * A date that is full, on leave or closed stays in the row as a disabled chip (not a link) with its state, so a
 * patient sees why the day cannot be booked instead of wondering whether it is missing.
 * Works with JavaScript off: it is plain links.
 */
require __DIR__ . '/includes/functions.php';

$doc = get_doctor((int)($_GET['id'] ?? 0));
if (!$doc) {
    [$nfTitle, $nfText, $nfLink, $nfLinkText] = [t('doctor.not_found'), t('doctor.not_found_text'), base_url('doctors.php'), t('home.all_doctors')];
    require __DIR__ . '/includes/not_found.php';
}
const DOCTOR_CHIPS = 14;
$id = (int)$doc['id'];
$schedules = doctor_schedules($id);
$walkin = $doc['booking_mode'] === 'walkin';
$apptOnly = $doc['booking_mode'] === 'appointment'; // patients call or WhatsApp; reception gives the number
$more = ($_GET['more'] ?? '') === '1';
$specialty = $doc['specialty_id'] ? get_specialty((int)$doc['specialty_id']) : null;
$specName = $specialty ? spec_name($specialty) : '';
$phone = (string)setting('phone');
$daysAhead = (int)setting('booking_days_ahead', '30');
$dutyNow = $walkin && array_filter(on_duty_now(), fn($r) => (int)$r['schedule']['doctor_id'] === $id);

/** "9.00 am – 12.00 pm", with "(next morning)" for night duty, in the current language */
$range = fn(array $s): string => fmt_time($s['start_time']) . ' – ' . fmt_time($s['end_time']) . (is_overnight($s) ? ' ' . t('doctor.next_morning') : '');

// One chip per date. Open if any session that day is open; otherwise the state that explains why not.
$chips = [];
if (!$walkin && !$apptOnly && $schedules) {
    foreach (upcoming_sessions($id) as $date => $rows) {
        $open = array_values(array_filter($rows, fn($r) => $r['state'] === 'open'));
        if ($open) {
            $chips[] = ['date' => $date, 'state' => 'open', 'sub' => count($open) > 1 ? tn('doctor.sessions', count($open)) : fmt_time($open[0]['schedule']['start_time'])];
            continue;
        }
        $states = array_column($rows, 'state');
        $why = in_array('full', $states, true) ? 'full' : (in_array('closed', $states, true) ? 'closed' : 'leave');
        $chips[] = ['date' => $date, 'state' => $why, 'sub' => t(['full' => 'status.full', 'closed' => 'status.closed', 'leave' => 'board.not_in'][$why])];
    }
}
$shownChips = $more ? $chips : array_slice($chips, 0, DOCTOR_CHIPS);
$hasMore = count($chips) > count($shownChips);

// Weekly timings: one row per weekday, its sessions side by side
$byDay = [];
foreach ($schedules as $s) $byDay[(int)$s['weekday']][] = $s;
$services = doctor_lines($doc['services'] ?? '');
$education = doctor_lines($doc['education'] ?? '');
$hasBio = trim((string)$doc['bio']) !== '';
$faqs = doctor_faqs($id);
$docReviews = testimonials($id);
$sections = array_filter([
    'timings' => $schedules ? t('doctor.sec_timings') : null,
    'about' => $hasBio ? t('doctor.about') : null,
    'services' => $services ? t('doctor.sec_services') : null,
    'education' => $education ? t('doctor.sec_education') : null,
    'faq' => $faqs ? t('doctor.sec_faq') : null,
    'reviews' => $docReviews ? t('home.reviews_title') : null,
]);

$firstOpen = current(array_filter($chips, fn($c) => $c['state'] === 'open')) ?: null;
$address = trim(setting('address'));
$directions = $address !== '' ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($address) : web_url(setting('map_url'));

$pageTitle = $doc['name'];
$active = 'doctors';
require __DIR__ . '/includes/header.php';
?>
<section class="section section--mist doc-hero" aria-labelledby="doctor-name">
  <div class="wrap">
    <?= breadcrumbs(array_values(array_filter([
        [t('nav.home'), 'index.php'], [t('nav.doctors'), 'doctors.php'],
        $specialty ? [$specName, $walkin ? 'opd.php' : 'specialty.php?id=' . (int)$specialty['id']] : null,
        [$doc['name']],
    ]))) ?>
    <div class="doc-hero__row">
      <?= shield($doc, 'lg') ?>
      <div class="doc-hero__body">
        <h1 id="doctor-name"><?= e($doc['name']) ?><?php if (trim((string)$doc['reg_no']) !== ''): ?> <span class="verified" title="<?= e(t('doctor.verified')) ?>"><?= icon('check') ?><span class="sr-only"><?= e(t('doctor.verified')) ?></span></span><?php endif; ?></h1>
        <?php if (trim((string)($doc['title'] ?? '')) !== ''): ?><p class="doc-hero__post"><?= e($doc['title']) ?></p><?php endif; ?>
        <?php if ($specName !== ''): ?><p class="doc-hero__spec"><?= e($specName) ?></p><?php endif; ?>
        <?php if (trim((string)$doc['qualifications']) !== ''): ?><p class="doc-hero__qual"><?= e($doc['qualifications']) ?></p><?php endif; ?>
        <?php if ((int)$doc['experience_years'] > 0): ?><p class="doc-hero__qual"><?= e(tn('doctor.experience', (int)$doc['experience_years'])) ?></p><?php endif; ?>
        <?php if (trim((string)$doc['reg_no']) !== ''): ?><p class="doc-hero__qual"><?= e(t('doctor.reg_no', ['no' => $doc['reg_no']])) ?></p><?php endif; ?>
        <?php if ($walkin): ?>
          <p class="doc-hero__fee"><?= e(t('doctors.walk_in')) ?><?php if ($dutyNow): ?> <span class="doc-hero__now"><span class="pulse" aria-hidden="true"></span><?= e(t('status.on_duty')) ?></span><?php endif; ?></p>
        <?php elseif ((float)$doc['fee'] > 0): ?>
          <p class="doc-hero__fee"><?= e(t('doctor.fee', ['fee' => fmt_price((float)$doc['fee'])])) ?> <span><?= e(t('doctor.charge', ['charge' => fmt_price((float)setting('hospital_fee'))])) ?></span></p>
        <?php else: ?>
          <p class="doc-hero__fee"><?= e(t('doctor.fee_ask')) ?></p>
        <?php endif; ?>
        <div class="doc-hero__actions">
          <?php if ($firstOpen): ?><a class="btn btn--red" href="<?= e(base_url('book.php?doctor=' . $id . '&date=' . $firstOpen['date'])) ?>"><?= e(t('home.book')) ?></a><?php endif; ?>
          <?php if ($phone !== ''): ?><a class="btn btn--line" href="<?= e(tel($phone)) ?>" aria-label="<?= e(t('home.call_label', ['doctor' => $doc['name'], 'phone' => $phone])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a><?php endif; ?>
          <?php if ($directions !== ''): ?><a class="btn btn--line" href="<?= e($directions) ?>" target="_blank" rel="noopener"><?= icon('pin') ?><?= e(t('footer.directions')) ?></a><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if (count($sections) >= 2): ?>
<nav class="doc-sections" aria-label="<?= e(t('doctor.sections')) ?>">
  <div class="wrap">
    <?php foreach ($sections as $k => $label): ?><a href="#<?= $k ?>"><?= e($label) ?></a><?php endforeach; ?>
  </div>
</nav>
<?php endif; ?>

<section class="section doctor-book" aria-labelledby="doctor-book-title">
  <div class="wrap">
  <?php if ($walkin): ?>
    <h2 id="doctor-book-title"><?= e(t('doctor.walk_in_title')) ?></h2>
    <p class="doctor-book__hint"><?= e(t('doctor.walk_in_text')) ?></p>
    <a class="btn btn--line" href="<?= e(base_url('opd.php')) ?>"><?= e(t('doctor.walk_in_link')) ?></a>
  <?php else: ?>
    <h2 id="doctor-book-title"><?= e(t($chips ? 'doctor.dates_title' : 'home.call_to_book')) ?></h2>
    <?php if ($apptOnly): ?>
      <p class="doctor-book__hint"><?= e(t_phone('book.err_appointment', $phone)) ?></p>
      <?php if ($phone !== ''): ?><a class="btn btn--red" href="<?= e(tel($phone)) ?>" aria-label="<?= e(t('home.call_label', ['doctor' => $doc['name'], 'phone' => $phone])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a><?php endif; ?>
      <?php if (($wa = sms_number(setting('whatsapp'))) !== null): ?><a class="btn btn--line" href="https://wa.me/<?= e($wa) ?>" rel="noopener"><?= icon('chat') ?><?= e(t('chrome.whatsapp_short')) ?> <?= e(setting('whatsapp')) ?></a><?php endif; ?>
    <?php elseif (!$schedules): ?>
      <p class="doctor-book__hint"><?= e(t('doctor.no_times', ['doctor' => $doc['name']])) ?><?php if ($phone !== ''): ?> <?= e(t('doctor.call_us', ['phone' => $phone])) ?><?php endif; ?></p>
      <?php if ($phone !== ''): ?><a class="btn btn--red" href="<?= e(tel($phone)) ?>" aria-label="<?= e(t('home.call_label', ['doctor' => $doc['name'], 'phone' => $phone])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a><?php endif; ?>
    <?php elseif (!$chips): ?>
      <p class="doctor-book__hint"><?= e(t('doctor.no_open', ['n' => $daysAhead])) ?><?php if ($phone !== ''): ?> <?= e(t('doctor.call_us', ['phone' => $phone])) ?><?php endif; ?></p>
      <?php if ($phone !== ''): ?><a class="btn btn--red" href="<?= e(tel($phone)) ?>" aria-label="<?= e(t('home.call_label', ['doctor' => $doc['name'], 'phone' => $phone])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a><?php endif; ?>
    <?php else: ?>
      <p class="doctor-book__hint"><?= e(t('doctor.dates_hint')) ?></p>
      <ul class="date-chips date-chips--rows" id="dates">
        <?php foreach ($shownChips as $c):
            $date = $c['date'];
            $top = $date === date('Y-m-d') ? t('status.today') : ($date === date('Y-m-d', strtotime('tomorrow')) ? t('status.tomorrow') : fmt_date($date, 'D'));
            $long = fmt_date($date, 'l j F');
            // The chip's name is its visible text ("Tue 1 Dec 4.00 pm"), so voice control finds it by what it shows (WCAG 2.5.3)
            $inner = '<span class="date-chip__top">' . e($top) . '</span> <span class="date-chip__day">' . e(fmt_date($date, 'j M')) . '</span> <span class="date-chip__sub">' . e($c['sub']) . '</span>'; ?>
          <li>
          <?php if ($c['state'] === 'open'): ?>
            <a class="chip date-chip" href="<?= e(base_url('book.php?doctor=' . $id . '&date=' . $date)) ?>"><?= $inner ?> <span class="date-chip__book"><?= e(t('home.book')) ?></span></a>
          <?php else: ?>
            <span class="chip date-chip is-off" aria-disabled="true" role="group" aria-label="<?= e(t('doctor.chip_off_label', ['date' => $long, 'state' => $c['sub']])) ?>"><?= $inner ?></span>
          <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($hasMore): ?>
        <a class="btn btn--line" href="<?= e(base_url('doctor.php?id=' . $id . '&more=1')) ?>#dates"><?= e(t('doctor.more')) ?></a>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</section>

<section class="section doctor-details">
  <div class="wrap doctor-details__grid">
    <div class="doctor-times" id="timings">
      <h2><?= e(t($walkin ? 'doctor.duty' : 'doctor.weekly')) ?></h2>
      <?php if (!$schedules): ?>
        <p class="doctor-times__none"><?= e(t_phone('doctor.times_unlisted', setting('phone'))) ?></p>
      <?php else: ?>
        <table class="mini-table">
          <tbody>
          <?php foreach ($byDay as $wd => $rows): $rooms = array_unique(array_filter(array_map(fn($s) => trim((string)$s['room']), $rows))); ?>
            <tr>
              <th scope="row"><?= e(t('day_' . $wd)) ?></th>
              <td><?= e(implode(', ', array_map($range, $rows))) ?><?= $rooms ? '<small>' . e(implode(', ', $rooms)) . '</small>' : '' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php if ($hasBio): ?>
      <div class="doctor-about" id="about">
        <h2><?= e(t('doctor.about')) ?></h2>
        <div class="prose"><p><?= nl2br(e($doc['bio'])) ?></p></div>
      </div>
    <?php endif; ?>
    <?php if ($services): ?>
      <div class="doctor-services" id="services">
        <h2><?= e(t('doctor.sec_services')) ?></h2>
        <ul class="chips doc-chips"><?php foreach ($services as $l): ?><li class="chip"><?= e($l) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>
    <?php if ($education): ?>
      <div class="doctor-education" id="education">
        <h2><?= e(t('doctor.sec_education')) ?></h2>
        <ul class="doc-list"><?php foreach ($education as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>
    <?php if ($faqs): ?>
      <div class="doctor-faq" id="faq">
        <h2><?= e(t('doctor.sec_faq')) ?></h2>
        <?php foreach ($faqs as $f): ?>
          <details class="faq"><summary><?= e($f['question']) ?></summary><div class="prose"><p><?= nl2br(e($f['answer'])) ?></p></div></details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($docReviews): ?>
      <div class="doctor-reviews" id="reviews">
        <h2><?= e(t('home.reviews_title')) ?></h2>
        <?php foreach ($docReviews as $r): ?>
          <blockquote class="doctor-review"><p><?= e($r['quote']) ?></p><footer><strong><?= e($r['name']) ?></strong><?= $r['detail'] ? ', ' . e($r['detail']) : '' ?></footer></blockquote>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

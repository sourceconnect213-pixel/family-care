<?php
/**
 * One doctor in the directory (doctors.php; spec §6). Expects $d, a doctors() row. Optional, to avoid repeat queries:
 * $dcSpecs (specialties by id) and $dcToday (ids of the doctors available today, from doctors_available_today()), $dcHidden (true: the card is
 * on the page but hidden because it does not match the filters), $dcNow (the clock for today's state; default time()),
 * $dcNextSession (the next open session, for tests; default next_open_session()), $dcCard (true: the home carousel card, a large
 * avatar over the text, not the directory card).
 * A card (.doc-card; the home carousel passes $dcCard): shield, name and specialty, today's state (a dot plus words, doctor_today_state()), the action.
 * The card carries data-name, data-spec, data-specialty, data-today, data-days (offsets 0-6 with an open session, from $dcDays) and data-exp for the page's JavaScript filter, which applies the
 * same rules as filter_doctors(). Channelling: next session and a red Book link, or "Call to book" when there is none.
 * OPD (walk-in): "Walk in to the OPD" and a link to the duty times.
 */
/** @var array $d */
$dcSpecs ??= array_column(specialties(), null, 'id');
$dcToday ??= doctors_available_today();
$dcHidden ??= false;
$dcCard ??= false;
$dcNow ??= time();
$dcId = (int)$d['id'];
$dcSpec = isset($dcSpecs[$d['specialty_id']]) ? spec_name($dcSpecs[$d['specialty_id']]) : '';
$dcWalkIn = ($d['booking_mode'] ?? 'channel') === 'walkin';
$dcApptOnly = ($d['booking_mode'] ?? 'channel') === 'appointment'; // reception books these: no online Book button
$dcNext = $dcWalkIn || $dcApptOnly ? null : ($dcNextSession ?? next_open_session($dcId));
$dcProfile = base_url('doctor.php?id=' . $dcId);
$dcState = doctor_today_state($dcId, $dcNow);
$dcStateText = match ($dcState['state'] ?? null) {
    'seen' => t('doctors.today_seen', ['n' => $dcState['n']]),
    'starts' => t('doctors.today_starts', ['time' => fmt_time($dcState['time'])]),
    'full' => t('doctors.today_full'),
    'in_session' => t('board.in_session'),
    default => '',
};
// "Starts 6.00 pm" already says it: no "Next: today, 6.00 pm" under it. A later day, or a later session today, still shows.
$dcNextSoon = $dcNext && strtotime($dcNext['date']) <= strtotime('today +14 days', $dcNow); // no "Next:" line for a session more than a fortnight away
$dcNextSaid = ($dcState['state'] ?? null) === 'starts' && $dcNext && $dcNext['date'] === date('Y-m-d', $dcNow)
    && substr($dcNext['schedule']['start_time'], 0, 5) === $dcState['time'];
?>
<li class="doc-tile <?= $dcCard ? 'doc-tile--card' : 'doc-card' ?>" data-name="<?= e($d['name']) ?>" data-spec="<?= e($dcSpec) ?>" data-specialty="<?= (int)$d['specialty_id'] ?>" data-today="<?= isset($dcToday[$dcId]) ? '1' : '0' ?>"<?= isset($dcDays) ? ' data-days="' . e(implode(' ', $dcDays)) . '"' : '' ?> data-exp="<?= (int)$d['experience_years'] > 0 ? (int)$d['experience_years'] : '' ?>"<?= $dcHidden ? ' hidden' : '' ?>>
  <?= shield($d, $dcCard ? 'lg' : 'md') ?>
  <div class="doc-tile__body">
    <h3 class="doc-tile__name"><a href="<?= e($dcProfile) ?>"><?= e($d['name']) ?></a></h3>
    <?php if (trim((string)($d['title'] ?? '')) !== ''): ?><p class="doc-tile__post"><?= e($d['title']) ?></p><?php endif; ?>
    <?php if ($dcSpec !== ''): ?><p class="doc-tile__spec"><?= e($dcSpec) ?></p><?php endif; ?>
    <?php if (!$dcCard && trim((string)$d['qualifications']) !== ''): ?><p class="doc-card__qual"><?= e($d['qualifications']) ?></p><?php endif; ?>
    <?php if (!$dcCard && (int)($d['experience_years'] ?? 0) > 0): ?><p class="doc-card__qual"><?= e(tn('doctor.experience', (int)$d['experience_years'])) ?></p><?php endif; ?>
    <?php if (!$dcCard && (float)($d['fee'] ?? 0) > 0): ?><p class="doc-card__qual"><?= e(t('doctors.fee_line', ['fee' => fmt_price((float)$d['fee'])])) ?></p><?php endif; ?>
    <?php if ($dcStateText !== ''): ?><p class="doc-tile__today today today--<?= e($dcState['state']) ?>"><span class="today__dot" aria-hidden="true"></span><?= e($dcStateText) ?></p><?php endif; ?>
    <?php if ($dcWalkIn): ?>
      <p class="doc-tile__next"><?= e(t('doctors.walk_in')) ?></p>
    <?php elseif ($dcApptOnly): ?>
      <p class="doc-tile__next"><?= e(t('doctors.appt_only')) ?></p>
    <?php elseif ($dcNextSoon && !$dcNextSaid): ?>
      <p class="doc-tile__next"><?= e(t('home.next', ['when' => session_when($dcNext, $dcNow)])) ?></p>
    <?php endif; ?>
  </div>
  <?php if ($dcWalkIn): ?>
    <a class="btn btn--line doc-tile__action" href="<?= e($dcProfile) ?>" aria-label="<?= e(t('doctors.duty_label', ['doctor' => $d['name']])) ?>"><?= e(t('doctors.duty_times')) ?></a>
  <?php elseif ($dcNext): ?>
    <a class="btn btn--red doc-tile__action" href="<?= e(base_url('book.php?schedule=' . (int)$dcNext['schedule']['id'] . '&date=' . $dcNext['date'])) ?>"
       aria-label="<?= e(t('home.book_label', ['doctor' => $d['name'], 'when' => session_when($dcNext, $dcNow)])) ?>"><?= e(t('home.book')) ?></a>
  <?php elseif (setting('phone') !== ''): ?>
    <a class="btn btn--line doc-tile__action" href="<?= e(tel(setting('phone'))) ?>"
       aria-label="<?= e(t('home.call_label', ['doctor' => $d['name'], 'phone' => setting('phone')])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a>
  <?php endif; ?>
</li>

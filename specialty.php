<?php
/**
 * A department page (spec §6): banner, then for the walk-in OPD the "on duty now" card and the weekly roster (today first
 * on phones), the intro, what the department offers, its doctors (the directory's cards) and a contact card.
 * opd.php sets $specialtyId and includes this file, so the OPD page is the department page of the walk-in specialty;
 * specialty.php?id= works for every department. This file declares no functions (it can be included).
 * Works without JavaScript: it is all server-rendered links.
 */
require_once __DIR__ . '/includes/functions.php';

$spec = isset($specialtyId) ? get_specialty($specialtyId) : get_specialty((int)($_GET['id'] ?? 0));
$docs = $spec ? doctors((int)$spec['id']) : [];
if (!$spec || !$docs) {
    [$nfTitle, $nfText, $nfLink, $nfLinkText] = [t('dept.not_found'), t_phone('dept.not_found_text', setting('phone')), base_url('services.php'), t('dept.see_services')];
    require __DIR__ . '/includes/not_found.php';
}
$now = page_now();
$specId = (int)$spec['id'];
$specName = spec_name($spec);
$isOpd = $specId === opd_specialty_id();
$walkin = array_values(array_filter($docs, fn($d) => $d['booking_mode'] === 'walkin'));
$channel = array_values(array_filter($docs, fn($d) => $d['booking_mode'] !== 'walkin'));
$walkinIds = array_map(fn($d) => (int)$d['id'], $walkin);
$onDuty = $walkin ? array_values(array_filter(on_duty_now('walkin', $now), fn($r) => in_array((int)$r['schedule']['doctor_id'], $walkinIds, true))) : [];
$onDutyIds = array_map('intval', array_column(array_column($onDuty, 'schedule'), 'id'));
$walkinById = array_column($walkin, null, 'id');
$roster = $walkin ? duty_roster($specId) : [];
$todayW = (int)date('w', $now);
$highlights = lines($spec['highlights']);
$bannerImg = photo_img($spec['image'], 'site', '', '100vw', eager: true); // decorative: the heading says what the page is about; '' when there is no photo
$phone = trim((string)$spec['phone']) !== '' ? $spec['phone'] : setting('phone');
$hospital = setting('hospital_name');
$title = $isOpd ? t('opd.title') : $specName;

// Specialties and who is around today, once for every doctor card (includes/doctor_card.php)
$dcSpecs = array_column(specialties(), null, 'id');
$dcToday = doctors_available_today($now);

$pageTitle = $isOpd ? t('opd.crumb') : $specName;
$active = $isOpd ? 'opd' : 'services';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner <?= $bannerImg !== '' ? 'dept-banner--photo section--night' : 'dept-banner--plain section--mist' ?>">
  <?php if ($bannerImg !== ''): ?><?= $bannerImg ?><span class="dept-banner__shade" aria-hidden="true"></span><?php endif; ?>
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.services'), 'services.php'], [$isOpd ? t('opd.crumb') : $specName]]) ?>
    <h1><?= e($title) ?></h1>
    <?php if (trim((string)$spec['description']) !== ''): ?><p class="lead"><?= e($spec['description']) ?></p><?php endif; ?>
  </div>
</header>

<?php if ($walkin): ?>
<section class="section section--mist opd-top" aria-label="<?= e(t('opd.on_duty')) ?>">
  <div class="wrap opd-top__grid">
    <?php if ($onDuty): ?>
      <section class="card duty-card is-on" aria-labelledby="duty-title">
        <h2 id="duty-title"><span class="pulse" aria-hidden="true"></span><?= e(t('opd.on_duty')) ?></h2>
        <ul class="duty-card__list">
          <?php foreach ($onDuty as $r): $s = $r['schedule']; ?>
            <li class="duty-card__doc">
              <?= shield(['name' => $s['doctor_name'], 'photo' => $walkinById[$s['doctor_id']]['photo'] ?? null, 'avatar' => $walkinById[$s['doctor_id']]['avatar'] ?? null], 'sm') ?>
              <span class="duty-card__who">
                <a class="duty-card__name" href="<?= e(base_url('doctor.php?id=' . (int)$s['doctor_id'])) ?>"><?= e($s['doctor_name']) ?></a>
                <span class="duty-card__until"><?= e(t(is_overnight($s) ? 'opd.night_until' : 'opd.until', ['time' => fmt_time($s['end_time'])])) ?></span>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php else: $next = next_duty('walkin', $now); ?>
      <section class="card duty-card is-off" aria-labelledby="duty-title">
        <h2 id="duty-title"><?= icon('clock') ?><?= e(t('opd.none')) ?></h2>
        <?php if ($next): $nextToday = $next['date'] === date('Y-m-d', $now); ?>
          <p class="duty-card__next"><?= e(t($nextToday ? 'opd.next' : 'opd.next_day', ['doctor' => $next['schedule']['doctor_name'], 'time' => fmt_time($next['schedule']['start_time']), 'day' => fmt_date($next['date'], 'l')])) ?></p>
        <?php endif; ?>
        <?php if (setting('emergency_phone') !== ''): ?><a class="btn btn--line btn--red" href="<?= e(tel(setting('emergency_phone'))) ?>"><?= icon('phone') ?><?= e(t('opd.emergency', ['phone' => setting('emergency_phone')])) ?></a><?php endif; ?>
      </section>
    <?php endif; ?>
    <section class="card counter-card" aria-labelledby="counter-title">
      <h2 id="counter-title"><?= icon('check') ?><?= e(t('doctor.walk_in_title')) ?></h2>
      <p><?= e(trim((string)$spec['location']) !== '' ? t('opd.counter_at', ['where' => $spec['location']]) : t('opd.counter')) ?></p>
    </section>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="wrap dept-layout">
    <div class="dept-main">
      <?php if ($walkin): ?>
        <section class="dept-block" aria-labelledby="roster-title">
          <h2 id="roster-title"><?= e(t('opd.roster')) ?></h2>
          <ol class="roster" aria-label="<?= e(t('opd.roster_label')) ?>">
            <?php foreach ($roster as $w => $shifts): $offset = ($w - $todayW + 7) % 7; $isToday = $offset === 0; ?>
              <li class="roster__day<?= $isToday ? ' is-today' : '' ?>" data-today="<?= $offset ?>" style="--pos: <?= $offset ?>">
                <h3 class="roster__name"><?= e(t('day_' . $w)) ?><?= $isToday ? ' <span class="roster__tag">' . e(t('status.today')) . '</span>' : '' ?></h3>
                <?php if (!$shifts): ?>
                  <p class="roster__empty"><?= e(t_phone('opd.empty_day', setting('phone'))) ?></p>
                <?php else: ?>
                  <ul class="roster__shifts">
                    <?php foreach ($shifts as $s): ?>
                      <li class="shift<?= is_overnight($s) ? ' shift--night' : '' ?>">
                        <span class="shift__time"><?= e(session_range($s)) ?></span>
                        <a class="shift__doc" href="<?= e(base_url('doctor.php?id=' . (int)$s['doctor_id'])) ?>"><?= e($s['doctor_name']) ?></a>
                        <?php if (in_array((int)$s['id'], $onDutyIds, true)): ?><span class="board__tag board__tag--now"><?= e(t('opd.on_duty_tag')) ?></span><?php endif; ?>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>
      <?php endif; ?>

      <?php if (trim((string)$spec['intro']) !== ''): ?><div class="prose dept-block"><?= paragraphs($spec['intro']) ?></div><?php endif; ?>

      <?php if ($highlights): ?>
        <section class="dept-block" aria-labelledby="offer-title">
          <h2 id="offer-title"><?= e(t('dept.offer')) ?></h2>
          <ul class="offer-list">
            <?php foreach ($highlights as $h): ?><li><?= icon('check') ?><span><?= e($h) ?></span></li><?php endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>

      <?php foreach ([[$walkin, 'opd.doctors'], [$channel, $walkin ? 'dept.specialists' : 'dept.doctors']] as [$group, $key]): if (!$group) continue; ?>
        <section class="dept-block" aria-labelledby="<?= e($key) ?>-title">
          <h2 id="<?= e($key) ?>-title"><?= e(t($key)) ?></h2>
          <ul class="dir-grid dept-docs">
            <?php foreach ($group as $d) include __DIR__ . '/includes/doctor_card.php'; ?>
          </ul>
        </section>
      <?php endforeach; ?>
    </div>

    <?php $hasRows = trim((string)$phone) !== '' || trim((string)$spec['hours']) !== '' || trim((string)$spec['location']) !== '' || setting('emergency_phone') !== ''; ?>
    <?php if ($hasRows || $channel): ?>
    <aside class="card contact-card"<?= $hasRows ? ' aria-labelledby="contact-title"' : '' ?>>
      <?php if ($hasRows): ?>
      <h2 id="contact-title"><?= e(t('dept.contact')) ?></h2>
      <dl>
        <?php if (trim((string)$phone) !== ''): ?><div><dt><?= e(t('dept.phone')) ?></dt><dd><a href="<?= e(tel($phone)) ?>"><?= e($phone) ?></a></dd></div><?php endif; ?>
        <?php if (trim((string)$spec['hours']) !== ''): ?><div><dt><?= e(t('dept.hours')) ?></dt><dd><?= nl2br(e($spec['hours'])) ?></dd></div><?php endif; ?>
        <?php if (trim((string)$spec['location']) !== ''): ?><div><dt><?= e(t('dept.where')) ?></dt><dd><?= e(t('dept.where_at', ['place' => $spec['location'], 'hospital' => $hospital])) ?></dd></div><?php endif; ?>
        <?php if (setting('emergency_phone') !== ''): ?><div><dt><?= e(t('dept.emergency')) ?></dt><dd><a href="<?= e(tel(setting('emergency_phone'))) ?>"><?= e(setting('emergency_phone')) ?></a></dd></div><?php endif; ?>
      </dl>
      <?php endif; ?>
      <?php if ($channel): ?><a class="btn btn--line" href="<?= e(base_url('doctors.php?specialty=' . $specId)) ?>"><?= e(t('dept.all_times')) ?></a><?php endif; ?>
    </aside>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

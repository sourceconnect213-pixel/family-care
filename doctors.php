<?php
/**
 * Doctors directory (spec §6): a search box, specialty chips and "Available today", then a row for every doctor.
 * The filters are plain links and a GET form, so finding a doctor works without JavaScript; assets/js/site.js
 * filters the cards as you type with the same rules as filter_doctors() and updates the live count.
 * Every doctor's card is on the page; the ones that do not match the filters are hidden.
 * Parameters (kept for shared links): specialty (id), q, today=1.
 */
require __DIR__ . '/includes/functions.php';

$specId = (int)($_GET['specialty'] ?? 0) ?: null;
$q = trim(input_str($_GET, 'q'));
$today = ($_GET['today'] ?? '') === '1';
$now = time();

$specs = specialties_in_use();
$specsById = array_column(specialties(), null, 'id');
$availableToday = doctors_available_today($now);
$all = doctors();
$list = filter_doctors($all, $q, $specId, $today, $now);
$shown = array_column($list, null, 'id'); // every doctor is on the page; the ones that do not match are hidden, so the JavaScript filter can show them again

/** doctors.php with the given filters (empty ones left out) */
$dirUrl = function (?int $specialty, bool $withToday) use ($q): string {
    $query = array_filter(['specialty' => $specialty ?: null, 'q' => $q !== '' ? $q : null, 'today' => $withToday ? '1' : null], fn($v) => $v !== null);
    return base_url('doctors.php') . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
};

$pageTitle = t('nav.doctors');
$active = 'doctors';
require __DIR__ . '/includes/header.php';
?>
<section class="section dir" aria-labelledby="dir-title">
  <div class="wrap">
    <h1 id="dir-title"><?= e(t('doctors.title')) ?></h1>
    <p class="lead"><?= e(t_phone('doctors.lead', setting('phone'))) ?></p>

    <form class="home-search dir-search" id="doctors-form" action="<?= e(base_url('doctors.php')) ?>" method="get" role="search">
      <label class="sr-only" for="dir-q"><?= e(t('doctors.search_label')) ?></label>
      <?= icon('search') ?>
      <input id="dir-q" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('doctors.search_hint')) ?>" autocomplete="off" enterkeyhint="search">
      <?php if ($specId): ?><input type="hidden" name="specialty" value="<?= $specId ?>"><?php endif; ?>
      <?php if ($today): ?><input type="hidden" name="today" value="1"><?php endif; ?>
      <button class="btn" type="submit"><?= e(t('doctors.search')) ?></button>
    </form>

    <nav class="dir-filters" aria-label="<?= e(t('doctors.filters')) ?>">
      <ul class="chips dir-filters__today">
        <li><a class="chip" href="<?= e($dirUrl($specId, !$today)) ?>" data-chip="today"<?= $today ? ' aria-current="true"' : '' ?>><?= e(t('doctors.today')) ?></a></li>
      </ul>
      <ul class="chips">
        <li><a class="chip" href="<?= e($dirUrl(null, $today)) ?>" data-chip="all"<?= $specId ? '' : ' aria-current="true"' ?>><?= e(t('doctors.all')) ?></a></li>
        <?php foreach ($specs as $s): ?>
          <li><a class="chip" href="<?= e($dirUrl((int)$s['id'], $today)) ?>" data-chip="specialty" data-id="<?= (int)$s['id'] ?>"<?= $specId === (int)$s['id'] ? ' aria-current="true"' : '' ?>><?= e(spec_name($s)) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <p class="dir-count" id="doctors-count" aria-live="polite" aria-atomic="true"
       data-one="<?= e(t('doctors.count_one')) ?>" data-other="<?= e(t('doctors.count_other')) ?>"><?= e(tn('doctors.count', count($list))) ?></p>

    <div class="dir-empty" id="doctors-empty"<?= $list ? ' hidden' : '' ?>>
      <p class="dir-empty__title"><?= e(t('doctors.empty')) ?></p>
      <p><?= e(t('doctors.empty_hint')) ?></p>
      <a class="btn btn--line" href="<?= e(base_url('doctors.php')) ?>"><?= e(t('doctors.show_all')) ?></a>
    </div>

    <ul class="home-docs dir-grid" id="doctors-list">
      <?php foreach ($all as $d) { $dcSpecs = $specsById; $dcToday = $availableToday; $dcHidden = !isset($shown[$d['id']]); $dcNow = $now; include __DIR__ . '/includes/doctor_card.php'; } ?>
    </ul>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

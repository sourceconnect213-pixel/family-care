<?php
/**
 * Health checks: the packages staff manage in admin/packages.php. Need chips (?tag=) and a GET search (?q=) work without JavaScript.
 * Booking is by phone; there is no cart and no payment here.
 */
require __DIR__ . '/includes/functions.php';

$tag = in_array($_GET['tag'] ?? '', PACKAGE_TAGS, true) ? $_GET['tag'] : '';
$q = trim(input_str($_GET, 'q'));
$list = health_packages($tag, $q);
$soon = !$list && $tag === '' && $q === ''; // nothing published yet: no search, chips or count
$phone = setting('phone');
$labTests = lab_tests(); // the lab's price list (Admin → Lab tests)
$waLab = sms_number(setting('whatsapp'));

/** health-checks.php with the given tag (and the current search) */
$url = function (string $forTag) use ($q): string {
    $query = array_filter(['tag' => $forTag ?: null, 'q' => $q !== '' ? $q : null], fn($v) => $v !== null);
    return base_url('health-checks.php') . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
};

$pageTitle = t('health.title');
$active = 'health';
require __DIR__ . '/includes/header.php';
?>
<section class="section section--mist dir" aria-labelledby="hc-title">
  <div class="wrap">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.health')]]) ?>
    <h1 id="hc-title"><?= e(t('health.title')) ?></h1>
    <p class="lead"><?= e(t_phone('health.lead', $phone)) ?></p>

    <section class="hc-how" aria-labelledby="hc-how-title">
      <h2 id="hc-how-title" class="hc-how__title"><?= e(t('health.how')) ?></h2>
      <ol class="hc-steps">
        <li><span class="hc-steps__text"><strong><?= e(t('health.step1')) ?></strong> <span><?= e(t('health.step1_sub')) ?></span></span></li>
        <li><span class="hc-steps__text"><strong><?= e(t('health.step2')) ?></strong> <span><?= e(t('health.step2_sub')) ?></span></span></li>
        <li><span class="hc-steps__text"><a href="<?= e(base_url('reports.php')) ?>"><strong><?= e(t('health.step3')) ?></strong></a> <span><?= e(t('health.step3_sub')) ?></span></span></li>
      </ol>
    </section>

    <?php if ($soon): ?>
      <div class="dir-empty"><p class="dir-empty__title"><?= e(t_phone("health.soon", $phone)) ?></p></div>
    <?php else: ?>
    <form class="home-search dir-search" action="<?= e(base_url('health-checks.php')) ?>" method="get" role="search">
      <label class="sr-only" for="hc-q"><?= e(t('health.search_label')) ?></label>
      <?= icon('search') ?>
      <input id="hc-q" type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('health.search_hint')) ?>" autocomplete="off" enterkeyhint="search">
      <?php if ($tag): ?><input type="hidden" name="tag" value="<?= e($tag) ?>"><?php endif; ?>
      <button class="btn" type="submit"><?= e(t('health.search')) ?></button>
    </form>

    <nav class="dir-filters" aria-label="<?= e(t('health.filters')) ?>">
      <ul class="chips">
        <li><a class="chip" href="<?= e($url('')) ?>"<?= $tag === '' ? ' aria-current="true"' : '' ?>><?= e(t('health.all')) ?></a></li>
        <?php foreach (PACKAGE_TAGS as $t): ?>
          <li><a class="chip" href="<?= e($url($t)) ?>"<?= $tag === $t ? ' aria-current="true"' : '' ?>><?= e(t("health.tag_$t")) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <p class="dir-count" aria-live="polite" aria-atomic="true"><?= e(tn('health.count', count($list))) ?></p>

    <?php if (!$list): ?>
      <div class="dir-empty">
        <p class="dir-empty__title"><?= e(t('health.empty')) ?></p>
        <p><?= e(t('health.empty_hint')) ?></p>
        <a class="btn btn--line" href="<?= e(base_url('health-checks.php')) ?>"><?= e(t('health.show_all')) ?></a>
      </div>
    <?php else: ?>
    <ul class="hc-grid">
      <?php foreach ($list as $p): $tests = package_tests($p); ?>
        <li class="hc-card">
          <h2 class="hc-card__name"><?= e($p['name']) ?></h2>
          <p class="hc-card__price"><?= e(fmt_price((float)$p['price'])) ?></p>
          <?php if ($p['report_hours']): ?><p class="hc-card__badge"><?= e(tn('health.report', (int)$p['report_hours'])) ?></p><?php endif; ?>
          <?php if ($tests): ?>
            <details class="hc-card__tests">
              <summary><?= e(tn('health.tests', count($tests))) ?></summary>
              <ul><?php foreach ($tests as $test): ?><li><?= e($test) ?></li><?php endforeach; ?></ul>
            </details>
          <?php endif; ?>
          <?php if (trim((string)$p['note']) !== ''): ?><p class="hc-card__note"><?= e($p['note']) ?></p><?php endif; ?>
          <div class="hc-card__actions">
            <?php if ($phone !== ""): ?><a class="btn btn--block" href="<?= e(tel($phone)) ?>"><?= icon('phone') ?><span><?= e(t('health.call')) ?></span></a><?php endif; ?>
            <a class="hc-card__link" href="<?= e(base_url('reports.php')) ?>"><?= e(t('health.report_link')) ?></a>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php if ($labTests): ?>
<section class="section lab-prices" aria-labelledby="lab-prices-title">
  <div class="wrap">
    <div class="home-head">
      <div>
        <h2 id="lab-prices-title"><?= e(t('labprice.title')) ?></h2>
        <p class="muted"><?= e(t('labprice.sub')) ?></p>
      </div>
      <?php if ($waLab): ?><a class="btn btn--red" href="https://wa.me/<?= e($waLab) ?>?text=<?= rawurlencode(t('labprice.wa_text')) ?>" rel="noopener"><?= icon('chat') ?><?= e(t('labprice.book')) ?></a><?php endif; ?>
    </div>
    <div class="table-scroll"><table class="data-table lab-prices__table">
      <thead><tr><th scope="col"><?= e(t('labprice.test')) ?></th><th scope="col" class="lab-prices__price"><?= e(t('account.col_price')) ?></th></tr></thead>
      <tbody>
        <?php foreach ($labTests as $lt): ?><tr><td><?= e($lt['name']) ?></td><td class="lab-prices__price"><?= e(fmt_price((float)$lt['price'])) ?></td></tr><?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="muted"><?= e(t('labprice.note')) ?></p>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

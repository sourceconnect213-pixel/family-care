<?php
/**
 * Lab reports: a patient enters the report number from the receipt and their phone, and gets the PDF.
 * Wrong guesses share the sign-in limit (5 per IP per 15 minutes). The file never has a public address.
 */
require __DIR__ . '/includes/functions.php';

$ref = substr(strtoupper(trim(input_str($_POST, 'ref'))), 0, 12);
$phoneIn = input_str($_POST, 'phone');
$error = '';

if (is_post()) {
    verify_csrf();
    // own counters: 5 misses per IP, 10 per report number; sign-ins keep theirs apart
    $ipKey = 'r:' . client_ip();
    $refKey = 'ref:' . $ref;
    if (login_blocked($ipKey) || ($ref !== '' && login_blocked($refKey, 10))) {
        $error = t_phone('reports.too_many', setting('phone'));
    } else {
        $st = db()->prepare('SELECT ref, phone, file, invoice_id FROM lab_reports WHERE ref = ?');
        $st->execute([$ref]);
        $r = $st->fetch();
        $path = $r ? PRIVATE_UPLOAD_DIR . '/' . basename($r['file']) : '';
        $match = $r && hash_equals($r['phone'], normalize_phone($phoneIn)) && is_file($path);
        if ($match && !lab_report_unlocked($r)) {
            // the right number and phone, but the lab invoice is not paid yet: say so, and count no miss
            $error = t_phone('reports.unpaid', setting('phone'));
        } elseif ($match) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="report-' . $r['ref'] . '.pdf"');
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;
        }
        if (!$match) {
            login_failed($ipKey);
            if ($ref !== '') login_failed($refKey, false);
            $error = t('reports.not_found');
        }
    }
}

$pageTitle = t('reports.title');
$active = 'reports';
require __DIR__ . '/includes/header.php';
?>
<section class="section my-booking">
  <div class="wrap confirm__wrap">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.reports')]]) ?>
    <h1><?= e(t('reports.title')) ?></h1>
    <?php if ($error !== ''): ?><div class="alert alert--error" role="alert" tabindex="-1" data-focus><?= icon('alert') ?> <span><?= e($error) ?></span></div><?php endif; ?>
    <p class="lead"><?= e(t('reports.lead')) ?></p>
    <form class="card my-booking__form" method="post" action="<?= e(base_url('reports.php')) ?>">
      <?= csrf_field() ?>
      <div class="field-row">
        <div class="field">
          <label for="ref"><?= e(t('reports.ref')) ?></label>
          <input id="ref" name="ref" value="<?= e($ref) ?>" placeholder="K7M2P9QX" required maxlength="12" autocapitalize="characters" autocomplete="off" autocorrect="off" spellcheck="false">
        </div>
        <div class="field">
          <label for="phone"><?= e(t('book.phone')) ?></label>
          <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" value="<?= e($phoneIn) ?>" placeholder="07X XXX XXXX" required maxlength="20">
        </div>
      </div>
      <button class="btn btn--block-phone" type="submit" data-busy="<?= e(t('reports.busy')) ?>"><?= icon('search') ?><?= e(t('reports.find')) ?></button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

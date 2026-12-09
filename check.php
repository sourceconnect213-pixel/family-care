<?php
/**
 * My booking: find a booking by reference and mobile number, then cancel it (spec §6: same check/cancel logic,
 * a clearer result card and a cancel confirmation). Works without JavaScript: "Cancel booking" posts action=ask,
 * which shows the question; "Yes, cancel booking" posts action=cancel. "Change date" posts action=change: the same checks
 * as cancelling, then the booking flow for the same doctor with replace=<ref> (book.php books the new time and cancels
 * this one in one transaction). The reference and phone checked here are remembered for that flow in the session.
 */
require __DIR__ . '/includes/functions.php';

$str = fn(array $from, string $k): string => is_string($from[$k] ?? null) ? $from[$k] : '';
$ref = strtoupper(trim($str($_POST, 'ref') !== '' ? $str($_POST, 'ref') : $str($_GET, 'ref')));
$phoneIn = $str($_POST, 'phone');
$phone = normalize_phone($phoneIn);
$hospitalPhone = setting('phone');
$action = $str($_POST, 'action');
$a = null;
$error = '';
$asking = false;
$cancelledNow = false;

// simple brute-force guard: 20 lookups per 10 minutes per browser session
$_SESSION['lookups'] = array_filter($_SESSION['lookups'] ?? [], fn($t) => $t > time() - 600);

if (is_post()) {
    verify_csrf();
    if (count($_SESSION['lookups']) >= 20) {
        $error = t_phone('check.too_many', $hospitalPhone);
    } else {
        $_SESSION['lookups'][] = time();
        $found = $ref !== '' ? get_appointment_by_ref($ref) : null;
        if ($found && hash_equals($found['phone'], $phone)) {
            $a = $found;
            $starts = strtotime($a['appt_date'] . ' ' . $a['start_time']);
            if ($action === 'ask' || $action === 'cancel' || $action === 'change') {
                if ($a['status'] !== 'booked') {
                    $error = t_phone('check.only_booked', $hospitalPhone);
                } elseif ($starts <= time()) {
                    $error = t_phone('check.started', $hospitalPhone);
                } elseif ($action === 'ask') {
                    $asking = true;
                } elseif ($action === 'change') {
                    $_SESSION['book_replace'][$a['ref']] = ['name' => $a['patient_name'], 'phone' => $a['phone'], 'at' => time()];
                    redirect('book.php?doctor=' . (int)$a['doctor_id'] . '&replace=' . urlencode($a['ref']));
                } else {
                    cancel_appointment($a, 'patient');
                    flash('success', t('check.cancelled', ['ref' => $a['ref']]));
                    $a = get_appointment_by_ref($a['ref']);
                    $cancelledNow = true;
                }
            }
        } else {
            $error = t('check.not_found');
        }
    }
}

$canCancel = $a && $a['status'] === 'booked' && strtotime($a['appt_date'] . ' ' . $a['start_time']) > time();
/** Hidden fields that carry the lookup to the next step */
$carry = fn(array $a): string => csrf_field() . '<input type="hidden" name="ref" value="' . e($a['ref']) . '"><input type="hidden" name="phone" value="' . e($a['phone']) . '">';

$pageTitle = t('nav.my_booking');
$active = 'check';
require __DIR__ . '/includes/header.php';
?>
<section class="section my-booking">
  <div class="wrap confirm__wrap">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.my_booking')]]) ?>
    <h1><?= e(t('check.title')) ?></h1>
    <?= render_flash(true) ?>
    <?php if ($error !== ''): ?><div class="alert alert--error" role="alert" tabindex="-1" data-focus><?= icon('alert') ?> <span><?= e($error) ?></span></div><?php endif; ?>

    <?php if ($a): ?>
      <?php if ($asking): ?>
        <section class="card cancel-ask" aria-labelledby="ask-title" tabindex="-1" data-focus>
          <h2 id="ask-title"><?= e(t('check.ask_title', ['ref' => $a['ref']])) ?></h2>
          <p><?= e(t('check.ask_text', ['n' => (int)$a['number'], 'doctor' => $a['doctor_name'], 'date' => fmt_date($a['appt_date'], 'l j F')])) ?></p>
          <div class="cancel-ask__actions">
            <form method="post" action="<?= e(base_url('check.php')) ?>">
              <?= $carry($a) ?>
              <input type="hidden" name="action" value="cancel">
              <button class="btn" type="submit" data-busy="<?= e(t('check.busy_cancel')) ?>"><?= e(t('check.ask_yes')) ?></button>
            </form>
            <form method="post" action="<?= e(base_url('check.php')) ?>">
              <?= $carry($a) ?>
              <button class="btn btn--line" type="submit" data-busy="<?= e(t('form.busy')) ?>"><?= e(t('check.ask_no')) ?></button>
            </form>
          </div>
        </section>
      <?php endif; ?>

      <?php include __DIR__ . '/includes/appointment_ticket.php'; ?>

      <?php if ($canCancel && !$asking): ?>
        <div class="confirm__actions">
          <form method="post" action="<?= e(base_url('check.php')) ?>">
            <?= $carry($a) ?>
            <input type="hidden" name="action" value="ask">
            <button class="btn btn--line" type="submit" data-busy="<?= e(t('form.busy')) ?>"><?= e(t('check.cancel')) ?></button>
          </form>
          <?php // Sits beside Cancel; its form is outside the actions so "the form in the actions" stays the Cancel one ?>
          <button class="btn btn--line" type="submit" form="change-date" data-busy="<?= e(t('form.busy')) ?>"><?= e(t('check.change')) ?></button>
          <button class="btn btn--line" type="button" data-print hidden><?= e(t('confirm.print')) ?></button>
        </div>
        <form id="change-date" method="post" action="<?= e(base_url('check.php')) ?>">
          <?= $carry($a) ?>
          <input type="hidden" name="action" value="change">
        </form>
      <?php endif; ?>
      <p class="my-booking__links">
        <?php if ($cancelledNow): ?><a class="btn btn--red" href="<?= e(base_url('book.php?doctor=' . (int)$a['doctor_id'])) ?>"><?= icon('calendar') ?><?= e(t('check.book_again')) ?></a><?php endif; ?>
        <a class="my-booking__another" href="<?= e(base_url('check.php')) ?>"><?= e(t('check.another')) ?></a>
      </p>
    <?php else: ?>
      <p class="lead"><?= e(t('check.lead')) ?></p>
      <form class="card my-booking__form" method="post" action="<?= e(base_url('check.php')) ?>">
        <?= csrf_field() ?>
        <div class="field-row">
          <div class="field">
            <label for="ref"><?= e(t('check.ref')) ?></label>
            <input id="ref" name="ref" value="<?= e($ref) ?>" placeholder="FC7K2M9Q" required maxlength="12" autocapitalize="characters" autocomplete="off" autocorrect="off" spellcheck="false">
          </div>
          <div class="field">
            <label for="phone"><?= e(t('book.phone')) ?></label>
            <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" value="<?= e($phoneIn) ?>" placeholder="07X XXX XXXX" required maxlength="20">
          </div>
        </div>
        <button class="btn btn--block-phone" type="submit" data-busy="<?= e(t('check.busy_find')) ?>"><?= icon('search') ?><?= e(t('check.find')) ?></button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

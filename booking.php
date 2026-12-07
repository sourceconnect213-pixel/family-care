<?php
/**
 * A booking made in this browser (refs in $_SESSION['my_refs']); anyone else is sent to My booking (check.php).
 * With &new=1 it is the confirmation (spec §6): "You're booked", the ticket with the large number, reference,
 * estimated time and fees, "Add to calendar" (ics.php) and "Print or save as PDF" (window.print(); a plain hint
 * without JavaScript), then what to do before coming.
 */
require __DIR__ . '/includes/functions.php';

$ref = strtoupper(trim(is_string($_GET['ref'] ?? null) ? $_GET['ref'] : ''));
if (!in_array($ref, $_SESSION['my_refs'] ?? [], true)) {
    redirect('check.php?ref=' . urlencode($ref));
}
$a = get_appointment_by_ref($ref);
if (!$a) redirect('check.php');

$new = !empty($_GET['new']);
$flip = ($_SESSION['ticket_flip'] ?? null) === $ref; // set by book.php just before its redirect; a reload shows the number at once
unset($_SESSION['ticket_flip']);
$movedFrom = (string)($_SESSION['moved'][$ref] ?? ''); // set by book.php when this booking took the place of another (Change date)
$phone = setting('phone');
// "To cancel, use {link} … or call {phone}.": the placeholders become a link to My booking and a tap-to-call number
$cancelNote = preg_replace_callback('/\{(link|phone)\}|[^{]+|\{/u', fn($m) => match ($m[1] ?? '') {
    'link' => '<a href="' . e(base_url('check.php?ref=' . $a['ref'])) . '">' . e(t('nav.my_booking')) . '</a>',
    'phone' => '<a class="nowrap" href="' . e(tel($phone)) . '">' . e($phone) . '</a>',
    default => e($m[0]),
}, t_phone('confirm.note_cancel', $phone));

$pageTitle = t($new ? 'confirm.page_title' : 'confirm.your_booking');
$active = 'check';
require __DIR__ . '/includes/header.php';
?>
<section class="section confirm">
  <div class="wrap confirm__wrap">
    <?php if ($new): ?>
      <div class="confirm__head">
        <span class="confirm__tick"><?= icon('check') ?></span>
        <h1><?= e(t('confirm.title')) ?></h1>
      </div>
      <p class="lead"><?= e(t('confirm.lead')) ?></p>
      <?php if ($movedFrom !== ''): ?><div class="alert alert--success" role="status"><?= icon('check') ?> <span><?= e(t('confirm.moved', ['old' => $movedFrom])) ?></span></div><?php endif; ?>
    <?php else: ?>
      <h1><?= e(t('confirm.your_booking')) ?></h1>
    <?php endif; ?>

    <?php include __DIR__ . '/includes/appointment_ticket.php'; ?>

    <?php if ($a['status'] === 'booked'): ?>
      <div class="confirm__actions">
        <a class="btn" href="<?= e(base_url('ics.php?ref=' . $a['ref'])) ?>"><?= icon('calendar') ?><?= e(t('confirm.calendar')) ?></a>
        <button class="btn btn--line" type="button" data-print hidden><?= e(t('confirm.print')) ?></button>
      </div>
      <p class="confirm__hint" data-print-hint><?= e(t('confirm.print_hint')) ?></p>
    <?php endif; ?>

    <h2 class="confirm__sub"><?= e(t('confirm.next_title')) ?></h2>
    <ul class="confirm__notes">
      <li><?= e(t('confirm.note_early')) ?></li>
      <li><?= e(t('confirm.note_bring')) ?></li>
      <li><?= $cancelNote ?></li>
    </ul>
    <p><a class="confirm__home" href="<?= e(base_url('index.php')) ?>"><?= e(t('confirm.home')) ?></a></p>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
require __DIR__ . '/includes/functions.php';

[$v, $errors] = handle_enquiry('contact', ['message_required' => true]);
$sent = enquiry_sent('contact') || enquiry_sent('feedback');
$map = setting('map_embed_url');
$mapOk = (bool)preg_match('#^https://(www\.)?google\.[a-z.]+/maps/embed\?#', $map);

$pageTitle = 'Contact us';
$active = 'contact';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
  <div class="wrap">
    <?= breadcrumbs([['Home', 'index.php'], ['Contact us']]) ?>
    <h1>Contact us</h1>
    <p class="lead">Questions about a doctor, a test or a bill? Call us, or send a message and we'll reply within one working day.</p>
  </div>
</section>
<section class="section">
  <div class="wrap contact-page">
    <div class="contact-info">
      <a class="call call--red" href="<?= e(tel(setting('emergency_phone'))) ?>"><span>Emergency, 24 hours</span><strong><?= e(setting('emergency_phone')) ?></strong></a>
      <a class="call" href="<?= e(tel(setting('phone'))) ?>"><span>Channelling and enquiries</span><strong><?= e(setting('phone')) ?></strong></a>
      <dl class="contact-list">
        <div><dt>Address</dt><dd><?= e(setting('address')) ?></dd></div>
        <div><dt>Email</dt><dd><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></dd></div>
        <div><dt>Opening hours</dt><dd><?= nl2br(e(setting('opening_hours'))) ?></dd></div>
      </dl>
      <a class="btn btn--ghost" href="<?= e(setting('map_url')) ?>" target="_blank" rel="noopener">Get directions</a>
    </div>
    <div id="form-contact">
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status"><strong>Message sent.</strong> We'll reply within one working day. For anything urgent, please call.</div>
      <?php endif; ?>
      <form class="form card-form" method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="contact">
        <fieldset class="field">
          <legend>This is a</legend>
          <div class="radios">
            <label><input type="radio" name="type" value="contact"<?= ($_POST['type'] ?? 'contact') !== 'feedback' ? ' checked' : '' ?>> Question</label>
            <label><input type="radio" name="type" value="feedback"<?= ($_POST['type'] ?? '') === 'feedback' ? ' checked' : '' ?>> Feedback or complaint</label>
          </div>
        </fieldset>
        <?php enquiry_contact_fields($v, $errors, 'contact'); ?>
        <div class="field">
          <label for="f-subject">Subject (optional)</label>
          <input id="f-subject" name="subject" value="<?= e($v['subject']) ?>" maxlength="160">
        </div>
        <div class="field<?= isset($errors['message']) ? ' field--error' : '' ?>">
          <label for="f-msg">Message</label>
          <textarea id="f-msg" name="message" rows="5" maxlength="4000" required><?= e($v['message']) ?></textarea>
          <?php if (isset($errors['message'])): ?><p class="field__error"><?= e($errors['message']) ?></p><?php endif; ?>
        </div>
        <p class="muted small">Please don't send medical emergencies here. Call <?= e(setting('emergency_phone')) ?>.</p>
        <?php enquiry_footer($errors, 'contact', 'Send message'); ?>
      </form>
    </div>
  </div>
</section>
<?php if ($mapOk): ?>
<section class="map-embed" aria-label="Map">
  <iframe src="<?= e($map) ?>" title="Map to <?= e(setting('hospital_name')) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

<?php
require __DIR__ . '/includes/functions.php';

[$v, $errors] = handle_enquiry('contact', ['message_required' => true]);
$sent = enquiry_sent('contact') || enquiry_sent('feedback');
$map = setting('map_embed_url');
$mapOk = (bool)preg_match('#^https://(www\.)?google\.[a-z.]+/maps/embed\?#', $map);
$phone = setting('phone');
$emergency = setting('emergency_phone');
$type = ($_POST['type'] ?? 'contact') === 'feedback' ? 'feedback' : 'contact';

$pageTitle = t('contact.title');
$active = 'contact';
require __DIR__ . '/includes/header.php';
?>
<header class="dept-banner dept-banner--plain section--mist">
  <div class="wrap dept-banner__inner">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.contact')]]) ?>
    <h1><?= e(t('contact.title')) ?></h1>
    <p class="lead"><?= e(t_phone('contact.lead', setting('phone'))) ?></p>
  </div>
</header>

<section class="section">
  <div class="wrap contact-page">
    <div class="contact-info">
      <?php if ($emergency !== ''): ?><a class="call call--emergency" href="<?= e(tel($emergency)) ?>"><?= icon('phone') ?><span><span class="call__label"><?= e(t('chrome.emergency')) ?></span><strong class="call__number"><?= e($emergency) ?></strong></span></a><?php endif; ?>
      <?php if (($wa = sms_number(setting('whatsapp'))) !== null): ?>
      <a class="call call--whatsapp" href="https://wa.me/<?= e($wa) ?>" rel="noopener"><?= icon('chat') ?><span><span class="call__label"><?= e(t('contact.whatsapp_title')) ?></span><strong class="call__number"><?= e(setting('whatsapp')) ?></strong></span></a>
      <p class="muted"><?= e(t('contact.whatsapp_text', ['phone' => setting('whatsapp')])) ?></p>
      <?php endif; ?>
      <?php if ($phone !== ''): ?><a class="call" href="<?= e(tel($phone)) ?>"><?= icon('phone') ?><span><span class="call__label"><?= e(t('footer.phone_main')) ?></span><strong class="call__number"><?= e($phone) ?></strong></span></a><?php endif; ?>
      <dl class="contact-list">
        <?php if (trim(setting('address')) !== ''): ?><div><dt><?= e(t('contact.address')) ?></dt><dd><?= e(setting('address')) ?></dd></div><?php endif; ?>
        <?php if (setting('email') !== ''): ?><div><dt><?= e(t('footer.email')) ?></dt><dd><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></dd></div><?php endif; ?>
        <div><dt><?= e(t('footer.hours')) ?></dt><dd><?= nl2br(e(setting('opening_hours'))) ?></dd></div>
      </dl>
      <?php if (web_url(setting('map_url')) !== ''): ?>
        <a class="btn btn--line" href="<?= e(web_url(setting('map_url'))) ?>" rel="noopener"><?= icon('pin') ?><?= e(t('footer.directions')) ?></a>
      <?php endif; ?>
    </div>
    <div id="form-contact">
      <?php if ($sent): ?>
        <div class="alert alert--success" role="status" tabindex="-1" data-focus><?= icon('check') ?><p><strong><?= e(t('contact.sent')) ?></strong> <?= e(t_phone('contact.sent_text', setting('phone'))) ?></p></div>
      <?php endif; ?>
      <?php enquiry_errors_summary($errors, 'contact'); ?>
      <form class="card form-card" method="post" action="#form-contact" novalidate>
        <?= csrf_field() ?><input type="hidden" name="form" value="contact">
        <fieldset class="field field--group">
          <legend><?= e(t('contact.type')) ?></legend>
          <div class="radios">
            <label class="check"><input type="radio" name="type" value="contact"<?= $type === 'contact' ? ' checked' : '' ?>> <span><?= e(t('contact.type_question')) ?></span></label>
            <label class="check"><input type="radio" name="type" value="feedback"<?= $type === 'feedback' ? ' checked' : '' ?>> <span><?= e(t('contact.type_feedback')) ?></span></label>
          </div>
        </fieldset>
        <?php enquiry_contact_fields($v, $errors, 'contact'); ?>
        <div class="field">
          <label for="f-contact-subject"><?= e(t('contact.subject')) ?></label>
          <input id="f-contact-subject" name="subject" value="<?= e($v['subject']) ?>" maxlength="160">
        </div>
        <div class="field">
          <label for="f-contact-message"><?= e(t('contact.message')) ?></label>
          <textarea id="f-contact-message" name="message" rows="5" maxlength="4000" required<?= isset($errors['message']) ? ' aria-invalid="true" aria-describedby="e-contact-message"' : '' ?>><?= e($v['message']) ?></textarea>
          <?php enquiry_error($errors, 'contact', 'message'); ?>
        </div>
        <p class="field__hint"><?= e(t_phone('contact.emergency_note', $emergency)) ?></p>
        <?php enquiry_footer($errors, 'contact', t('contact.send')); ?>
      </form>
    </div>
  </div>
</section>
<?php if ($mapOk): ?>
<section class="map-embed" aria-label="<?= e(t('contact.map')) ?>">
  <iframe src="<?= e($map) ?>" title="<?= e(t('contact.map_title', ['hospital' => setting('hospital_name')])) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

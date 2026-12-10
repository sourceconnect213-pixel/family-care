<?php
require __DIR__ . '/_layout.php';
require_admin();

$text = [
    'lab_phone'  => ['Laboratory phone (shown in the footer; leave empty to show email)', 'span-2'],
    'whatsapp'   => ['WhatsApp number (adds a WhatsApp button; leave empty to hide)', 'span-2'],
];

if (is_post()) {
    verify_csrf();
    $st = db()->prepare('UPDATE settings SET svalue = ? WHERE skey = ?');
    foreach ($text as $k => $_) $st->execute([trim(mb_substr((string)($_POST[$k] ?? ''), 0, 300)), $k]);
    $errors = [];
    foreach (['hero_image', 'about_image'] as $k) {
        $st->execute([trim(mb_substr((string)($_POST["{$k}_alt"] ?? ''), 0, 200)), "{$k}_alt"]);
        $current = setting($k) ?: null;
        if (!empty($_POST["remove_$k"])) { delete_site_image($current); $current = null; }
        [$name, $err] = save_site_image($_FILES[$k] ?? [], $current);
        if ($err) $errors[] = $err;
        $st->execute([$name ?? '', $k]);
    }
    $errors ? flash('error', implode(' ', $errors)) : flash('success', 'Home page saved.');
    redirect('content.php');
}

admin_header('Website: home page', 'content');
?>
<form method="post" enctype="multipart/form-data" class="form--sticky">
  <?= csrf_field() ?>
  <section class="panel">
    <h2>Top of the home page</h2>
    <p class="muted">The headline and the line under it are now edited in Settings &rarr; Translations (keys <code>home.h1</code> and <code>home.lead</code>). The numbers on the home page are counted automatically.</p>
    <div class="grid-form">
      <?php foreach ($text as $k => [$label, $span]): ?>
        <label class="<?= e($span) ?>"><?= e($label) ?> <input name="<?= e($k) ?>" value="<?= e(setting($k)) ?>"></label>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="panel">
    <h2>Photos</h2>
    <p class="muted">Use your own photos of the hospital, staff or patients (with their permission). Wide photos work best: at least 1600 pixels across, under <?= upload_mb(5) ?> MB.</p>
    <div class="grid-form">
      <?php foreach (['hero_image' => 'Home page photo (shows beside "About us")', 'about_image' => 'Photo beside "About us" (shows only when there is no home page photo)'] as $k => $label): $url = site_image_url(setting($k)); ?>
        <div class="span-2 photo-field">
          <?php if ($url): ?><img src="<?= e($url) ?>" alt="" class="thumb"><?php endif; ?>
          <label><?= e($label) ?> <input type="file" name="<?= e($k) ?>" accept="image/jpeg,image/png,image/webp"></label>
          <?php if ($url): ?><label class="check"><input type="checkbox" name="remove_<?= e($k) ?>" value="1"> Remove photo</label><?php endif; ?>
          <label>Photo description (for people using screen readers) <input name="<?= e($k) ?>_alt" value="<?= e(setting($k . '_alt')) ?>" maxlength="200"></label>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <p><button class="btn btn--red" type="submit">Save home page</button> <a class="btn btn--ghost" href="../index.php" target="_blank" rel="noopener">View home page</a></p>
</form>
<?php admin_footer(); ?>

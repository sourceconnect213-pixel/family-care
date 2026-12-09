<?php
// The "picture when there is no photo" choice, shared by admin/doctor_edit.php and portal/profile.php. Needs $current.
?>
<fieldset class="avatar-picker">
  <legend>Picture when there is no photo</legend>
  <?php foreach (['male' => 'Male doctor', 'female' => 'Female doctor', 'coat' => 'White coat'] as $a => $label): ?>
    <label class="avatar-picker__opt"><input type="radio" name="avatar" value="<?= $a ?>"<?= $current === $a ? ' checked' : '' ?>>
      <img src="<?= e(base_url('assets/img/avatars/doctor-' . $a . '.webp')) ?>" alt="" width="96" height="96" loading="lazy"> <span><?= $label ?></span></label>
  <?php endforeach; ?>
</fieldset>

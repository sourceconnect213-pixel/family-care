<?php
/**
 * Website forms (contact, feedback, job and course applications).
 * Every message is stored in the `enquiries` table and shown in Admin → Inbox.
 */

const ENQUIRY_KINDS = [
    'contact'      => 'Contact message',
    'feedback'     => 'Feedback',
    'health_check' => 'Health check request', // old enquiries only: the page is gone
    'callback'     => 'Call back',
    'job'          => 'Job application',
    'course'       => 'IHT course application',
];
const ENQUIRY_STATUSES = ['new' => 'New', 'in_progress' => 'In progress', 'done' => 'Done'];
const PRIVATE_UPLOAD_DIR = __DIR__ . '/../uploads/private';

/**
 * Handle a POSTed form of this kind. On success it stores the message and redirects.
 * @param array $opts ref_id, ref_title, subject (fixed), file (bool: accept a CV), message_required (bool)
 * @return array [values, errors] for showing the form again
 */
function handle_enquiry(string $kind, array $opts = []): array
{
    $v = ['name' => '', 'phone' => '', 'email' => '', 'subject' => '', 'message' => '', 'ref' => '', 'kind' => $kind];
    $errors = [];
    if (!is_post() || ($_POST['form'] ?? '') !== $kind) return [$v, $errors];
    verify_csrf();
    $formKind = $kind;
    if (!empty($_POST['website'])) redirect('index.php'); // spam trap

    $v['name'] = trim(mb_substr(input_str($_POST, 'name'), 0, 120));
    $v['phone'] = normalize_phone(input_str($_POST, 'phone'));
    $v['email'] = trim(mb_substr(input_str($_POST, 'email'), 0, 160));
    $v['subject'] = trim(mb_substr(input_str($_POST, 'subject'), 0, 160));
    $v['message'] = trim(mb_substr(input_str($_POST, 'message'), 0, 4000));
    $v['ref'] = input_str($_POST, 'ref');
    if ($kind === 'contact' && ($_POST['type'] ?? '') === 'feedback') $kind = $v['kind'] = 'feedback';

    if (mb_strlen($v['name']) < 2) $errors['name'] = t('form.err_name');
    if (!valid_phone($v['phone'])) $errors['phone'] = t('form.err_phone');
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = t('form.err_email');
    if (!empty($opts['message_required']) && mb_strlen($v['message']) < 5) $errors['message'] = t('form.err_message');
    if (empty($_POST['consent'])) $errors['consent'] = t('form.err_consent');

    $st = db()->prepare('SELECT COUNT(*) FROM enquiries WHERE ip = ? AND created_at > ?');
    $st->execute([client_ip(), date('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn() >= 8) $errors['form'] = t_phone('form.err_rate', setting('phone'));

    $file = $fileName = null;
    if (!$errors && !empty($opts['file']) && ($_FILES['cv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        [$file, $fileName, $err] = save_private_file($_FILES['cv']);
        if ($err) $errors['cv'] = $err;
    }
    if ($errors) return [$v, $errors];

    $refTitle = $opts['ref_title'] ?? null;
    db()->prepare('INSERT INTO enquiries (kind, ref_id, ref_title, name, phone, email, subject, message, attachment, attachment_name, status, ip, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
        $kind, $opts['ref_id'] ?? null, $refTitle, $v['name'], $v['phone'], $v['email'] ?: null, ($opts['subject'] ?? $v['subject']) ?: null,
        $v['message'] ?: null, $file, $fileName, 'new', client_ip(), date('Y-m-d H:i:s'),
    ]);

    notify_enquiry_sms($kind, $v['name'], $v['phone'], $refTitle);

    $_SESSION['sent_' . $kind] = true;
    $self = strtok($_SERVER['REQUEST_URI'] ?? 'index.php', '#');
    redirect($self . '#form-' . $formKind);
}

/** Text the hospital's official number about a new enquiry (if SMS is set up); used by every form and the call-back strip */
function notify_enquiry_sms(string $kind, string $name, string $phone, ?string $refTitle = null): void
{
    $official = setting('official_number');
    if ($official === '' || setting('notify_enquiries') !== '1' || setting('sms_provider', 'off') === 'off') return;
    // SMS texts stay English whatever language the visitor is reading (spec §7)
    $text = in_lang('en', fn() => 'New ' . strtolower(ENQUIRY_KINDS[$kind]) . ($refTitle ? " ($refTitle)" : '') . ": $name, $phone. See Admin > Inbox.");
    after_response(fn() => send_sms($official, $text, 'official_enquiry'));
}

/** True once, right after this kind of form was sent */
function enquiry_sent(string $kind): bool
{
    $sent = !empty($_SESSION['sent_' . $kind]);
    unset($_SESSION['sent_' . $kind]);
    return $sent;
}

/**
 * Save a CV/document outside public reach. PDF or Word, up to 5 MB (4 MB on Vercel).
 * @return array [stored name|null, original name|null, error|null]
 */
function save_private_file(array $f): array
{
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, null, t('form.err_upload')];
    if ($f['size'] > upload_mb(5) * 1024 * 1024) return [null, null, t('form.err_size', ['mb' => upload_mb(5)])];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ][$mime] ?? null;
    if (!$ext) return [null, null, t('form.err_type')];
    if (storage_is_local() && !is_dir(PRIVATE_UPLOAD_DIR)) mkdir(PRIVATE_UPLOAD_DIR, 0775, true);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    // stored under private/ (uploads/private or the R2 bucket): never given a public address
    if (!is_uploaded_file($f['tmp_name']) || !storage_put("private/$name", $f['tmp_name'], $mime)) return [null, null, t('form.err_save')];
    $original = preg_replace('/[^\w.\- ]+/u', '_', mb_substr(basename((string)$f['name']), 0, 120));
    return [$name, $original, null];
}

/**
 * Summary of what is wrong, above the form: an icon, a heavier border and the messages, each linking to its field (R12).
 * It takes focus when the page loads (data-focus, assets/js/site.js); without JavaScript the form's #form-KIND address shows it.
 */
function enquiry_errors_summary(array $errors, string $kind): void
{
    $fields = array_diff_key($errors, ['form' => 1]);
    if (!$fields) return; ?>
    <div class="alert alert--error" role="alert" id="errors-<?= e($kind) ?>" tabindex="-1" data-focus>
      <?= icon('alert') ?>
      <div>
        <p><?= e(t('form.errors_title')) ?></p>
        <ul class="alert__list">
          <?php foreach ($fields as $name => $msg): ?><li><a href="#f-<?= e($kind) ?>-<?= e($name) ?>"><?= e($msg) ?></a></li><?php endforeach; ?>
        </ul>
      </div>
    </div>
<?php }

/** One labelled field with its error. $attrs is trusted markup written by the caller. */
function enquiry_field(string $kind, string $name, string $label, string $attrs, array $v, array $errors): void
{
    $id = "f-$kind-$name"; ?>
    <div class="field">
      <label for="<?= e($id) ?>"><?= e($label) ?></label>
      <input id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($v[$name] ?? '') ?>" <?= $attrs ?><?= isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="e-' . e($kind) . '-' . e($name) . '"' : '' ?>>
      <?php enquiry_error($errors, $kind, $name); ?>
    </div>
<?php }

/** The message under a field (icon and bar, never colour alone) */
function enquiry_error(array $errors, string $kind, string $name): void
{
    if (isset($errors[$name])) echo '<p class="field__error" id="e-' . e($kind) . '-' . e($name) . '">' . icon('alert') . '<span>' . e($errors[$name]) . '</span></p>';
}

/** Standard name / phone / email fields */
function enquiry_contact_fields(array $v, array $errors, string $kind): void
{
    enquiry_field($kind, 'name', t('form.name'), 'required maxlength="120" autocomplete="name" autocapitalize="words" spellcheck="false"', $v, $errors);
    echo '<div class="field-row">';
    enquiry_field($kind, 'phone', t('form.phone'), 'type="tel" inputmode="tel" required autocomplete="tel" maxlength="20" placeholder="07X XXX XXXX"', $v, $errors);
    enquiry_field($kind, 'email', t('form.email'), 'type="email" inputmode="email" autocomplete="email" maxlength="160" spellcheck="false" autocapitalize="off"', $v, $errors);
    echo '</div>';
}

/** Consent checkbox, spam trap and send button ("Sending…" while it sends). $button is the translated button text. */
function enquiry_footer(array $errors, string $kind, string $button): void
{ ?>
    <div class="hp" aria-hidden="true"><label><?= e(t('form.website')) ?> <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="field">
      <label class="check"><input id="f-<?= e($kind) ?>-consent" type="checkbox" name="consent" value="1"<?= !empty($_POST['consent']) ? ' checked' : '' ?><?= isset($errors['consent']) ? ' aria-invalid="true" aria-describedby="e-' . e($kind) . '-consent"' : '' ?>>
        <span><?= e(t('form.consent', ['hospital' => setting('hospital_name')])) ?></span></label>
      <?php enquiry_error($errors, $kind, 'consent'); ?>
    </div>
    <?php if (isset($errors['form'])): ?><div class="alert alert--error" role="alert" tabindex="-1" data-focus><?= icon('alert') ?><div><p><?= e($errors['form']) ?></p></div></div><?php endif; ?>
    <button class="btn btn--ink btn--lg btn--block form-submit" type="submit" data-busy="<?= e(t('form.busy_send')) ?>"><?= e($button) ?></button>
<?php }

function new_enquiry_count(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM enquiries WHERE status = 'new'")->fetchColumn();
}

<?php
/**
 * Website forms (contact, feedback, health check requests, job and course applications).
 * Every message is stored in the `enquiries` table and shown in Admin → Inbox.
 */

const ENQUIRY_KINDS = [
    'contact'      => 'Contact message',
    'feedback'     => 'Feedback',
    'health_check' => 'Health check request',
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

    $v['name'] = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
    $v['phone'] = normalize_phone((string)($_POST['phone'] ?? ''));
    $v['email'] = trim(mb_substr((string)($_POST['email'] ?? ''), 0, 160));
    $v['subject'] = trim(mb_substr((string)($_POST['subject'] ?? ''), 0, 160));
    $v['message'] = trim(mb_substr((string)($_POST['message'] ?? ''), 0, 4000));
    $v['ref'] = (string)($_POST['ref'] ?? '');
    if ($kind === 'contact' && ($_POST['type'] ?? '') === 'feedback') $kind = $v['kind'] = 'feedback';

    if (mb_strlen($v['name']) < 2) $errors['name'] = 'Enter your name.';
    if (!valid_phone($v['phone'])) $errors['phone'] = 'Enter a 10-digit phone number, for example 0771234567.';
    if ($v['email'] !== '' && !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address, or leave it empty.';
    if (!empty($opts['message_required']) && mb_strlen($v['message']) < 5) $errors['message'] = 'Write a short message.';
    if (empty($_POST['consent'])) $errors['consent'] = 'Tick the box to let us store your details and contact you.';

    $st = db()->prepare('SELECT COUNT(*) FROM enquiries WHERE ip = ? AND created_at > ?');
    $st->execute([client_ip(), date('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn() >= 8) $errors['form'] = 'Too many messages from this device in the last hour. Please call us instead.';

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

    // Text the hospital's official number about it (if SMS is set up)
    $official = setting('official_number');
    if ($official !== '' && setting('notify_enquiries') === '1' && setting('sms_provider', 'off') !== 'off') {
        $text = 'New ' . strtolower(ENQUIRY_KINDS[$kind]) . ($refTitle ? " ($refTitle)" : '') . ": {$v['name']}, {$v['phone']}. See Admin > Inbox.";
        after_response(fn() => send_sms($official, $text, 'official_enquiry'));
    }

    $_SESSION['sent_' . $kind] = true;
    $self = strtok($_SERVER['REQUEST_URI'] ?? 'index.php', '#');
    redirect($self . '#form-' . $formKind);
}

/** True once, right after this kind of form was sent */
function enquiry_sent(string $kind): bool
{
    $sent = !empty($_SESSION['sent_' . $kind]);
    unset($_SESSION['sent_' . $kind]);
    return $sent;
}

/**
 * Save a CV/document outside public reach. PDF or Word, up to 5 MB.
 * @return array [stored name|null, original name|null, error|null]
 */
function save_private_file(array $f): array
{
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, null, 'The file didn\'t upload. Try again, or send it by email.'];
    if ($f['size'] > 5 * 1024 * 1024) return [null, null, 'Your file must be smaller than 5 MB.'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ][$mime] ?? null;
    if (!$ext) return [null, null, 'Upload your CV as a PDF or Word document.'];
    if (!is_dir(PRIVATE_UPLOAD_DIR)) mkdir(PRIVATE_UPLOAD_DIR, 0775, true);
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], PRIVATE_UPLOAD_DIR . '/' . $name)) return [null, null, 'Couldn\'t save your file. Try again later.'];
    $original = preg_replace('/[^\w.\- ]+/u', '_', mb_substr(basename((string)$f['name']), 0, 120));
    return [$name, $original, null];
}

/** Standard name / phone / email fields */
function enquiry_contact_fields(array $v, array $errors, string $kind): void
{
    $field = function (string $name, string $label, string $attrs = '') use ($v, $errors, $kind) {
        $id = "f-$kind-$name"; ?>
        <div class="field<?= isset($errors[$name]) ? ' field--error' : '' ?>">
          <label for="<?= e($id) ?>"><?= e($label) ?></label>
          <input id="<?= e($id) ?>" name="<?= e($name) ?>" value="<?= e($v[$name] ?? '') ?>" <?= $attrs ?>>
          <?php if (isset($errors[$name])): ?><p class="field__error"><?= e($errors[$name]) ?></p><?php endif; ?>
        </div>
    <?php };
    $field('name', 'Your name', 'required maxlength="120" autocomplete="name"');
    echo '<div class="field-row">';
    $field('phone', 'Mobile number', 'type="tel" inputmode="tel" required autocomplete="tel" placeholder="07X XXX XXXX"');
    $field('email', 'Email (optional)', 'type="email" autocomplete="email" maxlength="160"');
    echo '</div>';
}

/** Consent checkbox, spam trap and send button */
function enquiry_footer(array $errors, string $kind, string $button): void
{ ?>
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="field<?= isset($errors['consent']) ? ' field--error' : '' ?>">
      <label class="check"><input type="checkbox" name="consent" value="1"<?= !empty($_POST['consent']) ? ' checked' : '' ?>>
        I agree that <?= e(setting('hospital_name')) ?> may keep these details and contact me about this request.</label>
      <?php if (isset($errors['consent'])): ?><p class="field__error"><?= e($errors['consent']) ?></p><?php endif; ?>
    </div>
    <?php if (isset($errors['form'])): ?><div class="alert alert--error" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>
    <button class="btn btn--red btn--large" type="submit"><?= e($button) ?></button>
<?php }

function new_enquiry_count(): int
{
    return (int)db()->query("SELECT COUNT(*) FROM enquiries WHERE status = 'new'")->fetchColumn();
}

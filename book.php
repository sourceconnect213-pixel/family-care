<?php
/**
 * Booking: one guided flow (spec §6), 1 Choose a time, 2 Your details, 3 Confirm. Works with JavaScript off.
 *
 *   GET  book.php                         no doctor and no session chosen: goes to doctors.php (choosing a doctor comes first)
 *   GET  book.php?doctor=ID[&date=Y-m-d]  step 1: the dates with an open session, then the sessions on the chosen
 *                                         date (the first open date when none is given or the given one is not open)
 *   GET  book.php?schedule=S&date=D       step 2: the details form (the board, home page and step 1 link here)
 *   POST action=review (or no action)     valid details: step 3, the summary with "Confirm booking" (nothing is booked);
 *                                         otherwise step 2 with the errors and the values
 *   POST action=edit                      step 2 again with the values from step 3
 *   POST action=confirm                   CSRF, spam trap and every check again (details, schedule, date, session open),
 *                                         then the confirm token is used up and book_appointment() books under its lock
 *                                         and sends the SMS once → booking.php?ref=…&new=1
 *
 * Confirm token (ruling R18): one live token per schedule + date + mobile number in the visitor's session, made at each
 * review (a new review replaces it). A confirm whose token is not the live one books nothing: it goes to the booking
 * this browser already made for that schedule, date and number (double-click, refresh, Back then Confirm), or back to
 * step 2 to review again. PHP runs the requests of one session one at a time (the session file is locked), so a
 * double-click cannot race itself. Re-sending a review for a patient already booked here goes to that booking too.
 * Only a booking that still stands counts: once it is cancelled, the same patient can book that session again.
 *
 * When the session fills or closes between review and confirm (Review Focus 2), step 2 says so with the details kept
 * and a link back to step 1; the name and phone are also kept for the next details form only (BOOK_DRAFT_TTL), so it starts filled in.
 *
 * Change date (from My booking): check.php sends the patient to step 1 with replace=<ref>, which every link and form
 * here carries on. Only a reference this browser looked up in check.php counts (its name and phone fill in step 2);
 * on confirm, book_appointment() checks the old booking again and cancels it in the same transaction as the new one.
 */
require __DIR__ . '/includes/functions.php';

const BOOK_TOKEN_TTL = 3600; // a review page older than this has to be reviewed again
const BOOK_DRAFT_TTL = 600; // how long a kept name and phone wait for the next details form (shared devices)
const BOOK_DATE_CHIPS = 7;   // a week of open dates on step 1, then "See more dates" (phones see the sessions sooner)

$isPost = is_post();
$in = fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
$get = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';

/** A booking link that leads nowhere: 404 with the way to the doctors list (includes/not_found.php exits) */
$notFound = function (): never {
    [$nfTitle, $nfText, $nfLink, $nfLinkText] = [t('book.not_found'), t('book.not_found_text'), base_url('doctors.php'), t('home.all_doctors')];
    require __DIR__ . '/includes/not_found.php';
    exit;
};

// A bare book.php (no doctor, no session): the way to book starts at choosing a doctor
if (!$isPost && !isset($_GET['doctor']) && !isset($_GET['schedule'])) {
    redirect(base_url('doctors.php') . (isset($_GET['lang']) && i18n_valid($_GET['lang']) ? '?lang=' . $_GET['lang'] : ''));
}

if ($isPost) {
    verify_csrf();
    if ($in('website') !== '') redirect('index.php'); // spam trap
}

// The hidden fields win over the address on a POST; the old one-step form posted to book.php?schedule=&date= without them
$scheduleId = (int)($isPost && $in('schedule') !== '' ? $in('schedule') : $get('schedule'));
$date = $isPost && $in('date') !== '' ? $in('date') : $get('date');
$replace = strtoupper(trim($isPost && $in('replace') !== '' ? $in('replace') : $get('replace')));
// Set by check.php after the ref + phone check; kept as briefly as a draft (shared devices) and pruned on each read
$_SESSION['book_replace'] = array_filter((array)($_SESSION['book_replace'] ?? []), fn($r) => is_array($r) && $r['at'] >= time() - BOOK_DRAFT_TTL);
$rep = $replace !== '' ? ($_SESSION['book_replace'][$replace] ?? null) : null;
$rq = $replace !== '' ? '&replace=' . urlencode($replace) : '';
$replacing = $rep ? '<div class="alert alert--info" role="status">' . icon('info') . ' <span>' . e(t('book.replacing', ['ref' => $replace])) . '</span></div>' : '';

/* ======================= Step 1: choose a time ======================= */
if (!$isPost && !$scheduleId && (int)$get('doctor') > 0) {
    $doc = get_doctor((int)$get('doctor'));
    if (!$doc) $notFound();
    $id = (int)$doc['id'];
    $walkin = $doc['booking_mode'] !== 'channel'; // walk-in OPD, or appointments only (reception books those)
    $days = $walkin ? [] : upcoming_sessions($id);
    $openDates = array_keys(array_filter($days, fn(array $rows): bool => (bool)array_filter($rows, fn($r) => $r['state'] === 'open')));
    $want = $get('date');
    $chosen = in_array($want, $openDates, true) ? $want : ($openDates[0] ?? null);
    $notOpen = $chosen !== null && $want !== '' && $want !== $chosen && valid_ymd($want) ? t('book.date_not_open', ['date' => fmt_date($want, 'l j F')]) : '';
    $more = $get('more') === '1';
    $chips = $more ? $openDates : array_slice($openDates, 0, BOOK_DATE_CHIPS);
    if ($chosen !== null && !in_array($chosen, $chips, true)) $chips[] = $chosen;
    $hasMore = count($chips) < count($openDates);
    $specialty = $doc['specialty_id'] ? get_specialty((int)$doc['specialty_id']) : null;
    $phone = setting('phone');

    $pageTitle = t('book.page_title', ['doctor' => $doc['name']]);
    $active = 'doctors';
    require __DIR__ . '/includes/header.php';
    ?>
<section class="section book">
  <div class="wrap">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.doctors'), 'doctors.php'], [$doc['name'], 'doctor.php?id=' . $id], [t('book.crumb')]]) ?>
    <?= step_indicator(1) ?>
    <div class="book-doc">
      <?= shield($doc, 'sm') ?>
      <p class="book-doc__text"><strong class="book-doc__name"><?= e($doc['name']) ?></strong><?php if ($specialty): ?> <span class="book-doc__spec"><?= e(spec_name($specialty)) ?></span><?php endif; ?></p>
    </div>
    <h1><?= e(t('book.h1_1')) ?></h1>
    <?= $replacing ?>

    <?php if ($walkin): ?>
      <div class="alert alert--info" role="status"><?= icon('info') ?> <span><?= e($doc['booking_mode'] === 'appointment' ? t_phone('book.err_appointment', setting('phone')) : t('book.err_walkin')) ?></span></div>
      <a class="btn btn--line" href="<?= e(base_url('opd.php')) ?>"><?= e(t('doctor.walk_in_link')) ?></a>
    <?php elseif ($chosen === null): ?>
      <p class="book-hint"><?= e(t('doctor.no_open', ['n' => (int)setting('booking_days_ahead', '30')])) ?><?php if ($phone !== ''): ?> <?= e(t('doctor.call_us', ['phone' => $phone])) ?><?php endif; ?></p>
      <?php if ($phone !== ''): ?><a class="btn btn--red" href="<?= e(tel($phone)) ?>" aria-label="<?= e(t('home.call_label', ['doctor' => $doc['name'], 'phone' => $phone])) ?>"><?= icon('phone') ?><?= e(t('home.call_to_book')) ?></a><?php endif; ?>
    <?php else: ?>
      <?php if ($notOpen !== ''): ?><div class="alert alert--info" role="status"><?= icon('info') ?> <span><?= e($notOpen) ?></span></div><?php endif; ?>
      <h2 class="book-sub" id="dates-title"><?= e(t('doctor.dates_title')) ?></h2>
      <ul class="date-chips" id="dates" aria-labelledby="dates-title" data-indicator>
        <?php foreach ($chips as $d):
            $top = $d === date('Y-m-d') ? t('status.today') : ($d === date('Y-m-d', strtotime('tomorrow')) ? t('status.tomorrow') : fmt_date($d, 'D'));
            $open = count(array_filter($days[$d], fn($r) => $r['state'] === 'open'));
            $sub = $open > 1 ? tn('doctor.sessions', $open) : fmt_time(array_values(array_filter($days[$d], fn($r) => $r['state'] === 'open'))[0]['schedule']['start_time']); ?>
          <li><a class="chip date-chip" href="<?= e(base_url('book.php?doctor=' . $id . '&date=' . $d . ($more ? '&more=1' : '') . $rq)) ?>#sessions"<?= $d === $chosen ? ' aria-current="date"' : '' ?>><span class="date-chip__top"><?= e($top) ?></span> <span class="date-chip__day"><?= e(fmt_date($d, 'j M')) ?></span> <span class="date-chip__sub"><?= e($sub) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($hasMore): ?>
        <a class="btn btn--line book-more" href="<?= e(base_url('book.php?doctor=' . $id . '&date=' . $chosen . '&more=1' . $rq)) ?>#dates"><?= e(t('doctor.more')) ?></a>
      <?php endif; ?>

      <h2 class="book-sub" id="sessions"><?= e(t('book.sessions_on', ['date' => fmt_date($chosen, 'l j F')])) ?></h2>
      <ul class="slots">
        <?php foreach ($days[$chosen] as $r):
            $s = $r['schedule']; ?>
          <li class="slot<?= $r['state'] === 'open' ? '' : ' slot--off' ?>"<?= $r['state'] === 'open' ? ' data-expand' : '' ?>>
            <p class="slot__time"><strong><?= e(session_range($s)) ?></strong><?php if (trim((string)$s['room']) !== ''): ?> <span><?= e($s['room']) ?></span><?php endif; ?></p>
            <?php if ($r['state'] === 'open'): ?>
              <p class="slot__next"><?= e(t('book.next', ['n' => (int)$r['next']])) ?> <span><?= e(t('book.about', ['time' => fmt_time(estimated_time($s, (int)$r['next']))])) ?></span></p>
              <a class="btn btn--red slot__book" href="<?= e(base_url('book.php?schedule=' . (int)$s['id'] . '&date=' . $chosen . $rq)) ?>"
                 aria-label="<?= e(t('book.session_label', ['n' => (int)$r['next'], 'date' => fmt_date($chosen, 'l j F'), 'time' => fmt_time($s['start_time'])])) ?>"><?= e(t('board.book', ['n' => (int)$r['next']])) ?></a>
              <?php // Shown without JavaScript; site.js reveals the toggle and folds the details away ?>
              <button class="slot__toggle" type="button" aria-expanded="false" aria-controls="slot-more-<?= (int)$s['id'] ?>" hidden><?= e(t('book.slot_details')) ?></button>
              <div class="slot__more" id="slot-more-<?= (int)$s['id'] ?>">
                <p><?= e(tn('book.places_left', max(0, (int)$s['max_patients'] - (int)$r['booked']))) ?></p>
                <p><?= e((float)$doc['fee'] > 0 ? t('doctor.fee', ['fee' => money($doc['fee'])]) : t('doctor.fee_ask')) ?></p>
              </div>
            <?php else: ?>
              <p class="slot__state"><?= e(t(['full' => 'status.full', 'leave' => 'board.not_in'][$r['state']] ?? 'status.closed')) ?></p>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* ======================= Steps 2 and 3: details, review, confirm ======================= */
$sch = $scheduleId ? get_schedule($scheduleId) : null;
$doc = $sch ? get_doctor((int)$sch['doctor_id']) : null;
if (!$sch || !$doc || !valid_ymd($date)) $notFound();

$state = session_state($sch, $date);
$specialty = $doc['specialty_id'] ? get_specialty((int)$doc['specialty_id']) : null;
$step1 = 'book.php?doctor=' . (int)$doc['id'] . '&date=' . $date . $rq;
$blank = ['name' => '', 'phone' => '', 'nic' => '', 'age' => '', 'gender' => '', 'notes' => ''];
$action = $isPost ? $in('action') : 'show';
if ($isPost && !in_array($action, ['review', 'edit', 'confirm'], true)) $action = 'review'; // the old one-step form sent none

// Kept details (Review Focus 2): only after a confirm that found the session full or closed, only name and phone,
// used by the next details form and deleted in that same request (a shared device never shows them twice)
$draft = $_SESSION['book_draft'] ?? null;
if (!$isPost) unset($_SESSION['book_draft']);
if (!is_array($draft) || ($draft['at'] ?? 0) < time() - BOOK_DRAFT_TTL) $draft = null;
$keep = function (array $p): void {
    $_SESSION['book_draft'] = ['p' => ['name' => (string)$p['name'], 'phone' => (string)$p['phone']], 'at' => time()];
};

$p = $isPost ? $blank : array_merge($blank, $draft['p'] ?? [], $rep ? ['name' => (string)$rep['name'], 'phone' => (string)$rep['phone']] : []);
$badReplace = $replace !== '' && !$rep; // never booked as a plain booking: that would leave the old one standing too
$agree = false;
$errors = [];
$alert = ''; // why this time can't be booked, or why the booking is not made yet
$step = 2;
$token = '';

if ($isPost) {
    [$p, $errors] = validate_patient(['patient_name' => $in('patient_name'), 'phone' => $in('phone'), 'nic' => $in('nic'),
        'age' => $in('age'), 'gender' => $in('gender'), 'notes' => $in('notes')]);
    $agree = $in('agree') !== '';
    if (!$agree) $errors['agree'] = t('book.err_agree');
    $key = $scheduleId . '|' . $date . '|' . $p['phone'];
    $done = $_SESSION['book_done'][$key] ?? null;
    if (is_array($done) && (get_appointment_by_ref((string)$done['ref'])['status'] ?? '') !== 'booked') $done = null; // cancelled since
    $live = $_SESSION['book_tokens'][$key] ?? null;
    $isLive = is_array($live) && $in('token') !== '' && hash_equals((string)$live['token'], $in('token')) && $live['at'] >= time() - BOOK_TOKEN_TTL;
    $sameName = is_array($done) && mb_strtolower($done['name']) === mb_strtolower($p['name']);

    if ($action === 'edit') {
        $errors = [];
    } elseif ($errors) {
        // step 2 with the errors
    } elseif ($action === 'confirm' && !$isLive && is_array($done)) {
        redirect('booking.php?ref=' . urlencode($done['ref']) . '&new=1'); // already booked from this browser
    } elseif ($action === 'review' && $sameName) {
        redirect('booking.php?ref=' . urlencode($done['ref']) . '&new=1'); // the review page sent again after booking
    } elseif ($badReplace) {
        // step 2 with the error below
    } elseif ($state['state'] !== 'open') {
        if ($action === 'confirm') $keep($p);
    } elseif ($action === 'review') {
        $tokens = array_filter((array)($_SESSION['book_tokens'] ?? []), fn($t) => is_array($t) && $t['at'] >= time() - BOOK_TOKEN_TTL);
        $tokens[$key] = ['token' => bin2hex(random_bytes(32)), 'at' => time()];
        $_SESSION['book_tokens'] = $tokens;
        $token = $tokens[$key]['token'];
        $step = 3;
    } elseif (!$isLive) {
        $alert = t('book.err_token');
    } else {
        unset($_SESSION['book_tokens'][$key]); // used up before booking: a second confirm finds no live token
        $res = book_appointment($scheduleId, $date, $p, 'online', $replace !== '' ? $replace : null);
        if ($res['ok']) {
            $ref = $res['appointment']['ref'];
            if ($replace !== '') {
                unset($_SESSION['book_replace'][$replace]);
                $_SESSION['moved'][$ref] = $replace; // booking.php says the old one is cancelled
            }
            $_SESSION['my_refs'][] = $ref;
            $_SESSION['book_done'] = array_slice([$key => ['ref' => $ref, 'name' => $p['name']]] + (array)($_SESSION['book_done'] ?? []), 0, 20, true);
            unset($_SESSION['book_draft']);
            $_SESSION['ticket_flip'] = $ref; // booking.php flips the number in once, on this redirect only
            redirect('booking.php?ref=' . urlencode($ref) . '&new=1');
        }
        $alert = $res['error'];
        $keep($p);
        $state = session_state($sch, $date);
    }
}
if ($alert === '' && $badReplace) $alert = t('book.err_replace_expired'); // an honest visitor only lacks the binding once it timed out
if ($alert === '' && $state['state'] !== 'open') {
    // A patient who had the form open hears that it "just filled up"; a visitor arriving from a link, that it is full
    $alert = $isPost ? booking_state_error($state['state'])
        : t(['full' => 'book.state_full', 'closed' => 'book.state_closed', 'leave' => 'book.state_leave', 'invalid' => 'book.err_invalid', 'walkin' => 'book.err_walkin'][$state['state']] ?? 'book.err_other');
}

$open = $state['state'] === 'open';
// The form stays for a patient who has typed their details, unless the time can never be booked (walk-in, wrong day)
$showForm = $open || ($isPost && in_array($state['state'], ['full', 'closed', 'leave'], true));
$number = $open ? (int)$state['next'] : 0;
$est = $open ? fmt_time(estimated_time($sch, $number)) : '';
$range = session_range($sch) . (trim((string)$sch['room']) !== '' ? ', ' . $sch['room'] : '');
$longDate = fmt_date($date, 'l j F Y');
$formAction = base_url('book.php?schedule=' . $scheduleId . '&date=' . $date . $rq); // keeps the address for the language switch

// Phones: the summary bar takes the place of the usual bottom bar while a number is on offer
if ($open) {
    $bottomBar = '<aside class="bottom-bar bottom-bar--summary" aria-label="' . e(t('book.summary')) . '">'
        . '<span class="bottom-bar__doc">' . e($doc['name']) . '</span>'
        . '<span class="bottom-bar__when">' . e(t('book.bar_when', ['date' => fmt_date($date, 'D j M'), 'n' => $number])) . '</span></aside>';
}

$pageTitle = t('book.page_title', ['doctor' => $doc['name']]);
$active = 'doctors';
require __DIR__ . '/includes/header.php';

/** One labelled input with its hint and error, joined by aria-describedby */
$field = function (string $name, string $label, string $attrs = '', string $hint = '') use ($p, $errors): void {
    $key = $name === 'patient_name' ? 'name' : $name;
    $ids = trim(($hint !== '' ? "h-$name " : '') . (isset($errors[$name]) ? "e-$name" : '')); ?>
  <div class="field">
    <label for="f-<?= e($name) ?>"><?= e($label) ?></label>
    <?php if ($hint !== ''): ?><p class="field__hint" id="h-<?= e($name) ?>"><?= e($hint) ?></p><?php endif; ?>
    <input id="f-<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($p[$key] ?? '') ?>" <?= $attrs ?><?= $ids !== '' ? ' aria-describedby="' . e($ids) . '"' : '' ?><?= isset($errors[$name]) ? ' aria-invalid="true"' : '' ?>>
    <?php if (isset($errors[$name])): ?><p class="field__error" id="e-<?= e($name) ?>"><?= e($errors[$name]) ?></p><?php endif; ?>
  </div>
<?php };
$genders = ['female' => t('book.female'), 'male' => t('book.male'), 'other' => t('book.other')];
?>
<section class="section book">
  <div class="wrap">
    <?= breadcrumbs([[t('nav.home'), 'index.php'], [t('nav.doctors'), 'doctors.php'], [$doc['name'], 'doctor.php?id=' . (int)$doc['id']], [t('book.crumb')]]) ?>
    <?= step_indicator($step) ?>
    <h1><?= e(t($step === 3 ? 'book.h1_3' : 'book.h1_2')) ?></h1>
    <?= $replacing ?>

<?php if ($step === 3): ?>
    <p class="lead book-lead"><?= e(t('book.confirm_lead')) ?></p>
    <div class="book-grid book-grid--review">
      <section class="card review" aria-labelledby="review-title">
        <h2 class="sr-only" id="review-title"><?= e(t('book.summary')) ?></h2>
        <div class="review__number">
          <span class="review__label"><?= e(t('book.number')) ?></span>
          <strong class="review__no"><?= e(t('book.number_n', ['n' => $number])) ?></strong>
          <span class="review__est"><?= e(t('book.about', ['time' => $est])) ?></span>
          <small class="review__note"><?= e(t('book.number_note')) ?></small>
        </div>
        <dl class="facts">
          <div><dt><?= e(t('book.doctor')) ?></dt><dd><?= e($doc['name']) ?><?php if ($specialty): ?><small><?= e(spec_name($specialty)) ?></small><?php endif; ?></dd></div>
          <div><dt><?= e(t('book.date')) ?></dt><dd><?= e($longDate) ?></dd></div>
          <div><dt><?= e(t('book.session')) ?></dt><dd><?= e($range) ?></dd></div>
          <div><dt><?= e(t('book.patient')) ?></dt><dd><?= e($p['name']) ?></dd></div>
          <div><dt><?= e(t('book.mobile')) ?></dt><dd><?= e($p['phone']) ?></dd></div>
          <?php if ($p['nic'] !== ''): ?><div><dt><?= e(t('book.nic_short')) ?></dt><dd><?= e($p['nic']) ?></dd></div><?php endif; ?>
          <?php if ($p['age'] !== ''): ?><div><dt><?= e(t('book.age_short')) ?></dt><dd><?= e(t('book.age_years', ['n' => (int)$p['age']])) ?></dd></div><?php endif; ?>
          <?php if ($p['gender'] !== ''): ?><div><dt><?= e(t('book.gender_short')) ?></dt><dd><?= e($genders[$p['gender']]) ?></dd></div><?php endif; ?>
          <?php if ($p['notes'] !== ''): ?><div><dt><?= e(t('book.note_short')) ?></dt><dd class="facts__note"><?= nl2br(e($p['notes'])) ?></dd></div><?php endif; ?>
        </dl>
        <?= booking_fees((float)$doc['fee'], true) ?>
      </section>
      <form class="review__actions" method="post" action="<?= e($formAction) ?>" data-progress>
        <?= csrf_field() ?>
        <input type="hidden" name="schedule" value="<?= (int)$scheduleId ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <input type="hidden" name="patient_name" value="<?= e($p['name']) ?>">
        <input type="hidden" name="phone" value="<?= e($p['phone']) ?>">
        <input type="hidden" name="nic" value="<?= e($p['nic']) ?>">
        <input type="hidden" name="age" value="<?= e($p['age']) ?>">
        <input type="hidden" name="gender" value="<?= e($p['gender']) ?>">
        <input type="hidden" name="notes" value="<?= e($p['notes']) ?>">
        <input type="hidden" name="agree" value="1">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <?php if ($replace !== ''): ?><input type="hidden" name="replace" value="<?= e($replace) ?>"><?php endif; ?>
        <button class="btn btn--red btn--lg btn--block" type="submit" name="action" value="confirm" data-busy="<?= e(t('book.busy_confirm')) ?>"><?= icon('check') ?><?= e(t('book.confirm')) ?></button>
        <button class="btn btn--line btn--block" type="submit" name="action" value="edit" data-busy="<?= e(t('form.busy')) ?>"><?= e(t('book.edit')) ?></button>
      </form>
    </div>

<?php else: ?>
    <div class="book-grid">
      <aside class="card book-summary" aria-labelledby="summary-title">
        <h2 class="book-summary__title" id="summary-title"><?= e(t('book.summary')) ?></h2>
        <div class="book-doc">
          <?= shield($doc, 'sm') ?>
          <p class="book-doc__text"><strong class="book-doc__name"><?= e($doc['name']) ?></strong><?php if ($specialty): ?> <span class="book-doc__spec"><?= e(spec_name($specialty)) ?></span><?php endif; ?></p>
        </div>
        <dl class="facts">
          <div><dt><?= e(t('book.date')) ?></dt><dd><?= e($longDate) ?></dd></div>
          <div><dt><?= e(t('book.session')) ?></dt><dd><?= e($range) ?></dd></div>
          <?php if ($open): ?>
            <div class="facts__number"><dt><?= e(t('book.number')) ?></dt><dd><strong><?= e(t('book.number_n', ['n' => $number])) ?></strong><small><?= e(t('book.about', ['time' => $est])) ?></small></dd></div>
          <?php endif; ?>
        </dl>
        <?= booking_fees((float)$doc['fee'], true) ?>
        <a class="book-summary__change" href="<?= e(base_url($step1)) ?>"><?= icon('calendar') ?><?= e(t('book.change_time')) ?></a>
      </aside>

      <div class="book-main">
        <?php if ($alert !== ''): ?>
          <div class="alert alert--error" role="alert"<?= $isPost ? ' tabindex="-1" data-focus' : '' ?>>
            <?= icon('alert') ?>
            <div>
              <p><?= e($alert) ?></p>
              <?php if ($state['state'] === 'walkin'): ?>
                <p><a class="btn btn--line" href="<?= e(base_url('opd.php')) ?>"><?= e(t('doctor.walk_in_link')) ?></a></p>
              <?php elseif (!$open): ?>
                <?php if ($showForm): ?><p class="alert__more"><?= e(t('book.details_kept')) ?></p><?php endif; ?>
                <p><a class="btn" href="<?= e(base_url($step1)) ?>"><?= icon('calendar') ?><?= e(t('book.choose_other')) ?></a></p>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($errors): ?>
          <div class="alert alert--error" role="alert" id="book-errors" tabindex="-1" data-focus>
            <?= icon('alert') ?>
            <div>
              <p><?= e(t('book.errors_title')) ?></p>
              <ul class="alert__list">
                <?php foreach ($errors as $name => $msg): ?><li><a href="#f-<?= e($name) ?>"><?= e($msg) ?></a></li><?php endforeach; ?>
              </ul>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($showForm): ?>
        <form class="book-form" method="post" action="<?= e($formAction) ?>" novalidate>
          <?= csrf_field() ?>
          <input type="hidden" name="schedule" value="<?= (int)$scheduleId ?>">
          <input type="hidden" name="date" value="<?= e($date) ?>">
          <?php if ($replace !== ''): ?><input type="hidden" name="replace" value="<?= e($replace) ?>"><?php endif; ?>
          <div class="hp" aria-hidden="true"><label><?= e(t('form.website')) ?> <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

          <?php $field('patient_name', t('book.name'), 'autocomplete="name" autocapitalize="words" spellcheck="false" required minlength="2" maxlength="120" data-error-required="' . e(t('book.err_name')) . '" data-error-length="' . e(t('book.err_name')) . '"'); ?>
          <?php $field('phone', t('book.phone'), 'type="tel" inputmode="tel" autocomplete="tel" required maxlength="20" placeholder="07X XXX XXXX" data-error-required="' . e(t('book.err_phone')) . '" data-error-pattern="' . e(t('book.err_phone')) . '"', t('book.phone_hint')); ?>
          <div class="field-row">
            <?php $field('nic', t('book.nic'), 'maxlength="12" autocapitalize="characters" autocomplete="off" spellcheck="false"'); ?>
            <?php $field('age', t('book.age'), 'type="number" min="0" max="120" inputmode="numeric" autocomplete="off"'); ?>
          </div>
          <fieldset class="field field--group">
            <legend class="field__label"><?= e(t('book.gender')) ?></legend>
            <div class="radios">
              <?php foreach ($genders as $v => $l): ?>
                <label class="check"><input type="radio" name="gender" value="<?= e($v) ?>"<?= $p['gender'] === $v ? ' checked' : '' ?>> <?= e($l) ?></label>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <div class="field">
            <label for="f-notes"><?= e(t('book.notes')) ?></label>
            <textarea id="f-notes" name="notes" rows="3" maxlength="500"><?= e($p['notes']) ?></textarea>
          </div>
          <div class="field">
            <label class="check"><input id="f-agree" type="checkbox" name="agree" value="1"<?= $agree ? ' checked' : '' ?><?= isset($errors['agree']) ? ' aria-invalid="true" aria-describedby="e-agree"' : '' ?>> <span><?= e(t('book.agree')) ?></span></label>
            <?php if (isset($errors['agree'])): ?><p class="field__error" id="e-agree"><?= e($errors['agree']) ?></p><?php endif; ?>
          </div>
          <button class="btn btn--lg btn--block book-form__submit" type="submit" name="action" value="review" data-busy="<?= e(t('book.busy_review')) ?>"><?= e(t('book.review')) ?></button>
          <p class="book-form__hint"><?= e(t('book.review_hint')) ?></p>
        </form>
        <?php endif; ?>
      </div>
    </div>
<?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

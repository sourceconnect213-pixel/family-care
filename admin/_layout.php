<?php
require_once __DIR__ . '/../includes/functions.php';

function admin_header(string $title, string $active = ''): void
{
    $admin = current_admin();
    $inbox = $admin ? new_enquiry_count() : 0;
    $groups = [
        '' => [
            'dashboard'    => ['index.php', 'Dashboard'],
            'inbox'        => ['inbox.php', 'Inbox' . ($inbox ? " ($inbox new)" : '')],
        ],
        'Patients' => [
            'appointments' => ['appointments.php', 'Appointments'],
            'doctors'      => ['doctors.php', 'Doctors & sessions'],
            'leaves'       => ['leaves.php', 'Doctor leave'],
            'doctor_logins' => ['doctor_accounts.php', 'Doctor logins', 'main'],
        ],
        'Website' => [
            'content'      => ['content.php', 'Home page'],
            'specialties'  => ['specialties.php', 'Departments'],
            'services'     => ['services.php', 'General services'],
            'packages'     => ['packages.php', 'Health checks'],
            'pages'        => ['pages.php', 'Pages'],
            'posts'        => ['posts.php', 'Health tips & news'],
            'vacancies'    => ['vacancies.php', 'Careers'],
            'courses'      => ['courses.php', setting('academy_short') . ' Academy'],
        ],
        'Settings' => [
            'settings'     => ['settings.php', 'Hospital settings', 'main'],
            'sms'          => ['sms.php', 'SMS messages', 'main'],
            'translations' => ['translations.php', 'Translations', 'main'],
            'account'      => ['account.php', ($admin['role'] ?? '') === 'main' ? 'Staff accounts' : 'My account'],
        ],
    ];
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | Admin | <?= e(setting('hospital_name')) ?></title>
<link rel="icon" href="../assets/img/favicon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600&family=Source+Sans+3:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/admin.css?v=6">
</head>
<body class="admin">
<?php if ($admin): ?>
<aside class="side">
  <a class="side__brand" href="index.php">
    <img src="../assets/img/logo.png" alt="" width="34" height="43">
    <span><strong><?= e(setting('hospital_name')) ?></strong><small>Admin panel</small></span>
  </a>
  <nav aria-label="Admin">
    <?php foreach ($groups as $group => $nav): ?>
      <?php if ($group): ?><span class="side__group"><?= e($group) ?></span><?php endif; ?>
      <?php foreach ($nav as $key => $item): [$href, $label] = $item; if (($item[2] ?? '') === 'main' && ($admin['role'] ?? '') !== 'main') continue; ?>
        <a href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?><?= $key === 'inbox' && $inbox ? ' class="has-new"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
  <div class="side__foot">
    <span>Signed in as <strong><?= e($admin['name']) ?></strong><br><small><?= e(ADMIN_ROLES[$admin['role']] ?? '') ?></small></span>
    <a href="../index.php" target="_blank" rel="noopener">View website</a>
    <form method="post" action="logout.php"><?= csrf_field() ?><button type="submit" class="linkish">Sign out</button></form>
  </div>
</aside>
<?php endif; ?>
<main class="main<?= $admin ? '' : ' main--solo' ?>">
  <?php if ($admin): ?><h1 class="main__title"><?= e($title) ?></h1><?php endif; ?>
  <?= render_flash() ?>
<?php
}

function admin_footer(): void
{
    echo "</main>\n</body>\n</html>\n";
}

function status_badge(string $status): string
{
    return '<span class="badge badge--' . e($status) . '">' . e(STATUSES[$status] ?? $status) . '</span>';
}

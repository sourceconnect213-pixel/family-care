<?php
require __DIR__ . '/_layout.php';
require_main();
$pdo = db();

// The preview frame is in edit mode only for this browser session (includes/editor.php)
$_SESSION['fc_editor'] = 1;

if (is_post()) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if (!hash_equals(csrf_token(), input_str($_POST, 'csrf'))) {
        http_response_code(400);
        exit(json_encode(['ok' => false, 'error' => 'Your session has expired. Reload the page and try again.']));
    }
    $type = input_str($_POST, 'type');
    $key = input_str($_POST, 'key');
    $action = input_str($_POST, 'action');
    if ($action === 'describe') {
        $d = fc_edit_describe($type, $key);
        exit(json_encode($d ? ['ok' => true] + $d : ['ok' => false, 'error' => 'This text cannot be changed here.'], JSON_UNESCAPED_UNICODE));
    }
    if ($action === 'save') {
        $err = fc_edit_save($type, $key, input_str($_POST, 'en'), isset($_POST['si']) ? input_str($_POST, 'si') : null);
        exit(json_encode($err === null ? ['ok' => true, 'message' => 'Saved. The preview shows the change.'] : ['ok' => false, 'error' => $err], JSON_UNESCAPED_UNICODE));
    }
    http_response_code(400);
    exit(json_encode(['ok' => false, 'error' => 'Unknown request.']));
}

$pages = [
    'index.php' => 'Home',
    'doctors.php' => 'Find a doctor',
    'opd.php' => 'OPD',
    'timetable.php' => 'Weekly timetable',
    'services.php' => 'Services',
    'health-checks.php' => 'Health checks',
    'reports.php' => 'Lab reports',
    'check.php' => 'Check or cancel a booking',
    'account.php' => 'Patient account',
    'news.php' => 'Health tips & news',
    'gallery.php' => 'Photos & videos',
    'careers.php' => 'Careers',
    'academy.php' => 'Training',
    'contact.php' => 'Contact',
];
$doc = $pdo->query('SELECT id, name FROM doctors WHERE active = 1 AND (pending IS NULL OR pending = 0) ORDER BY name LIMIT 1')->fetch();
if ($doc) $pages['doctor.php?id=' . (int)$doc['id']] = 'A doctor\'s page (' . $doc['name'] . ')';

$page = input_str($_GET, 'page');
if (!isset($pages[$page])) $page = 'index.php';
$lang = input_str($_GET, 'lang') === 'si' ? 'si' : 'en';
$src = base_url($page) . (str_contains($page, '?') ? '&' : '?') . 'lang=' . $lang . '&fc_edit=1';

admin_header('Visual editor', 'editor');
?>
<div class="editor" data-csrf="<?= e(csrf_token()) ?>">
  <form class="editor__bar" method="get">
    <label>Page
      <select name="page" onchange="this.form.submit()">
        <?php foreach ($pages as $k => $l): ?><option value="<?= e($k) ?>"<?= $k === $page ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Language
      <select name="lang" onchange="this.form.submit()">
        <option value="en"<?= $lang === 'en' ? ' selected' : '' ?>>English</option>
        <option value="si"<?= $lang === 'si' ? ' selected' : '' ?>>සිංහල (Sinhala)</option>
      </select>
    </label>
    <noscript><button class="btn btn--navy btn--small" type="submit">Show</button></noscript>
    <div class="editor__switches" role="group" aria-label="Preview">
      <button type="button" class="btn btn--ghost btn--small" id="ed-mode" aria-pressed="true">Edit mode: on</button>
      <button type="button" class="btn btn--ghost btn--small" id="ed-size" aria-pressed="false">Phone view</button>
      <a class="btn btn--ghost btn--small" href="<?= e(base_url($page) . (str_contains($page, '?') ? '&' : '?') . 'lang=' . $lang) ?>" target="_blank" rel="noopener">Open the real page</a>
    </div>
  </form>
  <p class="muted editor__help">Click any text with a dashed outline to change it. Turn <strong>Edit mode</strong> off to click links and move around the site. Changes show on the live website as soon as you save.</p>

  <div class="editor__work">
    <div class="editor__frame-wrap" id="ed-wrap">
      <iframe id="ed-frame" class="editor__frame" src="<?= e($src) ?>" title="Website preview"></iframe>
    </div>
    <aside class="panel editor__panel" aria-labelledby="ed-title">
      <h2 id="ed-title">Change a text</h2>
      <div id="ed-status" class="editor__status" role="status" aria-live="polite"></div>
      <div id="ed-empty">
        <p>Click a text in the preview to change it here, in English and Sinhala.</p>
        <p class="muted">Doctors, department pages, articles, photos and prices are changed on their own pages:
          <a href="doctors.php">Doctors</a>, <a href="specialties.php">Departments</a>, <a href="pages.php">Pages</a>,
          <a href="posts.php">Health tips &amp; news</a>, <a href="media.php">Photos &amp; videos</a>,
          <a href="packages.php">Health checks</a>, <a href="settings.php">Hospital settings</a>.</p>
      </div>
      <div id="ed-choices" class="editor__choices" hidden>
        <p class="muted">This part has more than one text. Choose one:</p>
        <div id="ed-choice-list"></div>
      </div>
      <form id="ed-form" class="stack" hidden>
        <p class="muted editor__key" id="ed-key"></p>
        <label><span id="ed-en-label">English</span> <textarea id="ed-en" name="en" rows="3"></textarea></label>
        <label id="ed-si-wrap">සිංහල (Sinhala) <span class="help">Leave empty to use the English text.</span> <textarea id="ed-si" name="si" rows="3" lang="si"></textarea></label>
        <p class="muted" id="ed-ph" hidden></p>
        <div class="editor__actions">
          <button class="btn btn--red" type="submit">Save</button>
          <button class="btn btn--ghost" type="button" id="ed-reset">Back to the original text</button>
        </div>
      </form>
    </aside>
  </div>
</div>
<script>
(function () {
  var root = document.querySelector('.editor');
  var csrf = root.getAttribute('data-csrf');
  var frame = document.getElementById('ed-frame');
  var form = document.getElementById('ed-form');
  var statusBox = document.getElementById('ed-status');
  var en = document.getElementById('ed-en'), si = document.getElementById('ed-si');
  var current = null, editMode = true;

  function say(text, bad) {
    statusBox.textContent = text;
    statusBox.className = 'editor__status' + (text ? (bad ? ' alert alert--error' : ' alert alert--success') : '');
  }
  function post(data) {
    var body = new URLSearchParams(data);
    body.set('csrf', csrf);
    return fetch('editor.php', { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); });
  }
  function show(d) {
    current = d;
    document.getElementById('ed-empty').hidden = true;
    form.hidden = false;
    document.getElementById('ed-key').textContent = d.type === 's' ? 'Hospital detail: ' + d.label : 'Text: ' + d.key;
    document.getElementById('ed-en-label').textContent = d.type === 's' ? d.label : 'English';
    en.value = d.en || '';
    var isText = d.type === 't';
    document.getElementById('ed-si-wrap').hidden = !isText;
    si.value = isText ? (d.si || '') : '';
    en.rows = si.rows = d.multiline ? 6 : 3;
    var ph = document.getElementById('ed-ph');
    ph.hidden = !(d.placeholders && d.placeholders.length);
    ph.textContent = ph.hidden ? '' : 'Keep ' + d.placeholders.join(', ') + ' exactly as they are: the website puts the real value there.';
    document.getElementById('ed-reset').hidden = !isText;
    en.focus();
  }
  function describe(item) {
    say('');
    return post({ action: 'describe', type: item.t, key: item.k }).then(function (d) {
      if (!d.ok) { say(d.error, true); return; }
      show(d);
    }).catch(function () { say('Could not load this text. Check the connection and try again.', true); });
  }

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data) return;
    if (e.data.type === 'fc-edit-ready') {
      frame.contentWindow.postMessage({ type: 'fc-edit-mode', edit: editMode }, location.origin);
    } else if (e.data.type === 'fc-edit-pick') {
      var items = e.data.items || [];
      var choices = document.getElementById('ed-choices'), list = document.getElementById('ed-choice-list');
      list.textContent = '';
      choices.hidden = items.length < 2;
      items.forEach(function (it, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn--ghost btn--small';
        b.textContent = (it.t === 's' ? 'Hospital detail: ' : '') + it.k;
        b.addEventListener('click', function () { describe(it); });
        list.appendChild(b);
      });
      if (items[0]) describe(items[0]);
    }
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (!current) return;
    var data = { action: 'save', type: current.type, key: current.key, en: en.value };
    if (current.type === 't') data.si = si.value;
    say('Saving…');
    post(data).then(function (d) {
      if (!d.ok) { say(d.error, true); return; }
      say(d.message);
      frame.contentWindow.postMessage({ type: 'fc-edit-reload' }, location.origin);
    }).catch(function () { say('Not saved: check the connection and try again.', true); });
  });

  document.getElementById('ed-reset').addEventListener('click', function () {
    if (!current || current.type !== 't') return;
    if (!confirm('Put back the original English and Sinhala text for this part?')) return;
    en.value = current.en_default || '';
    si.value = current.si_default || '';
    form.requestSubmit();
  });

  var modeBtn = document.getElementById('ed-mode');
  modeBtn.addEventListener('click', function () {
    editMode = !editMode;
    modeBtn.setAttribute('aria-pressed', editMode ? 'true' : 'false');
    modeBtn.textContent = 'Edit mode: ' + (editMode ? 'on' : 'off');
    frame.contentWindow.postMessage({ type: 'fc-edit-mode', edit: editMode }, location.origin);
  });
  var sizeBtn = document.getElementById('ed-size');
  sizeBtn.addEventListener('click', function () {
    var phone = sizeBtn.getAttribute('aria-pressed') !== 'true';
    sizeBtn.setAttribute('aria-pressed', phone ? 'true' : 'false');
    document.getElementById('ed-wrap').classList.toggle('editor__frame-wrap--phone', phone);
  });
})();
</script>
<?php admin_footer(); ?>

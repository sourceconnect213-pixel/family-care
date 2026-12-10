// Admin and doctor portal menu. Without JavaScript the Menu link opens the sheet through #admin-menu:target
// (admin/_layout.php, portal/_layout.php). Here it becomes a toggle: below 1024px it opens the sheet, on wider
// screens it folds the left menu away; aria-expanded follows what is shown, Escape closes the sheet.
document.addEventListener('DOMContentLoaded', function () {
  var menu = document.getElementById('admin-menu');
  var btn = document.querySelector('a.menu-btn[href="#admin-menu"]');
  if (!menu || !btn) return;
  var body = document.body;
  var shown = function () { return getComputedStyle(menu).display !== 'none'; };
  var sync = function () { btn.setAttribute('aria-expanded', shown() ? 'true' : 'false'); };
  var toggle = function (e) { if (e) e.preventDefault(); body.classList.toggle('menu-toggled'); sync(); };

  var wide = function () { return matchMedia('(min-width: 64rem)').matches; };
  // Loaded with #admin-menu in the URL (Menu link followed before the script ran): :target keeps the sheet open and
  // replaceState does not re-evaluate it, so navigate to an empty fragment first, then drop the '#'. The sheet then
  // starts closed and the Menu button toggles it from here.
  if (location.hash === '#admin-menu') {
    location.replace(location.pathname + location.search + '#');
    history.replaceState(null, '', location.pathname + location.search);
  }
  btn.setAttribute('role', 'button');
  btn.addEventListener('click', toggle);
  btn.addEventListener('keydown', function (e) { if (e.key === ' ') toggle(e); });
  menu.querySelector('.menu-close').addEventListener('click', function (e) { if (body.classList.contains('menu-toggled')) toggle(e); btn.focus(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && body.classList.contains('menu-toggled') && !wide()) { toggle(e); btn.focus(); }
  });
  addEventListener('resize', sync);
  sync();
});

// Show / hide password: every password box gets a button that switches it to plain text and back. It is a toggle
// (aria-pressed) whose label stays "Show password"; it runs on all admin and portal pages, sign-in and setup included.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('input[type="password"]').forEach(function (input) {
    var wrap = document.createElement('span');
    wrap.className = 'pw';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw__btn';
    btn.textContent = 'Show';
    btn.setAttribute('aria-label', 'Show password');
    btn.setAttribute('aria-pressed', 'false');
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      input.focus();
    });
    wrap.appendChild(btn);
    // Never leave a password visible in a form that is sent (browsers may save text fields in autofill)
    if (input.form) input.form.addEventListener('submit', function () {
      input.type = 'password'; btn.textContent = 'Show'; btn.setAttribute('aria-pressed', 'false');
    });
  });
});

// Front desk booking: the extra-session time shows (and is needed) only when an extra session is picked
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('select[data-extra-session]').forEach(function (select) {
    var box = select.form && select.form.querySelector('.extra-time');
    if (!box) return;
    var input = box.querySelector('input');
    function sync() {
      var extra = select.value.indexOf('new:') === 0;
      box.hidden = !extra;
      input.required = extra;
    }
    select.addEventListener('change', sync);
    sync();
  });
});

// Front desk booking: show the picked doctor's usual fee under the Doctor fee box
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('select[data-extra-session]').forEach(function (select) {
    var note = select.form && select.form.querySelector('[data-usual-fee]');
    if (!note) return;
    function sync() {
      var opt = select.options[select.selectedIndex];
      var fee = opt ? parseFloat(opt.getAttribute('data-fee') || '') : NaN;
      note.textContent = isNaN(fee) ? '' : fee > 0 ? ' (Rs. ' + fee.toLocaleString('en-US') + ')' : ' (not set for this doctor)';
    }
    select.addEventListener('change', sync);
    sync();
  });
});

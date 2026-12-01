// F Care Hospital public site. Everything here is an enhancement: every page works without JavaScript.

// Menu sheet (includes/header.php). Without JavaScript the menu button is a link to #menu and the sheet
// opens through :target. Here the button becomes a toggle: aria-expanded, focus kept inside the sheet
// while it is open, Escape or "Close menu" closes it and focus goes back to the button.
document.addEventListener('DOMContentLoaded', function () {
  var sheet = document.getElementById('menu');
  var openers = Array.prototype.slice.call(document.querySelectorAll('a[href="#menu"]'));
  if (!sheet || !openers.length) return;
  var closer = sheet.querySelector('.sheet__close');
  var lastOpener = openers[0];
  var isOpen = false;

  function focusable() {
    return Array.prototype.filter.call(
      sheet.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'),
      function (el) { return el.getClientRects().length > 0; }
    );
  }

  function setExpanded(open) {
    openers.forEach(function (a) { a.setAttribute('aria-expanded', open ? 'true' : 'false'); });
  }

  function open(from) {
    lastOpener = from || lastOpener;
    isOpen = true;
    sheet.classList.add('is-open');
    setExpanded(true);
    sheet.focus(); // a screen reader announces the dialog by its title, "Menu"; Tab then reaches "Close menu"
  }

  function close() {
    isOpen = false;
    sheet.classList.remove('is-open');
    setExpanded(false);
    // Opened from a #menu address: leave it the way the no-JavaScript close link does, without a history entry
    if (location.hash === '#menu') location.replace('#menu-closed');
    if (lastOpener && lastOpener.getClientRects().length) lastOpener.focus({ preventScroll: true }); // the page stays where it was
  }

  function asButton(link, action) {
    link.setAttribute('role', 'button');
    link.addEventListener('click', function (e) { e.preventDefault(); action(link); });
    link.addEventListener('keydown', function (e) {
      if (e.key === ' ') { e.preventDefault(); action(link); } // buttons answer Space as well as Enter
    });
  }

  openers.forEach(function (a) {
    a.setAttribute('aria-controls', 'menu');
    asButton(a, function (link) { if (isOpen) close(); else open(link); });
  });
  if (closer) {
    closer.setAttribute('aria-controls', 'menu');
    asButton(closer, close);
  }
  setExpanded(false);

  document.addEventListener('keydown', function (e) {
    if (!isOpen) return;
    if (e.key === 'Escape') {
      e.preventDefault();
      close();
    } else if (e.key === 'Tab') {
      var items = focusable();
      if (!items.length) return;
      var first = items[0], last = items[items.length - 1], here = document.activeElement;
      if (e.shiftKey && (here === first || here === sheet || !sheet.contains(here))) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && (here === last || !sheet.contains(here))) {
        e.preventDefault();
        first.focus();
      }
    }
  });
  // Focus that gets outside some other way (a screen reader's reading keys, a click on the page edge) comes back in
  document.addEventListener('focusin', function (e) {
    if (isOpen && !sheet.contains(e.target)) sheet.focus();
  });

  // Arrived at page.php#menu, or the address changed to #menu: the sheet already shows through :target, so take it over
  function fromAddress() { if (location.hash === '#menu' && !isOpen) open(openers[0]); }
  window.addEventListener('hashchange', fromAddress);
  fromAddress();
});

// Services tabs on the home page (both panels stay visible if JavaScript is off)
document.addEventListener('DOMContentLoaded', function () {
  var tabs = Array.prototype.slice.call(document.querySelectorAll('.svc__tabs [role="tab"]'));
  if (!tabs.length) return;
  function select(tab, focus) {
    tabs.forEach(function (t) {
      var on = t === tab;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
      document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
    });
    if (focus) tab.focus();
  }
  tabs.forEach(function (t, i) {
    t.addEventListener('click', function () { select(t); });
    t.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
        e.preventDefault();
        select(tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length], true);
      }
    });
  });
  select(tabs[0]);
});

// IHT course filter (academy.php). The level chips are links to ?level=, which filter on the server, so the page works
// without this. With JavaScript the same chips filter in place: they carry data-level, and so do the course cards.
document.addEventListener('DOMContentLoaded', function () {
  var chips = document.querySelectorAll('.chips .chip[data-level]');
  if (!chips.length) return;
  chips.forEach(function (chip) {
    chip.addEventListener('click', function (e) {
      e.preventDefault();
      var level = chip.getAttribute('data-level');
      chips.forEach(function (c) {
        var on = c === chip;
        c.classList.toggle('is-on', on);
        if (on) c.setAttribute('aria-current', 'true'); else c.removeAttribute('aria-current');
      });
      document.querySelectorAll('.course').forEach(function (card) { card.hidden = !!level && card.getAttribute('data-level') !== level; });
    });
  });
});

// Doctors directory (doctors.php). Every doctor's card is in the page and the chips are plain links, so the page works
// without this. Here typing and the chips filter the cards at once, with the same rules as filter_doctors() in PHP:
// the search text is found in the doctor's name or specialty (ignoring case), a specialty chip keeps one specialty,
// and "Available today" keeps the cards marked data-today="1". The count is a polite live region, so a screen reader
// hears "3 doctors" as you type. The address is kept in step, so the page can be shared or reloaded as it is.
document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('doctors-form');
  var list = document.getElementById('doctors-list');
  var count = document.getElementById('doctors-count');
  var empty = document.getElementById('doctors-empty');
  if (!form || !list || !count || !empty) return;

  var input = form.querySelector('input[name="q"]');
  var cards = Array.prototype.slice.call(list.querySelectorAll('.dir-card'));
  var chips = Array.prototype.slice.call(document.querySelectorAll('.dir-filters [data-chip]'));
  var path = form.getAttribute('action');
  var lang = (location.search.match(/[?&]lang=(en|si)(?:&|$)/) || [])[1]; // a shared link keeps its language
  var state = { q: input.value, specialty: '', today: false };
  chips.forEach(function (a) {
    if (a.getAttribute('aria-current') !== 'true') return;
    if (a.dataset.chip === 'specialty') state.specialty = a.dataset.id;
    if (a.dataset.chip === 'today') state.today = true;
  });

  function url(specialty, today) {
    var parts = [];
    if (specialty) parts.push('specialty=' + encodeURIComponent(specialty));
    var q = state.q.trim();
    if (q) parts.push('q=' + encodeURIComponent(q));
    if (today) parts.push('today=1');
    if (lang) parts.push('lang=' + lang);
    return path + (parts.length ? '?' + parts.join('&') : '');
  }

  function apply() {
    var q = state.q.trim().toLowerCase();
    var n = 0;
    cards.forEach(function (card) {
      var show = (!state.specialty || card.dataset.specialty === state.specialty) &&
        (!state.today || card.dataset.today === '1') &&
        (!q || card.dataset.name.toLowerCase().indexOf(q) !== -1 || card.dataset.spec.toLowerCase().indexOf(q) !== -1);
      card.hidden = !show;
      if (show) n++;
    });
    var text = (n === 1 ? count.dataset.one : count.dataset.other).replace('{n}', n);
    if (count.textContent !== text) count.textContent = text; // only a change is announced
    empty.hidden = n > 0;

    chips.forEach(function (a) {
      var kind = a.dataset.chip;
      var on = kind === 'all' ? !state.specialty : kind === 'today' ? state.today : state.specialty === a.dataset.id;
      // One source of truth: aria-current (what CSS styles and screen readers announce) follows the filter state; the
      // legacy is-on / aria-pressed markers are never used on these links
      if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      a.classList.remove('is-on');
      a.removeAttribute('aria-pressed');
      a.setAttribute('href', kind === 'today' ? url(state.specialty, !state.today) : url(kind === 'all' ? '' : a.dataset.id, state.today));
    });
    Array.prototype.forEach.call(form.querySelectorAll('input[type="hidden"]'), function (h) { h.remove(); });
    [['specialty', state.specialty], ['today', state.today ? '1' : '']].forEach(function (p) {
      if (!p[1]) return;
      var h = document.createElement('input');
      h.type = 'hidden'; h.name = p[0]; h.value = p[1];
      form.insertBefore(h, form.querySelector('button'));
    });
    if (window.history && history.replaceState) history.replaceState(null, '', url(state.specialty, state.today));
  }

  input.addEventListener('input', function () { state.q = input.value; apply(); });
  form.addEventListener('submit', function (e) { e.preventDefault(); input.blur(); }); // the list is already filtered
  chips.forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // let "open in a new tab" work
      e.preventDefault();
      if (a.dataset.chip === 'today') state.today = !state.today;
      else state.specialty = a.dataset.chip === 'all' ? '' : a.dataset.id;
      apply();
    });
  });
  apply();
});

// Booking flow (book.php, booking.php, check.php). Everything here is an extra: the flow works without it.
document.addEventListener('DOMContentLoaded', function () {
  // "Print or save as PDF" is a button only with JavaScript; without it the page shows a plain hint instead
  Array.prototype.forEach.call(document.querySelectorAll('[data-print]'), function (b) {
    b.hidden = false;
    b.addEventListener('click', function () { window.print(); });
  });
  Array.prototype.forEach.call(document.querySelectorAll('[data-print-hint]'), function (p) { p.hidden = true; });

  // Phones: the summary bar hides while a text field has focus, because the on-screen keyboard would cover it
  var form = document.querySelector('.book-form');
  if (form) {
    var typing = function (el) {
      return !!el && form.contains(el) && el.matches('input:not([type="checkbox"]):not([type="radio"]), textarea, select');
    };
    form.addEventListener('focusin', function (e) { if (typing(e.target)) document.body.classList.add('is-typing'); });
    form.addEventListener('focusout', function (e) { if (!typing(e.relatedTarget)) document.body.classList.remove('is-typing'); });
  }

  // "Confirm booking" sends once: a second click while the next page loads does nothing. The server refuses a second
  // booking anyway (single-use token); this just saves the round trip. Back restores the page, so allow sending again.
  var once = Array.prototype.slice.call(document.querySelectorAll('form[data-once]'));
  once.forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (f.getAttribute('data-sent')) { e.preventDefault(); return; }
      f.setAttribute('data-sent', '1');
    });
  });
  window.addEventListener('pageshow', function () { once.forEach(function (f) { f.removeAttribute('data-sent'); }); });
});

// What the page has to say after you sent something (the list of problems on a form, "This session just filled up",
// "Cancel this booking?", "Booking cancelled", "Message sent") is marked data-focus by the server. It takes focus, so a
// screen reader reads it and the next Tab goes on from there. Without JavaScript the form's address (#form-…) or the
// page order brings you to the same place.
document.addEventListener('DOMContentLoaded', function () {
  var say = document.querySelector('[data-focus]');
  if (say) {
    say.focus();
    // Opening the page at its #form-… address hands focus back to the page itself when the browser scrolls there;
    // once the page has loaded, put it back, unless the visitor has already moved on
    window.addEventListener('load', function () {
      setTimeout(function () { if (!document.activeElement || document.activeElement === document.body) say.focus(); }, 0);
    });
  }

  // A problem in the list takes you to its field, ready to type, with the field's label in view
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.alert__list a[href^="#"]');
    if (!a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    var field = document.getElementById(decodeURIComponent(a.getAttribute('href').slice(1)));
    if (!field || !field.matches('input, select, textarea')) return;
    e.preventDefault();
    (field.closest('.field') || field).scrollIntoView({ block: 'start' });
    field.focus({ preventScroll: true });
  });
});

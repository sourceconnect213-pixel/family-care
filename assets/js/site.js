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
    if (lastOpener && lastOpener.getClientRects().length) lastOpener.focus();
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

// IHT course filter chips
document.addEventListener('DOMContentLoaded', function () {
  var chips = document.querySelectorAll('.chips .chip');
  if (!chips.length) return;
  chips.forEach(function (chip) {
    chip.addEventListener('click', function () {
      chips.forEach(function (c) { c.classList.toggle('is-on', c === chip); c.setAttribute('aria-pressed', c === chip ? 'true' : 'false'); });
      var level = chip.getAttribute('data-level');
      document.querySelectorAll('.course').forEach(function (card) { card.hidden = !!level && card.getAttribute('data-level') !== level; });
    });
  });
});

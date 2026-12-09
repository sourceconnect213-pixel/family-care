// Care Hospital public site. Everything here is an enhancement: every page works without JavaScript.

// Sticky header (includes/header.php): compact once the sentinel, 48px down the page, has scrolled away above.
// Without JavaScript or IntersectionObserver the header simply stays sticky at full height.
document.addEventListener('DOMContentLoaded', function () {
  var header = document.querySelector('.site-header');
  var sentinel = document.querySelector('.header-sentinel');
  if (!header || !sentinel || !('IntersectionObserver' in window)) return;
  new IntersectionObserver(function (entries) {
    var e = entries[entries.length - 1];
    header.classList.toggle('is-compact', !e.isIntersecting && e.boundingClientRect.top < 0);
  }).observe(sentinel);
});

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
// the availability chips keep the cards whose data-days (offsets 0-6 with an open session) hold a wanted day (today 0,
// tomorrow 1, next 7 days any), and an experience chip keeps data-exp >= the minimum years. The count is a polite live region, so a screen reader
// hears "3 doctors" as you type. The address is kept in step, so the page can be shared or reloaded as it is.
// The rows that stay slide up into their new place (FLIP: transform only) and rows that come back fade in (opacity
// only), over --dur-2; with reduced motion every change is instant.
// adapted from 21st.dev: https://21st.dev/@rmahammad/components/animated-list
document.addEventListener('DOMContentLoaded', function () {
  var form = document.getElementById('doctors-form');
  var list = document.getElementById('doctors-list');
  var count = document.getElementById('doctors-count');
  var empty = document.getElementById('doctors-empty');
  if (!form || !list || !count || !empty) return;

  var input = form.querySelector('input[name="q"]');
  var cards = Array.prototype.slice.call(list.querySelectorAll('.doc-card'));
  var chips = Array.prototype.slice.call(document.querySelectorAll('.dir-filters [data-chip]'));
  var path = form.getAttribute('action');
  var lang = (location.search.match(/[?&]lang=(en|si)(?:&|$)/) || [])[1]; // a shared link keeps its language
  var sort = document.getElementById('dir-sort');
  var state = { q: input.value, specialty: '', when: '', exp: '' };
  var WANT = { today: [0], tomorrow: [1], week: [0, 1, 2, 3, 4, 5, 6] };
  chips.forEach(function (a) {
    if (a.getAttribute('aria-current') !== 'true') return;
    if (a.dataset.chip === 'specialty') state.specialty = a.dataset.id;
    if (a.dataset.chip === 'today' || a.dataset.chip === 'when') state.when = a.dataset.when;
    if (a.dataset.chip === 'exp') state.exp = a.dataset.exp === '0' ? '' : a.dataset.exp;
  });

  function url(specialty, when, exp) {
    var parts = [];
    if (specialty) parts.push('specialty=' + encodeURIComponent(specialty));
    var q = state.q.trim();
    if (q) parts.push('q=' + encodeURIComponent(q));
    if (when === 'today') parts.push('today=1'); else if (when) parts.push('when=' + when);
    if (exp) parts.push('exp=' + exp);
    if (sort && sort.value !== 'soon') parts.push('sort=' + sort.value);
    if (lang) parts.push('lang=' + lang);
    return path + (parts.length ? '?' + parts.join('&') : '');
  }

  var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)');
  function apply(animate) {
    var q = state.q.trim().toLowerCase();
    var n = 0;
    var moving = animate && list.animate && !(still && still.matches);
    // First: where each visible row is now (a row still sliding is first put back, so it is measured where it rests)
    var before = moving ? cards.map(function (card) {
      card.getAnimations().forEach(function (a) { a.cancel(); });
      if (card.hidden) return null;
      var r = card.getBoundingClientRect();
      return { x: r.left, y: r.top };
    }) : null;
    cards.forEach(function (card) {
      var show = (!state.specialty || card.dataset.specialty === state.specialty) &&
        (!state.when || (card.dataset.days || '').split(' ').some(function (d) { return d !== '' && WANT[state.when].indexOf(+d) !== -1; })) &&
        (!state.exp || +card.dataset.exp >= +state.exp) &&
        (!q || card.dataset.name.toLowerCase().indexOf(q) !== -1 || card.dataset.spec.toLowerCase().indexOf(q) !== -1);
      card.hidden = !show;
      if (show) n++;
    });
    var text = (n === 1 ? count.dataset.one : count.dataset.other).replace('{n}', n);
    if (count.textContent !== text) count.textContent = text; // only a change is announced
    empty.hidden = n > 0;
    if (moving) {
      // Last, Invert, Play: each row starts where it was and slides to where it is
      var css = getComputedStyle(document.documentElement);
      var timing = { duration: parseFloat(css.getPropertyValue('--dur-2')) || 200, easing: css.getPropertyValue('--ease-out').trim() || 'ease-out' };
      cards.forEach(function (card, i) {
        if (card.hidden) return;
        if (before[i] === null) { card.animate([{ opacity: 0 }, { opacity: 1 }], timing); return; }
        var r = card.getBoundingClientRect();
        var dx = before[i].x - r.left, dy = before[i].y - r.top;
        if (Math.abs(dx) >= 1 || Math.abs(dy) >= 1) card.animate([{ transform: 'translate(' + dx + 'px,' + dy + 'px)' }, { transform: 'none' }], timing);
      });
    }

    chips.forEach(function (a) {
      var kind = a.dataset.chip;
      var on = kind === 'all' ? !state.specialty : kind === 'specialty' ? state.specialty === a.dataset.id
        : kind === 'exp' ? (state.exp || '0') === a.dataset.exp : state.when === a.dataset.when;
      // One source of truth: aria-current (what CSS styles and screen readers announce) follows the filter state; the
      // legacy is-on / aria-pressed markers are never used on these links
      if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
      a.classList.remove('is-on');
      a.removeAttribute('aria-pressed');
      // a chip's link is the filters as they would be after pressing it (an active availability chip links to "any day")
      var spec = kind === 'all' ? '' : kind === 'specialty' ? a.dataset.id : state.specialty;
      var when = kind === 'today' || kind === 'when' ? (on ? '' : a.dataset.when) : state.when;
      var exp = kind === 'exp' ? (a.dataset.exp === '0' ? '' : a.dataset.exp) : state.exp;
      a.setAttribute('href', url(spec, when, exp));
    });
    Array.prototype.forEach.call(form.querySelectorAll('input[type="hidden"]'), function (h) { h.remove(); });
    [['specialty', state.specialty], [state.when === 'today' ? 'today' : 'when', state.when === 'today' ? '1' : state.when], ['exp', state.exp]].forEach(function (p) {
      if (!p[1]) return;
      var h = document.createElement('input');
      h.type = 'hidden'; h.name = p[0]; h.value = p[1];
      form.insertBefore(h, form.querySelector('button'));
    });
    if (window.history && history.replaceState) history.replaceState(null, '', url(state.specialty, state.when, state.exp));
  }

  input.addEventListener('input', function () { state.q = input.value; apply(true); });
  form.addEventListener('submit', function (e) { e.preventDefault(); input.blur(); }); // the list is already filtered
  if (sort) sort.addEventListener('change', function () { location.href = url(state.specialty, state.when, state.exp); }); // the order is the server's: reload
  chips.forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // let "open in a new tab" work
      e.preventDefault();
      var k = a.dataset.chip;
      if (k === 'today' || k === 'when') state.when = state.when === a.dataset.when ? '' : a.dataset.when;
      else if (k === 'exp') state.exp = a.dataset.exp === '0' ? '' : a.dataset.exp;
      else state.specialty = k === 'all' ? '' : a.dataset.id;
      apply(true);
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
});

// Step 1 of booking (book.php). (1) The date strip: an ink block sits behind the chosen date and slides to the date you
// tap, then the link goes on as usual. (2) Each open session's places left and fee fold under a "Places and fee" toggle;
// the height opens and closes over --dur-2. (3) Step 2: the name and phone are checked when you leave them, with the
// server's own messages (data-error-*), which the server still checks again. With reduced motion every change is instant.
// 21st.dev Booking Calendar (id 47780) was out of quota: built from the plan's description, no code ported.
document.addEventListener('DOMContentLoaded', function () {
  var css = getComputedStyle(document.documentElement);
  var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)');
  var timing = { duration: parseFloat(css.getPropertyValue('--dur-2')) || 200, easing: css.getPropertyValue('--ease-out').trim() || 'ease-out' };

  Array.prototype.forEach.call(document.querySelectorAll('.date-chips[data-indicator]'), function (strip) {
    var block = document.createElement('li');
    block.className = 'date-chips__indicator';
    block.setAttribute('aria-hidden', 'true');
    function place(chip, slide) {
      if (!chip) return;
      block.style.transition = slide ? '' : 'none';
      block.style.width = chip.offsetWidth + 'px';
      block.style.height = chip.offsetHeight + 'px';
      block.style.transform = 'translate(' + chip.offsetLeft + 'px, ' + chip.offsetTop + 'px)';
    }
    var current = function () { return strip.querySelector('.date-chip[aria-current="date"]'); };
    if (!current()) return;
    strip.insertBefore(block, strip.firstChild);
    strip.classList.add('is-sliding');
    var rendered = current(); // the day the sessions below are for
    place(rendered, false);
    window.addEventListener('load', function () { place(current(), false); }); // fonts may have moved the chips
    // Back from the back/forward cache: the tapped chip is still marked, but the sessions are the rendered day's
    window.addEventListener('pageshow', function (e) {
      if (!e.persisted) return;
      var was = current();
      if (was) was.removeAttribute('aria-current');
      rendered.setAttribute('aria-current', 'date');
      place(rendered, false);
    });
    window.addEventListener('resize', function () { place(current(), false); });
    strip.addEventListener('click', function (e) {
      var chip = e.target.closest('a.date-chip');
      if (!chip || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return; // a new tab keeps this page as it is
      var was = current();
      if (was) was.removeAttribute('aria-current');
      chip.setAttribute('aria-current', 'date');
      place(chip, true);
    });
  });

  Array.prototype.forEach.call(document.querySelectorAll('.slot[data-expand]'), function (slot) {
    var button = slot.querySelector('.slot__toggle');
    var more = button && document.getElementById(button.getAttribute('aria-controls'));
    if (!more) return;
    button.hidden = false;
    more.hidden = true;
    button.addEventListener('click', function () {
      var open = button.getAttribute('aria-expanded') !== 'true';
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (!more.animate || (still && still.matches)) { more.hidden = !open; return; }
      more.getAnimations().forEach(function (a) { a.cancel(); });
      more.hidden = false;
      var h = more.offsetHeight + 'px';
      more.style.overflow = 'hidden';
      more.animate({ height: open ? ['0px', h] : [h, '0px'] }, timing).onfinish = function () {
        more.hidden = !open;
        more.style.overflow = '';
      };
    });
  });

  Array.prototype.forEach.call(document.querySelectorAll('[data-error-required]'), function (input) {
    // The phone the way normalize_phone() and valid_phone() in includes/functions.php read it
    function phoneOk(v) {
      var d = v.replace(/\D+/g, '');
      if (d.length === 11 && d.indexOf('94') === 0) d = '0' + d.slice(2);
      return /^0\d{9}$/.test(d);
    }
    input.addEventListener('blur', function () {
      var v = input.value.trim();
      var why = !v ? input.getAttribute('data-error-required')
        : input.hasAttribute('data-error-length') && v.length < input.minLength ? input.getAttribute('data-error-length')
        : input.hasAttribute('data-error-pattern') && !phoneOk(v) ? input.getAttribute('data-error-pattern') : '';
      var id = 'e-' + input.name;
      var shown = document.getElementById(id);
      var ids = (input.getAttribute('aria-describedby') || '').split(' ').filter(function (x) { return x && x !== id; });
      if (why) {
        if (!shown) {
          shown = document.createElement('p');
          shown.className = 'field__error';
          shown.id = id;
          input.insertAdjacentElement('afterend', shown);
        }
        shown.textContent = why;
        ids.push(id);
        input.setAttribute('aria-invalid', 'true');
      } else {
        if (shown) shown.remove();
        input.removeAttribute('aria-invalid');
      }
      if (ids.length) input.setAttribute('aria-describedby', ids.join(' ')); else input.removeAttribute('aria-describedby');
    });
  });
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

// Sending a form: the button that was pressed says what is happening ("Booking…", "Sending…": its data-busy text),
// is aria-busy and, with the form's other buttons, disabled, so a second tap while the next page loads sends nothing.
// The server stays the real guard (the booking's single-use confirm token, ruling R18). A form that comes back with
// errors is a new page with fresh buttons; a page restored by Back (the back/forward cache) gets its buttons back.
(function () {
  var busy = [];

  // If no new page has come after this long (the connection dropped, the visitor pressed Stop), the button comes back
  // so they can send again. A second booking confirm is safe: the server's single-use token books only once (R18).
  var GIVE_BACK_MS = 15000;

  function restore(s) {
    clearTimeout(s.timer);
    s.form.removeAttribute('data-sending');
    if (s.copy) s.copy.remove();
    s.buttons.forEach(function (b) { b.disabled = false; });
    if (s.button) {
      s.button.innerHTML = s.html;
      s.button.removeAttribute('aria-busy');
      s.button.style.minWidth = '';
    }
  }

  function reset() {
    busy.splice(0).forEach(restore);
  }

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (e.defaultPrevented || !form.matches || !form.matches('form')) return; // a form handled on the page itself
    if (form.hasAttribute('data-sending')) { e.preventDefault(); return; }
    form.setAttribute('data-sending', '');
    // Only a button the browser names as the one pressed is shown busy. Without that (older browsers), nothing is
    // disabled, so whichever button was pressed still sends its own name=value; a second send is still blocked.
    var button = e.submitter && e.submitter.form === form ? e.submitter : null;
    var s = { form: form, button: button, html: button ? button.innerHTML : '', copy: null, buttons: [] };
    busy.push(s);
    s.timer = setTimeout(function () {
      var i = busy.indexOf(s);
      if (i !== -1) restore(busy.splice(i, 1)[0]);
    }, GIVE_BACK_MS);
    if (!button) return;
    // A disabled button is left out of what the form sends, so its name=value (action=confirm) goes in a hidden copy
    if (button.name) {
      s.copy = document.createElement('input');
      s.copy.type = 'hidden';
      s.copy.name = button.name;
      s.copy.value = button.value;
      form.appendChild(s.copy);
    }
    Array.prototype.forEach.call(form.querySelectorAll('button, input[type="submit"]'), function (b) {
      if (!b.disabled) { b.disabled = true; s.buttons.push(b); }
    });
    button.setAttribute('aria-busy', 'true');
    if (button.getAttribute('data-busy')) {
      button.style.minWidth = button.offsetWidth + 'px'; // the shorter word does not make the button jump
      button.textContent = button.getAttribute('data-busy');
    }
    if (form.hasAttribute('data-progress')) { // the site's pulse dot before the busy words (the only looping motion allowed)
      var dot = document.createElement('span');
      dot.className = 'pulse';
      dot.setAttribute('aria-hidden', 'true');
      button.insertBefore(dot, button.firstChild);
    }
  });

  // Only a page restored from the back/forward cache: the first pageshow comes after load, and a form may already be on its way
  window.addEventListener('pageshow', function (e) { if (e.persisted) reset(); });
})();

// "Copy reference" next to the booking reference (includes/appointment_ticket.php). A button only with JavaScript;
// it says "Copied" for a moment, and a hidden status line tells a screen reader.
document.addEventListener('DOMContentLoaded', function () {
  Array.prototype.forEach.call(document.querySelectorAll('[data-copy]'), function (b) {
    var status = document.querySelector('[data-copy-status]');
    var shown = b.querySelector('[data-copy-text]') || b;
    var label = shown.textContent;
    var timer;
    b.hidden = false;

    // The clipboard API where the browser allows it, else the older copy command (plain http, older phones)
    function copy(text) {
      if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text).catch(function () { return viaCommand(text); });
      }
      return viaCommand(text);
    }

    function viaCommand(text) {
      return new Promise(function (resolve, reject) {
        var back = document.activeElement;
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '0';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        ta.setSelectionRange(0, text.length); // iOS
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
        ta.remove();
        if (back && back.focus) back.focus();
        if (ok) resolve(); else reject();
      });
    }

    function tell(message) {
      if (!status) return;
      status.textContent = '';
      setTimeout(function () { status.textContent = message; }, 50); // a fresh change, so it is read again on a second copy
    }

    b.addEventListener('click', function () {
      copy(b.getAttribute('data-copy')).then(function () {
        shown.textContent = b.getAttribute('data-copied-label'); // with a tick (CSS shows it while .is-done)
        b.classList.add('is-done');
        tell(b.getAttribute('data-copied'));
        clearTimeout(timer);
        timer = setTimeout(function () { shown.textContent = label; b.classList.remove('is-done'); }, 2500);
      }, function () {
        tell(b.getAttribute('data-copy-failed'));
      });
    });
  });
});

// The live token board (index.php, includes/ui.php board_html()). Without JavaScript it shows the same numbers as text.
// On load, if the board is in view and motion is allowed, each number (.token-num) rolls up from 0 once: the page's one
// orchestrated moment. Every 60 s while the page is visible the tags are refreshed from board_feed.php (data-feed) and a
// number that changed rolls from its old value. The first failed or non-OK fetch stops the refresh for good.
// adapted from 21st.dev: https://21st.dev/@cipriantitire/components/mechanical-odometer
// (its carry rule: only the last drum is driven, and a drum turns only while the one to its right passes 9 to 0)
document.addEventListener('DOMContentLoaded', function () {
  var board = document.querySelector('.board');
  if (!board) return;
  var still = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Every drum's position in [0, 10) for a continuous value; drum 0 is the units
  function drums(value, count) {
    var out = [value % 10];
    for (var k = 1; k < count; k++) {
      var w = k === 1 ? 0.1 : 1; // the tens turn over the last tenth of the units' step, every drum above in lock-step
      out[k] = Math.floor(value / Math.pow(10, k)) % 10 + Math.min(1, Math.max(0, (out[k - 1] - 10 + w) / w));
    }
    return out;
  }

  // The digits roll in an aria-hidden layer over the real text, which keeps its place (no layout shift) and is what a
  // screen reader reads; the layer is removed when the drums land
  function roll(el, from) {
    var to = parseInt(el.getAttribute('data-to'), 10);
    if (still || isNaN(to) || from === to) return;
    var count = String(Math.max(from, to)).length;
    var layer = document.createElement('span');
    layer.className = 'token-roll';
    layer.setAttribute('aria-hidden', 'true');
    layer.style.color = getComputedStyle(el).color;
    var strips = [];
    for (var k = count - 1; k >= 0; k--) {
      var strip = document.createElement('span');
      strip.className = 'token-roll__drum';
      for (var d = 0; d <= 10; d++) { // 0-9 and 0 again, so 9 turns on into 0; a leading drum's 0 is blank
        var face = document.createElement('span');
        face.textContent = d % 10 === 0 && k > 0 ? ' ' : String(d % 10);
        strip.appendChild(face);
      }
      layer.appendChild(strip);
      strips.unshift(strip);
    }
    el.appendChild(layer);
    el.classList.add('is-rolling');
    var ms = 2 * (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--dur-3')) || 320);
    var start = null;
    function frame(now) {
      if (start === null) start = now;
      var t = Math.min(1, (now - start) / ms);
      var p = drums(from + (to - from) * (1 - Math.pow(1 - t, 3)), count); // ease-out
      strips.forEach(function (s, k) { s.style.transform = 'translateY(' + (-p[k] * 100) + '%)'; });
      if (t < 1) return requestAnimationFrame(frame);
      layer.remove();
      el.classList.remove('is-rolling');
    }
    requestAnimationFrame(frame);
  }

  var r = board.getBoundingClientRect();
  if (r.top < window.innerHeight && r.bottom > 0) {
    Array.prototype.forEach.call(board.querySelectorAll('.token-num'), function (el) { roll(el, 0); });
  }

  var feed = board.getAttribute('data-feed');
  if (!feed) return;
  var timer = setInterval(function () {
    if (document.visibilityState !== 'visible') return;
    fetch(feed + (feed.indexOf('?') < 0 ? '?' : '&') + 'lang=' + encodeURIComponent(document.documentElement.lang))
      .then(function (res) { if (!res.ok) throw new Error(res.status); return res.json(); })
      .then(function (data) {
        // shortcut: only the tags change; a row that starts or ends shows on the next page load
        Array.prototype.forEach.call(board.querySelectorAll('[data-key]'), function (row) {
          var item = data.rows && data.rows[row.getAttribute('data-key')];
          var old = row.querySelector('[data-tag]');
          if (!item || !old) return;
          var tpl = document.createElement('template');
          tpl.innerHTML = item.tag.trim();
          var tag = tpl.content.firstElementChild;
          if (!tag || tag.outerHTML === old.outerHTML) return;
          var had = old.querySelector('.token-num');
          var focused = document.activeElement === old;
          old.replaceWith(tag);
          if (focused && tag.focus) tag.focus();
          var num = tag.querySelector('.token-num');
          if (had && num) roll(num, parseInt(had.getAttribute('data-to'), 10) || 0);
        });
      })
      .catch(function () { clearInterval(timer); }); // the static preview has no feed: keep the numbers on the page
  }, 60000);
});

// The ticket's number (includes/appointment_ticket.php) flips in once when booking.php is reached right after booking
// (data-flip, set by the server only on that redirect): the top half falls open, then the bottom half, over --dur-3.
// The halves are an aria-hidden layer over the real number, which keeps its box and is what a screen reader reads.
// With reduced motion, or no Web Animations, the number just shows.
document.addEventListener('DOMContentLoaded', function () {
  var el = document.querySelector('.token-num[data-flip]');
  if (!el || !el.animate || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
  var ms = (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--dur-3')) || 320) / 2;
  var layer = document.createElement('span');
  layer.className = 'token-flip';
  layer.setAttribute('aria-hidden', 'true');
  layer.style.color = getComputedStyle(el).color;
  layer.innerHTML = '<span></span><span></span>';
  layer.firstChild.textContent = layer.lastChild.textContent = el.textContent;
  el.appendChild(layer);
  el.classList.add('is-flipping');
  layer.firstChild.animate([{ transform: 'rotateX(90deg)' }, { transform: 'none' }], { duration: ms, easing: 'ease-in' });
  layer.lastChild.animate([{ transform: 'rotateX(-90deg)' }, { transform: 'none' }], { duration: ms, delay: ms, easing: 'cubic-bezier(.2,.8,.2,1)', fill: 'backwards' })
    .onfinish = function () { layer.remove(); el.classList.remove('is-flipping'); };
});

// A static copy of the site (the preview) was built hours ago: put the dial's hand and readout on the hospital's clock
// (data-tz, never the visitor's zone). A page from another day hides them instead of claiming to be now; without Intl
// the server's values stay.
function clock(dial, hand) {
  try {
    var p = {};
    new Intl.DateTimeFormat('en-GB', { timeZone: dial.getAttribute('data-tz'), year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' })
      .formatToParts(new Date()).forEach(function (x) { p[x.type] = x.value; });
    var time = dial.querySelector('.dial__time');
    if (p.year + '-' + p.month + '-' + p.day !== dial.getAttribute('data-date')) {
      hand.setAttribute('visibility', 'hidden');
      if (time) time.setAttribute('visibility', 'hidden');
      return;
    }
    var h = +p.hour, m = +p.minute, h12 = h % 12 || 12, mm = (m < 10 ? '0' : '') + m;
    var word = dial.getAttribute(h < 12 ? 'data-am' : 'data-pm');
    hand.setAttribute('transform', 'rotate(' + ((h * 60 + m) / 4) + ' 160 160)');
    if (time) time.textContent = dial.getAttribute('data-lang') === 'si' ? word + ' ' + h12 + '.' + mm : h12 + '.' + mm + ' ' + word;
  } catch (e) { /* no Intl or an unknown zone: keep the server's time */ }
}

// The home dial (includes/dial.php) draws itself in once per page load: CSS draws the arcs (.is-intro, 900 ms), the hand
// sweeps from 0 to its angle over 1200 ms. The markup is already the final state; with reduced motion or no Web
// Animations nothing is added, so the dial just shows.
document.addEventListener('DOMContentLoaded', function () {
  var dial = document.querySelector('.dial');
  var hand = dial && dial.querySelector('.dial__hand');
  if (hand) clock(dial, hand);
  if (!hand || !hand.animate || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
  var angle = (/rotate\(([\d.]+)/.exec(hand.getAttribute('transform')) || [])[1];
  if (!angle) return;
  var done = function () { dial.classList.remove('is-intro'); };
  dial.classList.add('is-intro');
  var run = hand.animate([{ transform: 'rotate(0deg)' }, { transform: 'rotate(' + angle + 'deg)' }], { duration: 1200, easing: 'cubic-bezier(.2,.8,.2,1)' }); // --ease-out
  run.onfinish = run.oncancel = done;
});

// Accordions (details.acc): the height eases open and shut over --dur-2; the native <details> is untouched without JS,
// and with reduced motion the click is left alone, so it is instant. Clicks during the move are ignored.
document.addEventListener('click', function (e) {
  var s = e.target.closest && e.target.closest('details.acc > summary');
  var d = s && s.parentNode;
  if (!d || !d.animate || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
  e.preventDefault();
  if (d.fcMoving) return;
  var was = d.open, from = d.offsetHeight;
  d.open = !was;
  var to = d.offsetHeight; // the height it will rest at
  d.open = true;           // stays open for the move; a close finishes by closing it
  d.fcMoving = true;
  d.style.overflow = 'hidden';
  var ms = (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--dur-2')) || 200);
  d.animate([{ height: from + 'px' }, { height: to + 'px' }], { duration: ms, easing: 'cubic-bezier(.2,.8,.2,1)' }).onfinish = function () {
    d.open = !was; d.style.overflow = ''; d.fcMoving = false;
  };
});

// The language switch keeps your place: the scroll position (as a share of the page) is kept for the next load.
document.addEventListener('click', function (e) {
  if (e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return; // a new tab or window: this tab stays where it is
  if (e.target.closest && e.target.closest('a[data-keep-scroll]')) {
    try { sessionStorage.fcScroll = scrollY / (document.documentElement.scrollHeight - innerHeight || 1); } catch (x) {}
  }
});
addEventListener('load', function () {
  var r; try { r = sessionStorage.fcScroll; delete sessionStorage.fcScroll; } catch (x) {}
  if (r && !location.hash) scrollTo(0, parseFloat(r) * (document.documentElement.scrollHeight - innerHeight));
});

// Photos & videos (gallery.php and the home band; includes/media.php). Without JavaScript a photo opens its full image
// and a YouTube tile opens the video on YouTube. Here a photo opens in the modal <dialog> (focus stays inside, Escape or
// Back closes it, focus returns to the photo), and a YouTube tile becomes the player only when tapped. Its thumbnail
// image loads from i.ytimg.com with the page; the player loads only on the tap, and then from youtube-nocookie.com.
document.addEventListener('click', function (e) {
  var yt = e.target.closest && e.target.closest('button[data-video-id]');
  if (yt) {
    e.preventDefault();
    var f = document.createElement('iframe');
    f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(yt.getAttribute('data-video-id')) + '?autoplay=1';
    f.title = yt.getAttribute('data-title') || '';
    f.allow = 'autoplay; encrypted-media; picture-in-picture';
    f.allowFullscreen = true;
    var box = yt.closest('form');
    box.replaceChildren(f);
    f.focus();
    return;
  }
  var a = e.target.closest && e.target.closest('a[data-lightbox]');
  var box2 = document.getElementById('lightbox');
  if (!a || !box2 || !box2.showModal || e.ctrlKey || e.metaKey || e.shiftKey) return;
  e.preventDefault();
  var fig = box2.querySelector('figure'), img = fig.querySelector('img') || fig.insertBefore(document.createElement('img'), fig.firstChild);
  img.src = a.href;
  img.alt = a.getAttribute('data-caption') || '';
  fig.querySelector('figcaption').textContent = img.alt;
  box2.fcFrom = a;
  box2.showModal();
  history.pushState({ fcLightbox: 1 }, ''); // Back closes the photo instead of leaving the page
  if (!box2.fcWired) {
    box2.fcWired = true;
    box2.addEventListener('close', function () {
      if (history.state && history.state.fcLightbox) history.back();
      if (box2.fcFrom) box2.fcFrom.focus({ preventScroll: true });
    });
    box2.addEventListener('click', function (ev) { // the Close button, or a tap on the backdrop
      if (ev.target === box2 || ev.target.closest('.lightbox__close')) box2.close();
    });
    addEventListener('popstate', function () { if (box2.open) box2.close(); });
  }
});

// Doctor carousel (index.php, [data-carousel]): the buttons scroll the snap track by one card, and are disabled at either end.
// With every card in view (one doctor, or a wide screen) both are hidden. Without JavaScript the track just scrolls or swipes.
document.addEventListener('DOMContentLoaded', function () {
  Array.prototype.forEach.call(document.querySelectorAll('[data-carousel]'), function (box) {
    var track = box.querySelector('.carousel__track');
    var prev = box.querySelector('.carousel__prev');
    var next = box.querySelector('.carousel__next');
    if (!track || !prev || !next) return;
    box.setAttribute('data-ready', '');
    function update() {
      var max = track.scrollWidth - track.clientWidth;
      var fits = max <= 1;
      var atStart = track.scrollLeft <= 1;
      var atEnd = track.scrollLeft >= max - 1;
      var focused = document.activeElement;
      prev.hidden = next.hidden = fits;
      prev.disabled = fits || atStart;
      next.disabled = fits || atEnd;
      // a button that just went disabled would drop focus: hand it to the other one
      if (focused === prev && prev.disabled && !next.disabled) next.focus();
      if (focused === next && next.disabled && !prev.disabled) prev.focus();
    }
    function step(dir) {
      var card = track.firstElementChild;
      if (!card) return;
      var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
      var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
      track.scrollBy({ left: dir * (card.getBoundingClientRect().width + gap), behavior: still ? 'auto' : 'smooth' });
    }
    prev.addEventListener('click', function () { step(-1); });
    next.addEventListener('click', function () { step(1); });
    track.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  });
});

// "What our patients say" (home): without JavaScript the reviews scroll sideways (scroll-snap). With it: arrows,
// dots, and a new review every 6 seconds that stops on hover, on focus, with the Pause button, and never runs
// under reduced motion (WCAG 2.2.2: moving content can be paused).
document.addEventListener('DOMContentLoaded', function () {
  var box = document.querySelector('[data-reviews]');
  if (!box) return;
  var track = box.querySelector('.reviews__track');
  var slides = Array.prototype.slice.call(track.children);
  if (slides.length < 2) return;
  var prev = box.querySelector('.reviews__arrow--prev');
  var next = box.querySelector('.reviews__arrow--next');
  var controls = box.querySelector('.reviews__controls');
  var dots = Array.prototype.slice.call(box.querySelectorAll('.reviews__dot'));
  var pause = box.querySelector('.reviews__pause');
  var still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var current = 0, timer = null, stopped = still, hovering = false;
  prev.hidden = next.hidden = false;
  controls.hidden = false;
  if (still) { pause.hidden = true; }

  function go(i) {
    current = (i + slides.length) % slides.length;
    track.scrollTo({ left: slides[current].offsetLeft - track.offsetLeft, behavior: still ? 'auto' : 'smooth' });
    mark();
  }
  function mark() {
    dots.forEach(function (d, i) { if (i === current) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current'); });
  }
  function tick() { if (!stopped && !hovering && !box.contains(document.activeElement)) go(current + 1); }
  function start() { clearInterval(timer); if (!stopped) timer = setInterval(tick, 6000); }

  prev.addEventListener('click', function () { go(current - 1); });
  next.addEventListener('click', function () { go(current + 1); });
  dots.forEach(function (d, i) { d.addEventListener('click', function () { go(i); }); });
  pause.addEventListener('click', function () {
    stopped = !stopped;
    pause.setAttribute('aria-pressed', stopped ? 'true' : 'false');
    pause.textContent = stopped ? pause.getAttribute('data-play') : pause.getAttribute('data-pause');
    start();
  });
  box.addEventListener('mouseenter', function () { hovering = true; });
  box.addEventListener('mouseleave', function () { hovering = false; });
  // a swipe or scroll by hand moves the dots too
  var settle;
  track.addEventListener('scroll', function () {
    clearTimeout(settle);
    settle = setTimeout(function () {
      var x = track.scrollLeft, best = 0;
      slides.forEach(function (s, i) { if (Math.abs(s.offsetLeft - track.offsetLeft - x) < Math.abs(slides[best].offsetLeft - track.offsetLeft - x)) best = i; });
      current = best; mark();
    }, 120);
  });
  track.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowRight') { e.preventDefault(); go(current + 1); }
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(current - 1); }
  });
  start();
});

// Visual editor, inside the preview frame (includes/editor.php marks the texts; admin/editor.php is the parent).
// Finds each marked text, tags the element that holds it with data-fc-edit (its entry numbers), removes the
// invisible marks, outlines editable texts on hover, and in edit mode sends a click on one to the admin panel.
(function () {
  'use strict';
  if (window.parent === window) return; // only inside the editor's frame
  var dataEl = document.getElementById('fc-edit-data');
  if (!dataEl) return;
  var entries = JSON.parse(dataEl.textContent || '[]');
  var MARK = /⁣([​‌]+)⁤|⁢/g;
  var STRIP = /⁣[​‌]*⁤|⁢/g;
  var editMode = true;

  function idOf(bits) { return parseInt(bits.replace(/​/g, '0').replace(/‌/g, '1'), 2); }

  function tag(el, id) {
    if (!el || el.nodeType !== 1) return;
    var list = (el.getAttribute('data-fc-edit') || '').split(' ').filter(Boolean);
    if (list.indexOf(String(id)) === -1) list.push(String(id));
    el.setAttribute('data-fc-edit', list.join(' '));
  }

  function commonElement(a, b) {
    var range = document.createRange();
    range.setStart(a, 0);
    range.setEnd(b, 0);
    var c = range.commonAncestorContainer;
    return c.nodeType === 1 ? c : c.parentElement;
  }

  function scan(root) {
    // 1. Texts: walk the text nodes in order, pairing each start mark with its end mark (marks can nest)
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) {
        var p = n.parentNode && n.parentNode.nodeName;
        return (p === 'SCRIPT' || p === 'STYLE' || p === 'NOSCRIPT') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
      }
    });
    var stack = [], marked = [], node;
    while ((node = walker.nextNode())) {
      var text = node.nodeValue, m, found = false;
      MARK.lastIndex = 0;
      while ((m = MARK.exec(text))) {
        found = true;
        if (m[1]) stack.push({ id: idOf(m[1]), node: node });
        else if (stack.length) {
          var open = stack.pop();
          tag(open.node === node ? node.parentElement : commonElement(open.node, node), open.id);
        }
      }
      if (found) marked.push(node);
    }
    marked.forEach(function (n) { n.nodeValue = n.nodeValue.replace(STRIP, ''); });

    // 2. Attributes (placeholder, alt, title, aria-label, value): the element itself becomes the target
    var all = document.documentElement.querySelectorAll('*'); // the head too (meta descriptions)
    Array.prototype.forEach.call(all, function (el) {
      Array.prototype.forEach.call(el.attributes, function (a) {
        if (a.value.indexOf('⁣') === -1 && a.value.indexOf('⁢') === -1) return;
        var m2;
        MARK.lastIndex = 0;
        var inBody = document.body.contains(el); // texts in the head (meta description) are cleaned, not clickable
        while ((m2 = MARK.exec(a.value))) if (m2[1] && inBody) tag(el, idOf(m2[1]));
        el.setAttribute(a.name, a.value.replace(STRIP, ''));
      });
      if (el.value && typeof el.value === 'string' && STRIP.test(el.value)) el.value = el.value.replace(STRIP, '');
      STRIP.lastIndex = 0;
    });
  }

  scan(document.body);
  document.title = document.title.replace(STRIP, '');

  var style = document.createElement('style');
  style.textContent =
    'html.fc-editing [data-fc-edit]{outline:2px dashed rgba(29,78,216,.55);outline-offset:2px;cursor:text}' +
    'html.fc-editing [data-fc-edit]:hover,html.fc-editing [data-fc-edit]:focus-visible{outline:3px solid #1d4ed8;background:rgba(29,78,216,.08)}' +
    'html.fc-editing [data-fc-edit].fc-picked{outline:3px solid #b91c1c}';
  document.head.appendChild(style);
  document.documentElement.classList.add('fc-editing');

  function send(msg) { window.parent.postMessage(msg, location.origin); }

  document.addEventListener('click', function (e) {
    if (!editMode) return;
    var el = e.target.closest && e.target.closest('[data-fc-edit]');
    if (!el) return;
    e.preventDefault();
    e.stopPropagation();
    document.querySelectorAll('.fc-picked').forEach(function (p) { p.classList.remove('fc-picked'); });
    el.classList.add('fc-picked');
    var ids = el.getAttribute('data-fc-edit').split(' ');
    // Texts of the elements around it too (a heading inside a link, for example), nearest first
    for (var up = el.parentElement && el.parentElement.closest('[data-fc-edit]'); up; up = up.parentElement && up.parentElement.closest('[data-fc-edit]')) {
      up.getAttribute('data-fc-edit').split(' ').forEach(function (i) { if (ids.indexOf(i) === -1) ids.push(i); });
    }
    send({ type: 'fc-edit-pick', items: ids.map(function (i) { return entries[+i]; }).filter(Boolean) });
  }, true);

  // A form sent from the preview would book or send messages for real: in edit mode, clicks pick texts instead
  document.addEventListener('submit', function (e) { if (editMode) { e.preventDefault(); } }, true);

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data) return;
    if (e.data.type === 'fc-edit-mode') {
      editMode = !!e.data.edit;
      document.documentElement.classList.toggle('fc-editing', editMode);
    } else if (e.data.type === 'fc-edit-reload') {
      try { sessionStorage.setItem('fc-edit-scroll', String(window.scrollY)); } catch (err) {}
      location.reload();
    }
  });

  try {
    var y = sessionStorage.getItem('fc-edit-scroll');
    if (y !== null) { sessionStorage.removeItem('fc-edit-scroll'); window.scrollTo(0, +y); }
  } catch (err) {}

  send({ type: 'fc-edit-ready', url: location.pathname + location.search, count: entries.length, editMode: editMode });
})();

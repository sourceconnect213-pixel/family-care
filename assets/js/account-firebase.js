// Patient sign-in with Firebase phone authentication (only loaded on account.php when Admin → Hospital settings
// switches it on). Google sends the SMS code and checks it; the server then checks the Firebase ID token and signs the
// patient in. If anything goes wrong before the code is sent (the SDK does not load, reCAPTCHA fails, quota), the form
// is sent normally and the hospital's own code goes by WhatsApp or the SMS gateway, as without JavaScript.
const login = document.getElementById('fb-login');
const codeForm = document.getElementById('fb-code');
const tokenForm = document.getElementById('fb-token');

if (login && codeForm && tokenForm) {
  const config = JSON.parse(login.dataset.firebase || '{}');
  const sdk = 'https://www.gstatic.com/firebasejs/' + login.dataset.sdk + '/';
  const errorBox = codeForm.querySelector('[data-fb-error]');
  const codeInput = codeForm.querySelector('input');
  const how = login.querySelector('[data-fb-how]');
  if (how && login.dataset.how) how.textContent = login.dataset.how; // Firebase sends a normal SMS
  let fb = null;
  let confirmation = null;
  let sending = false;
  let phone = '';
  let name = '';

  // Same as normalize_phone() in includes/functions.php: 0771234567 from "+94 77 123 4567", "94771234567", "771234567"
  const normalise = (raw) => {
    let d = raw.replace(/\D+/g, '');
    if (d.startsWith('94') && d.length === 11) d = '0' + d.slice(2);
    if (d.length === 9 && d[0] === '7') d = '0' + d;
    return d;
  };

  const load = async () => {
    if (fb) return fb;
    const [app, auth] = await Promise.all([import(sdk + 'firebase-app.js'), import(sdk + 'firebase-auth.js')]);
    const a = auth.getAuth(app.initializeApp(config));
    a.languageCode = document.documentElement.lang === 'si' ? 'si' : 'en';
    fb = { auth, a, verifier: new auth.RecaptchaVerifier(a, 'fb-recaptcha', { size: 'invisible' }) };
    return fb;
  };

  // Send the form the old way: our own code by WhatsApp / SMS gateway
  const fallback = () => {
    login.dataset.fbSkip = '1';
    if (login.requestSubmit) login.requestSubmit(); else login.submit();
  };

  const showError = (text) => {
    errorBox.textContent = text;
    errorBox.hidden = false;
    errorBox.setAttribute('tabindex', '-1');
    errorBox.focus();
  };

  login.addEventListener('submit', async (e) => {
    if (login.dataset.fbSkip) return;
    name = (login.elements.name.value || '').trim();
    phone = normalise(login.elements.phone.value || '');
    if (name.length < 2 || !/^0\d{9}$/.test(phone)) return; // the server explains what is wrong
    e.preventDefault();
    if (sending) return;
    sending = true;
    const button = login.querySelector('button[type="submit"]');
    const html = button.innerHTML;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = button.dataset.busy || html;
    try {
      const f = await load();
      confirmation = await f.auth.signInWithPhoneNumber(f.a, '+94' + phone.slice(1), f.verifier);
    } catch (err) {
      sending = false;
      button.disabled = false;
      button.removeAttribute('aria-busy');
      button.innerHTML = html;
      fallback();
      return;
    }
    sending = false;
    button.disabled = false;
    button.removeAttribute('aria-busy');
    button.innerHTML = html;
    codeForm.querySelector('[data-fb-sent]').textContent = codeForm.dataset.sent.replace('{phone}', phone);
    errorBox.hidden = true;
    login.hidden = true;
    codeForm.hidden = false;
    codeInput.value = '';
    codeInput.focus();
  });

  codeForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (sending || !confirmation) return;
    const code = codeInput.value.replace(/\D+/g, '');
    if (code.length !== 6) { showError(codeForm.dataset.wrong); return; }
    sending = true;
    const button = codeForm.querySelector('button[type="submit"]');
    const html = button.innerHTML;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    button.textContent = codeForm.dataset.busyText || html;
    try {
      const cred = await confirmation.confirm(code);
      const token = await cred.user.getIdToken();
      try { await fb.auth.signOut(fb.a); } catch (_) { /* the token is already in hand */ }
      tokenForm.elements.name.value = name;
      tokenForm.elements.phone.value = phone;
      tokenForm.elements.id_token.value = token;
      tokenForm.submit();
    } catch (err) {
      sending = false;
      button.disabled = false;
      button.removeAttribute('aria-busy');
      button.innerHTML = html;
      showError(err && err.code === 'auth/invalid-verification-code' ? codeForm.dataset.wrong : codeForm.dataset.failed);
    }
  });

  codeForm.querySelector('[data-fb-restart]').addEventListener('click', () => {
    confirmation = null;
    if (fb) { // a fresh invisible reCAPTCHA for the next number
      try { fb.verifier.clear(); } catch (_) { /* already gone */ }
      const old = document.getElementById('fb-recaptcha');
      const box = document.createElement('div');
      box.id = 'fb-recaptcha';
      old.replaceWith(box);
      fb.verifier = new fb.auth.RecaptchaVerifier(fb.a, box, { size: 'invisible' });
    }
    codeForm.hidden = true;
    login.hidden = false;
    login.elements.phone.focus();
  });
}

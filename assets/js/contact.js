/* Wholesale enquiry form.
   Sends the request to /api/lead (hosting/api/lead.php → Telegram, optional e-mail copy).
   "Thank you" is shown only after the server confirms delivery. If sending fails, nothing is lost:
   the visitor gets e-mail and WhatsApp buttons with the request already written. */
(function () {
  var form = document.getElementById('enquiryForm');
  if (!form) return;
  var error = document.getElementById('formError');
  var fail = document.getElementById('formFail');
  var done = document.getElementById('formDone');
  var btn = form.querySelector('button[type="submit"]');
  var btnLabel = btn.querySelector('span');
  var btnText = btnLabel.textContent;
  var T = window.CONTACT_T || {};
  var tr = function (k, d, vars) { return String(T[k] || d).replace(/\{(\w+)\}/g, function (m, x) { return vars && x in vars ? vars[x] : m; }); };
  var lang = document.documentElement.lang || 'en';

  function invalid(field, msg) {
    error.textContent = msg;
    error.hidden = false;
    if (field) { field.setAttribute('aria-invalid', 'true'); field.focus(); }
  }

  // Coming from a model page: "Request price" passes the model and brand
  var q = new URLSearchParams(location.search);
  if (q.get('model')) {
    form.elements.message.value = tr('priceRequest', 'Price request: {model}', { model: q.get('model') });
    [].forEach.call(form.querySelectorAll('input[name="brands"]'), function (c) { if (c.value === q.get('brand')) c.checked = true; });
  }

  form.addEventListener('input', function (e) {
    if (e.target.hasAttribute('aria-invalid')) e.target.removeAttribute('aria-invalid');
    error.hidden = true;
  });

  function collect() {
    var f = form.elements;
    return {
      name: f.name.value.trim(), company: f.company.value.trim(), email: f.email.value.trim(),
      phone: f.phone.value.trim(), country: f.country.value.trim(), message: f.message.value.trim(),
      brands: [].slice.call(form.querySelectorAll('input[name="brands"]:checked')).map(function (c) { return c.value; }).join(', '),
      consent: f.consent.checked, website: f.website.value, lang: lang, page: location.href
    };
  }

  // The request as plain text, for the e-mail and WhatsApp fallback
  function asText(d) {
    return [
      tr('mailName', 'Name') + ': ' + d.name,
      tr('mailSalon', 'Salon / company') + ': ' + d.company,
      tr('mailCountry', 'Country') + ': ' + d.country,
      tr('mailEmail', 'E-mail') + ': ' + d.email,
      d.phone ? tr('mailPhone', 'Phone') + ': ' + d.phone : '',
      d.brands ? tr('mailBrands', 'Brands') + ': ' + d.brands : '',
      d.message ? '\n' + d.message : ''
    ].filter(Boolean).join('\n');
  }

  function showFail(kind, d) {
    var subject = tr('mailSubject', 'Wholesale enquiry — {company}', { company: d.company });
    fail.querySelector('[data-fail-text]').textContent = kind === 'too_many_requests' ? tr('tooMany', 'Too many requests. Please try again later.') : tr('failText', 'We could not send your request.');
    var mail = fail.querySelector('[data-fail-mail]'), wa = fail.querySelector('[data-fail-wa]');
    mail.href = mail.href.split('?')[0] + '?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(asText(d));
    wa.href = wa.href.split('?')[0] + '?text=' + encodeURIComponent(subject + '\n\n' + asText(d));
    fail.hidden = false;
  }

  function post(url, d) {
    return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(d) });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (btn.disabled) return;
    fail.hidden = true;
    var f = form.elements;
    var required = [['name', tr('errName', 'Please enter your name.')], ['company', tr('errSalon', 'Please enter your salon or company.')], ['email', tr('errEmail', 'Please enter your e-mail.')], ['country', tr('errCountry', 'Please enter your country.')]];
    for (var i = 0; i < required.length; i++) {
      if (!f[required[i][0]].value.trim()) return invalid(f[required[i][0]], required[i][1]);
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(f.email.value.trim())) return invalid(f.email, tr('errEmailBad', 'Please check your e-mail address.'));
    if (!f.consent.checked) return invalid(f.consent, tr('errConsent', 'Please agree to the processing of your data.'));

    var d = collect();
    btn.disabled = true;
    btn.classList.add('is-sending');
    btnLabel.textContent = tr('sending', 'Sending…');

    post('/api/lead', d)
      // hosting without the /api/lead rewrite: call the PHP file directly
      .then(function (res) { return res.status === 404 ? post('/api/lead.php', d) : res; })
      .then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (out) {
          if (!res.ok || !out.ok) throw new Error(out.error || String(res.status));
        });
      })
      .then(function () {
        form.hidden = true;
        done.hidden = false;
        done.focus();
        if (typeof window.gtag === 'function') window.gtag('event', 'generate_lead', { language: lang, brands: d.brands || 'none' });
        form.reset();
      })
      .catch(function (err) {
        showFail(err.message, d);
        if (window.console) console.warn('[QUEEN] Request not sent:', err.message);
      })
      .then(function () {
        btn.disabled = false;
        btn.classList.remove('is-sending');
        btnLabel.textContent = btnText;
      });
  });
})();

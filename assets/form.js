/* progressive-enhancement submit for form[data-lead-form] → /api/lead.php */
(function () {
  var forms = document.querySelectorAll('form[data-lead-form]');
  Array.prototype.forEach.call(forms, function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var msg = form.querySelector('[data-form-msg]');
      var btn = form.querySelector('button[type=submit]');
      var data = {};
      new FormData(form).forEach(function (v, k) { data[k] = v; });
      data.lang = data.lang || document.documentElement.lang.slice(0, 2);
      data.source = data.source || form.getAttribute('data-source') || 'site';
      if (btn) { btn.disabled = true; }
      if (msg) { msg.textContent = form.getAttribute('data-pending') || 'Sending…'; }

      fetch(form.getAttribute('action') || '/api/lead.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
      }).then(function (r) {
        return r.json().then(function (j) { return { ok: r.ok && j && j.ok, j: j }; });
      }).then(function (res) {
        if (btn) { btn.disabled = false; }
        if (res.ok) {
          form.reset();
          if (msg) {
            msg.textContent = form.getAttribute('data-ok') || 'Thanks — we will reply within 2 business days.';
            msg.className = 'note';
          }
        } else {
          var err = (res.j && res.j.error) || '';
          if (msg) {
            msg.textContent = (err === 'rate_limited')
              ? (form.getAttribute('data-rate') || 'Too many submissions — please try again later.')
              : (form.getAttribute('data-fail') || 'Could not send. Please message us on Telegram @kychome001.');
            msg.className = 'note';
          }
        }
      }).catch(function () {
        if (btn) { btn.disabled = false; }
        if (msg) {
          msg.textContent = form.getAttribute('data-fail') || 'Could not send. Please message us on Telegram @kychome001.';
          msg.className = 'note';
        }
      });
    });
  });
})();

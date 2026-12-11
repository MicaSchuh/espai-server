/**
 * Newsletter-Anmeldung: schickt das Formular per fetch() an den REST-Endpunkt
 * und zeigt das Ergebnis an. Kein Build-Schritt nötig.
 */
(function () {
  'use strict';

  var config = window.civiSignup || {};

  function showMessage(form, text, type) {
    var box = form.querySelector('.civi-signup-message');
    box.textContent = text;
    box.className = 'civi-signup-message civi-signup-message--' + type;
    box.hidden = false;
  }

  function submitForm(form) {
    var button = form.querySelector('button[type="submit"]');
    button.disabled = true;

    fetch(config.restUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 
        'X-WP-Nonce': config.restNonce,
        'Content-Type': 'application/x-www-form-urlencoded'
      },
      body: new FormData(form)
    })
      .then(function (response) {
        return response.json().catch(function () { return {}; });
      })
      .then(function (data) {
        if (data.success === true) {
          form.querySelector('.civi-signup-fields').hidden = true;
          showMessage(form, form.dataset.success, 'success');
        } else {
          // Eigene Meldung des Endpunkts (z. B. "ungültige E-Mail"), sonst allgemeine Fehlermeldung
          var text = (data.success === false && data.message) ? data.message : form.dataset.error;
          showMessage(form, text, 'error');
        }
      })
      .catch(function () {
        showMessage(form, form.dataset.error, 'error');
      })
      .then(function () {
        button.disabled = false;
      });
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form.matches && form.matches('form.civi-signup')) {
      event.preventDefault();
      submitForm(form);
    }
  });
})();
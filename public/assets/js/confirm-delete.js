/* Confirmation dialog for destructive forms.
 * <form data-confirm="Delete X?"> gets a prompt; user must type DELETE.
 * Server also rejects the request unless confirm_text === 'DELETE'. */
(function () {
  'use strict';
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form || !form.getAttribute) return;
    var msg = form.getAttribute('data-confirm');
    if (!msg) return;
    var typed = window.prompt(msg + '\n\nType DELETE to confirm / पुष्टि के लिए DELETE लिखें:');
    if (typed === null || typed.trim().toUpperCase() !== 'DELETE') {
      ev.preventDefault();
      return;
    }
    var field = form.querySelector('input[name="confirm_text"]');
    if (field) field.value = 'DELETE';
  }, true);
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form || !form.getAttribute || !form.hasAttribute('data-confirm-simple')) return;
    if (!window.confirm(form.getAttribute('data-confirm-simple'))) ev.preventDefault();
  }, true);
})();

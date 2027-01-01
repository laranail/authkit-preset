/*
 * Sends the preset's forms with fetch and reports the result in place. Every form works without it.
 * Nothing from the server is ever written as HTML.
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-authkit-ajax-root]');
  if (!root || !window.fetch || !window.FormData) return;

  var messages = JSON.parse(root.getAttribute('data-messages'));
  var queue = [];
  var show = function (kind, text) { queue.push({ kind: kind, text: text }); };

  var register = function () {
    window.Alpine.data('authkitToasts', function () {
      return {
        toasts: [],
        next: 0,
        init: function () {
          var self = this;
          show = function (kind, text) {
            var id = ++self.next;
            self.toasts.push({ id: id, kind: kind, text: text });
            // An error stays until dismissed; a notice leaves on its own.
            if (kind !== 'error') setTimeout(function () { self.remove(id); }, 6000);
          };
          queue.splice(0).forEach(function (toast) { show(toast.kind, toast.text); });
        },
        remove: function (id) { this.toasts = this.toasts.filter(function (toast) { return toast.id !== id; }); },
        dismiss: function () { this.remove(this.toast.id); }
      };
    });
  };

  if (window.Alpine) {
    // The page's own bundle started Alpine first, and saw no component here: start it again.
    register();
    window.Alpine.destroyTree(root);
    window.Alpine.initTree(root);
  } else {
    document.addEventListener('alpine:init', register);
  }

  ['status', 'error'].forEach(function (key) {
    var text = root.getAttribute('data-flash-' + key);
    if (text) show(key === 'error' ? 'error' : 'success', text);
  });

  var clearErrors = function (form) {
    form.querySelectorAll('[data-authkit-error]').forEach(function (node) { node.remove(); });
    form.querySelectorAll('[aria-invalid="true"]').forEach(function (node) {
      node.removeAttribute('aria-invalid');
      node.classList.remove('is-invalid');
    });
  };

  var showErrors = function (form, errors) {
    var first = null;
    Object.keys(errors || {}).forEach(function (name) {
      var field = form.elements.namedItem(name);
      if (field && field.length && !field.tagName) field = field[0];
      var note = document.createElement('p');
      note.setAttribute('data-authkit-error', '');
      note.setAttribute('role', 'alert');
      note.className = 'authkit-field-error';
      note.textContent = errors[name][0];
      if (field && field.type !== 'hidden') {
        field.setAttribute('aria-invalid', 'true');
        field.classList.add('is-invalid');
        (field.closest('[data-authkit-field]') || field.parentNode).after(note);
        first = first || field;
      } else {
        form.prepend(note);
      }
    });
    if (first) first.focus();
  };

  var resetCaptcha = function () {
    ['turnstile', 'grecaptcha', 'hcaptcha'].forEach(function (name) {
      try { if (window[name] && window[name].reset) window[name].reset(); } catch (error) { /* no widget */ }
    });
  };

  var navigate = function (url) {
    var target = new URL(url, window.location.href);
    if (target.protocol !== 'http:' && target.protocol !== 'https:') return show('error', messages.failed);
    // A hash-only change would not load the page again.
    if (target.href.split('#')[0] === window.location.href.split('#')[0]) return window.location.reload();
    window.location.assign(target.href);
  };

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
    var method = (form.getAttribute('method') || 'get').toLowerCase();
    var action = new URL(form.getAttribute('action') || window.location.href, window.location.href);
    // Only a same-origin POST that carries its CSRF token.
    if (method !== 'post' || action.origin !== window.location.origin || !form.elements.namedItem('_token')) return;
    if (form.getAttribute('data-authkit-ajax') === 'off') return;

    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;

    var body = new FormData(form, event.submitter);
    var buttons = form.querySelectorAll('button[type="submit"], button:not([type])');
    var busy = function (on) {
      form.setAttribute('aria-busy', on ? 'true' : 'false');
      buttons.forEach(function (button) { button.disabled = on; });
    };
    clearErrors(form);
    busy(true);

    fetch(action.href, {
      method: 'POST',
      body: body,
      credentials: 'same-origin',
      // Asked as a browser would, so the controllers redirect as usual; the server puts that in JSON.
      headers: { 'Accept': 'text/html', 'X-AuthKit-Ajax': '1' }
    }).then(function (response) {
      return response.json().catch(function () { return {}; }).then(function (data) {
        if (response.ok && data.redirect) return navigate(data.redirect);
        busy(false);
        if (response.ok) return window.location.reload();
        resetCaptcha();
        if (response.status === 422) {
          showErrors(form, data.errors);
          return show('error', data.message || messages.failed);
        }
        if (response.status === 429) return show('error', messages.throttled);
        // Expired token, ended session or a password to confirm: the server decides on reload.
        if (response.status === 419) { show('error', messages.expired); return setTimeout(function () { window.location.reload(); }, 1500); }
        if (response.status === 401 || response.status === 423) return window.location.reload();
        show('error', messages.failed);
      });
    }).catch(function () {
      // Never resent on its own: the first attempt may have reached the server.
      busy(false);
      show('error', messages.offline);
    });
  });
})();

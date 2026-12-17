{{--
    The small script the modal and the copy button share. Included once per page by the components that
    need it, so a page using neither carries nothing. Both work without it: a dialog marked `open` still
    shows, and the setup key is still selectable text.
--}}
@once
<script>
(function () {
  var open = function (dialog) {
    if (!dialog || typeof dialog.showModal !== 'function' || dialog.hasAttribute('data-modal-ready')) return;
    dialog.setAttribute('data-modal-ready', '');
    dialog.removeAttribute('open');
    dialog.showModal();
  };
  var leave = function (dialog) {
    var url = dialog.getAttribute('data-modal-close-url');
    if (url) window.location.assign(url); else dialog.close();
  };
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('dialog[data-modal-open-on-load]').forEach(open);
  });
  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-modal-open]');
    if (trigger) { var d = document.getElementById(trigger.getAttribute('data-modal-open')); if (d) { d.removeAttribute('data-modal-ready'); open(d); } return; }
    var close = e.target.closest('[data-modal-close]');
    if (close) { var host = close.closest('dialog'); if (host) leave(host); return; }
    if (e.target.matches && e.target.matches('dialog[data-modal-ready]')) leave(e.target);
    var copy = e.target.closest('[data-copy]');
    if (copy && navigator.clipboard) {
      navigator.clipboard.writeText(copy.getAttribute('data-copy')).then(function () {
        var note = copy.parentElement.querySelector('[data-copy-note]');
        if (note) { note.textContent = copy.getAttribute('data-copied') || 'Copied'; setTimeout(function () { note.textContent = ''; }, 2000); }
      });
    }
  });
  document.addEventListener('cancel', function (e) {
    if (e.target.matches && e.target.matches('dialog[data-modal-close-url]')) { e.preventDefault(); leave(e.target); }
  }, true);
})();
</script>
@endonce

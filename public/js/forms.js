/*
 * Stops a form from being sent twice (double-click, Enter pressed again), which
 * could otherwise add the same shop or account twice. The server also guards
 * against this; this just keeps the page honest about what is happening.
 *
 * Give a submit button data-busy="Saving…" to change its label while sending.
 */
(function () {
    'use strict';

    // iPhones only show :active (press) styles when the page listens for touches.
    document.addEventListener('touchstart', function () {}, { passive: true });

    function buttons(form) {
        return form.querySelectorAll('button[type=submit]');
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;

        // Another script is handling this submit (the map finishing a lookup,
        // or the user cancelled a "Delete this shop?" question).
        if (e.defaultPrevented) return;

        if (form.dataset.sending) {
            e.preventDefault();
            return;
        }

        if (navigator.onLine === false) {
            e.preventDefault();
            alert('You seem to be offline. Check your internet connection, then try again.');
            return;
        }

        form.dataset.sending = '1';
        buttons(form).forEach(function (button) {
            button.disabled = true;
            if (button.dataset.busy) {
                button.dataset.label = button.textContent;
                button.textContent = button.dataset.busy;
            }
        });
    });

    // Coming back with the Back button shows the page as it was left, with the
    // buttons still locked. Unlock them.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('form[data-sending]').forEach(function (form) {
            delete form.dataset.sending;
            buttons(form).forEach(function (button) {
                button.disabled = false;
                if (button.dataset.label) button.textContent = button.dataset.label;
            });
        });
    });
})();

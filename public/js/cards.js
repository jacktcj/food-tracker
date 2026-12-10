/*
 * Shop cards (the dashboard and wishlist folders): long descriptions fold to
 * three lines, with "Show more" under the ones that are cut off.
 */
(function () {
    'use strict';

    function moreButton(desc) {
        var next = desc.nextElementSibling;
        return next && next.classList.contains('more') ? next : null;
    }

    // Show "Show more" only under descriptions that don't fit.
    function mark() {
        document.querySelectorAll('.shop-card .desc:not(.open)').forEach(function (desc) {
            var more = moreButton(desc);
            if (!more || desc.offsetParent === null) return; // hidden: checked again when shown
            more.hidden = desc.scrollHeight <= desc.clientHeight + 1;
        });
    }

    function setOpen(desc, open) {
        desc.classList.toggle('open', open);
        var more = moreButton(desc);
        if (more) more.textContent = open ? 'Show less' : 'Show more';
    }

    function byKeyboard(el) {
        try {
            return el.matches(':focus-visible');
        } catch (err) {
            return true; // older browsers
        }
    }

    document.addEventListener('click', function (e) {
        var more = e.target.closest('.shop-card .more');
        if (!more) return;
        var desc = more.previousElementSibling;
        setOpen(desc, !desc.classList.contains('open'));
    });

    // Tabbing to a link that's folded out of sight unfolds the description.
    document.addEventListener('focusin', function (e) {
        var desc = e.target.closest && e.target.closest('.shop-card .desc:not(.open)');
        if (desc && byKeyboard(e.target)) setOpen(desc, true);
    });

    mark();
    window.addEventListener('resize', mark);
    document.addEventListener('toggle', mark, true);  // a folded state group was opened
    document.addEventListener('cards:shown', mark);   // the dashboard search showed other cards
})();

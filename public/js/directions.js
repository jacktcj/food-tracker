/*
 * "Directions" asks which app to use: Waze or Google Maps. Any element with
 * data-directions (on the shop cards and in the map's pop-ups) opens this
 * pop-up; it's a bottom sheet on phones. Each Directions button is also a
 * plain Google Maps link, so it still works if this script doesn't run.
 */
(function () {
    'use strict';

    var sheet = document.getElementById('directions-sheet');
    if (!sheet || typeof sheet.showModal !== 'function') return;

    var nameEl = sheet.querySelector('[data-sheet-name]');
    var waze = sheet.querySelector('[data-sheet-waze]');
    var gmaps = sheet.querySelector('[data-sheet-gmaps]');
    var isWebLink = function (url) { return /^https?:\/\//i.test(url || ''); };

    // Capture phase: runs even inside the map's pop-ups.
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-directions]');
        if (!trigger || !isWebLink(trigger.dataset.waze) || !isWebLink(trigger.dataset.gmaps)) return;
        e.preventDefault();
        nameEl.textContent = trigger.dataset.name || '';
        waze.href = trigger.dataset.waze;
        gmaps.href = trigger.dataset.gmaps;
        sheet.showModal();
    }, true);

    sheet.addEventListener('click', function (e) {
        // A tap on the dimmed background, Cancel, or one of the apps closes it.
        if (e.target === sheet || e.target.closest('[data-sheet-close]')) {
            sheet.close();
        } else if (e.target.closest('.sheet-option')) {
            setTimeout(function () { sheet.close(); }, 0);
        }
    });
})();

/*
 * The paste box on the Add-shop form. Paste a Google Maps link, or the shop's
 * details copied from a post or message (name, 📍 address, hours…), or both.
 * The server reads it; this fills in the form and drops the pin. The user checks
 * it and presses Save, so a shop is never saved at a spot nobody has looked at.
 */
window.LinkImport = (function () {
    'use strict';

    function connect(root, picker, options) {
        var input = root.querySelector('textarea');
        var button = root.querySelector('[data-link-go]');
        var status = root.querySelector('[data-link-status]');
        var nameInput = options.name;
        var descInput = options.description;
        var linkInput = options.link;
        var hoursInput = options.hours;
        var fromPaste = { name: false, description: false, link: false, hours: false }; // filled by a paste, not the user
        var busy = false;
        var lastText = null;

        nameInput.addEventListener('input', function () { fromPaste.name = false; });
        descInput.addEventListener('input', function () { fromPaste.description = false; });
        if (linkInput) linkInput.addEventListener('input', function () { fromPaste.link = false; });
        if (hoursInput) hoursInput.addEventListener('input', function () { fromPaste.hours = false; });

        function say(text, state) {
            status.textContent = text;
            status.classList.toggle('ok', state === 'ok');
            status.classList.toggle('warn', state === 'warn');
        }

        // Fill a field unless the user typed in it themselves.
        function fill(field, key, value) {
            if (value && (!field.value.trim() || fromPaste[key])) {
                field.value = value;
                fromPaste[key] = true;
            }
        }

        function problem(res, body) {
            if (res.status === 419) return 'Your session expired. Reload the page, then paste again.';
            if (res.status === 429) return 'That’s a lot of pastes in a short time. Wait a minute, then try again.';
            return (body && body.message) || 'Couldn’t read that. Copy it again and paste it here.';
        }

        // Say what was filled in and what's still needed. lookup: how the map
        // search ended ('found', 'approximate', 'not-found', 'error').
        function report(place, lookup) {
            var todo = [];
            if (place.note) todo.push(place.note);
            if (place.duplicate) todo.push('“' + place.duplicate + '” is already on the map at this spot, so it can’t be added again.');
            if (!nameInput.value.trim()) todo.push('Type the shop’s name.');

            var looked = place.address || place.query;
            if (!picker.hasPin()) {
                todo.push(lookup === 'error'
                    ? 'The map search didn’t respond: press Fill in again in a few seconds, or pin the shop on the map.'
                    : looked
                        ? 'Couldn’t find “' + looked + '” on the map, so pin the shop on the map.'
                        : 'There’s no address in what you pasted, so type the location or pin the shop on the map.');
            } else if (lookup === 'approximate') {
                todo.push('Couldn’t find the exact address, so the pin is only in the right area. Drag it to the shop.');
            } else if (place.lat === null && !place.address && !place.note) {
                todo.push('The link had no exact position, so check the pin.');
            }

            say(todo.length ? todo.join(' ') : 'Filled in from what you pasted. Check the details, then press Save shop.',
                todo.length ? 'warn' : 'ok');
        }

        function run() {
            var text = input.value.trim();
            if (!text || busy || text === lastText) return;
            busy = true;
            lastText = text;
            button.disabled = true;
            say('Reading…', null);

            var place;
            fetch(root.dataset.endpoint, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                },
                body: JSON.stringify({ text: text }),
            })
                .then(function (res) {
                    return res.json().catch(function () { return {}; }).then(function (body) {
                        if (!res.ok) throw new Error(problem(res, body));
                        return body;
                    });
                })
                .then(function (body) {
                    place = body;
                    fill(nameInput, 'name', place.name);
                    fill(descInput, 'description', place.description);
                    if (linkInput) fill(linkInput, 'link', place.link);
                    if (hoursInput) fill(hoursInput, 'hours', place.hours);
                    picker.setStateArea(place.state, place.area);

                    if (place.lat !== null && place.lat !== undefined) {
                        picker.placeAt(place.lat, place.lng, place.address);
                        return 'found';
                    }
                    if (looksUp(place)) return picker.findText(place.address || place.query);
                    return 'none';
                })
                .then(function (lookup) { report(place, lookup); })
                .catch(function (error) {
                    lastText = null; // let the same text be tried again
                    say(error instanceof TypeError
                        ? 'Couldn’t reach Food Nearby. Check your internet connection and try again.'
                        : error.message, 'warn');
                })
                .then(function () {
                    busy = false;
                    button.disabled = false;
                });
        }

        function looksUp(place) {
            return !!(place.address || place.query);
        }

        // Pasting is enough; Enter (without Shift) or the button work too.
        input.addEventListener('paste', function () { setTimeout(run, 0); });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault(); // don't add a line or submit the shop form
                run();
            }
        });
        button.addEventListener('click', function () {
            lastText = null;
            run();
        });
    }

    return { connect: connect };
})();

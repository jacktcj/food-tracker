/*
 * "Save to wishlist": any element with data-save (the bookmark on shop cards,
 * Save on the shop page, Save in map pop-ups) opens this pop-up. It lists your
 * folders as tick boxes; ticking or unticking one saves that change at once.
 * "Create" makes a new folder with the shop in it. Each Save button is also a
 * link to a plain Save page, so saving still works without this script.
 */
(function () {
    'use strict';

    var sheet = document.getElementById('save-sheet');
    var tokenMeta = document.querySelector('meta[name=csrf-token]');
    if (!sheet || !tokenMeta || typeof sheet.showModal !== 'function' || !window.fetch || !window.Promise) return;

    var nameEl = sheet.querySelector('[data-save-name]');
    var list = sheet.querySelector('[data-save-folders]');
    var newForm = sheet.querySelector('[data-save-new]');
    var newInput = newForm.querySelector('input');
    var newButton = newForm.querySelector('button');
    var message = sheet.querySelector('[data-save-message]');

    var current = null;            // the shop in the pop-up: { id, name, url }
    var queue = Promise.resolve(); // requests go one at a time, in order
    var waiting = 0;               // requests queued or on their way

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text != null) node.textContent = text;
        return node;
    }

    function say(text, warn) {
        message.textContent = text || '';
        message.classList.toggle('warn', !!warn);
    }

    function problem(status, data) {
        if (status === 422 && data.errors) {
            var first = data.errors[Object.keys(data.errors)[0]];
            if (first && first[0]) return first[0];
        }
        if (status === 404 && data.message) return data.message;
        if (status === 401) return 'You’ve been signed out. Reload the page and sign in again.';
        if (status === 419) return 'Your session expired. Reload the page, then try again.';
        if (status === 429) return 'That’s a lot of changes at once. Wait a moment, then try again.';
        return 'Couldn’t save that. Check your connection, then try again.';
    }

    function request(method, url, body) {
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': tokenMeta.content,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (res) {
            return res.json().catch(function () { return null; }).then(function (data) {
                if (res.ok && data && Array.isArray(data.folders)) return data;
                throw new Error(problem(res.status, data || {}));
            });
        }, function () {
            throw new Error(navigator.onLine === false
                ? 'You seem to be offline. Check your internet connection, then try again.'
                : 'Couldn’t save that. Check your connection, then try again.');
        });
    }

    function render(folders) {
        // Keep the keyboard on the same tick box after the list is redrawn.
        var focused = list.contains(document.activeElement) ? document.activeElement.value : null;

        list.replaceChildren();
        if (!folders.length) {
            list.append(el('p', 'save-empty', 'No folders yet. Name your first one below.'));
            return;
        }
        folders.forEach(function (folder) {
            var row = el('label', 'folder-check');
            var box = document.createElement('input');
            box.type = 'checkbox';
            box.value = folder.id;
            box.checked = folder.has;
            row.append(box, el('span', null, folder.name), el('small', null, String(folder.count)));
            list.append(row);
        });

        if (focused) {
            var again = list.querySelector('input[value="' + focused + '"]');
            if (again) again.focus();
        }
    }

    // Every Save button for this shop on the page shows whether it is saved.
    // The change is also noted for this tab, so a page brought back with the
    // Back button (from the browser's memory, not reloaded) can catch up.
    function markSaved(shopId, saved) {
        show(shopId, saved);
        try {
            var notes = JSON.parse(sessionStorage.getItem('saved-shops') || '{}');
            notes[shopId] = { saved: saved, at: Date.now() };
            sessionStorage.setItem('saved-shops', JSON.stringify(notes));
        } catch (err) { /* private mode: fine */ }
    }

    var loadedAt = Date.now();
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        try {
            var notes = JSON.parse(sessionStorage.getItem('saved-shops') || '{}');
            Object.keys(notes).forEach(function (shopId) {
                if (notes[shopId].at > loadedAt) show(shopId, notes[shopId].saved);
            });
        } catch (err) { /* nothing to catch up on */ }
    });

    function show(shopId, saved) {
        document.querySelectorAll('[data-save][data-shop="' + shopId + '"]').forEach(function (button) {
            button.classList.toggle('saved', saved);
            button.setAttribute('aria-label', saved ? button.dataset.name + ' is saved. Change folders' : 'Save ' + button.dataset.name + ' to your wishlist');
            var text = button.querySelector('.save-text');
            if (text) text.textContent = saved ? 'Saved' : 'Save';
        });
    }

    // Runs task after the requests before it, so changes reach the server in
    // the order they were made.
    function enqueue(task) {
        waiting++;
        list.setAttribute('aria-busy', 'true');
        queue = queue.then(task).catch(function () {}).then(function () {
            waiting--;
            if (!waiting) list.removeAttribute('aria-busy');
        });
        return queue;
    }

    function load(shop) {
        return enqueue(function () {
            return request('GET', shop.url).then(function (data) {
                if (current === shop) render(data.folders);
            }, function (error) {
                if (current === shop) say(error.message, true);
            });
        });
    }

    function save(shop, body, done) {
        say('Saving…');
        return enqueue(function () {
            return request('PUT', shop.url, body).then(function (data) {
                markSaved(shop.id, data.saved);
                if (current !== shop) return;
                if (waiting === 1) render(data.folders); // the last change: show what is saved now
                say(data.message);
                if (done) done();
            }, function (error) {
                if (current !== shop) return;
                say(error.message, true);
                // Show what is really saved.
                return request('GET', shop.url).then(function (data) {
                    markSaved(shop.id, data.folders.some(function (folder) { return folder.has; }));
                    if (current === shop) render(data.folders);
                }, function () {});
            });
        });
    }

    function open(trigger) {
        current = { id: trigger.dataset.shop, name: trigger.dataset.name, url: trigger.dataset.url };
        nameEl.textContent = current.name;
        list.replaceChildren(el('p', 'save-empty', 'Loading your folders…'));
        say('');
        newInput.value = '';
        newButton.disabled = false;
        if (!sheet.open) sheet.showModal();
        load(current);
    }

    // Capture phase, so it also works in the map's pop-ups.
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-save]');
        if (!trigger || !trigger.dataset.url) return;
        e.preventDefault();
        open(trigger);
    }, true);

    // Ticking or unticking a folder changes just that folder.
    list.addEventListener('change', function (e) {
        var box = e.target;
        if (!current || box.type !== 'checkbox') return;
        var id = +box.value;
        save(current, { folders: [id], wishlists: box.checked ? [id] : [] });
    });

    newForm.addEventListener('submit', function (e) {
        e.preventDefault(); // sent from here, not as a page form
        var name = newInput.value.trim();
        if (!current || newButton.disabled) return;
        if (!name) {
            say('Type a name for the new folder.', true);
            newInput.focus();
            return;
        }
        var shop = current;
        newButton.disabled = true;
        save(shop, { new_folder: name }, function () { newInput.value = ''; })
            .then(function () { if (current === shop) newButton.disabled = false; });
    });

    sheet.addEventListener('click', function (e) {
        if (e.target === sheet || e.target.closest('[data-save-close]')) sheet.close();
    });
})();

/*
 * "Save to wishlist": any element with data-save (the bookmark on shop cards,
 * Save on the shop page, Save in map pop-ups) opens this pop-up. It lists your
 * own folders as tick boxes; ticking or unticking one saves at once. "Create"
 * makes a new folder with the shop in it. Each Save button is also a link to a
 * plain Save page, so saving still works without this script.
 *
 * Each change is sent as what you changed: "had" (folders you unticked) and
 * "wishlists" (folders you ticked), so changes made in another tab are kept.
 * Changes made while one is on its way are sent together right after it.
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

    var current = null; // the shop in the pop-up: { id, name, url }
    var shops = {};     // shop id -> what is being saved for it (see stateFor)
    var toastTimer = null;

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

    // A problem the person would otherwise miss (the pop-up is closed).
    function toast(text) {
        var box = document.querySelector('.toast');
        if (!box) {
            box = el('div', 'toast');
            box.setAttribute('role', 'alert');
            document.body.append(box);
        }
        box.textContent = text;
        box.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { box.hidden = true; }, 8000);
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
        return 'Couldn’t save that. Please try again in a moment.';
    }

    // JSON request with a time limit. Changes are sent with keepalive, so they
    // still arrive if the page is left straight after tapping.
    function request(method, url, body) {
        var controller = window.AbortController ? new AbortController() : null;
        var timer = controller ? setTimeout(function () { controller.abort(); }, 15000) : null;
        return fetch(url, {
            method: method,
            credentials: 'same-origin',
            keepalive: method !== 'GET',
            signal: controller ? controller.signal : undefined,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': tokenMeta.content,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: body ? JSON.stringify(body) : undefined,
        }).then(function (res) {
            clearTimeout(timer);
            return res.json().catch(function () { return null; }).then(function (data) {
                if (res.ok && data) return data;
                throw new Error(problem(res.status, data || {}));
            });
        }, function () {
            clearTimeout(timer);
            throw new Error(navigator.onLine === false
                ? 'You seem to be offline. Check your internet connection, then try again.'
                : 'Couldn’t reach the server. Check your connection, then try again.');
        });
    }

    // ---------- Bookmarks on the page ----------

    function paint(button, saved) {
        button.classList.toggle('saved', saved);
        button.setAttribute('aria-label', saved ? button.dataset.name + ' is saved. Change folders' : 'Save ' + button.dataset.name + ' to your wishlist');
        var text = button.querySelector('.save-text');
        if (text) text.textContent = saved ? 'Saved' : 'Save';
    }

    // Every Save button for this shop shows whether it is saved (the map keeps
    // its closed pop-ups in step through the event).
    function mark(shopId, saved) {
        document.querySelectorAll('[data-save][data-shop="' + shopId + '"]').forEach(function (button) { paint(button, saved); });
        document.dispatchEvent(new CustomEvent('wishlist:shop', { detail: { id: +shopId, saved: saved } }));
    }

    // On a folder's own page, a shop taken out of that folder fades out of the list.
    function folderPages(shopId, folders) {
        document.querySelectorAll('[data-folder]').forEach(function (grid) {
            var folder = folders.filter(function (f) { return String(f.id) === grid.dataset.folder; })[0];
            if (!folder) return;
            grid.querySelectorAll('[data-save][data-shop="' + shopId + '"]').forEach(function (button) {
                var card = button.closest('.shop-card');
                if (card) card.classList.toggle('left-folder', !folder.has);
            });
            var count = grid.querySelectorAll('.shop-card:not(.left-folder)').length;
            var label = document.querySelector('[data-folder-count]');
            if (label) label.textContent = count + (count === 1 ? ' shop' : ' shops');
        });
    }

    // ---------- The pop-up ----------

    function stateFor(shop) {
        var s = shops[shop.id] || (shops[shop.id] = { id: shop.id, sending: false, writes: 0, changes: {}, before: {}, newFolder: null });
        s.name = shop.name;
        s.url = shop.url;
        return s;
    }

    function showing(s) {
        return current !== null && current.id === s.id;
    }

    // Draws the folders. Rows are updated in place when the folders are the
    // same, so the keyboard and screen readers keep their place.
    function render(folders, s) {
        var rows = list.querySelectorAll('.folder-check');
        var same = rows.length === folders.length && folders.every(function (f, i) { return rows[i].dataset.id === String(f.id); });
        if (!same) {
            var focused = list.contains(document.activeElement) ? document.activeElement.value : null;
            list.replaceChildren();
            if (!folders.length) {
                list.append(el('p', 'save-empty', 'No folders yet. Name your first one below.'));
                return;
            }
            folders.forEach(function (folder) {
                var row = el('label', 'folder-check');
                row.dataset.id = folder.id;
                var box = document.createElement('input');
                box.type = 'checkbox';
                box.value = folder.id;
                row.append(box, el('span'), el('small'));
                list.append(row);
            });
            rows = list.querySelectorAll('.folder-check');
            if (focused) {
                var again = list.querySelector('input[value="' + focused + '"]');
                if (again) again.focus();
            }
        }
        folders.forEach(function (folder, i) {
            var box = rows[i].querySelector('input');
            // A change not sent yet wins over what the server last said.
            box.checked = s && Object.prototype.hasOwnProperty.call(s.changes, folder.id) ? s.changes[folder.id] : folder.has;
            rows[i].querySelector('span').textContent = folder.name;
            rows[i].querySelector('small').textContent = String(folder.count);
        });
    }

    function load(s) {
        var writes = s.writes;
        return request('GET', s.url).then(function (data) {
            // Skip if a save answered meanwhile (its answer is newer) or one is waiting.
            if (!showing(s) || writes !== s.writes || pendingBody(s) || !Array.isArray(data.folders)) return;
            render(data.folders, s);
        }, function (error) {
            if (!showing(s)) return;
            if (!list.querySelector('.folder-check')) list.replaceChildren(el('p', 'save-empty', 'Couldn’t load your folders.'));
            say(error.message, true);
        });
    }

    // What to send for the changes made so far, or null if there are none.
    function pendingBody(s) {
        var had = [];
        var wishlists = [];
        Object.keys(s.changes).forEach(function (id) {
            if (s.changes[id] === s.before[id]) return; // changed and changed back
            (s.changes[id] ? wishlists : had).push(+id);
        });
        if (!had.length && !wishlists.length && !s.newFolder) return null;
        var body = { had: had, wishlists: wishlists };
        if (s.newFolder) body.new_folder = s.newFolder;
        return body;
    }

    function send(s, now) {
        if (s.sending && !now) return; // sent when the one on its way is answered
        var body = pendingBody(s);
        var attempt = { changes: s.changes, before: s.before, newFolder: s.newFolder };
        s.changes = {};
        s.before = {};
        s.newFolder = null;
        if (!body) return;

        s.sending = true;
        if (showing(s) && sheet.open) {
            say('Saving…');
            list.setAttribute('aria-busy', 'true');
        }
        request('PUT', s.url, body).then(function (data) {
            s.writes++;
            mark(s.id, !!data.saved);
            folderPages(s.id, data.folders || []);
            if (!showing(s)) return;
            if (!pendingBody(s)) render(data.folders || [], s);
            if (sheet.open) say(data.message);
            if (attempt.newFolder && newInput.value.trim() === attempt.newFolder) newInput.value = '';
        }, function (error) {
            if (showing(s) && sheet.open) {
                // Put the boxes back as they were, then show what is really saved.
                Object.keys(attempt.changes).forEach(function (id) {
                    var box = list.querySelector('input[value="' + id + '"]');
                    if (box) box.checked = attempt.before[id];
                });
                say(error.message, true);
            } else {
                toast(s.name + ': ' + error.message);
            }
            return load(s);
        }).then(function () {
            s.sending = false;
            if (showing(s)) {
                list.removeAttribute('aria-busy');
                newButton.removeAttribute('aria-disabled');
            }
            send(s);
        });
    }

    function open(trigger) {
        current = { id: trigger.dataset.shop, name: trigger.dataset.name, url: trigger.dataset.url };
        var s = stateFor(current);
        nameEl.textContent = current.name;
        list.replaceChildren(el('p', 'save-empty', 'Loading your folders…'));
        say('');
        newInput.value = '';
        if (s.sending) newButton.setAttribute('aria-disabled', 'true');
        else newButton.removeAttribute('aria-disabled');
        if (!sheet.open) sheet.showModal();
        load(s);
    }

    // Capture phase, so it also works in the map's pop-ups.
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-save]');
        if (!trigger || !trigger.dataset.url) return;
        e.preventDefault();
        open(trigger);
    }, true);

    // Ticking or unticking a folder.
    list.addEventListener('change', function (e) {
        var box = e.target;
        if (!current || box.type !== 'checkbox') return;
        var s = stateFor(current);
        if (!Object.prototype.hasOwnProperty.call(s.before, box.value)) s.before[box.value] = !box.checked;
        s.changes[box.value] = box.checked;
        send(s);
    });

    newForm.addEventListener('submit', function (e) {
        e.preventDefault(); // sent from here, not as a page form
        if (!current) return;
        var name = newInput.value.trim();
        if (!name) {
            say('Type a name for the new folder.', true);
            newInput.focus();
            return;
        }
        // aria-disabled rather than disabled, so the keyboard stays on the button.
        if (newButton.getAttribute('aria-disabled') === 'true') return;
        newButton.setAttribute('aria-disabled', 'true');
        var s = stateFor(current);
        s.newFolder = name;
        send(s);
    });

    sheet.addEventListener('click', function (e) {
        if (e.target === sheet || e.target.closest('[data-save-close]')) sheet.close();
    });

    // Leaving the page: send changes still waiting (keepalive lets them finish).
    window.addEventListener('pagehide', function () {
        Object.keys(shops).forEach(function (id) { send(shops[id], true); });
    });

    // Back to a page the browser kept from before: ask which shops are saved now,
    // since they may have changed on other pages since.
    window.addEventListener('pageshow', function (e) {
        var nav = performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
        if (!e.persisted && !(nav && nav.type === 'back_forward')) return;
        if (!sheet.dataset.savedUrl) return;
        request('GET', sheet.dataset.savedUrl).then(function (data) {
            var saved = {};
            (data.saved || []).forEach(function (id) { saved[id] = true; });
            document.querySelectorAll('[data-save]').forEach(function (button) { paint(button, !!saved[button.dataset.shop]); });
            document.dispatchEvent(new CustomEvent('wishlist:all', { detail: { saved: data.saved || [] } }));
        }, function () { /* the page keeps what it showed */ });
    });
})();

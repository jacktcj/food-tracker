/*
 * Maps for Food Nearby, built on Leaflet + OpenStreetMap.
 *
 *   MalaysiaMap.overview(el, shops, options)  every shop pinned on a map of Malaysia
 *   MalaysiaMap.picker(root, options)         drop / drag a pin to set a shop's location
 *
 * Place search and address lookup use OpenStreetMap's Nominatim service.
 * Its usage policy allows at most one request per second, so we search only
 * when the user presses Search/Enter and throttle the address lookups.
 */
(function () {
    'use strict';

    var TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
    var NOMINATIM = 'https://nominatim.openstreetmap.org';

    // ---------- helpers ----------

    // Build an element with plain text. Never use innerHTML for shop data.
    function h(tag, className, text) {
        var el = document.createElement(tag);
        if (className) el.className = className;
        if (text != null) el.textContent = text;
        return el;
    }

    function link(text, href, newTab) {
        var a = h('a', null, text);
        a.href = href;
        if (newTab) {
            a.target = '_blank';
            a.rel = 'noopener';
        }
        return a;
    }

    // A map that opens on Malaysia and can't be dragged far away from it.
    function baseMap(el) {
        var b = JSON.parse(el.dataset.bounds);
        var malaysia = L.latLngBounds([b.south, b.west], [b.north, b.east]);

        var map = L.map(el, {
            maxBounds: malaysia.pad(0.15),
            maxBoundsViscosity: 0.8,
            minZoom: 4,
            zoomSnap: 0.5,
        });
        L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);
        map.fitBounds(malaysia);
        map.malaysia = malaysia;
        return map;
    }

    // Ask the browser for the user's position when the button is clicked.
    function onLocate(button, callback) {
        var label = button.textContent;
        button.addEventListener('click', function () {
            if (!navigator.geolocation) {
                alert('Your browser cannot share its location.');
                return;
            }
            button.disabled = true;
            button.textContent = 'Finding you…';
            navigator.geolocation.getCurrentPosition(function (pos) {
                button.disabled = false;
                button.textContent = label;
                callback(L.latLng(pos.coords.latitude, pos.coords.longitude));
            }, function () {
                button.disabled = false;
                button.textContent = label;
                alert('Could not get your location. Allow location access in your browser and try again.');
            }, { enableHighAccuracy: true, timeout: 10000 });
        });
    }

    function youAreHere(map, latlng, previous) {
        if (previous) previous.remove();
        return L.circleMarker(latlng, {
            radius: 8, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1,
        }).addTo(map).bindTooltip('You are here');
    }

    function tidyAddress(displayName) {
        return displayName.replace(/,\s*Malaysia$/, '').slice(0, 255);
    }

    // ---------- overview: every shop on one map ----------

    function shopPopup(shop) {
        var box = h('div', 'popup');
        box.append(h('strong', null, shop.name));
        if (shop.description) box.append(h('p', null, shop.description));
        box.append(h('p', null, shop.address));
        box.append(h('div', 'by', 'Added by ' + shop.by));

        var links = h('div', 'links');
        links.append(link('Directions', 'https://www.google.com/maps/dir/?api=1&destination=' + shop.lat + ',' + shop.lng, true));
        if (shop.editUrl) links.append(link('Edit', shop.editUrl));
        box.append(links);
        return box;
    }

    function overview(el, shops, options) {
        var map = baseMap(el);
        var markers = {};

        shops.forEach(function (shop) {
            markers[shop.id] = L.marker([shop.lat, shop.lng], { title: shop.name })
                .addTo(map)
                .bindPopup(shopPopup(shop));
        });

        // /map?shop=12 opens that shop's pin.
        if (options.focus && markers[options.focus]) {
            map.setView(markers[options.focus].getLatLng(), 16);
            markers[options.focus].openPopup();
        }

        // Click an empty spot to start adding a shop there.
        map.on('click', function (e) {
            var box = h('div', 'popup');
            if (!map.malaysia.contains(e.latlng)) {
                box.append(h('p', null, 'Shops must be inside Malaysia.'));
            } else {
                var url = new URL(options.createUrl, location.href);
                url.searchParams.set('lat', e.latlng.lat.toFixed(7));
                url.searchParams.set('lng', e.latlng.lng.toFixed(7));
                var add = link('+ Add a food shop here', url.toString());
                add.className = 'btn btn-sm';
                box.append(add);
            }
            L.popup().setLatLng(e.latlng).setContent(box).openOn(map);
        });

        if (options.locateButton) {
            var dot = null;
            onLocate(options.locateButton, function (here) {
                dot = youAreHere(map, here, dot);
                map.setView(here, 14);
            });
        }

        return map;
    }

    // ---------- picker: set one shop's pin ----------

    function picker(root, options) {
        var map = baseMap(root.querySelector('.map'));
        var latInput = root.querySelector('[name=latitude]');
        var lngInput = root.querySelector('[name=longitude]');
        var coords = root.querySelector('[data-coords]');
        var results = root.querySelector('[data-results]');
        var search = root.querySelector('input[type=search]');
        var address = options.address;

        var marker = null;
        var autoFilled = false; // true while the location text came from a lookup, not the user
        var lookupTimer = null;
        var lookupSeq = 0;

        if (address) {
            address.addEventListener('input', function () { autoFilled = false; });
        }

        function showCoords(text, state) {
            coords.textContent = text;
            coords.classList.toggle('set', state === 'set');
            coords.classList.toggle('warn', state === 'warn');
        }

        function pinnedText(latlng) {
            return 'Pinned at ' + latlng.lat.toFixed(5) + ', ' + latlng.lng.toFixed(5) + '.';
        }

        // Move the pin. "placeName" is used as the location text when we already know it.
        function setPin(latlng, opts) {
            opts = opts || {};
            latlng = L.latLng(latlng);

            if (!map.malaysia.contains(latlng)) {
                if (marker) marker.setLatLng([+latInput.value, +lngInput.value]);
                showCoords('That spot is outside Malaysia. Pick a place inside Malaysia.', 'warn');
                return;
            }

            if (!marker) {
                marker = L.marker(latlng, { draggable: true, autoPan: true }).addTo(map);
                marker.on('dragend', function () { setPin(marker.getLatLng()); });
            } else {
                marker.setLatLng(latlng);
            }

            latInput.value = latlng.lat.toFixed(7);
            lngInput.value = latlng.lng.toFixed(7);
            showCoords(pinnedText(latlng) + ' Drag the pin to adjust it.', 'set');
            if (opts.zoom) map.setView(latlng, opts.zoom);

            if (opts.placeName) {
                // A search result: already known to be in Malaysia, and we have its name.
                clearTimeout(lookupTimer);
                lookupSeq++;
                if (canFillAddress()) {
                    address.value = tidyAddress(opts.placeName);
                    autoFilled = true;
                }
            } else {
                lookupSpot(latlng);
            }
        }

        // Never overwrite a location the user typed themselves.
        function canFillAddress() {
            return address && (!address.value.trim() || autoFilled);
        }

        // Reverse-geocode the pin (throttled): fill in the address, and warn when the
        // spot is in the sea or a neighbouring country. The server only checks a
        // rectangle around Malaysia, which also covers Singapore, Brunei and so on.
        function lookupSpot(latlng) {
            clearTimeout(lookupTimer);
            var seq = ++lookupSeq;
            lookupTimer = setTimeout(function () {
                var url = NOMINATIM + '/reverse?format=jsonv2&zoom=18&accept-language=en'
                    + '&lat=' + latlng.lat + '&lon=' + latlng.lng;
                fetch(url)
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        if (seq !== lookupSeq) return;
                        var place = data.address || {};
                        if (place.country_code !== 'my') {
                            showCoords(pinnedText(latlng) + ' ' + (place.country
                                ? 'This spot is in ' + place.country + ', not Malaysia. Check the pin.'
                                : 'No address found here. It may be in the sea, so check the pin.'), 'warn');
                            return;
                        }
                        if (data.display_name && canFillAddress()) {
                            address.value = tidyAddress(data.display_name);
                            autoFilled = true;
                        }
                    })
                    .catch(function () { /* the user can type the location themselves */ });
            }, 800);
        }

        function note(text) {
            return h('li', 'note', text);
        }

        function runSearch() {
            var q = search.value.trim();
            if (!q) return;
            results.replaceChildren(note('Searching…'));

            var url = NOMINATIM + '/search?format=jsonv2&countrycodes=my&limit=5&accept-language=en&q=' + encodeURIComponent(q);
            fetch(url)
                .then(function (res) { return res.json(); })
                .then(function (places) {
                    results.replaceChildren();
                    if (!places.length) {
                        results.append(note('No places found. Try another name, or click the map.'));
                        return;
                    }
                    places.forEach(function (place) {
                        var item = h('li', null, place.display_name);
                        item.tabIndex = 0;
                        function choose() {
                            results.replaceChildren();
                            setPin([+place.lat, +place.lon], { zoom: 17, placeName: place.display_name });
                        }
                        item.addEventListener('click', choose);
                        item.addEventListener('keydown', function (e) {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                choose();
                            }
                        });
                        results.append(item);
                    });
                })
                .catch(function () {
                    results.replaceChildren(note('Search failed. Check your connection and try again.'));
                });
        }

        // Enter in the search box searches instead of submitting the shop form.
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                runSearch();
            }
        });
        root.querySelector('[data-search]').addEventListener('click', runSearch);

        map.on('click', function (e) { setPin(e.latlng); });

        var dot = null;
        onLocate(root.querySelector('[data-locate]'), function (here) {
            if (!map.malaysia.contains(here)) {
                alert('Your location is outside Malaysia, so it cannot be used as the shop location.');
                return;
            }
            dot = youAreHere(map, here, dot);
            setPin(here, { zoom: 17 });
        });

        // Editing, or coming back after a validation error: show the saved pin.
        var lat = parseFloat(latInput.value);
        var lng = parseFloat(lngInput.value);
        if (isFinite(lat) && isFinite(lng)) {
            setPin([lat, lng], { zoom: 16 });
        }

        return map;
    }

    window.MalaysiaMap = { overview: overview, picker: picker };
})();

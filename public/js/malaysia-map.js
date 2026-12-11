/*
 * Maps for Food Nearby, built on Leaflet + OpenStreetMap.
 *
 *   MalaysiaMap.overview(el, shops, options)  every shop pinned on a map of Malaysia
 *   MalaysiaMap.folder(el, shops)             a wishlist folder's shops, zoomed to fit them
 *   MalaysiaMap.picker(root, options)         set a shop's pin: type its location, click, drag or use GPS
 *
 * Place search and address lookup use OpenStreetMap's Nominatim service.
 * Its usage policy allows at most one request per second and no
 * search-as-you-type, so we look a location up only on Enter or when the
 * Location box loses focus, and throttle the address lookups.
 */
(function () {
    'use strict';

    var TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
    var NOMINATIM = 'https://nominatim.openstreetmap.org';

    // Phones and tablets: say "tap" rather than "click", and keep one-finger swipes
    // on the shop form's map for scrolling the page.
    var TOUCH = !!(window.matchMedia && window.matchMedia('(pointer: coarse)').matches);
    var TAP = TOUCH ? 'tap' : 'click';
    var RETRY = TOUCH ? 'tap Search on the keyboard' : 'press Enter in Location';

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

    // Shown in place of the map when Leaflet couldn't be downloaded.
    function mapUnavailable(el) {
        el.classList.add('map-error');
        el.textContent = 'The map couldn’t load. Check your internet connection, then reload the page.';
        return null;
    }

    // Everything outside Malaysia is faded, so the map shows Malaysia only. The
    // outline (Natural Earth 1:10m) generalises coastlines by up to ~5 km, so the
    // fade is only shown zoomed out (country and West Malaysia views), where that
    // is a few pixels; closer in it could cover a coastal town such as Kota Kinabalu.
    var FADE_MAX_ZOOM = 8;

    // Maps open on West (Peninsular) Malaysia, where most shops are; Sabah and
    // Sarawak are a drag or a state button away.
    var WEST_MALAYSIA = [[1.25, 99.6], [6.75, 104.4]];
    var outlines = {};

    function fadeOutsideMalaysia(map, url) {
        var pane = map.createPane('malaysiaFade');
        pane.style.zIndex = 350;          // above the map tiles, below pins and pop-ups
        pane.style.pointerEvents = 'none';

        outlines[url] = outlines[url] || fetchJson(url);
        outlines[url].then(function (feature) {
            // Leaflet wants [lat, lng]; GeoJSON gives [lng, lat].
            var malaysia = feature.geometry.coordinates.map(function (polygon) {
                return polygon[0].map(function (point) { return [point[1], point[0]]; });
            });
            var around = [[-20, 70], [-20, 150], [30, 150], [30, 70]]; // well past where the map can be dragged
            var fade = L.polygon([around].concat(malaysia), {
                pane: 'malaysiaFade', stroke: false, fillColor: '#eef1f5', fillOpacity: 0.88, interactive: false,
            });
            var border = L.polygon(malaysia, {
                pane: 'malaysiaFade', fill: false, color: '#2563eb', weight: 1.5, opacity: 0.55, interactive: false,
            });
            function update() {
                var show = map.getZoom() <= FADE_MAX_ZOOM;
                [fade, border].forEach(function (layer) {
                    if (show && !map.hasLayer(layer)) layer.addTo(map);
                    if (!show && map.hasLayer(layer)) layer.remove();
                });
            }
            map.on('zoomend', update);
            update();
        }).catch(function () { /* the map works without the fade */ });
    }

    // A map that opens on Malaysia and can't be dragged far away from it.
    function baseMap(el, extraOptions) {
        var b = JSON.parse(el.dataset.bounds);
        var malaysia = L.latLngBounds([b.south, b.west], [b.north, b.east]);

        var map = L.map(el, L.extend({
            maxBounds: malaysia.pad(0.15),
            maxBoundsViscosity: 0.8,
            minZoom: 4,
            zoomSnap: 0.25,
        }, extraOptions));
        L.tileLayer(TILES, { maxZoom: 19, attribution: ATTRIBUTION }).addTo(map);
        map.home = L.latLngBounds(WEST_MALAYSIA);
        map.fitBounds(map.home, { padding: [6, 6] });
        if (el.dataset.outline) fadeOutsideMalaysia(map, el.dataset.outline);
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
            }, function (error) {
                button.disabled = false;
                button.textContent = label;
                alert(error.code === 1
                    ? 'Location access is blocked. Allow it for this site in your browser settings, then try again.'
                    : error.code === 3
                        ? 'Finding your location took too long. Please try again.'
                        : 'Your location is not available right now. Try again, or pin the shop on the map.');
            }, { enableHighAccuracy: true, timeout: 10000 });
        });
    }

    function youAreHere(map, latlng, previous) {
        if (previous) previous.remove();
        return L.circleMarker(latlng, {
            radius: 8, color: '#fff', weight: 3, fillColor: '#2563eb', fillOpacity: 1,
        }).addTo(map).bindTooltip('You are here');
    }

    // For a map inside a scrolling page on a touch screen (created with dragging
    // off): one finger scrolls the page, two fingers move and zoom the map. Leaflet's
    // pinch-zoom also pans. A one-finger swipe on the map shows how to move it.
    function twoFingerHint(el) {
        var hint = h('div', 'map-touch-hint', 'Use two fingers to move the map');
        var timer = null;
        el.appendChild(hint);
        el.addEventListener('touchmove', function (e) {
            if (e.touches.length !== 1 || e.target.closest('.leaflet-marker-icon')) return; // dragging the pin is fine
            hint.classList.add('show');
            clearTimeout(timer);
            timer = setTimeout(function () { hint.classList.remove('show'); }, 1200);
        }, { passive: true });
    }

    // Scroll so the element is fully on screen, if it isn't already.
    function reveal(el) {
        var r = el.getBoundingClientRect();
        if (r.top < 0 || r.bottom > window.innerHeight) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function tidyAddress(displayName) {
        return displayName.replace(/,\s*Malaysia$/, '').slice(0, 255);
    }

    // ---------- overview: every shop on one map ----------

    var isWebLink = function (url) { return /^https?:\/\//i.test(url || ''); };

    // Save links in map pop-ups, by shop id. A closed pop-up isn't on the page,
    // so the Save pop-up (public/js/save.js) tells us about saves with events.
    var saveLinks = {};
    function setSaved(id, saved) {
        var link = saveLinks[id];
        if (!link) return;
        link.classList.toggle('saved', saved);
        link.querySelector('.save-text').textContent = saved ? 'Saved' : 'Save';
    }
    document.addEventListener('wishlist:shop', function (e) { setSaved(e.detail.id, e.detail.saved); });
    document.addEventListener('wishlist:all', function (e) {
        var saved = {};
        e.detail.saved.forEach(function (id) { saved[id] = true; });
        Object.keys(saveLinks).forEach(function (id) { setSaved(id, !!saved[id]); });
    });

    function shopPopup(shop) {
        var box = h('div', 'popup');
        var title = h('strong');
        title.append(shop.detailUrl ? link(shop.name, shop.detailUrl) : document.createTextNode(shop.name));
        box.append(title);

        // The address opens Google Maps (the shop's own link, or the pin).
        var address = isWebLink(shop.mapsUrl) ? link(shop.address + ' ↗', shop.mapsUrl, true) : h('p', null, shop.address);
        address.className = 'popup-address';
        box.append(address);

        if (shop.hours) box.append(h('p', 'popup-hours', '🕒 ' + shop.hours));
        if (shop.description) {
            var text = shop.description.length > 160 ? shop.description.slice(0, 160).trim() + '…' : shop.description;
            box.append(h('p', null, text));
        }
        if (isWebLink(shop.otherLink)) {
            var source = link('🔗 ' + shop.otherLinkLabel, shop.otherLink, true);
            source.className = 'popup-source';
            box.append(source);
        }
        box.append(h('div', 'by', 'Added by ' + shop.by));

        var links = h('div', 'links');
        if (isWebLink(shop.directionsUrl)) {
            // Opens the "Waze or Google Maps?" pop-up (public/js/directions.js).
            var directions = link('Directions', shop.directionsUrl, true);
            directions.dataset.directions = '';
            directions.dataset.name = shop.name;
            directions.dataset.waze = shop.wazeUrl;
            directions.dataset.gmaps = shop.directionsUrl;
            links.append(directions);
        }
        if (shop.detailUrl) links.append(link('Details', shop.detailUrl));
        if (shop.saveUrl) {
            // Opens the "Save to wishlist" pop-up (public/js/save.js).
            var save = link('', shop.saveUrl);
            save.append(h('span', 'save-text', shop.saved ? 'Saved' : 'Save'));
            save.classList.toggle('saved', !!shop.saved);
            save.dataset.save = '';
            save.dataset.shop = shop.id;
            save.dataset.name = shop.name;
            save.dataset.url = shop.saveUrl;
            saveLinks[shop.id] = save;
            links.append(save);
        }
        if (shop.editUrl) links.append(link('Edit', shop.editUrl));
        box.append(links);
        return box;
    }

    // ---------- overview: the Map page ----------
    //
    // Opens on Malaysia's states: those with shops are shaded and carry a pin with
    // how many. Tapping a state (its shape, its pin, or its button in the bar at
    // the top) zooms to it and shows its shops' pins; "All states" (or zooming
    // well out) goes back. "Near me" shows every pin around you.

    function overview(el, shops, options) {
        if (!window.L) return mapUnavailable(el);
        var map = baseMap(el);
        map.zoomControl.setPosition('bottomright');

        var markers = {};      // shop id -> marker
        var byState = {};      // state name -> shops
        var shown = L.layerGroup().addTo(map);      // shop pins on the map right now
        var unplaced = L.layerGroup().addTo(map);   // shops without a state: always shown

        shops.forEach(function (shop) {
            markers[shop.id] = L.marker([shop.lat, shop.lng], { title: shop.name }).bindPopup(shopPopup(shop));
            if (shop.state) {
                (byState[shop.state] = byState[shop.state] || []).push(shop);
            } else {
                unplaced.addLayer(markers[shop.id]);
            }
        });

        var bar = stateBar(el);

        // Pop-ups must open clear of the bar at the top of the map, or its buttons
        // cover the pop-up (and its links can't be tapped).
        function popupsClearOfBar() {
            var padding = L.point(12, bar.height() + 8);
            Object.keys(markers).forEach(function (id) {
                markers[id].getPopup().options.autoPanPaddingTopLeft = padding;
            });
        }
        popupsClearOfBar();
        window.addEventListener('resize', popupsClearOfBar);

        var mode = null;          // 'states', 'state' or 'nearby'
        var current = null;       // the open state
        var backBelowZoom = null; // zooming out past this goes back to all states
        var statesLayer = null;
        var stateBounds = {};
        var pins = [];            // { name, latlng, marker }
        var pinLayer = L.layerGroup();
        var leaders = L.layerGroup();

        function count(name) { return (byState[name] || []).length; }
        var most = Math.max.apply(null, Object.keys(byState).map(count).concat(1));

        map.createPane('states').style.zIndex = 380; // above the fade, below pins

        function style(feature) {
            var name = feature.properties.name;
            if (mode === 'states') {
                return count(name)
                    ? { color: '#2563eb', weight: 1.2, fillColor: '#2563eb', fillOpacity: 0.12 + 0.3 * count(name) / most }
                    : { color: '#94a3b8', weight: 0.8, fillColor: '#ffffff', fillOpacity: 0.01 };
            }
            return name === current
                ? { color: '#2563eb', weight: 2.5, fillColor: '#2563eb', fillOpacity: 0.03 }
                : { color: '#94a3b8', weight: 0.8, fillColor: '#ffffff', fillOpacity: 0.01 };
        }

        // ----- the three views -----

        function showAll(fit) {
            mode = 'states';
            current = null;
            map.closePopup();
            shown.clearLayers();
            if (statesLayer) statesLayer.setStyle(style);
            pinLayer.addTo(map);
            leaders.addTo(map);
            // Leave room at the top for the bar of state buttons.
            if (fit !== false) map.fitBounds(map.home, { paddingTopLeft: [6, bar.height() + 4], paddingBottomRight: [6, 6] });
            bar.update();
            spreadPins();
        }

        function showState(name, opts) {
            if (!stateBounds[name]) return;
            opts = opts || {};
            mode = 'state';
            current = name;
            map.closePopup();
            shown.clearLayers();
            (byState[name] || []).forEach(function (shop) { shown.addLayer(markers[shop.id]); });
            statesLayer.setStyle(style);
            pinLayer.remove();
            leaders.remove();
            // The state, widened to take in any of its shops pinned outside it.
            var area = L.latLngBounds(stateBounds[name].getSouthWest(), stateBounds[name].getNorthEast());
            (byState[name] || []).forEach(function (shop) { area.extend([shop.lat, shop.lng]); });
            var padding = L.point(24, 24);
            backBelowZoom = map.getBoundsZoom(area, false, padding) - 1.5;
            if (opts.fit !== false) map.fitBounds(area, { padding: padding, maxZoom: 15 });
            bar.update();
        }

        function showNearby(here) {
            mode = 'nearby';
            current = null;
            shown.clearLayers();
            Object.keys(markers).forEach(function (id) { shown.addLayer(markers[id]); });
            if (statesLayer) statesLayer.setStyle(style);
            pinLayer.remove();
            leaders.remove();
            backBelowZoom = 7;
            map.setView(here, 14);
            bar.update();
        }

        map.on('zoomend', function () {
            if (mode !== 'states' && statesLayer && map.getZoom() < backBelowZoom) showAll(false);
            if (mode === 'states') spreadPins();
        });

        // While a state is open (or near me), tap an empty spot to add a shop there.
        map.on('click', function (e) {
            if (mode === 'states') return;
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
                showNearby(here);
            });
        }

        // ----- state pins: how many shops each state has -----

        // On a narrow screen the pins for Selangor, Kuala Lumpur and Putrajaya would
        // sit on top of each other: push overlapping pins apart (a thin line shows
        // where each belongs).
        function spreadPins() {
            if (mode !== 'states' || !pins.length) return;
            var items = pins.map(function (pin) {
                return { pin: pin, at: map.latLngToLayerPoint(pin.latlng), off: L.point(0, 0) };
            });
            var gap = 42; // pins are 36 px wide: keep a little space between them
            for (var round = 0; round < 40; round++) {
                var moved = false;
                for (var i = 0; i < items.length; i++) {
                    for (var j = i + 1; j < items.length; j++) {
                        var a = items[i].at.add(items[i].off);
                        var b = items[j].at.add(items[j].off);
                        var d = a.distanceTo(b);
                        if (d >= gap) continue;
                        var dir = d > 0.5 ? b.subtract(a).divideBy(d) : L.point(1, -0.6 + 0.3 * j);
                        var push = dir.multiplyBy((gap - d) / 2 + 0.5);
                        items[i].off = items[i].off.subtract(push);
                        items[j].off = items[j].off.add(push);
                        moved = true;
                    }
                }
                if (!moved) break;
            }
            leaders.clearLayers();
            items.forEach(function (item) {
                var spot = map.layerPointToLatLng(item.at.add(item.off));
                item.pin.marker.setLatLng(spot);
                if (item.off.distanceTo(L.point(0, 0)) > 6) {
                    leaders.addLayer(L.polyline([item.pin.latlng, spot], { color: '#2563eb', weight: 1.5, opacity: 0.7, interactive: false }));
                    leaders.addLayer(L.circleMarker(item.pin.latlng, { radius: 3, color: '#2563eb', weight: 1, fillColor: '#2563eb', fillOpacity: 1, interactive: false }));
                }
            });
        }

        // ----- the bar at the top: where you are, and a button per state with shops -----

        function stateBar(container) {
            var root = h('div', 'map-bar');
            var head = h('div', 'map-bar-head');
            var back = h('button', 'map-back', '← All states');
            back.type = 'button';
            var title = h('span', 'map-bar-title');
            head.append(back, title);
            var chips = h('div', 'map-chips');
            root.append(head, chips);
            container.appendChild(root);
            L.DomEvent.disableClickPropagation(root);
            L.DomEvent.disableScrollPropagation(root);
            back.addEventListener('click', function () { showAll(); });

            var names = Object.keys(byState).sort(function (a, b) { return count(b) - count(a) || a.localeCompare(b); });
            names.forEach(function (name) {
                var chip = h('button', 'chip', name + ' ');
                chip.type = 'button';
                chip.dataset.state = name;
                chip.append(h('b', null, String(count(name))));
                chip.addEventListener('click', function () { showState(name); });
                chips.append(chip);
            });

            return {
                height: function () { return root.offsetHeight + 10; },
                update: function () {
                    back.hidden = mode === 'states' || !statesLayer; // no borders loaded: nothing to go back to
                    title.textContent = mode === 'state'
                        ? current + ' · ' + count(current) + (count(current) === 1 ? ' shop' : ' shops')
                        : mode === 'nearby'
                            ? 'Shops near you'
                            : names.length ? (TOUCH ? 'Tap' : 'Click') + ' a state to see its shops' : 'No shops yet';
                    Array.prototype.forEach.call(chips.children, function (chip) {
                        chip.classList.toggle('active', chip.dataset.state === current);
                    });
                    var active = chips.querySelector('.active');
                    if (active && active.scrollIntoView) active.scrollIntoView({ block: 'nearest', inline: 'center' });
                },
            };
        }

        // ----- load the state borders, then open the right view -----

        fetchJson(el.dataset.states)
            .then(function (collection) {
                statesLayer = L.geoJSON(collection, {
                    pane: 'states',
                    style: style,
                    onEachFeature: function (feature, layer) {
                        var name = feature.properties.name;
                        stateBounds[name] = layer.getBounds();
                        if (!TOUCH) {
                            layer.bindTooltip(name + (count(name) ? ' · ' + count(name) + (count(name) === 1 ? ' shop' : ' shops') : ''), { sticky: true, direction: 'top' });
                        }
                        layer.on('click', function (e) {
                            // In the states view, or on another state: open it. On the open
                            // state, let the map offer "Add a food shop here".
                            if (mode === 'states' || name !== current) {
                                L.DomEvent.stopPropagation(e);
                                showState(name);
                            }
                        });
                        if (count(name)) {
                            var latlng = L.latLng(feature.properties.pin[0], feature.properties.pin[1]);
                            var marker = L.marker(latlng, {
                                title: name + ': ' + count(name) + (count(name) === 1 ? ' shop' : ' shops'),
                                icon: L.divIcon({ className: 'state-pin-icon', html: '<span class="state-pin">' + count(name) + '</span>', iconSize: [36, 36], iconAnchor: [18, 18] }),
                                riseOnHover: true,
                            }).on('click', function () { showState(name); });
                            pins.push({ name: name, latlng: latlng, marker: marker });
                            pinLayer.addLayer(marker);
                        }
                    },
                }).addTo(map);

                popupsClearOfBar(); // the bar has its state buttons now
                var focusShop = shops.filter(function (shop) { return shop.id === options.focus; })[0];
                if (focusShop && focusShop.state && stateBounds[focusShop.state]) {
                    // /map?shop=12: that shop's state, zoomed in on its pin.
                    showState(focusShop.state, { fit: false });
                    map.setView(markers[focusShop.id].getLatLng(), 16);
                    markers[focusShop.id].openPopup();
                } else if (options.state && stateBounds[options.state]) {
                    showState(options.state); // /map?state=Selangor
                } else {
                    showAll();
                }
            })
            .catch(function () {
                // No state borders: show every shop's pin, as a plain map.
                mode = 'nearby';
                backBelowZoom = -1;
                Object.keys(markers).forEach(function (id) { shown.addLayer(markers[id]); });
                bar.update();
                if (options.focus && markers[options.focus]) {
                    map.setView(markers[options.focus].getLatLng(), 16);
                    markers[options.focus].openPopup();
                }
            });

        return map;
    }

    // ---------- picker: set one shop's pin ----------

    function fetchJson(url) {
        return fetch(url).then(function (res) {
            if (!res.ok) {
                var error = new Error('Lookup failed with HTTP ' + res.status);
                error.status = res.status;
                throw error;
            }
            return res.json();
        });
    }

    function searchPlaces(query) {
        var url = NOMINATIM + '/search?format=jsonv2&addressdetails=1&countrycodes=my&limit=5&accept-language=en&q=' + encodeURIComponent(query);
        return fetchJson(url).then(function (places) { return Array.isArray(places) ? places : []; });
    }

    function wait(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    function picker(root, options) {
        var mapEl = root.querySelector('.map');
        if (!window.L) return mapUnavailable(mapEl);
        var map = baseMap(mapEl, { dragging: !TOUCH });
        if (TOUCH) twoFingerHint(mapEl);
        var form = root.closest('form');
        var submitButton = form.querySelector('[type=submit]');
        var latInput = root.querySelector('[name=latitude]');
        var lngInput = root.querySelector('[name=longitude]');
        var coords = root.querySelector('[data-coords]');
        var results = root.querySelector('[data-results]');
        var address = options.address;
        var stateSelect = options.state;   // optional <select>
        var areaInput = options.area;      // optional <input>
        var autoState = false;             // true while State / Area came from a map lookup, not the user
        var autoArea = false;
        var pastedState = false;           // true while they came from pasted text (the map won't replace them)
        var pastedArea = false;

        var marker = null;
        var autoFilled = false;               // true while the location text came from the pin, not the user
        var lookupTimer = null;
        var lookupSeq = 0;                    // pin -> address lookups
        var findSeq = 0;                      // typed location -> pin lookups
        var finding = null;                   // promise while a typed location is being looked up
        var lastFound = address.value.trim(); // the location text we last looked up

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
                marker.on('dragend', function () { pinByHand(marker.getLatLng()); });
            } else {
                marker.setLatLng(latlng);
            }

            latInput.value = latlng.lat.toFixed(7);
            lngInput.value = latlng.lng.toFixed(7);
            showCoords(pinnedText(latlng) + ' Drag the pin to adjust it.', 'set');
            if (opts.zoom) map.flyTo(latlng, opts.zoom, { duration: 0.8 });

            if (opts.placeName) {
                // From a search: already known to be in Malaysia, and we have its name.
                clearTimeout(lookupTimer);
                lookupSeq++;
                if (canFillAddress()) {
                    address.value = tidyAddress(opts.placeName);
                    autoFilled = true;
                }
                fillStateArea(opts.address);
            } else {
                lookupSpot(latlng);
            }
        }

        // Clicking, dragging or "Use my location" wins over a typed location still being looked up.
        function pinByHand(latlng, opts) {
            findSeq++;
            finding = null;
            results.replaceChildren();
            setPin(latlng, opts);
        }

        // Fill State and Area from an OpenStreetMap address, unless the user set them.
        // Same rules as Shop::placeFromAddress() on the server; the lists come from
        // the State select's data attributes so they're defined once, in Shop.php.
        function fillStateArea(place) {
            if (!place || !stateSelect || !areaInput) return;
            var codes = JSON.parse(stateSelect.dataset.codes);
            var aliases = JSON.parse(stateSelect.dataset.aliases);
            var fields = JSON.parse(stateSelect.dataset.areaFields);

            var state = codes[place['ISO3166-2-lvl4']] || stateFromName(place.state, codes, aliases);
            if (state && (!stateSelect.value || autoState) && !pastedState) {
                stateSelect.value = state;
                autoState = true;
            }

            var council = new RegExp(stateSelect.dataset.council, 'i');
            var area = null;
            fields.some(function (field) {
                area = (place[field] || '').trim().replace(council, '').trim() || null;
                return area;
            });
            if (area && (!areaInput.value.trim() || autoArea) && !pastedArea) {
                areaInput.value = area;
                autoArea = true;
            }
        }

        function stateFromName(name, codes, aliases) {
            name = (name || '').toLowerCase();
            if (!name) return null;
            var lookup = Object.assign({}, aliases);
            Object.keys(codes).forEach(function (code) { lookup[codes[code].toLowerCase()] = codes[code]; });
            var hit = Object.keys(lookup).filter(function (fragment) { return name.indexOf(fragment) !== -1; })[0];
            return hit ? lookup[hit] : null;
        }

        // Never overwrite a location the user typed themselves.
        function canFillAddress() {
            return !address.value.trim() || autoFilled;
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
                fetchJson(url)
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
                        fillStateArea(place);
                    })
                    .catch(function () { /* the user can type the location themselves */ });
            }, 800);
        }

        // ----- typed location -> map -----

        // Look up what the user typed in Location, then fly the map and the pin there.
        // Runs on Enter or when the box loses focus; never while typing, as Nominatim's
        // usage policy forbids search-as-you-type.
        // opts.reveal: scroll the map into view when found (on a phone it is below the box).
        function findTypedLocation(opts) {
            var query = address.value.trim();
            if (!query || autoFilled || query === lastFound) return finding || Promise.resolve();
            lastFound = query;
            var seq = ++findSeq;
            results.replaceChildren();
            showCoords('Finding "' + query + '" on the map…', null);

            finding = lookupAddress(query)
                .then(function (result) {
                    var places = result.places;
                    if (seq !== findSeq) return 'stale';
                    if (!places.length) {
                        showCoords('Could not find "' + query + '" on the map. ' + TAP.charAt(0).toUpperCase() + TAP.slice(1) + ' the map to pin the shop instead.', 'warn');
                        return 'not-found';
                    }
                    setPin([+places[0].lat, +places[0].lon], { zoom: result.precision === 'area' ? 15 : 17, placeName: places[0].display_name, address: places[0].address });
                    if (result.precision === 'area') {
                        showCoords(pinnedText(marker.getLatLng()) + ' Couldn’t find the exact address, so the pin is only in "' + result.matched + '". Drag it to the shop.', 'warn');
                    } else if (result.precision === 'street') {
                        showCoords(pinnedText(marker.getLatLng()) + ' Pinned on ' + result.matched.split(',')[0].trim() + ', the street in the address. Drag the pin onto the shop if needed.', 'set');
                    } else {
                        showCoords(pinnedText(marker.getLatLng()) + ' Found from the location you typed. Drag the pin to adjust it.', 'set');
                        listOtherMatches(distinctPlaces(places).slice(1));
                    }
                    if (opts && opts.reveal) reveal(mapEl);
                    return result.precision === 'area' ? 'approximate' : result.precision === 'street' ? 'street' : 'found';
                })
                .catch(function (error) {
                    if (seq !== findSeq) return 'stale';
                    lastFound = ''; // let Enter try the same text again
                    showCoords(error.status === 429
                        ? 'The map search is busy. Wait a few seconds, then ' + RETRY + ' to try again.'
                        : 'Couldn’t look up that location. Check your connection and ' + RETRY + ' to try again, or ' + TAP + ' the map to pin the shop.', 'warn');
                    return 'error';
                })
                .then(function (result) {
                    if (seq === findSeq) finding = null;
                    return result;
                });
            return finding;
        }

        // OpenStreetMap often can't match a whole Malaysian address (unit numbers,
        // floors, or a postal town that differs from its own), so try simpler forms,
        // most precise first, one request a second as Nominatim asks. For
        //   "G-09, Ground Floor, Tower 4&5, PFCC, Jalan Puteri 1/2, Bandar Puteri, 47100 Puchong, Selangor"
        // the unit and floor parts are dropped, then it tries the rest, the building
        // ("PFCC"), the street ("Jalan Puteri 1/2"), the area ("Bandar Puteri, Puchong")
        // and the town ("Puchong, Selangor").
        // A part looked up on its own must be in the address's state, and a building
        // also in its town, since names repeat across Malaysia. Resolves to
        // { places, precision: 'exact' | 'street' | 'area', matched }.
        var UNIT_PART = /^(?:(?:no\.?|lot|unit|suite|shop|block|blok|tower|level|lvl|floor|tingkat|aras|ground|lobby)\b|(?:ground|first|second|third|\d+(?:st|nd|rd|th))\s+floor\b|(?:[a-z]|lg|ug|gf)?-?\d+[a-z]?(?:[-\/]\d+[a-z]?)*$)/i;
        var STREET_PART = /^(?:jalan|jln|lorong|lrg|persiaran|lebuh|lebuhraya)\b/i;
        var AREA_PART = /^(?:kawasan|taman|tmn|bandar|kampung|kg|desa|pusat|bukit|seksyen|section|ss\s?\d)\b/i;

        function lookupAddress(query) {
            var parts = query.split(',').map(function (p) { return p.trim(); }).filter(Boolean);
            var codes = stateSelect ? JSON.parse(stateSelect.dataset.codes) : {};
            var aliases = stateSelect ? JSON.parse(stateSelect.dataset.aliases) : {};
            var state = stateSelect ? stateFromName(query, codes, aliases) : null;
            var stateNames = Object.keys(codes).map(function (code) { return codes[code].toLowerCase(); });
            var isState = function (part) { return stateNames.indexOf(part.toLowerCase()) !== -1; };

            // Unit, floor and tower parts at the start never match anything.
            while (parts.length > 1 && UNIT_PART.test(parts[0])) parts.shift();
            var cleaned = parts.join(', ');

            // The town: after the postcode ("47100 Puchong"), or the last place before the state.
            var town = null;
            parts.forEach(function (part) {
                var m = part.match(/^\d{5}\s+(.+)$/);
                if (m) town = m[1];
            });
            if (!town) {
                town = parts.slice(1).reverse().filter(function (part) {
                    return !STREET_PART.test(part) && !/^\d/.test(part) && !isState(part);
                })[0] || null;
            }

            // How precise a match for this text is, from what it starts with: a street
            // gives the street, an area or town only the area. A single name ("PFCC",
            // "Pavilion KL") is exactly what was asked for.
            var precisionOf = function (text) {
                var first = text.split(',')[0].trim();
                if (text.indexOf(',') === -1) return 'exact';
                if (STREET_PART.test(first)) return 'street';
                if (AREA_PART.test(first) || /^\d/.test(first) || isState(first)) return 'area';
                return 'exact';
            };

            var tries = [{ text: cleaned, precision: precisionOf(cleaned) }];
            // The building or landmark: the part just before the street ("PFCC").
            var street = parts.filter(function (part) { return STREET_PART.test(part); })[0];
            var building = street ? parts[parts.indexOf(street) - 1] : null;
            if (building && !AREA_PART.test(building) && !/^\d/.test(building) && !isState(building)) {
                tries.push({ text: building, precision: 'exact', sameState: true, sameTown: true });
            }
            if (parts.length > 2) {
                var shorter = parts.slice(1).join(', ');
                tries.push({ text: shorter, precision: precisionOf(shorter) });
            }
            parts.forEach(function (part) {
                if (STREET_PART.test(part) && parts.length > 1) tries.push({ text: part, precision: 'street', sameState: true });
            });
            parts.forEach(function (part) {
                if (AREA_PART.test(part) && parts.length > 1) {
                    tries.push({ text: part + (town ? ', ' + town : ''), precision: 'area', sameState: true });
                }
            });
            if (town) tries.push({ text: town + (state ? ', ' + state : ''), precision: 'area' });

            var seen = {};
            tries = tries.filter(function (t) {
                var key = t.text.toLowerCase();
                return seen[key] ? false : (seen[key] = true);
            }).slice(0, 6);

            var inTown = function (place) {
                return !!town && (place.display_name || '').toLowerCase().indexOf(town.toLowerCase()) !== -1;
            };

            var i = 0;
            function next() {
                if (i >= tries.length) return Promise.resolve({ places: [], precision: null, matched: null });
                var attempt = tries[i];
                return (i++ > 0 ? wait(1100) : Promise.resolve())
                    .then(function () { return searchPlaces(attempt.text); })
                    .then(function (places) {
                        if (attempt.sameState && state) {
                            places = places.filter(function (p) { return placeState(p.address) === state; });
                        }
                        if (attempt.sameTown && town) places = places.filter(inTown);
                        // Where a name repeats, prefer the one in the address's town.
                        places = places.filter(inTown).concat(places.filter(function (p) { return !inTown(p); }));
                        return places.length
                            ? { places: places, precision: attempt.precision, matched: attempt.text }
                            : next();
                    });
            }
            return next();
        }

        function placeState(place) {
            if (!place || !stateSelect) return null;
            var codes = JSON.parse(stateSelect.dataset.codes);
            return codes[place['ISO3166-2-lvl4']] || stateFromName(place.state, codes, JSON.parse(stateSelect.dataset.aliases));
        }


        // A long road comes back as several pieces with the same name. Keep a place
        // only if its name is new and it is more than 300 m from every place kept.
        function distinctPlaces(places) {
            var kept = [];
            places.forEach(function (place) {
                var here = L.latLng(+place.lat, +place.lon);
                var repeat = kept.some(function (k) {
                    return k.display_name === place.display_name
                        || here.distanceTo([+k.lat, +k.lon]) < 300;
                });
                if (!repeat) kept.push(place);
            });
            return kept;
        }

        function listOtherMatches(places) {
            results.replaceChildren();
            if (!places.length) return;
            results.append(h('li', 'note', 'Not the right place? Other matches:'));
            places.forEach(function (place) {
                var item = h('li', null, place.display_name);
                item.tabIndex = 0;
                function choose() {
                    results.replaceChildren();
                    setPin([+place.lat, +place.lon], { zoom: 17, placeName: place.display_name, address: place.address });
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
        }

        address.addEventListener('input', function () { autoFilled = false; });
        if (stateSelect) stateSelect.addEventListener('change', function () { autoState = pastedState = false; });
        if (areaInput) areaInput.addEventListener('input', function () { autoArea = pastedArea = false; });

        // Enter (Search on a phone keyboard) in Location finds it on the map instead
        // of submitting the form. On a phone, close the keyboard so the map shows.
        address.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                findTypedLocation({ reveal: true });
                if (TOUCH) address.blur();
            }
        });
        address.addEventListener('change', function () { findTypedLocation(); });

        // Saving straight from the Location box: finish the lookup first and show
        // the pin, so the shop is never saved at a spot the user hasn't seen.
        form.addEventListener('submit', function (e) {
            var query = address.value.trim();
            var unchecked = query && !autoFilled && query !== lastFound;
            if (!finding && !unchecked && (latInput.value || !query)) return;

            e.preventDefault();
            findTypedLocation().then(function () {
                mapEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                if (latInput.value && !coords.classList.contains('warn')) {
                    showCoords(pinnedText(L.latLng(+latInput.value, +lngInput.value))
                        + ' Check the pin, then press "' + submitButton.textContent.trim() + '" again.', 'set');
                }
            });
        });

        map.on('click', function (e) { pinByHand(e.latlng); });

        var dot = null;
        onLocate(root.querySelector('[data-locate]'), function (here) {
            if (!map.malaysia.contains(here)) {
                alert('Your location is outside Malaysia, so it cannot be used as the shop location.');
                return;
            }
            dot = youAreHere(map, here, dot);
            pinByHand(here, { zoom: 17 });
        });

        // Editing, or back after a validation error: show the saved pin, or find
        // the typed location if there is no pin yet.
        var lat = parseFloat(latInput.value);
        var lng = parseFloat(lngInput.value);
        if (isFinite(lat) && isFinite(lng)) {
            setPin([lat, lng], { zoom: 16 });
        } else if (address.value.trim()) {
            lastFound = '';
            findTypedLocation();
        }

        // Used by the "Paste a Google Maps link" box (public/js/link-import.js).
        return {
            map: map,

            hasPin: function () {
                return latInput.value !== '';
            },

            // State and Area read from pasted text: kept even if the map suggests others.
            setStateArea: function (state, area) {
                if (state && stateSelect && (!stateSelect.value || autoState || pastedState)) {
                    stateSelect.value = state;
                    autoState = false;
                    pastedState = true;
                }
                if (area && areaInput && (!areaInput.value.trim() || autoArea || pastedArea)) {
                    areaInput.value = area;
                    autoArea = false;
                    pastedArea = true;
                }
            },

            // Pin a place from a link. Its address becomes the Location unless the user
            // typed one; State and Area fill in from the pin, as for a map click.
            placeAt: function (lat, lng, locationText) {
                if (locationText && canFillAddress()) {
                    address.value = tidyAddress(locationText);
                    autoFilled = false; // keep it: the lookup from the pin won't replace it
                }
                lastFound = address.value.trim(); // the pin is set, so Save won't look this up again
                pinByHand(L.latLng(lat, lng), { zoom: 17 });
                reveal(mapEl);
            },

            // Look up text such as "Restoran Hakka, Jalan Raja Chulan" as if typed in Location.
            // Resolves to 'found', 'street', 'approximate', 'not-found' or 'error'.
            findText: function (text) {
                address.value = tidyAddress(text);
                autoFilled = false;
                lastFound = '';
                return findTypedLocation({ reveal: true });
            },
        };
    }

    // ---------- single: one shop's pin, on its own page ----------

    function single(el, shop) {
        if (!window.L) return mapUnavailable(el);
        var map = baseMap(el, { dragging: !TOUCH });
        if (TOUCH) twoFingerHint(el);
        L.marker([shop.lat, shop.lng], { title: shop.name }).addTo(map);
        map.setView([shop.lat, shop.lng], 16);
        return map;
    }

    // ---------- folder: the shops in a wishlist folder ----------
    //
    // Every shop pinned, zoomed to fit them all. Shops at exactly the same spot
    // (one food court, say) share a pin whose pop-up lists them all, so none
    // hides under another. On phones one finger scrolls the page and two move
    // the map, as on a shop's page.

    function folder(el, shops) {
        if (!window.L) return mapUnavailable(el);
        var map = baseMap(el, { dragging: !TOUCH });
        if (TOUCH) twoFingerHint(el);

        var spots = {};
        shops.forEach(function (shop) {
            var key = (+shop.lat).toFixed(5) + ',' + (+shop.lng).toFixed(5);
            (spots[key] = spots[key] || []).push(shop);
        });

        // Pop-ups scroll inside the map rather than running past its bottom.
        var popupHeight = Math.min(320, Math.max(150, el.clientHeight - 110));
        var area = L.latLngBounds([]);
        Object.keys(spots).forEach(function (key) {
            var here = spots[key];
            var content = shopPopup(here[0]);
            if (here.length > 1) {
                content = h('div', 'popup-group');
                content.append(h('p', 'popup-count', here.length + ' shops here'));
                here.forEach(function (shop) { content.append(shopPopup(shop)); });
            }
            var names = here.map(function (shop) { return shop.name; }).join(', ');
            L.marker([here[0].lat, here[0].lng], { title: names, alt: names })
                .bindPopup(content, { maxHeight: popupHeight, autoPanPadding: [16, 16] })
                .addTo(map);
            area.extend([here[0].lat, here[0].lng]);
        });

        if (Object.keys(spots).length === 1) map.setView(area.getCenter(), 16);
        // Pins stand up from their point, so leave more room at the top.
        else if (area.isValid()) map.fitBounds(area, { paddingTopLeft: [36, 56], paddingBottomRight: [36, 20], maxZoom: 16 });
        return map;
    }

    window.MalaysiaMap = { overview: overview, folder: folder, picker: picker, single: single };
})();

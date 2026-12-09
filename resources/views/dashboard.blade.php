@extends('layouts.app')

@section('title', 'Dashboard')

@php($stateCount = $groups->where('key', '!=', 'none')->count())

@section('content')
    <div class="page-head">
        <div>
            <h1>Food nearby</h1>
            <p>{{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }} in {{ $stateCount }} {{ Str::plural('state', $stateCount) }} · {{ $myCount }} added by you</p>
        </div>
        <div class="page-actions hide-on-phone">
            <a class="btn btn-light" href="{{ route('map') }}">View map</a>
            <a class="btn btn-lead" href="{{ route('shops.create') }}">+ Add shop</a>
        </div>
    </div>

    @if ($shops->isEmpty())
        <div class="empty">
            <h2>No food shops yet</h2>
            <p>Add the first one and pin it on the map of Malaysia.</p>
            <a class="btn" href="{{ route('shops.create') }}">+ Add shop</a>
        </div>
    @else
        <div class="list-tools">
            <input type="search" id="shop-search" placeholder="Search shops, food or areas" aria-label="Search shops"
                   autocomplete="off" enterkeyhint="search">
            <select id="state-filter" aria-label="Show shops in">
                <option value="">All states ({{ $shops->count() }})</option>
                @foreach ($groups as $group)
                    <option value="{{ $group['key'] }}">{{ $group['state'] }} ({{ $group['count'] }})</option>
                @endforeach
            </select>
            @if ($shops->count() > 1)
                <button type="button" class="btn btn-light" id="nearest-first">Nearest first</button>
            @endif
        </div>
        <p class="list-summary" id="list-summary" aria-live="polite" hidden></p>

        <div id="shop-groups">
            @foreach ($groups as $group)
                <details class="state-group" open data-state="{{ $group['key'] }}">
                    <summary>
                        <h2>{{ $group['state'] }}</h2>
                        <span class="group-count" data-count>{{ $group['count'] }} {{ Str::plural('shop', $group['count']) }}</span>
                    </summary>

                    @if ($group['key'] !== 'none')
                        <a class="group-map-link" href="{{ route('map', ['state' => $group['state']]) }}">View {{ $group['state'] }} on the map</a>
                    @else
                        <p class="group-note">Saved before shops had a state and area. Edit them to set one.</p>
                    @endif

                    @foreach ($group['areas'] as $area)
                        <section class="area-group">
                            <h3 class="area-name">{{ $area['area'] }} <span class="group-count" data-count>{{ $area['shops']->count() }}</span></h3>
                            <div class="shop-grid">
                                @foreach ($area['shops'] as $shop)
                                    @include('shops.card')
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </details>
            @endforeach
        </div>

        <div class="empty" id="no-results" hidden>
            <h2>No shops match your search</h2>
            <p>Try another word, or show all states.</p>
            <button type="button" class="btn btn-light" id="clear-search">Clear search</button>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            var groupsEl = document.getElementById('shop-groups');
            if (!groupsEl) return;

            var search = document.getElementById('shop-search');
            var stateFilter = document.getElementById('state-filter');
            var summary = document.getElementById('list-summary');
            var noResults = document.getElementById('no-results');
            var total = groupsEl.querySelectorAll('.shop-card').length;

            function shops(n) {
                return n + (n === 1 ? ' shop' : ' shops');
            }

            // ---- Search and state filter: hide what doesn't match, update the counts ----

            function applyFilters() {
                var words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
                var state = stateFilter.value;
                var shown = 0;

                groupsEl.querySelectorAll('.state-group').forEach(function (group) {
                    var inState = 0;
                    var stateOk = !state || group.dataset.state === state;

                    group.querySelectorAll('.area-group').forEach(function (area) {
                        var inArea = 0;
                        area.querySelectorAll('.shop-card').forEach(function (card) {
                            var match = stateOk && words.every(function (word) {
                                return card.dataset.search.indexOf(word) !== -1;
                            });
                            card.hidden = !match;
                            if (match) inArea++;
                        });
                        area.hidden = inArea === 0;
                        area.querySelector('[data-count]').textContent = inArea;
                        inState += inArea;
                    });

                    group.hidden = inState === 0;
                    group.querySelector('summary [data-count]').textContent = shops(inState);
                    if (words.length && inState) group.open = true; // show matches in folded groups
                    shown += inState;
                });

                var filtering = words.length > 0 || state !== '';
                markLongDescriptions();
                summary.hidden = !filtering;
                summary.textContent = 'Showing ' + shown + ' of ' + shops(total) + '.';
                noResults.hidden = shown > 0;

                // Keep the address bar in step, so a filtered list can be reloaded or shared.
                var params = new URLSearchParams(location.search);
                search.value.trim() ? params.set('q', search.value.trim()) : params.delete('q');
                state ? params.set('state', state) : params.delete('state');
                history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params : ''));
            }

            var params = new URLSearchParams(location.search);
            search.value = params.get('q') || '';
            if (Array.prototype.some.call(stateFilter.options, function (o) { return o.value === params.get('state'); })) {
                stateFilter.value = params.get('state');
            }

            // ---- "Show more" on descriptions longer than three lines ----

            function markLongDescriptions() {
                groupsEl.querySelectorAll('.shop-card .desc:not(.open)').forEach(function (desc) {
                    if (desc.offsetParent === null) return; // hidden: check again when shown
                    desc.nextElementSibling.hidden = desc.scrollHeight <= desc.clientHeight + 1;
                });
            }
            groupsEl.addEventListener('click', function (e) {
                var more = e.target.closest('.more');
                if (!more) return;
                var desc = more.previousElementSibling;
                var open = desc.classList.toggle('open');
                more.textContent = open ? 'Show less' : 'Show more';
            });
            markLongDescriptions();
            window.addEventListener('resize', markLongDescriptions);
            groupsEl.addEventListener('toggle', markLongDescriptions, true);

            search.addEventListener('input', applyFilters);
            stateFilter.addEventListener('change', applyFilters);
            document.getElementById('clear-search').addEventListener('click', function () {
                search.value = '';
                stateFilter.value = '';
                applyFilters();
                search.focus();
            });
            applyFilters();

            // ---- "Nearest first": distance badges, and closest shops, areas and states first ----

            var nearest = document.getElementById('nearest-first');
            nearest && nearest.addEventListener('click', function () {
                if (!navigator.geolocation) {
                    alert('Your browser cannot share its location.');
                    return;
                }
                nearest.disabled = true;
                nearest.textContent = 'Finding you…';

                navigator.geolocation.getCurrentPosition(function (pos) {
                    var here = pos.coords;
                    groupsEl.querySelectorAll('.shop-card').forEach(function (card) {
                        var km = distanceKm(here.latitude, here.longitude, +card.dataset.lat, +card.dataset.lng);
                        card.dataset.km = km;
                        var badge = card.querySelector('.distance');
                        badge.textContent = formatKm(km) + ' away';
                        badge.hidden = false;
                    });
                    groupsEl.querySelectorAll('.shop-grid').forEach(function (grid) {
                        sortByKm(grid, grid.children, function (card) { return +card.dataset.km; });
                    });
                    groupsEl.querySelectorAll('.state-group').forEach(function (group) {
                        sortByKm(group, group.querySelectorAll('.area-group'), closestIn);
                    });
                    sortByKm(groupsEl, groupsEl.children, closestIn);
                    nearest.textContent = 'Sorted by distance';
                }, function (error) {
                    nearest.disabled = false;
                    nearest.textContent = 'Nearest first';
                    alert(error.code === 1
                        ? 'Location access is blocked. Allow it for this site in your browser settings, then try again.'
                        : error.code === 3
                            ? 'Finding your location took too long. Please try again.'
                            : 'Your location is not available right now. Please try again.');
                }, { enableHighAccuracy: true, timeout: 10000 });
            });

            function closestIn(el) {
                return Math.min.apply(null, Array.prototype.map.call(el.querySelectorAll('.shop-card'), function (card) {
                    return +card.dataset.km;
                }));
            }

            function sortByKm(parent, items, kmOf) {
                Array.prototype.slice.call(items)
                    .sort(function (a, b) { return kmOf(a) - kmOf(b); })
                    .forEach(function (item) { parent.append(item); });
            }

            function distanceKm(lat1, lng1, lat2, lng2) {
                var rad = Math.PI / 180;
                var a = Math.pow(Math.sin((lat2 - lat1) * rad / 2), 2)
                    + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.pow(Math.sin((lng2 - lng1) * rad / 2), 2);
                return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
            }

            function formatKm(km) {
                if (km < 1) return Math.round(km * 1000) + ' m';
                return (km < 10 ? km.toFixed(1) : Math.round(km)) + ' km';
            }
        })();
    </script>
@endpush

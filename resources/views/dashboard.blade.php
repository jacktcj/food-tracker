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
        </div>
        <p class="list-summary" id="list-summary" aria-live="polite" hidden></p>

        {{-- States start folded so a long list stays short (just one state starts open). --}}
        <div id="shop-groups">
            @foreach ($groups as $group)
                <details class="state-group" @if ($groups->count() === 1) open @endif data-state="{{ $group['key'] }}">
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
                    if ((words.length || state) && inState) group.open = true; // show matches in folded groups
                    shown += inState;
                });

                var filtering = words.length > 0 || state !== '';
                document.dispatchEvent(new Event('cards:shown')); // "Show more" where needed (public/js/cards.js)
                summary.hidden = !filtering;
                summary.textContent = 'Showing ' + shown + ' of ' + shops(total) + '.';
                noResults.hidden = shown > 0;

                // Keep the address bar in step, so a filtered list can be reloaded or shared.
                var params = new URLSearchParams(location.search);
                search.value.trim() ? params.set('q', search.value.trim()) : params.delete('q');
                state ? params.set('state', state) : params.delete('state');
                history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params : ''));
            }

            // ---- Folded states: the ones opened stay open in this tab (back from a shop, after saving) ----

            var OPEN_KEY = 'dashboard-open-states';
            try {
                JSON.parse(sessionStorage.getItem(OPEN_KEY) || '[]').forEach(function (key) {
                    groupsEl.querySelectorAll('.state-group').forEach(function (group) {
                        if (group.dataset.state === key) group.open = true;
                    });
                });
            } catch (err) { /* private mode: start folded */ }
            groupsEl.addEventListener('toggle', function (e) {
                if (!e.target.classList || !e.target.classList.contains('state-group')) return;
                var open = Array.prototype.filter.call(groupsEl.querySelectorAll('.state-group'), function (group) { return group.open; })
                    .map(function (group) { return group.dataset.state; });
                try { sessionStorage.setItem(OPEN_KEY, JSON.stringify(open)); } catch (err) { /* not kept */ }
            }, true);

            var params = new URLSearchParams(location.search);
            search.value = params.get('q') || '';
            if (Array.prototype.some.call(stateFilter.options, function (o) { return o.value === params.get('state'); })) {
                stateFilter.value = params.get('state');
            }

            search.addEventListener('input', applyFilters);
            stateFilter.addEventListener('change', applyFilters);
            document.getElementById('clear-search').addEventListener('click', function () {
                search.value = '';
                stateFilter.value = '';
                applyFilters();
                search.focus();
            });
            applyFilters();
        })();
    </script>
@endpush

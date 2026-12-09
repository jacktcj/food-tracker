@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="page-head">
        <div>
            <h1>Food nearby</h1>
            <p>
                {{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }} pinned
                · {{ $myCount }} added by you
            </p>
        </div>
        <div class="page-actions">
            @if ($shops->count() > 1)
                <button type="button" class="btn btn-light" id="nearest-first">Nearest first</button>
            @endif
            <a class="btn btn-light" href="{{ route('map') }}">View map</a>
            <a class="btn" href="{{ route('shops.create') }}">+ Add shop</a>
        </div>
    </div>

    @if ($shops->isEmpty())
        <div class="empty">
            <h2>No food shops yet</h2>
            <p>Add the first one and pin it on the map of Malaysia.</p>
            <a class="btn" href="{{ route('shops.create') }}">+ Add shop</a>
        </div>
    @else
        <div class="shop-grid" id="shop-grid">
            @foreach ($shops as $shop)
                <article class="shop-card" data-lat="{{ $shop->latitude }}" data-lng="{{ $shop->longitude }}">
                    <span class="distance" hidden></span>
                    <h2>{{ $shop->name }}</h2>
                    @if ($shop->description)
                        <p class="desc">{{ $shop->description }}</p>
                    @endif
                    <p class="place">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
                        <span>{{ $shop->address }}</span>
                    </p>
                    <div class="meta">Added by {{ $shop->user->name }} · {{ $shop->created_at->diffForHumans() }}</div>
                    <div class="actions">
                        <a class="btn btn-light btn-sm" href="{{ route('map', ['shop' => $shop->id]) }}">View on map</a>
                        @can('update', $shop)
                            <a class="btn btn-light btn-sm" href="{{ route('shops.edit', $shop) }}">Edit</a>
                            <form method="POST" action="{{ route('shops.destroy', $shop) }}" onsubmit="return confirm('Delete this shop?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        @endcan
                    </div>
                </article>
            @endforeach
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        // "Nearest first": ask the browser where we are, then sort the cards by distance.
        document.getElementById('nearest-first')?.addEventListener('click', function () {
            const button = this;
            if (!navigator.geolocation) {
                alert('Your browser cannot share its location.');
                return;
            }
            button.disabled = true;
            button.textContent = 'Finding you…';

            navigator.geolocation.getCurrentPosition(function (pos) {
                const grid = document.getElementById('shop-grid');
                const cards = Array.from(grid.children);
                cards.forEach(function (card) {
                    const km = distanceKm(pos.coords.latitude, pos.coords.longitude, +card.dataset.lat, +card.dataset.lng);
                    card.dataset.km = km;
                    const badge = card.querySelector('.distance');
                    badge.textContent = formatKm(km) + ' away';
                    badge.hidden = false;
                });
                cards.sort(function (a, b) { return a.dataset.km - b.dataset.km; })
                    .forEach(function (card) { grid.append(card); });
                button.textContent = 'Sorted by distance';
            }, function () {
                button.disabled = false;
                button.textContent = 'Nearest first';
                alert('Could not get your location. Allow location access in your browser and try again.');
            }, { enableHighAccuracy: true, timeout: 10000 });
        });

        function distanceKm(lat1, lng1, lat2, lng2) {
            const rad = Math.PI / 180;
            const a = Math.sin((lat2 - lat1) * rad / 2) ** 2
                + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin((lng2 - lng1) * rad / 2) ** 2;
            return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        }

        function formatKm(km) {
            if (km < 1) return Math.round(km * 1000) + ' m';
            return (km < 10 ? km.toFixed(1) : Math.round(km)) + ' km';
        }
    </script>
@endpush

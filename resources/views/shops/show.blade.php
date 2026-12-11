@extends('layouts.app')

@section('title', $shop->name)

@section('content')
    @include('partials.leaflet')

    <a class="back-link" href="{{ route('dashboard') }}">← All shops</a>

    <article class="shop-page">
        <header class="shop-page-head">
            <p class="shop-page-place">{{ $shop->state ?? 'Location not set' }}@if ($shop->area) › {{ $shop->area }}@endif</p>
            <h1>{{ $shop->name }}</h1>
            <a class="shop-address" href="{{ $shop->mapsUrl() }}" target="_blank" rel="noopener nofollow ugc" title="Open in Google Maps">
                <svg class="pin" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
                <span>{{ $shop->address }}</span>
                <svg class="ext" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/></svg>
            </a>

            {{-- Opening hours, under the address. Anyone can add them when they're missing. --}}
            <div class="shop-page-hours">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <div>
                    <strong>Opening hours</strong>
                    @if ($shop->opening_hours)
                        <p>{{ $shop->opening_hours }}</p>
                    @else
                        <p class="not-added">Not added yet. <a href="{{ route('shops.edit', $shop) }}#opening_hours">Add hours</a></p>
                    @endif
                </div>
            </div>
        </header>

        <div class="shop-page-actions">
            <a class="btn" href="{{ $shop->directionsUrl() }}" target="_blank" rel="noopener"
               data-directions data-name="{{ $shop->name }}" data-waze="{{ $shop->wazeUrl() }}" data-gmaps="{{ $shop->directionsUrl() }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 11 19-9-9 19-2-8-8-2Z"/></svg>
                Directions
            </a>
            <a class="btn btn-light" href="{{ route('map', ['shop' => $shop->id]) }}">View on map</a>
            @include('wishlists.save-button', ['saved' => $saved, 'label' => true])
            @can('update', $shop)
                <span class="owner-actions">
                    <a class="btn btn-light" href="{{ route('shops.edit', $shop) }}">Edit</a>
                    <form method="POST" action="{{ route('shops.destroy', $shop) }}" onsubmit="return confirm('Delete this shop for everyone?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger" data-busy="Deleting…">Delete</button>
                    </form>
                </span>
            @endcan
        </div>

        <div class="shop-page-body">
            <div class="shop-page-info">
                @if ($shop->description)
                    <section>
                        <h2>About</h2>
                        {{-- Web addresses in the description are clickable. --}}
                        <p class="shop-page-desc">{{ App\Support\Linkify::html($shop->description) }}</p>
                    </section>
                @endif

                @if ($shop->link)
                    <section>
                        <h2>Link</h2>
                        <a class="shop-page-link" href="{{ $shop->link }}" target="_blank" rel="noopener nofollow ugc">
                            <span>
                                <strong>{{ $shop->linkLabel() }}</strong>
                                <small>{{ $shop->link }}</small>
                            </span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/></svg>
                        </a>
                    </section>
                @endif

                <p class="shop-page-meta">Added by {{ $shop->user->name }} · {{ $shop->created_at->format('j M Y') }}</p>
            </div>

            <div class="map shop-page-map" data-bounds="{{ json_encode(App\Models\Shop::BOUNDS) }}"></div>
        </div>
    </article>
@endsection

@push('scripts')
    <script>
        window.MalaysiaMap && MalaysiaMap.single(document.querySelector('.shop-page-map'), {{ Js::from([
            'name' => $shop->name, 'lat' => $shop->latitude, 'lng' => $shop->longitude,
        ]) }});
    </script>
@endpush

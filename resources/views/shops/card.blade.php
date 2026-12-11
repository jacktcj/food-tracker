{{-- One shop on the dashboard. data-search holds the words the search box matches. --}}
<article class="shop-card"
         data-lat="{{ $shop->latitude }}" data-lng="{{ $shop->longitude }}"
         data-search="{{ mb_strtolower(implode(' ', [$shop->name, $shop->description, $shop->address, $shop->area, $shop->state, $shop->user->name])) }}">
    <header class="shop-head">
        <h4><a class="shop-title-link" href="{{ route('shops.show', $shop) }}">{{ $shop->name }}</a></h4>
        <span class="distance" hidden></span>
        @include('wishlists.save-button', ['saved' => isset($savedShopIds[$shop->id])])
    </header>

    {{-- The address opens Google Maps: the shop's own Google Maps link if it has one, else the pin. --}}
    <a class="shop-address" href="{{ $shop->mapsUrl() }}" target="_blank" rel="noopener nofollow ugc" title="Open in Google Maps">
        <svg class="pin" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
        <span>{{ $shop->address }}</span>
        <svg class="ext" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6"/><path d="M20 4 10 14"/><path d="M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/></svg>
    </a>

    @if ($shop->opening_hours)
        <p class="shop-hours" title="Opening hours">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            <span><span class="sr-only">Opening hours: </span>{{ $shop->opening_hours }}</span>
        </p>
    @endif

    @if ($shop->description)
        {{-- Web addresses in the description are clickable (they sit above the card's own link). --}}
        <p class="desc">{{ App\Support\Linkify::html($shop->description) }}</p>
        <button type="button" class="more" hidden>Show more</button>
    @endif

    @if ($other = $shop->otherLink())
        <a class="shop-source" href="{{ $other }}" target="_blank" rel="noopener nofollow ugc">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>
            {{ $shop->linkLabel() }}
        </a>
    @endif

    <div class="meta">
        <span>Added by {{ $shop->user->name }} · {{ $shop->created_at->diffForHumans() }}</span>
        {{-- A cue that the card opens the shop's page (the card itself is the link). --}}
        <span class="details-cue" aria-hidden="true">
            View details
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
        </span>
    </div>

    <div class="actions">
        {{-- Opens the "Waze or Google Maps?" pop-up; without JavaScript it's a Google Maps link. --}}
        <a class="btn btn-light btn-sm" href="{{ $shop->directionsUrl() }}" target="_blank" rel="noopener"
           data-directions data-name="{{ $shop->name }}" data-waze="{{ $shop->wazeUrl() }}" data-gmaps="{{ $shop->directionsUrl() }}">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 11 19-9-9 19-2-8-8-2Z"/></svg>
            Directions
        </a>
        <a class="btn btn-light btn-sm" href="{{ route('map', ['shop' => $shop->id]) }}">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 4-6 2v14l6-2 6 2 6-2V4l-6 2-6-2Z"/><path d="M9 4v14"/><path d="M15 6v14"/></svg>
            Map
        </a>
        @if (isset($folder) && ($removable ?? false))
            {{-- In your own wishlist folder: Remove takes it out of the folder. (Edit and Delete stay on the shop's page, so the two can't be mixed up.) --}}
            <form method="POST" action="{{ route('wishlists.shops.destroy', [$folder, $shop]) }}" class="remove-from-folder">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-light btn-sm" data-busy="Removing…" title="Remove from {{ $folder->name }}">Remove</button>
            </form>
        @endif
        @if (! isset($folder) && auth()->user()->can('update', $shop))
            <span class="owner-actions">
                <a class="icon-btn" href="{{ route('shops.edit', $shop) }}" title="Edit" aria-label="Edit {{ $shop->name }}">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                </a>
                <form method="POST" action="{{ route('shops.destroy', $shop) }}" onsubmit="return confirm('Delete this shop for everyone?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="icon-btn danger" title="Delete" aria-label="Delete {{ $shop->name }}" data-busy="…">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/></svg>
                    </button>
                </form>
            </span>
        @endif
    </div>
</article>

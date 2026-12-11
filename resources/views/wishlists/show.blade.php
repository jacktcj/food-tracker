@extends('layouts.app')

@section('title', $wishlist->name)

@php
    // The Rename box opens from its button (?rename=1 without JavaScript) or when a name was refused.
    $renaming = $mine && (request()->boolean('rename') || $errors->has('name'));
@endphp

@section('content')
    <a class="back-link" href="{{ route('wishlists.index') }}">← Wishlist</a>

    <div class="page-head">
        <div>
            <h1>{{ $wishlist->name }}</h1>
            <p><span data-folder-count>{{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }}</span> · created by {{ $wishlist->user->name }}</p>
        </div>
        @if ($mine)
            <div class="page-actions folder-actions">
                <a class="btn" href="{{ route('wishlists.add', $wishlist) }}">Add shops</a>
                <a class="btn btn-light" href="{{ route('wishlists.show', ['wishlist' => $wishlist, 'rename' => 1]) }}"
                   data-rename-toggle aria-controls="rename-folder" aria-expanded="{{ $renaming ? 'true' : 'false' }}">Rename</a>
                <form method="POST" action="{{ route('wishlists.destroy', $wishlist) }}"
                      onsubmit="return confirm('Delete this folder? The shops stay on the map.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger" data-busy="Deleting…">Delete folder</button>
                </form>
            </div>
        @endif
    </div>

    @if ($mine)
        <form id="rename-folder" method="POST" action="{{ route('wishlists.update', $wishlist) }}" class="panel rename-folder" data-rename-form{{ $renaming ? '' : ' hidden' }}>
            @csrf
            @method('PUT')
            <label for="folder-name">Folder name</label>
            <div class="new-folder-row">
                <input id="folder-name" name="name" type="text" maxlength="50" required value="{{ old('name', $wishlist->name) }}" autocomplete="off">
                <button type="submit" class="btn" data-busy="Saving…">Save</button>
            </div>
            @error('name') <p class="field-error">{{ $message }}</p> @enderror
        </form>
    @endif

    @if ($shops->isEmpty())
        <div class="empty">
            <h2>Nothing saved here yet</h2>
            @if ($mine)
                <p>Pick shops for “{{ $wishlist->name }}”, or tap the bookmark on any shop to save it here.</p>
                <a class="btn" href="{{ route('wishlists.add', $wishlist) }}">Add shops</a>
            @else
                <p>{{ $wishlist->user->name }} hasn't put any shops in this folder yet.</p>
            @endif
        </div>
    @else
        {{-- A map of the folder's shops, zoomed to fit them (public/js/malaysia-map.js). --}}
        @include('partials.leaflet')
        <div class="map folder-map" data-bounds="{{ json_encode(App\Models\Shop::BOUNDS) }}"
             data-outline="{{ App\Support\Asset::url('data/malaysia.geojson') }}"
             role="region" aria-label="Map of the shops in {{ $wishlist->name }}"></div>

        {{-- data-folder: when the Save pop-up takes a shop out of this folder, its card goes (public/js/save.js). --}}
        <div class="shop-grid" @if ($mine) data-folder="{{ $wishlist->id }}" @endif>
            @foreach ($shops as $shop)
                @include('shops.card', ['folder' => $wishlist, 'removable' => $mine])
            @endforeach
        </div>
    @endif
@endsection

@if ($shops->isNotEmpty())
    @push('scripts')
        <script>
            window.MalaysiaMap && MalaysiaMap.folder(document.querySelector('.folder-map'), {{ Js::from($pins) }});
        </script>
    @endpush
@endif

@if ($mine)
    @push('scripts')
        <script>
            (function () {
                var toggle = document.querySelector('[data-rename-toggle]');
                var form = document.querySelector('[data-rename-form]');
                toggle.addEventListener('click', function (e) {
                    e.preventDefault();
                    form.hidden = !form.hidden;
                    toggle.setAttribute('aria-expanded', String(!form.hidden));
                    if (!form.hidden) document.getElementById('folder-name').select(); // focus, with the old name selected
                });
            })();
        </script>
    @endpush
@endif

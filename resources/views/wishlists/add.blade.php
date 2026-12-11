{{-- Pick a folder's shops: every shop, ticked if it's in the folder. --}}
@extends('layouts.app')

@section('title', 'Add shops to '.$wishlist->name)
@section('body_class', 'form-page')

@section('content')
    <a class="back-link" href="{{ route('wishlists.show', $wishlist) }}">← {{ $wishlist->name }}</a>

    <form method="POST" action="{{ route('wishlists.shops.update', $wishlist) }}" class="panel pick-shops">
        @csrf
        @method('PUT')
        {{-- The shops ticked when the page opened: only what you change here is applied. --}}
        <input type="hidden" name="had" value="{{ $inFolder->keys()->join(',') }}">
        <h1 class="panel-title">Add shops to “{{ $wishlist->name }}”</h1>

        @if ($shops->isEmpty())
            <p class="hint pick-hint">There are no shops yet. <a href="{{ route('shops.create') }}">Add the first one</a>, then come back.</p>
        @else
            <p class="hint pick-hint">Tick the shops for this folder. Untick one to take it out.</p>
            <div class="pick-search" data-pick-search-row hidden>
                <label for="pick-search" class="sr-only">Search shops</label>
                <input id="pick-search" type="search" placeholder="Search shops, food or areas" autocomplete="off" enterkeyhint="search" data-pick-search>
            </div>
            <div class="pick-list">
                @foreach ($shops as $shop)
                    <label class="folder-check pick-row"
                           data-search="{{ mb_strtolower(implode(' ', [$shop->name, $shop->area, $shop->state, $shop->address, $shop->description])) }}">
                        <input type="checkbox" name="shops[]" value="{{ $shop->id }}" @checked($inFolder->has($shop->id))>
                        <span>
                            {{ $shop->name }}
                            <small>{{ collect([$shop->area, $shop->state])->filter()->join(', ') ?: $shop->address }}</small>
                        </span>
                    </label>
                @endforeach
            </div>
            <p class="hint" data-pick-none hidden>No shops match your search.</p>
        @endif
        @error('shops') <p class="field-error">{{ $message }}</p> @enderror

        <div class="form-actions">
            <button type="submit" class="btn" data-busy="Saving…" @disabled($shops->isEmpty())>
                Save <span data-pick-count>({{ $inFolder->count() }} ticked)</span>
            </button>
            <a class="btn btn-light" href="{{ route('wishlists.show', $wishlist) }}">Cancel</a>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.querySelector('.pick-shops');
            var search = form.querySelector('[data-pick-search]');
            if (!search) return;
            var rows = form.querySelectorAll('.pick-row');
            var none = form.querySelector('[data-pick-none]');
            var count = form.querySelector('[data-pick-count]');

            // Search: hide the shops that don't match (hidden ones keep their ticks).
            form.querySelector('[data-pick-search-row]').hidden = false;
            search.addEventListener('input', function () {
                var words = search.value.toLowerCase().split(/\s+/).filter(Boolean);
                var shown = 0;
                rows.forEach(function (row) {
                    var match = words.every(function (word) { return row.dataset.search.indexOf(word) !== -1; });
                    row.hidden = !match;
                    if (match) shown++;
                });
                none.hidden = shown > 0;
            });
            // Enter in the search box searches; it doesn't save the form.
            search.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') e.preventDefault();
            });

            form.addEventListener('change', function () {
                count.textContent = '(' + form.querySelectorAll('.pick-row input:checked').length + ' ticked)';
            });
        })();
    </script>
@endpush

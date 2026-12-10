@extends('layouts.app')

@section('title', $wishlist->name)

@section('content')
    <a class="back-link" href="{{ route('wishlists.index') }}">← Wishlist</a>

    <div class="page-head">
        <div>
            <h1>{{ $wishlist->name }}</h1>
            <p>{{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }} · created by {{ $wishlist->user->name }}</p>
        </div>
        @if ($mine)
        <div class="page-actions folder-actions">
            <a class="btn" href="{{ route('wishlists.add', $wishlist) }}">Add shops</a>
            <button type="button" class="btn btn-light" data-rename-toggle>Rename</button>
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
    <form method="POST" action="{{ route('wishlists.update', $wishlist) }}" class="panel rename-folder" data-rename-form
          @unless ($errors->has('name')) hidden @endunless>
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
        <div class="shop-grid">
            @foreach ($shops as $shop)
                @include('shops.card', ['folder' => $wishlist, 'removable' => $mine])
            @endforeach
        </div>
    @endif
@endsection

@if ($mine)
@push('scripts')
    <script>
        document.querySelector('[data-rename-toggle]').addEventListener('click', function () {
            var form = document.querySelector('[data-rename-form]');
            form.hidden = !form.hidden;
            if (!form.hidden) document.getElementById('folder-name').select(); // focus, with the old name selected
        });
    </script>
@endpush
@endif

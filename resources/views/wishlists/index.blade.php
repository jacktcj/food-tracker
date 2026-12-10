@extends('layouts.app')

@section('title', 'Wishlist')

@section('content')
    <div class="page-head">
        <div>
            <h1>Wishlist</h1>
            <p>Your folders of shops to try. Only you can see them.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('wishlists.store') }}" class="panel new-folder">
        @csrf
        <label for="new-folder-name">New folder</label>
        <div class="new-folder-row">
            <input id="new-folder-name" name="name" type="text" maxlength="50" required
                   value="{{ old('name') }}" placeholder="e.g. Weekend makan, Penang trip" autocomplete="off">
            <button type="submit" class="btn" data-busy="Creating…">Create</button>
        </div>
        @error('name') <p class="field-error">{{ $message }}</p> @enderror
    </form>

    @if ($folders->isEmpty())
        <div class="empty">
            <h2>No folders yet</h2>
            <p>Create a folder above, then tap the bookmark on any shop to save it there.</p>
        </div>
    @else
        <div class="folder-grid">
            @foreach ($folders as $folder)
                <a class="folder-tile" href="{{ route('wishlists.show', $folder) }}">
                    <span class="folder-icon" aria-hidden="true">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/></svg>
                    </span>
                    <span class="folder-text">
                        <strong>{{ $folder->name }}</strong>
                        <small>{{ $folder->shops_count }} {{ Str::plural('shop', $folder->shops_count) }}@if ($folder->shops_count) · {{ $folder->shops->pluck('name')->join(', ') }}@if ($folder->shops_count > 3)…@endif @endif</small>
                    </span>
                    <svg class="folder-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                </a>
            @endforeach
        </div>
    @endif
@endsection

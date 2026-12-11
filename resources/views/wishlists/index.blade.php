@extends('layouts.app')

@section('title', 'Wishlist')

@php
    // The New folder box is folded away behind the icon, except when asked for
    // (?new=1, the icon's link without JavaScript) or when a name was refused.
    $showNew = request()->boolean('new') || $errors->has('name');
@endphp

@section('content')
    <div class="page-head wishlist-head">
        <div>
            <h1>Wishlist</h1>
            <p>Everyone's folders of shops to try. Only the person who created a folder can change it.</p>
        </div>
        <a href="{{ route('wishlists.index', ['new' => 1]) }}" @class(['btn btn-light new-folder-btn', 'active' => $showNew])
           data-new-folder-toggle aria-controls="new-folder" aria-expanded="{{ $showNew ? 'true' : 'false' }}"
           title="New folder" aria-label="New folder">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M12 10v6"/><path d="M9 13h6"/></svg>
        </a>
    </div>

    <form id="new-folder" method="POST" action="{{ route('wishlists.store') }}" class="panel new-folder" data-new-folder-form{{ $showNew ? '' : ' hidden' }}>
        @csrf
        <label for="new-folder-name">New folder</label>
        <div class="new-folder-row">
            <input id="new-folder-name" name="name" type="text" maxlength="50" required
                   value="{{ old('name') }}" placeholder="e.g. Weekend makan, Penang trip" autocomplete="off" @if ($showNew) autofocus @endif>
            <button type="submit" class="btn" data-busy="Creating…">Create</button>
        </div>
        @error('name') <p class="field-error">{{ $message }}</p> @enderror
    </form>

    @if ($folders->isEmpty())
        <div class="empty">
            <h2>No folders yet</h2>
            <p>Create the first one, then tick the shops for it.</p>
            <a class="btn" href="{{ route('wishlists.index', ['new' => 1]) }}" data-new-folder-toggle aria-controls="new-folder">New folder</a>
        </div>
    @else
        <div class="folder-grid">
            @foreach ($folders as $folder)
                @include('wishlists.tile', ['folder' => $folder, 'previews' => $previews])
            @endforeach
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        // The folder icon (and "New folder" when there are none) opens and closes the New folder box.
        (function () {
            var form = document.querySelector('[data-new-folder-form]');
            var icon = document.querySelector('.new-folder-btn');
            document.querySelectorAll('[data-new-folder-toggle]').forEach(function (toggle) {
                toggle.addEventListener('click', function (e) {
                    e.preventDefault();
                    form.hidden = toggle === icon ? !form.hidden : false;
                    icon.classList.toggle('active', !form.hidden);
                    icon.setAttribute('aria-expanded', String(!form.hidden));
                    if (!form.hidden) form.querySelector('input[name=name]').focus();
                });
            });
        })();
    </script>
@endpush

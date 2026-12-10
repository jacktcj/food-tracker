{{-- Save a shop to folders without JavaScript (with it, the Save pop-up does this). --}}
@extends('layouts.app')

@section('title', 'Save '.$shop->name)

@section('content')
    <a class="back-link" href="{{ route('shops.show', $shop) }}">← {{ $shop->name }}</a>

    <form method="POST" action="{{ route('shops.save.update', $shop) }}" class="panel save-page">
        @csrf
        @method('PUT')
        <input type="hidden" name="return" value="{{ request('return') }}">
        <h1 class="panel-title">Save “{{ $shop->name }}”</h1>

        @if ($folders)
            <p class="hint save-hint">Tick the folders it should be in.</p>
            <div class="folder-checks">
                @foreach ($folders as $folder)
                    <input type="hidden" name="folders[]" value="{{ $folder['id'] }}">
                    <label class="folder-check">
                        <input type="checkbox" name="wishlists[]" value="{{ $folder['id'] }}" @checked($folder['has'])>
                        <span>{{ $folder['name'] }}</span>
                        <small>{{ $folder['count'] }}</small>
                    </label>
                @endforeach
            </div>
        @endif
        @error('wishlists') <p class="field-error">{{ $message }}</p> @enderror

        <label for="new_folder">New folder <span class="optional">(optional)</span></label>
        <input id="new_folder" name="new_folder" type="text" maxlength="50" value="{{ old('new_folder') }}" placeholder="e.g. Weekend makan" autocomplete="off">
        @error('new_folder') <p class="field-error">{{ $message }}</p> @enderror

        <div class="form-actions">
            <button type="submit" class="btn" data-busy="Saving…">Save</button>
            <a class="btn btn-light" href="{{ route('shops.show', $shop) }}">Cancel</a>
        </div>
    </form>
@endsection

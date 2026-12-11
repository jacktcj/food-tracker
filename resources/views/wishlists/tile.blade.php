{{-- A folder on the Wishlist page: its name, who created it, and its first few shops. --}}
<a class="folder-tile" href="{{ route('wishlists.show', $folder) }}">
    <span class="folder-icon" aria-hidden="true">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/></svg>
    </span>
    <span class="folder-text">
        <strong>{{ $folder->name }}</strong>
        <small>Created by {{ $folder->user->name }} · {{ $folder->shops_count }} {{ Str::plural('shop', $folder->shops_count) }}</small>
        @if ($names = $previews[$folder->id] ?? [])
            <small class="folder-preview">{{ implode(', ', $names) }}{{ $folder->shops_count > count($names) ? '…' : '' }}</small>
        @endif
    </span>
    <svg class="folder-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
</a>

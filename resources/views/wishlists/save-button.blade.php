{{-- Save to wishlist: opens the Save pop-up (public/js/save.js); without JavaScript, the Save page. --}}
<a href="{{ route('shops.save', ['shop' => $shop, 'return' => request()->fullUrl()]) }}"
   @class(['save-btn', 'saved' => $saved, 'save-btn-label' => $label ?? false])
   data-save data-shop="{{ $shop->id }}" data-name="{{ $shop->name }}" data-url="{{ route('shops.save', $shop) }}"
   aria-label="{{ $saved ? $shop->name.' is saved. Change folders' : 'Save '.$shop->name.' to your wishlist' }}" title="Save to wishlist">
    <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4.5L5 21V4a1 1 0 0 1 1-1Z"/></svg>
    @if ($label ?? false)<span class="save-text">{{ $saved ? 'Saved' : 'Save' }}</span>@endif
</a>

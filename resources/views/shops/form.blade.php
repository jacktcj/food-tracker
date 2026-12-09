{{-- Shared by shops.create and shops.edit. Expects $shop, $action, $submit and optionally $method. --}}
@include('partials.leaflet')

<form method="POST" action="{{ $action }}" class="panel">
    @csrf
    @isset($method)
        @method($method)
    @endisset

    <div class="form-grid">
        <div>
            <div @class(['has-error' => $errors->has('name')])>
                <label for="name">Shop name</label>
                <input id="name" name="name" type="text" maxlength="100" required autofocus
                       value="{{ old('name', $shop->name) }}" placeholder="e.g. Restoran Nasi Kandar Pelita">
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div @class(['has-error' => $errors->has('description')])>
                <label for="description">Description <span class="optional">(optional)</span></label>
                <textarea id="description" name="description" maxlength="1000"
                          placeholder="What's good here? Best dish, price range, opening hours…">{{ old('description', $shop->description) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div @class(['has-error' => $errors->has('address')])>
                <label for="address">Location</label>
                <input id="address" name="address" type="text" maxlength="255" required
                       value="{{ old('address', $shop->address) }}" placeholder="e.g. Jalan Alor, Bukit Bintang, Kuala Lumpur">
                @error('address')
                    <p class="field-error">{{ $message }}</p>
                @else
                    <p class="hint">Filled in from the pin if you leave it empty. You can edit it.</p>
                @enderror
            </div>
        </div>

        <div data-picker>
            <label for="place-search">Pin the location</label>
            <div class="map-tools">
                <input id="place-search" type="search" placeholder="Search a place in Malaysia" autocomplete="off">
                <button type="button" class="btn btn-light" data-search>Search</button>
                <button type="button" class="btn btn-light" data-locate>Use my location</button>
            </div>
            <ul class="search-results" data-results></ul>

            <div class="map" data-bounds="{{ json_encode(App\Models\Shop::BOUNDS) }}"></div>
            <p class="coords" data-coords>Click the map to drop a pin.</p>
            @if ($pinError = $errors->first('latitude') ?: $errors->first('longitude'))
                <p class="pin-error">{{ $pinError }}</p>
            @endif

            <input type="hidden" name="latitude" value="{{ old('latitude', $shop->latitude) }}">
            <input type="hidden" name="longitude" value="{{ old('longitude', $shop->longitude) }}">
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn">{{ $submit }}</button>
        <a class="btn btn-light" href="{{ route('dashboard') }}">Cancel</a>
    </div>
</form>

@push('scripts')
    <script>
        MalaysiaMap.picker(document.querySelector('[data-picker]'), {
            address: document.getElementById('address'),
        });
    </script>
@endpush

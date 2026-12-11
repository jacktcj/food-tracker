{{-- Shared by shops.create and shops.edit. Expects $shop, $action, $submit and optionally $method. --}}
@include('partials.leaflet')

<form method="POST" action="{{ $action }}" class="panel">
    @csrf
    @isset($method)
        @method($method)
    @endisset
    @isset($formToken)
        {{-- One-time token: the same form can't create the shop twice. --}}
        <input type="hidden" name="form_token" value="{{ old('form_token', $formToken) }}">
    @endisset

    @if (! empty($googleLink))
        {{-- Paste a Google Maps link or the shop's details: fills in the form (public/js/link-import.js). --}}
        <div class="link-import" data-link-import data-endpoint="{{ route('shops.link') }}">
            <label for="link-text">Paste a Google Maps link or the shop’s details</label>
            <div class="link-row">
                <textarea id="link-text" rows="3" autocomplete="off" enterkeyhint="go"
                          placeholder="https://maps.app.goo.gl/…  or text from a post, e.g. 《Shop name》 📍 Location: Lot 5, Jalan …"></textarea>
                <button type="button" class="btn btn-light" data-link-go>Fill in</button>
            </div>
            <p class="hint" data-link-status>A Google Maps share link, or text copied from a post or message (RedNote, Facebook, WhatsApp…). Name, address, hours and price are picked up; lines like 📍 Location: or Address: give the exact spot.</p>
        </div>
    @endif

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
                          placeholder="What's good here? Best dish, price range…">{{ old('description', $shop->description) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div @class(['has-error' => $errors->has('opening_hours')])>
                <label for="opening_hours">Opening hours <span class="optional">(optional)</span></label>
                <textarea id="opening_hours" name="opening_hours" maxlength="500" rows="3"
                          placeholder="e.g. Daily 8am – 10pm, closed Tuesday">{{ old('opening_hours', $shop->opening_hours) }}</textarea>
                @error('opening_hours')
                    <p class="field-error">{{ $message }}</p>
                @else
                    <p class="hint">Fills in when the text you paste above has the hours.</p>
                @enderror
            </div>

            <div @class(['has-error' => $errors->has('address')])>
                <label for="address">Location</label>
                <input id="address" name="address" type="text" maxlength="255" required enterkeyhint="search"
                       value="{{ old('address', $shop->address) }}" placeholder="e.g. Jalan Alor, Bukit Bintang, Kuala Lumpur">
                @error('address')
                    <p class="field-error">{{ $message }}</p>
                @else
                    <p class="hint">
                        <span class="mouse-only">Press Enter or click outside the box and the map jumps there.</span>
                        <span class="touch-only">Tap Search on the keyboard and the map jumps there.</span>
                        Left empty, it fills in from the pin.
                    </p>
                @enderror
            </div>

            {{-- State and area group the dashboard list. Both fill in from the pin. --}}
            <div class="field-row">
                <div @class(['has-error' => $errors->has('state')])>
                    <label for="state">State</label>
                    <select id="state" name="state" required
                            data-codes="{{ json_encode(App\Models\Shop::STATES) }}"
                            data-aliases="{{ json_encode(App\Models\Shop::STATE_ALIASES) }}"
                            data-area-fields="{{ json_encode(App\Models\Shop::AREA_FIELDS) }}"
                            data-council="{{ App\Models\Shop::COUNCIL_PATTERN }}">
                        <option value="">Choose…</option>
                        @foreach (App\Models\Shop::stateNames() as $stateName)
                            <option @selected(old('state', $shop->state) === $stateName)>{{ $stateName }}</option>
                        @endforeach
                    </select>
                    @error('state') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div @class(['has-error' => $errors->has('area')])>
                    <label for="area">Area</label>
                    <input id="area" name="area" type="text" maxlength="100" required
                           value="{{ old('area', $shop->area) }}" placeholder="e.g. Bukit Bintang">
                    @error('area') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>
            <p class="hint">State and area fill in from the pin, and group shops on the dashboard.</p>

            <div @class(['has-error' => $errors->has('link')])>
                <label for="link">Link <span class="optional">(optional)</span></label>
                <input id="link" name="link" type="url" inputmode="url" maxlength="2048"
                       value="{{ old('link', $shop->link) }}" placeholder="https://maps.app.goo.gl/…">
                @error('link')
                    <p class="field-error">{{ $message }}</p>
                @else
                    <p class="hint">Fills in when you paste a link above. Shown with the shop on the dashboard and map.</p>
                @enderror
            </div>
        </div>

        <div data-picker>
            <div class="picker-head">
                <span class="label">Pin the location</span>
                <button type="button" class="btn btn-light btn-sm" data-locate>Use my location</button>
            </div>

            <div class="map" data-bounds="{{ json_encode(App\Models\Shop::BOUNDS) }}"
                 data-outline="{{ App\Support\Asset::url('data/malaysia.geojson') }}"></div>
            <p class="coords" data-coords>Type the location, or <span class="mouse-only">click</span><span class="touch-only">tap</span> the map to drop a pin.</p>
            <ul class="search-results" data-results></ul>
            @if ($pinError = $errors->first('latitude') ?: $errors->first('longitude'))
                <p class="pin-error">{{ $pinError }}</p>
            @endif

            <input type="hidden" name="latitude" value="{{ old('latitude', $shop->latitude) }}">
            <input type="hidden" name="longitude" value="{{ old('longitude', $shop->longitude) }}">
        </div>
    </div>

    <div class="form-actions">
        <button type="submit" class="btn" data-busy="Saving…">{{ $submit }}</button>
        <a class="btn btn-light" href="{{ route('dashboard') }}">Cancel</a>
    </div>
</form>

@push('scripts')
    @if (! empty($googleLink))
        <script src="{{ App\Support\Asset::url('js/link-import.js') }}"></script>
    @endif
    <script>
        if (window.MalaysiaMap) {
            var picker = MalaysiaMap.picker(document.querySelector('[data-picker]'), {
                address: document.getElementById('address'),
                state: document.getElementById('state'),
                area: document.getElementById('area'),
            });
            var linkBox = document.querySelector('[data-link-import]');
            if (linkBox && picker && window.LinkImport) {
                LinkImport.connect(linkBox, picker, {
                    name: document.getElementById('name'),
                    description: document.getElementById('description'),
                    hours: document.getElementById('opening_hours'),
                    link: document.getElementById('link'),
                });
            }
        }
    </script>
@endpush

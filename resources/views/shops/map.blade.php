@extends('layouts.app')

@section('title', 'Map')

@section('content')
    @include('partials.leaflet')

    <div class="page-head">
        <div>
            <h1>Malaysia food map</h1>
            <p>
                {{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }} pinned.
                Click anywhere on the map to add a shop there.
            </p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn btn-light" data-locate>Near me</button>
            <a class="btn" href="{{ route('shops.create') }}">+ Add shop</a>
        </div>
    </div>

    <div id="food-map" class="map map-page" data-bounds="{{ json_encode(App\Models\Shop::BOUNDS) }}"></div>
@endsection

@push('scripts')
    <script>
        MalaysiaMap.overview(document.getElementById('food-map'), {{ Js::from($shops) }}, {
            focus: {{ Js::from($focus) }},
            createUrl: {{ Js::from(route('shops.create')) }},
            locateButton: document.querySelector('[data-locate]'),
        });
    </script>
@endpush

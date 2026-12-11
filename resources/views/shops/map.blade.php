@extends('layouts.app')

@section('title', 'Map')

@section('main_class', 'container-fill')

@section('content')
    @include('partials.leaflet')

    <div class="map-screen">
        <div class="page-head">
            <div>
                <h1>Malaysia food map</h1>
                <p class="hide-on-phone">
                    {{ $shops->count() }} {{ Str::plural('shop', $shops->count()) }} pinned{{ $state ? ", zoomed to {$state}" : '' }}.
                    <span class="mouse-only">Click</span><span class="touch-only">Tap</span> a state to see its shops.
                </p>
            </div>
            <div class="page-actions">
                <button type="button" class="btn btn-light" data-locate>Near me</button>
                <a class="btn hide-on-phone" href="{{ route('shops.create') }}">+ Add shop</a>
            </div>
        </div>

        <div id="food-map" class="map map-page" data-bounds="{{ json_encode(App\Models\Shop::BOUNDS) }}"
             data-outline="{{ App\Support\Asset::url('data/malaysia.geojson') }}"
             data-states="{{ App\Support\Asset::url('data/malaysia-states.geojson') }}"></div>
    </div>
@endsection

@push('scripts')
    <script>
        window.MalaysiaMap && MalaysiaMap.overview(document.getElementById('food-map'), {{ Js::from($shops) }}, {
            focus: {{ Js::from($focus) }},
            state: {{ Js::from($state) }},
            createUrl: {{ Js::from(route('shops.create')) }},
            locateButton: document.querySelector('[data-locate]'),
        });
    </script>
@endpush

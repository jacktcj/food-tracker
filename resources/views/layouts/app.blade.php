<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('partials.head-meta')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/forms.js') }}" defer></script>
    <script src="{{ asset('js/cards.js') }}" defer></script>
    @stack('head')
</head>
<body class="has-tabbar @yield('body_class')">
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="{{ route('dashboard') }}">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
                <span>Food Nearby</span>
            </a>
            <nav class="nav">
                <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard', 'shops.show', 'shops.create', 'shops.edit')])>Dashboard</a>
                <a href="{{ route('map') }}" @class(['active' => request()->routeIs('map')])>Map</a>
                <a href="{{ route('wishlists.index') }}" @class(['active' => request()->routeIs('wishlists.*', 'shops.save')])>Wishlist</a>
            </nav>
            <div class="account">
                <span class="who">Signed in as <a href="{{ route('account') }}"><strong>{{ auth()->user()->name }}</strong></a></span>
                <a href="{{ route('account') }}" @class(['btn btn-light btn-sm account-btn', 'active' => request()->routeIs('account')]) title="Account" aria-label="Account and password">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-light btn-sm" data-busy="Logging out…">Log out</button>
                </form>
            </div>
        </div>
    </header>

    {{-- Phones: tabs at the bottom, where the thumb reaches (replaces the top links). --}}
    <nav class="tabbar" aria-label="Main">
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard', 'shops.show', 'shops.edit')])>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1Z"/></svg>
            <span>Shops</span>
        </a>
        <a href="{{ route('map') }}" @class(['active' => request()->routeIs('map')])>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 4-6 2v14l6-2 6 2 6-2V4l-6 2-6-2Z"/><path d="M9 4v14"/><path d="M15 6v14"/></svg>
            <span>Map</span>
        </a>
        <a href="{{ route('shops.create') }}" @class(['tab-add', 'active' => request()->routeIs('shops.create')])>
            <span class="plus"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg></span>
            <span>Add</span>
        </a>
        <a href="{{ route('wishlists.index') }}" @class(['active' => request()->routeIs('wishlists.*', 'shops.save')])>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4.5L5 21V4a1 1 0 0 1 1-1Z"/></svg>
            <span>Saved</span>
        </a>
        <a href="{{ route('account') }}" @class(['active' => request()->routeIs('account')])>
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
            <span>Account</span>
        </a>
    </nav>

    <main class="container @yield('main_class')">
        @if (session('status'))
            <div class="flash" role="status">{{ session('status') }}</div>
        @endif
        @if ($problem = session('error') ?: $errors->first('form') ?: $errors->first('form_token'))
            <div class="flash flash-error" role="alert">{{ $problem }}</div>
        @endif

        @yield('content')
    </main>

    {{-- "Directions" pop-up: pick Waze or Google Maps (public/js/directions.js). --}}
    <dialog class="sheet" id="directions-sheet" aria-labelledby="directions-title">
        <div class="sheet-inner">
            <p class="sheet-label">Directions to</p>
            <h2 id="directions-title" data-sheet-name></h2>
            <a class="sheet-option" data-sheet-waze href="#" target="_blank" rel="noopener">
                <span class="app-badge waze" aria-hidden="true">W</span>
                <span><strong>Waze</strong><small>Opens the Waze app</small></span>
            </a>
            <a class="sheet-option" data-sheet-gmaps href="#" target="_blank" rel="noopener">
                <span class="app-badge gmaps" aria-hidden="true">G</span>
                <span><strong>Google Maps</strong><small>Opens Google Maps</small></span>
            </a>
            <button type="button" class="btn btn-light btn-block" data-sheet-close>Cancel</button>
        </div>
    </dialog>
    <script src="{{ asset('js/directions.js') }}" defer></script>

    {{-- "Save to wishlist" pop-up: tick folders, or make a new one (public/js/save.js). --}}
    <dialog class="sheet save-sheet" id="save-sheet" aria-labelledby="save-title">
        <div class="sheet-inner">
            <p class="sheet-label">Save to wishlist</p>
            {{-- Focus starts on the title, not the New folder box, so phones don't pop up the keyboard. --}}
            <h2 id="save-title" data-save-name tabindex="-1" autofocus></h2>
            <div class="save-folders" data-save-folders aria-live="polite"></div>
            <form class="save-new" data-save-new>
                <label for="save-new-name" class="sr-only">New folder name</label>
                <input id="save-new-name" type="text" maxlength="50" placeholder="New folder, e.g. Weekend makan" autocomplete="off">
                <button type="submit" class="btn btn-light">Create</button>
            </form>
            <p class="save-message" data-save-message role="status"></p>
            <button type="button" class="btn btn-block" data-save-close>Done</button>
        </div>
    </dialog>
    <script src="{{ asset('js/save.js') }}" defer></script>

    @stack('scripts')
</body>
</html>

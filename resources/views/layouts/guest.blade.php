<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    @include('partials.head-meta')
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/forms.js') }}" defer></script>
</head>
<body class="guest">
    <main class="card">
        @yield('content')
    </main>
</body>
</html>

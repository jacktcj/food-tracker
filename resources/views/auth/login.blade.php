@extends('layouts.guest')

@section('title', 'Log in')

@section('content')
    <h1>Log in</h1>

    @include('partials.errors')

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <label for="name">Name</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false">

        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">

        <button type="submit" class="btn btn-block" data-busy="Logging in…">Log in</button>
    </form>

    <p class="muted">No account yet? <a href="{{ route('register') }}">Register</a></p>
@endsection

@extends('layouts.guest')

@section('title', 'Register')

@section('content')
    <h1>Create an account</h1>

    @include('partials.errors')

    <form method="POST" action="{{ route('register') }}">
        @csrf

        <label for="name">Name</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus maxlength="50" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false">

        <label for="password">Password</label>
        <input id="password" name="password" type="password" required minlength="6" autocomplete="new-password">

        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required minlength="6" autocomplete="new-password">

        <button type="submit" class="btn btn-block" data-busy="Creating account…">Register</button>
    </form>

    <p class="muted">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
@endsection

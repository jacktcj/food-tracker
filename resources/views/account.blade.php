@extends('layouts.app')

@section('title', 'Account')

@section('content')
    <div class="page-head">
        <div>
            <h1>Your account</h1>
            <p>Signed in as <strong>{{ $user->name }}</strong> · member since {{ $user->created_at->format('j M Y') }} · {{ $shopCount }} {{ Str::plural('shop', $shopCount) }} added</p>
        </div>
    </div>

    <div class="account-grid">
        <form method="POST" action="{{ route('account.password') }}" class="panel">
            @csrf
            @method('PUT')
            <h2 class="panel-title">Change password</h2>

            <div @class(['has-error' => $errors->has('current_password')])>
                <label for="current_password">Current password</label>
                <input id="current_password" name="current_password" type="password" required autocomplete="current-password">
                @error('current_password') <p class="field-error">{{ $message }}</p> @enderror
            </div>

            <div @class(['has-error' => $errors->has('password')])>
                <label for="password">New password</label>
                <input id="password" name="password" type="password" required minlength="6" autocomplete="new-password">
                @error('password')
                    <p class="field-error">{{ $message }}</p>
                @else
                    <p class="hint">At least 6 characters.</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation">New password again</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="6" autocomplete="new-password">
            </div>

            <button type="submit" class="btn" data-busy="Saving…">Change password</button>
            <p class="hint account-note">Other devices signed in to your account will be signed out.</p>
        </form>
    </div>
@endsection

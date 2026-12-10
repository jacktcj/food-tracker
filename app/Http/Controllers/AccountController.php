<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View
    {
        return view('account', [
            'user' => $request->user(),
            'shopCount' => $request->user()->shops()->count(),
        ]);
    }

    /**
     * Change the password. Other devices signed in to this account are signed out
     * on their next page (the "auth.session" middleware notices the change); this
     * one stays signed in.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'min:6', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different' => 'The new password must be different from your current one.',
            'password.confirmed' => 'The two new passwords don’t match.',
        ], [
            'password' => 'new password',
        ]);

        // The model's "hashed" cast hashes it before it is saved.
        $request->user()->update(['password' => $request->input('password')]);
        $request->session()->regenerate();

        return redirect()->route('account')
            ->with('status', 'Password changed. Any other devices signed in to your account have been signed out.');
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private function change(User $user, array $form)
    {
        return $this->actingAs($user)->from('/account')->put('/account/password', $form);
    }

    public function test_guests_cannot_open_the_account_page(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->put('/account/password', [])->assertRedirect('/login');
    }

    public function test_the_account_page_and_its_link(): void
    {
        $user = User::factory()->create(['name' => 'jack']);

        $this->actingAs($user)->get('/dashboard')->assertSee('href="'.route('account').'"', false);
        $this->actingAs($user)->get('/account')
            ->assertOk()
            ->assertSee('Signed in as <strong>jack</strong>', false)
            ->assertSee('Change password')
            ->assertSee('autocomplete="current-password"', false);
    }

    public function test_changing_the_password(): void
    {
        $user = User::factory()->create(['name' => 'jack', 'password' => 'old-secret']);

        $this->change($user, ['current_password' => 'old-secret', 'password' => 'new-secret', 'password_confirmation' => 'new-secret'])
            ->assertRedirect('/account')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Password changed. Any other devices signed in to your account have been signed out.');

        $this->assertTrue(Hash::check('new-secret', $user->fresh()->password));

        // Only the new password logs in now.
        $this->post('/logout');
        $this->post('/login', ['name' => 'jack', 'password' => 'old-secret'])->assertSessionHasErrors('name');
        $this->post('/login', ['name' => 'jack', 'password' => 'new-secret'])->assertRedirect('/dashboard');
    }

    public function test_mistakes_are_explained_and_change_nothing(): void
    {
        $user = User::factory()->create(['password' => 'old-secret']);

        $this->change($user, ['current_password' => 'wrong', 'password' => 'new-secret', 'password_confirmation' => 'new-secret'])
            ->assertSessionHasErrors(['current_password' => 'Your current password is incorrect.']);
        $this->change($user, ['current_password' => 'old-secret', 'password' => 'new-secret', 'password_confirmation' => 'other-one'])
            ->assertSessionHasErrors(['password' => 'The two new passwords don’t match.']);
        $this->change($user, ['current_password' => 'old-secret', 'password' => 'old-secret', 'password_confirmation' => 'old-secret'])
            ->assertSessionHasErrors(['password' => 'The new password must be different from your current one.']);
        $this->change($user, ['current_password' => 'old-secret', 'password' => 'abc', 'password_confirmation' => 'abc'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-secret', $user->fresh()->password));
    }

    public function test_other_devices_are_signed_out_but_this_one_stays(): void
    {
        $user = User::factory()->create(['password' => 'old-secret']);

        // This device: changes the password, and stays signed in.
        $this->change($user, ['current_password' => 'old-secret', 'password' => 'new-secret', 'password_confirmation' => 'new-secret']);
        $this->actingAs($user)->get('/dashboard')->assertOk();

        // Another device (its own session): signed in before the change, so its
        // session remembers the old password; after a change elsewhere it is signed out.
        $this->flushSession();
        $other = User::factory()->create(['password' => 'first']);
        $this->actingAs($other)->get('/dashboard')->assertOk();
        $other->update(['password' => 'changed-elsewhere']);
        $this->actingAs($other)->get('/dashboard')->assertRedirect('/login');
    }

    public function test_guessing_the_current_password_is_limited(): void
    {
        $user = User::factory()->create(['password' => 'old-secret']);

        for ($i = 0; $i < 6; $i++) {
            $this->change($user, ['current_password' => "guess-$i", 'password' => 'new-secret', 'password_confirmation' => 'new-secret']);
        }

        $this->change($user, ['current_password' => 'guess-7', 'password' => 'new-secret', 'password_confirmation' => 'new-secret'])
            ->assertRedirect('/account');
        $this->actingAs($user)->get('/account')->assertSee('Too many attempts.');
    }
}

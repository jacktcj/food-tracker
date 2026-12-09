<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Log in');
        $this->get('/register')->assertOk()->assertSee('Create an account');
    }

    public function test_a_user_can_register_with_a_name_and_password(): void
    {
        $this->post('/register', [
            'name' => 'jack',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertRedirect('/dashboard');

        $user = User::where('name', 'jack')->firstOrFail();
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertAuthenticatedAs($user);

        $this->get('/dashboard')->assertOk()->assertSee('Signed in as')->assertSee('jack');
    }

    public function test_registration_rejects_a_taken_name_and_bad_passwords(): void
    {
        User::factory()->create(['name' => 'jack']);

        $this->post('/register', [
            'name' => 'jack',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('name');

        $this->post('/register', [
            'name' => 'amy',
            'password' => 'abc',
            'password_confirmation' => 'xyz',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_a_user_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['name' => 'jack', 'password' => 'secret123']);

        $this->post('/login', ['name' => 'jack', 'password' => 'secret123'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_fails_with_the_wrong_password(): void
    {
        User::factory()->create(['name' => 'jack', 'password' => 'secret123']);

        $this->post('/login', ['name' => 'jack', 'password' => 'wrong-pass'])
            ->assertSessionHasErrors('name');

        $this->assertGuest();
    }

    public function test_logged_in_users_cannot_see_the_login_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/login')
            ->assertRedirect('/dashboard');
    }
}

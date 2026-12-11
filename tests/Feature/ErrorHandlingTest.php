<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PDOException;
use Tests\TestCase;

class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    private function shopForm(): array
    {
        return [
            'name' => 'Kopitiam Test',
            'address' => 'Jalan Alor, Kuala Lumpur',
            'state' => 'Kuala Lumpur',
            'area' => 'Bukit Bintang',
            'latitude' => '3.1455',
            'longitude' => '101.7085',
            'form_token' => (string) Str::uuid(),
        ];
    }

    public function test_a_deleted_shop_sends_you_back_with_a_message(): void
    {
        $user = User::factory()->create();

        foreach (['get' => '/shops/999/edit', 'put' => '/shops/999', 'delete' => '/shops/999'] as $method => $url) {
            $this->actingAs($user)->$method($url)
                ->assertRedirect('/dashboard')
                ->assertSessionHas('error', 'That shop no longer exists. It may have been deleted.');
        }

        $this->actingAs($user)->get('/dashboard')->assertSee('That shop no longer exists.');
    }

    public function test_a_database_failure_keeps_what_was_typed(): void
    {
        Shop::creating(fn () => throw new QueryException('mysql', 'insert into shops', [], new PDOException('MySQL server has gone away')));

        $this->actingAs(User::factory()->create())
            ->from('/shops/create')
            ->post('/shops', $this->shopForm())
            ->assertRedirect('/shops/create')
            ->assertSessionHasErrors(['form' => 'Something went wrong and nothing was saved. Please try again in a moment.'])
            ->assertSessionHasInput('name', 'Kopitiam Test');

        $this->assertSame(0, Shop::count());
    }

    public function test_an_expired_session_sends_you_back_to_the_form(): void
    {
        // CSRF checks are off in tests, so throw what the check would throw.
        Route::middleware('web')->post('/_expired', fn () => throw new TokenMismatchException);

        $this->from('/register')
            ->post('/_expired', ['name' => 'jack', 'password' => 'secret123'])
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['form' => 'Your session expired, so nothing was saved. Please try again.'])
            ->assertSessionHasInput('name', 'jack')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_too_many_login_attempts_show_a_message(): void
    {
        User::factory()->create(['name' => 'jack', 'password' => 'secret123']);

        for ($i = 0; $i < 10; $i++) {
            $this->from('/login')->post('/login', ['name' => 'jack', 'password' => 'wrong']);
        }

        $this->from('/login')->post('/login', ['name' => 'jack', 'password' => 'wrong'])
            ->assertRedirect('/login');

        // What the user sees after being sent back to the login page.
        $this->get('/login')->assertSee('Too many attempts. Wait');
    }

    public function test_error_pages_explain_what_happened(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found');

        // Someone else's wishlist folder can't be changed.
        $folder = \App\Models\Wishlist::factory()->create();
        $this->actingAs(User::factory()->create())
            ->get("/wishlist/{$folder->id}/add")
            ->assertForbidden()
            ->assertSee('Not allowed');
    }

    public function test_forms_lock_their_buttons_while_sending(): void
    {
        $this->get('/login')->assertSee('js/forms.js')->assertSee('data-busy="Logging in…"', false);
        $this->get('/register')->assertSee('data-busy="Creating account…"', false);

        $this->actingAs(User::factory()->create())->get('/shops/create')
            ->assertSee('js/forms.js')
            ->assertSee('data-busy="Saving…"', false);
    }
}

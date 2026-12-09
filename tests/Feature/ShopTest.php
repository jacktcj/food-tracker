<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopTest extends TestCase
{
    use RefreshDatabase;

    private function validShop(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Nasi Lemak Antarabangsa',
            'description' => 'Famous nasi lemak, opens late.',
            'address' => 'Jalan Raja Muda Abdul Aziz, Kampung Baru, Kuala Lumpur',
            'latitude' => '3.1652000',
            'longitude' => '101.6993000',
        ], $overrides);
    }

    public function test_guests_cannot_see_shop_pages(): void
    {
        $shop = Shop::factory()->create();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/map')->assertRedirect('/login');
        $this->get('/shops/create')->assertRedirect('/login');
        $this->post('/shops', $this->validShop())->assertRedirect('/login');
        $this->get("/shops/{$shop->id}/edit")->assertRedirect('/login');
    }

    public function test_dashboard_lists_every_shop(): void
    {
        $user = User::factory()->create();
        Shop::factory()->for($user)->create(['name' => 'My Char Kuey Teow']);
        Shop::factory()->create(['name' => 'Someone Elses Roti Canai']);

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee('My Char Kuey Teow')
            ->assertSee('Someone Elses Roti Canai')
            ->assertSee('2 shops pinned')
            ->assertSee('1 added by you');
    }

    public function test_dashboard_shows_an_empty_state(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertOk()
            ->assertSee('No food shops yet');
    }

    public function test_a_user_can_add_a_shop(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/shops/create')->assertOk()->assertSee('Pin the location');

        $this->actingAs($user)->post('/shops', $this->validShop())
            ->assertRedirect('/dashboard')
            ->assertSessionHas('status', 'Added Nasi Lemak Antarabangsa.');

        $shop = Shop::sole();
        $this->assertSame($user->id, $shop->user_id);
        $this->assertSame('Nasi Lemak Antarabangsa', $shop->name);
        $this->assertEqualsWithDelta(3.1652, $shop->latitude, 0.0000001);
        $this->assertEqualsWithDelta(101.6993, $shop->longitude, 0.0000001);
    }

    public function test_the_description_is_optional(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->validShop(['description' => '']))
            ->assertRedirect('/dashboard');

        $this->assertNull(Shop::sole()->description);
    }

    public function test_a_shop_needs_a_name_location_and_pin(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/shops', ['name' => '', 'address' => '', 'latitude' => '', 'longitude' => ''])
            ->assertSessionHasErrors([
                'name' => 'The shop name field is required.',
                'address' => 'The location field is required.',
                'latitude' => 'Pin the shop on the map.',
            ]);

        $this->assertSame(0, Shop::count());
    }

    public function test_the_pin_must_be_inside_malaysia(): void
    {
        // Bangkok, Thailand
        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->validShop(['latitude' => '13.7563', 'longitude' => '100.5018']))
            ->assertSessionHasErrors(['latitude' => 'The pin must be inside Malaysia.']);

        $this->assertSame(0, Shop::count());
    }

    public function test_pins_in_east_malaysia_are_accepted(): void
    {
        // Kota Kinabalu, Sabah
        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->validShop(['latitude' => '5.9804', 'longitude' => '116.0735']))
            ->assertRedirect('/dashboard');

        $this->assertSame(1, Shop::count());
    }

    public function test_the_create_form_takes_a_point_clicked_on_the_map(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/shops/create?lat=3.1390&lng=101.6869')
            ->assertOk()
            ->assertSee('name="latitude" value="3.139"', false)
            ->assertSee('name="longitude" value="101.6869"', false);

        // Points outside Malaysia are ignored.
        $this->actingAs($user)->get('/shops/create?lat=51.5&lng=-0.12')
            ->assertOk()
            ->assertSee('name="latitude" value=""', false);
    }

    public function test_the_owner_can_edit_their_shop(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($shop->user)->get("/shops/{$shop->id}/edit")->assertOk()->assertSee($shop->name);

        $this->actingAs($shop->user)
            ->put("/shops/{$shop->id}", $this->validShop(['name' => 'Renamed Stall']))
            ->assertRedirect('/dashboard');

        $this->assertSame('Renamed Stall', $shop->fresh()->name);
    }

    public function test_the_owner_can_delete_their_shop(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($shop->user)->delete("/shops/{$shop->id}")->assertRedirect('/dashboard');

        $this->assertModelMissing($shop);
    }

    public function test_other_users_cannot_edit_or_delete_a_shop(): void
    {
        $shop = Shop::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get("/shops/{$shop->id}/edit")->assertForbidden();
        $this->actingAs($stranger)->put("/shops/{$shop->id}", $this->validShop())->assertForbidden();
        $this->actingAs($stranger)->delete("/shops/{$shop->id}")->assertForbidden();

        $this->assertModelExists($shop);

        // ...and they don't see the Edit/Delete buttons.
        $this->actingAs($stranger)->get('/dashboard')
            ->assertDontSee("/shops/{$shop->id}/edit")
            ->assertDontSee('Delete');
    }

    public function test_the_map_page_lists_every_pin(): void
    {
        $user = User::factory()->create();
        $mine = Shop::factory()->for($user)->create(['name' => 'Mine']);
        $theirs = Shop::factory()->create(['name' => 'Theirs']);

        $response = $this->actingAs($user)->get("/map?shop={$mine->id}")->assertOk();

        $shops = collect($response->viewData('shops'))->keyBy('name');
        $this->assertCount(2, $shops);
        $this->assertSame(route('shops.edit', $mine), $shops['Mine']['editUrl']);
        $this->assertNull($shops['Theirs']['editUrl']);
        $this->assertSame($theirs->user->name, $shops['Theirs']['by']);
        $this->assertSame($mine->id, $response->viewData('focus'));
    }

    public function test_shop_names_are_escaped(): void
    {
        $shop = Shop::factory()->create(['name' => '<script>alert(1)</script>']);

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);

        $this->actingAs($shop->user)->get('/map')
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}

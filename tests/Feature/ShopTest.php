<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
            'state' => 'Kuala Lumpur',
            'area' => 'Kampung Baru',
            'latitude' => '3.1652000',
            'longitude' => '101.6993000',
            'form_token' => (string) Str::uuid(),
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
            ->assertSee('2 shops in 1 state')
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
            ->post('/shops', $this->validShop(['latitude' => '5.9804', 'longitude' => '116.0735', 'state' => 'Sabah', 'area' => 'Kota Kinabalu']))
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

    public function test_anyone_can_edit_or_delete_any_shop(): void
    {
        $shop = Shop::factory()->create(['name' => 'Their Stall']);
        $someoneElse = User::factory()->create();

        // They see Edit and Delete on the card and the shop's page.
        $this->actingAs($someoneElse)->get('/dashboard')
            ->assertSee('href="'.route('shops.edit', $shop).'"', false)
            ->assertSee('aria-label="Delete Their Stall"', false)
            ->assertSee("confirm('Delete this shop for everyone?')", false);
        $this->actingAs($someoneElse)->get("/shops/{$shop->id}")->assertSee(route('shops.edit', $shop));

        $this->actingAs($someoneElse)->get("/shops/{$shop->id}/edit")->assertOk();
        $this->actingAs($someoneElse)->put("/shops/{$shop->id}", $this->validShop(['name' => 'Renamed by someone else']))
            ->assertRedirect('/dashboard');
        $this->assertSame('Renamed by someone else', $shop->fresh()->name);
        $this->assertNotSame($someoneElse->id, $shop->fresh()->user_id); // still "added by" its first owner

        $this->actingAs($someoneElse)->delete("/shops/{$shop->id}")->assertRedirect('/dashboard');
        $this->assertModelMissing($shop);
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
        $this->assertSame(route('shops.edit', $theirs), $shops['Theirs']['editUrl']); // anyone can edit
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

    public function test_the_create_form_has_a_one_time_token(): void
    {
        $this->actingAs(User::factory()->create())->get('/shops/create')
            ->assertOk()
            ->assertSee('name="form_token"', false);
    }

    public function test_sending_the_same_form_twice_creates_one_shop(): void
    {
        $user = User::factory()->create();
        $form = $this->validShop();

        $this->actingAs($user)->post('/shops', $form)
            ->assertRedirect('/dashboard')
            ->assertSessionHas('status', 'Added Nasi Lemak Antarabangsa.');

        // Second click / browser resend: same message, no second shop.
        $this->actingAs($user)->post('/shops', $form)
            ->assertRedirect('/dashboard')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Added Nasi Lemak Antarabangsa.');

        $this->assertSame(1, Shop::count());
    }

    public function test_a_form_without_its_token_is_refused(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->validShop(['form_token' => null]))
            ->assertSessionHasErrors(['form_token' => 'This form is out of date. Reload the page and try again.']);

        $this->assertSame(0, Shop::count());
    }

    public function test_the_same_shop_cannot_be_added_twice_at_the_same_spot(): void
    {
        Shop::factory()->create(['name' => 'Restoran Rebung', 'latitude' => 3.1455, 'longitude' => 101.7085]);

        // Same name in different case, about 15 m away, by someone else.
        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->validShop(['name' => 'restoran rebung', 'latitude' => '3.1456', 'longitude' => '101.7086']))
            ->assertSessionHasErrors(['name' => '“Restoran Rebung” is already on the map at this spot.']);

        $this->assertSame(1, Shop::count());
    }

    public function test_same_name_far_away_or_different_name_nearby_is_fine(): void
    {
        Shop::factory()->create(['name' => 'Restoran Rebung', 'latitude' => 3.1455, 'longitude' => 101.7085]);
        $user = User::factory()->create();

        // Another branch, ~6 km away.
        $this->actingAs($user)
            ->post('/shops', $this->validShop(['name' => 'Restoran Rebung', 'latitude' => '3.2000', 'longitude' => '101.7085']))
            ->assertSessionHasNoErrors();

        // A different stall next door.
        $this->actingAs($user)
            ->post('/shops', $this->validShop(['name' => 'Kedai Sebelah', 'latitude' => '3.1455', 'longitude' => '101.7085']))
            ->assertSessionHasNoErrors();

        $this->assertSame(3, Shop::count());
    }

    public function test_saving_a_shop_unchanged_is_not_a_duplicate_of_itself(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($shop->user)->put("/shops/{$shop->id}", [
            'name' => $shop->name,
            'description' => $shop->description,
            'address' => $shop->address,
            'state' => $shop->state,
            'area' => $shop->area,
            'latitude' => $shop->latitude,
            'longitude' => $shop->longitude,
        ])->assertSessionHasNoErrors()->assertRedirect('/dashboard');
    }

    public function test_opening_hours_are_optional_and_shown_with_the_shop(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/shops/create')->assertSee('name="opening_hours"', false);

        $this->actingAs($user)->post('/shops', $this->validShop(['opening_hours' => "  Mon – Fri   10am – 10pm \n\n\n Sat  9am – 11pm  "]))
            ->assertRedirect('/dashboard');
        $shop = Shop::sole();
        $this->assertSame("Mon – Fri 10am – 10pm\nSat 9am – 11pm", $shop->opening_hours);

        $this->actingAs($user)->get('/dashboard')->assertSee('<span class="sr-only">Opening hours: </span>'.e($shop->opening_hours), false);
        $this->actingAs($user)->get("/shops/{$shop->id}")
            ->assertSee('<strong>Opening hours</strong>', false)
            ->assertSee('<p>'.e($shop->opening_hours).'</p>', false)
            ->assertDontSee('Not added yet');
        $pin = collect($this->actingAs($user)->get('/map')->viewData('shops'))->sole();
        $this->assertSame($shop->opening_hours, $pin['hours']);

        // Optional, and at most 500 characters.
        $this->actingAs($user)->put("/shops/{$shop->id}", $this->validShop(['opening_hours' => '   ']))->assertRedirect('/dashboard');
        $this->assertNull($shop->fresh()->opening_hours);
        $this->actingAs($user)->get('/dashboard')->assertDontSee('class="shop-hours"', false);
        // The shop's page says so, with a link to add them.
        $this->actingAs($user)->get("/shops/{$shop->id}")
            ->assertSee('Not added yet.')
            ->assertSee('href="'.route('shops.edit', $shop).'#opening_hours"', false);
        $this->actingAs($user)->put("/shops/{$shop->id}", $this->validShop(['opening_hours' => str_repeat('a', 501)]))
            ->assertSessionHasErrors('opening_hours');
    }

    public function test_the_paste_box_fills_in_opening_hours(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/shops/link', ['text' => "Kedai: Restoran Rebung\nAlamat: 5, Jalan Kemuja, Bangsar, 59000 Kuala Lumpur\nWaktu operasi: 8am - 10pm"])
            ->assertOk()
            ->assertJson(['name' => 'Restoran Rebung', 'hours' => '8am - 10pm', 'description' => null]);
    }
}

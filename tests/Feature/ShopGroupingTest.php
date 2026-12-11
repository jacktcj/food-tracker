<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopGroupingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_groups_shops_by_state_then_area(): void
    {
        $user = User::factory()->create();
        Shop::factory()->create(['name' => 'Puchong Satay', 'state' => 'Selangor', 'area' => 'Puchong']);
        Shop::factory()->create(['name' => 'Wong Ah Wah', 'state' => 'Kuala Lumpur', 'area' => 'Bukit Bintang']);
        Shop::factory()->create(['name' => 'Alor Corner', 'state' => 'Kuala Lumpur', 'area' => ' bukit  bintang']);
        Shop::factory()->create(['name' => 'Cheras Laksa', 'state' => 'Kuala Lumpur', 'area' => 'Cheras']);
        Shop::factory()->create(['name' => 'Old Shop', 'state' => null, 'area' => null]);

        $response = $this->actingAs($user)->get('/dashboard')->assertOk();

        // States A-Z, areas A-Z within them, shops A-Z within those; unset last.
        $response->assertSeeInOrder([
            'Kuala Lumpur', 'Bukit Bintang', 'Alor Corner', 'Wong Ah Wah', 'Cheras', 'Cheras Laksa',
            'Selangor', 'Puchong', 'Puchong Satay',
            'Location not set', 'Old Shop',
        ]);

        // "Bukit Bintang" and " bukit  bintang" are one area with 2 shops.
        $groups = $response->viewData('groups');
        $kl = $groups->firstWhere('state', 'Kuala Lumpur');
        $this->assertSame(3, $kl['count']);
        $this->assertSame(['Bukit Bintang', 'Cheras'], $kl['areas']->pluck('area')->all());
        $this->assertCount(2, $kl['areas'][0]['shops']);

        // Filter menu with counts, and a map link per state.
        $response->assertSee('All states (5)')
            ->assertSee('Kuala Lumpur (3)')
            ->assertSee('Selangor (1)')
            ->assertSee('5 shops in 2 states')
            ->assertSee('/map?state=Selangor', false);
    }

    public function test_cards_carry_the_words_the_search_box_matches(): void
    {
        $shop = Shop::factory()->create([
            'name' => 'Nasi Kandar Pelita', 'description' => 'Fried Chicken', 'state' => 'Penang', 'area' => 'George Town',
        ]);

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertSee('data-search="nasi kandar pelita fried chicken', false)
            ->assertSee('george town penang', false);
    }

    public function test_a_shop_needs_a_state_from_the_list_and_an_area(): void
    {
        $form = [
            'name' => 'Test', 'address' => 'Somewhere', 'latitude' => '3.15', 'longitude' => '101.7',
            'form_token' => (string) Str::uuid(),
        ];
        $user = User::factory()->create();

        $this->actingAs($user)->post('/shops', $form)
            ->assertSessionHasErrors(['state' => 'Choose the state.', 'area' => 'Enter the area, e.g. Bukit Bintang or Puchong.']);

        $this->actingAs($user)->post('/shops', $form + ['state' => 'Singapore', 'area' => 'Orchard'])
            ->assertSessionHasErrors(['state' => 'Choose a state from the list.']);

        $this->actingAs($user)->post('/shops', $form + ['state' => 'Kuala Lumpur', 'area' => '  bukit   Bintang '])
            ->assertSessionHasNoErrors();

        $this->assertSame('bukit Bintang', Shop::sole()->area);
    }

    public function test_the_form_lists_every_state(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/shops/create')->assertOk();

        foreach (Shop::STATES as $state) {
            $response->assertSee(">{$state}</option>", false);
        }
    }

    public function test_the_map_can_zoom_to_a_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/map?state=Selangor')
            ->assertOk()
            ->assertViewHas('state', 'Selangor')
            ->assertSee('zoomed to Selangor');

        $this->actingAs($user)->get('/map?state=Atlantis')->assertViewHas('state', null);
    }

    public function test_state_and_area_come_from_openstreetmap_addresses(): void
    {
        // Real responses for Jalan Alor, Puchong, KLCC and Melaka.
        $this->assertSame(['state' => 'Kuala Lumpur', 'area' => 'Bukit Bintang'],
            Shop::placeFromAddress(['ISO3166-2-lvl4' => 'MY-14', 'city' => 'Kuala Lumpur', 'suburb' => 'Bukit Bintang']));
        $this->assertSame(['state' => 'Selangor', 'area' => 'Puchong'],
            Shop::placeFromAddress(['ISO3166-2-lvl4' => 'MY-10', 'state' => 'Selangor', 'city' => 'Subang Jaya City Council', 'town' => 'Puchong']));
        // Searching for a council area itself: keep the place, drop the council wording.
        $this->assertSame(['state' => 'Selangor', 'area' => 'Kajang'],
            Shop::placeFromAddress(['ISO3166-2-lvl4' => 'MY-10', 'city' => 'Kajang Municipal Council', 'district' => 'Hulu Langat']));
        $this->assertSame('Kajang', Shop::placeFromAddress(['city' => 'Majlis Perbandaran Kajang'])['area']);
        $this->assertSame('Hulu Langat', Shop::placeFromAddress(['district' => 'Hulu Langat'])['area']);
        $this->assertSame(['state' => 'Kuala Lumpur', 'area' => 'Kuala Lumpur City Centre (KLCC)'],
            Shop::placeFromAddress(['ISO3166-2-lvl4' => 'MY-14', 'city' => 'Kuala Lumpur', 'quarter' => 'Kuala Lumpur City Centre (KLCC)']));
        $this->assertSame(['state' => 'Melaka', 'area' => 'Malacca City'],
            Shop::placeFromAddress(['ISO3166-2-lvl4' => 'MY-04', 'state' => 'Malacca', 'city' => 'Malacca City', 'neighbourhood' => 'Bandar Hilir']));

        // Without the code, the state name is matched.
        $this->assertSame('Kuala Lumpur', Shop::stateFromName('Wilayah Persekutuan Kuala Lumpur'));
        $this->assertSame('Penang', Shop::stateFromName('Pulau Pinang'));
        $this->assertSame('Melaka', Shop::stateFromName('Malacca'));
        $this->assertNull(Shop::stateFromName('Riau Islands'));
    }

    public function test_the_fill_command_sets_state_and_area_of_older_shops(): void
    {
        Sleep::fake();
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response(['address' => [
                'ISO3166-2-lvl4' => 'MY-10', 'state' => 'Selangor', 'city' => 'Subang Jaya City Council', 'town' => 'Puchong',
            ]]),
        ]);
        $old = Shop::factory()->create(['state' => null, 'area' => null]);
        $done = Shop::factory()->create(['state' => 'Kuala Lumpur', 'area' => 'Cheras']);

        $this->artisan('shops:fill-locations')
            ->expectsOutputToContain('Selangor / Puchong')
            ->assertSuccessful();

        $this->assertSame(['Selangor', 'Puchong'], [$old->fresh()->state, $old->fresh()->area]);
        $this->assertSame(['Kuala Lumpur', 'Cheras'], [$done->fresh()->state, $done->fresh()->area]);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', 'laravel-shop-locations/1.0'));
    }

    public function test_states_start_folded_unless_there_is_only_one(): void
    {
        $user = \App\Models\User::factory()->create();
        \App\Models\Shop::factory()->create(['state' => 'Penang', 'area' => 'George Town']);

        // One state: it starts open (nothing else to choose).
        $this->actingAs($user)->get('/dashboard')
            ->assertSee('<details class="state-group"  open  data-state="Penang">', false);

        // More states: all start folded.
        \App\Models\Shop::factory()->create(['state' => 'Kuala Lumpur', 'area' => 'Bukit Bintang']);
        $page = $this->actingAs($user)->get('/dashboard')->assertOk()->getContent();
        $this->assertSame(2, substr_count($page, '<details class="state-group"'));
        $this->assertStringNotContainsString(' open  data-state=', $page);
    }
}

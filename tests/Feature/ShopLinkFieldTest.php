<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopLinkFieldTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Yee Siang Kopitiam', 'address' => 'Puchong', 'state' => 'Selangor', 'area' => 'Puchong',
            'latitude' => '3.0342', 'longitude' => '101.6170', 'form_token' => (string) Str::uuid(),
        ], $overrides);
    }

    public function test_a_google_link_opens_from_the_address(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/shops', $this->form(['link' => ' https://share.google/SvC3GoG5Ej0ZWIcSa ']))
            ->assertSessionHasNoErrors();

        $shop = Shop::sole();
        $this->assertSame('https://share.google/SvC3GoG5Ej0ZWIcSa', $shop->link);

        // The address is the link; there's no separate "Google Maps" label.
        $this->actingAs($user)->get('/dashboard')
            ->assertSee('class="shop-address" href="https://share.google/SvC3GoG5Ej0ZWIcSa" target="_blank" rel="noopener nofollow ugc"', false)
            ->assertDontSee('>Google Maps</a>', false)
            ->assertDontSee('class="shop-source"', false);

        $popup = collect($this->actingAs($user)->get('/map')->viewData('shops'))->sole();
        $this->assertSame('https://share.google/SvC3GoG5Ej0ZWIcSa', $popup['mapsUrl']);
        $this->assertNull($popup['otherLink']);
    }

    public function test_without_a_google_link_the_address_opens_google_maps_at_the_pin(): void
    {
        $shop = Shop::factory()->create(['link' => null, 'latitude' => 3.0271, 'longitude' => 101.6154]);

        $this->assertSame('https://www.google.com/maps/search/?api=1&query=3.0271,101.6154', $shop->mapsUrl());
        $this->assertSame('https://www.google.com/maps/dir/?api=1&destination=3.0271,101.6154', $shop->directionsUrl());
        $this->assertSame('https://waze.com/ul?ll=3.0271,101.6154&navigate=yes', $shop->wazeUrl());

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertSee('href="https://www.google.com/maps/search/?api=1&amp;query=3.0271,101.6154"', false)
            // Directions opens the "Waze or Google Maps?" pop-up (a Google Maps link without JavaScript).
            ->assertSee('data-directions', false)
            ->assertSee('data-waze="https://waze.com/ul?ll=3.0271,101.6154&amp;navigate=yes"', false)
            ->assertSee('data-gmaps="https://www.google.com/maps/dir/?api=1&amp;destination=3.0271,101.6154"', false)
            ->assertSee('<dialog class="sheet" id="directions-sheet"', false)
            ->assertSee('js/directions.js', false);

        $popup = collect($this->actingAs($shop->user)->get('/map')->viewData('shops'))->sole();
        $this->assertSame('https://waze.com/ul?ll=3.0271,101.6154&navigate=yes', $popup['wazeUrl']);
    }

    public function test_other_links_show_on_their_own_with_their_site(): void
    {
        $shop = Shop::factory()->create(['link' => 'https://www.rednote.com/en/discovery/item/6aa8']);

        $this->assertSame('rednote.com', $shop->linkLabel());
        $this->assertSame('https://www.rednote.com/en/discovery/item/6aa8', $shop->otherLink());
        $this->assertStringStartsWith('https://www.google.com/maps/search/', $shop->mapsUrl()); // the address still opens Google Maps

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertSee('class="shop-source" href="https://www.rednote.com/en/discovery/item/6aa8"', false)
            ->assertSee('rednote.com');

        $this->assertSame('Google Maps', Shop::factory()->make(['link' => 'https://maps.app.goo.gl/AbC'])->linkLabel());
        $this->assertNull(Shop::factory()->make(['link' => null])->linkLabel());
    }

    public function test_the_link_is_optional_and_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/shops', $this->form(['link' => '']))->assertSessionHasNoErrors();
        $this->assertNull(Shop::sole()->link);

        $shop = Shop::factory()->for($user)->create(['link' => 'https://example.com/old']);
        $this->actingAs($user)->put("/shops/{$shop->id}", $this->form(['name' => 'Renamed', 'link' => '']))->assertSessionHasNoErrors();
        $this->assertNull($shop->fresh()->link);
    }

    public function test_only_web_links_are_accepted(): void
    {
        $user = User::factory()->create();

        foreach (['javascript:alert(1)', 'data:text/html,hi', 'ftp://example.com/x', 'not a link'] as $bad) {
            $this->actingAs($user)->post('/shops', $this->form(['link' => $bad]))
                ->assertSessionHasErrors(['link' => 'The link must be a web address starting with http:// or https://.']);
        }

        $this->assertSame(0, Shop::count());
    }

    public function test_the_paste_box_returns_the_link_to_keep(): void
    {
        Http::fake([
            'share.google/*' => Http::response('', 302, ['Location' => 'https://www.google.com/search?q=Yee+Siang+Kopitiam+%7C+Puchong']),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/shops/link', ['text' => 'https://share.google/SvC3GoG5Ej0ZWIcSa'])
            ->assertOk()->assertJson(['link' => 'https://share.google/SvC3GoG5Ej0ZWIcSa']);

        // Post text with its own link: that link is kept.
        $this->actingAs($user)->postJson('/shops/link', ['text' => "《Xiao You Chicken Pot》\n📍 Lot 5, Jalan KPB 9, 43300 Seri Kembangan, Selangor\nhttps://www.rednote.com/en/discovery/item/6aa8e0a0"])
            ->assertOk()->assertJson(['link' => 'https://www.rednote.com/en/discovery/item/6aa8e0a0']);

        // No link pasted: none to keep.
        $this->actingAs($user)->postJson('/shops/link', ['text' => "《Xiao You Chicken Pot》\n📍 Lot 5, Jalan KPB 9, 43300 Seri Kembangan, Selangor"])
            ->assertOk()->assertJson(['link' => null]);
    }
}

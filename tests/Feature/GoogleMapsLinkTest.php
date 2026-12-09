<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Support\GoogleMapsLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleMapsLinkTest extends TestCase
{
    use RefreshDatabase;

    private const PLACE = 'https://www.google.com/maps/place/Wong+Ah+Wah/@3.1456147,101.7061312,17z/data=!3m1!4b1!4m6!3m5!1s0x31cc49d0b3e8d6b5:0xa1b2c3d4e5f6a7b8!8m2!3d3.1454762!4d101.7086234!16s%2Fg%2F1tfz3h2k?entry=ttu';

    // ---------- Reading links ----------

    public function test_a_place_link_gives_the_name_and_exact_position(): void
    {
        $this->assertSame(
            ['name' => 'Wong Ah Wah', 'address' => null, 'lat' => 3.1454762, 'lng' => 101.7086234, 'query' => 'Wong Ah Wah'],
            GoogleMapsLink::parse(self::PLACE),
        );
    }

    public function test_a_place_link_with_an_address_and_no_data_part(): void
    {
        $place = GoogleMapsLink::parse('https://www.google.com/maps/place/Restoran+Nasi+Kandar+Pelita,+149,+Jalan+Ampang,+50450+Kuala+Lumpur/@3.1592,101.7131,17z');

        $this->assertSame('Restoran Nasi Kandar Pelita', $place['name']);
        $this->assertSame('149, Jalan Ampang, 50450 Kuala Lumpur', $place['address']);
        $this->assertSame([3.1592, 101.7131], [$place['lat'], $place['lng']]);
    }

    public function test_an_address_only_link_has_no_shop_name(): void
    {
        $place = GoogleMapsLink::parse('https://www.google.com/maps/place/1,+Jalan+Alor,+Bukit+Bintang,+55100+Kuala+Lumpur/@3.1455,101.7085,17z');

        $this->assertNull($place['name']);
        $this->assertSame('1, Jalan Alor, Bukit Bintang, 55100 Kuala Lumpur', $place['address']);
    }

    public function test_other_link_shapes(): void
    {
        // Coordinates as the search
        $this->assertSame([3.1455, 101.7085], array_values(array_intersect_key(
            GoogleMapsLink::parse('https://maps.google.com/?q=3.1455,101.7085'), ['lat' => 0, 'lng' => 0])));
        $this->assertSame(3.1455, GoogleMapsLink::parse('https://www.google.com/maps/search/?api=1&query=3.1455%2C101.7085')['lat']);
        $this->assertSame(3.1455, GoogleMapsLink::parse('https://www.google.com/maps/@3.1455,101.7085,17z')['lat']);

        // A name and address but no position: looked up on the map instead
        $place = GoogleMapsLink::parse('https://www.google.com/maps?q=Restoran+Hakka,+Jalan+Raja+Chulan,+Kuala+Lumpur&ftid=0x31cc37d1:0x5a3b');
        $this->assertSame(['Restoran Hakka', 'Jalan Raja Chulan, Kuala Lumpur', null], [$place['name'], $place['address'], $place['lat']]);
        $this->assertSame('Restoran Hakka, Jalan Raja Chulan, Kuala Lumpur', $place['query']);

        // A search: the map centre is just where the map was, not the place
        $search = GoogleMapsLink::parse('https://www.google.com/maps/search/Nando%27s+Mid+Valley/@3.118,101.677,15z');
        $this->assertSame(["Nando's Mid Valley", null], [$search['name'], $search['lat']]);
    }

    public function test_finding_the_link_in_shared_text_and_checking_it_is_google(): void
    {
        $this->assertSame('https://maps.app.goo.gl/AbC123', GoogleMapsLink::findUrl("Wong Ah Wah\nhttps://maps.app.goo.gl/AbC123"));
        $this->assertNull(GoogleMapsLink::findUrl('no link here'));

        foreach (['https://maps.app.goo.gl/AbC', 'https://share.google/SvC3GoG5Ej0ZWIcSa', 'https://goo.gl/maps/AbC', 'https://www.google.com.my/maps/place/X', 'https://maps.google.com/?q=1,2'] as $ok) {
            $this->assertTrue(GoogleMapsLink::isGoogle($ok), $ok);
        }
        foreach (['https://evil.example/maps', 'https://google.com.evil.example/maps', 'http://169.254.169.254/latest', 'javascript:alert(1)', 'file:///etc/passwd', 'ftp://google.com/'] as $bad) {
            $this->assertFalse(GoogleMapsLink::isGoogle($bad), $bad);
        }
    }

    // ---------- The endpoint used by the form ----------

    private function read(string $text)
    {
        return $this->actingAs(User::factory()->create())->postJson('/shops/link', ['text' => $text]);
    }

    public function test_a_full_link_is_read_without_contacting_google(): void
    {
        Http::fake();

        $this->read(self::PLACE)->assertOk()->assertJson([
            'name' => 'Wong Ah Wah', 'lat' => 3.1454762, 'lng' => 101.7086234, 'duplicate' => null,
        ]);

        Http::assertNothingSent();
    }

    public function test_a_share_link_is_followed_to_the_full_link(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => self::PLACE]),
        ]);

        $this->read("Wong Ah Wah\nhttps://maps.app.goo.gl/AbC123")
            ->assertOk()
            ->assertJson(['name' => 'Wong Ah Wah', 'lat' => 3.1454762]);

        Http::assertSentCount(1);
    }

    public function test_a_cookie_consent_redirect_is_followed(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, [
                'Location' => 'https://consent.google.com/ml?continue='.urlencode(self::PLACE).'&gl=MY',
            ]),
        ]);

        $this->read('https://maps.app.goo.gl/AbC123')->assertOk()->assertJson(['name' => 'Wong Ah Wah']);
    }

    public function test_a_share_link_that_leads_elsewhere_is_refused(): void
    {
        Http::fake([
            'maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
        ]);

        $this->read('https://maps.app.goo.gl/AbC123')
            ->assertStatus(422)
            ->assertJson(['message' => 'That link leads outside Google Maps, so it can’t be used.']);

        Http::assertSentCount(1); // the other address was never requested
    }

    public function test_links_that_cannot_be_used_explain_why(): void
    {
        Http::fake([
            'maps.app.goo.gl/broken' => Http::response('Not found', 404),
            'maps.app.goo.gl/slow' => fn () => throw new ConnectionException('timed out'),
        ]);

        $this->read('https://example.com/my-shop')->assertStatus(422)
            ->assertJson(['message' => 'Only Google Maps links can be read. For a post on another app, copy the post’s text and paste that here instead.']);
        $this->read('https://maps.app.goo.gl/broken')->assertStatus(422)
            ->assertJson(['message' => 'That link doesn’t work. Copy it again from Google Maps and paste it here.']);
        $this->read('https://maps.app.goo.gl/slow')->assertStatus(422)
            ->assertJson(['message' => 'Couldn’t open that link right now. Please try again in a moment.']);
        $this->read('https://www.google.com/maps')->assertStatus(422)
            ->assertJsonPath('message', 'That link doesn’t say where the shop is. Open the shop itself in Google Maps, tap Share and copy the link again.');
        $this->read('https://www.google.com/maps/place/Jay+Fai/@13.7527,100.5045,17z/data=!3d13.7527!4d100.5045')
            ->assertStatus(422)->assertJson(['message' => 'That place isn’t in Malaysia.']);
    }

    public function test_it_warns_when_the_shop_is_already_on_the_map(): void
    {
        Shop::factory()->create(['name' => 'Wong Ah Wah', 'latitude' => 3.1455, 'longitude' => 101.7086]);

        $this->read(self::PLACE)->assertOk()->assertJson(['duplicate' => 'Wong Ah Wah']);
    }

    public function test_only_signed_in_users_can_use_it_and_not_too_often(): void
    {
        $this->postJson('/shops/link', ['text' => self::PLACE])->assertUnauthorized();

        $user = User::factory()->create();
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($user)->postJson('/shops/link', ['text' => self::PLACE])->assertOk();
        }
        $this->actingAs($user)->postJson('/shops/link', ['text' => self::PLACE])->assertStatus(429);
    }

    public function test_the_add_form_has_the_paste_box_and_the_edit_form_does_not(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($shop->user)->get('/shops/create')
            ->assertSee('Paste a Google Maps link or the shop’s details')
            ->assertSee('js/link-import.js');
        $this->actingAs($shop->user)->get("/shops/{$shop->id}/edit")
            ->assertDontSee('Paste a Google Maps link or the shop’s details');
    }

    public function test_a_google_search_share_link_gives_the_name_and_area(): void
    {
        // The real chain for https://share.google/SvC3GoG5Ej0ZWIcSa (tracking parameters trimmed).
        Http::fake([
            'share.google/*' => Http::response('', 302, ['Location' => 'https://www.google.com/share.google?q=SvC3GoG5Ej0ZWIcSa']),
            'www.google.com/share.google*' => Http::response('', 301, [
                'Location' => 'https://www.google.com/search?kgmid=/g/11zfl8k7ld&q=%E6%80%A1%E9%84%89+Yee+Siang+Kopitiam+%7C+Puchong&source=sh/x/loc/uni/m1/1',
            ]),
        ]);

        $this->read('https://share.google/SvC3GoG5Ej0ZWIcSa')
            ->assertOk()
            ->assertJson([
                'name' => '怡鄉 Yee Siang Kopitiam',
                'lat' => null,
                'query' => '怡鄉 Yee Siang Kopitiam, Puchong',
                'note' => 'This link gives the shop’s name but not its exact position. For an exact pin, open the shop in the Google Maps app, tap Share and paste that link (it starts with maps.app.goo.gl).',
            ]);

        Http::assertSentCount(2); // the two redirects; the search page itself is never requested
    }
}

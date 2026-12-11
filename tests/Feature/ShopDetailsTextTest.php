<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ShopDetailsText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopDetailsTextTest extends TestCase
{
    use RefreshDatabase;

    /** Copied from a RedNote post, as in the user's screenshot. */
    private const POST = "New food court in KL Balakong!\n\n\nFound us! We're facing the outdoors, don't miss us out 🤣🤣\nChicken pot for lunch or dinner... it's absolutely yummy‼️‼️\n\nWaiting for you guys [Reply][Reply]\n 《Xiao You Chicken Pot》 at Century Street Food\n📍 Location: Lot 58568, Jalan KPB 9, Kawasan Perindustrian Balakong, 43300 Seri Kembangan, Selangor.";

    public function test_a_copied_post_fills_every_field(): void
    {
        $this->assertSame([
            'name' => 'Xiao You Chicken Pot',
            'address' => 'Lot 58568, Jalan KPB 9, Kawasan Perindustrian Balakong, 43300 Seri Kembangan, Selangor',
            'state' => 'Selangor',
            'area' => 'Seri Kembangan',
            'description' => "New food court in KL Balakong!\n\nFound us! We're facing the outdoors, don't miss us out 🤣🤣\nChicken pot for lunch or dinner... it's absolutely yummy‼️‼️\n\nWaiting for you guys\n《Xiao You Chicken Pot》 at Century Street Food",
            'hours' => null,
        ], ShopDetailsText::parse(self::POST));
    }

    public function test_labelled_lines_in_chinese_english_and_malay(): void
    {
        $chinese = ShopDetailsText::parse("店名：黄亚华小食店\n地址：1, Jalan Alor, Bukit Bintang, 50200 Kuala Lumpur\n营业时间：5pm–4am\n人均：RM30\n电话：03-2144 2463\n烤鸡翅真的绝了");
        $this->assertSame('黄亚华小食店', $chinese['name']);
        $this->assertSame('1, Jalan Alor, Bukit Bintang, 50200 Kuala Lumpur', $chinese['address']);
        $this->assertSame(['Kuala Lumpur', null], [$chinese['state'], $chinese['area']]); // the area comes from the map
        $this->assertSame("烤鸡翅真的绝了\nPrice: RM30\nPhone: 03-2144 2463", $chinese['description']);
        $this->assertSame('5pm–4am', $chinese['hours']);

        $malay = ShopDetailsText::parse("Kedai: Restoran Rebung\nAlamat: 5, Jalan Kemuja, Bangsar, 59000 Kuala Lumpur\nWaktu operasi: 8am - 10pm");
        $this->assertSame(['Restoran Rebung', '5, Jalan Kemuja, Bangsar, 59000 Kuala Lumpur'], [$malay['name'], $malay['address']]);
        $this->assertSame('8am - 10pm', $malay['hours']);
        $this->assertNull($malay['description']);
    }

    public function test_an_address_over_several_lines_or_without_a_label(): void
    {
        $lines = ShopDetailsText::parse("📍 No. 12, Jalan SS 2/24,\nSS 2, 47300 Petaling Jaya,\nSelangor\nBest char kuey teow!");
        $this->assertSame('No. 12, Jalan SS 2/24, SS 2, 47300 Petaling Jaya, Selangor', $lines['address']);
        $this->assertSame(['Selangor', 'Petaling Jaya'], [$lines['state'], $lines['area']]);
        $this->assertSame('Best char kuey teow!', $lines['description']);

        $unlabelled = ShopDetailsText::parse("Super good nasi lemak\n23, Jalan Puchong Utama 1, 47100 Puchong, Selangor\n#nasilemak #puchong");
        $this->assertSame('23, Jalan Puchong Utama 1, 47100 Puchong, Selangor', $unlabelled['address']);
        $this->assertSame('Puchong', $unlabelled['area']);
        $this->assertSame('Super good nasi lemak', $unlabelled['description']); // the hashtag line is dropped
    }

    public function test_text_without_details_gives_nothing(): void
    {
        $this->assertSame(
            ['name' => null, 'address' => null, 'state' => null, 'area' => null, 'description' => null, 'hours' => null],
            ShopDetailsText::parse('https://www.rednote.com/en/discovery/item/6aa8e0a0000000000d0292e7'),
        );
    }

    // ---------- The paste endpoint ----------

    private function paste(string $text)
    {
        return $this->actingAs(User::factory()->create())->postJson('/shops/link', ['text' => $text]);
    }

    public function test_pasting_a_post_returns_the_details_without_contacting_anyone(): void
    {
        Http::fake();

        $this->paste(self::POST)->assertOk()->assertJson([
            'name' => 'Xiao You Chicken Pot',
            'address' => 'Lot 58568, Jalan KPB 9, Kawasan Perindustrian Balakong, 43300 Seri Kembangan, Selangor',
            'state' => 'Selangor',
            'area' => 'Seri Kembangan',
            'lat' => null,
            'note' => null,
        ]);

        Http::assertNothingSent();
    }

    public function test_a_post_with_a_google_maps_link_gets_the_exact_pin_and_the_text(): void
    {
        $text = "《Wong Ah Wah》 best wings in KL!\nhttps://www.google.com/maps/place/Wong+Ah+Wah/@3.1456,101.7061,17z/data=!3d3.1454762!4d101.7086234";

        $this->paste($text)->assertOk()->assertJson([
            'name' => 'Wong Ah Wah', 'lat' => 3.1454762, 'lng' => 101.7086234,
            'description' => '《Wong Ah Wah》 best wings in KL!',
        ]);
    }

    public function test_the_name_shared_with_a_google_link_is_not_a_description(): void
    {
        $this->paste("Wong Ah Wah\nhttps://www.google.com/maps/place/1,+Jalan+Alor/@3.1455,101.7085,17z")
            ->assertOk()
            ->assertJson(['name' => 'Wong Ah Wah', 'description' => null]);
    }

    public function test_pastes_without_details_explain_what_to_do(): void
    {
        $this->paste('https://www.rednote.com/en/discovery/item/6aa8e0a0000000000d0292e7')->assertStatus(422)
            ->assertJson(['message' => 'Only Google Maps links can be read. For a post on another app, copy the post’s text and paste that here instead.']);

        $this->paste('Love this place so much, will come again!')->assertStatus(422)
            ->assertJson(['message' => 'Couldn’t find the shop’s name or address in that text. Fill them in below, or paste text with a line like “📍 Address: …”.']);
    }

    public function test_opening_hours_get_their_own_field(): void
    {
        // Under a heading, over several lines.
        $post = ShopDetailsText::parse("🕐 Opening hours:\nMon – Fri 10am – 10pm\nSat – Sun 9am – 11pm\nClosed on Tuesdays\nGreat laksa here.");
        $this->assertSame("Mon – Fri 10am – 10pm\nSat – Sun 9am – 11pm\nClosed on Tuesdays", $post['hours']);
        $this->assertSame('Great laksa here.', $post['description']);

        // Copied from Google Maps: day and hours on one line (desktop) or two (phone), with its narrow spaces.
        $desktop = ShopDetailsText::parse("Monday\t5\u{202F}pm–4\u{202F}am\nTuesday\tClosed\nWednesday\t5\u{202F}pm–4\u{202F}am");
        $this->assertSame("Monday 5 pm–4 am\nTuesday Closed\nWednesday 5 pm–4 am", $desktop['hours']);
        $phone = ShopDetailsText::parse("Hours\nFriday\n8 AM–10 PM\nSunday\nClosed");
        $this->assertSame("Friday 8 AM–10 PM\nSunday Closed", $phone['hours']);

        // Chinese and Malay days, "daily", "open 24 hours", and a clock emoji.
        $this->assertSame("周一至周五 10:00-22:00\n星期二休息", ShopDetailsText::parse("周一至周五 10:00-22:00\n星期二休息\n好吃的面")['hours']);
        $this->assertSame('Daily 10am - 10pm', ShopDetailsText::parse("Daily 10am - 10pm\nNasi lemak")['hours']);
        $this->assertSame('Open 24 hours', ShopDetailsText::parse("Open 24 hours\nMamak food")['hours']);
        $this->assertSame('11:30am - 3pm, 6pm - 10pm', ShopDetailsText::parse("⏰ 11:30am - 3pm, 6pm - 10pm")['hours']);

        // Times in ordinary sentences stay in the description.
        $chat = ShopDetailsText::parse("Sunday brunch is great for 10-12 people\nQueue 10-15 mins\nOpen ⋅ Closes 10 pm");
        $this->assertNull($chat['hours']);
        $this->assertSame("Sunday brunch is great for 10-12 people\nQueue 10-15 mins\nOpen ⋅ Closes 10 pm", $chat['description']);
    }
}

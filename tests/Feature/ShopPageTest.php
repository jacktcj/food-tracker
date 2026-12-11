<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Support\Linkify;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_shop_page_shows_everything_with_its_links_clickable(): void
    {
        $shop = Shop::factory()->create([
            'name' => 'Xiao You Chicken Pot',
            'state' => 'Selangor',
            'area' => 'Seri Kembangan',
            'description' => "Chicken pot!\nMenu: https://example.com/menu. Also www.example.org",
            'link' => 'https://www.rednote.com/en/discovery/item/6aa8',
            'latitude' => 3.0294601, 'longitude' => 101.7421909,
        ]);
        $visitor = User::factory()->create();

        $this->actingAs($visitor)->get("/shops/{$shop->id}")
            ->assertOk()
            ->assertSee('Xiao You Chicken Pot')
            ->assertSee('Selangor › Seri Kembangan')
            ->assertSee('<a href="https://example.com/menu" target="_blank" rel="noopener nofollow ugc">https://example.com/menu</a>.', false)
            ->assertSee('<a href="https://www.example.org" target="_blank" rel="noopener nofollow ugc">www.example.org</a>', false)
            ->assertSee('href="https://www.rednote.com/en/discovery/item/6aa8"', false)
            ->assertSee('<strong>rednote.com</strong>', false)
            ->assertSee('data-waze="https://waze.com/ul?ll=3.0294601,101.7421909&amp;navigate=yes"', false)
            ->assertSee('href="'.route('map', ['shop' => $shop->id]).'"', false)
            ->assertDontSee('/shops/'.$shop->id.'/edit'); // not the visitor's shop

        $this->actingAs($shop->user)->get("/shops/{$shop->id}")
            ->assertSee('/shops/'.$shop->id.'/edit')
            ->assertSee('Delete');
    }

    public function test_cards_and_map_pins_open_the_shop_page(): void
    {
        $shop = Shop::factory()->create(['name' => 'Wong Ah Wah']);

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertSee('<a class="shop-title-link" href="'.route('shops.show', $shop).'">Wong Ah Wah</a>', false);

        $popup = collect($this->actingAs($shop->user)->get('/map')->viewData('shops'))->sole();
        $this->assertSame(route('shops.show', $shop), $popup['detailUrl']);
    }

    public function test_links_in_a_card_description_are_clickable_and_the_card_says_it_opens(): void
    {
        $shop = Shop::factory()->create([
            'name' => 'Aki Pancake',
            'description' => "Apam balik\nhttps://xhslink.com/o/2gW4qubmfws Copy and open rednote to view the note",
        ]);

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertSee('<a href="https://xhslink.com/o/2gW4qubmfws" target="_blank" rel="noopener nofollow ugc">https://xhslink.com/o/2gW4qubmfws</a> Copy and open rednote', false)
            ->assertSee('<span class="details-cue" aria-hidden="true">', false)
            ->assertSee('View details');
    }

    public function test_a_card_description_cannot_inject_html(): void
    {
        $shop = Shop::factory()->create(['description' => '<img src=x onerror=alert(1)> see https://ok.example/menu']);

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertDontSee('<img src=x', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt; see <a href="https://ok.example/menu"', false);
    }

    public function test_a_deleted_shop_page_goes_back_to_the_list(): void
    {
        $this->actingAs(User::factory()->create())->get('/shops/999')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error', 'That shop no longer exists. It may have been deleted.');
    }

    public function test_web_addresses_become_links_and_nothing_else_does(): void
    {
        // Punctuation after a link isn't part of it, including Chinese punctuation.
        $this->assertSame(
            'See <a href="https://a.com/x" target="_blank" rel="noopener nofollow ugc">https://a.com/x</a>, then (<a href="https://b.com" target="_blank" rel="noopener nofollow ugc">https://b.com</a>)！',
            (string) Linkify::html('See https://a.com/x, then (https://b.com)！'),
        );

        // Links with & in them keep working; the text around stays escaped.
        $this->assertSame(
            '&lt;b&gt;Menu&lt;/b&gt; <a href="https://a.com/?x=1&amp;y=2" target="_blank" rel="noopener nofollow ugc">https://a.com/?x=1&amp;y=2</a>',
            (string) Linkify::html('<b>Menu</b> https://a.com/?x=1&y=2'),
        );

        // Nothing that could run code is linked or let through.
        $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', (string) Linkify::html('<script>alert(1)</script>'));
        $this->assertSame('javascript:alert(1)', (string) Linkify::html('javascript:alert(1)'));
        // A quote ends the link, so it can't break out of href; the rest is plain, escaped text.
        $this->assertSame(
            '<a href="https://x.com/" target="_blank" rel="noopener nofollow ugc">https://x.com/</a>&quot;onmouseover=&quot;alert(1)',
            (string) Linkify::html('https://x.com/"onmouseover="alert(1)'),
        );
        $this->assertSame('', (string) Linkify::html(null));
    }

    public function test_links_end_where_the_address_ends_even_without_a_space(): void
    {
        $link = fn (string $url, ?string $href = null) => '<a href="'.e($href ?? $url).'" target="_blank" rel="noopener nofollow ugc">'.e($url).'</a>';
        $html = fn (string $text) => (string) Linkify::html($text);

        // Chinese text, emoji, "…" and curly quotes right after an address aren't part of it.
        $this->assertSame($link('https://xhslink.com/o/2gW4qubmfws').'复制本条信息', $html('https://xhslink.com/o/2gW4qubmfws复制本条信息'));
        $this->assertSame($link('https://a.com/x').'😍✨', $html('https://a.com/x😍✨'));
        $this->assertSame('more at '.$link('https://a.com/o/x').'… later', $html('more at https://a.com/o/x… later'));
        $this->assertSame('Menu “'.$link('https://a.com/menu').'” here', $html('Menu “https://a.com/menu” here'));

        // An address right after Chinese text or an emoji is still found.
        $this->assertSame('链接：'.$link('https://a.com/x').'好吃', $html('链接：https://a.com/x好吃'));
        $this->assertSame('官网'.$link('www.abc.com', 'https://www.abc.com').' 看看', $html('官网www.abc.com 看看'));
        $this->assertSame('❤️'.$link('https://a.com/love'), $html('❤️https://a.com/love'));
        $this->assertSame('awww.so cute', $html('awww.so cute'));

        // Brackets that belong to the address stay; ones around it don't.
        $this->assertSame($link('https://en.wikipedia.org/wiki/Laksa_(dish)'), $html('https://en.wikipedia.org/wiki/Laksa_(dish)'));
        $this->assertSame('(see '.$link('https://en.wikipedia.org/wiki/Laksa_(dish)').')', $html('(see https://en.wikipedia.org/wiki/Laksa_(dish))'));
        $this->assertSame('**'.$link('https://a.com/bold').'**', $html('**https://a.com/bold**'));

        // Just "http://" isn't a link.
        $this->assertSame('http://', $html('http://'));
        $this->assertSame('https://.', $html('https://.'));
    }

    public function test_addresses_with_chinese_in_their_path_stay_whole(): void
    {
        $link = fn (string $url) => '<a href="'.e($url).'" target="_blank" rel="noopener nofollow ugc">'.e($url).'</a>';
        $html = fn (string $text) => (string) Linkify::html($text);

        $place = 'https://www.google.com/maps/place/Restoran+黄美记/@3.1,101.7,17z';
        $this->assertSame('Map '.$link($place).' here', $html("Map {$place} here"));
        $this->assertSame($link('https://zh.wikipedia.org/wiki/肉骨茶'), $html('https://zh.wikipedia.org/wiki/肉骨茶'));
        $this->assertSame($link('https://a.com/?q=黄美记&x=1').'。', $html('https://a.com/?q=黄美记&x=1。'));
        // Still cut where Chinese runs straight on from the address itself.
        $this->assertSame($link('https://xhslink.com/o/2gW4qubmfws').'复制本条信息', $html('https://xhslink.com/o/2gW4qubmfws复制本条信息'));
    }

    public function test_long_runs_of_brackets_stay_quick(): void
    {
        $started = microtime(true);
        Linkify::html('https://a.com/x'.str_repeat(')', 100000));
        $this->assertLessThan(1.0, microtime(true) - $started);
    }
}

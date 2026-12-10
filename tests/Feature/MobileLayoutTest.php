<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_can_be_added_to_the_home_screen(): void
    {
        foreach (['/login', '/register'] as $guestPage) {
            $this->get($guestPage)
                ->assertSee('<link rel="manifest" href="'.asset('manifest.webmanifest').'">', false)
                ->assertSee('viewport-fit=cover', false)
                ->assertSee('apple-touch-icon', false);
        }

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertSee('<link rel="manifest"', false)
            ->assertSee('<meta name="apple-mobile-web-app-title" content="Food Nearby">', false);

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame(['Food Nearby', '/dashboard', 'standalone'], [$manifest['name'], $manifest['start_url'], $manifest['display']]);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('app-icons/apple-touch-icon.png'));
    }

    public function test_the_tab_bar_and_form_pages(): void
    {
        $shop = Shop::factory()->create();

        $this->actingAs($shop->user)->get('/dashboard')
            ->assertSee('<body class="has-tabbar ">', false)
            ->assertSee('<nav class="tabbar" aria-label="Main">', false)
            ->assertSee('class="page-actions hide-on-phone"', false);

        // Three buttons on phones: Shops, Add, Map. Saved and Account are icons in the top bar.
        $page = $this->actingAs($shop->user)->get('/dashboard')->getContent();
        preg_match('~<nav class="tabbar".*?</nav>~s', $page, $tabbar);
        $this->assertSame(3, substr_count($tabbar[0], '<a '));
        $this->assertSame(['Shops', 'Add', 'Map'], array_values(array_filter(array_map('trim', explode("\n", strip_tags($tabbar[0]))))));
        $this->actingAs($shop->user)->get('/wishlist')
            ->assertSee('class="btn btn-light btn-sm saved-btn active"', false)
            ->assertSee('class="btn btn-light btn-sm account-btn"', false);

        // Add / Edit swap the tab bar for a Save bar on phones.
        $this->actingAs($shop->user)->get('/shops/create')->assertSee('<body class="has-tabbar form-page">', false);
        $this->actingAs($shop->user)->get("/shops/{$shop->id}/edit")->assertSee('<body class="has-tabbar form-page">', false);
    }

    public function test_phone_keyboards_dont_capitalise_the_name(): void
    {
        $this->get('/login')->assertSee('autocapitalize="none" autocorrect="off" spellcheck="false"', false);
        $this->get('/register')->assertSee('autocapitalize="none" autocorrect="off" spellcheck="false"', false);
    }
}

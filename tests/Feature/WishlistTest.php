<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WishlistTest extends TestCase
{
    use RefreshDatabase;

    /** @param iterable<Shop> $shops */
    private function folder(User $user, string $name, iterable $shops = []): Wishlist
    {
        $folder = Wishlist::factory()->for($user)->create(['name' => $name]);
        $folder->shops()->attach(collect($shops)->pluck('id'));

        return $folder;
    }

    // ---------- Folders ----------

    public function test_everyone_sees_the_same_list_of_folders_and_who_created_them(): void
    {
        $jack = User::factory()->create(['name' => 'Jack']);
        $ali = User::factory()->create(['name' => 'Ali']);
        $nasi = Shop::factory()->create(['name' => 'Nasi Kandar Pelita']);
        $this->folder($jack, 'Weekend makan', [$nasi]);
        $this->folder($ali, 'Supper list', [$nasi]);
        $this->folder($ali, 'KL brunch'); // empty folders are listed too

        // Newest first, one list, the same for everyone.
        $list = [
            'KL brunch', 'Created by Ali · 0 shops',
            'Supper list', 'Created by Ali · 1 shop', 'Nasi Kandar Pelita',
            'Weekend makan', 'Created by Jack · 1 shop', 'Nasi Kandar Pelita',
        ];
        foreach ([$jack, $ali, User::factory()->create()] as $viewer) {
            $this->actingAs($viewer)->get('/wishlist')
                ->assertOk()
                ->assertSee('Everyone\'s folders of shops to try. Only the person who created a folder can change it.', false)
                ->assertSeeInOrder($list);
        }
    }

    public function test_creating_a_folder(): void
    {
        $me = User::factory()->create();
        // The New folder box is folded behind the folder icon until asked for.
        $this->actingAs($me)->get('/wishlist')
            ->assertSee('No folders yet')
            ->assertSee('aria-label="New folder"', false)
            ->assertSee('data-new-folder-form hidden>', false);
        $this->actingAs($me)->get('/wishlist?new=1')->assertSee('data-new-folder-form>', false);
        $this->actingAs($me)->from('/wishlist')->followingRedirects()->post('/wishlist', ['name' => ''])
            ->assertSee('Give the folder a name.')
            ->assertSee('data-new-folder-form>', false);

        $response = $this->actingAs($me)->post('/wishlist', ['name' => '  Weekend    makan ']);

        $folder = $me->wishlists()->sole();
        $this->assertSame('Weekend makan', $folder->name);
        $response->assertRedirect(route('wishlists.add', $folder))
            ->assertSessionHas('status', 'Created Weekend makan. Tick the shops to add to it.');
    }

    public function test_folder_names_are_needed_short_and_not_repeated(): void
    {
        $me = User::factory()->create();
        $this->folder($me, 'Weekend makan');

        $this->actingAs($me)->post('/wishlist', ['name' => '   '])
            ->assertSessionHasErrors(['name' => 'Give the folder a name.']);
        $this->actingAs($me)->post('/wishlist', ['name' => str_repeat('a', 51)])
            ->assertSessionHasErrors(['name' => 'Folder names can be up to 50 characters.']);
        $this->actingAs($me)->post('/wishlist', ['name' => 'weekend MAKAN'])
            ->assertSessionHasErrors(['name' => 'You already have a folder called “weekend MAKAN”.']);
        $this->assertSame(1, $me->wishlists()->count());

        // Other people can use the same name.
        $other = User::factory()->create();
        $this->actingAs($other)->post('/wishlist', ['name' => 'Weekend makan'])->assertSessionHasNoErrors();
    }

    public function test_one_person_can_have_up_to_50_folders(): void
    {
        $me = User::factory()->create();
        Wishlist::factory()->count(Wishlist::MAX_PER_USER)->for($me)->create();

        $this->actingAs($me)->post('/wishlist', ['name' => 'One more'])
            ->assertSessionHasErrors(['name' => 'You can have up to 50 folders. Delete one to make room.']);
        $this->assertSame(Wishlist::MAX_PER_USER, $me->wishlists()->count());
    }

    public function test_renaming_a_folder(): void
    {
        $me = User::factory()->create();
        $folder = $this->folder($me, 'Weekend makan');
        $this->folder($me, 'Penang trip');

        $this->actingAs($me)->put("/wishlist/{$folder->id}", ['name' => 'penang TRIP'])
            ->assertSessionHasErrors(['name' => 'You already have a folder called “penang TRIP”.']);

        // Changing only the capitals of its own name is fine.
        $this->actingAs($me)->put("/wishlist/{$folder->id}", ['name' => 'Weekend Makan'])
            ->assertRedirect(route('wishlists.show', $folder))
            ->assertSessionHas('status', 'Renamed to Weekend Makan.');
        $this->assertSame('Weekend Makan', $folder->fresh()->name);
    }

    public function test_deleting_a_folder_keeps_its_shops(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create();
        $folder = $this->folder($me, 'Weekend makan', [$shop]);

        $this->actingAs($me)->delete("/wishlist/{$folder->id}")
            ->assertRedirect(route('wishlists.index'))
            ->assertSessionHas('status', 'Deleted Weekend makan. Its shops are still on the map.');

        $this->assertModelMissing($folder);
        $this->assertModelExists($shop);
        $this->assertDatabaseCount('shop_wishlist', 0);
    }

    public function test_other_peoples_folders_can_be_seen_but_not_changed(): void
    {
        $shop = Shop::factory()->create(['name' => 'Wong Ah Wah']);
        $folder = $this->folder(User::factory()->create(['name' => 'Ali']), 'Supper list', [$shop]);
        $me = User::factory()->create();

        $this->actingAs($me)->get("/wishlist/{$folder->id}")
            ->assertOk()
            ->assertSee('Supper list')
            ->assertSeeText('1 shop · created by Ali')
            ->assertSee('Wong Ah Wah')
            ->assertSee('data-save data-shop="'.$shop->id.'"', false) // you can still save its shops to your own folders
            ->assertDontSee('Add shops')
            ->assertDontSee('Rename')
            ->assertDontSee('Delete folder')
            ->assertDontSee('remove-from-folder');

        $this->actingAs($me)->get("/wishlist/{$folder->id}/add")->assertForbidden();
        $this->actingAs($me)->put("/wishlist/{$folder->id}", ['name' => 'Mine now'])->assertForbidden();
        $this->actingAs($me)->delete("/wishlist/{$folder->id}")->assertForbidden();
        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", ['had' => (string) $shop->id])->assertForbidden();
        $this->actingAs($me)->delete("/wishlist/{$folder->id}/shops/{$shop->id}")->assertForbidden();

        $this->assertSame('Supper list', $folder->fresh()->name);
        $this->assertSame(1, $folder->shops()->count());

        // Its owner gets the controls.
        $this->actingAs($folder->user)->get("/wishlist/{$folder->id}")
            ->assertSeeText('1 shop · created by Ali')
            ->assertSee('Add shops')
            ->assertSee('Rename')
            ->assertSee('remove-from-folder');
    }

    public function test_a_folder_that_was_deleted_says_so(): void
    {
        $this->actingAs(User::factory()->create())->get('/wishlist/999')
            ->assertRedirect(route('wishlists.index'))
            ->assertSessionHas('error', 'That folder no longer exists. It may have been deleted.');
    }

    public function test_the_folder_page_lists_its_shops_newest_first(): void
    {
        $me = User::factory()->create();
        $older = Shop::factory()->create(['name' => 'Older Shop']);
        $newer = Shop::factory()->create(['name' => 'Newer Shop']);
        $folder = $this->folder($me, 'Weekend makan', [$older]);
        $this->travel(1)->minutes();
        $folder->shops()->attach($newer);

        $this->actingAs($me)->get("/wishlist/{$folder->id}")
            ->assertOk()
            ->assertSeeText('2 shops · created by '.$me->name)
            ->assertSeeInOrder(['Newer Shop', 'Older Shop'])
            ->assertSee('href="'.route('wishlists.add', $folder).'"', false)
            ->assertSee('action="'.route('wishlists.shops.destroy', [$folder, $older]).'"', false)
            ->assertSee('class="save-btn saved"', false);

        // Even on your own shop's card, a folder offers Remove, not Edit or Delete.
        $mine = Shop::factory()->for($me)->create(['name' => 'My Own Shop']);
        $folder->shops()->attach($mine);
        $this->actingAs($me)->get("/wishlist/{$folder->id}")
            ->assertSee('My Own Shop')
            ->assertDontSee('aria-label="Delete My Own Shop"', false)
            ->assertDontSee('aria-label="Edit My Own Shop"', false);
        $this->actingAs($me)->get('/dashboard')->assertSee('aria-label="Delete My Own Shop"', false);
    }

    public function test_taking_a_shop_out_of_a_folder(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Wong Ah Wah']);
        $folder = $this->folder($me, 'Weekend makan', [$shop]);

        $this->actingAs($me)->from("/wishlist/{$folder->id}")->delete("/wishlist/{$folder->id}/shops/{$shop->id}")
            ->assertRedirect("/wishlist/{$folder->id}")
            ->assertSessionHas('status', 'Removed Wong Ah Wah from Weekend makan.');

        $this->assertSame(0, $folder->shops()->count());
        $this->assertModelExists($shop);
    }

    // ---------- Add shops: the folder's picker ----------

    public function test_the_picker_lists_every_shop_with_the_folders_ticked(): void
    {
        $me = User::factory()->create();
        $in = Shop::factory()->create(['name' => 'Aki Pancake', 'area' => 'SS2', 'state' => 'Selangor']);
        $out = Shop::factory()->create(['name' => 'Wong Ah Wah']);
        $folder = $this->folder($me, 'Weekend makan', [$in]);

        $this->actingAs($me)->get("/wishlist/{$folder->id}/add")
            ->assertOk()
            ->assertSee('Add shops to “Weekend makan”', false)
            ->assertSee('<body class="has-tabbar form-page">', false)
            ->assertSee('name="had" value="'.$in->id.'"', false)
            ->assertSee('name="shops[]" value="'.$in->id.'" checked', false)
            ->assertSee('name="shops[]" value="'.$out->id.'"', false)
            ->assertDontSee('name="shops[]" value="'.$out->id.'" checked', false)
            ->assertSee('SS2, Selangor')
            ->assertSee('(1 ticked)');
    }

    public function test_saving_the_picker_adds_and_removes_shops(): void
    {
        $me = User::factory()->create();
        [$a, $b, $c] = Shop::factory()->count(3)->create();
        $folder = $this->folder($me, 'Weekend makan', [$a]);

        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", [
            'had' => (string) $a->id,
            'shops' => [$b->id, $c->id],
        ])
            ->assertRedirect(route('wishlists.show', $folder))
            ->assertSessionHas('status', 'Added 2 shops to Weekend makan and removed 1 shop.');
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $folder->shops()->pluck('shops.id')->all());

        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", ['had' => "{$b->id},{$c->id}", 'shops' => [$b->id, $c->id]])
            ->assertSessionHas('status', 'No changes to Weekend makan.');
        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", ['had' => "{$b->id},{$c->id}"])
            ->assertSessionHas('status', 'Removed 2 shops from Weekend makan.');
        $this->assertSame(0, $folder->shops()->count());
    }

    public function test_the_picker_only_applies_what_was_changed_on_it(): void
    {
        $me = User::factory()->create();
        [$ticked, $savedElsewhere, $removedElsewhere] = Shop::factory()->count(3)->create();
        // When the picker opened, the folder held $removedElsewhere ("had").
        // Meanwhile another tab saved $savedElsewhere and removed $removedElsewhere.
        $folder = $this->folder($me, 'Weekend makan', [$savedElsewhere]);

        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", [
            'had' => (string) $removedElsewhere->id,
            'shops' => [$ticked->id, $removedElsewhere->id], // left ticked, untouched
        ])->assertSessionHas('status', 'Added 1 shop to Weekend makan.');

        // The tick was added; the other tab's changes were kept.
        $this->assertEqualsCanonicalizing([$ticked->id, $savedElsewhere->id], $folder->shops()->pluck('shops.id')->all());
    }

    public function test_the_picker_skips_shops_deleted_meanwhile_and_is_only_for_the_owner(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create();
        $gone = Shop::factory()->create();
        $folder = $this->folder($me, 'Weekend makan');
        $goneId = $gone->id;
        $gone->delete();

        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", ['had' => '', 'shops' => [$shop->id, $goneId]])
            ->assertSessionHas('status', 'Added 1 shop to Weekend makan.');

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get("/wishlist/{$folder->id}/add")->assertForbidden();
        $this->actingAs($stranger)->put("/wishlist/{$folder->id}/shops", ['had' => (string) $shop->id])->assertForbidden();
        $this->assertSame(1, $folder->shops()->count());
    }

    public function test_the_picker_respects_the_folder_size_limit(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $shops = Shop::factory()->count(Wishlist::MAX_SHOPS)->recycle($owner)->create();
        $folder = $this->folder($me, 'Everything', $shops);
        $oneMore = Shop::factory()->recycle($owner)->create();

        $this->actingAs($me)->from("/wishlist/{$folder->id}/add")->put("/wishlist/{$folder->id}/shops", [
            'had' => '',
            'shops' => [$oneMore->id],
        ])->assertSessionHasErrors(['shops' => 'A folder can hold up to 500 shops. Untick some to make room.']);
        $this->assertSame(Wishlist::MAX_SHOPS, $folder->shops()->count());
    }

    public function test_the_picker_says_when_there_are_no_shops(): void
    {
        $me = User::factory()->create();
        $folder = $this->folder($me, 'Weekend makan');

        $this->actingAs($me)->get("/wishlist/{$folder->id}/add")
            ->assertSee('There are no shops yet.')
            ->assertSee('href="'.route('shops.create').'"', false);
    }

    // ---------- The Save pop-up ----------

    public function test_the_save_pop_up_lists_your_folders(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Aki Pancake']);
        $weekend = $this->folder($me, 'Weekend makan', [$shop, Shop::factory()->create()]);
        $penang = $this->folder($me, 'Penang trip');
        $this->folder(User::factory()->create(), 'Not mine', [$shop]);

        $this->actingAs($me)->getJson("/shops/{$shop->id}/save")
            ->assertOk()
            ->assertExactJson([
                'shop' => ['id' => $shop->id, 'name' => 'Aki Pancake'],
                'folders' => [
                    ['id' => $penang->id, 'name' => 'Penang trip', 'count' => 0, 'has' => false],
                    ['id' => $weekend->id, 'name' => 'Weekend makan', 'count' => 2, 'has' => true],
                ],
            ]);
    }

    public function test_ticking_and_unticking_a_folder(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Aki Pancake']);
        $folder = $this->folder($me, 'Weekend makan');

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['wishlists' => [$folder->id]])
            ->assertOk()
            ->assertJson([
                'message' => 'Saved Aki Pancake to Weekend makan.',
                'saved' => true,
                'folders' => [['id' => $folder->id, 'count' => 1, 'has' => true]],
            ]);
        $this->assertTrue($folder->shops()->whereKey($shop->id)->exists());

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['had' => [$folder->id], 'wishlists' => []])
            ->assertOk()
            ->assertJson(['message' => 'Removed Aki Pancake from Weekend makan.', 'saved' => false]);
        $this->assertSame(0, $folder->shops()->count());
    }

    public function test_a_change_leaves_the_other_folders_alone(): void
    {
        // E.g. the shop was saved to "Penang trip" in another tab while this
        // pop-up was open: ticking "Weekend makan" here mustn't undo that.
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Aki Pancake']);
        $weekend = $this->folder($me, 'Weekend makan');
        $penang = $this->folder($me, 'Penang trip', [$shop]);

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['wishlists' => [$weekend->id]])
            ->assertJson(['message' => 'Saved Aki Pancake to Weekend makan.', 'saved' => true]);

        $this->assertEqualsCanonicalizing([$weekend->id, $penang->id], $shop->wishlists()->pluck('wishlists.id')->all());
    }

    public function test_saving_to_a_new_folder(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Aki Pancake']);
        $this->folder($me, 'Weekend makan');

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['new_folder' => ' Penang   trip '])
            ->assertOk()
            ->assertJson(['message' => 'Saved Aki Pancake to Penang trip.', 'saved' => true]);

        $folder = $me->wishlists()->where('name', 'Penang trip')->sole();
        $this->assertTrue($folder->shops()->whereKey($shop->id)->exists());

        // A name you already use, in any capitals, saves into that folder.
        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['new_folder' => 'WEEKEND makan'])
            ->assertOk()
            ->assertJson(['message' => 'Saved Aki Pancake to Weekend makan.', 'saved' => true]);
        $this->assertSame(2, $me->wishlists()->count());
        $this->assertEqualsCanonicalizing(['Penang trip', 'Weekend makan'], $shop->wishlists()->pluck('name')->all());
    }

    public function test_shops_can_only_be_saved_to_your_own_folders(): void
    {
        $shop = Shop::factory()->create();
        $theirs = $this->folder(User::factory()->create(), 'Not mine');
        $me = User::factory()->create();

        $this->actingAs($me)
            ->putJson("/shops/{$shop->id}/save", ['wishlists' => [$theirs->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['wishlists' => 'You can only save to your own folders.']);
        $this->assertSame(0, $theirs->shops()->count());

        // The pop-up lists only your folders.
        $this->actingAs($me)->getJson("/shops/{$shop->id}/save")->assertExactJson([
            'shop' => ['id' => $shop->id, 'name' => $shop->name],
            'folders' => [],
        ]);

        $gone = $this->folder($me, 'Gone soon');
        $goneId = $gone->id;
        $gone->delete();
        $this->actingAs($me)
            ->putJson("/shops/{$shop->id}/save", ['wishlists' => [$goneId]])
            ->assertJsonValidationErrors(['wishlists' => 'That folder no longer exists. It may have been deleted.']);
    }

    public function test_a_full_folder_takes_no_more(): void
    {
        $me = User::factory()->create();
        $owner = User::factory()->create();
        $shops = Shop::factory()->count(Wishlist::MAX_SHOPS)->recycle($owner)->create();
        $folder = $this->folder($me, 'Everything', $shops);
        $oneMore = Shop::factory()->recycle($owner)->create();

        $this->actingAs($me)->putJson("/shops/{$oneMore->id}/save", ['wishlists' => [$folder->id]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['wishlists' => '“Everything” is full (500 shops). Remove some to make room.']);

        // Taking a shop out still works.
        $this->actingAs($me)->putJson("/shops/{$shops[0]->id}/save", ['had' => [$folder->id], 'wishlists' => []])
            ->assertOk();
    }

    public function test_a_shop_that_was_deleted_says_so(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->putJson('/shops/999/save', ['new_folder' => 'Weekend makan'])
            ->assertNotFound()
            ->assertExactJson(['message' => 'That shop no longer exists. It may have been deleted.']);
        $this->actingAs($me)->get('/shops/999/save')
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error', 'That shop no longer exists. It may have been deleted.');

        $folder = $this->folder($me, 'Weekend makan');
        $this->actingAs($me)->from("/wishlist/{$folder->id}")->delete("/wishlist/{$folder->id}/shops/999")
            ->assertRedirect("/wishlist/{$folder->id}")
            ->assertSessionHas('error', 'That shop no longer exists. It may have been deleted.');

        $this->assertSame(0, $me->wishlists()->where('name', '!=', 'Weekend makan')->count());
    }

    public function test_deleting_a_shop_takes_it_out_of_every_folder(): void
    {
        $shop = Shop::factory()->create();
        $folder = $this->folder(User::factory()->create(), 'Weekend makan', [$shop]);

        $this->actingAs($shop->user)->delete("/shops/{$shop->id}")->assertRedirect();

        $this->assertModelExists($folder);
        $this->assertSame(0, $folder->shops()->count());
    }

    // ---------- Without JavaScript: the Save page ----------

    public function test_the_save_page_works_without_javascript(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Aki Pancake']);
        $weekend = $this->folder($me, 'Weekend makan', [$shop]);
        $penang = $this->folder($me, 'Penang trip');
        $back = url('/dashboard?q=pancake');

        $this->actingAs($me)->get("/shops/{$shop->id}/save?return=".urlencode($back))
            ->assertOk()
            ->assertSee('Save “Aki Pancake”', false)
            ->assertSee('name="had[]" value="'.$weekend->id.'"', false)
            ->assertDontSee('name="had[]" value="'.$penang->id.'"', false)
            ->assertSee('name="wishlists[]" value="'.$weekend->id.'" checked', false)
            ->assertSee('name="wishlists[]" value="'.$penang->id.'"', false)
            ->assertSee('value="'.e($back).'"', false);

        // Move it from Weekend makan to Penang trip, and into a new folder.
        $this->actingAs($me)->put("/shops/{$shop->id}/save", [
            'had' => [$weekend->id],
            'wishlists' => [$penang->id],
            'new_folder' => 'Supper',
            'return' => $back,
        ])
            ->assertRedirect($back)
            ->assertSessionHas('status', 'Saved Aki Pancake to Penang trip and Supper and removed it from Weekend makan.');

        $this->assertEqualsCanonicalizing(['Penang trip', 'Supper'], $shop->wishlists()->pluck('name')->all());
    }

    public function test_the_save_page_only_goes_back_to_this_site(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create();
        $folder = $this->folder($me, 'Weekend makan');

        foreach (['https://evil.example/', '//evil.example/x', 'javascript:alert(1)', url('/').'.evil.example/'] as $return) {
            $this->actingAs($me)->put("/shops/{$shop->id}/save", [
                'wishlists' => [$folder->id], 'return' => $return,
            ])->assertRedirect(route('shops.show', $shop));
        }
    }

    public function test_the_save_page_asks_for_a_folder_when_nothing_is_ticked(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create();
        $folder = $this->folder($me, 'Weekend makan');

        $this->actingAs($me)->from("/shops/{$shop->id}/save")
            ->put("/shops/{$shop->id}/save", [])
            ->assertRedirect("/shops/{$shop->id}/save")
            ->assertSessionHasErrors(['wishlists' => 'Tick a folder, or name a new one.']);
    }

    // ---------- Bookmarks across the app ----------

    public function test_bookmarks_show_which_shops_you_saved(): void
    {
        $me = User::factory()->create();
        $saved = Shop::factory()->create(['name' => 'Saved Shop']);
        $other = Shop::factory()->create(['name' => 'Other Shop']);
        $this->folder($me, 'Weekend makan', [$saved]);

        $dashboard = $this->actingAs($me)->get('/dashboard')->assertOk();
        $dashboard->assertSee('aria-label="Saved Shop is saved. Change folders"', false)
            ->assertSee('aria-label="Save Other Shop to your wishlist"', false)
            ->assertSee('data-url="'.route('shops.save', $saved).'"', false);

        $pins = collect($this->actingAs($me)->get('/map')->viewData('shops'))->keyBy('id');
        $this->assertTrue($pins[$saved->id]['saved']);
        $this->assertFalse($pins[$other->id]['saved']);
        $this->assertSame(route('shops.save', $other), $pins[$other->id]['saveUrl']);

        $this->actingAs($me)->get("/shops/{$saved->id}")->assertSee('<span class="save-text">Saved</span>', false);

        // Someone else's saves don't fill your bookmarks.
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertDontSee('is saved. Change folders');
    }

    public function test_the_wishlist_tab_and_save_pop_up_are_on_every_page(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->get('/dashboard')
            ->assertSee('<dialog class="sheet save-sheet" id="save-sheet"', false)
            ->assertSee('js/save.js', false)
            ->assertSee('js/cards.js', false) // "Show more" on folder pages too
            ->assertSee('href="'.route('wishlists.index').'"', false);

        $this->actingAs($me)->get('/wishlist')->assertSee('<a href="'.route('wishlists.index').'" class="active">', false);
    }

    public function test_wishlist_changes_dont_use_up_other_rate_limits(): void
    {
        // Laravel counts every unnamed limit for a signed-in person together, so
        // each one needs its own name (the third value, as in throttle:6,1,password).
        $limits = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('auth', $route->gatherMiddleware(), true))
            ->flatMap(fn ($route) => $route->gatherMiddleware())
            ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'throttle:'))
            ->unique()
            ->mapWithKeys(fn ($middleware) => [$middleware => explode(',', $middleware)[2] ?? null]);
        $this->assertCount(3, $limits); // shop links, wishlist, password
        $this->assertNotContains(null, $limits->all(), 'A rate limit has no name: '.$limits->search(null));
        $this->assertSame($limits->count(), $limits->unique()->count(), 'Two rate limits share a name.');

        $me = User::factory()->create(['password' => 'old-secret']);
        for ($i = 1; $i <= 7; $i++) {
            $this->actingAs($me)->post('/wishlist', ['name' => "Folder {$i}"])->assertRedirect();
        }

        // The password change (6 a minute) still has all its tries.
        $this->actingAs($me)->from('/account')->put('/account/password', [
            'current_password' => 'old-secret', 'password' => 'new-secret', 'password_confirmation' => 'new-secret',
        ])->assertSessionHasNoErrors();
    }

    // ---------- Fixes from the review ----------

    public function test_folder_names_differ_by_emoji_and_accents_but_not_capitals(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Jalan Alor Satay']);
        $this->folder($me, 'Must try 🍜');

        $this->actingAs($me)->post('/wishlist', ['name' => 'Must try 🍰'])->assertSessionHasNoErrors();
        $this->actingAs($me)->post('/wishlist', ['name' => 'Café'])->assertSessionHasNoErrors();
        $this->actingAs($me)->post('/wishlist', ['name' => 'Cafe'])->assertSessionHasNoErrors();
        $this->actingAs($me)->post('/wishlist', ['name' => 'MUST TRY 🍜'])
            ->assertSessionHasErrors(['name' => 'You already have a folder called “MUST TRY 🍜”.']);

        // The pop-up's Create makes "Must try 🍣" rather than saving into "Must try 🍜".
        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['new_folder' => 'Must try 🍣'])
            ->assertJson(['message' => 'Saved Jalan Alor Satay to Must try 🍣.']);
        $this->assertSame(['Cafe', 'Café', 'Must try 🍜', 'Must try 🍣', 'Must try 🍰'], $me->wishlists()->pluck('name')->sort()->values()->all());
        // Looked up by name_key: on TiDB the name column itself treats all emoji as equal.
        $this->assertSame('Must try 🍣', Wishlist::where('name_key', 'must try 🍣')->value('name'));
    }

    public function test_folder_tiles_preview_the_three_newest_shops(): void
    {
        $me = User::factory()->create();
        $folder = $this->folder($me, 'Weekend makan');
        foreach (['Village Park', 'Hokkien Mee', 'Jalan Alor Satay', 'Wong Ah Wah', 'Aki Pancake'] as $name) {
            $folder->shops()->attach(Shop::factory()->create(['name' => $name]));
            $this->travel(1)->minutes();
        }
        $this->folder($me, 'Just one', [Shop::factory()->create(['name' => 'Nasi Kandar Pelita'])]);

        $this->actingAs($me)->get('/wishlist')
            ->assertSee('Aki Pancake, Wong Ah Wah, Jalan Alor Satay…')
            ->assertDontSee('Village Park')
            ->assertSee('Nasi Kandar Pelita</small>', false); // one shop: no "…"
    }

    public function test_the_save_page_only_applies_what_was_changed_on_it(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Village Park']);
        $lunch = $this->folder($me, 'Lunch');
        // The page showed Dinner unticked; meanwhile another tab saved the shop there.
        $dinner = $this->folder($me, 'Dinner', [$shop]);

        $this->actingAs($me)->put("/shops/{$shop->id}/save", ['wishlists' => [$lunch->id]])
            ->assertSessionHas('status', 'Saved Village Park to Lunch.');

        $this->assertEqualsCanonicalizing([$lunch->id, $dinner->id], $shop->wishlists()->pluck('wishlists.id')->all());
    }

    public function test_pages_opened_before_the_change_still_save_correctly(): void
    {
        // Older pages send every folder shown ("folders") and the ticked ones.
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Village Park']);
        $a = $this->folder($me, 'A');
        $b = $this->folder($me, 'B', [$shop]);

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['folders' => [$a->id, $b->id], 'wishlists' => [$a->id]])
            ->assertJson(['message' => 'Saved Village Park to A and removed it from B.']);
        $this->assertSame([$a->id], $shop->wishlists()->pluck('wishlists.id')->all());
    }

    public function test_unticking_a_folder_that_no_longer_has_the_shop_is_fine(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Village Park']);
        $folder = $this->folder($me, 'Brunch'); // removed elsewhere already

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['had' => [$folder->id], 'wishlists' => []])
            ->assertOk()
            ->assertJson(['message' => 'Removed Village Park from Brunch.', 'saved' => false]);
    }

    public function test_odd_input_is_refused_without_an_error_page(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create();
        $folder = $this->folder($me, 'Lunch');

        $this->actingAs($me)->get("/shops/{$shop->id}/save?return[]=x")->assertOk();
        $this->actingAs($me)->put("/shops/{$shop->id}/save", ['wishlists' => [$folder->id], 'return' => ['x']])->assertRedirect();
        $this->actingAs($me)->put("/shops/{$shop->id}/save", ['wishlists' => [$folder->id], 'return' => "https://evil.example
X: y"])->assertRedirect(route('shops.show', $shop));
        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['new_folder' => ['x']])->assertUnprocessable();
        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['wishlists' => ['x', [1], $folder->id]])->assertOk();
        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['wishlists' => range(1, 5000)])->assertUnprocessable();
        $this->actingAs($me)->post('/wishlist', ['name' => ['x']])->assertSessionHasErrors(['name' => 'Give the folder a name.']);
        $this->actingAs($me)->put("/wishlist/{$folder->id}/shops", ['shops' => range(1, 600)])
            ->assertSessionHasErrors(['shops' => 'A folder can hold up to 500 shops. Untick some to make room.']);
        $this->actingAs($me)->get('/wishlist/not-a-number')->assertNotFound();
    }

    public function test_a_folder_can_be_called_zero(): void
    {
        $me = User::factory()->create();
        $shop = Shop::factory()->create(['name' => 'Village Park']);

        $this->actingAs($me)->putJson("/shops/{$shop->id}/save", ['new_folder' => '0'])
            ->assertOk()
            ->assertJson(['message' => 'Saved Village Park to 0.']);
    }

    public function test_saving_the_same_shop_twice_at_once_is_harmless(): void
    {
        $folder = $this->folder(User::factory()->create(), 'Lunch');
        $shop = Shop::factory()->create();

        Wishlist::attach([$folder->id], [$shop->id]);
        Wishlist::attach([$folder->id], [$shop->id]); // the second of two requests racing

        $this->assertSame(1, $folder->shops()->count());
    }

    public function test_pages_brought_back_with_back_can_ask_what_is_saved(): void
    {
        $me = User::factory()->create();
        $saved = Shop::factory()->create();
        Shop::factory()->create();
        $this->folder($me, 'Lunch', [$saved]);
        $this->folder(User::factory()->create(), 'Not mine', [Shop::factory()->create()]);

        $this->actingAs($me)->getJson('/wishlist/saved')->assertExactJson(['saved' => [$saved->id]]);
        $this->actingAs($me)->get('/dashboard')->assertSee('data-saved-url="'.route('wishlists.saved').'"', false);
    }

    public function test_renaming_works_without_javascript(): void
    {
        $me = User::factory()->create();
        $folder = $this->folder($me, 'Lunch', [Shop::factory()->create()]);

        $this->actingAs($me)->get("/wishlist/{$folder->id}")
            ->assertSee('href="'.route('wishlists.show', ['wishlist' => $folder, 'rename' => 1]).'"', false)
            ->assertSee('data-rename-form hidden>', false)
            ->assertSee('data-folder="'.$folder->id.'"', false);
        $this->actingAs($me)->get("/wishlist/{$folder->id}?rename=1")->assertSee('data-rename-form>', false);

        // Other people's view of the folder has no Rename and isn't changed by their saves.
        $this->actingAs(User::factory()->create())->get("/wishlist/{$folder->id}?rename=1")
            ->assertDontSee('data-rename-form', false)
            ->assertDontSee('data-folder=', false);
    }

    public function test_the_app_files_are_linked_with_their_version(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertSee(asset('js/save.js').'?v='.filemtime(public_path('js/save.js')), false)
            ->assertSee(asset('css/app.css').'?v='.filemtime(public_path('css/app.css')), false);
    }

    public function test_a_folder_shows_a_map_of_its_shops(): void
    {
        $me = User::factory()->create();
        $aki = Shop::factory()->for($me)->create(['name' => 'Aki Pancake', 'latitude' => 3.1189, 'longitude' => 101.6225]);
        $wong = Shop::factory()->create(['name' => 'Wong Ah Wah', 'latitude' => 3.1454762, 'longitude' => 101.7086234]);
        Shop::factory()->create(['name' => 'Not in the folder']);
        $folder = $this->folder($me, 'Weekend makan', [$aki, $wong]);

        $response = $this->actingAs($me)->get("/wishlist/{$folder->id}")
            ->assertOk()
            ->assertSee('class="map folder-map"', false)
            ->assertSee('aria-label="Map of the shops in Weekend makan"', false)
            ->assertSee('leaflet@1.9.4/dist/leaflet.js', false)
            ->assertSee('MalaysiaMap.folder(document.querySelector(\'.folder-map\')', false);

        $pins = collect($response->viewData('pins'))->keyBy('id');
        $this->assertEqualsCanonicalizing([$aki->id, $wong->id], $pins->keys()->all());
        $this->assertEquals(3.1189, $pins[$aki->id]['lat']);
        $this->assertTrue($pins[$aki->id]['saved']);
        $this->assertSame(route('shops.save', $aki), $pins[$aki->id]['saveUrl']);
        $this->assertSame(route('shops.edit', $aki), $pins[$aki->id]['editUrl']); // my shop
        $this->assertNull($pins[$wong->id]['editUrl']);

        // Someone else sees the same pins, with their own saved state.
        $pins = collect($this->actingAs(User::factory()->create())->get("/wishlist/{$folder->id}")->viewData('pins'))->keyBy('id');
        $this->assertFalse($pins[$aki->id]['saved']);
        $this->assertNull($pins[$aki->id]['editUrl']);

        // No shops, no map.
        $empty = $this->folder($me, 'Empty');
        $this->actingAs($me)->get("/wishlist/{$empty->id}")
            ->assertDontSee('folder-map', false)
            ->assertDontSee('leaflet.js', false);
    }
}

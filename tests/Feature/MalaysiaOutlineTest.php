<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MalaysiaOutlineTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_maps_fade_everything_outside_malaysia(): void
    {
        $user = User::factory()->create();
        $outline = 'data-outline="'.\App\Support\Asset::url('data/malaysia.geojson').'"';

        $this->actingAs($user)->get('/map')->assertSee($outline, false);
        $this->actingAs($user)->get('/shops/create')->assertSee($outline, false);
    }

    public function test_the_outline_covers_malaysia_and_nothing_else(): void
    {
        $feature = json_decode(file_get_contents(public_path('data/malaysia.geojson')), true);
        $this->assertSame('MultiPolygon', $feature['geometry']['type']);

        $inside = fn (float $lat, float $lng) => collect($feature['geometry']['coordinates'])
            ->contains(fn ($polygon) => $this->contains($polygon[0], $lat, $lng));

        // Places across Peninsular Malaysia, Sabah and Sarawak are inside. (The outline
        // generalises coastlines by a few km, which is why the map only fades when
        // zoomed out, so Sabah is checked at Ranau, inland.)
        foreach (['Kuala Lumpur' => [3.139, 101.687], 'George Town' => [5.414, 100.329], 'Johor Bahru' => [1.466, 103.758],
            'Ranau, Sabah' => [5.954, 116.664], 'Kuching' => [1.553, 110.359]] as $city => [$lat, $lng]) {
            $this->assertTrue($inside($lat, $lng), "$city should be inside the outline");
        }

        // Neighbours are outside.
        foreach (['Singapore' => [1.352, 103.820], 'Bangkok' => [13.756, 100.502], 'Pontianak' => [-0.026, 109.343]] as $city => [$lat, $lng]) {
            $this->assertFalse($inside($lat, $lng), "$city should be outside the outline");
        }
    }

    public function test_the_map_page_opens_on_the_states(): void
    {
        $this->actingAs(User::factory()->create())->get('/map')
            ->assertSee('data-states="'.\App\Support\Asset::url('data/malaysia-states.geojson').'"', false);
    }

    public function test_the_state_borders_have_every_state_with_its_pin_inside(): void
    {
        $states = json_decode(file_get_contents(public_path('data/malaysia-states.geojson')), true);

        // The same 16 names the app uses for a shop's state.
        $names = collect($states['features'])->pluck('properties.name')->sort()->values()->all();
        $this->assertSame(Shop::stateNames(), $names);

        foreach ($states['features'] as $feature) {
            [$lat, $lng] = $feature['properties']['pin'];
            $inside = collect($feature['geometry']['coordinates'])->contains(function ($polygon) use ($lat, $lng) {
                $holes = array_slice($polygon, 1);

                return $this->contains($polygon[0], $lat, $lng)
                    && ! collect($holes)->contains(fn ($hole) => $this->contains($hole, $lat, $lng));
            });
            $this->assertTrue($inside, $feature['properties']['name'].'’s pin should be inside it');
        }

        // Selangor has holes where Kuala Lumpur and Putrajaya are, so a tap there opens them.
        $selangor = collect($states['features'])->firstWhere('properties.name', 'Selangor');
        $this->assertGreaterThanOrEqual(2, collect($selangor['geometry']['coordinates'])->sum(fn ($polygon) => count($polygon) - 1));
    }

    /** Ray casting: is the point inside this [lng, lat] ring? */
    private function contains(array $ring, float $lat, float $lng): bool
    {
        $inside = false;
        for ($i = 0, $j = count($ring) - 1; $i < count($ring); $j = $i++) {
            [$xi, $yi] = $ring[$i];
            [$xj, $yj] = $ring[$j];
            if (($yi > $lat) !== ($yj > $lat) && $lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }
}

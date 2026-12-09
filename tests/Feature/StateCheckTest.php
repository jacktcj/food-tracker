<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\User;
use App\Support\MalaysiaStates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StateCheckTest extends TestCase
{
    use RefreshDatabase;

    /** Ground Eatery's real pin: Jalan Puteri 1/2, Bandar Puteri Puchong. */
    private const PUCHONG = ['3.0262458', '101.6158828'];

    private function form(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ground Eatery', 'address' => 'Jalan Puteri 1/2, Bandar Puteri, 47100 Puchong',
            'state' => 'Selangor', 'area' => 'Bandar Puteri Puchong',
            'latitude' => self::PUCHONG[0], 'longitude' => self::PUCHONG[1], 'form_token' => (string) Str::uuid(),
        ], $overrides);
    }

    public function test_which_state_a_point_is_in(): void
    {
        $this->assertSame('Selangor', MalaysiaStates::at(3.0262458, 101.6158828));   // Puchong
        $this->assertSame('Kuala Lumpur', MalaysiaStates::at(3.1455, 101.7085));     // Jalan Alor
        $this->assertSame('Putrajaya', MalaysiaStates::at(2.9264, 101.6964));
        $this->assertSame('Melaka', MalaysiaStates::at(2.2700, 102.2900));          // Ayer Keroh
        // A spot right on the coast can fall outside the simplified borders: then no
        // state is known and the check is skipped, rather than refusing the shop.
        $this->assertNull(MalaysiaStates::at(2.1896, 102.2501));                     // Melaka old town waterfront
        $this->assertSame('Sarawak', MalaysiaStates::at(1.5533, 110.3592));          // Kuching
        $this->assertNull(MalaysiaStates::at(1.3521, 103.8198));                     // Singapore
    }

    public function test_a_shop_pinned_in_another_state_is_refused(): void
    {
        // What happened to Ground Eatery: Melaka chosen, pin in Puchong.
        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->form(['state' => 'Melaka', 'area' => 'Melaka']))
            ->assertSessionHasErrors(['state' => 'The pin is in Selangor, but the state says Melaka. Choose Selangor, or move the pin.']);

        $this->assertSame(0, Shop::count());
    }

    public function test_the_right_state_is_accepted_and_editing_checks_too(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/shops', $this->form())->assertSessionHasNoErrors();

        $shop = Shop::sole();
        $this->actingAs($user)->put("/shops/{$shop->id}", $this->form(['state' => 'Melaka']))
            ->assertSessionHasErrors('state');
        $this->assertSame('Selangor', $shop->fresh()->state);
    }

    public function test_a_pin_just_across_a_border_is_accepted(): void
    {
        // A point in Selangor a few hundred metres outside Kuala Lumpur's border.
        $states = json_decode(file_get_contents(public_path('data/malaysia-states.geojson')), true);
        $kl = collect($states['features'])->firstWhere('properties.name', 'Kuala Lumpur')['geometry']['coordinates'][0][0];
        $near = null;
        foreach ($kl as [$lng, $lat]) {
            foreach ([[0.004, 0], [-0.004, 0], [0, 0.004], [0, -0.004]] as [$dx, $dy]) {
                if (MalaysiaStates::at($lat + $dy, $lng + $dx) === 'Selangor') {
                    $near = [$lat + $dy, $lng + $dx];
                    break 2;
                }
            }
        }
        $this->assertNotNull($near);
        $this->assertLessThan(1.5, MalaysiaStates::distanceKm('Kuala Lumpur', ...$near));

        $this->actingAs(User::factory()->create())
            ->post('/shops', $this->form(['state' => 'Kuala Lumpur', 'area' => 'Kepong', 'latitude' => (string) $near[0], 'longitude' => (string) $near[1]]))
            ->assertSessionHasNoErrors();
    }
}

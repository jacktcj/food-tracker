<?php

namespace Database\Factories;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shop>
 */
class ShopFactory extends Factory
{
    /**
     * Define the model's default state: somewhere around Kuala Lumpur.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->company().' Kopitiam',
            'description' => fake()->sentence(),
            'address' => fake()->streetAddress().', Kuala Lumpur',
            'state' => 'Kuala Lumpur',
            'area' => fake()->randomElement(['Bukit Bintang', 'Cheras', 'Kepong', 'Bangsar']),
            'latitude' => fake()->randomFloat(7, 3.05, 3.25),
            'longitude' => fake()->randomFloat(7, 101.6, 101.8),
        ];
    }
}

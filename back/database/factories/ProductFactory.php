<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => fn (): int => Business::create([
                'user_id' => User::factory()->create()->id,
                'name' => fake()->company(),
            ])->id,
            'name' => fake()->words(3, true),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####')),
            'price' => fake()->randomFloat(2, 50, 2500),
            'currency' => 'EGP',
            'stock_quantity' => fake()->numberBetween(1, 100),
            'variants' => [
                'sizes' => ['S', 'M', 'L'],
                'colors' => ['أسود', 'أبيض'],
            ],
            'description' => fake()->sentence(),
            'image_url' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    public function outOfStock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'stock_quantity' => 0,
        ]);
    }
}

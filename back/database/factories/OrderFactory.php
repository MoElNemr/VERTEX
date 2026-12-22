<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $qty = fake()->numberBetween(1, 3);
        $unitPrice = fake()->randomFloat(2, 100, 1000);

        return [
            'business_id' => fn (): int => Business::create([
                'user_id' => User::factory()->create()->id,
                'name' => fake()->company(),
            ])->id,
            'conversation_id' => null,
            'contact_id' => null,
            'customer_name' => fake()->name(),
            'customer_phone' => '01'.fake()->numerify('#########'),
            'governorate' => fake()->randomElement(['القاهرة', 'الجيزة', 'الإسكندرية', 'الدقهلية']),
            'address' => fake()->streetAddress(),
            'items' => [
                [
                    'name' => fake()->words(2, true),
                    'quantity' => $qty,
                    'price' => $unitPrice,
                ],
            ],
            'total_amount' => round($qty * $unitPrice, 2),
            'currency' => 'EGP',
            'status' => 'pending',
            'notes' => null,
            'source_platform' => fake()->randomElement(['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok']),
            'assigned_to' => null,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'pending',
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'confirmed',
        ]);
    }

    public function shipped(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'shipped',
        ]);
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'delivered',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'cancelled',
        ]);
    }
}

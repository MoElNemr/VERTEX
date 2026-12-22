<?php

namespace Database\Factories;

use App\Models\AddonPack;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AddonPack>
 */
class AddonPackFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = '+'.fake()->randomElement([500, 1000, 2000]).' AI Replies';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 9999),
            'type' => 'ai_quota',
            'quantity' => 500,
            'price' => 150.00,
            'is_active' => true,
        ];
    }

    public function aiQuota(int $quantity = 500, float $price = 150.00): static
    {
        return $this->state(fn (): array => [
            'name' => '+'.number_format($quantity).' AI Replies',
            'type' => 'ai_quota',
            'quantity' => $quantity,
            'price' => $price,
        ]);
    }

    public function messageQuota(int $quantity = 2000, float $price = 200.00): static
    {
        return $this->state(fn (): array => [
            'name' => '+'.number_format($quantity).' Regular Messages',
            'type' => 'message_quota',
            'quantity' => $quantity,
            'price' => $price,
        ]);
    }

    public function extraBusiness(int $quantity = 1, float $price = 250.00): static
    {
        return $this->state(fn (): array => [
            'name' => '+'.$quantity.' Extra Store Slot',
            'type' => 'extra_business',
            'quantity' => $quantity,
            'price' => $price,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}

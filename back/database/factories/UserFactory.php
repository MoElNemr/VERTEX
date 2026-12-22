<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if (! $user->subscriptions()->exists()) {
                $plan = Plan::first() ?? Plan::create([
                    'name' => 'Standard Unlimited',
                    'type' => 'standard',
                    'included_ai_credit_egp' => 50.00,
                    'price_monthly' => 29.00,
                    'price_yearly' => 290.00,
                    'is_active' => true,
                ]);

                $user->subscriptions()->create([
                    'plan_id' => $plan->id,
                    'status' => 'active',
                    'messages_limit' => $plan->monthly_message_quota,
                    'quota_resets_at' => now()->addMonth(),
                    'starts_at' => now(),
                    'ends_at' => now()->addMonth(),
                ]);
            }
        });
    }

    /**
     * Indicate that the user has no active subscription.
     */
    public function unpaid(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->subscriptions()->delete();
            $user->update(['wallet_balance' => 0, 'free_ai_balance' => 0]);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}

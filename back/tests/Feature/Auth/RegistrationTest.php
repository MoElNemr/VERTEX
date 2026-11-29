<?php

namespace Tests\Feature\Auth;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_plans_endpoint_can_be_fetched(): void
    {
        $response = $this->getJson('/api/v1/public/plans');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['plans']]);
    }

    public function test_new_users_can_register(): void
    {
        $plan = Plan::create([
            'name' => 'Standard Unlimited',
            'type' => 'standard',
            'price_monthly' => 0.00,
            'price_yearly' => 0.00,
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'plan_id' => $plan->id,
            'billing_cycle' => 'monthly',
        ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    'token',
                    'bootstrap' => ['auth', 'currentBusiness', 'businesses', 'subscription_state'],
                ],
            ]);

        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
    }
}

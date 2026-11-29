<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirm_password_requires_authentication(): void
    {
        $response = $this->postJson('/api/v1/auth/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertStatus(401);
    }

    public function test_password_can_be_confirmed(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-device', ['role:owner'])->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/v1/auth/confirm-password', [
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.confirmed', true);
    }

    public function test_password_is_not_confirmed_with_invalid_password(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-device', ['role:owner'])->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/v1/auth/confirm-password', [
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GuidePageAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_access_guide_endpoint(): void
    {
        $user = User::factory()->create();
        $business = Business::create(['name' => 'متجر الدليل', 'user_id' => $user->id]);
        Sanctum::actingAs($user, ['role:owner']);

        $response = $this->getJson('/api/v1/guide');

        $response->assertStatus(200)
            ->assertJsonStructure(['data' => ['business']])
            ->assertJsonPath('data.business.id', $business->id);
    }

    public function test_guest_receives_401_when_accessing_guide(): void
    {
        $response = $this->getJson('/api/v1/guide');

        $response->assertStatus(401);
    }
}

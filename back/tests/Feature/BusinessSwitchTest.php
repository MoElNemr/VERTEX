<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BusinessSwitchTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_switch_active_business(): void
    {
        $owner = User::factory()->create();
        Business::create(['user_id' => $owner->id, 'name' => 'Store One']);
        $business2 = Business::create(['user_id' => $owner->id, 'name' => 'Store Two']);

        Sanctum::actingAs($owner, ['role:owner']);

        $response = $this->postJson("/api/v1/businesses/{$business2->id}/switch");

        $response->assertOk()
            ->assertJsonPath('data.bootstrap.currentBusiness.id', $business2->id);
    }

    public function test_owner_cannot_switch_to_another_users_business(): void
    {
        $owner1 = User::factory()->create();
        $owner2 = User::factory()->create();
        $business1 = Business::create(['user_id' => $owner1->id, 'name' => 'Store One']);
        $business2 = Business::create(['user_id' => $owner2->id, 'name' => 'Other Store']);

        Sanctum::actingAs($owner1, ['role:owner']);

        $response = $this->withHeaders(['X-Business-Id' => $business1->id])
            ->postJson("/api/v1/businesses/{$business2->id}/switch");

        $response->assertStatus(403);
    }

    public function test_team_member_can_switch_to_assigned_business(): void
    {
        $owner = User::factory()->create();
        $business1 = Business::create(['user_id' => $owner->id, 'name' => 'Store One']);
        $business2 = Business::create(['user_id' => $owner->id, 'name' => 'Store Two']);

        $teamMember = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Omar',
            'email' => 'omar@test.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);

        $teamMember->businesses()->attach([$business1->id, $business2->id]);

        Sanctum::actingAs($teamMember, ['role:team']);

        $response = $this->withHeaders(['X-Business-Id' => $business1->id])
            ->postJson("/api/v1/businesses/{$business2->id}/switch");

        $response->assertOk()
            ->assertJsonPath('data.bootstrap.currentBusiness.id', $business2->id);
    }

    public function test_team_member_cannot_switch_to_unassigned_business(): void
    {
        $owner = User::factory()->create();
        $business1 = Business::create(['user_id' => $owner->id, 'name' => 'Store One']);
        $business2 = Business::create(['user_id' => $owner->id, 'name' => 'Store Two']);

        $teamMember = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent Omar',
            'email' => 'omar@test.com',
            'password' => Hash::make('password123'),
            'role' => 'agent',
            'is_active' => true,
        ]);

        $teamMember->businesses()->attach($business1->id);

        Sanctum::actingAs($teamMember, ['role:team']);

        $response = $this->postJson("/api/v1/businesses/{$business2->id}/switch");

        $response->assertStatus(403);
    }

    public function test_switching_updates_business_context_for_channels_endpoint(): void
    {
        $owner = User::factory()->create();
        $business1 = Business::create(['user_id' => $owner->id, 'name' => 'Store One']);
        $business2 = Business::create(['user_id' => $owner->id, 'name' => 'Store Two']);

        Sanctum::actingAs($owner, ['role:owner']);

        $switchResponse = $this->withHeaders(['X-Business-Id' => $business1->id])
            ->postJson("/api/v1/businesses/{$business2->id}/switch");

        $switchResponse->assertOk()
            ->assertJsonPath('data.bootstrap.currentBusiness.id', $business2->id);

        $this->withHeaders(['X-Business-Id' => $business2->id])
            ->getJson("/api/v1/businesses/{$business2->id}/channels")
            ->assertOk()
            ->assertJsonPath('data.business.id', $business2->id);
    }
}

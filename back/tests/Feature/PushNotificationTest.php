<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotificationJob;
use App\Models\Admin;
use App\Models\AppNotification;
use App\Models\Business;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\SystemSetting;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function generateEphemeralServiceAccount(): array
    {
        $config = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];

        $candidates = [
            dirname(PHP_BINARY).'/extras/ssl/openssl.cnf',
            '/etc/ssl/openssl.cnf',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                $config['config'] = $path;
                break;
            }
        }

        $keyPair = openssl_pkey_new($config);
        $this->assertNotFalse($keyPair, 'OpenSSL could not generate RSA key.');
        openssl_pkey_export($keyPair, $privateKeyPem, null, $config);

        return [
            'type' => 'service_account',
            'project_id' => 'vertex-test-project',
            'client_email' => 'firebase-adminsdk@vertex-test-project.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ];
    }

    public function test_device_token_registration_and_removal_for_user_and_team_member(): void
    {
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Push Store']);
        $agent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Agent One',
            'email' => 'agent.push@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $agent->businesses()->attach($business->id, ['role' => 'agent']);

        Sanctum::actingAs($owner, ['role:owner']);
        $this->postJson('/api/v1/notifications/devices', [
            'token' => 'fcm_owner_token_1',
            'platform' => 'android',
            'device_name' => 'Pixel 8',
        ])->assertOk()->assertJsonPath('data.device.platform', 'android');

        $this->assertDatabaseHas('device_tokens', [
            'token' => 'fcm_owner_token_1',
            'tokenable_type' => User::class,
            'tokenable_id' => $owner->id,
        ]);

        Sanctum::actingAs($agent, ['role:team']);
        $this->postJson('/api/v1/notifications/devices', [
            'token' => 'fcm_agent_token_1',
            'platform' => 'android',
            'device_name' => 'Galaxy S24',
        ])->assertOk();

        $this->assertDatabaseHas('device_tokens', [
            'token' => 'fcm_agent_token_1',
            'tokenable_type' => TeamMember::class,
            'tokenable_id' => $agent->id,
        ]);

        // Cross-actor delete guard: agent cannot delete owner's token
        $this->deleteJson('/api/v1/notifications/devices', ['token' => 'fcm_owner_token_1'])->assertOk();
        $this->assertDatabaseHas('device_tokens', ['token' => 'fcm_owner_token_1']);

        // Agent removes own token
        $this->deleteJson('/api/v1/notifications/devices', ['token' => 'fcm_agent_token_1'])->assertOk();
        $this->assertDatabaseMissing('device_tokens', ['token' => 'fcm_agent_token_1']);
    }

    public function test_role_isolation_on_conversation_notifications_notifies_only_assigned_agent(): void
    {
        Queue::fake([SendPushNotificationJob::class]);

        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Isolated Store']);

        $admin = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Store Admin',
            'email' => 'admin.iso@example.com',
            'password' => 'password123',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $supervisor = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Supervisor',
            'email' => 'sup.iso@example.com',
            'password' => 'password123',
            'role' => 'supervisor',
            'is_active' => true,
        ]);
        $assignedAgent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Assigned Agent',
            'email' => 'assigned.iso@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);
        $otherAgent = TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Other Agent',
            'email' => 'other.iso@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ]);

        foreach ([$admin, $supervisor, $assignedAgent, $otherAgent] as $m) {
            $m->businesses()->attach($business->id, ['role' => $m->role]);
        }

        $contact = Contact::create([
            'business_id' => $business->id,
            'platform' => 'whatsapp',
            'platform_sender_id' => '201011122233',
            'name' => 'عميل',
        ]);
        $conversation = Conversation::create([
            'business_id' => $business->id,
            'contact_id' => $contact->id,
            'platform' => 'whatsapp',
            'status' => 'open',
            'assigned_to' => $assignedAgent->id,
        ]);
        $message = $conversation->messages()->create([
            'sender_type' => 'contact',
            'body' => 'عاوز استفسر عن المنتج',
            'type' => 'text',
        ]);

        app(PushNotificationService::class)->notifyNewCustomerMessage($conversation, $message);

        // Owner + admin + supervisor + assignedAgent notified; otherAgent EXCLUDED
        $this->assertDatabaseHas('app_notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'type' => 'message',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'notifiable_type' => TeamMember::class,
            'notifiable_id' => $admin->id,
            'type' => 'message',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'notifiable_type' => TeamMember::class,
            'notifiable_id' => $supervisor->id,
            'type' => 'message',
        ]);
        $this->assertDatabaseHas('app_notifications', [
            'notifiable_type' => TeamMember::class,
            'notifiable_id' => $assignedAgent->id,
            'type' => 'message',
        ]);
        $this->assertDatabaseMissing('app_notifications', [
            'notifiable_type' => TeamMember::class,
            'notifiable_id' => $otherAgent->id,
            'type' => 'message',
        ]);

        Queue::assertPushed(SendPushNotificationJob::class, 1);
    }

    public function test_preferences_muting_and_stale_fcm_token_auto_cleanup(): void
    {
        Cache::flush();

        $sa = $this->generateEphemeralServiceAccount();
        SystemSetting::set('firebase_service_account_json', json_encode($sa), 'firebase');
        SystemSetting::set('firebase_push_enabled', true, 'firebase');

        $owner = User::factory()->create();
        Business::create(['user_id' => $owner->id, 'name' => 'FCM Store']);

        Sanctum::actingAs($owner, ['role:owner']);
        $this->postJson('/api/v1/notifications/devices', ['token' => 'tok_active_valid', 'platform' => 'android'])->assertOk();
        $this->postJson('/api/v1/notifications/devices', ['token' => 'tok_stale_unreg', 'platform' => 'android'])->assertOk();

        // Mute 'orders' channel
        $this->patchJson('/api/v1/notifications/preferences', [
            'orders' => false,
            'messages' => true,
        ])->assertOk()->assertJsonPath('data.preferences.orders', false);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake_oauth_token'], 200),
            'https://fcm.googleapis.com/v1/projects/vertex-test-project/messages:send' => function (Request $req) {
                $token = $req->data()['message']['token'] ?? '';
                if ($token === 'tok_stale_unreg') {
                    return Http::response([
                        'error' => [
                            'code' => 404,
                            'status' => 'NOT_FOUND',
                            'details' => [['errorCode' => 'UNREGISTERED']],
                        ],
                    ], 404);
                }

                return Http::response(['name' => 'projects/vertex-test-project/messages/123'], 200);
            },
        ]);

        $service = app(PushNotificationService::class);
        $descriptors = [['type' => User::class, 'id' => $owner->id]];

        // Muted channel sends zero FCM requests
        $service->deliverFcmToDescriptors($descriptors, 'order', 'New Order', 'Body', [], 'orders');
        Http::assertNothingSent();

        // Allowed channel sends to both tokens; stale token gets auto-deleted
        $service->deliverFcmToDescriptors($descriptors, 'message', 'New Msg', 'Hello', ['conversation_id' => 5], 'messages');
        Http::assertSentCount(3); // 1 OAuth + 2 FCM sends

        $this->assertDatabaseHas('device_tokens', ['token' => 'tok_active_valid']);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'tok_stale_unreg']);
    }

    public function test_in_app_notification_endpoints_read_and_mark_all_read_with_idor_guard(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        Business::create(['user_id' => $owner->id, 'name' => 'Store A']);
        Business::create(['user_id' => $other->id, 'name' => 'Store B']);

        $n1 = AppNotification::create([
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'type' => 'message',
            'title' => 'T1',
            'body' => 'B1',
        ]);
        AppNotification::create([
            'notifiable_type' => User::class,
            'notifiable_id' => $owner->id,
            'type' => 'order',
            'title' => 'T2',
            'body' => 'B2',
        ]);

        Sanctum::actingAs($other, ['role:owner']);
        $this->patchJson("/api/v1/notifications/{$n1->id}/read")->assertNotFound();

        Sanctum::actingAs($owner, ['role:owner']);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);

        $this->patchJson("/api/v1/notifications/{$n1->id}/read")
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $this->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_super_admin_firebase_settings_and_broadcast_authorization_and_dispatch(): void
    {
        Queue::fake([SendPushNotificationJob::class]);

        $admin = Admin::factory()->create();
        $owner = User::factory()->create();
        $business = Business::create(['user_id' => $owner->id, 'name' => 'Target Store']);
        TeamMember::create([
            'user_id' => $owner->id,
            'name' => 'Member',
            'email' => 'member.bc@example.com',
            'password' => 'password123',
            'role' => 'agent',
            'is_active' => true,
        ])->businesses()->attach($business->id, ['role' => 'agent']);

        // Non-admin forbidden
        Sanctum::actingAs($owner, ['role:owner']);
        $this->postJson('/api/v1/admin/notifications/broadcast', [
            'title' => 'Hack',
            'body' => 'Body',
            'target' => 'all',
        ])->assertForbidden();

        // Admin saves encrypted Firebase JSON (private_key never exposed in overview)
        $sa = $this->generateEphemeralServiceAccount();
        Sanctum::actingAs($admin, ['role:super_admin']);
        $this->postJson('/api/v1/admin/settings/firebase', [
            'service_account_json' => json_encode($sa),
            'enabled' => true,
        ])->assertOk()
            ->assertJsonPath('data.firebase.configured', true)
            ->assertJsonPath('data.firebase.project_id', 'vertex-test-project');

        $overview = $this->getJson('/api/v1/admin/overview')->assertOk()->json('data.appSettings.firebase');
        $this->assertTrue($overview['configured']);
        $this->assertArrayNotHasKey('private_key', $overview);

        // Broadcast to all (1 merchant user + 1 active team member = 2; Admin is isolated in admins table)
        $this->postJson('/api/v1/admin/notifications/broadcast', [
            'title' => 'تحديث هام',
            'body' => 'تم إطلاق ميزة الإشعارات!',
            'target' => 'all',
            'deep_link_route' => '/dashboard',
        ])->assertOk()
            ->assertJsonPath('data.recipients_count', 2);

        Queue::assertPushed(SendPushNotificationJob::class, function (SendPushNotificationJob $job): bool {
            return $job->type === 'broadcast'
                && $job->persistInApp === true
                && $job->androidChannelId === 'broadcasts'
                && count($job->recipients) === 2;
        });
    }
}

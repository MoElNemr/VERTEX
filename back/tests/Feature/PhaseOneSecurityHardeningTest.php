<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Services\AiService;
use App\Services\FawryService;
use App\Services\GoogleAuthService;
use App\Services\SuperAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhaseOneSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_system_settings_are_encrypted_at_rest_and_decrypted_on_read(): void
    {
        $secrets = [
            'groq_api_key' => 'gsk_test_secret_123456',
            'meta_app_secret' => 'meta_secret_abcdef7890',
            'tiktok_client_secret' => 'tiktok_secret_xyz1234',
            'google_client_secret' => 'google_secret_99887766',
            'fawry_security_key' => 'fawry_sec_key_55443322',
        ];

        foreach ($secrets as $key => $plain) {
            $this->assertTrue(SystemSetting::isSensitiveKey($key));

            SystemSetting::set($key, $plain, 'integrations');

            $raw = DB::table('system_settings')->where('key', $key)->value('value');

            $this->assertIsString($raw);
            $this->assertNotSame($plain, $raw);
            $this->assertSame($plain, Crypt::decryptString($raw));
            $this->assertSame($plain, SystemSetting::get($key));
        }

        // Empty strings remain unencrypted
        SystemSetting::set('groq_api_key', '', 'ai');
        $this->assertSame('', DB::table('system_settings')->where('key', 'groq_api_key')->value('value'));
        $this->assertSame('', SystemSetting::get('groq_api_key'));

        // Non-sensitive keys remain plaintext
        SystemSetting::set('groq_model', 'llama-3.3-70b-versatile', 'ai');
        $this->assertSame('llama-3.3-70b-versatile', DB::table('system_settings')->where('key', 'groq_model')->value('value'));
    }

    public function test_sensitive_system_settings_gracefully_fall_back_for_legacy_plaintext_rows(): void
    {
        foreach (SystemSetting::SENSITIVE_KEYS as $key) {
            $legacyPlain = 'legacy_plain_'.$key;

            DB::table('system_settings')->insert([
                'key' => $key,
                'value' => $legacyPlain,
                'group' => 'legacy',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->assertSame($legacyPlain, SystemSetting::get($key));
        }
    }

    public function test_super_admin_overview_masks_encrypted_secrets_and_never_exposes_plaintext(): void
    {
        SystemSetting::set('meta_app_secret', 'meta_live_secret_9001', 'meta');
        SystemSetting::set('tiktok_client_secret', 'tiktok_live_secret_9002', 'tiktok');
        SystemSetting::set('google_client_secret', 'google_live_secret_9003', 'google');
        SystemSetting::set('groq_api_key', 'gsk_live_secret_9004', 'ai');
        SystemSetting::set('fawry_security_key', 'fawry_live_secret_9005', 'fawry');

        $overview = app(SuperAdminService::class)->getOverviewData();
        $appSettings = $overview['appSettings'];

        $this->assertSame('', $appSettings['meta']['app_secret']);
        $this->assertTrue($appSettings['meta']['has_app_secret']);
        $this->assertSame('************9001', $appSettings['meta']['app_secret_preview']);

        $this->assertSame('', $appSettings['tiktok']['client_secret']);
        $this->assertTrue($appSettings['tiktok']['has_client_secret']);
        $this->assertSame('************9002', $appSettings['tiktok']['client_secret_preview']);

        $this->assertSame('', $appSettings['google']['client_secret']);
        $this->assertTrue($appSettings['google']['has_client_secret']);
        $this->assertSame('************9003', $appSettings['google']['client_secret_preview']);

        $this->assertSame('', $appSettings['groq']['api_key']);
        $this->assertTrue($appSettings['groq']['has_api_key']);
        $this->assertSame('************9004', $appSettings['groq']['api_key_preview']);

        $this->assertSame('', $appSettings['fawry']['security_key']);
        $this->assertTrue($appSettings['fawry']['has_security_key']);
        $this->assertSame('************9005', $appSettings['fawry']['security_key_preview']);
    }

    public function test_ai_service_resolves_groq_config_and_encrypted_setting(): void
    {
        Config::set('services.groq.url', 'https://custom.groq.test/openai/v1');
        Config::set('services.groq.key', 'gsk_from_config_123');
        SystemSetting::set('groq_enabled', '1', 'ai');

        Http::fake([
            'https://custom.groq.test/*' => Http::response([
                'choices' => [['message' => ['content' => 'ok-config']]],
            ], 200),
        ]);

        $service = new AiService;
        $reply = $service->callGroq([['role' => 'user', 'content' => 'hi']]);

        $this->assertSame('ok-config', $reply);
        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://custom.groq.test/openai/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer gsk_from_config_123');
        });

        SystemSetting::set('groq_api_key', 'gsk_from_encrypted_setting_456', 'ai');
        $service->callGroq([['role' => 'user', 'content' => 'hi again']]);

        Http::assertSent(function ($request): bool {
            return $request->hasHeader('Authorization', 'Bearer gsk_from_encrypted_setting_456');
        });
    }

    public function test_fawry_service_resolves_config_values_without_env_calls(): void
    {
        Config::set('services.fawry.env_mode', 'sandbox');
        Config::set('services.fawry.mode', 'sandbox');
        Config::set('services.fawry.merchant_code', 'MC_CONFIG_001');
        Config::set('services.fawry.security_key', 'SK_CONFIG_001');
        Config::set('services.fawry.merchant_wallet', 'MW_CONFIG_001');

        $config = app(FawryService::class)->getConfig();

        $this->assertSame('MC_CONFIG_001', $config['merchant_code']);
        $this->assertSame('SK_CONFIG_001', $config['security_key']);
        $this->assertSame('MW_CONFIG_001', $config['merchant_wallet']);
        $this->assertSame('sandbox', $config['mode']);

        Config::set('services.fawry.env_mode', null);
        Config::set('services.fawry.mode', 'live');

        $liveConfig = app(FawryService::class)->getConfig();
        $this->assertSame('live', $liveConfig['mode']);
    }

    public function test_google_auth_service_resolves_config_and_encrypted_settings(): void
    {
        Config::set('services.google.client_id', 'google_cfg_client_id');
        Config::set('services.google.client_secret', 'google_cfg_client_secret');
        Config::set('services.google.redirect_uri', 'https://app.vertex.test/auth/google/callback');

        $service = app(GoogleAuthService::class);

        $this->assertSame('google_cfg_client_id', $service->getClientId());
        $this->assertSame('google_cfg_client_secret', $service->getClientSecret());
        $this->assertSame('https://app.vertex.test/auth/google/callback', $service->getRedirectUri());

        Config::set('services.google.redirect_uri', null);
        $this->assertSame(url('/auth/google/callback'), $service->getRedirectUri());

        SystemSetting::set('google_client_id', 'google_db_client_id', 'google');
        SystemSetting::set('google_client_secret', 'google_db_client_secret', 'google');

        $this->assertSame('google_db_client_id', $service->getClientId());
        $this->assertSame('google_db_client_secret', $service->getClientSecret());
    }
}

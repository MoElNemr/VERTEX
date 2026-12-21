<?php

use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MetaOAuthController;
use App\Http\Controllers\TikTokOAuthController;
use App\Http\Controllers\Webhooks\FawryWebhookController;
use App\Http\Controllers\Webhooks\MetaWebhookController;
use App\Http\Controllers\Webhooks\TelegramWebhookController;
use App\Http\Controllers\Webhooks\TikTokWebhookController;
use App\Http\Controllers\Webhooks\WebhookSimulatorController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// API Health / Status Root
Route::get('/', function () {
    return response()->json([
        'app' => config('app.name', 'VERTEX'),
        'status' => 'ok',
    ]);
});

// Signed Email Verification Link (redirects to decoupled frontend)
Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// Signed Public Media Delivery (15-min TTL for external channel APIs & chat previews)
Route::get('/media/signed/{attachment}', [MediaController::class, 'signed'])
    ->middleware('signed')
    ->name('media.signed');

// Public OAuth Callbacks (Stateless Redis handoff to Web / Capacitor Deep Link)
Route::get('/auth/facebook/callback', [SocialAuthController::class, 'handleFacebookCallback'])->name('auth.facebook.callback');
Route::get('/auth/google/callback', [SocialAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
Route::get('/channels/meta/callback', [MetaOAuthController::class, 'handleCallback'])->name('meta.callback');
Route::get('/channels/tiktok/callback', [TikTokOAuthController::class, 'handleCallback'])->name('tiktok.callback');

// Subscription Public Return Callback
Route::get('/subscription/callback', [FawryWebhookController::class, 'callback'])->name('subscription.callback');

// Incoming Public Webhooks (Exempt from CSRF)
Route::post('/webhooks/fawry', [FawryWebhookController::class, 'handle'])->name('webhooks.fawry');
Route::post('/webhooks/telegram/{business}', [TelegramWebhookController::class, 'handle'])->name('webhooks.telegram');
Route::get('/webhooks/meta', [MetaWebhookController::class, 'verifyGlobal'])->name('webhooks.meta.global.verify');
Route::post('/webhooks/meta', [MetaWebhookController::class, 'handleGlobal'])->name('webhooks.meta.global');
Route::get('/webhooks/meta/{business}', [MetaWebhookController::class, 'verify'])->name('webhooks.meta.verify');
Route::post('/webhooks/meta/{business}', [MetaWebhookController::class, 'handle'])->name('webhooks.meta');
Route::post('/webhooks/whatsapp/{business}', [WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp');
Route::post('/webhooks/whatsapp/{business}/media', [WhatsAppWebhookController::class, 'ingestMedia'])->name('webhooks.whatsapp.media');
Route::post('/webhooks/tiktok', [TikTokWebhookController::class, 'handle'])->name('webhooks.tiktok');
Route::post('/webhooks/tiktok/{business}', [TikTokWebhookController::class, 'handle'])->name('webhooks.tiktok.business');

// Meta Data Deletion & Compliance (Exempt from CSRF)
Route::post('/meta/data-deletion', [MetaOAuthController::class, 'dataDeletion'])->name('meta.data-deletion');
Route::get('/meta/data-deletion-status/{code}', [MetaOAuthController::class, 'deletionStatus'])->name('meta.deletion-status');

// Webhook Testing & Simulation (Restricted to local and testing environments)
if (app()->environment('local', 'testing')) {
    Route::middleware(['auth:sanctum'])->prefix('webhooks/simulate')->group(function () {
        Route::post('/telegram/{business}', [WebhookSimulatorController::class, 'simulateTelegram'])->name('webhooks.simulate.telegram');
        Route::post('/facebook/{business}', [WebhookSimulatorController::class, 'simulateFacebook'])->name('webhooks.simulate.facebook');
        Route::post('/facebook-comment/{business}', [WebhookSimulatorController::class, 'simulateFacebookComment'])->name('webhooks.simulate.facebook-comment');
        Route::post('/instagram/{business}', [WebhookSimulatorController::class, 'simulateInstagram'])->name('webhooks.simulate.instagram');
        Route::post('/instagram-comment/{business}', [WebhookSimulatorController::class, 'simulateInstagramComment'])->name('webhooks.simulate.instagram-comment');
        Route::post('/whatsapp/{business}', [WebhookSimulatorController::class, 'simulateWhatsApp'])->name('webhooks.simulate.whatsapp');
    });
}

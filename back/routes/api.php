<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessController;
use App\Http\Controllers\Api\V1\ChannelController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\GuideController;
use App\Http\Controllers\Api\V1\InboxController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OAuthController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PublicController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\SuperAdminController;
use App\Http\Controllers\Api\V1\TeamMemberController;
use App\Http\Controllers\Api\V1\WalletController;
use App\Http\Controllers\MediaController;
use App\Http\Middleware\EnsureActiveApiActor;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// Sanctum-authenticated Reverb/Echo channel authorization (/api/broadcasting/auth)
Broadcast::routes([
    'middleware' => ['auth:sanctum', EnsureActiveApiActor::class],
]);

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    // Public routes (respect maintenance mode except Super Admin login)
    Route::middleware(['api_maintenance'])->group(function (): void {
        Route::get('/public/plans', [PublicController::class, 'plans'])->name('public.plans');

        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::post('/register', [AuthController::class, 'register'])->name('register');
            Route::post('/login', [AuthController::class, 'login'])->name('login');
            Route::post('/team/login', [AuthController::class, 'teamLogin'])->name('team.login');
            Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot-password');
            Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('reset-password');
            Route::get('/google/url', [OAuthController::class, 'googleUrl'])->name('google.url');
            Route::get('/facebook/url', [OAuthController::class, 'facebookUrl'])->name('facebook.url');
        });

        Route::post('/oauth/exchange', [OAuthController::class, 'exchange'])->name('oauth.exchange');
    });

    // Dedicated Super Admin login always bypasses maintenance mode
    Route::post('/auth/admin/login', [AuthController::class, 'adminLogin'])->name('auth.admin.login');

    // Authenticated Sanctum API routes
    Route::middleware(['auth:sanctum', 'api_maintenance', 'api_active_actor', 'api_business'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/email/verification-notification', [AuthController::class, 'sendVerificationEmail'])
            ->middleware('throttle:6,1')
            ->name('auth.verification.send');
        Route::post('/auth/confirm-password', [AuthController::class, 'confirmPassword'])->name('auth.confirm-password');
        Route::get('/bootstrap', [AuthController::class, 'bootstrap'])->name('bootstrap');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('password.update');

        // Owner-only endpoints (Merchant Users)
        Route::middleware(['api_owner'])->group(function (): void {
            Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
            Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

            Route::get('/businesses', [BusinessController::class, 'index'])->name('businesses.index');
            Route::post('/businesses', [BusinessController::class, 'store'])
                ->middleware('writable_subscription')
                ->name('businesses.store');

            Route::get('/subscription', [SubscriptionController::class, 'index'])->name('subscription.index');
            Route::get('/subscription/addon-packs', [SubscriptionController::class, 'addonPacks'])->name('subscription.addon-packs');
            Route::post('/subscription/checkout', [SubscriptionController::class, 'checkout'])->name('subscription.checkout');
            Route::post('/subscription/addon-checkout', [SubscriptionController::class, 'addonCheckout'])->name('subscription.addon-checkout');
            Route::get('/subscription/transactions/{reference}/status', [SubscriptionController::class, 'transactionStatus'])->name('subscription.transactions.status');
            Route::post('/subscription/simulate', [SubscriptionController::class, 'simulatePayment'])->name('subscription.simulate');

            Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
            Route::post('/wallet/topup-fawry', [WalletController::class, 'topupFawry'])->name('wallet.topup-fawry');
            Route::post('/wallet/topup-manual', [WalletController::class, 'topupManual'])->name('wallet.topup-manual');
            Route::get('/wallet/topup-requests/{topupRequest}/receipt', [WalletController::class, 'receipt'])->name('wallet.topup-requests.receipt');
        });

        // Shared Merchant & Team Member endpoints
        Route::post('/businesses/{business}/switch', [BusinessController::class, 'switch'])->name('businesses.switch');
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/guide', [GuideController::class, 'index'])->name('guide.index');

        // Push Notifications & In-App Notification Center (User & TeamMember)
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/devices', [NotificationController::class, 'registerDevice'])->name('notifications.devices.register');
        Route::delete('/notifications/devices', [NotificationController::class, 'unregisterDevice'])->name('notifications.devices.unregister');
        Route::patch('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id')->name('notifications.read');
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');

        // Channels & AI (Read)
        Route::get('/businesses/{business}/channels', [ChannelController::class, 'index'])->name('channels.index');
        Route::get('/businesses/{business}/channels/whatsapp/status', [ChannelController::class, 'checkWhatsAppStatus'])->name('channels.whatsapp.status');
        Route::get('/businesses/{business}/ai-settings', [ChannelController::class, 'showAiSettings'])->name('ai-settings.show');

        // Channels & AI (Write - requires active subscription)
        Route::middleware('writable_subscription')->group(function (): void {
            Route::post('/businesses/{business}/channels/meta/oauth-url', [OAuthController::class, 'metaChannelUrl'])->name('channels.meta.oauth-url');
            Route::post('/businesses/{business}/channels/tiktok/oauth-url', [OAuthController::class, 'tiktokChannelUrl'])->name('channels.tiktok.oauth-url');
            Route::post('/businesses/{business}/channels/telegram', [ChannelController::class, 'connectTelegram'])->name('channels.telegram.connect');
            Route::post('/businesses/{business}/channels/whatsapp/qr', [ChannelController::class, 'generateWhatsAppQr'])->name('channels.whatsapp.qr');
            Route::post('/businesses/{business}/channels/whatsapp/pairing-code', [ChannelController::class, 'requestWhatsAppPairingCode'])->name('channels.whatsapp.pairing-code');
            Route::post('/businesses/{business}/channels/comment-settings', [ChannelController::class, 'updateCommentSettings'])->name('channels.comment-settings.update');
            Route::post('/businesses/{business}/auto-reply-rules', [ChannelController::class, 'storeAutoReplyRule'])->name('auto-reply-rules.store');
            Route::put('/businesses/{business}/auto-reply-rules/{rule}', [ChannelController::class, 'updateAutoReplyRule'])->name('auto-reply-rules.update');
            Route::patch('/businesses/{business}/auto-reply-rules/{rule}/toggle', [ChannelController::class, 'toggleAutoReplyRule'])->name('auto-reply-rules.toggle');
            Route::delete('/businesses/{business}/auto-reply-rules/{rule}', [ChannelController::class, 'deleteAutoReplyRule'])->name('auto-reply-rules.destroy');
            Route::post('/businesses/{business}/channels/meta/persist', [ChannelController::class, 'persistMetaAsset'])->name('channels.meta.persist');
            Route::delete('/businesses/{business}/channels/meta/{channel}', [ChannelController::class, 'disconnect'])->name('channels.meta.disconnect');
            Route::delete('/businesses/{business}/channels/tiktok', [ChannelController::class, 'disconnect'])
                ->defaults('channel', 'tiktok')
                ->name('channels.tiktok.disconnect');
            Route::delete('/businesses/{business}/channels/{channel}', [ChannelController::class, 'disconnect'])->name('channels.disconnect');
            Route::post('/businesses/{business}/ai-settings', [ChannelController::class, 'updateAiSettings'])->name('ai-settings.update');
        });

        // Unified Inbox & Private Media
        Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
        Route::get('/inbox/{conversation}/messages', [InboxController::class, 'messages'])->name('inbox.messages');
        Route::patch('/inbox/{conversation}/status', [InboxController::class, 'updateStatus'])->name('inbox.status');
        Route::patch('/inbox/{conversation}/assign', [InboxController::class, 'assignAgent'])->name('inbox.assign');
        Route::post('/inbox/{conversation}/transfer', [InboxController::class, 'transfer'])->name('inbox.transfer');
        Route::get('/media/attachments/{attachment}', [MediaController::class, 'show'])->name('media.show');

        Route::middleware('writable_subscription')->group(function (): void {
            Route::post('/inbox/{conversation}/messages', [InboxController::class, 'sendMessage'])->name('inbox.send');
            Route::post('/inbox/{conversation}/messages/{message}/retry', [InboxController::class, 'retryMessage'])->name('inbox.retry');
            Route::post('/inbox/{conversation}/typing', [InboxController::class, 'typing'])->name('inbox.typing');
            Route::patch('/inbox/{conversation}/ai-toggle', [InboxController::class, 'toggleAi'])->name('inbox.ai-toggle');
            Route::patch('/inbox/{conversation}/resolve-escalation', [InboxController::class, 'resolveEscalation'])->name('inbox.resolve-escalation');
            Route::post('/inbox/{conversation}/ai-suggest', [InboxController::class, 'suggestReply'])->name('inbox.ai-suggest');
            Route::post('/inbox/{conversation}/summarize', [InboxController::class, 'summarize'])->name('inbox.summarize');
        });

        // Contacts
        Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/export', [ContactController::class, 'export'])->name('contacts.export');
        Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');

        Route::middleware('writable_subscription')->group(function (): void {
            Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
            Route::patch('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
        });

        // Product Catalog
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/{product}', [ProductController::class, 'show'])->name('products.show');

        Route::middleware('writable_subscription')->group(function (): void {
            Route::post('/products', [ProductController::class, 'store'])->name('products.store');
            Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::patch('/products/{product}/toggle-active', [ProductController::class, 'toggleActive'])->name('products.toggle-active');
            Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        });

        // Orders & AI Order Capture
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [OrderController::class, 'export'])->name('orders.export');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');

        Route::middleware('writable_subscription')->group(function (): void {
            Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
            Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
            Route::patch('/orders/webhook-settings', [OrderController::class, 'updateWebhookSettings'])->name('orders.webhook-settings');
        });

        // Team Management
        Route::get('/team', [TeamMemberController::class, 'index'])->name('team.index');
        Route::patch('/team/{teamMember}/toggle-status', [TeamMemberController::class, 'toggleStatus'])->name('team.toggle-status');
        Route::delete('/team/{teamMember}', [TeamMemberController::class, 'destroy'])->name('team.destroy');

        Route::middleware('writable_subscription')->group(function (): void {
            Route::post('/team', [TeamMemberController::class, 'store'])->name('team.store');
            Route::put('/team/{teamMember}', [TeamMemberController::class, 'update'])->name('team.update');
        });

        // Super Admin Command Center
        Route::middleware(['api_super_admin'])->prefix('admin')->name('admin.')->group(function (): void {
            // Legacy overview endpoint (kept for backward compatibility)
            Route::get('/overview', [SuperAdminController::class, 'overview'])->name('overview');

            // Page 1 — Overview
            Route::get('/dashboard', [SuperAdminController::class, 'dashboard'])->name('dashboard');

            // Page 2 — Tenants (Users & Businesses)
            Route::get('/users', [SuperAdminController::class, 'indexUsers'])->name('users.index');
            Route::post('/users', [SuperAdminController::class, 'storeUser'])->name('users.store');
            Route::put('/users/{user}', [SuperAdminController::class, 'updateUser'])->name('users.update');
            Route::delete('/users/{user}', [SuperAdminController::class, 'destroyUser'])->name('users.destroy');
            Route::post('/users/{user}/suspend', [SuperAdminController::class, 'suspendUser'])->name('users.suspend');
            Route::post('/users/{user}/force-logout', [SuperAdminController::class, 'forceLogoutUser'])->name('users.force-logout');
            Route::post('/users/{user}/assign-plan', [SuperAdminController::class, 'assignUserPlan'])->name('users.assign-plan');
            Route::patch('/users/{user}/subscription', [SuperAdminController::class, 'overrideUserSubscription'])->name('users.subscription.override');
            Route::post('/users/{user}/wallet-adjust', [SuperAdminController::class, 'adjustUserWallet'])->name('users.wallet-adjust');

            Route::get('/businesses', [SuperAdminController::class, 'indexBusinesses'])->name('businesses.index');
            Route::post('/businesses', [SuperAdminController::class, 'storeBusiness'])->name('businesses.store');
            Route::put('/businesses/{business}', [SuperAdminController::class, 'updateBusiness'])->name('businesses.update');
            Route::delete('/businesses/{business}', [SuperAdminController::class, 'destroyBusiness'])->name('businesses.destroy');
            Route::get('/businesses/{business}/team', [SuperAdminController::class, 'businessTeam'])->name('businesses.team');
            Route::post('/businesses/{business}/suspend', [SuperAdminController::class, 'suspendBusiness'])->name('businesses.suspend');
            Route::post('/businesses/{business}/impersonate', [SuperAdminController::class, 'impersonateBusiness'])->name('businesses.impersonate');
            Route::post('/businesses/{business}/ai-wallet', [SuperAdminController::class, 'adjustBusinessAiWallet'])->name('businesses.ai-wallet');

            // Page 3 — Finance & Subscriptions
            Route::get('/finance', [SuperAdminController::class, 'finance'])->name('finance');
            Route::post('/plans', [SuperAdminController::class, 'storePlan'])->name('plans.store');
            Route::put('/plans/{plan}', [SuperAdminController::class, 'updatePlan'])->name('plans.update');
            Route::delete('/plans/{plan}', [SuperAdminController::class, 'destroyPlan'])->name('plans.destroy');
            Route::patch('/plans/{plan}/toggle-active', [SuperAdminController::class, 'togglePlanActive'])->name('plans.toggle-active');

            Route::get('/addon-packs', [SuperAdminController::class, 'indexAddonPacks'])->name('addon-packs.index');
            Route::post('/addon-packs', [SuperAdminController::class, 'storeAddonPack'])->name('addon-packs.store');
            Route::put('/addon-packs/{addonPack}', [SuperAdminController::class, 'updateAddonPack'])->name('addon-packs.update');
            Route::delete('/addon-packs/{addonPack}', [SuperAdminController::class, 'destroyAddonPack'])->name('addon-packs.destroy');

            Route::get('/topup-requests', [SuperAdminController::class, 'indexTopupRequests'])->name('topup-requests.index');
            Route::get('/topup-requests/{topupRequest}/receipt', [SuperAdminController::class, 'showTopupReceipt'])->name('topup-requests.receipt');
            Route::post('/topup-requests/{topupRequest}/approve', [SuperAdminController::class, 'approveTopupRequest'])->name('topup-requests.approve');
            Route::post('/topup-requests/{topupRequest}/reject', [SuperAdminController::class, 'rejectTopupRequest'])->name('topup-requests.reject');

            // Page 4 — Integrations & Keys
            Route::get('/integrations', [SuperAdminController::class, 'integrations'])->name('integrations');
            Route::post('/fawry/settings', [SuperAdminController::class, 'updateFawrySettings'])->name('fawry.settings');
            Route::post('/settings/meta', [SuperAdminController::class, 'updateMetaSettings'])->name('settings.meta');
            Route::post('/settings/tiktok', [SuperAdminController::class, 'updateTikTokSettings'])->name('settings.tiktok');
            Route::post('/settings/google', [SuperAdminController::class, 'updateGoogleSettings'])->name('settings.google');
            Route::post('/settings/groq', [SuperAdminController::class, 'updateGroqSettings'])->name('settings.groq');
            Route::post('/settings/ai-pricing', [SuperAdminController::class, 'updateAiPricingSettings'])->name('settings.ai-pricing');
            Route::post('/settings/payment-gateways', [SuperAdminController::class, 'updateManualGatewaySettings'])->name('settings.payment-gateways');
            Route::post('/settings/firebase', [SuperAdminController::class, 'updateFirebaseSettings'])->name('settings.firebase');
            Route::post('/settings/oauth-health', [SuperAdminController::class, 'oauthHealth'])->name('settings.oauth-health');

            // Page 5 — Operations & Servers
            Route::get('/operations/whatsapp', [SuperAdminController::class, 'whatsappOperations'])->name('operations.whatsapp');
            Route::post('/whatsapp/{sessionId}/restart', [SuperAdminController::class, 'restartWhatsAppSession'])->name('whatsapp.restart');
            Route::delete('/whatsapp/{sessionId}', [SuperAdminController::class, 'disconnectWhatsAppSession'])->name('whatsapp.disconnect');

            Route::get('/operations/failed-jobs', [SuperAdminController::class, 'indexFailedJobs'])->name('operations.failed-jobs.index');
            Route::post('/operations/failed-jobs/retry-all', [SuperAdminController::class, 'retryAllFailedJobs'])->name('operations.failed-jobs.retry-all');
            Route::delete('/operations/failed-jobs/flush', [SuperAdminController::class, 'flushFailedJobs'])->name('operations.failed-jobs.flush');
            Route::post('/operations/failed-jobs/{uuid}/retry', [SuperAdminController::class, 'retryFailedJob'])->name('operations.failed-jobs.retry');
            Route::delete('/operations/failed-jobs/{uuid}', [SuperAdminController::class, 'deleteFailedJob'])->name('operations.failed-jobs.delete');

            // Page 6 — Security & System
            Route::get('/audit-logs', [SuperAdminController::class, 'auditLogs'])->name('audit-logs.index');
            Route::get('/system/settings', [SuperAdminController::class, 'systemSettings'])->name('system.settings');
            Route::post('/system/announcement', [SuperAdminController::class, 'updateAnnouncement'])->name('system.announcement');
            Route::post('/system/maintenance', [SuperAdminController::class, 'updateMaintenance'])->name('system.maintenance');
            Route::post('/system/optimize', [SuperAdminController::class, 'clearSystemCache'])->name('system.optimize');
            Route::post('/notifications/broadcast', [SuperAdminController::class, 'broadcastNotification'])->name('notifications.broadcast');

            // Page 7 — Personal Account (Super Admin Profile, Password, Sessions)
            Route::get('/account', [SuperAdminController::class, 'showAccount'])->name('account.show');
            Route::patch('/account/profile', [SuperAdminController::class, 'updateAccountProfile'])->name('account.profile');
            Route::put('/account/password', [SuperAdminController::class, 'updateAccountPassword'])->name('account.password');
            Route::post('/account/sessions/revoke-others', [SuperAdminController::class, 'revokeOtherAccountSessions'])->name('account.sessions.revoke-others');
            Route::delete('/account/sessions/{tokenId}', [SuperAdminController::class, 'revokeAccountSession'])->whereNumber('tokenId')->name('account.sessions.revoke');
        });
    });
});

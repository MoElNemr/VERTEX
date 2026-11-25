# VERTEX SaaS — Strict Architecture & Refactoring Prompt for AI Coding Assistant

## READ FIRST — STRICT RULES (DO NOT VIOLATE)
You are refactoring **VERTEX**, a multi-tenant Omnichannel SaaS built with **Laravel 11/12 + Inertia.js + Vue 3 + Tailwind CSS + Laravel Reverb + Redis + Laravel Horizon + Node.js Baileys (`wa-server`)**.

Follow these rules strictly:
1. **WORK ONE PHASE AT A TIME.** Do NOT attempt to implement multiple phases in a single response. Finish Phase 1 completely, verify it, and WAIT for the user to confirm before starting Phase 2.
2. **NO GUESSING OR HALLUCINATING.** Use ONLY the exact database table/column names, route names, and API endpoints specified below.
3. **NEVER EXPOSE SECRETS.** Never return API secrets (`app_secret`, `security_key`, `groq_api_key`, `bot_token`, `client_secret`) to Inertia/Vue props or put tokens in URL query strings (`?access_token=`).
4. **ALWAYS TABLE-QUALIFY AMBIGUOUS COLUMNS.** Both `team_members` and `business_team_member` have `role`. Always write `business_team_member.role` and `team_members.is_active`.
5. **NEVER USE INVALID TAILWIND CLASSES.** Replace ALL occurrences of `slate-850`, `slate-750`, `slate-925`, `sky-850`, `pink-850`, `cyan-850`, `py-0.2`, `w-84`, `w-92`, `backdrop-blur-xs`, `shadow-xs`, `r-5` with valid Tailwind utilities (`slate-800`, `slate-900`, `py-0.5`, `w-80`, `w-96`, `backdrop-blur-sm`, `shadow-sm`).
6. **NO `sleep()` IN WEB REQUESTS OR WEBHOOKS.** All delays, AI calls, media downloads, and outbound channel dispatches must run asynchronously via Redis + Laravel Horizon queues.
7. **ARABIC RTL UI.** All user-facing UI text and validation messages must be clean Arabic RTL matching the dark `slate-950` / `slate-900` theme. Never use native `alert()` or `confirm()` in new/edited components; use toast notifications or confirmation modals.
8. **NO FAKE PRODUCTION MOCKS.** Never fake `'status' => 'sent'` or fake Fawry reference numbers when an external API fails unless `config('services.channel_mock_mode') === true` AND `app()->environment('local', 'testing')`.

---

## TARGET SYSTEM SPECIFICATIONS (SOURCE OF TRUTH)

* **Queue & Cache:** Redis + Laravel Horizon (`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `after_commit => true`).
* **AI Provider:** 100% Centralized **Groq Cloud API** configured only by Super Admin (`SystemSetting`: `groq_api_key`, `groq_model`, `groq_enabled`). Remove per-business `api_key` UI/logic and OpenAI/Gemini references.
  * Active Groq chat models: `llama-3.3-70b-versatile`, `llama-3.1-8b-instant`.
  * Voice Note Transcription model: Groq Whisper `whisper-large-v3-turbo` (`POST /audio/transcriptions`).
* **AI Message Debounce Buffer (Redis):** Wait **6 seconds** after the latest customer message in a conversation to merge rapid consecutive messages into ONE AI reply.
* **Per-Chat AI Toggle & Human Takeover:** Every conversation has `ai_enabled` (default `true`) and `ai_paused_until` (nullable timestamp). Agents can toggle AI ON/OFF per chat. Sending a manual agent reply automatically sets `ai_paused_until = now()->addHours(2)`.
* **AI Summarize Daily Limit:** Enforced via Redis counter per business per day (`ai_summarize_daily:{business_id}:{YYYY-MM-DD}`), controlled by `plans.daily_summarize_limit` (default `20`, `null` = unlimited).
* **Media Handling & 3-Day Auto-Deletion:**
  * Both **inbound** and **outbound** media (images, voice notes/audio, videos, documents) MUST be supported across WhatsApp, Meta (FB/IG), Telegram, and TikTok (where supported).
  * Store files on Laravel private disk (`storage/app/private/chat-media/{business_id}/{YYYY-MM-DD}/...`) and serve to authorized users via `GET /media/attachments/{attachment}`. For outbound Meta/Telegram media that require a public URL, generate a temporary signed route (`URL::temporarySignedRoute('media.signed', now()->addMinutes(15), ...)`).
  * Scheduled command `media:prune` runs daily to delete physical files where `expires_at <= now()` and sets `is_expired = true`, `file_path = null`.
* **Registration & Free Trial:** ALL registration methods (Email, Google, Facebook) grant the same unified Free Trial (e.g., 14 days on the default starter/trial plan) via a single `OnboardingService`.
* **Expired Subscription = Read-Only Mode:**
  * Webhooks STILL save incoming messages & media (but skip AI & Auto-Reply).
  * Owners and Team Members CAN view Dashboard, Inbox, Messages, Contacts, Guide, Subscription.
  * Write actions (sending replies, creating stores/team/rules, AI suggest/summarize, connecting channels) are blocked with HTTP `402` (JSON) or redirect/flash error, and the UI displays an upgrade banner with a disabled chat composer.
* **Per-Store Roles:** `business_team_member.role` (`admin` | `supervisor` | `agent`) is the single source of truth for a team member's role in the currently selected store.
* **Round-Robin Assignment:** New inbound conversations are automatically assigned to active `agent` members of that business using an atomic Redis counter (`INCR rr_agent_cursor:{business_id}`).

---

## PHASE 1: Database Migrations & Cleanup

### Tasks
1. **Create one clean migration** `database/migrations/2026_11_26_000001_system_architecture_upgrades.php`:
   * On `plans`:
     * Add `daily_summarize_limit` (`unsignedInteger`, nullable, default `20`, after `monthly_ai_quota`).
     * Add `is_trial_default` (`boolean`, default `false`, after `is_active`).
   * On `conversations`:
     * Add `ai_enabled` (`boolean`, default `true`, after `status`).
     * Add `ai_paused_until` (`timestamp`, nullable, after `ai_enabled`).
     * Add `first_response_at` (`timestamp`, nullable, after `last_message_at`).
     * Add composite index `['business_id', 'assigned_to', 'status', 'last_message_at']`.
   * On `messages`:
     * Change `status` enum (or string) to support `'pending', 'sent', 'delivered', 'read', 'failed'` with default `'pending'`.
     * Add composite index `['conversation_id', 'created_at']`.
   * On `message_attachments`:
     * Change `file_path` to `text()->nullable()`.
     * Add `disk` (`string(30)`, default `'local'`, after `message_id`).
     * Add `expires_at` (`timestamp`, nullable, index).
     * Add `is_expired` (`boolean`, default `false`).
   * On `business_ai_settings`:
     * Ensure `provider` defaults to `'groq'` and `ai_model` defaults to `'llama-3.3-70b-versatile'`.
   * On `business_team_member`:
     * Backfill existing rows where `role` is null/default from `team_members.role` using a DB update in `up()`.
   * On `tiktok_accounts`:
     * Change `avatar_url` to `text()->nullable()->change()`.
   * On `contacts`:
     * Change `avatar` to `text()->nullable()->change()`.
2. **Disable dead Spatie Multitenancy queue coupling:**
   * In `config/multitenancy.php`, set `'queues_are_tenant_aware_by_default' => false`.
   * Remove `implements NotTenantAware` from `MessageSent.php` and `ConversationUpdated.php`.
3. **Update `config/queue.php`:**
   * Set `'after_commit' => true` on both `redis` and `database` connections.
4. **Update `config/horizon.php` & `app/Providers/HorizonServiceProvider.php`:**
   * In `HorizonServiceProvider::gate()`, return `(bool) optional($user)->is_super_admin`.
   * In `config/horizon.php`, configure 3 supervisors on `redis`:
     * `supervisor-webhooks`: queues `['webhooks-inbound']`, tries `3`, timeout `30`, maxProcesses `5` (prod) / `2` (local).
     * `supervisor-ai`: queues `['ai-replies']`, tries `2`, timeout `60`, maxProcesses `5` (prod) / `2` (local).
     * `supervisor-outbound`: queues `['outbound-messages', 'default']`, tries `3`, timeout `45`, maxProcesses `5` (prod) / `2` (local).
5. **Update `config/reverb.php`:**
   * Replace `'allowed_origins' => ['*']` with `explode(',', env('REVERB_ALLOWED_ORIGINS', env('APP_URL', 'http://localhost:8000')))`.
6. **Update `config/services.php`:**
   * Add `'channel_mock_mode' => (bool) env('CHANNEL_MOCK_MODE', false),` at the top level of the returned array.
7. **Update Models (`Plan`, `Conversation`, `Message`, `MessageAttachment`, `BusinessAiSetting`, `Subscription`):**
   * Add new fillable/casts fields.
   * In `Subscription.php`, remove the aggressive `booted()` overwrite that resets custom limits; only default `quota_resets_at` if empty.

### Phase 1 Verification Checklist
* Run `php artisan migrate:fresh --seed` (or `php artisan migrate`) with zero errors.
* Confirm `business_team_member.role` is populated.
* STOP and ask user to confirm before Phase 2.

---

## PHASE 2: Security, Multi-Tenancy, Per-Store Roles & Read-Only Mode

### Tasks
1. **Create `app/Services/TenantContext.php`** (scoped singleton in `AppServiceProvider`):
   * Holds `?int $businessId` and `?Business $business`.
   * Methods: `set(?int $id)`, `id(): ?int`, `business(): ?Business`, `clear()`.
2. **Fix `app/Traits/BelongsToBusiness.php`:**
   * Read business ID from `app(TenantContext::class)->id() ?? session('current_business_id')`.
   * Do NOT rely on `BelongsToBusiness` alone for authorization — enforce Policies on all controllers.
3. **Fix `app/Http/Middleware/SetCurrentBusiness.php`:**
   * Remove the crashing `->where('is_active', true)` on `Business`!
   * If `$request->user('team')` and `!$request->user('team')->is_active`, log out the team guard and redirect to `team.login` with error.
   * Ignore `X-Business-Id` header unless the authenticated user actually has access to that business.
   * Sync the validated business ID into `TenantContext` and `session('current_business_id')`.
4. **Add Per-Store Role Helper on `TeamMember` model:**
   * `public function roleForBusiness(int $businessId): ?string` -> queries pivot `business_team_member.role` (cached per request or loaded relation).
   * `public function hasBusinessRole(int $businessId, array $roles): bool` -> checks `is_active === true` AND `in_array($this->roleForBusiness($businessId), $roles, true)`.
5. **Fix Auth Guards (`LoginRequest`, `AuthenticatedSessionController`, `TeamAuthenticatedSessionController`):**
   * In `LoginRequest::authenticate()`, when attempting `team` guard, pass `['email' => $email, 'password' => $password, 'is_active' => true]`.
   * When logging in on `web`, explicitly `Auth::guard('team')->logout()`. When logging in on `team`, explicitly `Auth::guard('web')->logout()`.
   * In `SocialAuthController`, call `$request->session()->regenerate()` after login.
6. **Create Laravel Policies & Register Them:**
   * `app/Policies/BusinessPolicy.php`:
     * `view(User|TeamMember $actor, Business $business)`
     * `manageChannels(User|TeamMember $actor, Business $business)` -> owner, super admin, or team member with `business_team_member.role === 'admin'` AND `is_active === true`.
     * `manageTeam(User|TeamMember $actor, Business $business)` -> same as above.
   * `app/Policies/ConversationPolicy.php`:
     * `view` / `reply` / `toggleAi` / `updateStatus` -> owner, super admin, team `admin`/`supervisor` of that business, OR team `agent` ONLY if `assigned_to === $actor->id`.
     * `assign` / `transfer` -> owner, super admin, or team `admin`/`supervisor` ONLY (agents strictly forbidden).
   * `app/Policies/ContactPolicy.php`: verifies actor belongs to `$contact->business_id`.
   * Replace ALL duplicated `authorizeBusiness()` and `authorizeConversation()` methods in `ChannelController`, `MetaOAuthController`, `TikTokOAuthController`, `AiSettingController`, `InboxController`, `ContactController`, `BusinessController` with these Policies. This permanently eliminates the SQL ambiguous `role` bug!
7. **Fix Routes & Owner-Only Protection (`routes/web.php`):**
   * Move `businesses.index`, `businesses.store`, `subscription.*`, and `profile.*` into a `middleware(['auth:web'])` group so Team Members never trigger a 500 error.
   * Create `EnsureActiveSubscription` **Read-Only Mode**:
     * Do NOT redirect or abort on read routes (`dashboard`, `inbox.index`, `inbox.messages`, `contacts.index`, `contacts.show`, `contacts.export`, `guide.index`, `subscription.*`, `profile.*`, `businesses.index`, `businesses.switch`, `media.show`, `meta.callback`, `tiktok.callback`).
     * Create middleware alias `'writable_subscription'` (`app/Http/Middleware/EnsureWritableSubscription.php`) applied ONLY to write endpoints (`inbox.send`, `inbox.ai-suggest`, `inbox.summarize`, `businesses.store`, `channels.*` POST/PUT/PATCH/DELETE, `ai-settings.update`, `team.store/update`, `contacts.store/update`). If subscription is inactive/expired, return JSON `402` or redirect back with Arabic error `'انتهى اشتراكك. حسابك في وضع القراءة فقط، يرجى تجديد الباقة للمتابعة.'`.
8. **Update `HandleInertiaRequests.php`:**
   * Compute `auth.role` dynamically from `$teamMember->roleForBusiness($currentBusiness->id)` when logged in as a team member!
   * Compute `has_ai` from `(bool) SystemSetting::get('groq_enabled', true) && !empty(SystemSetting::get('groq_api_key') ?: config('services.groq.key'))`.
   * Share `subscription_state`: `['is_active' => $isSubActive, 'is_read_only' => !$isSubActive]`.
9. **Fix `routes/channels.php` (Agent Isolation in Reverb):**
   * Verify `is_active === true` for `TeamMember`.
   * Keep `business.{businessId}` ONLY for Owners, Super Admins, and Business `admin`/`supervisor` roles.
   * Add `business.{businessId}.agent.{agentId}` channel strictly for `TeamMember` where `$authUser->id === (int) $agentId`, `$authUser->is_active === true`, and `$authUser->businesses()->where('businesses.id', $businessId)->exists()`.
   * Update `MessageSent` and `ConversationUpdated` `broadcastOn()`: always broadcast to `business.{businessId}`, and IF `$conversation->assigned_to` is set, ALSO broadcast to `business.{businessId}.agent.{$conversation->assigned_to}`.
10. **Fix `TeamMemberController.php`:**
    * Accept `assignments: [{ business_id: int, role: 'admin'|'supervisor'|'agent' }]`.
    * Sync pivot with `[$bId => ['role' => $role]]`.
    * Prevent a team admin from creating/promoting/editing/toggling/deleting another `admin`.
11. **Configure `TrustProxies` in `bootstrap/app.php`:**
    * Inside `withMiddleware(...)`, add `$middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'));` so Meta and TikTok OAuth redirect URIs always resolve to `https://` behind Nginx/Cloudflare reverse proxies.

### Phase 2 Verification Checklist
* Test logging in as deactivated team member via `/login` -> rejected.
* Test logging in as a team member who is `admin` in Store A and `agent` in Store B -> switching stores updates `auth.role` and sidebar permissions dynamically, with zero SQL ambiguous `role` errors.
* Test expired user -> can view Inbox & Dashboard in Read-Only mode, blocked from sending replies.
* STOP and ask user to confirm before Phase 3.

---

## PHASE 3: Unified Onboarding (Free Trial), Fawry Billing & Quota Engine

### Tasks
1. **Create `app/Services/OnboardingService.php`:**
   * Single method `provisionMerchant(User $user, ?int $planId = null): Business` wrapped in `DB::transaction`:
     * Creates default `Business` (`متجر {$user->name}`).
     * Finds selected plan or default trial plan (`Plan::where('is_trial_default', true)->first() ?? Plan::where('is_active', true)->orderBy('price_monthly')->first()`).
     * Creates a `14-day` `trial` `Subscription` copying `monthly_message_quota`, `monthly_ai_quota` from the plan (`messages_used = 0`, `ai_messages_used = 0`, `quota_resets_at = now()->addMonth()`).
   * Use `OnboardingService` in `RegisteredUserController::store`, `SocialAuthController::handleGoogleCallback`, and `SocialAuthController::handleFacebookCallback`.
2. **Fix `app/Services/FawryService.php` & `app/Http/Controllers/Webhooks/FawryWebhookController.php`:**
   * In `FawryWebhookController::handle`:
     1. Validate required payload fields FIRST.
     2. Call `verifyWebhookSignature($payload)` BEFORE querying DB (Fail Fast).
     3. Inside `DB::transaction`, fetch `PaymentTransaction::where('reference_number', $merchantRefNum)->lockForUpdate()->first()`.
     4. Verify `(float) $payload['paymentAmount'] >= (float) $transaction->amount` (tolerance 0.01). Reject with `400` if tampered.
     5. If already `'paid'`, return `200` idempotently.
   * In `FawryService::createSubscriptionCharge`:
     * In `live` mode, if Fawry HTTP request fails or returns no `fawryRefNumber`, mark transaction `'failed'` and throw an exception — **NEVER generate a fake `'98'.rand(...)` reference number in live mode!**
     * Only allow mock reference code when `mode === 'sandbox'` AND `app()->environment('local', 'testing')`.
   * In `FawryService::handleSuccessfulPayment`:
     * Wrap in `DB::transaction` with `lockForUpdate()` on `$transaction`.
     * Cancel previous `active`/`trial` subscriptions for `$user`.
     * Create new `active` subscription with both `messages_limit` and `ai_messages_limit` from `$plan`, and `messages_used = 0`, `ai_messages_used = 0`.
3. **Fix `app/Services/MessageQuotaService.php`:**
   * Make monthly reset atomic inside `DB::transaction` + `lockForUpdate()`.
   * Keep `canSendRegular($owner)` and `canSendAi($owner)` completely independent.
   * Add daily summarize quota methods using Redis:
     * `canSummarize(User $owner, int $businessId): array` -> returns `['allowed' => bool, 'used' => int, 'limit' => ?int]`.
     * `consumeSummarize(User $owner, int $businessId): bool` -> atomic Redis `INCR` + `EXPIRE 172800` on `ai_summarize_daily:{$businessId}:{$today}`.
4. **Fix `SuperAdminController.php`:**
   * Mask secrets in `index()`; only update secret in `update*Settings` when non-empty.
   * Fix `storePlan`/`updatePlan` handling of `0` vs `null` and add `daily_summarize_limit` + `is_trial_default`.
   * Fix `updateUser`/`assignUserPlan` to cancel old active subscriptions and create/activate the new one cleanly with reset counters.
   * Fix `index()` health checks (Redis queue counts via Horizon/Redis, Reverb host/port from config) and `restartWhatsAppSession` to call `POST /api/sessions/{sessionId}/restart`.

### Phase 3 Verification Checklist
* Register via Email -> lands on Dashboard with 14-day trial and 1 store.
* Test Fawry webhook with invalid signature -> returns 403 before DB query.
* Test Fawry webhook with mismatched amount -> returns 400.
* Test SuperAdmin assigning a new plan -> immediately reflects in `User::activeSubscription()`.
* STOP and ask user to confirm before Phase 4.

---

## PHASE 4: Fix Meta (Facebook & Instagram) and TikTok OAuth & Webhooks

### Tasks
1. **Fix `app/Services/MetaOAuthService.php` & `app/Http/Controllers/MetaOAuthController.php`:**
   * Clean `SCOPES` to:
     `['pages_show_list', 'pages_read_engagement', 'pages_manage_metadata', 'pages_messaging', 'instagram_basic', 'instagram_manage_messages', 'instagram_manage_comments', 'public_profile', 'email']` (remove `pages_manage_posts`).
   * In `getAuthorizationUrl()`, add `'auth_type' => 'rerequest'` when connecting channels (not login).
   * In `handleCallback()`:
     * Call `$this->authorize('manageChannels', $business)` immediately after resolving `$business`.
     * Store discovered `$accounts` in Redis Cache (`Cache::put("meta_oauth_accounts:{$user->id}:{$business->id}", $accounts, now()->addMinutes(10))`) instead of `session`!
   * In `persistAsset()`:
     * Read accounts from Redis Cache and delete key on success.
     * Check `subscribePageWebhook()` boolean result. If it returns `false`, still save the account but flash a clear warning (`'تم ربط الصفحة، لكن فشل الاشتراك التلقائي في الـ Webhook. تحقق من صلاحيات تطبيق Meta.'`) and log the exact Meta API error response.
   * In `MetaChannelService`:
     * Always pass tokens via `Http::withToken($token)` (never in URL query string).
     * For Instagram outbound (`sendInstagramMessage`), post to `https://graph.facebook.com/v21.0/{$pageId}/messages` (using `$account->linked_facebook_page_id ?: 'me'`) and check Meta 24-hour window error (`code === 10 || error_subcode === 2018278`) on BOTH Facebook and Instagram.
     * Add outbound media support (`image`, `audio`, `video`, `file`) via Meta attachment payload using the 15-minute signed media URL.
     * Always update `$message->update(['status' => 'failed', 'metadata' => ...])` on ANY failure path.
     * In `verifyWebhook()`, fall back cleanly to `SystemSetting::get('meta_webhook_verify_token') ?: config('services.meta.verify_token')` and log clearly if missing.
   * **Meta is 1-Click OAuth 2.0 ONLY:**
     * Remove dead manual endpoints/methods `ChannelController::connectFacebook` and `ChannelController::connectInstagram`.
     * Remove routes `channels.facebook.connect` and `channels.instagram.connect` from `routes/web.php`.
     * Remove unused `facebookForm` and `instagramForm` from `resources/js/Pages/Businesses/Channels.vue` (and keep `ChannelGuideModal.vue` synced).
2. **Fix `app/Services/TikTokOAuthService.php`, `app/Http/Controllers/TikTokOAuthController.php`, & `app/Services/Channels/TikTokChannelService.php`:**
   * **Valid Scopes + Configurable Business Scopes:**
     * Default safe scopes: `['user.info.basic', 'user.info.profile']`.
     * Allow Super Admin to configure additional approved scopes in `SystemSetting::get('tiktok_scopes')` (e.g., when TikTok Business Messaging/Comments API is approved on the app).
   * **Implement PKCE (RFC 7636):**
     * Generate `$codeVerifier = Str::random(64)`.
     * `$codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=')`.
     * Store `tiktok_oauth_code_verifier` in session, send `code_challenge` & `code_challenge_method=S256` in `getAuthorizationUrl()`, and send `code_verifier` in `exchangeCodeForToken()`.
   * **Graceful `getUserInfo`:**
     * First request `open_id,union_id,avatar_url,display_name,username`; if TikTok returns scope error, retry with `open_id,avatar_url,display_name` so login never crashes due to `username` scope.
   * In `TikTokOAuthController::handleCallback()`:
     * Call `$this->authorize('manageChannels', $business)`.
     * Keep `$unionId` as `null` when absent (not `""`).
   * In `TikTokChannelService`:
     * Fix Carbon mutation: `$account->token_expires_at->copy()->subMinutes(5)->isPast()`.
     * If token refresh fails with invalid/expired refresh token, set `$account->update(['status' => 'disconnected'])` and log clearly.
     * Remove silent `local/testing` fake success fallbacks unless `config('services.channel_mock_mode') === true`.
     * Support TikTok webhook verification challenge if `challenge` is present in payload.

### Phase 4 Verification Checklist
* Trigger Meta OAuth -> confirm `auth_type=rerequest`, Redis cache storage, and clean error reporting if Meta rejects.
* Trigger TikTok OAuth -> confirm PKCE `code_challenge` is in URL and valid scopes are sent (no `invalid_scope`).
* Verify `tiktok.callback` works even for non-paid/trial accounts.
* STOP and ask user to confirm before Phase 5.

---

## PHASE 5: Async Redis/Horizon Pipeline, Media Storage (3-Day Prune), Voice Notes, AI Buffer & Round-Robin

### Tasks
1. **Create Media Storage & Proxy Service (`app/Services/MediaStorageService.php` + `app/Http/Controllers/MediaController.php`):**
   * `storeFromUpload(UploadedFile $file, int $businessId): array` -> stores on `local` disk (`chat-media/{$businessId}/{Y-m-d}/{uuid}.{ext}`), validates max size (15MB) and allowed MIME types (`image/*`, `audio/*`, `video/mp4`, `application/pdf`), returns path, mime, size, name, `expires_at = now()->addDays(3)`.
   * `storeFromUrl(string $url, int $businessId, array $headers = [], ?string $fallbackExt = null): ?array` -> downloads remote media (Meta, Telegram, TikTok) safely with 15s timeout and 15MB limit so Meta expiring URLs and Telegram bot tokens are NEVER stored in DB!
   * `storeFromBase64(string $base64, string $mime, int $businessId): ?array` -> stores decrypted WhatsApp media sent by `wa-server`.
   * `MediaController::show(Request $request, MessageAttachment $attachment)` -> checks `ConversationPolicy::view` for `$attachment->message->conversation`, returns 410 if `is_expired`, otherwise streams file via `Storage::disk($attachment->disk)->response(...)`.
   * `MediaController::signed(Request $request, MessageAttachment $attachment)` -> protected by `'signed'` middleware (15-min TTL) for Meta/Telegram outbound media fetching.
   * Create Artisan Command `app/Console/Commands/PruneExpiredMediaCommand.php` (`media:prune`): chunks attachments where `is_expired = false` and `expires_at <= now()`, deletes file from disk, updates `is_expired = true, file_path = null`. Schedule it daily in `routes/console.php` (`Schedule::command('media:prune')->daily()`).
2. **Create Round-Robin Assignment Service (`app/Services/ConversationRoutingService.php`):**
   * `assignRoundRobin(Conversation $conversation): ?int`:
     * If `$conversation->assigned_to` is already set, return it.
     * Fetch active `agent` IDs for `$conversation->business_id` (`team_members.is_active = true` AND `business_team_member.role = 'agent'`), ordered by `team_members.id ASC`.
     * If empty, leave `null`.
     * Otherwise `$idx = (Redis::incr("rr_agent_cursor:{$conversation->business_id}") - 1) % count($agentIds)`, update `$conversation->assigned_to = $agentIds[$idx]`, broadcast `ConversationUpdated`.
3. **Create Queued Jobs on Redis/Horizon:**
   * `app/Jobs/ProcessInboundWebhookJob.php` (`onQueue('webhooks-inbound')`):
     * Receives `(string $platform, ?int $businessId, array $payload)`.
     * Webhook Controllers (`MetaWebhookController`, `TelegramWebhookController`, `WhatsAppWebhookController`, `TikTokWebhookController`) ONLY verify signature, dispatch `ProcessInboundWebhookJob`, and immediately return `200 OK`!
     * Inside the job: resolve business, download media via `MediaStorageService`, deduplicate by `platform_message_id`, create Contact/Conversation/Message, run `assignRoundRobin()`, broadcast `MessageSent`, and if subscription is active -> trigger transcription/auto-reply pipeline. If subscription expired -> **Read-Only Mode** (message saved, skip auto-reply/AI).
   * `app/Jobs/TranscribeVoiceNoteJob.php` (`onQueue('ai-replies')`):
     * For inbound `audio` messages when AI is enabled & quota allows: sends audio file to Groq Whisper (`POST https://api.groq.com/openai/v1/audio/transcriptions`, `model => 'whisper-large-v3-turbo'`), saves transcript to `$message->metadata['transcript']`, broadcasts update, and pushes transcript into the AI Debounce Buffer.
   * `app/Jobs/ProcessBufferedAiReplyJob.php` (`onQueue('ai-replies')`):
     * Redis Debounce Buffer: when an inbound contact message (text or voice transcript) arrives:
       1. Check static Welcome & Keyword `AutoReplyRule`s first (instant, no buffer needed if matched).
       2. Otherwise check: `conversation->ai_enabled === true`, `ai_paused_until` is null/past, `business->aiSetting->ai_enabled === true`, platform allowed, working hours OK, and `canSendAi($owner)` is true.
       3. Push message text to Redis list `ai_buffer:{$conversation->id}` (TTL 120s), generate `$token = Str::uuid()->toString()`, set `ai_buffer_token:{$conversation->id} = $token` (TTL 120s), and dispatch `ProcessBufferedAiReplyJob::dispatch($conversation->id, $token)->delay(now()->addSeconds(6))`.
     * When `ProcessBufferedAiReplyJob` runs:
       1. If `Redis::get("ai_buffer_token:{$conversation->id}") !== $token`, exit immediately (newer message arrived).
       2. Atomically pop all items from `ai_buffer:{$conversation->id}` and join with `\n`.
       3. Re-check `ai_enabled`, `ai_paused_until`, and `canSendAi($owner)`.
       4. Call `AiService::autoReply(...)`, create bot `Message` with `status => 'pending'`, and dispatch `SendOutboundMessageJob`.
   * `app/Jobs/SendOutboundMessageJob.php` (`onQueue('outbound-messages')`):
     * Calls `ChannelManager::sendMessage($conversation, $message)`.
     * Handles both text AND attachments (photos, audio, documents).
     * Updates `$message->status` to `'sent'`/`'delivered'` OR `'failed'` (with `metadata['error']`), deducts quota atomically ONLY on success, and broadcasts updated message status to Reverb.
4. **Fix `app/Services/AiService.php` & `app/Services/AutoReplyService.php`:**
   * Fix `AiService`: fetch **latest 15 messages** (`->latest()->limit(15)->get()->reverse()->values()`), do NOT duplicate last inbound message, cap `summarize()` to last 60 messages, add `transcribeAudio(string $filePath): ?string` using Groq Whisper, remove per-store `$apiKey` parameter (always use centralized Groq key).
   * Fix `AutoReplyService::handleInboundComment()`:
     * Add Redis idempotency lock `Cache::add("comment_handled:{$platform}:{$commentId}", true, now()->addHours(24))`.
     * Strictly enforce `$account->comment_reply_enabled === true` and `$account->comment_keywords` matching.
     * Remove the duplicated 90-line fallback comment code in `MetaChannelService`.
5. **Update `app/Http/Controllers/InboxController.php`:**
   * Add `PATCH /inbox/{conversation}/ai-toggle` (`toggleAi`) to flip `$conversation->ai_enabled` (and clear `ai_paused_until` when turned ON), broadcasting `ConversationUpdated`.
   * Update `sendMessage`: accept optional `attachment` file (`max:15360`), store via `MediaStorageService`, set `$conversation->first_response_at ??= now()`, pause AI for 2 hours (`ai_paused_until = now()->addHours(2)`), create message with `status => 'pending'`, broadcast `MessageSent` with `->toOthers()`, and dispatch `SendOutboundMessageJob`.
   * Update `summarize`: enforce Redis daily limit via `MessageQuotaService::canSummarize` / `consumeSummarize`, returning remaining daily count.
   * Update `suggestReply`: enforce `canSendAi` and consume 1 AI quota unit on success.
   * Paginate `conversations` (cursor/page 30) and `messages` (latest 40 with "load older" cursor).
6. **Update `app/Http/Controllers/AiSettingController.php` & `ChannelController::index()` (BUG-029):**
   * Include `'tiktok'` in the default `auto_reply_platforms` array (`['whatsapp', 'facebook', 'instagram', 'telegram', 'tiktok']`) in BOTH `AiSettingController::update()` and `ChannelController::index()`.
   * Remove dead per-store `api_key` and `apply_to_all_stores` logic from `AiSettingController::update()`.

### Phase 5 Verification Checklist
* Run `php artisan horizon` and send 3 rapid test messages -> confirm only ONE merged AI reply is sent after ~6s.
* Send a voice note -> confirm Groq Whisper transcribes it and AI replies to its content.
* Send a photo from Inbox -> confirm it saves with `expires_at = +3 days` and dispatches to channel.
* Run `php artisan media:prune` with a backdated attachment -> file deleted and `is_expired = true`.
* Toggle AI OFF on a chat -> AI stops replying on that chat only.
* STOP and ask user to confirm before Phase 6.

---

## PHASE 6: `wa-server/server.js` Stability, Media & Anti-Ban Queue

### Tasks
1. **Fix `.env` Loading Order:** Move `process.loadEnvFile(...)` to the VERY TOP of `wa-server/server.js` BEFORE `cors()` and `const PORT / API_KEY`.
2. **Inbound Media Extraction (`messages.upsert`):**
   * Import `downloadMediaMessage` from `@whiskeysockets/baileys`.
   * Detect `imageMessage`, `audioMessage` (including PTT voice notes), `videoMessage`, and `documentMessage`.
   * Download & decrypt media buffer (cap at 15MB), convert to base64, and include `media: { type, mimetype, filename, base64 }` in the webhook payload to Laravel (which saves it to 3-day local storage via `MediaStorageService`).
3. **Outbound Media Endpoint (`POST /api/sessions/:sessionId/messages`):**
   * Support optional `media_url` / `media_type` (`image`, `audio`, `video`, `document`) + `caption`/`filename` alongside `text`.
   * Send via Baileys (`{ image: { url }, caption }`, `{ audio: { url }, mimetype, ptt: true }`, `{ document: { url }, fileName, mimetype }`).
4. **Per-Session Serial Outbound Queue:**
   * Maintain a Promise chain queue per `sessionId` so outbound messages for the same WhatsApp number send sequentially with realistic human typing delay (preventing concurrent Baileys socket race conditions and WhatsApp bans).
5. **Webhook Delivery Retry & Logging:**
   * Replace empty `catch (e) {}` in `forwardWebhook` with retry logic (3 attempts with 1s, 3s, 7s backoff) and structured error logging.
6. **Exponential Backoff on Reconnect:**
   * Track `reconnectAttempts` per session (`5s`, `10s`, `20s`, `40s`, capped at `60s`, max 10 attempts before marking disconnected). Reset counter to `0` on `connection === 'open'`.

### Phase 6 Verification Checklist
* Restart `wa-server`, send an image and a voice note from a real WhatsApp phone -> verify both appear in Laravel Inbox and voice note gets transcribed.
* Send an image from Laravel Inbox -> verify it arrives on WhatsApp phone.
* STOP and ask user to confirm before Phase 7.

---

## PHASE 7: Dashboard Performance & Complete Frontend / UI / UX Overhaul

### Tasks
1. **Optimize `app/Http/Controllers/DashboardController.php`:**
   * Cache dashboard stats per business in Redis for 5 minutes (`dashboard_stats:{$businessId}`).
   * Replace the 42-query loop in `generateTimeSeriesPerformance()` with 3 single SQL `GROUP BY DATE(created_at)` queries (messages, conversations, contacts over the last 14 days).
   * Replace `calcAvgResponseTime()` full table chunking with a single SQL query: `Conversation::where('business_id', $id)->whereNotNull('first_response_at')->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, created_at, first_response_at)) as avg_mins')->value('avg_mins')`.
   * Remove fake `roi_multiplier: 3.8` and `delivery_rate: 100.0`; compute real message delivery rate from `messages.status`.
2. **Fix `ContactController.php`:**
   * Neutralize CSV Formula Injection in `export()` (prefix values starting with `=`, `+`, `-`, `@`, `\t`, `\r` with `'`).
   * Remove broken `Inertia::render('Contacts/Show')` fallback; redirect non-JSON GET `/contacts/{contact}` to `contacts.index` with `?contact_id=`.
3. **Global UI/UX Cleanup (ALL Vue Pages):**
   * Fix ALL invalid Tailwind classes (`slate-850`, `slate-750`, `slate-925`, `py-0.2`, `w-84`, `w-92`, `backdrop-blur-xs`, `shadow-xs`, `r-5`).
   * Replace all native `alert()` / `confirm()` with toast notifications and clean dark-themed confirmation modals.
   * Delete dead `resources/js/Pages/AiSettings/Index.vue`.
   * Restyle `Profile/Edit.vue` (+ partials), `Auth/ConfirmPassword.vue`, and `Auth/VerifyEmail.vue` into Dark RTL Arabic matching `AuthenticatedLayout` / `GuestLayout`.
4. **Upgrade `resources/js/Layouts/AuthenticatedLayout.vue` & `AdminLayout.vue`:**
   * Show global **Read-Only Mode Banner** when `$page.props.subscription_state?.is_read_only` is true, with a direct CTA button to `route('subscription.index')`.
   * Hide "قنوات التواصل" and "المساعد الذكي (AI)" sidebar links using `v-if="$page.props.auth.can_manage_channels"`.
   * Display **both** Regular Quota AND AI Quota progress bars in the sidebar.
   * Implement the missing mobile drawer in `AdminLayout.vue`.
5. **Upgrade `resources/js/Pages/Inbox/Index.vue`:**
   * Subscribe to `business.${businessId}` (if admin/supervisor/owner) OR `business.${businessId}.agent.${userId}` (if agent) — eliminating agent data leaks!
   * Add **Per-Chat AI Toggle** switch in chat header (showing paused status if human took over).
   * Add **Media Attachment Upload** button (`Paperclip`) with image preview before sending.
   * Render **Voice Note Transcript** (`msg.metadata?.transcript`) neatly below audio players, and render `"تم حذف الوسائط تلقائياً بعد مرور 3 أيام"` when `att.is_expired` is true.
   * Display real message status icons: clock (`pending`), single check (`sent`), double check (`delivered`), red exclamation + error tooltip (`failed`).
   * Show actual agent name (`msg.sender_agent?.name`) instead of hardcoded `'أنت (فريق الدعم)'`.
   * Disable composer in Read-Only mode with a clear renew banner.
   * Fix chat switching race condition (ignore stale axios responses using `requestId` / `AbortController`), stop audio on `onUnmounted`, remove the fake 30s polling, and add pagination ("تحميل رسائل أقدم" / "تحميل المزيد").
6. **Upgrade `resources/js/Pages/Businesses/Channels.vue` & `ChannelGuideModal.vue`:**
   * Fix WhatsApp QR polling to call `GET route('channels.whatsapp.status', business.id)` instead of `POST /whatsapp/qr`.
   * Update Groq model dropdown to ONLY active Groq models (`llama-3.3-70b-versatile`, `llama-3.1-8b-instant`).
   * Fix `priority` input bounds (`min="1" max="100"`) to match backend validation.
   * Remove hardcoded `metaVerifyToken` and obsolete manual Meta token instructions from `ChannelGuideModal.vue`.
   * Add inline `<InputError>` feedback to comment settings forms.
7. **Upgrade `Team/Index.vue`, `Businesses/Index.vue`, `Contacts/Index.vue`, `Dashboard.vue`, `Subscription/Index.vue`, `SuperAdmin/Index.vue`, `Welcome.vue`, `Register.vue`:**
   * `Team/Index.vue`: Add 350ms search debounce + per-store role selector UI (`admin`/`supervisor`/`agent` per assigned store).
   * `Businesses/Index.vue`: Wire "ترقية الخطة" button to `route('subscription.index')`.
   * `Contacts/Index.vue`: Use local reactive copy instead of mutating `props.contacts.data` directly.
   * `Dashboard.vue`: Replace "Gemini 2.5 Flash" with "Groq AI", remove fake "Regex", and render an interactive SVG chart hover tooltip for `hoveredIndex`.
   * `Subscription/Index.vue` & `Register.vue`: Display `"غير محدود"` when quota is `null` (fix `?? 1000` bug), switch raw `fetch()` to `axios`, update `Register.vue` copy to reflect the unified 14-day Free Trial.
   * `SuperAdmin/Index.vue`: Add server-side search & pagination controls for Businesses and Users, unify all currency labels to `ج.م`, add `daily_summarize_limit` & `is_trial_default` fields to Plan modal, and add `tiktok_scopes` field under TikTok App settings.
   * `Welcome.vue`: Update copy to accurately reflect all **5 platforms** (including TikTok), EGP pricing pulled dynamically from active `plans`, and the 14-day Free Trial.

### Phase 7 Verification Checklist
* Run `npm run build` with zero Vite/Vue compilation errors.
* Walk through the full journey in browser: SuperAdmin creates plan → New user registers (Email + Google) → Gets 14-day trial & store → Creates team member (`admin` in Store 1, `agent` in Store 2) → Connects channels → Receives text + photo + voice note → AI buffers & replies → Agent replies with photo (AI pauses) → Summarize hits daily limit cleanly → Expire subscription manually in DB → Inbox enters Read-Only mode gracefully.
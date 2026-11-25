# VERTEX SaaS — Full System Journey & Bug Report

This document lists all discovered security vulnerabilities, logical bugs, integration failures (Meta, TikTok, WhatsApp, Telegram, Fawry), performance bottlenecks, and UI/UX issues found by tracing the entire application lifecycle end-to-end.

---

## Stage 0: Super Admin Setup, System Settings & Plan Creation

* **BUG-001 [CRITICAL - Security] Raw Secrets Exposed to Browser in Inertia Props**
  * **File:** `app/Http/Controllers/SuperAdminController.php` (`index`), `resources/js/Pages/SuperAdmin/Index.vue`
  * **Issue:** `meta_app_secret`, `tiktok_client_secret`, `google_client_secret`, `groq_api_key`, and `fawry_security_key` are sent in plaintext inside Inertia props (`data-page` HTML attribute).
  * **Fix:** Send boolean `has_secret` flags + masked previews only; only overwrite a secret in DB if the admin submits a non-empty new value.

* **BUG-002 [HIGH - Logic] Entering `0` for Plan Quota Turns It Into Unlimited (`null`)**
  * **File:** `app/Http/Controllers/SuperAdminController.php` (`storePlan`, `updatePlan`)
  * **Issue:** Uses `!empty($validated['monthly_message_quota']) ? (int)... : null`. In PHP `empty(0)` is `true`, converting `0` into `null` (unlimited). Also `type` validates as `string|max:50` while DB column is `enum('standard', 'premium')`.
  * **Fix:** Validate `type` as `in:standard,premium` and check `$val !== null && $val !== ''` instead of `!empty()`.

* **BUG-003 [CRITICAL - Logic] Super Admin Plan Assignment Updates the WRONG Subscription**
  * **File:** `app/Http/Controllers/SuperAdminController.php` (`updateUser`, `assignUserPlan`)
  * **Issue:** Calls `Subscription::updateOrCreate(['user_id' => $user->id], ...)` which updates the *oldest* subscription record, while `User::activeSubscription()` returns `latestOfMany()`. Also fails to cancel previous active subscriptions or reset `messages_used` / `ai_messages_used`.
  * **Fix:** Inside `DB::transaction`, mark previous active/trial subscriptions as `cancelled` and create a fresh active `Subscription` record (or update `$user->activeSubscription`) with reset usage counters.

* **BUG-004 [MEDIUM - Infrastructure] Broken Health Checks & Horizon Locked**
  * **File:** `app/Http/Controllers/SuperAdminController.php` (`index`, `restartWhatsAppSession`), `app/Providers/HorizonServiceProvider.php`
  * **Issue:**
    1. `DB::table('jobs')->count()` reads the SQL `jobs` table instead of Redis/Horizon queues.
    2. `fsockopen('127.0.0.1', 8080)` hardcodes Reverb host/port instead of using `config('reverb')`.
    3. `restartWhatsAppSession` calls `POST /api/sessions/start` without `business_id` instead of `POST /api/sessions/{sessionId}/restart`.
    4. `HorizonServiceProvider::gate()` has an empty email array, locking out even Super Admins in production.
  * **Fix:** Allow `optional($user)->is_super_admin === true` in Horizon gate, query Redis/Horizon metrics, use `config('reverb')`, and call the real `/restart` endpoint.

* **BUG-005 [MEDIUM - UI/UX] SuperAdmin Missing Pagination, Broken Search & Currency Mismatch**
  * **File:** `resources/js/Pages/SuperAdmin/Index.vue`, `resources/js/Layouts/AdminLayout.vue`
  * **Issue:**
    1. Backend paginates `businesses` and `users` (15/page), but the UI renders no pagination links and filters only the 15 rows on page 1 client-side.
    2. User/Assign Plan modals display `$` while Plans tab displays `ج.م`.
    3. `AdminLayout.vue` has a mobile menu button that toggles `isMobileNavOpen` with no mobile drawer in the template.

---

## Stage 1: Landing Page & User Registration (Email / Google / Facebook)

* **BUG-006 [HIGH - Business Logic] Contradictory Registration & Free Trial Policy**
  * **File:** `app/Http/Controllers/Auth/RegisteredUserController.php`, `app/Http/Controllers/Auth/SocialAuthController.php`, `resources/js/Pages/Auth/Register.vue`, `resources/js/Pages/Welcome.vue`
  * **Issue:** Email registration enforces mandatory upfront Fawry payment (unless plan price is 0), while Google/Facebook OAuth grants a free 14-day trial. Users can bypass payment by clicking Google.
  * **Fix:** Unify onboarding: every registration method (Email, Google, Facebook) creates the user, default business, and a unified Free Trial subscription inside a single `OnboardingService` + `DB::transaction`.

* **BUG-007 [HIGH - Security] Missing Session Regeneration & Unverified Account Linking in Social Auth**
  * **File:** `app/Http/Controllers/Auth/SocialAuthController.php`
  * **Issue:**
    1. Neither `handleFacebookCallback` nor `handleGoogleCallback` calls `$request->session()->regenerate()` after `Auth::login()` (session fixation risk).
    2. Facebook login auto-links `facebook_id` to an existing user by email even when Facebook email verification isn't guaranteed, and fabricates `@facebook.vertex.local` emails marked as `email_verified_at = now()`.
  * **Fix:** Regenerate session on social login, ensure clean separation of registration logic, and handle missing emails cleanly.

* **BUG-008 [HIGH - Logic] `Subscription::booted()` Overwrites Admin Overrides on Create**
  * **File:** `app/Models/Subscription.php`
  * **Issue:** `saving` hook checks `$sub->isDirty('plan_id') || (!$sub->exists && $sub->messages_limit === null)` and unconditionally overwrites `messages_limit` and `ai_messages_limit` from the `Plan`.
  * **Fix:** Only auto-fill limits from `Plan` when creating and the attributes were not explicitly passed (or via a dedicated `SubscriptionService::activate()`).

* **BUG-009 [MEDIUM - UI/UX] Unlimited Plans Displayed as "1,000 Messages" + Outdated Landing Page**
  * **File:** `resources/js/Pages/Auth/Register.vue`, `resources/js/Pages/Subscription/Index.vue`, `resources/js/Pages/Welcome.vue`
  * **Issue:**
    1. `(plan.monthly_message_quota ?? 1000)` displays `null` (unlimited) plans as "1,000 messages".
    2. `Welcome.vue` lists USD prices (`$29/$79/$199`), says "4 منصات" in multiple sections instead of 5 (omits TikTok), and claims unimplemented features ("10s ±3s Anti-Ban Jitter", "+340% ROI").

---

## Stage 2: Multi-Tenancy, Store Creation & Switching

* **BUG-010 [CRITICAL - Crash] SQL Crash for Team Members on `SetCurrentBusiness`**
  * **File:** `app/Http/Middleware/SetCurrentBusiness.php` (line 53)
  * **Issue:** Calls `$user->businesses()->where('is_active', true)->first()`. Table `businesses` has NO `is_active` column (`is_active` is on `team_members`). Throws `SQLSTATE[42S22] Column not found`.
  * **Fix:** Remove `where('is_active', true)` from the `businesses()` query (and verify `$user->is_active` on the team member instead).

* **BUG-011 [CRITICAL - Security] Fail-Open Multi-Tenancy Global Scope & IDOR Risk**
  * **File:** `app/Traits/BelongsToBusiness.php`, `config/multitenancy.php`
  * **Issue:**
    1. Global scope only filters when `session('current_business_id')` is truthy. If empty (queues, CLI, new user), queries return ALL businesses' records.
    2. `resolveRouteBinding()` calls `withoutGlobalScopes()`, exposing IDOR whenever a controller omits manual checks.
    3. `spatie/laravel-multitenancy` is unconfigured (`tenant_finder => null`) yet `queues_are_tenant_aware_by_default => true`, which will break queued Jobs that forget `NotTenantAware`.
  * **Fix:** Introduce a `TenantContext` singleton service, replace scattered `authorizeBusiness()` methods with Laravel Policies (`BusinessPolicy`, `ConversationPolicy`, `ContactPolicy`), and disable/remove unused `spatie/laravel-multitenancy` queue awareness.

* **BUG-012 [CRITICAL - Crash] 500 Server Error When Team Members Access Owner-Only Routes**
  * **File:** `routes/web.php`, `app/Http/Controllers/BusinessController.php`, `app/Http/Controllers/SubscriptionController.php`, `app/Http/Controllers/ProfileController.php`
  * **Issue:** Routes are inside `auth:web,team`, yet these controllers call `$request->user()` or `$request->user('web')` which returns `null` for `team` guard users -> fatal null pointer crash.
  * **Fix:** Restrict owner-only routes (`businesses.index/store`, `subscription.*`, `profile.*`) to `auth:web` middleware (or create a dedicated `owner_only` middleware). Keep `businesses.switch` accessible to `auth:web,team`.

* **BUG-013 [MEDIUM - UI/UX] Dead "Upgrade Plan" Button on Businesses Page**
  * **File:** `resources/js/Pages/Businesses/Index.vue`
  * **Issue:** The "ترقية الخطة" button is a plain `<button>` with no handler or route link.
  * **Fix:** Replace with Inertia `<Link :href="route('subscription.index')">`.

---

## Stage 3: Team Members, Auth Guards & Per-Store Roles

* **BUG-014 [CRITICAL - Security] Deactivated Team Members Can Still Log In via `/login`**
  * **File:** `app/Http/Requests/Auth/LoginRequest.php`, `app/Http/Controllers/InboxController.php`, `app/Http/Controllers/TikTokOAuthController.php`, `routes/channels.php`
  * **Issue:**
    1. `LoginRequest::authenticate()` tries `Auth::guard('team')->attempt($credentials)` without checking `is_active === true`.
    2. Dual-guard login doesn't log out the other guard (`web` vs `team`), allowing mixed sessions.
    3. `InboxController::authorizeConversation`, `TikTokOAuthController::authorizeBusiness`, and `routes/channels.php` do not check `$teamMember->is_active`.
  * **Fix:** Add `'is_active' => true` to team login credentials, log out the opposite guard on login, and enforce `is_active` globally via middleware/policies.

* **BUG-015 [CRITICAL - Crash & Architecture] SQL Ambiguous `role` Column + Missing Per-Store Roles**
  * **File:** `app/Http/Controllers/MetaOAuthController.php`, `app/Http/Controllers/ChannelController.php`, `app/Http/Controllers/TeamMemberController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Pages/Team/Index.vue`
  * **Issue:**
    1. Both `team_members` and `business_team_member` have a `role` column. Queries like `whereHas('teamMembers', fn($q) => $q->where('role', 'admin'))` throw MySQL `Column 'role' in where clause is ambiguous`!
    2. `TeamMemberController::store/update` only syncs business IDs and ignores per-store pivot `role`, preventing a member from being `admin` in Store A and `agent` in Store B.
    3. `TeamMemberController::toggleStatus/destroy` lacks protection preventing a team admin from disabling/deleting another team admin.
  * **Fix:** Make `business_team_member.role` the single source of truth for per-store roles, always table-qualify columns (`business_team_member.role`, `team_members.is_active`), and update `Team/Index.vue` to assign a role per selected store.

* **BUG-016 [LOW - UI/UX] Un-debounced Search on Team Page**
  * **File:** `resources/js/Pages/Team/Index.vue`
  * **Issue:** `@input="applyFilters"` triggers a full Inertia GET request on every keystroke.
  * **Fix:** Add a 350ms debounce timer.

---

## Stage 4: Channel Integrations (Meta, TikTok, WhatsApp, Telegram)

### A. Meta (Facebook & Instagram) Bugs
* **BUG-017 [CRITICAL - Integration] Meta OAuth Scopes, Missing `rerequest`, Session Bloat & Ignored Webhook Subscription**
  * **File:** `app/Services/MetaOAuthService.php`, `app/Http/Controllers/MetaOAuthController.php`, `app/Http/Controllers/ChannelController.php`
  * **Issue:**
    1. Requests `pages_manage_posts` unnecessarily (causes Meta permission errors/rejections).
    2. Does not include `auth_type=rerequest`, so declined permissions/pages are never re-prompted.
    3. Stores full pages list (including raw page access tokens) in `session`, causing session overflow on multi-page accounts.
    4. `handleCallback` does not re-authorize the user against `$business`.
    5. `persistAsset` ignores the boolean return of `subscribePageWebhook()` and reports success even when webhook subscription fails.
    6. Dead manual `connectFacebook`/`connectInstagram` endpoints lack cross-business uniqueness checks (causes SQL 500 error) and should be removed in favor of 1-Click OAuth 2.0 ONLY.
    7. Missing `TrustProxies` configuration in `bootstrap/app.php` causes Meta/TikTok OAuth redirect URIs to resolve as `http://` instead of `https://` behind Nginx/Cloudflare reverse proxies.
  * **Fix:** Clean scopes, add `auth_type=rerequest`, store temporary OAuth pages in Redis (`Cache::put`, 10 min TTL), re-authorize user in callback, check & report webhook subscription errors, remove dead manual Meta endpoints (`connectFacebook`/`connectInstagram`), and configure `$middleware->trustProxies(at: env('TRUSTED_PROXIES', '*'))` in `bootstrap/app.php`.

* **BUG-018 [CRITICAL - Integration] Meta Webhook Verification Fails Globally & Hardcoded Secret in Vue**
  * **File:** `app/Services/Channels/MetaChannelService.php`, `resources/js/Components/ChannelGuideModal.vue`
  * **Issue:**
    1. If `meta_webhook_verify_token` is unset in DB and `.env`, `/webhooks/meta` fails verification with `403`.
    2. `ChannelGuideModal.vue` hardcodes `metaVerifyToken = 'vertex_secret_token'` in frontend JS and still shows obsolete manual token instructions.
    3. `sendFacebookMessage` and `sendInstagramMessage` pass `access_token` in URL query string instead of `Authorization: Bearer` header, leave `message.status` as `'sent'` on early failure returns, and omit 24-hour window error handling on Instagram.
    4. Instagram outbound should use `/{linked_facebook_page_id}/messages` (fallback `/me/messages`) and support media attachments (`image`, `audio`, `video`, `file`).

### B. TikTok Bugs
* **BUG-019 [CRITICAL - Integration] Invalid TikTok OAuth v2 Scopes & Missing PKCE**
  * **File:** `app/Services/TikTokOAuthService.php`, `app/Http/Controllers/TikTokOAuthController.php`, `app/Http/Middleware/EnsureActiveSubscription.php`
  * **Issue:**
    1. Hardcodes invalid Login Kit v2 scopes (`comment.list`, `comment.list.manage`, `im.chat`), causing TikTok to reject every OAuth request with `invalid_scope`.
    2. Missing PKCE (`code_challenge` with `S256` & `code_verifier`), required by TikTok OAuth v2.
    3. `getUserInfo` fails entirely if `user.info.profile` (`username`) is not granted.
    4. `tiktok.callback` is missing from `EnsureActiveSubscription` exemptions.
    5. `handleCallback` casts `null` `union_id` to `""` and omits `authorizeBusiness`.
  * **Fix:** Use valid default TikTok v2 scopes (`user.info.basic,user.info.profile`) with SuperAdmin-configurable extra scopes once approved by TikTok Business API, implement full PKCE, gracefully degrade `getUserInfo`, and exempt `tiktok.callback`.

* **BUG-020 [HIGH - Logic] Carbon In-Memory Mutation & Silent Local Mock Masking Real Errors**
  * **File:** `app/Services/Channels/TikTokChannelService.php`, `app/Services/Channels/WhatsAppChannelService.php`
  * **Issue:**
    1. `$account->token_expires_at->subMinutes(5)->isPast()` mutates the model's `token_expires_at` attribute in place.
    2. Both TikTok and WhatsApp services silently fake `status => 'sent'` whenever `app()->environment('local', 'testing')`, hiding real API errors during development.
  * **Fix:** Use `->copy()->subMinutes(5)->isPast()`, mark account disconnected if refresh token fails, and disable fake success mocks unless explicit `CHANNEL_MOCK_MODE=true` is set.

### C. Telegram Bugs
* **BUG-021 [CRITICAL - Security] Telegram Bot Token Leaked into Database & Browser DOM**
  * **File:** `app/Services/Channels/TelegramChannelService.php` (`resolveTelegramFileUrl`)
  * **Issue:** Saves `https://api.telegram.org/file/bot{$botToken}/{$filePath}` directly into `message_attachments.file_path` and renders it in `<img :src>` in the browser, exposing the raw bot token to any agent.
  * **Fix:** Download Telegram media server-side into private storage (3-day retention) and serve via an authenticated Laravel media proxy route. Never store or expose URLs containing `bot_token`.

### D. WhatsApp & `wa-server` Bugs
* **BUG-022 [CRITICAL - Integration & Reliability] `wa-server/server.js` Media Missing, CORS Broken, Silent Message Loss**
  * **File:** `wa-server/server.js`, `resources/js/Pages/Businesses/Channels.vue`
  * **Issue:**
    1. `app.use(cors(...))` runs BEFORE `process.loadEnvFile(...)`, so `CORS_ORIGIN` from `.env` is always ignored.
    2. `messages.upsert` ignores images, voice notes (`audioMessage`), videos, and documents — contradicting the product requirements.
    3. No outbound media sending endpoint exists.
    4. `forwardWebhook()` has an empty `catch (e) {}` — any temporary Laravel hiccup permanently drops customer messages!
    5. Infinite 5-second reconnect loop with no exponential backoff or max retry limit.
    6. No per-session outbound message queue (concurrent sends risk WhatsApp bans).
    7. `Channels.vue` `autoRefreshTimer` calls `POST /whatsapp/qr` every 10s (re-initializing the socket!) instead of polling `GET /whatsapp/status`.

---

## Stage 5: Unified Inbox, Auto-Reply, AI, Voice Notes & Media

* **BUG-023 [CRITICAL - Performance & Stability] Synchronous Webhooks, `sleep()`, and Blocking AI Calls**
  * **File:** `app/Services/AutoReplyService.php`, all `*ChannelService.php`, `app/Events/MessageSent.php`, `config/queue.php`
  * **Issue:** Webhooks synchronously run DB writes, `ShouldBroadcastNow`, `sleep(1..3)`, Groq HTTP calls (up to 30s timeout), and outbound API calls inside the webhook HTTP request -> causes Meta/Telegram/TikTok webhook timeouts & retry storms, and exhausts PHP-FPM workers. Also `config/queue.php` has `after_commit => false`.
  * **Fix:** Webhooks validate signature -> dispatch Queued Job to Redis/Horizon -> return `200 OK` immediately. Remove `sleep()`, set `after_commit => true`, and use Redis debounce buffer + delayed jobs.

* **BUG-024 [CRITICAL - Logic] AI Reads the OLDEST Messages & Duplicates Latest Message**
  * **File:** `app/Services/AiService.php`
  * **Issue:**
    1. `autoReply()` and `suggestReply()` run `->oldest()->limit(10)->get()`, fetching the *first* 10 messages ever sent instead of the *latest* 10!
    2. `autoReply()` appends `$inboundMessage` manually even though it is already saved in DB -> customer's last message is sent twice to Groq.
    3. `summarize()` fetches ALL messages without any limit -> token overflow on long chats.
    4. `Channels.vue` offers deprecated Groq models (`mixtral-8x7b-32768`, `gemma2-9b-it`, `llama-3.2-*`).
  * **Fix:** Use `->latest()->limit(15)->get()->reverse()->values()`, avoid duplicating the last message, cap `summarize()` to last 60 messages (or chunk), and update to active Groq models + Whisper (`whisper-large-v3-turbo`) for voice notes.

* **BUG-025 [CRITICAL - Billing & Quota] Quota Logic Flaws & Unmetered AI Endpoints**
  * **File:** `app/Services/AutoReplyService.php`, `app/Services/MessageQuotaService.php`, `app/Http/Controllers/InboxController.php`
  * **Issue:**
    1. `AutoReplyService::handleInboundDirectMessage` checks regular `canSend()` upfront, blocking AI replies even when AI quota still has balance.
    2. `InboxController::suggestReply` and `summarize` consume Groq API with ZERO quota or daily limit checks.
    3. `MessageQuotaService::canSend()` and `getQuotaSummary()` perform non-atomic monthly quota resets without `DB::transaction`/`lockForUpdate()`.
  * **Fix:** Separate regular vs AI quota checks cleanly, add Redis daily limit for `summarize`, charge `suggestReply` against AI quota (or configurable limit), and make quota resets atomic.

* **BUG-026 [HIGH - Logic] Comment-to-DM Ignores Enable Flag, Duplicates Logic & Lacks Idempotency**
  * **File:** `app/Services/AutoReplyService.php`, `app/Services/Channels/MetaChannelService.php`
  * **Issue:** `handleInboundComment()` never checks `$account->comment_reply_enabled`, never checks `$account->comment_keywords`, and has no deduplication lock on `$commentId`. Meanwhile `MetaChannelService` duplicates ~90 lines of fallback comment logic.
  * **Fix:** Single unified comment handler in `AutoReplyService` with Redis idempotency lock (`comment_handled:{platform}:{commentId}`), strict `comment_reply_enabled` check, and unified keyword matching.

* **BUG-027 [CRITICAL - Security & UX] Reverb Broadcast Leaks Unassigned Chats to Agents & Swallows Send Errors**
  * **File:** `routes/channels.php`, `app/Http/Controllers/InboxController.php`, `resources/js/Pages/Inbox/Index.vue`
  * **Issue:**
    1. Agents subscribe to `business.{businessId}` and `Inbox/Index.vue` pushes any incoming `.message.sent` conversation into the list even if not assigned to them.
    2. `InboxController::sendMessage` broadcasts BEFORE calling `ChannelManager`, catches/swallows all errors (quota/disconnect), returns `200 success`, and forgets `->toOthers()`.
    3. `InboxController::transfer` allows `agent` role to transfer chats to other stores.
    4. `InboxController::index` and `messages` have NO pagination (memory blowup on large stores).
    5. `Inbox/Index.vue` has fake 30s polling that discards response, no race-condition guard when switching chats quickly, audio player doesn't stop on unmount, broken `<img>` when media is missing/expired, hardcoded `'أنت (فريق الدعم)'` for other agents' messages, and unused `Paperclip` upload icon.

* **BUG-028 [HIGH - Logic] Missing Round-Robin, Per-Chat AI Toggle, Human Takeover & Outbound Media**
  * **File:** `app/Http/Controllers/InboxController.php`, `app/Services/AutoReplyService.php`, `database/migrations/`
  * **Issue:** New conversations stay `assigned_to = null` (agents see empty inbox), AI cannot be toggled per chat and interrupts human agents mid-conversation, and agents cannot send product photos/attachments.

* **BUG-029 [HIGH - Logic] Dead `business_ai_settings` Columns & Wrong `has_ai` Prop**
  * **File:** `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Controllers/AiSettingController.php`, `app/Http/Controllers/ChannelController.php`
  * **Issue:** `HandleInertiaRequests` computes `has_ai` from per-store `api_key` instead of centralized Groq setting. `AiSettingController` & `ChannelController` omit `'tiktok'` from default `auto_reply_platforms`.

---

## Stage 6: Contacts, Dashboard & Subscription / Fawry Billing

* **BUG-030 [CRITICAL - Financial] Fawry Production Bugs (Fake Reference Codes, No Amount Verification, Double Activation)**
  * **File:** `app/Services/FawryService.php`, `app/Http/Controllers/Webhooks/FawryWebhookController.php`
  * **Issue:**
    1. In `live` mode, if Fawry API call fails, `FawryService` generates a FAKE reference number (`'98'.rand(...)`) and displays it to the customer!
    2. `FawryWebhookController::handle` queries the DB before verifying the webhook signature.
    3. `verifyWebhookSignature` never checks that `paymentAmount` matches `$transaction->amount`.
    4. `handleSuccessfulPayment` lacks `DB::transaction` + `lockForUpdate()`, risking duplicate subscriptions on concurrent webhooks, and doesn't deactivate old subscriptions.

* **BUG-031 [HIGH - Business Logic] Subscription Expiry Blocks Read-Only Access**
  * **File:** `app/Http/Middleware/EnsureActiveSubscription.php`
  * **Issue:** Expired owners are hard-redirected and team members get `403`, preventing them from reading incoming customer messages.
  * **Fix:** Implement Read-Only Mode: allow viewing Inbox/Contacts/Dashboard with an upgrade banner; block outbound sending, AI, auto-replies, and resource creation.

* **BUG-032 [CRITICAL - Performance] 55+ Queries & Full Table Scan on Every Dashboard Load**
  * **File:** `app/Http/Controllers/DashboardController.php`
  * **Issue:**
    1. `generateTimeSeriesPerformance` runs a 14-day loop × 3 `whereDate` queries = 42 unindexed queries per page load.
    2. `calcAvgResponseTime` chunks EVERY conversation in the store's history and loads 10 messages each on every refresh!
  * **Fix:** Replace with 3 `GROUP BY DATE(created_at)` range queries, store `first_response_at` on `conversations` for a single SQL `AVG()`, and cache dashboard metrics in Redis for 5 minutes.

* **BUG-033 [MEDIUM - Security & UI/UX] Contacts CSV Formula Injection, Missing `Contacts/Show.vue`, Direct Prop Mutation**
  * **File:** `app/Http/Controllers/ContactController.php`, `resources/js/Pages/Contacts/Index.vue`
  * **Issue:**
    1. `export()` doesn't neutralize cells starting with `=`, `+`, `-`, `@` (Excel CSV injection).
    2. `show()` renders `Contacts/Show` Vue component which does not exist.
    3. `Contacts/Index.vue` mutates `props.contacts.data[idx]` directly and uses native `alert()`.

---

## Stage 7: Cross-Cutting Frontend & UI/UX Bugs

* **BUG-034 [MEDIUM - UI/UX] Invalid Tailwind Utility Classes Breaking Dark Theme Styling**
  * **Files:** `AuthenticatedLayout.vue`, `Inbox/Index.vue`, `Businesses/Index.vue`, `Dashboard.vue`, `Contacts/Index.vue`, `Team/Index.vue`, `SuperAdmin/Index.vue`, `Register.vue`
  * **Issue:** Uses undefined classes (`slate-850`, `slate-750`, `slate-925`, `sky-850`, `pink-850`, `cyan-850`, `py-0.2`, `w-84`, `w-92`, `backdrop-blur-xs`, `shadow-xs`, `r-5`) which render with no styles.

* **BUG-035 [MEDIUM - UI/UX] Sidebar Shows Unauthorized Links to Agents & Hides AI Quota**
  * **File:** `resources/js/Layouts/AuthenticatedLayout.vue`
  * **Issue:**
    1. "قنوات التواصل" and "المساعد الذكي (AI)" links are shown to `agent`/`supervisor` roles who get `403` when clicking them.
    2. Sidebar quota progress bar only displays regular messages quota and omits AI messages quota.

* **BUG-036 [MEDIUM - UI/UX] Inaccurate Copy & Missing Chart Tooltip in Dashboard**
  * **File:** `resources/js/Pages/Dashboard.vue`
  * **Issue:** Mentions "Gemini 2.5 Flash" (actual provider is Groq) and "Regex" (unsupported), and tracks `hoveredIndex` on the SVG chart without rendering a tooltip.

* **BUG-037 [LOW - UI/UX] Unthemed English Breeze Pages & Orphaned `AiSettings/Index.vue`**
  * **Files:** `resources/js/Pages/Profile/Edit.vue` (and Partials), `Auth/ConfirmPassword.vue`, `Auth/VerifyEmail.vue`, `AiSettings/Index.vue`, `Components/ChannelGuideModal.vue`
  * **Issue:** Light-mode English Breeze templates clash with the Dark RTL Arabic app; `AiSettings/Index.vue` is dead code; `ChannelGuideModal.vue` documents removed manual Meta token forms.
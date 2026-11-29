# VERTEX Omnichannel SaaS — Active Bug Audit & System Improvement Plan

> **Audit Scope:** Full-stack review of `back/` (Laravel 13 REST API + Horizon + Reverb), `front/` (Vue 3 + Ionic + Capacitor), and `wa-server/` (Node.js Baileys microservice).  
> **Note:** Most historical items in `bug-report.md` and `decoupling-plan.md` have already been implemented. This plan focuses exclusively on **active bugs, regressions, security gaps, and architectural improvements currently present in the codebase**.

---

## Executive Summary

| Priority | Category | Count | Key Impact |
| :--- | :--- | :---: | :--- |
| **P0 — Critical** | Broken Production Flows & Mismatches | 7 | Fawry live mode blocked, WhatsApp fake QR in prod, store switcher broken on Channels/Inbox, webhook secret mismatch |
| **P1 — High** | Security & Data Integrity | 6 | SSRF in media downloader, plaintext secrets in DB, missing API rate limits, SQL 500 on duplicate contacts |
| **P2 — Medium** | Functional & UX Defects | 6 | Ignored AI reply delay, missing phone-sent WA sync, client-only Inbox filters, missing 404 route |
| **P3 — Cleanup & Scale** | Performance, Tech Debt & DevOps | 6 | Uncached `SystemSetting`, worktree autoloader hack, dead Breeze/Spatie packages, frontend tests & CI |

---

## Phase 1 (P0): Critical Production & Integration Bugs

### 1.1 Fawry Live Mode Rejected by Validation (`production` vs `live`)
* **Files:** `front/src/views/SuperAdminView.vue`, `back/app/Http/Controllers/Api/V1/SuperAdminController.php`, `back/app/Services/FawryService.php`
* **Root Cause:** `SuperAdminView.vue` sends `mode: 'production'` from the Fawry dropdown (`<option value="production">`), whereas `SuperAdminController::updateFawrySettings()` validates `'mode' => ['required', 'in:sandbox,live']` and `FawryService` checks `$config['mode'] === 'live'`.
* **Fix:**
  * Change the option value and badge condition in `SuperAdminView.vue` from `'production'` to `'live'`.
  * Add a feature test verifying `POST /api/v1/admin/fawry/settings` with `mode: 'live'`.

### 1.2 Fawry Callback Status Casing Mismatch (`paid` vs `PAID`) & Missing Mobile Deep Link
* **Files:** `back/app/Http/Controllers/Webhooks/FawryWebhookController.php`, `back/app/Services/FawryService.php`, `back/app/Http/Controllers/Api/V1/SubscriptionController.php`, `front/src/views/auth/OAuthCallbackView.vue`, `front/src/views/SubscriptionView.vue`
* **Root Cause:**
  1. `FawryWebhookController::callback()` sets `'payment_status' => 'paid'` (lowercase), but `OAuthCallbackView.vue` and `SubscriptionView.vue` check `=== 'PAID'` (uppercase), so payment success banners/toasts never display.
  2. `FawryService::createSubscriptionCharge()` hardcodes `$returnUrl = url('/subscription/callback?ref='.$merchantRefNum)` without forwarding `client=mobile`, breaking Capacitor mobile return deep links (`vertex://oauth/callback`).
* **Fix:**
  * Normalize `payment_status` checks to lowercase (`'paid'`) in `OAuthCallbackView.vue` and `SubscriptionView.vue`.
  * Accept optional `client` (`web|mobile`) in `SubscriptionController::checkout()`, pass it to `FawryService::createSubscriptionCharge()`, and append `&client=mobile` to `$returnUrl` when initiated from Capacitor.

### 1.3 Sidebar Business Switcher Broken on `ChannelsView` & `InboxView` (Payload Mismatch)
* **Files:** `front/src/layouts/AppShellLayout.vue`, `front/src/views/ChannelsView.vue`, `front/src/views/InboxView.vue`, `front/src/views/TeamView.vue`
* **Root Cause:**
  * `AppShellLayout.vue` emits `emit('business-switched', id)` (a primitive integer ID).
  * `ChannelsView.vue` (`handleBusinessSwitch(switched)`) checks `switched?.id`, which is always `undefined` — so switching stores from the sidebar while on `/businesses/:id/channels` reloads the **old** store's channels instead of navigating to the new store.
  * `InboxView.vue` (`handleBusinessSwitched(newBiz)`) similarly checks `newBiz?.id`.
  * `TeamView.vue` does not listen to `@business-switched` at all, leaving per-store role stats stale.
* **Fix:**
  * Standardize `AppShellLayout.vue` to emit `emit('business-switched', authStore.currentBusiness)` (or accept `typeof val === 'object' ? val?.id : val` in all listeners).
  * Add `@business-switched="fetchTeam"` to `TeamView.vue`.

### 1.4 Unguarded Mock WhatsApp QR Code Fallback in Production
* **Files:** `back/app/Services/Channels/WhatsAppChannelService.php` (`requestQrCode`)
* **Root Cause:** If `wa-server` is unreachable or returns an error, `requestQrCode()` silently falls back to generating a fake QR string (`https://wa.me/settings/linked_devices?auth=vertex_...`) even in **production**, causing merchants to scan an unconnectable QR code.
* **Fix:**
  * Guard the mock QR fallback strictly behind `config('services.channel_mock_mode') === true && app()->environment('local', 'testing')`.
  * Otherwise, return a structured error response (`503` / `502`) so the UI displays a clear Arabic message that the WhatsApp service is temporarily unavailable.

### 1.5 `wa-server` vs Laravel Webhook Secret Mismatch
* **Files:** `wa-server/server.js`, `back/app/Http/Controllers/Webhooks/WhatsAppWebhookController.php`
* **Root Cause:** `WhatsAppWebhookController` prefers `WHATSAPP_WEBHOOK_SECRET` over `WHATSAPP_SERVER_API_KEY`, while `wa-server/server.js` only sends `x-api-key: API_KEY` and never reads `WHATSAPP_WEBHOOK_SECRET`. Setting both env vars in production causes 100% of WhatsApp webhooks to fail with `403`.
* **Fix:**
  * Read `const WEBHOOK_SECRET = process.env.WHATSAPP_WEBHOOK_SECRET || API_KEY;` in `wa-server/server.js` and send both `x-webhook-secret: WEBHOOK_SECRET` and `x-api-key: API_KEY` in `forwardWebhook()`.

### 1.6 Wrong Field Name for Instagram Fallback Handle in `ChannelsView.vue`
* **Files:** `front/src/views/ChannelsView.vue`
* **Root Cause:** Displays `@{{ instagram.username || instagram.instagram_account_id }}`, but the model/database column is `instagram_business_id`.
* **Fix:** Replace `instagram.instagram_account_id` with `instagram.instagram_business_id`.

### 1.7 SuperAdmin Plan Modal Blocks `0` Quota Input (`min="1"`)
* **Files:** `front/src/views/SuperAdminView.vue`
* **Root Cause:** `monthly_message_quota`, `monthly_ai_quota`, and `daily_summarize_limit` inputs have `min="1"`, preventing Super Admins from setting a `0` quota (e.g., a plan with no AI replies), even though the backend explicitly supports `min:0`.
* **Fix:** Change `min="1"` to `min="0"` on those three quota inputs in `SuperAdminView.vue`.

---

## Phase 2 (P1): Security & Data Integrity Hardening

### 2.1 Fix SSRF Vulnerability in `MediaStorageService::isSafeRemoteUrl()`
* **Files:** `back/app/Services/MediaStorageService.php`
* **Root Cause:** Only checks 5 literal hostnames (`localhost`, `127.0.0.1`, `::1`, `0.0.0.0`, `169.254.169.254`). Vulnerable to `127.0.0.2`, private RFC1918 IPs (`10.x`, `172.16-31.x`, `192.168.x`), DNS rebinding, and HTTP 302 redirects to internal services.
* **Fix:**
  * Resolve DNS via `gethostbynamel($host)` (and `dns_get_record(..., DNS_AAAA)`) and reject any IP failing `filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)`.
  * Disable automatic redirects or validate redirect target hosts before following.

### 2.2 Encrypt Sensitive `SystemSetting` Secrets & Fix Broken `SystemSetting::set()` Call Signatures
* **Files:** `back/app/Models/SystemSetting.php`, `back/tests/Feature/Auth/SocialAuthTest.php`, `back/tests/Feature/PerBusinessAiChannelsTest.php`, `back/tests/Feature/PhaseFiveAsyncMediaAiPipelineTest.php`
* **Root Cause:**
  1. API secrets (`meta_app_secret`, `tiktok_client_secret`, `google_client_secret`, `groq_api_key`, `fawry_security_key`) are stored in **plaintext** in `system_settings.value`.
  2. Several tests call `SystemSetting::set('groq_api_key', '...', true)` assuming the 3rd argument is `$encrypt`, when it is actually `string $group = 'general'` (storing `'1'` as the group).
  3. Every `SystemSetting::get()` executes an uncached DB query.
* **Fix:**
  * Encrypt secret keys automatically using `Crypt::encryptString()` / `Crypt::decryptString()` (with graceful plaintext fallback during migration) for a defined allowlist of secret keys (`SECRET_KEYS`).
  * Cache `SystemSetting::get()` in Redis/Cache (`Cache::rememberForever("system_setting:{$key}", ...)`) and invalidate on `SystemSetting::set()`.
  * Fix all `SystemSetting::set(..., true)` calls in tests to pass the proper group string (`'meta'`, `'groq'`).

### 2.3 Add Rate Limiting (`throttle`) to Public Auth & OAuth Endpoints
* **Files:** `back/routes/api.php`
* **Root Cause:** `POST /api/v1/auth/register`, `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password`, and `POST /api/v1/oauth/exchange` have no `throttle` middleware, risking account spam, email flooding, and brute-force abuse.
* **Fix:** Apply `throttle:10,1` (or named `RateLimiter::for(...)` definitions in `AppServiceProvider`) on public auth/OAuth routes and reasonable burst limits on webhook routes.

### 2.4 Handle Duplicate Contacts Gracefully (Prevent SQL 500)
* **Files:** `back/app/Http/Controllers/Api/V1/ContactController.php`
* **Root Cause:** `ContactController::store()` inserts directly into `contacts` without checking the unique constraint `(business_id, platform, platform_sender_id)`, throwing a 500 error on duplicates.
* **Fix:** Validate uniqueness scoped to `business_id` and `platform`, or return a clean `422` Arabic validation message (`جهة الاتصال مسجلة بالفعل على هذه المنصة.`).

### 2.5 Fix `401` Interceptor & Token Expiration Policy
* **Files:** `front/src/services/api.js`, `back/config/sanctum.php`
* **Root Cause:**
  1. `api.js` only triggers logout when `status === 401 && code === 'UNAUTHENTICATED'`. Any `401` without that exact `code` leaves the frontend stuck in a broken authenticated state.
  2. `config/sanctum.php` sets `'expiration' => null` (tokens live forever).
* **Fix:**
  * Trigger `handlers.onUnauthorized?.()` on any `status === 401` (except during explicit login attempts).
  * Configure a sensible Sanctum token TTL via env (`SANCTUM_EXPIRATION`, e.g., 30 days) and schedule `sanctum:prune-expired` daily in `back/routes/console.php`.

### 2.6 Wrap `InboxController::transfer` in `DB::transaction()` & Broadcast Update
* **Files:** `back/app/Http/Controllers/Api/V1/InboxController.php`
* **Root Cause:** Merging/moving messages and deleting the source conversation runs outside a DB transaction and does not broadcast `ConversationUpdated` to either store.
* **Fix:** Wrap transfer logic in `DB::transaction()` and dispatch `ConversationUpdated` for the target conversation after commit.

---

## Phase 3 (P2): Functional & UX Defects

### 3.1 Honor Merchant's `reply_delay_seconds` in AI Debounce Buffer
* **Files:** `back/app/Services/AutoReplyService.php`
* **Root Cause:** `enqueueAiBuffer()` hardcodes `self::AI_BUFFER_DELAY_SECONDS` (6s) and ignores `$aiSetting->reply_delay_seconds` (configurable 0–60s in `ChannelsView.vue`).
* **Fix:** Read `$delay = max(2, min(60, (int) ($aiSetting->reply_delay_seconds ?? self::AI_BUFFER_DELAY_SECONDS)))` when delaying `ProcessBufferedAiReplyJob`. Also re-verify `isWithinWorkingHours($aiSetting)` inside `ProcessBufferedAiReplyJob::handle()`.

### 3.2 Sync Phone-Sent WhatsApp Replies (`is_from_me`) & Trigger 2-Hour AI Pause
* **Files:** `wa-server/server.js`, `back/app/Services/Channels/WhatsAppChannelService.php`
* **Root Cause:** `wa-server/server.js` skips all `if (msg.key.fromMe) continue;`, even though `WhatsAppChannelService` already has `is_from_me` sync logic and unit tests. Merchants replying from their physical WhatsApp phone don't see those replies in Vertex Inbox, and AI continues replying over them.
* **Fix:**
  * Forward `msg.key.fromMe` events from `wa-server` with `is_from_me: true` (excluding status/group JIDs).
  * Deduplicate by `platform_message_id` (already handled in `WhatsAppChannelService`) so messages sent from Vertex aren't duplicated, and set `ai_paused_until = now()->addHours(2)` when a human replies from the phone.

### 3.3 Server-Side Filtering in `InboxView.vue` & Echo `X-Socket-ID` Header
* **Files:** `front/src/views/InboxView.vue`, `front/src/services/api.js`
* **Root Cause:**
  1. Clicking platform or status filters in `InboxView.vue` only filters the first 30 loaded conversations client-side instead of calling `GET /api/v1/inbox?platform=...&status=...`.
  2. `api.js` never attaches `X-Socket-ID: getEcho()?.socketId()`, making Laravel's `broadcast(...)->toOthers()` ineffective.
* **Fix:**
  * Trigger `refreshConversationsSilently()` (resetting to page 1) whenever `selectedPlatform` or `selectedStatus` changes.
  * Attach `X-Socket-ID` in `api.js`'s request interceptor whenever Echo has an active socket ID.
  * Add a "Retry Send" button on messages with `status === 'failed'` in `InboxView.vue`.

### 3.4 Align `User::canCreateBusiness()` with Read-Only Subscription Enforcement
* **Files:** `back/app/Models/User.php`
* **Root Cause:** `canCreateBusiness()` returns `true` for unpaid users with 0 businesses, causing `BusinessesView.vue` to show the "New Store" button even though `POST /api/v1/businesses` blocks it with `402`.
* **Fix:** Return `false` in `canCreateBusiness()` when `!$this->is_super_admin && !$this->activeSubscription()->exists()`.

### 3.5 Add Catch-All 404 Route in Vue Router
* **Files:** `front/src/router/index.js`
* **Root Cause:** Navigating to an unknown path renders an empty screen.
* **Fix:** Add `{ path: '/:pathMatch(.*)*', redirect: { name: 'dashboard' } }` (or a dedicated dark RTL `NotFoundView.vue`).

### 3.6 `DashboardService` Cache Invalidation on Channel/Rule Changes
* **Files:** `back/app/Http/Controllers/Api/V1/ChannelController.php`, `back/app/Services/DashboardService.php`
* **Root Cause:** Connecting/disconnecting a channel or toggling auto-reply rules leaves stale counts on Dashboard for up to 5 minutes.
* **Fix:** Call `Cache::forget("dashboard_stats:{$business->id}")` on channel connect/disconnect and auto-reply rule mutations.

---

## Phase 4 (P3): Architecture Cleanup, Performance & DevOps

### 4.1 Remove Worktree Autoloader Hack from `bootstrap/app.php`
* **Files:** `back/bootstrap/app.php`, `back/tests/bootstrap.php`, `back/tests/TestCase.php`
* **Issue:** Custom `spl_autoload_register(..., prepend: true)` in `back/bootstrap/app.php` runs on every production HTTP request and bypasses Composer's optimized classmap (`composer dump-autoload -o`).
* **Fix:** Remove the manual `spl_autoload_register` block from `back/bootstrap/app.php` and rely on standard PSR-4 Composer autoloading.

### 4.2 Remove Unused Legacy Code & Dependencies
* **Files:** `back/composer.json`, `back/config/multitenancy.php`, `back/database/migrations/landlord/`, `back/app/Http/Requests/Auth/LoginRequest.php`, `back/app/Http/Requests/ProfileUpdateRequest.php`, `back/public/sw.js`, `back/public/manifest.webmanifest`
* **Fix:**
  * `composer remove spatie/laravel-multitenancy` and `composer remove --dev laravel/breeze`.
  * Delete unused `config/multitenancy.php`, `database/migrations/landlord/`, `LoginRequest.php`, `ProfileUpdateRequest.php`, `public/sw.js`, and `public/manifest.webmanifest`.
  * Plan a clean follow-up migration to drop duplicate legacy columns from `business_ai_settings` (`is_enabled`, `model`, `system_prompt`, `api_key`, `provider`).

### 4.3 Production Mobile & Release Hardening (`front/`)
* **Files:** `front/android/app/build.gradle`, `front/capacitor.config.json`, `front/package.json`
* **Fix:**
  * Enable ProGuard/R8 (`minifyEnabled true`, `shrinkResources true`) for Android release builds.
  * Fix `ExampleInstrumentedTest.java` package assertion (`com.vertex.app`).
  * Add `vitest` + `@vue/test-utils` + `eslint` to `front/package.json` with smoke tests for `auth` store, `api.js` interceptors, and `OAuthCallbackView`.

### 4.4 Observability, Backups & CI/CD Pipeline
* Add GitHub Actions workflow running:
  1. `back`: `vendor/bin/pint --test` + `php artisan test`
  2. `front`: `npm ci && npm run build` + `vitest run`
  3. `wa-server`: `node --check server.js`
* Add structured health check endpoint (`GET /api/v1/health` or extend `/up`) verifying DB, Redis, and Horizon connectivity for uptime monitors.

---

## Recommended Execution Order

1. **Sprint 1 (P0 — Immediate Production Fixes):** Items `1.1` through `1.7` (all high-impact, low-risk, immediately testable).
2. **Sprint 2 (P1 — Security & Integrity):** Items `2.1` through `2.6` (SSRF protection, encrypted/cached `SystemSetting`, API throttling, duplicate contact handling, `401` interceptor).
3. **Sprint 3 (P2 — Functional & UX Polish):** Items `3.1` through `3.6` (AI delay wiring, phone-sent WA sync, server-side inbox filtering, `X-Socket-ID`, 404 route, dashboard cache invalidation).
4. **Sprint 4 (P3 — Cleanup & CI/CD):** Items `4.1` through `4.4` (remove autoloader hack & dead dependencies, Android release config, frontend tests & GitHub Actions).
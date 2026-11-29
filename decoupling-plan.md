# VERTEX SaaS — AI-Executable Decoupling Master Plan (`back` + `front` + `wa-server`)

> **Purpose:** This document is a deterministic, step-by-step engineering specification designed for autonomous or semi-autonomous AI execution. It decouples the VERTEX SaaS monolith in `d:\vertex` into three isolated services (`back/`, `front/`, `wa-server/`), resolves all remaining defects from `bug-report.md` and `bug-report-2.md`, and preserves **100% feature parity** across Web, Android, and iOS.

---

## 1. Pre-Decided Architecture Decisions (ADRs)

To prevent execution stalls, the following architectural decisions are **locked**:

| Decision | Locked Specification |
| :--- | :--- |
| **Git Strategy** | Keep `main` clean at `0fb813c`. Move all current uncommitted WIP (51 files + Jobs/Services) onto `feat/ionic-vue-decoupled` in Phase 0. Commit after every completed phase. |
| **API Strategy (Zero-Spaghetti)** | **Do NOT** mix `Inertia::render()` and `response()->json()` inside existing controllers. Create clean, thin JSON controllers under `back/app/Http/Controllers/Api/V1/` that delegate to existing Services/Policies. Delete legacy Inertia controllers/views in Phase 6. |
| **Auth & Multi-Guard** | Use **Laravel Sanctum v4** polymorphic tokens on both `App\Models\User` and `App\Models\TeamMember`. Assign explicit token abilities: `['role:owner']`, `['role:team']`, `['role:super_admin']`. Zero PHP `session()` usage in `/api/v1/*`. |
| **SuperAdmin Scope** | Included inside `front/` (lazy-loaded route group `/admin/*`), visible only when authenticated with `role:super_admin`. Responsive on Web & Mobile (working mobile drawer). |
| **Mobile Deep Link** | Custom URL scheme: `vertex://oauth/callback?code=...` (Android Intent Filter + iOS `CFBundleURLTypes`). |
| **iOS Build on Windows** | Generate and sync `front/ios/` via Capacitor CLI on Windows (`npx cap add ios && npx cap sync`). Final `.ipa` compilation runs on macOS/CI later. |
| **UI / Theme Standard** | Arabic RTL (`dir="rtl" lang="ar"`), dark theme (`slate-950` / `slate-900` / `slate-800`), valid Tailwind classes only. **Zero** `window.alert()` or `window.confirm()` (use Ionic `toastController` / `alertController`). |

---

## 2. Hard Invariants (Non-Negotiable Rules for the AI)

1. **One Phase at a Time:** Never start Phase $N+1$ until every command in Phase $N$'s **Exit Gate** passes.
2. **Zero Secret Leakage:** Never return `meta_app_secret`, `tiktok_client_secret`, `google_client_secret`, `groq_api_key`, `fawry_security_key`, or `bot_token` in any JSON response or URL query string (`?access_token=`). Expose only boolean masks (`has_meta_secret`, etc.).
3. **Explicit SQL Column Qualification:** Always qualify `business_team_member.role` and `team_members.is_active` in joins/queries to prevent MySQL ambiguity errors.
4. **Zero `sleep()` in HTTP/Webhooks:** All AI generation, media downloads, and outbound channel dispatches must run asynchronously via **Redis + Laravel Horizon**.
5. **Production Mock Guard:** Never generate fake Fawry references or fake `sent` statuses unless `config('services.channel_mock_mode') === true && app()->environment(['local', 'testing'])`.
6. **Media Security on Mobile/Web:** Never expose raw storage paths. Return a short-lived `signed_preview_url` (15-min TTL via `/media/signed/{attachment}`) inside message JSON payloads so `<img>`, `<audio>`, and `<video>` work seamlessly in Capacitor WebViews without custom auth headers.

---

## 3. Target Workspace & Environment Matrix

```text
d:\vertex\
├── back\          # Laravel 13 REST API + Horizon + Reverb + Webhooks + PHPUnit
├── front\         # Vue 3 + Ionic Vue + Capacitor (Web/Android/iOS) + Pinia + Tailwind
├── wa-server\     # Node.js Baileys WhatsApp Microservice
├── bug-report.md
├── bug-report-2.md
├── decoupling-plan.md
└── .gitignore
```

### Cross-Service Environment Contract

| Service | Key Env Variables | Target / Notes |
| :--- | :--- | :--- |
| `back/.env` | `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, `CORS_ALLOWED_ORIGINS`, `REVERB_ALLOWED_ORIGINS`, `WA_SERVER_URL`, `WA_API_KEY` | Allow `http://localhost:5173`, `capacitor://localhost`, `http://localhost`, and production web origin. |
| `front/.env` | `VITE_API_URL`, `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | Points to `back` API and Reverb WS server. |
| `wa-server/.env` | `PORT`, `API_KEY`, `CORS_ORIGIN`, `LARAVEL_WEBHOOK_URL` | Loads `./.env` first, falls back to `../back/.env`. |

---

## 4. Standardized API Contract (Enforce Across All `/api/v1` Endpoints)

### Required Request Headers
- `Accept: application/json`
- `Authorization: Bearer <sanctum_token>` (authenticated routes)
- `X-Business-Id: <int>` (tenant-scoped routes; falls back to actor's first accessible business if omitted)

### Response Envelopes
- **Success (Single / Action):** `{ "data": { ... }, "message": "optional" }`
- **Success (Paginated):** Standard Laravel `ResourceCollection` (`{ "data": [...], "links": {...}, "meta": {...} }`)
- **Validation Error (`422`):** `{ "message": "...", "errors": { "field": ["..."] } }`
- **Unauthenticated (`401`):** `{ "message": "Unauthenticated.", "code": "UNAUTHENTICATED" }`
- **Read-Only Subscription (`402`):** `{ "message": "...", "code": "SUBSCRIPTION_READ_ONLY" }`
- **Inactive Team Member (`403`):** Revoke current token immediately + `{ "message": "...", "code": "ACCOUNT_DISABLED" }`

---

## 5. Execution Phases

### Phase 0: Branch Isolation & Monorepo Restructuring
**Goal:** Safeguard `main` (`0fb813c`) and relocate Laravel into `back/` without breaking existing tests.

**Tasks:**
1. Create and switch branch: `git checkout -b feat/ionic-vue-decoupled`.
2. Commit current uncommitted WIP (Phase 4, Phase 5, partial Phase 7) with message: `chore: checkpoint WIP fixes before decoupling`.
3. Create `back/` and `git mv` all Laravel directories/files (`app`, `bootstrap`, `config`, `database`, `public`, `resources`, `routes`, `storage`, `tests`, `artisan`, `composer.json`, `composer.lock`, `phpunit.xml`, `boost.json`, `.env.example`, `package.json`, `vite.config.js`, etc.) into `back/`.
4. Move untracked local files (`.env`, `vendor/`, `node_modules/`) into `back/`.
5. Keep `wa-server/` at root; create empty `front/` directory.
6. Update root `.gitignore` for `back/vendor`, `back/.env`, `back/storage/*.key`, `front/node_modules`, `front/dist`, `front/android/.gradle`, `front/ios/Pods`, `wa-server/node_modules`, `wa-server/sessions`, `wa-server/.env`.

**Exit Gate:**
- [x] `cd back && php artisan test` passes with zero regressions.
- [x] `git status` is clean; commit: `refactor: move Laravel monolith into back/ directory`.

---

### Phase 1: Close All Remaining Backend & `wa-server` Defects
**Goal:** Eliminate every open defect from `bug-report.md` and `bug-report-2.md` before building the API layer.

#### 1.1 `wa-server/server.js` (`BUG-022` — Full Phase 6)
- [x] **Env Load Order:** Move `process.loadEnvFile(...)` (loading `./.env`, fallback `../back/.env`) to the top of the file **before** `app.use(cors(...))` and reading `PORT`, `API_KEY`, `CORS_ORIGIN`.
- [x] **Inbound Media (`messages.upsert`):** Import `downloadMediaMessage` from `@whiskeysockets/baileys`. Handle `imageMessage`, `audioMessage` (including `ptt`), `videoMessage`, `documentMessage`. Enforce **15MB max buffer**, encode to `base64`, and send `media: { type, mimetype, filename, base64 }` in webhook payload.
- [x] **Outbound Media (`POST /api/sessions/:sessionId/messages`):** Support `media_url`, `media_type` (`image`|`audio`|`video`|`document`), `caption`, `filename` alongside existing `text`. Map to Baileys payloads (`{ image: { url }, caption }`, `{ audio: { url }, mimetype, ptt: true }`, `{ video: { url }, caption }`, `{ document: { url }, fileName, mimetype }`).
- [x] **Per-Session Serial Queue:** Implement `Map<sessionId, Promise>` queue chaining outbound sends per session with human typing simulation to prevent socket collisions and bans.
- [x] **Resilient `forwardWebhook()`:** Replace empty `catch (e) {}` with 3 retries using delays `[1000, 3000, 7000]` ms and structured error logging.
- [x] **Reconnect Exponential Backoff:** In `connection.update`, replace fixed 5s reconnect loop with exponential backoff (`5s, 10s, 20s, 40s`, cap `60s`, max 10 attempts); reset attempt counter on `connection === 'open'`.

#### 1.2 Backend Service & Controller Fixes (Phase 7 Remainder)
- [x] **`DashboardController` (`BUG-032`):**
  - Cache stats in Redis for 5 minutes under `dashboard_stats:{$businessId}`.
  - Replace 42-query loop in `generateTimeSeriesPerformance()` with 3 `GROUP BY DATE(created_at)` queries (messages, conversations, contacts over last 14 days).
  - Replace `calcAvgResponseTime()` with single SQL query: `AVG(TIMESTAMPDIFF(MINUTE, created_at, first_response_at))`.
  - Compute real `delivery_rate` from `messages.status`; delete hardcoded `roi_multiplier: 3.8`.
- [x] **`ContactController` (`BUG-033`):**
  - Sanitize CSV export cells: prefix values starting with `=`, `+`, `-`, `@`, `\t`, `\r` with `'`.
  - Remove broken `Inertia::render('Contacts/Show')` reference.
- [x] **`SuperAdminController` (`BUG-005`):**
  - Add server-side search (`businesses_search`, `users_search`) alongside existing pagination (`businesses_page`, `users_page`).

**Exit Gate:**
- [x] `cd back && php artisan test` passes (add unit/feature tests for Dashboard query count/cache, CSV formula sanitization, and SuperAdmin search).
- [x] `cd wa-server && node --check server.js` passes cleanly.
- [x] Commit: `fix: complete Phase 6 wa-server upgrades and Phase 7 backend fixes`.

---

### Phase 2: Build Stateless REST API (`back/routes/api.php` + Sanctum + Reverb)
**Goal:** Expose 100% of application functionality via `/api/v1/*` using Sanctum tokens, Redis OAuth handoffs, and Reverb token auth.

#### 2.1 Core API Infrastructure
- [x] Install/configure API routing in `back/bootstrap/app.php` (`api: __DIR__.'/../routes/api.php'`), publish `personal_access_tokens` migration, `config/sanctum.php`, and `config/cors.php`.
- [x] Add `Laravel\Sanctum\HasApiTokens` to `App\Models\User` and `App\Models\TeamMember`.
- [x] Create middleware **`EnsureActiveApiActor`**: if `$request->user() instanceof TeamMember && !$request->user()->is_active`, delete current token and return `403` (`ACCOUNT_DISABLED`).
- [x] Create middleware **`ResolveApiBusiness`**: read `X-Business-Id` header, validate ownership/active team membership/super-admin access, fallback to first accessible business, bind `TenantContext` without PHP `session()`.
- [x] Update `writable_subscription` middleware to return `402` (`SUBSCRIPTION_READ_ONLY`) for API requests.
- [x] Configure Reverb & Echo:
  - Update `back/routes/channels.php` to use `['guards' => ['sanctum']]`.
  - Register `/api/broadcasting/auth` with `['auth:sanctum', EnsureActiveApiActor::class]`.
  - Update `REVERB_ALLOWED_ORIGINS` in `config/reverb.php` to include web + Capacitor origins.

#### 2.2 Auth, Bootstrap & Redis OAuth Handoff
- [x] **`/api/v1/auth/*`:** `register` (via `OnboardingService`), `login` (owner), `team/login` (strict `is_active === true`), `admin/login` (strict `is_super_admin === true`, ability `role:super_admin`), `logout`, `forgot-password`, `reset-password`, `email/verification-notification`, `confirm-password`.
- [x] **`GET /api/v1/bootstrap`:** Return exact parity payload matching `HandleInertiaRequests`: `auth` (actor + boolean capability flags `is_owner`, `is_team`, `role`, `is_super_admin`, `can_manage_team`, `can_manage_channels`, `can_manage_businesses`, `can_view_all_conversations`), `currentBusiness`, `businesses`, `has_ai`, `subscription_state`, `message_quota`, `google_auth_enabled`.
- [x] **Stateless OAuth Flow (Google, Facebook, Meta Channels, TikTok Channels):**
  1. Init endpoints returning `{ "data": { "url": "..." } }`:
     - `GET /api/v1/auth/google/url?client=web|mobile`
     - `GET /api/v1/auth/facebook/url?client=web|mobile`
     - `POST /api/v1/businesses/{business}/channels/meta/oauth-url`
     - `POST /api/v1/businesses/{business}/channels/tiktok/oauth-url`
  2. Store `{ state, client, business_id, actor_type, actor_id, code_verifier }` in Redis (`oauth_state:{state}`, TTL 10 min).
  3. Callback routes (`/auth/*/callback`, `/channels/meta/callback`, `/channels/tiktok/callback`, `/subscription/callback`) verify Redis state, complete exchange, create a **One-Time Handoff Code** in Redis (TTL 60s), and redirect to:
     - Web: `{FRONTEND_URL}/oauth/callback?code={code}`
     - Mobile: `vertex://oauth/callback?code={code}`
  4. `POST /api/v1/oauth/exchange` consumes the one-time code and returns the Sanctum token (for login) or discovered Meta pages/status (for channel linking).

#### 2.3 Domain API Endpoints (`/api/v1/*`)
Keep existing public webhooks (`/webhooks/*`), signed media (`/media/signed/{attachment}`), and Meta data deletion endpoints unchanged. Implement thin controllers in `back/app/Http/Controllers/Api/V1/` enforcing existing Policies:

| Domain | Endpoints |
| :--- | :--- |
| **Public** | `GET /api/v1/public/plans` (for Welcome/Landing page) |
| **Dashboard** | `GET /api/v1/dashboard` |
| **Businesses** | `GET/POST /api/v1/businesses`, `POST /api/v1/businesses/{business}/switch` |
| **Channels & AI** | `GET /api/v1/businesses/{business}/channels`, `GET .../whatsapp/status`, `POST .../whatsapp/qr`, `POST .../whatsapp/pairing-code`, `POST .../telegram`, `POST .../comment-settings`, `POST/PUT/PATCH/DELETE .../auto-reply-rules`, `POST .../meta/persist`, `DELETE .../meta/{channel}`, `DELETE .../tiktok`, `DELETE .../channels/{channel}`, `GET/POST .../ai-settings` |
| **Inbox & Media** | `GET /api/v1/inbox` (paginated), `GET /api/v1/inbox/{conversation}/messages` (`before_id` cursor + `signed_preview_url`), `POST /api/v1/inbox/{conversation}/messages` (text + <=15MB upload), `PATCH .../status`, `PATCH .../assign`, `POST .../transfer`, `PATCH .../ai-toggle`, `POST .../ai-suggest`, `POST .../summarize`, `GET /api/v1/media/attachments/{attachment}` |
| **Contacts** | `GET/POST/PATCH /api/v1/contacts`, `GET /api/v1/contacts/{contact}`, `GET /api/v1/contacts/export` |
| **Team** | `GET/POST/PUT/DELETE /api/v1/team`, `PATCH /api/v1/team/{teamMember}/toggle-status` |
| **Subscription** | `GET /api/v1/subscription`, `POST /api/v1/subscription/checkout`, `POST /api/v1/subscription/simulate` (local/sandbox guard) |
| **Profile & Guide** | `GET/PATCH/DELETE /api/v1/profile`, `PUT /api/v1/password`, `GET /api/v1/guide` |
| **SuperAdmin** (`/api/v1/admin/*`, `ability:role:super_admin`) | `GET /overview` (health + searched/paginated businesses & users + plans + masked settings), `POST /businesses/{business}/impersonate`, `POST /whatsapp/{sessionId}/restart`, Users CRUD + `assign-plan`, Businesses CRUD, Plans CRUD (`daily_summarize_limit`, `is_trial_default`, `toggle-active`), Settings (`fawry`, `meta`, `tiktok`, `google`, `groq`), `POST /system/optimize` |

**Exit Gate:**
- [x] Feature test suite `back/tests/Feature/Api/` passes covering: 3-role auth, revoked token on disabled team member, `X-Business-Id` tenant isolation, `402` read-only enforcement, Redis OAuth handoff, Reverb Sanctum channel auth, and CRUD across all domains.
- [x] `cd back && php artisan test` passes 100%.
- [x] Commit: `feat(back): implement stateless v1 REST API with Sanctum, Redis OAuth, and Reverb`.

---

### Phase 3: Scaffold `front/` Core (Vue 3 + Ionic + Capacitor + Tailwind)
**Goal:** Build a rock-solid frontend shell, state management, HTTP/Echo clients, and responsive RTL dark layout before migrating views.

**Tasks:**
1. Initialize Vite + Vue 3 (`^3.5`) inside `front/` with:
   - UI & Mobile: `@ionic/vue`, `@ionic/vue-router`, `ionicons`, `@capacitor/core`, `@capacitor/cli`, `@capacitor/android`, `@capacitor/ios`, `@capacitor/preferences`, `@capacitor/browser`, `@capacitor/app`, `@capacitor/camera`, `@capacitor/status-bar`, `@capacitor/splash-screen`.
   - State & Net: `pinia`, `axios`, `laravel-echo`, `pusher-js`, `tailwindcss`, `lucide-vue-next`, `qrcode`.
2. Configure `capacitor.config.ts` (`appId: 'com.vertex.app'`, `appName: 'VERTEX'`, `webDir: 'dist'`).
3. Configure `front/index.html` (`dir="rtl" lang="ar"`) and merge Ionic dark CSS variables with Tailwind (`slate-950`, `slate-900`, `slate-800`) without CSS reset conflicts.
4. Implement core modules under `front/src/`:
   - `services/storage.js`: Wrapper over `@capacitor/preferences` (works on Web + Native) for `auth_token` and `active_business_id`.
   - `services/api.js`: Axios client injecting `Authorization`, `X-Business-Id`, `Accept: application/json`. Interceptors: `401` -> clear session & redirect login; `402` -> set read-only store flag + show warning toast; `403` (`ACCOUNT_DISABLED`) -> logout + toast.
   - `services/echo.js`: Dynamic Laravel Echo factory using `authEndpoint: ${VITE_API_URL}/api/broadcasting/auth` with Bearer token; exposes `connectEcho(token)` and `disconnectEcho()`.
   - `services/notifications.js`: Unified `showToast()` and `showConfirm()` built on Ionic `toastController` and `alertController`.
   - `services/platform.js`: Helpers for opening OAuth/Fawry URLs (`@capacitor/browser` on native, `window.location.href` on web) and listening to `App.addListener('appUrlOpen', ...)` for `vertex://oauth/callback`.
   - `stores/auth.js` & `stores/business.js`: Token lifecycle, `fetchBootstrap()`, capability getters, business switching.
   - `router/index.js`: Route guards (`requiresAuth`, `requiresGuest`, `requiresSuperAdmin`, `requiresCapability`).
   - `layouts/AppShellLayout.vue`: Responsive `ion-split-pane` sidebar on desktop + `ion-menu`/`ion-tabs` on mobile; read-only banner; message & AI quota indicators; capability-based nav hiding.
   - `layouts/AdminLayout.vue`: SuperAdmin shell with working mobile drawer (`BUG-005`).

**Exit Gate:**
- [x] `cd front && npm run build` succeeds with zero TypeScript/Vite/CSS errors.
- [ ] Manual/smoke test: login -> `GET /api/v1/bootstrap` -> reload preserves token & `X-Business-Id`.
- [x] Commit: `feat(front): scaffold Vue 3 + Ionic + Capacitor core shell and services`.

---

### Phase 4: Migrate Views by Domain (100% Feature Parity + Phase 7 UI Fixes)
**Goal:** Migrate all pages from `back/resources/js/Pages/` to `front/src/views/` in 4 clean vertical slices so context stays tight and testable.

#### Slice 4A: Public, Auth & OAuth
- [x] `WelcomeView.vue` (5 platforms, dynamic EGP plans from `/api/v1/public/plans`, 14-day free trial).
- [x] `LoginView.vue`, `RegisterView.vue` (render `"غير محدود"` when quota is `null`), `TeamLoginView.vue`, `AdminLoginView.vue`.
- [x] `ForgotPasswordView.vue`, `ResetPasswordView.vue`, `VerifyEmailView.vue`, `ConfirmPasswordView.vue` (dark RTL theme).
- [x] `OAuthCallbackView.vue` (reads `?code=`, calls `POST /api/v1/oauth/exchange`, routes to Dashboard or Channels Meta-select modal).

#### Slice 4B: Dashboard, Businesses, Subscription, Profile & Guide
- [x] `DashboardView.vue` (accurate Groq AI labels, interactive hover tooltips, real `delivery_rate`, zero fake ROI).
- [x] `BusinessesView.vue` (create/switch business, wire "ترقية الخطة" directly to `/subscription`).
- [x] `SubscriptionView.vue` (plans, Fawry checkout via `platform.openExternalUrl()`, Sandbox simulate button via Axios when enabled).
- [x] `ProfileView.vue` & `GuideView.vue` (dark RTL).

#### Slice 4C: Channels, Auto-Reply & AI Settings
- [ ] `ChannelsView.vue` + Modals:
  - Meta 1-Click OAuth only (remove manual `facebookForm` & `instagramForm`; remove hardcoded secrets from `ChannelGuideModal.vue`).
  - Meta & TikTok OAuth open via `platform.openExternalUrl()`.
  - WhatsApp QR polls `GET .../whatsapp/status` (never repeated `POST .../qr`) + 8-digit pairing code flow.
  - Telegram + Comment settings with field-level validation errors + Auto-Reply rules (`priority` 1–100).
  - Unified Groq AI settings (`llama-3.3-70b-versatile` & `llama-3.1-8b-instant`, **no** business `api_key` input).

#### Slice 4D: Unified Inbox, Contacts, Team & SuperAdmin
- [ ] `InboxView.vue`:
  - Echo subscription: `business.{id}` (owner/admin/supervisor) or `business.{id}.agent.{agentId}` (agent).
  - Responsive split-view on desktop; master-detail navigation on mobile.
  - Per-conversation AI toggle + 2-hour human-reply AI pause indicator.
  - Media upload/send (Camera/File picker on mobile, <=15MB), voice transcript display (`metadata.transcript`), 3-day expiry banner (`is_expired`), `signed_preview_url` rendering.
  - Delivery states (`pending`, `sent`, `delivered`, `failed`), real sender staff name, `AbortController` on rapid conversation switch, stop audio on unmount, `before_id` older-messages pagination, disabled composer in read-only mode.
- [ ] `ContactsView.vue` (reactive local state—never mutate props; authenticated Blob CSV download).
- [ ] `TeamView.vue` (350ms debounced search + per-business role selector `admin` / `supervisor` / `agent`).
- [ ] `SuperAdminView.vue` (server-side search & pagination for businesses/users, unified `ج.م` currency, `daily_summarize_limit` & `is_trial_default` on plans, `tiktok_scopes`, Horizon/Redis/Reverb health cards, WA session restart, business impersonation).
- [ ] Confirm **zero** `alert()` / `confirm()` calls across `front/src/`.

**Exit Gate:**
- [ ] `cd front && npm run build` passes cleanly.
- [ ] `grep -rn "alert(\|confirm(" front/src/` returns zero matches.
- [ ] End-to-End smoke pass across `front/` + `back/` + `wa-server/` (Auth, Channels, WA text+media, Inbox real-time Echo, Contacts CSV, Team, Subscription, SuperAdmin).
- [ ] Commit after each slice (4A, 4B, 4C, 4D).

---

### Phase 5: Capacitor Native Sync & Legacy Inertia Cleanup
**Goal:** Finalize native mobile projects and strip all obsolete Inertia/Ziggy code from `back/`.

#### 5.1 Native Mobile Setup (`front/`)
- [ ] Run `cd front && npm run build && npx cap add android && npx cap add ios && npx cap sync`.
- [ ] Configure `front/android/app/src/main/AndroidManifest.xml`:
  - Permissions: `INTERNET`, `CAMERA`, `READ_MEDIA_IMAGES`, `READ_MEDIA_AUDIO`, `READ_MEDIA_VIDEO`.
  - Deep Link Intent Filter for scheme `vertex`, host `oauth`.
- [ ] Configure `front/ios/App/App/Info.plist`:
  - `NSCameraUsageDescription`, `NSPhotoLibraryUsageDescription`, `NSMicrophoneUsageDescription`.
  - `CFBundleURLTypes` with scheme `vertex`.
- [ ] Re-run `npx cap sync`.

#### 5.2 Remove Inertia from `back/`
- [ ] Remove `inertiajs/inertia-laravel` and `tightenco/ziggy` via `composer remove`.
- [ ] Delete `back/app/Http/Middleware/HandleInertiaRequests.php`, `back/resources/js/`, dead `AiSettings/Index.vue` (`BUG-037`), legacy Inertia controllers/web routes (keeping `/webhooks/*`, `/media/signed/*`, `/meta/data-deletion*`, and OAuth callbacks), and unused frontend packages from `back/package.json`.
- [ ] Update any remaining legacy tests to target `/api/v1/*`.

**Exit Gate:**
- [ ] `cd back && vendor/bin/pint --format agent` passes with zero formatting issues.
- [ ] `cd back && php artisan test` passes **100%**.
- [ ] `cd front && npm run build && npx cap sync` passes cleanly.
- [ ] Commit: `chore: finalize Capacitor native configs and remove legacy Inertia layer`.

---

## 6. AI Execution Checklist (Quick Resume Tracker)

- [x] **Phase 0:** Branch `feat/ionic-vue-decoupled` + `back/` move + baseline tests green
- [x] **Phase 1:** `wa-server` Phase 6 (`BUG-022`) + Backend Phase 7 (`BUG-032`, `BUG-033`, `BUG-005`)
- [x] **Phase 2:** Sanctum + `ResolveApiBusiness` + Redis OAuth + `/api/v1/*` + Reverb + API PHPUnit suite
- [x] **Phase 3:** `front/` Vue 3 + Ionic + Capacitor core + API/Echo/Pinia + RTL dark layouts
- [ ] **Phase 4A:** Public + Auth + OAuthCallback views
- [ ] **Phase 4B:** Dashboard + Businesses + Subscription + Profile + Guide views
- [ ] **Phase 4C:** Channels + Auto-Reply + Groq AI views
- [ ] **Phase 4D:** Inbox + Contacts + Team + SuperAdmin views
- [ ] **Phase 5:** Capacitor Android/iOS sync + Deep links + Inertia removal + Pint + Final test run
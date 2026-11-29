# VERTEX SaaS — خطة إعادة الهيكلة الشاملة (`front` + `back` + `wa-server`)

> **المرجع والالتزام:** تستند هذه الخطة إلى الوضع الفعلي المرصود في المستودع مع استكمال جميع بنود [bug-report.md](bug-report.md) و [bug-report-2.md](bug-report-2.md) دون فقدان أي ميزة قائمة اليوم، وبفصل كامل بين الواجهة الأمامية والخادم وخدمة واتساب داخل مجلد واحد (`d:\vertex`).

---

## 1. القواعد الصارمة للعمل

1. **العمل مرحلة بمرحلة (One Phase at a Time):** لا تنتقل إلى مرحلة تالية قبل إكمال اختبارات والتحقق من المرحلة الحالية.
2. **الحفاظ على التكافؤ الكامل (100% Feature Parity):** كل ميزة، قناة، صلاحية، كوتا، بوابة دفع، أو شاشة تعمل اليوم يجب أن تعمل بنفس المنطق والبيانات بعد الفصل.
3. **عدم كشف أي أسرار:** ممنوع إرجاع `meta_app_secret`, `tiktok_client_secret`, `google_client_secret`, `groq_api_key`, `fawry_security_key`, `bot_token` في استجابات الـ API أو في روابط الاستعلام (`?access_token=`).
4. **تقييد الأعمدة المتشابهة بأسماء الجداول:** استخدام `business_team_member.role` و `team_members.is_active` دائماً لمنع تعارض MySQL.
5. **ممنوع `sleep()` داخل طلبات HTTP أو الـ Webhooks:** كل المعالجات والذكاء الاصطناعي وتنزيل الوسائط والإرسال الخارجي تمر عبر Redis + Laravel Horizon.
6. **واجهة عربية RTL داكنة:** ثيم `slate-950` / `slate-900` بدون كلاسات Tailwind غير صالحة، ومنع استخدام `alert()` و `confirm()` تماماً (استبدالهما بـ Ionic `toastController` / `alertController` أو Modals داكنة).
7. **منع المحاكاة الوهمية في الإنتاج:** لا يتم توليد أرقام فوري وهمية أو حالة `sent` وهمية إلا عندما يكون `config('services.channel_mock_mode') === true` و `app()->environment('local', 'testing')`.

---

## 2. التشخيص الدقيق للوضع الحالي قبل البدء

عند فحص المستودع على فرع `main` (`0fb813c`) تم رصد الآتي:

### أ. ما تم إنجازه بالفعل
- **Phases 1, 2, 3** من `bug-report-2.md` مرفوعة بالفعل في `main` (`5eca872`, `dd7c7b9`, `0fb813c`).
- **Phases 4, 5 وأجزاء من Phase 7** موجودة حالياً كتعديلات غير مُلتزم بها (Uncommitted WIP) في 51 ملفاً + `app/Jobs/`, `MediaStorageService.php`, `MediaController.php`, `PruneExpiredMediaCommand.php`, `ConversationRoutingService.php`.
- تم إصلاح أسرار `SuperAdminController`, وإضافة Tooltip الرسم البياني في `Dashboard.vue`, وإضافة Debounce 350ms في `Team/Index.vue`, وتنظيف كلاسات Tailwind غير الصالحة في `resources/js`.

### ب. النواقص المتبقية من `bug-report.md` و `bug-report-2.md`
1. **Phase 6 كاملة في `wa-server/server.js` (`BUG-022`):**
   - `app.use(cors(...))` يُستدعى قبل `process.loadEnvFile(...)`.
   - `messages.upsert` لا يسحب الوسائط (`downloadMediaMessage`) للصور والصوتيات والفيديو والمستندات.
   - `POST /api/sessions/:sessionId/messages` يقبل `to` و `text` فقط ولا يدعم `media_url`, `media_type`, `caption`, `filename` رغم أن `WhatsAppChannelService.php` يرسلها.
   - غياب طابور الإرسال المتسلسل لكل جلسة (Per-Session Serial Queue).
   - `forwardWebhook()` يحتوي `catch (e) {}` فارغ دون إعادة محاولة أو تسجيل.
   - إعادة الاتصال بالسوكت تدور كل 5 ثوانٍ دون Exponential Backoff أو حد أقصى للمحاولات.
2. **نواقص Backend من Phase 7:**
   - `DashboardController.php` (`BUG-032`): ما زال يحتوي حلقة 42 استعلاماً (`generateTimeSeriesPerformance`), فحص الجدول بالكامل (`calcAvgResponseTime`), قيم ثابتة (`delivery_rate = 100.0`, `roi_multiplier = 3.8`), وبدون كاش Redis 5 دقائق.
   - `ContactController.php` (`BUG-033`): `export()` لا يعقّم خلايا CSV ضد حقن الصيغ (`=`, `+`, `-`, `@`, `\t`, `\r`), و `show()` ما زال يرجع `Inertia::render('Contacts/Show')` غير الموجودة.
   - `SuperAdminController.php` (`BUG-005`): يرقّم `businesses_page` و `users_page` لكن بدون بحث خادمي (Server-side search) وبدون أزرار ترقيم في الواجهة.
3. **نواقص Frontend من Phase 7:**
   - ملف `resources/js/Pages/AiSettings/Index.vue` الميت ما زال موجوداً (`BUG-037`).
   - وجود `alert()` / `confirm()` في `Channels.vue`, `Contacts/Index.vue`, `Subscription/Index.vue`, `SuperAdmin/Index.vue`, `Team/Index.vue`.
4. **جاهزية التحول إلى API:**
   - حزمة `laravel/sanctum: ^4.0` مثبتة في `composer.json`، لكن لم يُضف `HasApiTokens` إلى `User` أو `TeamMember` بعد، ولا يوجد Migration جدول `personal_access_tokens` أو `config/sanctum.php` أو `config/cors.php` أو `routes/api.php`.

---

## 3. هيكل المجلدات المستهدف في `d:\vertex`

```text
d:\vertex\
├── back\          # Laravel 13 REST API + Horizon + Reverb + Webhooks + Tests
├── front\         # Vue 3 + Ionic Vue + Capacitor (Web + Android + iOS) + Tailwind CSS
├── wa-server\     # Node.js Baileys WhatsApp Microservice (+ Phase 6 fixes)
├── bug-report.md
├── bug-report-2.md
├── decoupling-plan.md
└── .gitignore     # محدث لمسارات back/ و front/ و wa-server/
```

### ملاحظات تكامل المسارات بعد التقسيم
- تحديث `.gitignore` (أو إضافة `.gitignore` داخل كل من `back/` و `front/`) لتجاهل: `back/vendor`, `back/.env`, `back/storage/*.key`, `front/node_modules`, `front/dist`, `front/android/.gradle`, `front/ios/Pods`, `wa-server/node_modules`, `wa-server/sessions`, `wa-server/.env`.
- في `wa-server/server.js`: تحميل `.env` يبدأ من `wa-server/.env` ثم يتحقق احتياطياً من `../back/.env` بدلاً من `../.env` فقط.
- في `back/bootstrap/app.php`: المحمل الخاص بالـ Worktree يعتمد على `__DIR__.'/../app/...'` وسيستمر بالعمل دون أي تغيير بعد النقل إلى `back/`.

---

## 4. خطة التنفيذ المرحلية

### المرحلة 0: إنشاء الفرع الجديد وإعادة هيكلة المجلدات الثلاثة
**الهدف:** تأمين فرع `main` كما هو (`0fb813c`) ونقل الكود إلى فرع جديد داخل المجلدات الثلاثة (`back/`, `front/`, `wa-server/`).

1. إنشاء فرع جديد:
   - `git checkout -b feat/ionic-vue-decoupled`
2. حفظ العمل الحالي غير المُلتزم به (Phase 4 & 5 & WIP Phase 7) في Commit مرحلي نظيف على الفرع الجديد.
3. نقل مشروع Laravel الحالي إلى `back/` عبر `git mv`:
   - `app`, `bootstrap`, `config`, `database`, `public`, `resources`, `routes`, `storage`, `tests`, `artisan`, `composer.json`, `composer.lock`, `phpunit.xml`, `boost.json`, `.env.example`, إلخ (مع نقل الملفات غير المتعقبة `.env`, `vendor/` يدوياً داخل `back/`).
4. الإبقاء على `wa-server/` في مكانه بجانب `back/`.
5. تهيئة مجلد `front/` فارغاً مبدئياً وتحديث `.gitignore`.
6. **التحقق:**
   - تشغيل `cd back && php artisan test` والتأكد من نجاح الاختبارات قبل بدء التعديلات.

---

### المرحلة 1: إغلاق كل النواقص المتبقية من `bug-report.md` و `bug-report-2.md`
**الهدف:** ضمان أن الخادم وخدمة واتساب خاليان من جميع العيوب المرصودة قبل فصل الواجهة.

#### 1.1 إكمال Phase 6 في `wa-server/server.js` (`BUG-022`)
1. نقل كتلة `process.loadEnvFile(...)` إلى أعلى الملف قبل `cors()` وقراءة `CORS_ORIGIN` و `PORT` و `API_KEY` (مع إضافة `../back/.env` كمسار احتياطي).
2. دعم الوسائط الواردة في `messages.upsert`:
   - استيراد `downloadMediaMessage` من `@whiskeysockets/baileys`.
   - التقاط `imageMessage`, `audioMessage` (بما فيها `ptt`), `videoMessage`, `documentMessage`.
   - تنزيل وفك تشفير البفر بحد أقصى 15MB وتحويله إلى `base64` وإرساله ضمن `media: { type, mimetype, filename, base64 }` للويب هوك.
3. دعم الوسائط الصادرة في `POST /api/sessions/:sessionId/messages`:
   - قبول `media_url`, `media_type` (`image`, `audio`, `video`, `document`), `caption`, `filename` مع الحفاظ على دعم `text` فقط كما هو.
   - الإرسال عبر Baileys بالصيغة المناسبة (`{ image: { url }, caption }`, `{ audio: { url }, mimetype, ptt: true }`, `{ video: { url }, caption }`, `{ document: { url }, fileName, mimetype }`).
4. إنشاء **طابور إرسال متسلسل لكل جلسة** (`Map<sessionId, Promise>`): تنفيذ الرسائل الصادرة لنفس الرقم بالتسلسل مع محاكاة الكتابة البشرية لمنع تداخل السوكت والحظر.
5. تحديث `forwardWebhook()`: استبدال `catch (e) {}` بآلية إعادة محاولة (3 محاولات بفترات `1s, 3s, 7s`) وتسجيل الأخطاء بشكل منظم.
6. تحديث إعادة الاتصال في `connection.update`: Exponential Backoff (`5s, 10s, 20s, 40s`, سقف `60s`, بحد أقصى 10 محاولات) وتصفير العداد عند `connection === 'open'`.

#### 1.2 إكمال إصلاحات Backend من Phase 7
1. **`back/app/Http/Controllers/DashboardController.php` (`BUG-032`):**
   - تخزين إحصائيات اللوحة في Redis Cache لمدة 5 دقائق (`dashboard_stats:{$businessId}`).
   - استبدال حلقة الـ 42 استعلاماً في `generateTimeSeriesPerformance()` بـ 3 استعلامات `GROUP BY DATE(created_at)` (للرسائل، المحادثات، وجهات الاتصال لآخر 14 يوماً).
   - استبدال `calcAvgResponseTime()` باستعلام SQL واحد: `AVG(TIMESTAMPDIFF(MINUTE, created_at, first_response_at))`.
   - حساب `delivery_rate` الحقيقي من `messages.status` وحذف `roi_multiplier: 3.8` الوهمي.
2. **`back/app/Http/Controllers/ContactController.php` (`BUG-033`):**
   - تعقيم حقول CSV في `export()`: إضافة `'` قبل القيم التي تبدأ بـ `=`, `+`, `-`, `@`, `\t`, `\r` لمنع CSV Formula Injection.
   - إزالة `Inertia::render('Contacts/Show')` وإرجاع JSON منظم.
3. **`back/app/Http/Controllers/SuperAdminController.php` (`BUG-005`):**
   - إضافة بحث خادمي (query params `businesses_search`, `users_search`) مع الترقيم الحالي `businesses_page` و `users_page`.

#### التحقق في المرحلة 1:
- اختبار إرسال واستقبال نص وصورة وبصمة صوتية عبر `wa-server` مع Laravel.
- اختبار أداء `DashboardController` (استعلامات محدودة + كاش Redis) وفحص تصدير CSV لخلايا تبدأ بـ `=CMD|...`.

---

### المرحلة 2: تحويل Laravel (`back/`) إلى REST API متكامل (Sanctum + Reverb + Redis OAuth)
**الهدف:** بناء طبقة `/api/v1/...` كاملة ومستقلة عن Session/Cookies للويب والموبايل، مع بقاء Webhooks والروابط الموقعة كما هي.

#### 2.1 تفعيل Sanctum وحماية الحراس (`User` + `TeamMember`)
1. تفعيل Laravel API routing (`personal_access_tokens` migration، `config/sanctum.php`, `config/cors.php`, `routes/api.php` في `bootstrap/app.php`).
2. إضافة `use Laravel\Sanctum\HasApiTokens;` في كل من `App\Models\User` و `App\Models\TeamMember`.
3. إعداد CORS ليسمح بأصول الويب والموبايل (`FRONTEND_URL`, `http://localhost:5173`, `capacitor://localhost`, `http://localhost`) مع `Accept: application/json` و `X-Business-Id` و `Authorization`.
4. إنشاء Middleware `EnsureActiveApiActor`: يتحقق على كل طلب API أنه إذا كان المستخدم `TeamMember` و `!$actor->is_active` يتم حذف التوكن الحالي فوراً وإرجاع `403`.
5. إنشاء Middleware `ResolveApiBusiness`: يقرأ `X-Business-Id` من الـ Header، يتحقق من صلاحية المالك أو العضو النشط أو السوبر أدمن، يرجع لأول متجر متاح عند غياب الهيدر، ويضبط `TenantContext` بدون استخدام PHP `session()`.

#### 2.2 نقاط نهاية المصادقة والتهيئة (`/api/v1/auth/...`)
- `POST /api/v1/auth/register` -> يستدعي `OnboardingService` + يولّد Sanctum token + يرجع بيانات `bootstrap`.
- `POST /api/v1/auth/login` -> دخول المالك (يرفض أو يفصل صلاحيات الحراس بأمان) + Sanctum token.
- `POST /api/v1/auth/team/login` -> دخول عضو الفريق مع التحقق الصارم من `is_active === true` + Sanctum token.
- `POST /api/v1/admin/login` -> دخول السوبر أدمن مع التحقق من `is_super_admin === true` ومنح صلاحية Token `['super_admin']`.
- `POST /api/v1/auth/logout` -> حذف التوكن الحالي (`currentAccessToken()->delete()`).
- `POST /api/v1/auth/forgot-password` و `POST /api/v1/auth/reset-password`.
- `POST /api/v1/auth/email/verification-notification` و `POST /api/v1/auth/confirm-password`.
- `GET /api/v1/bootstrap` -> يجمع ويرجع نفس بيانات `HandleInertiaRequests` بصيغة JSON:
  `auth` (`user`, `is_owner`, `is_team`, `role`, `is_super_admin`, `can_manage_team`, `can_manage_channels`, `can_manage_businesses`, `can_view_all_conversations`), `currentBusiness`, `businesses`, `has_ai`, `subscription_state`, `message_quota`, `google_auth_enabled`.

#### 2.3 تدفقات OAuth والدفع للويب والموبايل (بدون الاعتماد على Session)
- إعادة هيكلة `SocialAuthController`, `MetaOAuthController`, `TikTokOAuthController`:
  1. نقاط بدء تعيد JSON `{ url }`:
     - `GET /api/v1/auth/google/url?client=web|mobile`
     - `GET /api/v1/auth/facebook/url?client=web|mobile`
     - `POST /api/v1/businesses/{business}/channels/meta/oauth-url`
     - `POST /api/v1/businesses/{business}/channels/tiktok/oauth-url`
  2. تخزين `state`, `client`, `business_id`, `actor_type`, `actor_id`, `code_verifier` (PKCE لتيك توك) في **Redis Cache** (`oauth_state:{state}` لمدة 10 دقائق).
  3. عند رجوع Callback إلى خادم Laravel (`/auth/*/callback`, `/channels/meta/callback`, `/channels/tiktok/callback`, `/subscription/callback`):
     - التحقق من `state` عبر Redis، إتمام العملية، ثم إنشاء **One-time Handoff Code** (TTL 60 ثانية في Redis).
     - إعادة التوجيه إلى `{FRONTEND_URL}/oauth/callback?code=...` للويب، أو `vertex://oauth/callback?code=...` للموبايل.
  4. نقطة `POST /api/v1/oauth/exchange` تستبدل الـ `code` بالنتيجة (Sanctum token لتسجيل الدخول، أو قائمة صفحات Meta المكتشفة من Redis لربط القناة).

#### 2.4 تحويل وحدات التحكم ومسارات التطبيق إلى JSON API (`/api/v1/...`)
- الإبقاء على المسارات العامة/الخارجية في `routes/web.php` أو `routes/api.php` كما هي:
  - `/webhooks/*` (`fawry`, `telegram/{business}`, `meta`, `meta/{business}`, `whatsapp/{business}`, `tiktok`, `tiktok/{business}`)
  - `/media/signed/{attachment}` (15-min signed URL)
  - `/meta/data-deletion` و `/meta/data-deletion-status/{code}`
- تحويل وحدات التحكم لإرجاع JSON موحد (مع احترام `BusinessPolicy`, `ConversationPolicy`, `ContactPolicy`, و `writable_subscription` الذي يرجع `402` في وضع القراءة فقط):
  - **Dashboard:** `GET /api/v1/dashboard`
  - **Businesses:** `GET /api/v1/businesses`, `POST /api/v1/businesses`, `POST /api/v1/businesses/{business}/switch`
  - **Channels & Auto-Reply & AI:**
    - `GET /api/v1/businesses/{business}/channels`
    - `GET /api/v1/businesses/{business}/channels/whatsapp/status`
    - `POST /api/v1/businesses/{business}/channels/whatsapp/qr`
    - `POST /api/v1/businesses/{business}/channels/whatsapp/pairing-code`
    - `POST /api/v1/businesses/{business}/channels/telegram`
    - `POST /api/v1/businesses/{business}/channels/comment-settings`
    - `POST/PUT/PATCH/DELETE /api/v1/businesses/{business}/auto-reply-rules...`
    - `POST /api/v1/businesses/{business}/channels/meta/persist`
    - `DELETE /api/v1/businesses/{business}/channels/meta/{channel}`
    - `DELETE /api/v1/businesses/{business}/channels/tiktok`
    - `DELETE /api/v1/businesses/{business}/channels/{channel}`
    - `GET/POST /api/v1/businesses/{business}/ai-settings`
  - **Inbox:**
    - `GET /api/v1/inbox` (مع ترقيم المحادثات)
    - `GET /api/v1/inbox/{conversation}/messages` (مع `before_id` / Pagination)
    - `POST /api/v1/inbox/{conversation}/messages` (نص + مرفق حتى 15MB)
    - `PATCH /api/v1/inbox/{conversation}/status`
    - `PATCH /api/v1/inbox/{conversation}/assign`
    - `POST /api/v1/inbox/{conversation}/transfer`
    - `PATCH /api/v1/inbox/{conversation}/ai-toggle`
    - `POST /api/v1/inbox/{conversation}/ai-suggest`
    - `POST /api/v1/inbox/{conversation}/summarize`
  - **Media (Private):**
    - `GET /api/v1/media/attachments/{attachment}` (بث مباشر محمي بـ Sanctum) + إتاحة توليد رابط موقع قصير الأمد في استجابة الرسالة (`signed_preview_url` لمدة 15 دقيقة عند قراءة المحادثة) ليعمل بسلاسة داخل `<img>` و `<audio>` و `<video>` على iOS/Android دون عوائق الهيدر!
  - **Contacts:** `GET/POST/PATCH /api/v1/contacts`, `GET /api/v1/contacts/{contact}`, `GET /api/v1/contacts/export` (تنزيل Blob مع التوكن).
  - **Team:** `GET/POST/PUT/DELETE /api/v1/team`, `PATCH /api/v1/team/{teamMember}/toggle-status`.
  - **Subscription & Fawry:** `GET /api/v1/subscription`, `POST /api/v1/subscription/checkout`, `POST /api/v1/subscription/simulate` (محلي/sandbox فقط).
  - **Profile & Guide:** `GET/PATCH/DELETE /api/v1/profile`, `PUT /api/v1/password`, `GET /api/v1/guide`.
  - **SuperAdmin (`/api/v1/admin/...` محمي بصلاحية `super_admin`):**
    - `GET /api/v1/admin/overview` (الصحّة + البحث والترقيم لـ `businesses` و `users` + الخطط + الإعدادات المقنّعة `has_*`)
    - `POST /api/v1/admin/businesses/{business}/impersonate`
    - `POST /api/v1/admin/whatsapp/{sessionId}/restart`
    - CRUD للمستخدمين (+ `assign-plan`)، المتاجر، الخطط (+ `daily_summarize_limit`, `is_trial_default`, `toggle-active`)
    - تحديث إعدادات `fawry`, `meta`, `tiktok`, `google`, `groq`
    - `POST /api/v1/admin/system/optimize`

#### 2.5 البث اللحظي (Reverb + Echo عبر Sanctum)
- تحديث `back/routes/channels.php` لاستخدام `['guards' => ['sanctum']]` بدلاً من `['web', 'team']`.
- تفعيل مسار مصادقة البث `/api/broadcasting/auth` مع وسطاء `auth:sanctum` و `EnsureActiveApiActor`.
- تحديث `config/reverb.php` `REVERB_ALLOWED_ORIGINS` ليشمل نطاق الويب وأصول Capacitor (`capacitor://localhost`, `http://localhost`).

#### التحقق في المرحلة 2:
- كتابة/تحديث اختبارات PHPUnit (`tests/Feature/Api/...`) لتغطية: المصادقة للثلاث فئات، تعطيل عضو الفريق أثناء الجلسة، عزل المتاجر عبر `X-Business-Id`، وضع القراءة فقط (`402`)، OAuth Redis Handoff، قنوات Reverb عبر Sanctum، واختبارات جميع الوحدات.

---

### المرحلة 3: بناء نواة تطبيق `front/` (Vue 3 + Ionic + Capacitor + Tailwind)
**الهدف:** إنشاء تطبيق موحد يعمل كـ Web SPA + Android App + iOS App مع الحفاظ على الهوية البصرية العربية الداكنة.

1. تهيئة `front/` بـ Vite + Vue 3 (`^3.5`) + `@ionic/vue` + `@ionic/vue-router` + `ionicons` + `vue-router` + `pinia` + `tailwindcss` + `axios` + `laravel-echo` + `pusher-js` + `lucide-vue-next` + `qrcode`.
2. تهيئة Capacitor (`@capacitor/core`, `@capacitor/cli`, `@capacitor/android`, `@capacitor/ios`) مع معرف تطبيق (`com.vertex.app`) والملحقات:
   - `@capacitor/preferences` (تخزين التوكن ومعرف المتجر النشط)
   - `@capacitor/browser` (لفتح Google / Meta / TikTok / Fawry خارج WebView)
   - `@capacitor/app` (استقبال Deep Link `vertex://oauth/callback` وزر الرجوع في Android)
   - `@capacitor/camera` (التقاط/اختيار صور في المحادثات)
   - `@capacitor/status-bar`, `@capacitor/splash-screen`
3. إعداد الثيم والـ RTL:
   - `dir="rtl"` و `lang="ar"` في `index.html`.
   - دمج متغيرات Ionic CSS مع Tailwind (`slate-950`, `slate-900`, `slate-800`) مع تجنب أي تضارب في الـ CSS.
4. بناء الطبقة المشتركة في `front/src/`:
   - `services/api.js`: Axios instance يضيف `Authorization: Bearer` و `X-Business-Id` و `Accept: application/json`، ويعترض `401` (تسجيل خروج)، `402` (تفعيل حالة القراءة فقط + Toast)، `403`.
   - `services/echo.js`: إعداد Laravel Echo ليتصل بـ Reverb باستخدام `authEndpoint: ${API_URL}/api/broadcasting/auth` مع Bearer Token.
   - `stores/auth.js`: إدارة التوكن، المستخدم، `bootstrap()`, التحقق من الأدوار والصلاحيات (`canManageChannels`, `canManageTeam`, `isSuperAdmin`, `isReadOnly`).
   - `stores/business.js`: تبديل المتجر النشط ومزامنته مع Preferences.
   - `services/notifications.js`: مغلف موحد لـ `toastController` و `alertController` (بديلاً نهائياً عن `alert()` و `confirm()`).
   - `layouts/AppShellLayout.vue`: استخدام `ion-split-pane` + قائمة جانبية على الديسكتوب/ويب، و `ion-menu` / `ion-tabs` على الموبايل؛ عرض شريط وضع القراءة فقط، مؤشر كوتا الرسائل العادية ومؤشر كوتا AI، وإخفاء روابط القنوات و AI لغير المصرح لهم.
   - `layouts/AdminLayout.vue`: غلاف السوبر أدمن مع Mobile Drawer يعمل فعلياً (`BUG-005`).

#### التحقق في المرحلة 3:
- تشغيل `npm run build` بدون أخطاء.
- تسجيل الدخول في الويب والحصول على `bootstrap` وإعادة تحميل الصفحة مع بقاء الجلسة والمتجر النشط.

---

### المرحلة 4: ترحيل جميع الصفحات بتطابق 100% + إكمال إصلاحات Phase 7
**الهدف:** نقل كل صفحة من `back/resources/js/Pages/` إلى `front/src/views/` مع كافة الإصلاحات والتجاوب مع الموبايل.

1. **الصفحات العامة والمصادقة:**
   - `WelcomeView.vue` (5 منصات، خطط EGP من الـ API، التجربة المجانية 14 يوماً).
   - `LoginView.vue`, `RegisterView.vue` (عرض `"غير محدود"` عندما تكون الكوتا `null`), `TeamLoginView.vue`, `AdminLoginView.vue`.
   - `ForgotPasswordView.vue`, `ResetPasswordView.vue`, `VerifyEmailView.vue`, `ConfirmPasswordView.vue` (بثيم داكن عربي RTL متناسق).
   - `OAuthCallbackView.vue` (استقبال `code` من الويب أو Deep Link واستبداله عبر `/api/v1/oauth/exchange`).
2. **لوحة التحكم والأعمال والاشتراك:**
   - `DashboardView.vue` (نصوص Groq AI الدقيقة، Tooltip تفاعلي عند التحويم، بدون قيم وهمية).
   - `BusinessesView.vue` (إنشاء/تبديل متجر، ربط زر "ترقية الخطة" بمسار الاشتراك).
   - `SubscriptionView.vue` (الباقات، الدفع عبر Fawry + فتح رابط/مرجع الدفع، محاكاة Sandbox عبر Axios).
   - `ProfileView.vue` و `GuideView.vue` (ثيم داكن عربي RTL).
3. **القنوات والردود التلقائية والذكاء الاصطناعي (`ChannelsView.vue` + Modals):**
   - إزالة `facebookForm` و `instagramForm` اليدوية (Meta 1-Click OAuth فقط) وتحديث `ChannelGuideModal.vue` بدون أي أسرار ثابتة.
   - Meta و TikTok OAuth يفتحان في نافذة خارجية عبر `@capacitor/browser` على الموبايل (أو `window.location.href` على الويب).
   - WhatsApp QR عبر استطلاع `GET /whatsapp/status` (وليس `POST /qr` المتكرر) + كود الاقتران (8 أرقام).
   - Telegram + إعدادات التعليقات مع عرض أخطاء التحقق (`InputError`) + قواعد الرد التلقائي (`priority` من `1` إلى `100`).
   - إعدادات Groq الموحدة بموديلات `llama-3.3-70b-versatile` و `llama-3.1-8b-instant` وبدون حقل `api_key` للمتجر.
4. **صندوق الوارد الموحد (`InboxView.vue`):**
   - اشتراك Echo في `business.{id}` للمالك/الأدمن/المشرف أو `business.{id}.agent.{agentId}` للوكيل فقط.
   - تصميم متجاوب: عمودان جنباً إلى جنب على الويب، وتنقل سلس بين قائمة المحادثات وشاشة المحادثة على الموبايل.
   - مفتاح تبديل AI لكل محادثة + مؤشر إيقاف AI المؤقت (2 ساعة عند رد الموظف).
   - رفع وإرسال الصور/الصوتيات/الفيديو/المستندات (مع دعم الكاميرا والملفات على الموبايل).
   - عرض تفريغ البصمة الصوتية (`metadata.transcript`)، ورسالة الحذف التلقائي بعد 3 أيام عند `is_expired`.
   - عرض حالات الرسالة (`pending`, `sent`, `delivered`, `failed`) والاسم الحقيقي للموظف المرسل.
   - حماية تبديل المحادثات السريع بـ `AbortController`، إيقاف الصوت عند الخروج، تحميل الرسائل الأقدم، وتعطيل الإرسال في وضع القراءة فقط.
5. **جهات الاتصال والفريق والسوبر أدمن:**
   - `ContactsView.vue` (مصفوفة محلية قابلة للتفاعل دون تعديل Props، تنزيل CSV بالـ Bearer token).
   - `TeamView.vue` (بحث بـ Debounce 350ms + تحديد دور مختلف لكل متجر `admin` / `supervisor` / `agent`).
   - `SuperAdminView.vue` (ترقيم صفحات وبحث الخادم للأعمال والمستخدمين، توحيد العملة `ج.م`، `daily_summarize_limit` و `is_trial_default` في الباقات، `tiktok_scopes`، صحة Horizon/Redis/Reverb، إعادة تشغيل جلسات WhatsApp، انتحال المتاجر).

#### التحقق في المرحلة 4:
- تنفيذ كامل الرحلة التفاعلية (End-to-End) من `bug-report-2.md` بين `front/` و `back/` و `wa-server/`.

---

### المرحلة 5: تنظيف Inertia والتوافق النهائي لـ Web / Android / iOS
**الهدف:** إزالة ما تبقى من Inertia بأمان والتحقق الكامل من البناء والاختبارات.

1. إزالة `inertiajs/inertia-laravel` و `tightenco/ziggy` من `back/composer.json` (بعد تأكيد اكتمال كافة المسارات في `front/`).
2. حذف `HandleInertiaRequests.php`, مجلد `back/resources/js/`, وملفات `app.blade.php` غير المستخدمة، وتنظيف `back/package.json`.
3. تشغيل `vendor/bin/pint --format agent` و `php artisan test` في `back/` والتأكد من نجاح 100% من الاختبارات.
4. تشغيل `npm run build` في `front/` ثم `npx cap add android` و `npx cap add ios` و `npx cap sync` والتحقق من ملفات المشاريع الأصلية (أذونات الكاميرا/التخزين/الإنترنت في AndroidManifest و Info.plist، وإعداد Deep Link `vertex://`).

---

## 5. نقاط للمناقشة والتأكيد قبل تنفيذ المرحلة 0

تم حسم تقسيم المجلدات إلى **`front/`** و **`back/`** و **`wa-server/`**. يرجى تأكيد النقاط التالية قبل بدء إنشاء الفرع وكتابة الكود:

1. **التعديلات غير المرفوعة في `main`:** هل أرحّلها كما هي إلى الفرع الجديد `feat/ionic-vue-decoupled` ليظل `main` نظيفاً عند `0fb813c`؟
2. **شاشات `SuperAdmin`:** هل تبقى متاحة داخل نفس تطبيق `front/` (تظهر عند تسجيل دخول السوبر أدمن فقط على الويب والموبايل) أم تقتصر على نسخة الويب؟
3. **الرابط العميق (Deep Link) للموبايل:** هل يناسبك `vertex://oauth/callback` لاستقبال عودة Google / Meta / TikTok / Fawry على Android و iOS؟
4. **بناء iOS:** بما أن البيئة الحالية Windows، سنولّد ونزامن `front/ios/` عبر Capacitor، وسيحتاج البناء الفعلي بـ Xcode إلى جهاز macOS أو CI سحابي لاحقاً. هل هذا مناسب؟

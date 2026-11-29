<template>
  <ion-page>
    <AdminLayout :health="health">
      <div class="space-y-6">
        <!-- 1. Header Banner + Live System Actions -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-5 rounded-2xl bg-gradient-to-r from-slate-900 via-slate-900/90 to-purple-950/40 border border-slate-800 relative overflow-hidden shadow-xl">
          <div class="absolute -end-10 -top-10 w-48 h-48 bg-purple-500/10 rounded-full blur-3xl pointer-events-none"></div>

          <div class="flex items-center gap-3.5 relative">
            <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-amber-500/20 to-purple-500/20 border border-amber-500/30 flex items-center justify-center text-amber-400 shrink-0 shadow-inner">
              <Crown class="w-6 h-6 animate-pulse" />
            </div>
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-extrabold tracking-tight text-white">
                  مركز القيادة والتحكم <span dir="ltr" class="text-purple-300">(Super Admin)</span>
                </h1>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                  مالك المنصة
                </span>
              </div>
              <p class="text-xs text-slate-400 mt-0.5">
                التحكم الشامل في المستخدمين، المتاجر، خطط الأسعار، وبوابات الربط وخوادم الاتصال
              </p>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2 relative">
            <button
              type="button"
              @click="optimizeSystem"
              :disabled="optimizingSystem"
              class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-purple-600/20 hover:bg-purple-600 border border-purple-500/30 text-purple-300 hover:text-white text-xs font-semibold transition disabled:opacity-50 cursor-pointer"
              title="تنظيف الذاكرة المؤقتة وتسريع الخادم"
            >
              <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': optimizingSystem }" />
              <span>تنظيف الكاش والتهيئة</span>
            </button>

            <button
              type="button"
              @click="fetchOverview()"
              :disabled="loading"
              class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-950/80 hover:bg-slate-800 border border-slate-800 text-slate-300 text-xs font-semibold transition disabled:opacity-50 cursor-pointer"
              title="تحديث البيانات"
            >
              <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': loading }" />
              <span>تحديث</span>
            </button>

            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-950/80 border border-slate-800 text-[11px] font-mono">
              <span class="w-2 h-2 rounded-full" :class="health.node_baileys ? 'bg-emerald-400 animate-pulse' : 'bg-rose-500'"></span>
              <span class="text-slate-400">Baileys:</span>
              <span :class="health.node_baileys ? 'text-emerald-400 font-bold' : 'text-rose-400 font-bold'">
                {{ health.node_baileys ? 'شغال' : 'متوقف' }}
              </span>
            </div>

            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-950/80 border border-slate-800 text-[11px] font-mono">
              <span class="w-2 h-2 rounded-full" :class="health.reverb_websockets ? 'bg-emerald-400' : 'bg-amber-400'"></span>
              <span class="text-slate-400">Reverb:</span>
              <span :class="health.reverb_websockets ? 'text-emerald-400 font-bold' : 'text-amber-400 font-bold'">
                {{ health.reverb_websockets ? (health.reverb_port || '8080') : 'غير متصل' }}
              </span>
            </div>
          </div>
        </div>

        <!-- 2. Bento Grid Metrics -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3 sm:gap-4">
          <div class="min-w-0 overflow-hidden p-4 rounded-xl bg-slate-900/80 border border-slate-800/80 hover:border-slate-700 transition flex flex-col justify-between">
            <div class="flex items-center justify-between text-slate-400 mb-2 gap-2">
              <span class="text-xs font-medium truncate">المتاجر</span>
              <Store class="w-4 h-4 text-blue-400 shrink-0" />
            </div>
            <div>
              <div class="text-2xl font-black text-white tracking-tight">{{ metrics.total_businesses }}</div>
              <div class="text-[11px] text-slate-500 mt-1">إجمالي المتاجر المسجلة</div>
            </div>
          </div>

          <div class="min-w-0 overflow-hidden p-4 rounded-xl bg-slate-900/80 border border-slate-800/80 hover:border-slate-700 transition flex flex-col justify-between">
            <div class="flex items-center justify-between text-slate-400 mb-2 gap-2">
              <span class="text-xs font-medium truncate">المستخدمين</span>
              <Users class="w-4 h-4 text-purple-400 shrink-0" />
            </div>
            <div>
              <div class="text-2xl font-black text-white tracking-tight">{{ metrics.total_users }}</div>
              <div class="text-[11px] text-slate-500 mt-1">أصحاب المتاجر والمشرفين</div>
            </div>
          </div>

          <div class="min-w-0 overflow-hidden p-4 rounded-xl bg-slate-900/80 border border-slate-800/80 hover:border-slate-700 transition flex flex-col justify-between">
            <div class="flex items-center justify-between text-slate-400 mb-2 gap-2">
              <span class="text-xs font-medium truncate">القنوات النشطة</span>
              <Radio class="w-4 h-4 text-emerald-400 shrink-0" />
            </div>
            <div>
              <div class="text-2xl font-black text-emerald-400 tracking-tight">{{ metrics.channels.total }}</div>
              <div class="mt-2 flex flex-wrap items-center gap-1">
                <span class="px-1.5 py-0.5 rounded bg-slate-950/80 border border-slate-800 text-[10px] font-mono text-slate-400">WA:{{ metrics.channels.whatsapp }}</span>
                <span class="px-1.5 py-0.5 rounded bg-slate-950/80 border border-slate-800 text-[10px] font-mono text-slate-400">TG:{{ metrics.channels.telegram }}</span>
                <span class="px-1.5 py-0.5 rounded bg-slate-950/80 border border-slate-800 text-[10px] font-mono text-slate-400">FB:{{ metrics.channels.facebook }}</span>
                <span class="px-1.5 py-0.5 rounded bg-slate-950/80 border border-slate-800 text-[10px] font-mono text-slate-400">IG:{{ metrics.channels.instagram }}</span>
                <span class="px-1.5 py-0.5 rounded bg-slate-950/80 border border-slate-800 text-[10px] font-mono text-slate-400">TT:{{ metrics.channels.tiktok || 0 }}</span>
              </div>
            </div>
          </div>

          <div class="min-w-0 overflow-hidden p-4 rounded-xl bg-slate-900/80 border border-slate-800/80 hover:border-slate-700 transition flex flex-col justify-between">
            <div class="flex items-center justify-between text-slate-400 mb-2 gap-2">
              <span class="text-xs font-medium truncate">إجمالي الرسائل</span>
              <MessageSquare class="w-4 h-4 text-sky-400 shrink-0" />
            </div>
            <div>
              <div class="text-2xl font-black text-white tracking-tight">{{ metrics.total_messages }}</div>
              <div class="text-[11px] text-slate-500 mt-1">عبر {{ metrics.total_contacts }} جهة اتصال</div>
            </div>
          </div>

          <div class="min-w-0 overflow-hidden p-4 rounded-xl bg-slate-900/80 border border-slate-800/80 hover:border-slate-700 transition flex flex-col justify-between">
            <div class="flex items-center justify-between text-slate-400 mb-2 gap-2">
              <span class="text-xs font-medium truncate">الباقات والصفوف</span>
              <Server class="w-4 h-4 text-amber-400 shrink-0" />
            </div>
            <div>
              <div class="text-2xl font-black text-white tracking-tight">{{ metrics.total_plans }}</div>
              <div class="text-[11px] text-slate-500 mt-1 flex items-center gap-2 font-mono">
                <span :class="health.queue_worker ? 'text-emerald-400' : 'text-amber-400'">
                  Queue: {{ health.queue_worker ? 'نشط' : 'خامل' }}
                </span>
                <span>• معلقة: {{ health.pending_jobs || 0 }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- 3. Navigation Tabs -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1">
          <button
            v-for="tab in tabs"
            :key="tab.id"
            type="button"
            @click="activeTab = tab.id"
            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold transition shrink-0 border cursor-pointer"
            :class="activeTab === tab.id
              ? 'bg-purple-600 text-white border-purple-500 shadow-lg shadow-purple-600/20'
              : 'bg-slate-900/90 text-slate-400 border-slate-800 hover:text-white hover:border-slate-700'"
          >
            <component :is="tab.icon" class="w-3.5 h-3.5" />
            <span>{{ tab.label }}</span>
            <span
              v-if="tab.badge !== undefined"
              class="px-1.5 py-0.5 rounded-full text-[10px] font-mono"
              :class="activeTab === tab.id ? 'bg-white/20 text-white' : 'bg-slate-800 text-slate-300'"
            >
              {{ tab.badge }}
            </span>
          </button>
        </div>

        <!-- Loading Skeleton on First Load -->
        <div v-if="loading && !initialized" class="flex justify-center py-16">
          <Loader2 class="w-8 h-8 text-purple-500 animate-spin" />
        </div>

        <!-- 4. TAB: OVERVIEW -->
        <div v-else-if="activeTab === 'overview'" class="space-y-6">
          <!-- Infrastructure & Services Health Cards -->
          <div class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4">
            <h3 class="text-sm font-bold text-white flex items-center gap-2">
              <Activity class="w-4 h-4 text-purple-400" />
              <span>صحة الخوادم والخدمات الخلفية (Horizon / Redis / Reverb / Baileys)</span>
            </h3>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
              <div class="p-4 rounded-xl bg-slate-950/80 border border-slate-800 space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-bold text-slate-200">خادم واتساب (Baileys)</span>
                  <span class="w-2.5 h-2.5 rounded-full" :class="health.node_baileys ? 'bg-emerald-400 animate-pulse' : 'bg-rose-500'"></span>
                </div>
                <div class="text-sm font-black" :class="health.node_baileys ? 'text-emerald-400' : 'text-rose-400'">
                  {{ health.node_baileys ? 'متصل ويعمل' : 'غير متاح' }}
                </div>
                <div class="text-[11px] text-slate-500 font-mono">
                  جلسات حية: {{ liveSessionsList.length }}
                </div>
              </div>

              <div class="p-4 rounded-xl bg-slate-950/80 border border-slate-800 space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-bold text-slate-200">البث الفوري (Reverb WS)</span>
                  <span class="w-2.5 h-2.5 rounded-full" :class="health.reverb_websockets ? 'bg-emerald-400' : 'bg-amber-400'"></span>
                </div>
                <div class="text-sm font-black" :class="health.reverb_websockets ? 'text-emerald-400' : 'text-amber-400'">
                  {{ health.reverb_websockets ? 'نشط (متاح)' : 'خامل / غير متصل' }}
                </div>
                <div class="text-[11px] text-slate-500 font-mono">
                  المنفذ: {{ health.reverb_port || 8080 }}
                </div>
              </div>

              <div class="p-4 rounded-xl bg-slate-950/80 border border-slate-800 space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-bold text-slate-200">معالج الطوابير (Horizon / Queue)</span>
                  <span class="w-2.5 h-2.5 rounded-full" :class="health.queue_worker ? 'bg-emerald-400' : 'bg-amber-400'"></span>
                </div>
                <div class="text-sm font-black" :class="health.queue_worker ? 'text-emerald-400' : 'text-amber-400'">
                  {{ health.queue_worker ? 'يعمل بكفاءة' : 'لا يوجد نشاط حالي' }}
                </div>
                <div class="text-[11px] text-slate-500 font-mono">
                  مهام معلقة: {{ health.pending_jobs || 0 }}
                </div>
              </div>

              <div class="p-4 rounded-xl bg-slate-950/80 border border-slate-800 space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-bold text-slate-200">مهام فاشلة (Failed Jobs)</span>
                  <AlertTriangle v-if="(health.failed_jobs || 0) > 0" class="w-4 h-4 text-rose-400" />
                  <CheckCircle v-else class="w-4 h-4 text-emerald-400" />
                </div>
                <div class="text-sm font-black font-mono" :class="(health.failed_jobs || 0) > 0 ? 'text-rose-400' : 'text-emerald-400'">
                  {{ health.failed_jobs || 0 }}
                </div>
                <div class="text-[11px] text-slate-500">
                  سجل الأخطاء في الطابور
                </div>
              </div>
            </div>
          </div>

          <!-- Channels Network Health (5 Platforms) -->
          <div class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 class="text-sm font-bold text-white flex items-center gap-2">
                  <Radio class="w-4 h-4 text-emerald-400 shrink-0" />
                  <span>حالة شبكة قنوات التواصل المربوطة (5 قنوات معتمدة)</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">الحسابات والصفحات النشطة والمتصلة حالياً عبر كافة المتاجر</p>
              </div>
              <span class="px-2.5 py-1 rounded-lg text-xs font-mono font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 shrink-0">
                {{ metrics.channels.total }} قناة متصلة
              </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3">
              <div class="min-w-0 p-3.5 rounded-xl bg-slate-950/80 border border-emerald-800/40 space-y-1">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-emerald-400 truncate">واتساب</span>
                  <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse shrink-0"></span>
                </div>
                <div class="text-xl font-black text-white font-mono">{{ metrics.channels.whatsapp }}</div>
                <div class="text-[11px] text-slate-400">جلسات نشطة</div>
              </div>

              <div class="min-w-0 p-3.5 rounded-xl bg-slate-950/80 border border-sky-800/40 space-y-1">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-sky-400 truncate">تيليجرام</span>
                  <span class="w-2 h-2 rounded-full bg-sky-400 shrink-0"></span>
                </div>
                <div class="text-xl font-black text-white font-mono">{{ metrics.channels.telegram }}</div>
                <div class="text-[11px] text-slate-400">بوتات متصلة</div>
              </div>

              <div class="min-w-0 p-3.5 rounded-xl bg-slate-950/80 border border-blue-800/40 space-y-1">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-blue-400 truncate">فيسبوك</span>
                  <span class="w-2 h-2 rounded-full bg-blue-400 shrink-0"></span>
                </div>
                <div class="text-xl font-black text-white font-mono">{{ metrics.channels.facebook }}</div>
                <div class="text-[11px] text-slate-400">صفحات مربوطة</div>
              </div>

              <div class="min-w-0 p-3.5 rounded-xl bg-slate-950/80 border border-pink-800/40 space-y-1">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-pink-400 truncate">إنستجرام</span>
                  <span class="w-2 h-2 rounded-full bg-pink-400 shrink-0"></span>
                </div>
                <div class="text-xl font-black text-white font-mono">{{ metrics.channels.instagram }}</div>
                <div class="text-[11px] text-slate-400">حسابات أعمال</div>
              </div>

              <div class="min-w-0 p-3.5 rounded-xl bg-slate-950/80 border border-cyan-800/40 space-y-1 col-span-2 sm:col-span-1">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-cyan-400 truncate">تيك توك</span>
                  <span class="w-2 h-2 rounded-full bg-cyan-400 shrink-0"></span>
                </div>
                <div class="text-xl font-black text-white font-mono">{{ metrics.channels.tiktok || 0 }}</div>
                <div class="text-[11px] text-slate-400">حسابات أعمال</div>
              </div>
            </div>
          </div>

          <!-- Management Quick Actions -->
          <div class="p-5 rounded-2xl bg-gradient-to-r from-slate-900/90 to-purple-950/30 border border-slate-800 space-y-3">
            <h3 class="text-sm font-bold text-white flex items-center gap-2">
              <Zap class="w-4 h-4 text-amber-400" />
              <span>إجراءات سريعة لإدارة النظام</span>
            </h3>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
              <button
                type="button"
                @click="activeTab = 'apps'"
                class="p-3 rounded-xl bg-slate-950/90 hover:bg-slate-800 border border-slate-800 hover:border-purple-500/50 text-start transition group cursor-pointer"
              >
                <Key class="w-4 h-4 text-amber-400 mb-1 group-hover:scale-110 transition" />
                <div class="text-xs font-bold text-white">ربط Meta &amp; TikTok</div>
                <div class="text-[10px] text-slate-400">مفاتيح API والتطبيقات</div>
              </button>

              <button
                type="button"
                @click="openCreateBusinessModal"
                class="p-3 rounded-xl bg-slate-950/90 hover:bg-slate-800 border border-slate-800 hover:border-blue-500/50 text-start transition group cursor-pointer"
              >
                <Store class="w-4 h-4 text-blue-400 mb-1 group-hover:scale-110 transition" />
                <div class="text-xs font-bold text-white">إضافة متجر جديد</div>
                <div class="text-[10px] text-slate-400">تسجيل متجر وربطه بمالك</div>
              </button>

              <button
                type="button"
                @click="openCreateUserModal"
                class="p-3 rounded-xl bg-slate-950/90 hover:bg-slate-800 border border-slate-800 hover:border-emerald-500/50 text-start transition group cursor-pointer"
              >
                <Users class="w-4 h-4 text-emerald-400 mb-1 group-hover:scale-110 transition" />
                <div class="text-xs font-bold text-white">إضافة مستخدم جديد</div>
                <div class="text-[10px] text-slate-400">إنشاء حساب تاجر جديد</div>
              </button>

              <button
                type="button"
                @click="openCreatePlanModal"
                class="p-3 rounded-xl bg-slate-950/90 hover:bg-slate-800 border border-slate-800 hover:border-pink-500/50 text-start transition group cursor-pointer"
              >
                <CreditCard class="w-4 h-4 text-pink-400 mb-1 group-hover:scale-110 transition" />
                <div class="text-xs font-bold text-white">إنشاء باقة تسعير</div>
                <div class="text-[10px] text-slate-400">تحديد أسعار وحصص الرسائل</div>
              </button>
            </div>
          </div>

          <!-- Recent Stores Preview -->
          <div class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4">
            <div class="flex items-center justify-between">
              <h3 class="text-sm font-bold text-white flex items-center gap-2">
                <Store class="w-4 h-4 text-blue-400" />
                <span>أحدث المتاجر المنشأة</span>
              </h3>
              <button
                type="button"
                @click="activeTab = 'businesses'"
                class="text-xs text-blue-400 hover:text-blue-300 font-semibold cursor-pointer"
              >
                عرض الكل ({{ businesses.total || 0 }}) &larr;
              </button>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-xs text-start">
                <thead class="text-slate-400 border-b border-slate-800 uppercase text-[10px] font-mono">
                  <tr>
                    <th class="py-2.5 px-3 text-start">المتجر</th>
                    <th class="py-2.5 px-3 text-start">المالك</th>
                    <th class="py-2.5 px-3 text-center">القنوات</th>
                    <th class="py-2.5 px-3 text-center">جهات الاتصال</th>
                    <th class="py-2.5 px-3 text-center">المحادثات</th>
                    <th class="py-2.5 px-3 text-end">إجراء</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                  <tr v-for="b in (businesses.data || []).slice(0, 5)" :key="b.id" class="hover:bg-slate-800/50 transition">
                    <td class="py-3 px-3 font-bold text-slate-200">{{ b.name }}</td>
                    <td class="py-3 px-3 text-slate-400">
                      <div>{{ b.user?.name || 'غير معروف' }}</div>
                      <div class="text-[10px] font-mono text-slate-500">{{ b.user?.email }}</div>
                    </td>
                    <td class="py-3 px-3 text-center">
                      <div class="inline-flex items-center gap-1 font-mono text-[10px]">
                        <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400">WA</span>
                        <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-500/20 text-sky-400">TG</span>
                        <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-blue-500/20 text-blue-400">FB</span>
                        <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-500/20 text-pink-400">IG</span>
                        <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-400">TT</span>
                      </div>
                    </td>
                    <td class="py-3 px-3 text-center font-mono font-bold text-slate-300">{{ b.contacts_count || 0 }}</td>
                    <td class="py-3 px-3 text-center font-mono font-bold text-slate-300">{{ b.conversations_count || 0 }}</td>
                    <td class="py-3 px-3 text-end">
                      <button
                        type="button"
                        @click="impersonateBusiness(b.id)"
                        :disabled="impersonatingId === b.id"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-blue-600/20 hover:bg-blue-600 text-blue-300 hover:text-white transition text-[11px] font-semibold border border-blue-500/30 cursor-pointer disabled:opacity-50"
                      >
                        <LogIn class="w-3 h-3" />
                        <span>دخول للمتجر</span>
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- 5. TAB: APPS & API INTEGRATIONS -->
        <div v-else-if="activeTab === 'apps'" class="space-y-6">
          <!-- META APP -->
          <div class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-800">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-blue-600/20 border border-blue-500/30 flex items-center justify-center text-blue-400 font-bold shrink-0">
                  FB
                </div>
                <div>
                  <h3 class="text-sm font-bold text-white flex flex-wrap items-center gap-2">
                    <span>تطبيق Meta للأعمال (Facebook Messenger &amp; Instagram Direct)</span>
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="metaConfigured ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30'"
                    >
                      {{ metaConfigured ? 'مهيأ ومربوط' : 'بانتظار الإعداد' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-400 mt-0.5">
                    يمكن التجار من ربط صفحات الفيسبوك وحسابات الإنستجرام بنقرة واحدة (OAuth)
                  </p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitMetaForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">معرف تطبيق Meta (App ID)</label>
                  <input
                    v-model="metaForm.app_id"
                    type="text"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-blue-500 focus:ring-0 font-mono"
                    dir="ltr"
                    placeholder="e.g. 104523984578901"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <label class="text-xs font-semibold text-slate-300">المفتاح السري (App Secret)</label>
                    <button type="button" @click="showMetaSecret = !showMetaSecret" class="text-[10px] text-blue-400 hover:text-blue-300 cursor-pointer">
                      {{ showMetaSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <input
                    v-model="metaForm.app_secret"
                    :type="showMetaSecret ? 'text' : 'password'"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-blue-500 focus:ring-0 font-mono"
                    dir="ltr"
                    :placeholder="appSettings.meta?.app_secret_preview || 'اتركه فارغاً للإبقاء على المفتاح الحالي'"
                  />
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">رمز التحقق للويب هوك (Verify Token)</label>
                  <input
                    v-model="metaForm.verify_token"
                    type="text"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-emerald-400 focus:border-blue-500 focus:ring-0 font-mono"
                    dir="ltr"
                    placeholder="vertex_secret_token"
                  />
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                  <div class="flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">رابط الويب هوك (Webhook Callback URL):</span>
                    <button type="button" @click="copyText(appSettings.meta?.webhook_url, 'meta_wh')" class="text-blue-400 hover:text-blue-300 font-bold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'meta_wh'" class="w-3 h-3 text-emerald-400" />
                      <Copy v-else class="w-3 h-3" />
                      <span>{{ copiedItem === 'meta_wh' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-[11px] font-mono text-slate-300 truncate select-all" dir="ltr">{{ appSettings.meta?.webhook_url }}</div>
                </div>

                <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                  <div class="flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">رابط إعادة التوجيه (OAuth Redirect URI):</span>
                    <button type="button" @click="copyText(appSettings.meta?.redirect_uri, 'meta_redir')" class="text-blue-400 hover:text-blue-300 font-bold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'meta_redir'" class="w-3 h-3 text-emerald-400" />
                      <Copy v-else class="w-3 h-3" />
                      <span>{{ copiedItem === 'meta_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-[11px] font-mono text-slate-300 truncate select-all" dir="ltr">{{ appSettings.meta?.redirect_uri }}</div>
                </div>
              </div>

              <div class="pt-1 flex justify-end">
                <button
                  type="submit"
                  :disabled="savingApp === 'meta'"
                  class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition shadow-lg shadow-blue-600/20 disabled:opacity-50 cursor-pointer"
                >
                  {{ savingApp === 'meta' ? 'جاري الحفظ...' : 'حفظ إعدادات Meta App' }}
                </button>
              </div>
            </form>
          </div>

          <!-- TIKTOK APP -->
          <div class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-800">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-cyan-600/20 border border-cyan-500/30 flex items-center justify-center text-cyan-400 font-bold shrink-0">
                  TT
                </div>
                <div>
                  <h3 class="text-sm font-bold text-white flex flex-wrap items-center gap-2">
                    <span>تطبيق تيك توك للأعمال (TikTok for Developers)</span>
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="tiktokConfigured ? 'bg-cyan-500/20 text-cyan-400 border border-cyan-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30'"
                    >
                      {{ tiktokConfigured ? 'مهيأ ومربوط' : 'بانتظار الإعداد' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-400 mt-0.5">
                    يمكن التجار من ربط حسابات TikTok واستقبال رسائل الـ Direct Messages والتعليقات عبر PKCE OAuth
                  </p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitTikTokForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">مفتاح العميل (Client Key)</label>
                  <input
                    v-model="tiktokForm.client_key"
                    type="text"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-cyan-500 focus:ring-0 font-mono"
                    dir="ltr"
                    placeholder="e.g. awx1234abcd5678"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <label class="text-xs font-semibold text-slate-300">الرمز السري (Client Secret)</label>
                    <button type="button" @click="showTikTokSecret = !showTikTokSecret" class="text-[10px] text-cyan-400 hover:text-cyan-300 cursor-pointer">
                      {{ showTikTokSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <input
                    v-model="tiktokForm.client_secret"
                    :type="showTikTokSecret ? 'text' : 'password'"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-cyan-500 focus:ring-0 font-mono"
                    dir="ltr"
                    :placeholder="appSettings.tiktok?.client_secret_preview || 'اتركه فارغاً للإبقاء على المفتاح الحالي'"
                  />
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">نطاقات الصلاحيات (TikTok Scopes)</label>
                  <input
                    v-model="tiktokForm.scopes"
                    type="text"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-cyan-300 focus:border-cyan-500 focus:ring-0 font-mono"
                    dir="ltr"
                    placeholder="user.info.basic,im.message"
                  />
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                  <div class="flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">رابط إعادة التوجيه (Redirect URI):</span>
                    <button type="button" @click="copyText(appSettings.tiktok?.redirect_uri, 'tt_redir')" class="text-cyan-400 hover:text-cyan-300 font-bold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'tt_redir'" class="w-3 h-3 text-emerald-400" />
                      <Copy v-else class="w-3 h-3" />
                      <span>{{ copiedItem === 'tt_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-[11px] font-mono text-slate-300 truncate select-all" dir="ltr">{{ appSettings.tiktok?.redirect_uri }}</div>
                </div>

                <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                  <div class="flex items-center justify-between text-[11px]">
                    <span class="text-slate-400">رابط الويب هوك (Webhook URL):</span>
                    <button type="button" @click="copyText(appSettings.tiktok?.webhook_url, 'tt_wh')" class="text-cyan-400 hover:text-cyan-300 font-bold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'tt_wh'" class="w-3 h-3 text-emerald-400" />
                      <Copy v-else class="w-3 h-3" />
                      <span>{{ copiedItem === 'tt_wh' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-[11px] font-mono text-slate-300 truncate select-all" dir="ltr">{{ appSettings.tiktok?.webhook_url }}</div>
                </div>
              </div>

              <div class="pt-1 flex justify-end">
                <button
                  type="submit"
                  :disabled="savingApp === 'tiktok'"
                  class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold text-xs transition shadow-lg shadow-cyan-600/20 disabled:opacity-50 cursor-pointer"
                >
                  {{ savingApp === 'tiktok' ? 'جاري الحفظ...' : 'حفظ إعدادات TikTok App' }}
                </button>
              </div>
            </form>
          </div>

          <!-- GOOGLE OAUTH APP -->
          <div class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-800">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-rose-600/20 border border-rose-500/30 flex items-center justify-center text-rose-400 font-bold shrink-0">
                  G
                </div>
                <div>
                  <h3 class="text-sm font-bold text-white flex flex-wrap items-center gap-2">
                    <span>تسجيل الدخول عبر Google OAuth</span>
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="googleForm.enabled && googleConfigured ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                    >
                      {{ googleForm.enabled && googleConfigured ? 'مفعل' : 'معطل / غير مهيأ' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-400 mt-0.5">يسمح للتجار بالتسجيل وتسجيل الدخول السريع بحساب Google</p>
                </div>
              </div>
              <label class="inline-flex items-center gap-2 text-xs text-slate-300 cursor-pointer">
                <input type="checkbox" v-model="googleForm.enabled" class="rounded bg-slate-950 border-slate-700 text-rose-500 focus:ring-0" />
                <span>تفعيل زر Google</span>
              </label>
            </div>

            <form @submit.prevent="submitGoogleForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">Google Client ID</label>
                  <input
                    v-model="googleForm.client_id"
                    type="text"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-rose-500 focus:ring-0 font-mono"
                    dir="ltr"
                    placeholder="xxxx.apps.googleusercontent.com"
                  />
                </div>
                <div>
                  <div class="flex items-center justify-between mb-1">
                    <label class="text-xs font-semibold text-slate-300">Google Client Secret</label>
                    <button type="button" @click="showGoogleSecret = !showGoogleSecret" class="text-[10px] text-rose-400 hover:text-rose-300 cursor-pointer">
                      {{ showGoogleSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <input
                    v-model="googleForm.client_secret"
                    :type="showGoogleSecret ? 'text' : 'password'"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-rose-500 focus:ring-0 font-mono"
                    dir="ltr"
                    :placeholder="appSettings.google?.client_secret_preview || 'اتركه فارغاً للإبقاء على المفتاح الحالي'"
                  />
                </div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                <div class="flex items-center justify-between text-[11px]">
                  <span class="text-slate-400">رابط إعادة التوجيه (Authorized Redirect URI):</span>
                  <button type="button" @click="copyText(appSettings.google?.redirect_uri, 'gg_redir')" class="text-rose-400 hover:text-rose-300 font-bold inline-flex items-center gap-1 cursor-pointer">
                    <Check v-if="copiedItem === 'gg_redir'" class="w-3 h-3 text-emerald-400" />
                    <Copy v-else class="w-3 h-3" />
                    <span>{{ copiedItem === 'gg_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                  </button>
                </div>
                <div class="text-[11px] font-mono text-slate-300 truncate select-all" dir="ltr">{{ appSettings.google?.redirect_uri }}</div>
              </div>

              <div class="pt-1 flex justify-end">
                <button
                  type="submit"
                  :disabled="savingApp === 'google'"
                  class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs transition shadow-lg shadow-rose-600/20 disabled:opacity-50 cursor-pointer"
                >
                  {{ savingApp === 'google' ? 'جاري الحفظ...' : 'حفظ إعدادات Google OAuth' }}
                </button>
              </div>
            </form>
          </div>

          <!-- GROQ AI CENTRALIZED KEY -->
          <div class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-800">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-purple-600/20 border border-purple-500/30 flex items-center justify-center text-purple-400 shrink-0">
                  <Sparkles class="w-5 h-5" />
                </div>
                <div>
                  <h3 class="text-sm font-bold text-white flex flex-wrap items-center gap-2">
                    <span>الذكاء الاصطناعي المركزي (Groq Cloud API)</span>
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="groqForm.enabled && appSettings.groq?.has_api_key ? 'bg-purple-500/20 text-purple-300 border border-purple-500/30' : 'bg-amber-500/20 text-amber-300 border border-amber-500/30'"
                    >
                      {{ groqForm.enabled && appSettings.groq?.has_api_key ? 'مفعل وجاهز' : 'غير مفعل' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-400 mt-0.5">يدير كافة الردود الذكية والتلخيص والتفريغ الصوتي مركزيًا بدون مفاتيح لدى المتاجر</p>
                </div>
              </div>
              <label class="inline-flex items-center gap-2 text-xs text-slate-300 cursor-pointer">
                <input type="checkbox" v-model="groqForm.enabled" class="rounded bg-slate-950 border-slate-700 text-purple-500 focus:ring-0" />
                <span>تفعيل الذكاء الاصطناعي للمنصة</span>
              </label>
            </div>

            <form @submit.prevent="submitGroqForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <div class="flex items-center justify-between mb-1">
                    <label class="text-xs font-semibold text-slate-300">مفتاح Groq API السري</label>
                    <button type="button" @click="showGroqSecret = !showGroqSecret" class="text-[10px] text-purple-400 hover:text-purple-300 cursor-pointer">
                      {{ showGroqSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <input
                    v-model="groqForm.api_key"
                    :type="showGroqSecret ? 'text' : 'password'"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-purple-500 focus:ring-0 font-mono"
                    dir="ltr"
                    :placeholder="appSettings.groq?.api_key_preview || 'gsk_••••••••••••••••••••••••'"
                  />
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">الموديل الافتراضي للمنصة</label>
                  <select
                    v-model="groqForm.model"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-purple-500 focus:ring-0"
                  >
                    <option value="llama-3.3-70b-versatile">Llama 3.3 70B Versatile (الأفضل للأعمال واللغة العربية)</option>
                    <option value="llama-3.1-8b-instant">Llama 3.1 8B Instant (فائق السرعة)</option>
                  </select>
                </div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 text-xs text-slate-400">
                <span class="font-bold text-purple-400">ملاحظة معمارية:</span>
                المتاجر لا يمكنها رؤية هذا المفتاح؛ استهلاك الردود الذكية يُحتسب من حصة رسائل الـ AI الشهرية لكل متجر.
              </div>

              <div class="pt-1 flex justify-end">
                <button
                  type="submit"
                  :disabled="savingApp === 'groq'"
                  class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-500 text-white font-bold text-xs transition shadow-lg shadow-purple-600/20 disabled:opacity-50 cursor-pointer"
                >
                  {{ savingApp === 'groq' ? 'جاري الحفظ...' : 'حفظ وتحديث إعدادات Groq AI' }}
                </button>
              </div>
            </form>
          </div>

          <!-- FAWRY PAYMENT GATEWAY -->
          <div class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-800">
              <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-600/20 border border-amber-500/30 flex items-center justify-center text-amber-400 shrink-0">
                  <CreditCard class="w-5 h-5" />
                </div>
                <div>
                  <h3 class="text-sm font-bold text-white flex flex-wrap items-center gap-2">
                    <span>بوابة الدفع الإلكتروني فوري (FawryPay)</span>
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="fawryConfigured ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-slate-800 text-slate-400 border border-slate-700'"
                    >
                      {{ fawryForm.mode === 'production' ? 'إنتاج (Live)' : 'تجريبي (Sandbox)' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-400 mt-0.5">تحصيل اشتراكات الباقات بالجنيه المصري (ج.م) مع توقيع SHA-256</p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitFawryForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">كود التاجر (Merchant Code)</label>
                  <input
                    v-model="fawryForm.merchant_code"
                    type="text"
                    required
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                    dir="ltr"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <label class="text-xs font-semibold text-slate-300">المفتاح الأمني (Security Key)</label>
                    <button type="button" @click="showFawrySecret = !showFawrySecret" class="text-[10px] text-amber-400 hover:text-amber-300 cursor-pointer">
                      {{ showFawrySecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <input
                    v-model="fawryForm.security_key"
                    :type="showFawrySecret ? 'text' : 'password'"
                    :required="!appSettings.fawry?.has_security_key"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                    dir="ltr"
                    :placeholder="appSettings.fawry?.security_key_preview || 'مطلوب عند التهيئة الأولى'"
                  />
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">محفظة التاجر (اختياري)</label>
                  <input
                    v-model="fawryForm.merchant_wallet"
                    type="text"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                    dir="ltr"
                  />
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-300 mb-1">وضع التشغيل</label>
                  <select
                    v-model="fawryForm.mode"
                    class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0"
                  >
                    <option value="sandbox">تجريبي (Sandbox)</option>
                    <option value="production">إنتاج فعلي (Production)</option>
                  </select>
                </div>
              </div>

              <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 space-y-1">
                <div class="flex items-center justify-between text-[11px]">
                  <span class="text-slate-400">رابط استدعاء إشعارات فوري (Fawry Callback / Webhook URL):</span>
                  <button type="button" @click="copyText(appSettings.fawry?.webhook_url, 'fw_wh')" class="text-amber-400 hover:text-amber-300 font-bold inline-flex items-center gap-1 cursor-pointer">
                    <Check v-if="copiedItem === 'fw_wh'" class="w-3 h-3 text-emerald-400" />
                    <Copy v-else class="w-3 h-3" />
                    <span>{{ copiedItem === 'fw_wh' ? 'تم النسخ' : 'نسخ' }}</span>
                  </button>
                </div>
                <div class="text-[11px] font-mono text-slate-300 truncate select-all" dir="ltr">{{ appSettings.fawry?.webhook_url }}</div>
              </div>

              <div class="pt-1 flex justify-end">
                <button
                  type="submit"
                  :disabled="savingApp === 'fawry'"
                  class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-500 text-white font-bold text-xs transition shadow-lg shadow-amber-600/20 disabled:opacity-50 cursor-pointer"
                >
                  {{ savingApp === 'fawry' ? 'جاري الحفظ...' : 'حفظ إعدادات فوري (Fawry)' }}
                </button>
              </div>
            </form>
          </div>
        </div>

        <!-- 6. TAB: BUSINESSES (Server-side search & pagination) -->
        <div v-else-if="activeTab === 'businesses'" class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
              <h3 class="text-sm font-bold text-white flex items-center gap-2">
                <Store class="w-4 h-4 text-blue-400" />
                <span>كافة المتاجر المسجلة ({{ businesses.total || 0 }})</span>
              </h3>
              <button
                type="button"
                @click="openCreateBusinessModal"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white transition text-xs font-semibold shadow-sm cursor-pointer"
              >
                <Plus class="w-3.5 h-3.5" />
                <span>إضافة متجر جديد</span>
              </button>
            </div>

            <div class="relative w-full sm:w-72">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                v-model="businessesSearch"
                @input="onBusinessesSearchInput"
                type="text"
                placeholder="بحث باسم المتجر أو المالك في الخادم..."
                class="w-full pr-9 pl-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-0"
              />
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-xs text-start">
              <thead class="text-slate-400 border-b border-slate-800 uppercase text-[10px] font-mono">
                <tr>
                  <th class="py-3 px-3 text-start">#</th>
                  <th class="py-3 px-3 text-start">اسم المتجر</th>
                  <th class="py-3 px-3 text-start">المالك</th>
                  <th class="py-3 px-3 text-center">قنوات الربط</th>
                  <th class="py-3 px-3 text-center">العملاء</th>
                  <th class="py-3 px-3 text-center">المحادثات</th>
                  <th class="py-3 px-3 text-center">تاريخ الإنشاء</th>
                  <th class="py-3 px-3 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr v-if="(businesses.data || []).length === 0">
                  <td colspan="8" class="py-8 text-center text-slate-500">لا توجد متاجر مطابقة للبحث.</td>
                </tr>
                <tr v-for="b in (businesses.data || [])" :key="b.id" class="hover:bg-slate-800/50 transition">
                  <td class="py-3 px-3 font-mono text-slate-500">{{ b.id }}</td>
                  <td class="py-3 px-3 font-bold text-slate-200">{{ b.name }}</td>
                  <td class="py-3 px-3 text-slate-300">
                    <div>{{ b.user?.name || 'غير معروف' }}</div>
                    <div class="text-[10px] font-mono text-slate-500">{{ b.user?.email }}</div>
                  </td>
                  <td class="py-3 px-3 text-center">
                    <div class="inline-flex items-center gap-1 font-mono text-[10px]">
                      <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400 font-bold">WA</span>
                      <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-500/20 text-sky-400 font-bold">TG</span>
                      <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-blue-500/20 text-blue-400 font-bold">FB</span>
                      <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-500/20 text-pink-400 font-bold">IG</span>
                      <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-500/20 text-cyan-400 font-bold">TT</span>
                      <span v-if="!b.whatsapp_account && !b.telegram_account && !b.facebook_account && !b.instagram_account && !b.tiktok_account" class="text-slate-600">بدون</span>
                    </div>
                  </td>
                  <td class="py-3 px-3 text-center font-mono font-bold text-slate-300">{{ b.contacts_count || 0 }}</td>
                  <td class="py-3 px-3 text-center font-mono font-bold text-slate-300">{{ b.conversations_count || 0 }}</td>
                  <td class="py-3 px-3 text-center font-mono text-[11px] text-slate-400">
                    {{ b.created_at ? new Date(b.created_at).toLocaleDateString('ar-EG') : '—' }}
                  </td>
                  <td class="py-3 px-3 text-end">
                    <div class="flex items-center justify-end gap-1.5">
                      <button
                        type="button"
                        @click="impersonateBusiness(b.id)"
                        :disabled="impersonatingId === b.id"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white transition text-xs font-semibold shadow-sm cursor-pointer disabled:opacity-50"
                        title="دخول لإدارة المتجر"
                      >
                        <LogIn class="w-3.5 h-3.5" />
                        <span>دخول</span>
                      </button>
                      <button
                        type="button"
                        @click="openEditBusinessModal(b)"
                        class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition cursor-pointer"
                        title="تعديل المتجر"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        @click="deleteBusiness(b)"
                        class="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 transition cursor-pointer"
                        title="حذف المتجر"
                      >
                        <Trash2 class="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Server-Side Pagination -->
          <div v-if="(businesses.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-slate-800 text-xs">
            <span class="text-slate-400">
              صفحة {{ businesses.current_page }} من {{ businesses.last_page }} (الإجمالي: {{ businesses.total }})
            </span>
            <div class="flex items-center gap-2">
              <button
                type="button"
                @click="changeBusinessesPage(businesses.current_page - 1)"
                :disabled="businesses.current_page <= 1 || loading"
                class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-300 hover:bg-slate-800 disabled:opacity-40 cursor-pointer"
              >
                السابق
              </button>
              <button
                type="button"
                @click="changeBusinessesPage(businesses.current_page + 1)"
                :disabled="businesses.current_page >= businesses.last_page || loading"
                class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-300 hover:bg-slate-800 disabled:opacity-40 cursor-pointer"
              >
                التالي
              </button>
            </div>
          </div>
        </div>

        <!-- 7. TAB: USERS & STORE OWNERS (Server-side search & pagination) -->
        <div v-else-if="activeTab === 'users'" class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3">
              <h3 class="text-sm font-bold text-white flex items-center gap-2">
                <Users class="w-4 h-4 text-purple-400" />
                <span>المستخدمين وأصحاب المتاجر ({{ users.total || 0 }})</span>
              </h3>
              <button
                type="button"
                @click="openCreateUserModal"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-500 text-white transition text-xs font-semibold shadow-sm cursor-pointer"
              >
                <Plus class="w-3.5 h-3.5" />
                <span>إضافة مستخدم جديد</span>
              </button>
            </div>

            <div class="relative w-full sm:w-72">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                v-model="usersSearch"
                @input="onUsersSearchInput"
                type="text"
                placeholder="بحث بالاسم أو البريد في الخادم..."
                class="w-full pr-9 pl-3 py-1.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-purple-500 focus:ring-0"
              />
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-xs text-start">
              <thead class="text-slate-400 border-b border-slate-800 uppercase text-[10px] font-mono">
                <tr>
                  <th class="py-3 px-3 text-start">#</th>
                  <th class="py-3 px-3 text-start">الاسم</th>
                  <th class="py-3 px-3 text-start">البريد الإلكتروني</th>
                  <th class="py-3 px-3 text-center">المتاجر</th>
                  <th class="py-3 px-3 text-center">الباقة الحالية</th>
                  <th class="py-3 px-3 text-center">الرتبة</th>
                  <th class="py-3 px-3 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr v-if="(users.data || []).length === 0">
                  <td colspan="7" class="py-8 text-center text-slate-500">لا يوجد مستخدمون مطابقون للبحث.</td>
                </tr>
                <tr v-for="u in (users.data || [])" :key="u.id" class="hover:bg-slate-800/50 transition">
                  <td class="py-3 px-3 font-mono text-slate-500">{{ u.id }}</td>
                  <td class="py-3 px-3 font-bold text-white flex items-center gap-2">
                    <span>{{ u.name }}</span>
                    <Crown v-if="u.is_super_admin" class="w-3.5 h-3.5 text-amber-400 shrink-0" />
                  </td>
                  <td class="py-3 px-3 font-mono text-slate-300">{{ u.email }}</td>
                  <td class="py-3 px-3 text-center font-mono font-bold text-purple-400">{{ u.businesses_count || 0 }} متجر</td>
                  <td class="py-3 px-3 text-center">
                    <span v-if="u.active_subscription?.plan" class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                      {{ u.active_subscription.plan.name }}
                    </span>
                    <span v-else class="text-slate-600 text-[10px]">بدون اشتراك</span>
                  </td>
                  <td class="py-3 px-3 text-center">
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="u.is_super_admin ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-slate-800 text-slate-300'"
                    >
                      {{ u.is_super_admin ? 'Super Admin' : 'Store Owner' }}
                    </span>
                  </td>
                  <td class="py-3 px-3 text-end">
                    <div class="flex items-center justify-end gap-1.5">
                      <button
                        type="button"
                        @click="openAssignPlanModal(u)"
                        class="p-1.5 rounded-lg bg-amber-500/10 hover:bg-amber-500/20 text-amber-300 transition cursor-pointer"
                        title="تعيين باقة"
                      >
                        <CreditCard class="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        @click="openEditUserModal(u)"
                        class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition cursor-pointer"
                        title="تعديل المستخدم"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        type="button"
                        @click="deleteUser(u)"
                        class="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 transition cursor-pointer"
                        title="حذف المستخدم"
                      >
                        <Trash2 class="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Server-Side Pagination -->
          <div v-if="(users.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-slate-800 text-xs">
            <span class="text-slate-400">
              صفحة {{ users.current_page }} من {{ users.last_page }} (الإجمالي: {{ users.total }})
            </span>
            <div class="flex items-center gap-2">
              <button
                type="button"
                @click="changeUsersPage(users.current_page - 1)"
                :disabled="users.current_page <= 1 || loading"
                class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-300 hover:bg-slate-800 disabled:opacity-40 cursor-pointer"
              >
                السابق
              </button>
              <button
                type="button"
                @click="changeUsersPage(users.current_page + 1)"
                :disabled="users.current_page >= users.last_page || loading"
                class="px-3 py-1.5 rounded-lg bg-slate-950 border border-slate-800 text-slate-300 hover:bg-slate-800 disabled:opacity-40 cursor-pointer"
              >
                التالي
              </button>
            </div>
          </div>
        </div>

        <!-- 8. TAB: PRICING PLANS -->
        <div v-else-if="activeTab === 'plans'" class="p-5 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-6">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h3 class="text-sm font-bold text-white flex items-center gap-2">
                <CreditCard class="w-4 h-4 text-pink-400" />
                <span>باقات التسعير والاشتراكات ({{ plans.length }})</span>
              </h3>
              <p class="text-xs text-slate-400 mt-0.5">إدارة الخطط، حصص الرسائل والذكاء الاصطناعي، وحد التلخيص اليومي بالعملة الموحدة (ج.م)</p>
            </div>
            <button
              type="button"
              @click="openCreatePlanModal"
              class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-pink-600 hover:bg-pink-500 text-white text-xs font-bold shadow-lg shadow-pink-600/20 transition cursor-pointer"
            >
              <Plus class="w-3.5 h-3.5" />
              <span>إنشاء باقة جديدة</span>
            </button>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div
              v-for="p in plans"
              :key="p.id"
              class="p-5 rounded-2xl border flex flex-col justify-between space-y-4 transition"
              :class="p.is_active ? 'bg-slate-950/80 border-slate-800 hover:border-slate-700' : 'bg-slate-950/40 border-rose-900/40 opacity-75'"
            >
              <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <div class="flex items-center gap-2 flex-wrap">
                      <h4 class="text-base font-extrabold text-white">{{ p.name }}</h4>
                      <span
                        v-if="p.is_trial_default"
                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30"
                      >
                        تجريبية افتراضية
                      </span>
                    </div>
                    <span class="inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-mono bg-slate-800 text-slate-300 uppercase">
                      {{ p.type }}
                    </span>
                  </div>

                  <button
                    type="button"
                    @click="togglePlanActive(p)"
                    class="px-2.5 py-1 rounded-full text-[10px] font-bold border transition cursor-pointer"
                    :class="p.is_active ? 'bg-emerald-950/60 text-emerald-300 border-emerald-800/60' : 'bg-rose-950/60 text-rose-300 border-rose-800/60'"
                  >
                    {{ p.is_active ? 'مفعلة' : 'معطلة' }}
                  </button>
                </div>

                <p v-if="p.description" class="text-xs text-slate-400 leading-relaxed">{{ p.description }}</p>

                <div class="grid grid-cols-2 gap-2 p-3 rounded-xl bg-slate-900/90 border border-slate-800 text-center">
                  <div>
                    <span class="block text-[10px] text-slate-400">شهرياً</span>
                    <span class="text-sm font-black text-white font-mono">{{ p.price_monthly }} ج.م</span>
                  </div>
                  <div>
                    <span class="block text-[10px] text-slate-400">سنوياً</span>
                    <span class="text-sm font-black text-white font-mono">{{ p.price_yearly }} ج.م</span>
                  </div>
                </div>

                <div class="space-y-1.5 text-xs text-slate-300">
                  <div class="flex items-center justify-between">
                    <span class="text-slate-400">الحد الأقصى للمتاجر:</span>
                    <span class="font-mono font-bold">{{ p.max_businesses ?? 'غير محدود' }}</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-slate-400">الرسائل الاعتيادية / شهر:</span>
                    <span class="font-mono font-bold">{{ p.monthly_message_quota ?? 'غير محدود' }}</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-slate-400">ردود AI الذكية / شهر:</span>
                    <span class="font-mono font-bold text-purple-300">{{ p.monthly_ai_quota ?? 'غير محدود' }}</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-slate-400">حد التلخيص اليومي:</span>
                    <span class="font-mono font-bold text-sky-300">{{ p.daily_summarize_limit ?? 'غير محدود' }}</span>
                  </div>
                </div>
              </div>

              <div class="pt-3 border-t border-slate-800 flex items-center justify-end gap-2">
                <button
                  type="button"
                  @click="openEditPlanModal(p)"
                  class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold transition cursor-pointer"
                >
                  <Pencil class="w-3.5 h-3.5" />
                  <span>تعديل</span>
                </button>
                <button
                  type="button"
                  @click="deletePlan(p)"
                  class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400 text-xs font-semibold transition cursor-pointer"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                  <span>حذف</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- 9. TAB: TRANSACTIONS -->
        <div v-else-if="activeTab === 'transactions'" class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4 text-start">
          <div>
            <h3 class="text-sm font-bold text-white flex items-center gap-2">
              <Clock class="w-4 h-4 text-amber-400" />
              <span>سجل المعاملات والمدفوعات الإلكترونية ({{ paymentTransactions.length }})</span>
            </h3>
            <p class="text-xs text-slate-400 mt-0.5">عمليات سداد الاشتراكات وتجديد الباقات المسجلة عبر بوابة فوري بالجنيه المصري (ج.م)</p>
          </div>

          <div v-if="paymentTransactions.length === 0" class="p-8 text-center text-slate-500 text-xs bg-slate-950/60 rounded-xl border border-slate-800">
            لا توجد عمليات دفع مسجلة حتى الآن.
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-xs text-start">
              <thead>
                <tr class="text-slate-400 border-b border-slate-800 pb-2 text-[10px] uppercase font-mono">
                  <th class="text-start py-2">رقم المرجع (Fawry Ref)</th>
                  <th class="text-start py-2">التاجر / المستخدم</th>
                  <th class="text-start py-2">الباقة</th>
                  <th class="text-start py-2">المبلغ</th>
                  <th class="text-start py-2">الحالة</th>
                  <th class="text-start py-2">التاريخ</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr v-for="t in paymentTransactions" :key="t.id" class="text-slate-300">
                  <td class="py-2.5 font-mono text-amber-400 font-bold select-all" dir="ltr">
                    {{ t.fawry_reference_number || t.reference_number }}
                  </td>
                  <td class="py-2.5">
                    <div class="font-bold text-white">{{ t.user?.name || 'مستخدم' }}</div>
                    <div class="text-[10px] text-slate-500 font-mono">{{ t.user?.email }}</div>
                  </td>
                  <td class="py-2.5">
                    <span class="px-2 py-0.5 rounded text-[10px] bg-slate-800 font-semibold">
                      {{ t.plan?.name || t.type }}
                    </span>
                  </td>
                  <td class="py-2.5 font-bold text-white font-mono">{{ t.amount }} ج.م</td>
                  <td class="py-2.5">
                    <span
                      class="px-2 py-0.5 rounded text-[10px] font-mono font-bold"
                      :class="t.status === 'paid' ? 'bg-emerald-500/20 text-emerald-400' : 'bg-amber-500/20 text-amber-300'"
                    >
                      {{ t.status === 'paid' ? 'مدفوع ومكتمل' : 'بانتظار السداد' }}
                    </span>
                  </td>
                  <td class="py-2.5 font-mono text-slate-400 text-[11px]">
                    {{ t.created_at ? new Date(t.created_at).toLocaleDateString('ar-EG') : '—' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- 10. TAB: WHATSAPP LIVE SESSIONS -->
        <div v-else-if="activeTab === 'sessions'" class="p-6 rounded-2xl bg-slate-900/90 border border-slate-800 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 class="text-sm font-bold text-white flex items-center gap-2">
                <Radio class="w-4 h-4 text-emerald-400" />
                <span>جلسات واتساب الحية على خادم Baileys ({{ liveSessionsList.length }})</span>
              </h3>
              <p class="text-xs text-slate-400 mt-0.5">إعادة تشغيل أي جلسة متوقفة أو معلقة دون التأثير على باقي المتاجر</p>
            </div>
            <span
              class="px-3 py-1 rounded-full text-xs font-mono font-bold border"
              :class="health.node_baileys ? 'bg-emerald-950/60 text-emerald-300 border-emerald-800' : 'bg-rose-950/60 text-rose-300 border-rose-800'"
            >
              Baileys: {{ health.node_baileys ? 'متصل' : 'متوقف' }}
            </span>
          </div>

          <div v-if="liveSessionsList.length === 0" class="p-8 text-center text-xs text-slate-500 bg-slate-950/60 rounded-xl border border-slate-800">
            لا توجد جلسات واتساب نشطة مسجلة حالياً على الخادم.
          </div>

          <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div
              v-for="s in liveSessionsList"
              :key="s.sessionId"
              class="p-4 rounded-xl bg-slate-950/80 border border-slate-800 flex items-center justify-between gap-3"
            >
              <div class="min-w-0 space-y-1">
                <div class="text-xs font-mono font-bold text-white truncate" dir="ltr">{{ s.sessionId }}</div>
                <div class="flex items-center gap-2 text-[11px]">
                  <span
                    class="px-2 py-0.5 rounded font-mono font-bold"
                    :class="s.status === 'connected' ? 'bg-emerald-500/20 text-emerald-400' : 'bg-amber-500/20 text-amber-300'"
                  >
                    {{ s.status || 'unknown' }}
                  </span>
                  <span v-if="s.phone" class="text-slate-400 font-mono" dir="ltr">{{ s.phone }}</span>
                </div>
              </div>

              <button
                type="button"
                @click="restartWhatsAppSession(s.sessionId)"
                :disabled="restartingSession === s.sessionId"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-800 hover:bg-emerald-600 text-slate-200 hover:text-white text-xs font-semibold transition shrink-0 cursor-pointer disabled:opacity-50"
              >
                <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': restartingSession === s.sessionId }" />
                <span>إعادة تشغيل</span>
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- MODAL: USER CREATE / EDIT -->
      <Modal :show="userModalOpen" @close="userModalOpen = false" max-width="md">
        <div class="p-6 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 space-y-5">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 class="font-bold text-white text-base">
              {{ userModalMode === 'create' ? 'إضافة مستخدم جديد' : 'تعديل بيانات المستخدم' }}
            </h3>
            <button type="button" @click="userModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer">
              <X class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="submitUserForm" class="space-y-4">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">الاسم الكامل</label>
              <input
                v-model="userForm.name"
                type="text"
                required
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-purple-500 focus:ring-0"
                placeholder="محمد علي"
              />
              <InputError :message="userFormErrors.name" class="mt-1" />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">البريد الإلكتروني</label>
              <input
                v-model="userForm.email"
                type="email"
                required
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-purple-500 focus:ring-0 font-mono text-left"
                dir="ltr"
                placeholder="user@example.com"
              />
              <InputError :message="userFormErrors.email" class="mt-1" />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">
                كلمة المرور {{ userModalMode === 'edit' ? '(اتركها فارغة للتخطي)' : '' }}
              </label>
              <input
                v-model="userForm.password"
                type="password"
                :required="userModalMode === 'create'"
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-purple-500 focus:ring-0 font-mono"
                dir="ltr"
                placeholder="••••••••"
              />
              <InputError :message="userFormErrors.password" class="mt-1" />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">خطة التسعير (الاشتراك)</label>
              <select
                v-model="userForm.plan_id"
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-purple-500 focus:ring-0"
              >
                <option value="">بدون خطة حالياً</option>
                <option v-for="p in plans" :key="p.id" :value="p.id">
                  {{ p.name }} ({{ p.price_monthly }} ج.م/شهر)
                </option>
              </select>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-800">
              <button type="button" @click="userModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold transition cursor-pointer">
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="savingModal"
                class="px-4 py-2 rounded-xl bg-purple-600 hover:bg-purple-500 text-white text-xs font-semibold transition shadow-md disabled:opacity-50 cursor-pointer"
              >
                {{ savingModal ? 'جاري الحفظ...' : (userModalMode === 'create' ? 'إنشاء المستخدم' : 'حفظ التعديلات') }}
              </button>
            </div>
          </form>
        </div>
      </Modal>

      <!-- MODAL: ASSIGN PLAN TO USER -->
      <Modal :show="assignPlanModalOpen" @close="assignPlanModalOpen = false" max-width="md">
        <div class="p-6 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 space-y-5">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 class="font-bold text-white text-base">
              تعيين باقة للمستخدم: {{ selectedUserForPlan?.name }}
            </h3>
            <button type="button" @click="assignPlanModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer">
              <X class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="submitAssignPlan" class="space-y-4">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">اختر باقة التسعير</label>
              <select
                v-model="assignPlanForm.plan_id"
                required
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0"
              >
                <option v-for="p in plans" :key="p.id" :value="p.id">
                  {{ p.name }} - {{ p.price_monthly }} ج.م/شهر ({{ p.type }})
                </option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">مدة الاشتراك (بالأشهر)</label>
              <input
                v-model="assignPlanForm.duration_months"
                type="number"
                min="1"
                max="120"
                required
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
              />
              <span class="text-[11px] text-slate-500">مثال: 12 شهراً تعني سنة كاملة من تاريخ اليوم</span>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-800">
              <button type="button" @click="assignPlanModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold transition cursor-pointer">
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="savingModal"
                class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-500 text-white text-xs font-semibold transition shadow-md disabled:opacity-50 cursor-pointer"
              >
                {{ savingModal ? 'جاري التفعيل...' : 'تأكيد تفعيل الاشتراك' }}
              </button>
            </div>
          </form>
        </div>
      </Modal>

      <!-- MODAL: BUSINESS CREATE / EDIT -->
      <Modal :show="businessModalOpen" @close="businessModalOpen = false" max-width="md">
        <div class="p-6 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 space-y-5">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 class="font-bold text-white text-base">
              {{ businessModalMode === 'create' ? 'إضافة متجر جديد' : 'تعديل المتجر' }}
            </h3>
            <button type="button" @click="businessModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer">
              <X class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="submitBusinessForm" class="space-y-4">
            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">اسم المتجر / الشركة</label>
              <input
                v-model="businessForm.name"
                type="text"
                required
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-blue-500 focus:ring-0"
                placeholder="متجر الأناقة"
              />
              <InputError :message="businessFormErrors.name" class="mt-1" />
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">مالك المتجر (المستخدم المسجل)</label>
              <select
                v-model="businessForm.user_id"
                required
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-blue-500 focus:ring-0"
              >
                <option v-for="u in allUsersSimple" :key="u.id" :value="u.id">
                  {{ u.name }} ({{ u.email }})
                </option>
              </select>
              <InputError :message="businessFormErrors.user_id" class="mt-1" />
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-800">
              <button type="button" @click="businessModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold transition cursor-pointer">
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="savingModal"
                class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold transition shadow-md disabled:opacity-50 cursor-pointer"
              >
                {{ savingModal ? 'جاري الحفظ...' : (businessModalMode === 'create' ? 'إنشاء المتجر' : 'حفظ التعديلات') }}
              </button>
            </div>
          </form>
        </div>
      </Modal>

      <!-- MODAL: PRICING PLAN CREATE / EDIT -->
      <Modal :show="planModalOpen" @close="planModalOpen = false" max-width="lg">
        <div class="p-6 bg-slate-900 text-slate-100 rounded-2xl border border-slate-800 space-y-5 max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between pb-3 border-b border-slate-800">
            <h3 class="font-bold text-white text-base">
              {{ planModalMode === 'create' ? 'إضافة باقة تسعير جديدة' : 'تعديل باقة التسعير' }}
            </h3>
            <button type="button" @click="planModalOpen = false" class="text-slate-400 hover:text-white cursor-pointer">
              <X class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="submitPlanForm" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">اسم الباقة</label>
                <input
                  v-model="planForm.name"
                  type="text"
                  required
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0"
                  placeholder="باقة المشاريع الناشئة"
                />
                <InputError :message="planFormErrors.name" class="mt-1" />
              </div>

              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">نوع الباقة</label>
                <select
                  v-model="planForm.type"
                  required
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0"
                >
                  <option value="standard">Standard (أساسية)</option>
                  <option value="premium">Premium (متقدمة)</option>
                </select>
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-300 mb-1">وصف الباقة (اختياري)</label>
              <input
                v-model="planForm.description"
                type="text"
                class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0"
                placeholder="مناسبة للمتاجر المتوسطة..."
              />
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">السعر الشهري (ج.م)</label>
                <input
                  v-model="planForm.price_monthly"
                  type="number"
                  step="0.01"
                  min="0"
                  required
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">السعر السنوي (ج.م)</label>
                <input
                  v-model="planForm.price_yearly"
                  type="number"
                  step="0.01"
                  min="0"
                  required
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">الحد الأقصى للمتاجر (فارغ = غير محدود)</label>
                <input
                  v-model="planForm.max_businesses"
                  type="number"
                  min="1"
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                  placeholder="مثال: 1"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">كوتة الرسائل الشهرية (فارغ = غير محدود)</label>
                <input
                  v-model="planForm.monthly_message_quota"
                  type="number"
                  min="1"
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                  placeholder="مثال: 1000"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">كوتة الذكاء الاصطناعي الشهرية (فارغ = غير محدود)</label>
                <input
                  v-model="planForm.monthly_ai_quota"
                  type="number"
                  min="1"
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                  placeholder="مثال: 500"
                />
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1">حد التلخيص اليومي (فارغ = غير محدود)</label>
                <input
                  v-model="planForm.daily_summarize_limit"
                  type="number"
                  min="1"
                  class="w-full px-3 py-2 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white focus:border-amber-500 focus:ring-0 font-mono"
                  placeholder="مثال: 20"
                />
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
              <label class="flex items-center justify-between p-3 rounded-xl bg-slate-950/70 border border-slate-800 cursor-pointer">
                <span class="text-xs font-semibold text-slate-200">الباقة مفعلة للبيع</span>
                <input type="checkbox" v-model="planForm.is_active" class="rounded bg-slate-900 border-slate-700 text-emerald-500 focus:ring-0" />
              </label>

              <label class="flex items-center justify-between p-3 rounded-xl bg-slate-950/70 border border-slate-800 cursor-pointer">
                <span class="text-xs font-semibold text-amber-300">خطة تجريبية افتراضية</span>
                <input type="checkbox" v-model="planForm.is_trial_default" class="rounded bg-slate-900 border-slate-700 text-amber-500 focus:ring-0" />
              </label>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2 border-t border-slate-800">
              <button type="button" @click="planModalOpen = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold transition cursor-pointer">
                إلغاء
              </button>
              <button
                type="submit"
                :disabled="savingModal"
                class="px-5 py-2 rounded-xl bg-pink-600 hover:bg-pink-500 text-white text-xs font-bold transition shadow-md disabled:opacity-50 cursor-pointer"
              >
                {{ savingModal ? 'جاري الحفظ...' : (planModalMode === 'create' ? 'إنشاء الباقة' : 'حفظ التعديلات') }}
              </button>
            </div>
          </form>
        </div>
      </Modal>
    </AdminLayout>
  </ion-page>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import Modal from '@/components/Modal.vue';
import InputError from '@/components/InputError.vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { showToast, showConfirm } from '@/services/notifications';
import {
  Crown,
  Store,
  Users,
  Radio,
  MessageSquare,
  Server,
  RefreshCw,
  Zap,
  Key,
  CreditCard,
  LogIn,
  Search,
  Plus,
  Pencil,
  Trash2,
  X,
  Copy,
  Check,
  Clock,
  Sparkles,
  Activity,
  AlertTriangle,
  CheckCircle,
  LayoutDashboard,
  Loader2,
} from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const loading = ref(true);
const initialized = ref(false);
const activeTab = ref('overview');
const optimizingSystem = ref(false);
const impersonatingId = ref(null);
const restartingSession = ref(null);
const savingApp = ref('');
const savingModal = ref(false);
const copiedItem = ref('');

const showMetaSecret = ref(false);
const showTikTokSecret = ref(false);
const showGoogleSecret = ref(false);
const showGroqSecret = ref(false);
const showFawrySecret = ref(false);

const metrics = ref({
  total_users: 0,
  total_businesses: 0,
  total_messages: 0,
  total_contacts: 0,
  total_plans: 0,
  channels: { whatsapp: 0, telegram: 0, facebook: 0, instagram: 0, tiktok: 0, total: 0 },
});

const health = ref({
  node_baileys: false,
  reverb_websockets: false,
  reverb_port: 8080,
  queue_worker: false,
  pending_jobs: 0,
  failed_jobs: 0,
  live_sessions: {},
});

const businesses = ref({ data: [], current_page: 1, last_page: 1, total: 0 });
const users = ref({ data: [], current_page: 1, last_page: 1, total: 0 });
const plans = ref([]);
const allUsersSimple = ref([]);
const paymentTransactions = ref([]);
const appSettings = ref({
  meta: {},
  tiktok: {},
  google: {},
  groq: {},
  fawry: {},
});

const businessesSearch = ref('');
const usersSearch = ref('');
const businessesPage = ref(1);
const usersPage = ref(1);
let businessesSearchTimer = null;
let usersSearchTimer = null;

// App configuration forms
const metaForm = reactive({ app_id: '', app_secret: '', verify_token: '' });
const tiktokForm = reactive({ client_key: '', client_secret: '', scopes: '' });
const googleForm = reactive({ client_id: '', client_secret: '', enabled: false });
const groqForm = reactive({ api_key: '', model: 'llama-3.3-70b-versatile', enabled: false });
const fawryForm = reactive({ merchant_code: '', security_key: '', merchant_wallet: '', mode: 'sandbox' });

// Modal states
const userModalOpen = ref(false);
const userModalMode = ref('create');
const editingUser = ref(null);
const userForm = reactive({ name: '', email: '', password: '', plan_id: '' });
const userFormErrors = ref({});

const assignPlanModalOpen = ref(false);
const selectedUserForPlan = ref(null);
const assignPlanForm = reactive({ plan_id: '', duration_months: 1 });

const businessModalOpen = ref(false);
const businessModalMode = ref('create');
const editingBusiness = ref(null);
const businessForm = reactive({ name: '', user_id: '' });
const businessFormErrors = ref({});

const planModalOpen = ref(false);
const planModalMode = ref('create');
const editingPlan = ref(null);
const planForm = reactive({
  name: '',
  type: 'standard',
  description: '',
  price_monthly: 0,
  price_yearly: 0,
  max_businesses: '',
  monthly_message_quota: '',
  monthly_ai_quota: '',
  daily_summarize_limit: '',
  is_active: true,
  is_trial_default: false,
});
const planFormErrors = ref({});

const liveSessionsList = computed(() => {
  const raw = health.value?.live_sessions;
  if (Array.isArray(raw)) return raw;
  if (raw && typeof raw === 'object') {
    return Object.entries(raw).map(([sessionId, info]) => ({
      sessionId,
      ...(typeof info === 'object' && info !== null ? info : { status: String(info) }),
    }));
  }
  return [];
});

const tabs = computed(() => [
  { id: 'overview', label: 'نظرة عامة', icon: LayoutDashboard },
  { id: 'apps', label: 'التطبيقات وبوابات الدفع', icon: Key },
  { id: 'businesses', label: 'المتاجر', icon: Store, badge: businesses.value.total || 0 },
  { id: 'users', label: 'المستخدمون', icon: Users, badge: users.value.total || 0 },
  { id: 'plans', label: 'باقات التسعير', icon: CreditCard, badge: plans.value.length },
  { id: 'transactions', label: 'المعاملات المالية', icon: Clock, badge: paymentTransactions.value.length },
  { id: 'sessions', label: 'جلسات واتساب', icon: Radio, badge: liveSessionsList.value.length },
]);

const metaConfigured = computed(() => Boolean(metaForm.app_id && (metaForm.app_secret || appSettings.value.meta?.has_app_secret)));
const tiktokConfigured = computed(() => Boolean(tiktokForm.client_key && (tiktokForm.client_secret || appSettings.value.tiktok?.has_client_secret)));
const googleConfigured = computed(() => Boolean(googleForm.client_id && (googleForm.client_secret || appSettings.value.google?.has_client_secret)));
const fawryConfigured = computed(() => Boolean(fawryForm.merchant_code && (fawryForm.security_key || appSettings.value.fawry?.has_security_key)));

const hydrateAppForms = (settings) => {
  if (!settings) return;
  appSettings.value = settings;
  metaForm.app_id = settings.meta?.app_id || '';
  metaForm.app_secret = '';
  metaForm.verify_token = settings.meta?.verify_token || '';

  tiktokForm.client_key = settings.tiktok?.client_key || '';
  tiktokForm.client_secret = '';
  tiktokForm.scopes = settings.tiktok?.scopes || '';

  googleForm.client_id = settings.google?.client_id || '';
  googleForm.client_secret = '';
  googleForm.enabled = Boolean(settings.google?.enabled);

  groqForm.api_key = '';
  groqForm.model = settings.groq?.model || 'llama-3.3-70b-versatile';
  groqForm.enabled = Boolean(settings.groq?.enabled);

  fawryForm.merchant_code = settings.fawry?.merchant_code || '';
  fawryForm.security_key = '';
  fawryForm.merchant_wallet = settings.fawry?.merchant_wallet || '';
  fawryForm.mode = settings.fawry?.mode || 'sandbox';
};

const fetchOverview = async (overrides = {}) => {
  loading.value = true;
  if (overrides.businesses_page !== undefined) businessesPage.value = overrides.businesses_page;
  if (overrides.users_page !== undefined) usersPage.value = overrides.users_page;

  try {
    const { data } = await api.get('/admin/overview', {
      params: {
        businesses_page: businessesPage.value,
        users_page: usersPage.value,
        businesses_search: businessesSearch.value.trim() || undefined,
        users_search: usersSearch.value.trim() || undefined,
      },
    });
    const payload = data.data || {};
    if (payload.metrics) metrics.value = payload.metrics;
    if (payload.health) health.value = payload.health;
    if (payload.businesses) businesses.value = payload.businesses;
    if (payload.users) users.value = payload.users;
    if (payload.plans) plans.value = payload.plans;
    if (payload.allUsersSimple) allUsersSimple.value = payload.allUsersSimple;
    if (payload.paymentTransactions) paymentTransactions.value = payload.paymentTransactions;
    if (payload.appSettings) hydrateAppForms(payload.appSettings);
    initialized.value = true;
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل بيانات لوحة المشرف العام.', 'error');
  } finally {
    loading.value = false;
  }
};

const onBusinessesSearchInput = () => {
  clearTimeout(businessesSearchTimer);
  businessesSearchTimer = setTimeout(() => {
    fetchOverview({ businesses_page: 1 });
  }, 350);
};

const onUsersSearchInput = () => {
  clearTimeout(usersSearchTimer);
  usersSearchTimer = setTimeout(() => {
    fetchOverview({ users_page: 1 });
  }, 350);
};

const changeBusinessesPage = (page) => {
  if (page < 1 || page > (businesses.value.last_page || 1)) return;
  fetchOverview({ businesses_page: page });
};

const changeUsersPage = (page) => {
  if (page < 1 || page > (users.value.last_page || 1)) return;
  fetchOverview({ users_page: page });
};

const copyText = async (text, key) => {
  if (!text) return;
  try {
    await navigator.clipboard?.writeText(text);
    copiedItem.value = key;
    showToast('تم النسخ بنجاح.', 'success');
    setTimeout(() => {
      if (copiedItem.value === key) copiedItem.value = '';
    }, 1800);
  } catch {
    showToast('تعذر النسخ التلقائي — حدد النص وانسخه يدوياً.', 'error');
  }
};

const optimizeSystem = async () => {
  if (optimizingSystem.value) return;
  optimizingSystem.value = true;
  try {
    const { data } = await api.post('/admin/system/optimize');
    showToast(data.message || 'تم تنظيف الذاكرة المؤقتة بنجاح.', 'success');
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تنظيف الكاش.', 'error');
  } finally {
    optimizingSystem.value = false;
  }
};

const impersonateBusiness = async (businessId) => {
  if (impersonatingId.value) return;
  impersonatingId.value = businessId;
  try {
    const { data } = await api.post(`/admin/businesses/${businessId}/impersonate`);
    if (data.data?.bootstrap) {
      await authStore.applyBootstrap(data.data.bootstrap);
    }
    showToast(data.message || 'تم الدخول إلى المتجر بنجاح.', 'success');
    await router.push({ name: 'dashboard' });
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر الدخول إلى المتجر.', 'error');
  } finally {
    impersonatingId.value = null;
  }
};

const restartWhatsAppSession = async (sessionId) => {
  const ok = await showConfirm({
    header: 'إعادة تشغيل جلسة واتساب',
    message: `هل تريد إعادة تشغيل الجلسة "${sessionId}"؟`,
    confirmText: 'إعادة تشغيل',
    cancelText: 'إلغاء',
  });
  if (!ok) return;

  restartingSession.value = sessionId;
  try {
    const { data } = await api.post(`/admin/whatsapp/${encodeURIComponent(sessionId)}/restart`);
    showToast(data.message || 'تم إرسال أمر إعادة التشغيل.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إعادة تشغيل الجلسة.', 'error');
  } finally {
    restartingSession.value = null;
  }
};

// App Settings Submissions
const submitMetaForm = async () => {
  savingApp.value = 'meta';
  try {
    const { data } = await api.post('/admin/settings/meta', metaForm);
    showToast(data.message || 'تم حفظ إعدادات Meta بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ إعدادات Meta.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const submitTikTokForm = async () => {
  savingApp.value = 'tiktok';
  try {
    const { data } = await api.post('/admin/settings/tiktok', tiktokForm);
    showToast(data.message || 'تم حفظ إعدادات TikTok بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ إعدادات TikTok.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const submitGoogleForm = async () => {
  savingApp.value = 'google';
  try {
    const { data } = await api.post('/admin/settings/google', googleForm);
    showToast(data.message || 'تم حفظ إعدادات Google OAuth بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ إعدادات Google.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const submitGroqForm = async () => {
  savingApp.value = 'groq';
  try {
    const { data } = await api.post('/admin/settings/groq', groqForm);
    showToast(data.message || 'تم حفظ إعدادات Groq AI بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ إعدادات Groq AI.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const submitFawryForm = async () => {
  savingApp.value = 'fawry';
  try {
    const { data } = await api.post('/admin/fawry/settings', fawryForm);
    showToast(data.message || 'تم حفظ إعدادات فوري بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ إعدادات فوري.', 'error');
  } finally {
    savingApp.value = '';
  }
};

// User CRUD & Plan Assignment
const openCreateUserModal = () => {
  userModalMode.value = 'create';
  editingUser.value = null;
  userForm.name = '';
  userForm.email = '';
  userForm.password = '';
  userForm.plan_id = '';
  userFormErrors.value = {};
  userModalOpen.value = true;
};

const openEditUserModal = (user) => {
  userModalMode.value = 'edit';
  editingUser.value = user;
  userForm.name = user.name;
  userForm.email = user.email;
  userForm.password = '';
  userForm.plan_id = user.active_subscription?.plan_id || '';
  userFormErrors.value = {};
  userModalOpen.value = true;
};

const submitUserForm = async () => {
  savingModal.value = true;
  userFormErrors.value = {};
  try {
    const payload = {
      name: userForm.name,
      email: userForm.email,
      plan_id: userForm.plan_id || null,
    };
    if (userForm.password) payload.password = userForm.password;

    if (userModalMode.value === 'create') {
      const { data } = await api.post('/admin/users', payload);
      showToast(data.message || 'تم إنشاء المستخدم بنجاح.', 'success');
    } else {
      const { data } = await api.put(`/admin/users/${editingUser.value.id}`, payload);
      showToast(data.message || 'تم تحديث بيانات المستخدم بنجاح.', 'success');
    }
    userModalOpen.value = false;
    await fetchOverview();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      userFormErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر حفظ بيانات المستخدم.', 'error');
    }
  } finally {
    savingModal.value = false;
  }
};

const deleteUser = async (user) => {
  const ok = await showConfirm({
    header: 'حذف المستخدم',
    message: `هل أنت متأكد من حذف حساب "${user.name}" نهائياً؟`,
    confirmText: 'حذف',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;

  try {
    const { data } = await api.delete(`/admin/users/${user.id}`);
    showToast(data.message || 'تم حذف المستخدم بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف المستخدم.', 'error');
  }
};

const openAssignPlanModal = (user) => {
  selectedUserForPlan.value = user;
  assignPlanForm.plan_id = user.active_subscription?.plan_id || plans.value[0]?.id || '';
  assignPlanForm.duration_months = 1;
  assignPlanModalOpen.value = true;
};

const submitAssignPlan = async () => {
  if (!selectedUserForPlan.value) return;
  savingModal.value = true;
  try {
    const { data } = await api.post(`/admin/users/${selectedUserForPlan.value.id}/assign-plan`, {
      plan_id: assignPlanForm.plan_id,
      duration_months: Number(assignPlanForm.duration_months),
    });
    showToast(data.message || 'تم تفعيل الاشتراك للمستخدم.', 'success');
    assignPlanModalOpen.value = false;
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تعيين الباقة.', 'error');
  } finally {
    savingModal.value = false;
  }
};

// Business CRUD
const openCreateBusinessModal = () => {
  businessModalMode.value = 'create';
  editingBusiness.value = null;
  businessForm.name = '';
  businessForm.user_id = allUsersSimple.value[0]?.id || '';
  businessFormErrors.value = {};
  businessModalOpen.value = true;
};

const openEditBusinessModal = (business) => {
  businessModalMode.value = 'edit';
  editingBusiness.value = business;
  businessForm.name = business.name;
  businessForm.user_id = business.user_id || business.user?.id || '';
  businessFormErrors.value = {};
  businessModalOpen.value = true;
};

const submitBusinessForm = async () => {
  savingModal.value = true;
  businessFormErrors.value = {};
  try {
    const payload = { name: businessForm.name, user_id: businessForm.user_id };
    if (businessModalMode.value === 'create') {
      const { data } = await api.post('/admin/businesses', payload);
      showToast(data.message || 'تم إنشاء المتجر بنجاح.', 'success');
    } else {
      const { data } = await api.put(`/admin/businesses/${editingBusiness.value.id}`, payload);
      showToast(data.message || 'تم تحديث المتجر بنجاح.', 'success');
    }
    businessModalOpen.value = false;
    await fetchOverview();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      businessFormErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر حفظ بيانات المتجر.', 'error');
    }
  } finally {
    savingModal.value = false;
  }
};

const deleteBusiness = async (business) => {
  const ok = await showConfirm({
    header: 'حذف المتجر',
    message: `هل أنت متأكد من حذف متجر "${business.name}" وكل بياناته؟`,
    confirmText: 'حذف نهائي',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;

  try {
    const { data } = await api.delete(`/admin/businesses/${business.id}`);
    showToast(data.message || 'تم حذف المتجر بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف المتجر.', 'error');
  }
};

// Plan CRUD
const nullableInt = (val) => {
  if (val === '' || val === null || val === undefined) return null;
  const parsed = Number(val);
  return Number.isNaN(parsed) ? null : parsed;
};

const openCreatePlanModal = () => {
  planModalMode.value = 'create';
  editingPlan.value = null;
  Object.assign(planForm, {
    name: '',
    type: 'standard',
    description: '',
    price_monthly: 0,
    price_yearly: 0,
    max_businesses: '',
    monthly_message_quota: '',
    monthly_ai_quota: '',
    daily_summarize_limit: '',
    is_active: true,
    is_trial_default: false,
  });
  planFormErrors.value = {};
  planModalOpen.value = true;
};

const openEditPlanModal = (plan) => {
  planModalMode.value = 'edit';
  editingPlan.value = plan;
  Object.assign(planForm, {
    name: plan.name || '',
    type: plan.type || 'standard',
    description: plan.description || '',
    price_monthly: plan.price_monthly ?? 0,
    price_yearly: plan.price_yearly ?? 0,
    max_businesses: plan.max_businesses ?? '',
    monthly_message_quota: plan.monthly_message_quota ?? '',
    monthly_ai_quota: plan.monthly_ai_quota ?? '',
    daily_summarize_limit: plan.daily_summarize_limit ?? '',
    is_active: Boolean(plan.is_active),
    is_trial_default: Boolean(plan.is_trial_default),
  });
  planFormErrors.value = {};
  planModalOpen.value = true;
};

const submitPlanForm = async () => {
  savingModal.value = true;
  planFormErrors.value = {};
  try {
    const payload = {
      name: planForm.name,
      type: planForm.type,
      description: planForm.description || null,
      price_monthly: Number(planForm.price_monthly),
      price_yearly: Number(planForm.price_yearly),
      max_businesses: nullableInt(planForm.max_businesses),
      monthly_message_quota: nullableInt(planForm.monthly_message_quota),
      monthly_ai_quota: nullableInt(planForm.monthly_ai_quota),
      daily_summarize_limit: nullableInt(planForm.daily_summarize_limit),
      is_active: Boolean(planForm.is_active),
      is_trial_default: Boolean(planForm.is_trial_default),
    };

    if (planModalMode.value === 'create') {
      const { data } = await api.post('/admin/plans', payload);
      showToast(data.message || 'تم إنشاء الباقة بنجاح.', 'success');
    } else {
      const { data } = await api.put(`/admin/plans/${editingPlan.value.id}`, payload);
      showToast(data.message || 'تم تحديث الباقة بنجاح.', 'success');
    }
    planModalOpen.value = false;
    await fetchOverview();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      planFormErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر حفظ الباقة.', 'error');
    }
  } finally {
    savingModal.value = false;
  }
};

const togglePlanActive = async (plan) => {
  try {
    const { data } = await api.patch(`/admin/plans/${plan.id}/toggle-active`);
    showToast(data.message || 'تم تحديث حالة الباقة.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث حالة الباقة.', 'error');
  }
};

const deletePlan = async (plan) => {
  const ok = await showConfirm({
    header: 'حذف باقة التسعير',
    message: `هل أنت متأكد من حذف باقة "${plan.name}"؟`,
    confirmText: 'حذف',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;

  try {
    const { data } = await api.delete(`/admin/plans/${plan.id}`);
    showToast(data.message || 'تم حذف الباقة بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف الباقة.', 'error');
  }
};

onMounted(() => {
  fetchOverview();
});

onUnmounted(() => {
  clearTimeout(businessesSearchTimer);
  clearTimeout(usersSearchTimer);
});
</script>

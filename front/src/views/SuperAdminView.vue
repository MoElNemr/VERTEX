<template>
  <ion-page>
    <AdminLayout :health="health">
      <div class="space-y-6">
        <!-- 1. Header Banner + Live System Actions -->
        <BaseCard class="bg-gradient-to-br from-[var(--bg-surface)] via-[var(--bg-surface)] to-purple-50/80 dark:from-[var(--bg-surface)] dark:via-[var(--bg-surface)] dark:to-purple-950/35 relative overflow-hidden">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5 relative min-w-0">
              <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-50 to-purple-50 border border-amber-200 dark:from-amber-500/20 dark:to-purple-500/20 dark:border-amber-500/30 flex items-center justify-center text-amber-600 dark:text-amber-300 shrink-0 shadow-inner">
                <Crown class="w-6 h-6 animate-pulse" aria-hidden="true" />
              </div>
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">
                    مركز القيادة والتحكم <span dir="ltr" class="text-purple-600 dark:text-purple-300">(Super Admin)</span>
                  </h1>
                  <BaseBadge tone="warning">مالك المنصة</BaseBadge>
                </div>
                <p class="text-sm text-[var(--text-secondary)] mt-1 leading-relaxed">
                  التحكم الشامل في المستخدمين، المتاجر، خطط الأسعار، وبوابات الربط وخوادم الاتصال
                </p>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 relative">
              <BaseButton
                variant="soft"
                :loading="optimizingSystem"
                @click="optimizeSystem"
                title="تنظيف الذاكرة المؤقتة وتسريع الخادم"
              >
                <RefreshCw v-if="!optimizingSystem" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>تنظيف الكاش والتهيئة</span>
              </BaseButton>

              <BaseButton
                variant="secondary"
                :loading="loading"
                @click="fetchOverview()"
                title="تحديث البيانات"
              >
                <RefreshCw v-if="!loading" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>تحديث</span>
              </BaseButton>

              <div class="min-h-[44px] flex items-center gap-2 px-3 py-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono">
                <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="health.node_baileys ? 'bg-emerald-500 dark:bg-emerald-400 animate-pulse' : 'bg-rose-500'"></span>
                <span class="text-[var(--text-secondary)]">Baileys:</span>
                <span :class="health.node_baileys ? 'text-emerald-700 dark:text-emerald-300 font-bold' : 'text-rose-700 dark:text-rose-300 font-bold'">
                  {{ health.node_baileys ? 'شغال' : 'متوقف' }}
                </span>
              </div>

              <div class="min-h-[44px] flex items-center gap-2 px-3 py-2 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono">
                <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="health.reverb_websockets ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-amber-500 dark:bg-amber-400'"></span>
                <span class="text-[var(--text-secondary)]">Reverb:</span>
                <span :class="health.reverb_websockets ? 'text-emerald-700 dark:text-emerald-300 font-bold' : 'text-amber-700 dark:text-amber-300 font-bold'">
                  {{ health.reverb_websockets ? (health.reverb_port || '8080') : 'غير متصل' }}
                </span>
              </div>
            </div>
          </div>
        </BaseCard>

        <!-- 2. Bento Grid Metrics -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4">
          <BaseCard interactive class="min-w-0 flex flex-col justify-between">
            <div class="flex items-center justify-between text-[var(--text-secondary)] mb-2 gap-2">
              <span class="text-sm font-medium truncate">المتاجر</span>
              <Store class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] font-mono">{{ metrics.total_businesses }}</div>
              <div class="text-xs text-[var(--text-secondary)] mt-1">إجمالي المتاجر المسجلة</div>
            </div>
          </BaseCard>

          <BaseCard interactive class="min-w-0 flex flex-col justify-between">
            <div class="flex items-center justify-between text-[var(--text-secondary)] mb-2 gap-2">
              <span class="text-sm font-medium truncate">المستخدمين</span>
              <Users class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] font-mono">{{ metrics.total_users }}</div>
              <div class="text-xs text-[var(--text-secondary)] mt-1">أصحاب المتاجر والمشرفين</div>
            </div>
          </BaseCard>

          <BaseCard interactive class="min-w-0 flex flex-col justify-between">
            <div class="flex items-center justify-between text-[var(--text-secondary)] mb-2 gap-2">
              <span class="text-sm font-medium truncate">القنوات النشطة</span>
              <Radio class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-black text-emerald-600 dark:text-emerald-300 font-mono">{{ metrics.channels.total }}</div>
              <div class="mt-2.5 flex flex-wrap items-center gap-1.5" dir="ltr">
                <span class="px-2 py-0.5 rounded bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)]">WA:{{ metrics.channels.whatsapp }}</span>
                <span class="px-2 py-0.5 rounded bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)]">TG:{{ metrics.channels.telegram }}</span>
                <span class="px-2 py-0.5 rounded bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)]">FB:{{ metrics.channels.facebook }}</span>
                <span class="px-2 py-0.5 rounded bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)]">IG:{{ metrics.channels.instagram }}</span>
                <span class="px-2 py-0.5 rounded bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)]">TT:{{ metrics.channels.tiktok || 0 }}</span>
              </div>
            </div>
          </BaseCard>

          <BaseCard interactive class="min-w-0 flex flex-col justify-between">
            <div class="flex items-center justify-between text-[var(--text-secondary)] mb-2 gap-2">
              <span class="text-sm font-medium truncate">إجمالي الرسائل</span>
              <MessageSquare class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true" />
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] font-mono">{{ metrics.total_messages }}</div>
              <div class="text-xs text-[var(--text-secondary)] mt-1">عبر {{ metrics.total_contacts }} جهة اتصال</div>
            </div>
          </BaseCard>

          <BaseCard interactive class="min-w-0 flex flex-col justify-between">
            <div class="flex items-center justify-between text-[var(--text-secondary)] mb-2 gap-2">
              <span class="text-sm font-medium truncate">الباقات والصفوف</span>
              <Server class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
            </div>
            <div>
              <div class="text-2xl sm:text-3xl font-black text-[var(--text-primary)] font-mono">{{ metrics.total_plans }}</div>
              <div class="text-xs text-[var(--text-secondary)] mt-1 flex flex-wrap items-center gap-2 font-mono">
                <span :class="health.queue_worker ? 'text-emerald-700 dark:text-emerald-300 font-semibold' : 'text-amber-700 dark:text-amber-300 font-semibold'">
                  Queue: {{ health.queue_worker ? 'نشط' : 'خامل' }}
                </span>
                <span>• معلقة: {{ health.pending_jobs || 0 }}</span>
              </div>
            </div>
          </BaseCard>
        </div>

        <!-- 3. Navigation Tabs (Scrollable 44px strip) -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1.5" role="tablist" aria-label="تبويبات الإدارة العليا">
          <button
            v-for="tab in tabs"
            :key="tab.id"
            type="button"
            @click="activeTab = tab.id; if (tab.id === 'topups') fetchTopupRequests();"
            :aria-pressed="activeTab === tab.id"
            class="min-h-[44px] inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold transition shrink-0 border cursor-pointer"
            :class="activeTab === tab.id
              ? 'bg-purple-600 text-white border-purple-600 shadow-lg shadow-purple-600/20'
              : 'bg-[var(--bg-surface)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)] hover:border-[var(--border-strong)]'"
          >
            <component :is="tab.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>{{ tab.label }}</span>
            <span
              v-if="tab.badge !== undefined"
              class="px-2 py-0.5 rounded-full text-xs font-mono"
              :class="activeTab === tab.id ? 'bg-white/20 text-white' : 'bg-[var(--bg-elevated)] text-[var(--text-primary)]'"
              dir="ltr"
            >
              {{ tab.badge }}
            </span>
          </button>
        </div>

        <!-- Loading Skeleton on First Load -->
        <SkeletonLoader v-if="loading && !initialized" :rows="4" />

        <!-- 4. TAB: OVERVIEW -->
        <div v-else-if="activeTab === 'overview'" class="space-y-6">
          <!-- Infrastructure & Services Health Cards -->
          <BaseCard class="space-y-4">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Activity class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
              <span>صحة الخوادم والخدمات الخلفية (Horizon / Redis / Reverb / Baileys)</span>
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-[var(--text-primary)]">خادم واتساب (Baileys)</span>
                  <span class="w-2.5 h-2.5 rounded-full" :class="health.node_baileys ? 'bg-emerald-500 dark:bg-emerald-400 animate-pulse' : 'bg-rose-500'"></span>
                </div>
                <div class="text-sm font-bold" :class="health.node_baileys ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">
                  {{ health.node_baileys ? 'متصل ويعمل' : 'غير متاح' }}
                </div>
                <div class="text-xs text-[var(--text-secondary)] font-mono">جلسات حية: {{ liveSessionsList.length }}</div>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-[var(--text-primary)]">البث الفوري (Reverb WS)</span>
                  <span class="w-2.5 h-2.5 rounded-full" :class="health.reverb_websockets ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-amber-500 dark:bg-amber-400'"></span>
                </div>
                <div class="text-sm font-bold" :class="health.reverb_websockets ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                  {{ health.reverb_websockets ? 'نشط (متاح)' : 'خامل / غير متصل' }}
                </div>
                <div class="text-xs text-[var(--text-secondary)] font-mono" dir="ltr">Port: {{ health.reverb_port || 8080 }}</div>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-[var(--text-primary)]">معالج الطوابير (Queue)</span>
                  <span class="w-2.5 h-2.5 rounded-full" :class="health.queue_worker ? 'bg-emerald-500 dark:bg-emerald-400' : 'bg-amber-500 dark:bg-amber-400'"></span>
                </div>
                <div class="text-sm font-bold" :class="health.queue_worker ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                  {{ health.queue_worker ? 'يعمل بكفاءة' : 'لا يوجد نشاط حالي' }}
                </div>
                <div class="text-xs text-[var(--text-secondary)] font-mono">مهام معلقة: {{ health.pending_jobs || 0 }}</div>
              </div>

              <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-semibold text-[var(--text-primary)]">مهام فاشلة (Failed Jobs)</span>
                  <AlertTriangle v-if="(health.failed_jobs || 0) > 0" class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0" aria-hidden="true" />
                  <CheckCircle v-else class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                </div>
                <div class="text-sm font-bold font-mono" :class="(health.failed_jobs || 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'">
                  {{ health.failed_jobs || 0 }}
                </div>
                <div class="text-xs text-[var(--text-secondary)]">سجل الأخطاء في الطابور</div>
              </div>
            </div>
          </BaseCard>

          <!-- Channels Network Health (5 Platforms) -->
          <BaseCard class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                  <Radio class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                  <span>حالة شبكة قنوات التواصل المربوطة (5 قنوات معتمدة)</span>
                </h2>
                <p class="text-sm text-[var(--text-secondary)] mt-0.5">الحسابات والصفحات النشطة والمتصلة حالياً عبر كافة المتاجر</p>
              </div>
              <BaseBadge tone="success">{{ metrics.channels.total }} قناة متصلة</BaseBadge>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3.5">
              <div class="min-w-0 p-4 rounded-xl bg-[var(--bg-elevated)] border border-emerald-200 dark:border-emerald-500/25 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-emerald-700 dark:text-emerald-300 truncate">واتساب</span>
                  <span class="w-2 h-2 rounded-full bg-emerald-500 dark:bg-emerald-400 animate-pulse shrink-0"></span>
                </div>
                <div class="text-2xl font-black text-[var(--text-primary)] font-mono">{{ metrics.channels.whatsapp }}</div>
                <div class="text-xs text-[var(--text-secondary)]">جلسات نشطة</div>
              </div>

              <div class="min-w-0 p-4 rounded-xl bg-[var(--bg-elevated)] border border-sky-200 dark:border-sky-500/25 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-sky-700 dark:text-sky-300 truncate">تيليجرام</span>
                  <span class="w-2 h-2 rounded-full bg-sky-500 dark:bg-sky-400 shrink-0"></span>
                </div>
                <div class="text-2xl font-black text-[var(--text-primary)] font-mono">{{ metrics.channels.telegram }}</div>
                <div class="text-xs text-[var(--text-secondary)]">بوتات متصلة</div>
              </div>

              <div class="min-w-0 p-4 rounded-xl bg-[var(--bg-elevated)] border border-indigo-200 dark:border-indigo-500/25 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-indigo-700 dark:text-indigo-300 truncate">فيسبوك</span>
                  <span class="w-2 h-2 rounded-full bg-indigo-500 dark:bg-indigo-400 shrink-0"></span>
                </div>
                <div class="text-2xl font-black text-[var(--text-primary)] font-mono">{{ metrics.channels.facebook }}</div>
                <div class="text-xs text-[var(--text-secondary)]">صفحات مربوطة</div>
              </div>

              <div class="min-w-0 p-4 rounded-xl bg-[var(--bg-elevated)] border border-pink-200 dark:border-pink-500/25 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-pink-700 dark:text-pink-300 truncate">إنستجرام</span>
                  <span class="w-2 h-2 rounded-full bg-pink-500 dark:bg-pink-400 shrink-0"></span>
                </div>
                <div class="text-2xl font-black text-[var(--text-primary)] font-mono">{{ metrics.channels.instagram }}</div>
                <div class="text-xs text-[var(--text-secondary)]">حسابات أعمال</div>
              </div>

              <div class="min-w-0 p-4 rounded-xl bg-[var(--bg-elevated)] border border-cyan-200 dark:border-cyan-500/25 space-y-1.5 col-span-2 sm:col-span-1">
                <div class="flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-cyan-700 dark:text-cyan-300 truncate">تيك توك</span>
                  <span class="w-2 h-2 rounded-full bg-cyan-500 dark:bg-cyan-400 shrink-0"></span>
                </div>
                <div class="text-2xl font-black text-[var(--text-primary)] font-mono">{{ metrics.channels.tiktok || 0 }}</div>
                <div class="text-xs text-[var(--text-secondary)]">حسابات أعمال</div>
              </div>
            </div>
          </BaseCard>

          <!-- Management Quick Actions -->
          <BaseCard class="bg-gradient-to-br from-[var(--bg-surface)] to-purple-50/70 dark:from-[var(--bg-surface)] dark:to-purple-950/30 space-y-4">
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Zap class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
              <span>إجراءات سريعة لإدارة النظام</span>
            </h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
              <button
                type="button"
                @click="activeTab = 'apps'"
                class="min-h-[84px] p-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-purple-400 dark:hover:border-purple-500/40 text-start transition cursor-pointer flex items-center gap-3"
              >
                <Key class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
                <div>
                  <div class="text-sm font-semibold text-[var(--text-primary)]">ربط Meta &amp; TikTok</div>
                  <div class="text-xs text-[var(--text-secondary)] mt-0.5">مفاتيح API والتطبيقات</div>
                </div>
              </button>

              <button
                type="button"
                @click="openCreateBusinessModal"
                class="min-h-[84px] p-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-indigo-400 dark:hover:border-indigo-500/40 text-start transition cursor-pointer flex items-center gap-3"
              >
                <Store class="w-5 h-5 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
                <div>
                  <div class="text-sm font-semibold text-[var(--text-primary)]">إضافة متجر جديد</div>
                  <div class="text-xs text-[var(--text-secondary)] mt-0.5">تسجيل متجر وربطه بمالك</div>
                </div>
              </button>

              <button
                type="button"
                @click="openCreateUserModal"
                class="min-h-[84px] p-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-emerald-400 dark:hover:border-emerald-500/40 text-start transition cursor-pointer flex items-center gap-3"
              >
                <Users class="w-5 h-5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                <div>
                  <div class="text-sm font-semibold text-[var(--text-primary)]">إضافة مستخدم جديد</div>
                  <div class="text-xs text-[var(--text-secondary)] mt-0.5">إنشاء حساب تاجر جديد</div>
                </div>
              </button>

              <button
                type="button"
                @click="openCreatePlanModal"
                class="min-h-[84px] p-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] border border-[var(--border-subtle)] hover:border-pink-400 dark:hover:border-pink-500/40 text-start transition cursor-pointer flex items-center gap-3"
              >
                <CreditCard class="w-5 h-5 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true" />
                <div>
                  <div class="text-sm font-semibold text-[var(--text-primary)]">إنشاء باقة تسعير</div>
                  <div class="text-xs text-[var(--text-secondary)] mt-0.5">تحديد أسعار وحصص الرسائل</div>
                </div>
              </button>
            </div>
          </BaseCard>

          <!-- Recent Stores Preview -->
          <BaseCard class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                <Store class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
                <span>أحدث المتاجر المنشأة</span>
              </h2>
              <button
                type="button"
                @click="activeTab = 'businesses'"
                class="min-h-[44px] px-3 rounded-xl text-sm text-[var(--accent-primary)] hover:bg-indigo-50 dark:hover:bg-indigo-500/10 font-semibold cursor-pointer transition"
              >
                عرض الكل ({{ businesses.total || 0 }}) &larr;
              </button>
            </div>

            <!-- Mobile Stacked Store Cards (< md) -->
            <div class="md:hidden space-y-3">
              <div
                v-for="b in (businesses.data || []).slice(0, 5)"
                :key="'ov-m-' + b.id"
                class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3"
              >
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <div class="font-semibold text-[var(--text-primary)] text-sm">{{ b.name }}</div>
                    <div class="text-xs text-[var(--text-secondary)] mt-0.5">{{ b.user?.name || 'غير معروف' }}</div>
                    <div class="text-xs font-mono text-[var(--text-muted)] truncate" dir="ltr">{{ b.user?.email }}</div>
                  </div>
                  <div class="flex flex-wrap gap-1 font-mono text-xs shrink-0" dir="ltr">
                    <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300 font-semibold">WA</span>
                    <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300 font-semibold">TG</span>
                    <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 font-semibold">FB</span>
                    <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-50 text-pink-700 dark:bg-pink-500/20 dark:text-pink-300 font-semibold">IG</span>
                    <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-50 text-cyan-700 dark:bg-cyan-500/20 dark:text-cyan-300 font-semibold">TT</span>
                  </div>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]">
                  <span>{{ b.contacts_count || 0 }} عميل • {{ b.conversations_count || 0 }} محادثة</span>
                  <BaseButton size="sm" :loading="impersonatingId === b.id" @click="impersonateBusiness(b.id)">
                    <LogIn class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                    <span>دخول للمتجر</span>
                  </BaseButton>
                </div>
              </div>
            </div>

            <!-- Desktop Table (md+) -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs font-semibold">
                  <tr>
                    <th class="py-3 px-3 text-start">المتجر</th>
                    <th class="py-3 px-3 text-start">المالك</th>
                    <th class="py-3 px-3 text-center">القنوات</th>
                    <th class="py-3 px-3 text-center">جهات الاتصال</th>
                    <th class="py-3 px-3 text-center">المحادثات</th>
                    <th class="py-3 px-3 text-end">إجراء</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="b in (businesses.data || []).slice(0, 5)" :key="b.id" class="hover:bg-[var(--bg-elevated)] transition">
                    <td class="py-3.5 px-3 font-semibold text-[var(--text-primary)]">{{ b.name }}</td>
                    <td class="py-3.5 px-3 text-[var(--text-secondary)]">
                      <div class="text-[var(--text-primary)]">{{ b.user?.name || 'غير معروف' }}</div>
                      <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ b.user?.email }}</div>
                    </td>
                    <td class="py-3.5 px-3 text-center">
                      <div class="inline-flex items-center gap-1 font-mono text-xs" dir="ltr">
                        <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300 font-semibold">WA</span>
                        <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300 font-semibold">TG</span>
                        <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 font-semibold">FB</span>
                        <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-50 text-pink-700 dark:bg-pink-500/20 dark:text-pink-300 font-semibold">IG</span>
                        <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-50 text-cyan-700 dark:bg-cyan-500/20 dark:text-cyan-300 font-semibold">TT</span>
                      </div>
                    </td>
                    <td class="py-3.5 px-3 text-center font-mono font-bold text-[var(--text-primary)]">{{ b.contacts_count || 0 }}</td>
                    <td class="py-3.5 px-3 text-center font-mono font-bold text-[var(--text-primary)]">{{ b.conversations_count || 0 }}</td>
                    <td class="py-3.5 px-3 text-end">
                      <BaseButton size="sm" :loading="impersonatingId === b.id" @click="impersonateBusiness(b.id)">
                        <LogIn class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                        <span>دخول للمتجر</span>
                      </BaseButton>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BaseCard>
        </div>

        <!-- 5. TAB: APPS & API INTEGRATIONS -->
        <div v-else-if="activeTab === 'apps'" class="space-y-6">
          <!-- OAUTH HEALTH CHECK -->
          <BaseCard class="space-y-4 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                  <Activity class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                  <span>فحص صحة إعدادات OAuth (Meta, TikTok, Google)</span>
                </h2>
                <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                  يتحقق من صحة روابط إعادة التوجيه، وجود وتشفير المفاتيح السرية، والنطاقات الفعّالة دون كشف أي أسرار
                </p>
              </div>
              <BaseButton
                variant="secondary"
                :loading="checkingOAuthHealth"
                @click="runOAuthHealthCheck"
                class="w-full sm:w-auto"
              >
                <RefreshCw v-if="!checkingOAuthHealth" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>{{ checkingOAuthHealth ? 'جاري الفحص...' : 'فحص صحة OAuth' }}</span>
              </BaseButton>
            </div>

            <div v-if="oauthHealthResult" class="grid grid-cols-1 md:grid-cols-3 gap-3.5 pt-2">
              <div
                v-for="item in oauthHealthCards"
                :key="item.key"
                class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2.5"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="text-sm font-bold text-[var(--text-primary)]">{{ item.label }}</span>
                  <BaseBadge :tone="item.data.status === 'healthy' ? 'success' : item.data.status === 'warning' ? 'warning' : 'neutral'">
                    {{ item.data.status === 'healthy' ? 'سليم' : item.data.status === 'warning' ? 'تحذير' : 'غير مكتمل' }}
                  </BaseBadge>
                </div>

                <div class="space-y-1 text-xs text-[var(--text-secondary)]">
                  <div class="flex items-center justify-between">
                    <span>المفتاح السري:</span>
                    <span :class="item.data.secret_encrypted ? 'text-emerald-700 dark:text-emerald-300 font-semibold' : item.data.has_secret ? 'text-amber-700 dark:text-amber-300 font-semibold' : 'text-rose-700 dark:text-rose-300 font-semibold'">
                      {{ item.data.secret_encrypted ? 'مشفّر ✓' : item.data.has_secret ? 'موجود (غير مشفّر)' : 'مفقود' }}
                    </span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span>Redirect URI:</span>
                    <span :class="item.data.redirect_uri_valid ? 'text-emerald-700 dark:text-emerald-300 font-semibold' : 'text-rose-700 dark:text-rose-300 font-semibold'">
                      {{ item.data.redirect_uri_valid ? (item.data.uses_https ? 'HTTPS صالح ✓' : 'HTTP صالح') : 'غير صالح' }}
                    </span>
                  </div>
                  <div v-if="item.key === 'meta'" class="flex items-center justify-between">
                    <span>وضع الربط:</span>
                    <span class="font-mono text-[var(--text-primary)]">
                      {{ item.data.uses_config_id ? 'config_id' : item.data.oauth_mode }}
                    </span>
                  </div>
                </div>

                <div v-if="item.data.active_scopes?.length" class="flex flex-wrap gap-1 pt-1" dir="ltr">
                  <span
                    v-for="scope in item.data.active_scopes"
                    :key="item.key + '-' + scope"
                    class="px-1.5 py-0.5 rounded bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-[10px] font-mono text-[var(--text-secondary)]"
                  >
                    {{ scope }}
                  </span>
                </div>

                <ul v-if="item.data.issues?.length" class="space-y-1 pt-1 border-t border-[var(--border-subtle)] text-xs text-amber-700 dark:text-amber-300">
                  <li v-for="(issue, idx) in item.data.issues" :key="idx">• {{ issue }}</li>
                </ul>
              </div>
            </div>
          </BaseCard>

          <!-- META APP -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-600 dark:bg-indigo-500/20 dark:border-indigo-500/30 dark:text-indigo-300 flex items-center justify-center font-bold shrink-0">
                  FB
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                    <span>تطبيق Meta للأعمال (Messenger &amp; Instagram Direct)</span>
                    <BaseBadge :tone="metaConfigured ? 'success' : 'warning'">
                      {{ metaConfigured ? 'مهيأ ومربوط' : 'بانتظار الإعداد' }}
                    </BaseBadge>
                  </h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                    يمكن التجار من ربط صفحات الفيسبوك وحسابات الإنستجرام بنقرة واحدة (OAuth)
                  </p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitMetaForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <InputLabel for="meta-app-id" value="معرف تطبيق Meta (App ID)" class="mb-1.5" />
                  <TextInput
                    id="meta-app-id"
                    v-model="metaForm.app_id"
                    type="text"
                    class="font-mono"
                    dir="ltr"
                    placeholder="e.g. 104523984578901"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <InputLabel for="meta-app-secret" value="المفتاح السري (App Secret)" />
                    <button type="button" @click="showMetaSecret = !showMetaSecret" class="min-h-[44px] px-2.5 text-xs text-[var(--accent-primary)] hover:opacity-80 cursor-pointer font-semibold inline-flex items-center">
                      {{ showMetaSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <TextInput
                    id="meta-app-secret"
                    v-model="metaForm.app_secret"
                    :type="showMetaSecret ? 'text' : 'password'"
                    class="font-mono"
                    dir="ltr"
                    :placeholder="appSettings.meta?.app_secret_preview || 'اتركه فارغاً للإبقاء على المفتاح الحالي'"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <InputLabel for="meta-verify-token" value="رمز التحقق للويب هوك (Verify Token)" />
                    <button type="button" @click="showMetaVerifyToken = !showMetaVerifyToken" class="min-h-[44px] px-2.5 text-xs text-emerald-700 dark:text-emerald-300 hover:opacity-80 cursor-pointer font-semibold inline-flex items-center">
                      {{ showMetaVerifyToken ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <TextInput
                    id="meta-verify-token"
                    v-model="metaForm.verify_token"
                    :type="showMetaVerifyToken ? 'text' : 'password'"
                    class="font-mono text-emerald-700 dark:text-emerald-300"
                    dir="ltr"
                    placeholder="vertex_secret_token"
                  />
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-1">
                <div>
                  <InputLabel for="meta-config-id" value="معرف إعداد Login for Business (config_id - اختياري)" class="mb-1.5" />
                  <TextInput
                    id="meta-config-id"
                    v-model="metaForm.config_id"
                    type="text"
                    class="font-mono"
                    dir="ltr"
                    placeholder="e.g. 123456789012345"
                  />
                  <p class="text-[11px] text-[var(--text-muted)] mt-1">
                    عند تعبئته يُمرّر config_id بدلاً من scope الخام في رابط OAuth.
                  </p>
                </div>

                <div>
                  <InputLabel for="meta-oauth-mode" value="وضع Meta OAuth" class="mb-1.5" />
                  <BaseSelect id="meta-oauth-mode" v-model="metaForm.oauth_mode">
                    <option value="production">إنتاج (Production — كامل الصلاحيات)</option>
                    <option value="development">تطوير (Development — صلاحيات أساسية آمنة)</option>
                  </BaseSelect>
                </div>

                <div>
                  <InputLabel for="meta-scope-preset" value="قالب الصلاحيات (Scope Preset)" class="mb-1.5" />
                  <BaseSelect id="meta-scope-preset" v-model="metaScopePreset" @change="applyMetaScopePreset">
                    <option value="config_id" :disabled="!metaForm.config_id">استخدام Business config_id</option>
                    <option value="production">إنتاج قياسي (Messenger &amp; Instagram)</option>
                    <option value="development">تطوير مصغّر (public_profile, email, pages_show_list)</option>
                    <option value="custom">مخصص (Custom Scopes)</option>
                  </BaseSelect>
                </div>
              </div>

              <div v-if="!metaForm.config_id">
                <InputLabel for="meta-scopes" value="نطاقات الصلاحيات (Meta Scopes - مفصولة بفاصلة)" class="mb-1.5" />
                <TextInput
                  id="meta-scopes"
                  v-model="metaForm.scopes"
                  type="text"
                  class="font-mono text-indigo-700 dark:text-indigo-200"
                  dir="ltr"
                  placeholder="اتركه فارغاً لاستخدام نطاقات الوضع المحدد أعلاه"
                />
              </div>

              <div class="grid grid-cols-1 md:grid-cols-3 gap-3 pt-1">
                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="text-[var(--text-secondary)]">رابط الويب هوك (Webhook Callback URL):</span>
                    <button type="button" @click="copyText(appSettings.meta?.webhook_url, 'meta_wh')" class="min-h-[44px] px-2.5 text-[var(--accent-primary)] hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'meta_wh'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                      <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                      <span>{{ copiedItem === 'meta_wh' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.meta?.webhook_url }}</div>
                </div>

                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="text-[var(--text-secondary)]">رابط إعادة التوجيه (Channel Callback URI):</span>
                    <button type="button" @click="copyText(appSettings.meta?.redirect_uri, 'meta_redir')" class="min-h-[44px] px-2.5 text-[var(--accent-primary)] hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'meta_redir'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                      <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                      <span>{{ copiedItem === 'meta_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.meta?.redirect_uri }}</div>
                </div>

                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="text-[var(--text-secondary)]">رابط تسجيل الدخول (Facebook Login URI):</span>
                    <button type="button" @click="copyText(appSettings.meta?.login_redirect_uri, 'meta_login_redir')" class="min-h-[44px] px-2.5 text-[var(--accent-primary)] hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'meta_login_redir'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                      <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                      <span>{{ copiedItem === 'meta_login_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.meta?.login_redirect_uri }}</div>
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs text-[var(--text-secondary)] space-y-1.5">
                <div class="font-semibold text-[var(--text-primary)]">قائمة التحقق لتطبيق Meta Business App:</div>
                <ul class="space-y-1 list-disc list-inside">
                  <li>أضف كلا الرابطين أعلاه في <span class="font-mono" dir="ltr">Valid OAuth Redirect URIs</span>.</li>
                  <li>لـ Facebook Login for Business: أنشئ Configuration وانسخ <span class="font-mono" dir="ltr">config_id</span> إلى الحقل أعلاه.</li>
                  <li>في وضع التطوير: أضف الحسابات التجريبية ضمن <span class="font-mono" dir="ltr">App Roles → Testers</span>.</li>
                  <li>للوضع الإنتاجي: أكمل <span class="font-mono" dir="ltr">App Review</span> لصلاحيات Messenger و Instagram ثم فعّل Live Mode.</li>
                </ul>
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'meta'" class="w-full sm:w-auto">
                  {{ savingApp === 'meta' ? 'جاري الحفظ...' : 'حفظ إعدادات Meta App' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- TIKTOK APP -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-cyan-50 border border-cyan-200 text-cyan-700 dark:bg-cyan-500/20 dark:border-cyan-500/30 dark:text-cyan-300 flex items-center justify-center font-bold shrink-0">
                  TT
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                    <span>تطبيق تيك توك للأعمال (TikTok for Developers)</span>
                    <BaseBadge :tone="tiktokConfigured ? 'cyan' : 'warning'">
                      {{ tiktokConfigured ? 'مهيأ ومربوط' : 'بانتظار الإعداد' }}
                    </BaseBadge>
                  </h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                    يمكن التجار من ربط حسابات TikTok واستقبال رسائل الـ Direct Messages والتعليقات عبر PKCE OAuth
                  </p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitTikTokForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <InputLabel for="tt-client-key" value="مفتاح العميل (Client Key)" class="mb-1.5" />
                  <TextInput
                    id="tt-client-key"
                    v-model="tiktokForm.client_key"
                    type="text"
                    class="font-mono"
                    dir="ltr"
                    placeholder="e.g. awx1234abcd5678"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <InputLabel for="tt-client-secret" value="الرمز السري (Client Secret)" />
                    <button type="button" @click="showTikTokSecret = !showTikTokSecret" class="min-h-[44px] px-2.5 text-xs text-cyan-700 dark:text-cyan-300 hover:opacity-80 cursor-pointer font-semibold inline-flex items-center">
                      {{ showTikTokSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <TextInput
                    id="tt-client-secret"
                    v-model="tiktokForm.client_secret"
                    :type="showTikTokSecret ? 'text' : 'password'"
                    class="font-mono"
                    dir="ltr"
                    :placeholder="appSettings.tiktok?.client_secret_preview || 'اتركه فارغاً للإبقاء على المفتاح الحالي'"
                  />
                </div>

                <div>
                  <InputLabel for="tt-scopes" value="نطاقات الصلاحيات الإضافية (TikTok Scopes)" class="mb-1.5" />
                  <TextInput
                    id="tt-scopes"
                    v-model="tiktokForm.scopes"
                    type="text"
                    class="font-mono text-cyan-700 dark:text-cyan-200"
                    dir="ltr"
                    placeholder="user.info.profile,im.chat"
                  />
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                <div class="text-xs font-semibold text-[var(--text-primary)]">مفاتيح النطاقات الاختيارية (يتم تضمين <span class="font-mono" dir="ltr">user.info.basic</span> دائماً بشكل افتراضي آمن):</div>
                <div class="flex flex-wrap gap-3">
                  <label
                    v-for="optScope in tiktokOptionalScopes"
                    :key="optScope.value"
                    class="inline-flex items-center gap-2 text-xs text-[var(--text-primary)] cursor-pointer select-none px-2.5 py-1.5 rounded-lg bg-[var(--bg-surface)] border border-[var(--border-subtle)]"
                  >
                    <input
                      type="checkbox"
                      :checked="hasTikTokScope(optScope.value)"
                      @change="toggleTikTokScope(optScope.value)"
                      class="rounded border-[var(--border-strong)] text-cyan-600 focus:ring-0 w-4 h-4 cursor-pointer"
                    />
                    <span class="font-mono" dir="ltr">{{ optScope.value }}</span>
                    <span class="text-[var(--text-muted)]">({{ optScope.label }})</span>
                  </label>
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="text-[var(--text-secondary)]">رابط إعادة التوجيه (Redirect URI):</span>
                    <button type="button" @click="copyText(appSettings.tiktok?.redirect_uri, 'tt_redir')" class="min-h-[44px] px-2.5 text-cyan-700 dark:text-cyan-300 hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'tt_redir'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                      <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                      <span>{{ copiedItem === 'tt_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.tiktok?.redirect_uri }}</div>
                </div>

                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="text-[var(--text-secondary)]">رابط الويب هوك (Webhook URL):</span>
                    <button type="button" @click="copyText(appSettings.tiktok?.webhook_url, 'tt_wh')" class="min-h-[44px] px-2.5 text-cyan-700 dark:text-cyan-300 hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                      <Check v-if="copiedItem === 'tt_wh'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                      <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                      <span>{{ copiedItem === 'tt_wh' ? 'تم النسخ' : 'نسخ' }}</span>
                    </button>
                  </div>
                  <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.tiktok?.webhook_url }}</div>
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs text-[var(--text-secondary)] space-y-1.5">
                <div class="font-semibold text-[var(--text-primary)]">قائمة التحقق لتطبيق TikTok Login Kit:</div>
                <ul class="space-y-1 list-disc list-inside">
                  <li>أضف رابط <span class="font-mono" dir="ltr">Redirect URI</span> المطابق تماماً في <span class="font-mono" dir="ltr">Login Kit → Redirect URI</span>.</li>
                  <li>في وضع Sandbox: أضف الحسابات التجريبية ضمن <span class="font-mono" dir="ltr">Sandbox → Target Users</span>.</li>
                  <li>لا تفعّل <span class="font-mono" dir="ltr">im.chat</span> أو <span class="font-mono" dir="ltr">comment.list</span> إلا بعد اعتمادها في بوابة مطوري TikTok.</li>
                </ul>
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'tiktok'" class="w-full sm:w-auto">
                  {{ savingApp === 'tiktok' ? 'جاري الحفظ...' : 'حفظ إعدادات TikTok App' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- GOOGLE OAUTH APP -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-rose-50 border border-rose-200 text-rose-600 dark:bg-rose-500/20 dark:border-rose-500/30 dark:text-rose-300 flex items-center justify-center font-bold shrink-0">
                  G
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                    <span>تسجيل الدخول عبر Google OAuth</span>
                    <BaseBadge :tone="googleForm.enabled && googleConfigured ? 'success' : 'neutral'">
                      {{ googleForm.enabled && googleConfigured ? 'مفعل' : 'معطل / غير مهيأ' }}
                    </BaseBadge>
                  </h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">يسمح للتجار بالتسجيل وتسجيل الدخول السريع بحساب Google</p>
                </div>
              </div>
              <label class="inline-flex items-center gap-2.5 text-sm font-medium text-[var(--text-primary)] cursor-pointer min-h-[44px] px-2">
                <input type="checkbox" v-model="googleForm.enabled" class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-rose-600 focus:ring-0 w-5 h-5 cursor-pointer" />
                <span>تفعيل زر Google</span>
              </label>
            </div>

            <form @submit.prevent="submitGoogleForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <InputLabel for="google-client-id" value="Google Client ID" class="mb-1.5" />
                  <TextInput
                    id="google-client-id"
                    v-model="googleForm.client_id"
                    type="text"
                    class="font-mono"
                    dir="ltr"
                    placeholder="xxxx.apps.googleusercontent.com"
                  />
                </div>
                <div>
                  <div class="flex items-center justify-between mb-1">
                    <InputLabel for="google-client-secret" value="Google Client Secret" />
                    <button type="button" @click="showGoogleSecret = !showGoogleSecret" class="min-h-[44px] px-2.5 text-xs text-rose-600 dark:text-rose-300 hover:opacity-80 cursor-pointer font-semibold inline-flex items-center">
                      {{ showGoogleSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <TextInput
                    id="google-client-secret"
                    v-model="googleForm.client_secret"
                    :type="showGoogleSecret ? 'text' : 'password'"
                    class="font-mono"
                    dir="ltr"
                    :placeholder="appSettings.google?.client_secret_preview || 'اتركه فارغاً للإبقاء على المفتاح الحالي'"
                  />
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="text-[var(--text-secondary)]">رابط إعادة التوجيه (Authorized Redirect URI):</span>
                  <button type="button" @click="copyText(appSettings.google?.redirect_uri, 'gg_redir')" class="min-h-[44px] px-2.5 text-rose-600 dark:text-rose-300 hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                    <Check v-if="copiedItem === 'gg_redir'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>{{ copiedItem === 'gg_redir' ? 'تم النسخ' : 'نسخ' }}</span>
                  </button>
                </div>
                <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.google?.redirect_uri }}</div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs text-[var(--text-secondary)] space-y-1.5">
                <div class="font-semibold text-[var(--text-primary)]">قائمة التحقق لشاشة موافقة Google OAuth Consent Screen:</div>
                <ul class="space-y-1 list-disc list-inside">
                  <li>أضف رابط <span class="font-mono" dir="ltr">Authorized Redirect URI</span> أعلاه في Google Cloud Console.</li>
                  <li>فعّل النطاقات الأساسية فقط: <span class="font-mono" dir="ltr">openid, email, profile</span>.</li>
                  <li>في وضع Testing: أضف البريد الإلكتروني للمختبرين ضمن <span class="font-mono" dir="ltr">Test Users</span> أو انشر التطبيق (Publish App).</li>
                </ul>
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'google'" class="w-full sm:w-auto">
                  {{ savingApp === 'google' ? 'جاري الحفظ...' : 'حفظ إعدادات Google OAuth' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- GROQ AI CENTRALIZED KEY -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-purple-50 border border-purple-200 text-purple-600 dark:bg-purple-500/20 dark:border-purple-500/30 dark:text-purple-300 flex items-center justify-center shrink-0">
                  <Sparkles class="w-5 h-5" aria-hidden="true" />
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                    <span>الذكاء الاصطناعي المركزي (Groq Cloud API)</span>
                    <BaseBadge :tone="groqForm.enabled && appSettings.groq?.has_api_key ? 'purple' : 'warning'">
                      {{ groqForm.enabled && appSettings.groq?.has_api_key ? 'مفعل وجاهز' : 'غير مفعل' }}
                    </BaseBadge>
                  </h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">يدير كافة الردود الذكية والتلخيص والتفريغ الصوتي مركزيًا بدون مفاتيح لدى المتاجر</p>
                </div>
              </div>
              <label class="inline-flex items-center gap-2.5 text-sm font-medium text-[var(--text-primary)] cursor-pointer min-h-[44px] px-2">
                <input type="checkbox" v-model="groqForm.enabled" class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-purple-600 focus:ring-0 w-5 h-5 cursor-pointer" />
                <span>تفعيل الذكاء الاصطناعي للمنصة</span>
              </label>
            </div>

            <form @submit.prevent="submitGroqForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <div class="flex items-center justify-between mb-1">
                    <InputLabel for="groq-api-key" value="مفتاح Groq API السري" />
                    <button type="button" @click="showGroqSecret = !showGroqSecret" class="min-h-[44px] px-2.5 text-xs text-purple-600 dark:text-purple-300 hover:opacity-80 cursor-pointer font-semibold inline-flex items-center">
                      {{ showGroqSecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <TextInput
                    id="groq-api-key"
                    v-model="groqForm.api_key"
                    :type="showGroqSecret ? 'text' : 'password'"
                    class="font-mono"
                    dir="ltr"
                    :placeholder="appSettings.groq?.api_key_preview || 'gsk_••••••••••••••••••••••••'"
                  />
                </div>

                <div>
                  <InputLabel for="groq-model" value="الموديل الافتراضي للمنصة" class="mb-1.5" />
                  <BaseSelect id="groq-model" v-model="groqForm.model">
                    <option value="llama-3.3-70b-versatile">Llama 3.3 70B Versatile (الأفضل للأعمال واللغة العربية)</option>
                    <option value="llama-3.1-8b-instant">Llama 3.1 8B Instant (فائق السرعة)</option>
                  </BaseSelect>
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-sm text-[var(--text-secondary)] leading-relaxed">
                <strong class="text-purple-700 dark:text-purple-300">ملاحظة معمارية:</strong>
                المتاجر لا يمكنها رؤية هذا المفتاح؛ استهلاك الردود الذكية يُحتسب من حصة رسائل الـ AI الشهرية لكل متجر.
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'groq'" class="w-full sm:w-auto">
                  {{ savingApp === 'groq' ? 'جاري الحفظ...' : 'حفظ وتحديث إعدادات Groq AI' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- DYNAMIC AI PRICING & WALLET SETTINGS -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-600 dark:bg-emerald-500/20 dark:border-emerald-500/30 dark:text-emerald-300 flex items-center justify-center shrink-0">
                  <CreditCard class="w-5 h-5" aria-hidden="true" />
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">حاسبة تسعير الذكاء الاصطناعي الديناميكية</h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">تحكم في سعر الصرف وهامش الربح وأسعار الموديلات لكل مليون توكن بدون تعديل الكود</p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitAiPricingForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                  <InputLabel for="ai-usd-egp" value="سعر صرف الدولار مقابل الجنيه (USD → EGP)" class="mb-1.5" />
                  <TextInput id="ai-usd-egp" v-model="aiPricingForm.usd_to_egp_rate" type="number" step="0.01" min="0.01" class="font-mono" dir="ltr" required />
                </div>
                <div>
                  <InputLabel for="ai-markup-pct" value="نسبة هامش الربح الإضافي (%)" class="mb-1.5" />
                  <TextInput id="ai-markup-pct" v-model="aiPricingForm.ai_markup_percentage" type="number" step="0.01" min="0" class="font-mono" dir="ltr" required />
                </div>
              </div>

              <div class="space-y-3">
                <div
                  v-for="(modelPrice, modelKey) in aiPricingForm.models"
                  :key="'ai-model-price-' + modelKey"
                  class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] grid grid-cols-1 md:grid-cols-3 gap-3 items-end"
                >
                  <div>
                    <div class="text-xs text-[var(--text-secondary)] mb-1">الموديل</div>
                    <div class="text-sm font-mono font-bold text-[var(--text-primary)] truncate" dir="ltr">{{ modelKey }}</div>
                  </div>
                  <div>
                    <InputLabel :for="'in-' + modelKey" value="سعر الإرسال / 1M توكن (USD)" class="mb-1" />
                    <TextInput :id="'in-' + modelKey" v-model="modelPrice.input_price_per_1m_usd" type="number" step="0.0001" min="0" class="font-mono" dir="ltr" required />
                  </div>
                  <div>
                    <InputLabel :for="'out-' + modelKey" value="سعر الاستقبال / 1M توكن (USD)" class="mb-1" />
                    <TextInput :id="'out-' + modelKey" v-model="modelPrice.output_price_per_1m_usd" type="number" step="0.0001" min="0" class="font-mono" dir="ltr" required />
                  </div>
                </div>
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'ai_pricing'" class="w-full sm:w-auto">
                  {{ savingApp === 'ai_pricing' ? 'جاري الحفظ...' : 'حفظ تسعير الذكاء الاصطناعي' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- FAWRY PAYMENT GATEWAY -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200 text-amber-600 dark:bg-amber-500/20 dark:border-amber-500/30 dark:text-amber-300 flex items-center justify-center shrink-0">
                  <CreditCard class="w-5 h-5" aria-hidden="true" />
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                    <span>بوابة الدفع الإلكتروني فوري (FawryPay)</span>
                    <BaseBadge :tone="fawryConfigured ? 'warning' : 'neutral'">
                      {{ fawryForm.mode === 'production' ? 'إنتاج (Live)' : 'تجريبي (Sandbox)' }}
                    </BaseBadge>
                  </h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">تحصيل اشتراكات الباقات بالجنيه المصري (ج.م) مع توقيع SHA-256</p>
                </div>
              </div>
            </div>

            <form @submit.prevent="submitFawryForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                  <InputLabel for="fawry-merchant-code" value="كود التاجر (Merchant Code)" class="mb-1.5" />
                  <TextInput
                    id="fawry-merchant-code"
                    v-model="fawryForm.merchant_code"
                    type="text"
                    required
                    class="font-mono"
                    dir="ltr"
                  />
                </div>

                <div>
                  <div class="flex items-center justify-between mb-1">
                    <InputLabel for="fawry-security-key" value="المفتاح الأمني (Security Key)" />
                    <button type="button" @click="showFawrySecret = !showFawrySecret" class="min-h-[44px] px-2.5 text-xs text-amber-700 dark:text-amber-300 hover:opacity-80 cursor-pointer font-semibold inline-flex items-center">
                      {{ showFawrySecret ? 'إخفاء' : 'إظهار' }}
                    </button>
                  </div>
                  <TextInput
                    id="fawry-security-key"
                    v-model="fawryForm.security_key"
                    :type="showFawrySecret ? 'text' : 'password'"
                    :required="!appSettings.fawry?.has_security_key"
                    class="font-mono"
                    dir="ltr"
                    :placeholder="appSettings.fawry?.security_key_preview || 'مطلوب عند التهيئة الأولى'"
                  />
                </div>

                <div>
                  <InputLabel for="fawry-wallet" value="محفظة التاجر (اختياري)" class="mb-1.5" />
                  <TextInput
                    id="fawry-wallet"
                    v-model="fawryForm.merchant_wallet"
                    type="text"
                    class="font-mono"
                    dir="ltr"
                  />
                </div>

                <div>
                  <InputLabel for="fawry-mode" value="وضع التشغيل" class="mb-1.5" />
                  <BaseSelect id="fawry-mode" v-model="fawryForm.mode">
                    <option value="sandbox">تجريبي (Sandbox)</option>
                    <option value="production">إنتاج فعلي (Production)</option>
                  </BaseSelect>
                </div>
              </div>

              <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                <div class="flex items-center justify-between text-xs">
                  <span class="text-[var(--text-secondary)]">رابط استدعاء إشعارات فوري (Fawry Webhook URL):</span>
                  <button type="button" @click="copyText(appSettings.fawry?.webhook_url, 'fw_wh')" class="min-h-[44px] px-2.5 text-amber-700 dark:text-amber-300 hover:opacity-80 font-semibold inline-flex items-center gap-1 cursor-pointer">
                    <Check v-if="copiedItem === 'fw_wh'" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                    <Copy v-else class="w-3.5 h-3.5" aria-hidden="true" />
                    <span>{{ copiedItem === 'fw_wh' ? 'تم النسخ' : 'نسخ' }}</span>
                  </button>
                </div>
                <div class="text-xs font-mono text-[var(--text-primary)] truncate select-all" dir="ltr">{{ appSettings.fawry?.webhook_url }}</div>
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'fawry'" class="w-full sm:w-auto">
                  {{ savingApp === 'fawry' ? 'جاري الحفظ...' : 'حفظ إعدادات فوري (Fawry)' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- MANUAL GATEWAYS (INSTAPAY & VODAFONE CASH) -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex items-center gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="w-11 h-11 rounded-xl bg-purple-50 border border-purple-200 text-purple-600 dark:bg-purple-500/20 dark:border-purple-500/30 dark:text-purple-300 flex items-center justify-center shrink-0">
                <CreditCard class="w-5 h-5" aria-hidden="true" />
              </div>
              <div>
                <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">بوابات الشحن اليدوي (InstaPay &amp; Vodafone Cash)</h2>
                <p class="text-sm text-[var(--text-secondary)] mt-0.5">البيانات المعروضة لأصحاب المتاجر عند شحن المحفظة ورفع إيصال التحويل</p>
              </div>
            </div>

            <form @submit.prevent="submitManualGatewaysForm" class="space-y-4">
              <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                  <InputLabel for="gw-instapay-address" value="عنوان InstaPay" class="mb-1.5" />
                  <TextInput id="gw-instapay-address" v-model="manualGatewaysForm.instapay_address" type="text" class="font-mono" dir="ltr" placeholder="vertex@instapay" />
                </div>
                <div>
                  <InputLabel for="gw-instapay-name" value="اسم المستلم (InstaPay)" class="mb-1.5" />
                  <TextInput id="gw-instapay-name" v-model="manualGatewaysForm.instapay_name" type="text" placeholder="VERTEX Cloud" />
                </div>
                <div>
                  <InputLabel for="gw-vodafone" value="رقم فودافون كاش" class="mb-1.5" />
                  <TextInput id="gw-vodafone" v-model="manualGatewaysForm.vodafone_cash_number" type="text" class="font-mono" dir="ltr" placeholder="01000000000" />
                </div>
              </div>

              <div class="pt-1 flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'manual_gateways'" class="w-full sm:w-auto">
                  {{ savingApp === 'manual_gateways' ? 'جاري الحفظ...' : 'حفظ بيانات InstaPay و Vodafone Cash' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>

          <!-- FIREBASE CLOUD MESSAGING (FCM v1) -->
          <BaseCard class="space-y-5 text-start">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
              <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-amber-50 border border-amber-200 text-amber-600 dark:bg-amber-500/20 dark:border-amber-500/30 dark:text-amber-300 flex items-center justify-center shrink-0">
                  <Sparkles class="w-5 h-5" aria-hidden="true" />
                </div>
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                    <span>إشعارات Android (Firebase FCM v1)</span>
                    <BaseBadge :tone="appSettings.firebase?.configured && firebaseForm.enabled ? 'success' : 'warning'">
                      {{ appSettings.firebase?.configured && firebaseForm.enabled ? 'مفعّل' : 'غير مُعدّ' }}
                    </BaseBadge>
                  </h2>
                  <p class="text-sm text-[var(--text-secondary)] mt-0.5">
                    يُخزّن ملف Service Account JSON مشفّراً في قاعدة البيانات لإرسال إشعارات FCM HTTP v1.
                  </p>
                </div>
              </div>
              <label class="inline-flex items-center gap-2 text-sm font-medium text-[var(--text-primary)] cursor-pointer">
                <input v-model="firebaseForm.enabled" type="checkbox" class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-emerald-600 focus:ring-0 w-5 h-5 cursor-pointer" />
                <span>تفعيل FCM Push</span>
              </label>
            </div>

            <div v-if="appSettings.firebase?.configured" class="p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono flex flex-wrap items-center gap-4" dir="ltr">
              <span>Project: <strong>{{ appSettings.firebase.project_id }}</strong></span>
              <span>Client: <strong>{{ appSettings.firebase.client_email_preview }}</strong></span>
            </div>

            <form @submit.prevent="submitFirebaseForm" class="space-y-4">
              <div>
                <InputLabel for="fb-sa-json" value="Service Account JSON (اتركه فارغاً للإبقاء على الحالي)" class="mb-1.5" />
                <textarea
                  id="fb-sa-json"
                  v-model="firebaseForm.service_account_json"
                  rows="5"
                  dir="ltr"
                  placeholder='{"type":"service_account","project_id":"...","client_email":"...","private_key":"-----BEGIN PRIVATE KEY-----..."}'
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-xs font-mono text-[var(--text-primary)] focus:outline-none focus:border-[var(--accent-primary)]"
                ></textarea>
              </div>
              <div class="flex justify-end">
                <BaseButton type="submit" :loading="savingApp === 'firebase'" class="w-full sm:w-auto">
                  {{ savingApp === 'firebase' ? 'جاري الحفظ...' : 'حفظ إعدادات Firebase FCM v1' }}
                </BaseButton>
              </div>
            </form>
          </BaseCard>
        </div>

        <!-- 6. TAB: BUSINESSES (Mobile Cards + Desktop Compact Table) -->
        <BaseCard v-else-if="activeTab === 'businesses'" class="space-y-5">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                <Store class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true" />
                <span>كافة المتاجر المسجلة ({{ businesses.total || 0 }})</span>
              </h2>
              <BaseButton size="sm" @click="openCreateBusinessModal">
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة متجر جديد</span>
              </BaseButton>
            </div>

            <div class="relative w-full sm:w-80">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                v-model="businessesSearch"
                @input="onBusinessesSearchInput"
                type="search"
                placeholder="بحث باسم المتجر أو المالك في الخادم..."
                aria-label="بحث في المتاجر"
                class="w-full min-h-[44px] ps-10 pe-4 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-indigo-500/25"
              />
            </div>
          </div>

          <div v-if="(businesses.data || []).length === 0" class="py-10 text-center text-sm text-[var(--text-secondary)]">
            لا توجد متاجر مطابقة للبحث.
          </div>

          <template v-else>
            <!-- Mobile Stacked Store Cards (< md) -->
            <div class="md:hidden space-y-3">
              <div
                v-for="b in (businesses.data || [])"
                :key="'b-m-' + b.id"
                class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3"
              >
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <div class="flex items-center gap-2">
                      <span class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">#{{ b.id }}</span>
                      <h3 class="font-semibold text-[var(--text-primary)] text-sm truncate">{{ b.name }}</h3>
                    </div>
                    <div class="text-xs text-[var(--text-secondary)] mt-1">{{ b.user?.name || 'غير معروف' }}</div>
                    <div class="text-xs font-mono text-[var(--text-muted)] truncate" dir="ltr">{{ b.user?.email }}</div>
                  </div>
                  <div class="flex flex-wrap gap-1 font-mono text-xs shrink-0" dir="ltr">
                    <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300 font-semibold">WA</span>
                    <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300 font-semibold">TG</span>
                    <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 font-semibold">FB</span>
                    <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-50 text-pink-700 dark:bg-pink-500/20 dark:text-pink-300 font-semibold">IG</span>
                    <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-50 text-cyan-700 dark:bg-cyan-500/20 dark:text-cyan-300 font-semibold">TT</span>
                  </div>
                </div>

                <div class="flex items-center justify-between text-xs text-[var(--text-secondary)] pt-1">
                  <span>{{ b.contacts_count || 0 }} عميل • {{ b.conversations_count || 0 }} محادثة</span>
                  <span class="font-mono text-[var(--text-muted)]">{{ b.created_at ? new Date(b.created_at).toLocaleDateString('ar-EG') : '—' }}</span>
                </div>

                <div class="flex items-center justify-between gap-2 text-xs font-mono bg-[var(--bg-surface)] px-3 py-2 rounded-lg border border-[var(--border-subtle)]" dir="ltr">
                  <span class="text-purple-700 dark:text-purple-300">Free: {{ Number(b.user?.free_ai_balance || 0).toFixed(2) }}</span>
                  <span class="text-indigo-700 dark:text-indigo-300">Wallet: {{ Number(b.user?.wallet_balance || 0).toFixed(2) }} EGP</span>
                </div>

                <div class="flex items-center gap-2 pt-2 border-t border-[var(--border-subtle)]">
                  <BaseButton class="flex-1" size="sm" :loading="impersonatingId === b.id" @click="impersonateBusiness(b.id)">
                    <LogIn class="w-4 h-4 shrink-0" aria-hidden="true" />
                    <span>دخول للمتجر</span>
                  </BaseButton>
                  <BaseButton size="sm" variant="soft" @click="openWalletModal(b)">
                    <span>رصيد AI</span>
                  </BaseButton>
                  <button
                    type="button"
                    @click="openEditBusinessModal(b)"
                    class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-surface)] hover:bg-[var(--bg-input)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition cursor-pointer"
                    title="تعديل المتجر"
                    aria-label="تعديل المتجر"
                  >
                    <Pencil class="w-4 h-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    @click="deleteBusiness(b)"
                    class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 transition cursor-pointer"
                    title="حذف المتجر"
                    aria-label="حذف المتجر"
                  >
                    <Trash2 class="w-4 h-4" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </div>

            <!-- Desktop Table (md+) -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs font-semibold">
                  <tr>
                    <th class="py-3 px-3 text-start">#</th>
                    <th class="py-3 px-3 text-start">اسم المتجر</th>
                    <th class="py-3 px-3 text-start">المالك</th>
                    <th class="py-3 px-3 text-center">قنوات الربط</th>
                    <th class="py-3 px-3 text-center">العملاء</th>
                    <th class="py-3 px-3 text-center">المحادثات</th>
                    <th class="py-3 px-3 text-center">محفظة AI (ج.م)</th>
                    <th class="py-3 px-3 text-center">تاريخ الإنشاء</th>
                    <th class="py-3 px-3 text-end">إجراءات</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="b in (businesses.data || [])" :key="b.id" class="hover:bg-[var(--bg-elevated)] transition">
                    <td class="py-3.5 px-3 font-mono text-[var(--text-muted)]">{{ b.id }}</td>
                    <td class="py-3.5 px-3 font-semibold text-[var(--text-primary)]">{{ b.name }}</td>
                    <td class="py-3.5 px-3 text-[var(--text-secondary)]">
                      <div class="text-[var(--text-primary)]">{{ b.user?.name || 'غير معروف' }}</div>
                      <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ b.user?.email }}</div>
                    </td>
                    <td class="py-3.5 px-3 text-center">
                      <div class="inline-flex items-center gap-1 font-mono text-xs" dir="ltr">
                        <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300 font-semibold">WA</span>
                        <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300 font-semibold">TG</span>
                        <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300 font-semibold">FB</span>
                        <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-50 text-pink-700 dark:bg-pink-500/20 dark:text-pink-300 font-semibold">IG</span>
                        <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-50 text-cyan-700 dark:bg-cyan-500/20 dark:text-cyan-300 font-semibold">TT</span>
                        <span v-if="!b.whatsapp_account && !b.telegram_account && !b.facebook_account && !b.instagram_account && !b.tiktok_account" class="text-[var(--text-muted)]">بدون</span>
                      </div>
                    </td>
                    <td class="py-3.5 px-3 text-center font-mono font-bold text-[var(--text-primary)]">{{ b.contacts_count || 0 }}</td>
                    <td class="py-3.5 px-3 text-center font-mono font-bold text-[var(--text-primary)]">{{ b.conversations_count || 0 }}</td>
                    <td class="py-3.5 px-3 text-center font-mono text-xs" dir="ltr">
                      <div class="text-purple-700 dark:text-purple-300 font-semibold">F: {{ Number(b.user?.free_ai_balance || 0).toFixed(2) }}</div>
                      <div class="text-indigo-700 dark:text-indigo-300 font-semibold">W: {{ Number(b.user?.wallet_balance || 0).toFixed(2) }}</div>
                    </td>
                    <td class="py-3.5 px-3 text-center font-mono text-xs text-[var(--text-secondary)]">
                      {{ b.created_at ? new Date(b.created_at).toLocaleDateString('ar-EG') : '—' }}
                    </td>
                    <td class="py-3.5 px-3 text-end">
                      <div class="flex items-center justify-end gap-2">
                        <BaseButton size="sm" variant="soft" @click="openWalletModal(b)" title="تعديل رصيد محفظة AI">
                          <span>رصيد AI</span>
                        </BaseButton>
                        <BaseButton size="sm" :loading="impersonatingId === b.id" @click="impersonateBusiness(b.id)" title="دخول لإدارة المتجر">
                          <LogIn class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                          <span>دخول</span>
                        </BaseButton>
                        <button
                          type="button"
                          @click="openEditBusinessModal(b)"
                          class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition cursor-pointer"
                          title="تعديل المتجر"
                          aria-label="تعديل المتجر"
                        >
                          <Pencil class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button
                          type="button"
                          @click="deleteBusiness(b)"
                          class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 transition cursor-pointer"
                          title="حذف المتجر"
                          aria-label="حذف المتجر"
                        >
                          <Trash2 class="w-4 h-4" aria-hidden="true" />
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <!-- Server-Side Pagination -->
          <div v-if="(businesses.last_page || 1) > 1" class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-[var(--border-subtle)] text-sm">
            <span class="text-[var(--text-secondary)]">
              صفحة {{ businesses.current_page }} من {{ businesses.last_page }} (الإجمالي: {{ businesses.total }})
            </span>
            <div class="flex items-center gap-2">
              <BaseButton variant="secondary" size="sm" :disabled="businesses.current_page <= 1 || loading" @click="changeBusinessesPage(businesses.current_page - 1)">
                السابق
              </BaseButton>
              <BaseButton variant="secondary" size="sm" :disabled="businesses.current_page >= businesses.last_page || loading" @click="changeBusinessesPage(businesses.current_page + 1)">
                التالي
              </BaseButton>
            </div>
          </div>
        </BaseCard>

        <!-- 7. TAB: USERS & STORE OWNERS (Mobile Cards + Desktop Table) -->
        <BaseCard v-else-if="activeTab === 'users'" class="space-y-5">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                <Users class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
                <span>المستخدمين وأصحاب المتاجر ({{ users.total || 0 }})</span>
              </h2>
              <BaseButton size="sm" @click="openCreateUserModal">
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة مستخدم جديد</span>
              </BaseButton>
            </div>

            <div class="relative w-full sm:w-80">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                v-model="usersSearch"
                @input="onUsersSearchInput"
                type="search"
                placeholder="بحث بالاسم أو البريد في الخادم..."
                aria-label="بحث في المستخدمين"
                class="w-full min-h-[44px] ps-10 pe-4 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-purple-500 focus:ring-2 focus:ring-purple-500/25"
              />
            </div>
          </div>

          <div v-if="(users.data || []).length === 0" class="py-10 text-center text-sm text-[var(--text-secondary)]">
            لا يوجد مستخدمون مطابقون للبحث.
          </div>

          <template v-else>
            <!-- Mobile Stacked User Cards (< md) -->
            <div class="md:hidden space-y-3">
              <div
                v-for="u in (users.data || [])"
                :key="'u-m-' + u.id"
                class="p-4 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3"
              >
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <div class="flex items-center gap-2">
                      <span class="font-semibold text-[var(--text-primary)] text-sm truncate">{{ u.name }}</span>
                      <Crown v-if="u.is_super_admin" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
                    </div>
                    <div class="text-xs font-mono text-[var(--text-secondary)] truncate mt-0.5" dir="ltr">{{ u.email }}</div>
                  </div>
                  <BaseBadge :tone="u.is_super_admin ? 'warning' : 'neutral'" class="shrink-0">
                    {{ u.is_super_admin ? 'Super Admin' : 'Store Owner' }}
                  </BaseBadge>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-[var(--text-secondary)]">
                  <span class="font-mono text-purple-700 dark:text-purple-300 font-bold">{{ u.businesses_count || 0 }} متجر</span>
                  <BaseBadge v-if="u.active_subscription?.plan" tone="warning">{{ u.active_subscription.plan.name }}</BaseBadge>
                  <span v-else class="text-[var(--text-muted)]">بدون اشتراك</span>
                </div>

                <div class="flex items-center justify-between gap-2 text-xs font-mono bg-[var(--bg-surface)] px-3 py-2 rounded-lg border border-[var(--border-subtle)]" dir="ltr">
                  <span class="text-indigo-700 dark:text-indigo-300">Wallet: {{ Number(u.wallet_balance || 0).toFixed(2) }}</span>
                  <span class="text-purple-700 dark:text-purple-300">Free AI: {{ Number(u.free_ai_balance || 0).toFixed(2) }}</span>
                </div>

                <div class="flex items-center gap-2 pt-2 border-t border-[var(--border-subtle)]">
                  <BaseButton class="flex-1" variant="soft" size="sm" @click="openUserWalletModal(u)">
                    <span>المحفظة</span>
                  </BaseButton>
                  <BaseButton class="flex-1" variant="secondary" size="sm" @click="openAssignPlanModal(u)">
                    <CreditCard class="w-4 h-4 text-amber-600 dark:text-amber-300 shrink-0" aria-hidden="true" />
                    <span>تعيين باقة</span>
                  </BaseButton>
                  <button
                    type="button"
                    @click="openEditUserModal(u)"
                    class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-surface)] hover:bg-[var(--bg-input)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition cursor-pointer"
                    title="تعديل المستخدم"
                    aria-label="تعديل المستخدم"
                  >
                    <Pencil class="w-4 h-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    @click="deleteUser(u)"
                    class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 transition cursor-pointer"
                    title="حذف المستخدم"
                    aria-label="حذف المستخدم"
                  >
                    <Trash2 class="w-4 h-4" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </div>

            <!-- Desktop Table (md+) -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs font-semibold">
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
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="u in (users.data || [])" :key="u.id" class="hover:bg-[var(--bg-elevated)] transition">
                    <td class="py-3.5 px-3 font-mono text-[var(--text-muted)]">{{ u.id }}</td>
                    <td class="py-3.5 px-3 font-semibold text-[var(--text-primary)]">
                      <div class="flex items-center gap-2">
                        <span>{{ u.name }}</span>
                        <Crown v-if="u.is_super_admin" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
                      </div>
                    </td>
                    <td class="py-3.5 px-3 font-mono text-[var(--text-secondary)]" dir="ltr">{{ u.email }}</td>
                    <td class="py-3.5 px-3 text-center font-mono font-bold text-purple-700 dark:text-purple-300">{{ u.businesses_count || 0 }} متجر</td>
                    <td class="py-3.5 px-3 text-center">
                      <BaseBadge v-if="u.active_subscription?.plan" tone="warning">{{ u.active_subscription.plan.name }}</BaseBadge>
                      <span v-else class="text-[var(--text-muted)] text-xs">بدون اشتراك</span>
                    </td>
                    <td class="py-3.5 px-3 text-center">
                      <BaseBadge :tone="u.is_super_admin ? 'warning' : 'neutral'">
                        {{ u.is_super_admin ? 'Super Admin' : 'Store Owner' }}
                      </BaseBadge>
                    </td>
                    <td class="py-3.5 px-3 text-end">
                      <div class="flex items-center justify-end gap-2">
                        <BaseButton size="sm" variant="soft" @click="openUserWalletModal(u)" title="تعديل محفظة المالك">
                          <span>{{ Number(u.wallet_balance || 0).toFixed(0) }} ج.م</span>
                        </BaseButton>
                        <button
                          type="button"
                          @click="openAssignPlanModal(u)"
                          class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 dark:bg-amber-500/15 dark:hover:bg-amber-500/25 dark:text-amber-300 dark:border-amber-500/30 transition cursor-pointer"
                          title="تعيين باقة"
                          aria-label="تعيين باقة للمستخدم"
                        >
                          <CreditCard class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button
                          type="button"
                          @click="openEditUserModal(u)"
                          class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] hover:border-[var(--border-strong)] transition cursor-pointer"
                          title="تعديل المستخدم"
                          aria-label="تعديل المستخدم"
                        >
                          <Pencil class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button
                          type="button"
                          @click="deleteUser(u)"
                          class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 dark:text-rose-300 dark:border-rose-500/30 transition cursor-pointer"
                          title="حذف المستخدم"
                          aria-label="حذف المستخدم"
                        >
                          <Trash2 class="w-4 h-4" aria-hidden="true" />
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <!-- Server-Side Pagination -->
          <div v-if="(users.last_page || 1) > 1" class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-[var(--border-subtle)] text-sm">
            <span class="text-[var(--text-secondary)]">
              صفحة {{ users.current_page }} من {{ users.last_page }} (الإجمالي: {{ users.total }})
            </span>
            <div class="flex items-center gap-2">
              <BaseButton variant="secondary" size="sm" :disabled="users.current_page <= 1 || loading" @click="changeUsersPage(users.current_page - 1)">
                السابق
              </BaseButton>
              <BaseButton variant="secondary" size="sm" :disabled="users.current_page >= users.last_page || loading" @click="changeUsersPage(users.current_page + 1)">
                التالي
              </BaseButton>
            </div>
          </div>
        </BaseCard>

        <!-- 8. TAB: PRICING PLANS -->
        <BaseCard v-else-if="activeTab === 'plans'" class="space-y-6">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                <CreditCard class="w-4 h-4 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true" />
                <span>باقات التسعير والاشتراكات ({{ plans.length }})</span>
              </h2>
              <p class="text-sm text-[var(--text-secondary)] mt-1">إدارة الخطط، حصص الرسائل والذكاء الاصطناعي، وحد التلخيص اليومي بالعملة الموحدة (ج.م)</p>
            </div>
            <BaseButton class="w-full sm:w-auto shrink-0" @click="openCreatePlanModal">
              <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>إنشاء باقة جديدة</span>
            </BaseButton>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
            <div
              v-for="p in plans"
              :key="p.id"
              class="p-5 rounded-2xl border flex flex-col justify-between space-y-4 transition"
              :class="p.is_active
                ? 'bg-[var(--bg-elevated)] border-[var(--border-subtle)] hover:border-[var(--border-strong)]'
                : 'bg-[var(--bg-elevated)]/60 border-rose-300 dark:border-rose-500/30 opacity-80'"
            >
              <div class="space-y-3.5">
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <div class="flex items-center gap-2 flex-wrap">
                      <h3 class="text-base font-bold text-[var(--text-primary)]">{{ p.name }}</h3>
                      <BaseBadge v-if="p.is_trial_default" tone="warning">تجريبية افتراضية</BaseBadge>
                    </div>
                    <span class="inline-block mt-1.5 px-2.5 py-0.5 rounded-md text-xs font-mono bg-[var(--bg-surface)] text-[var(--text-primary)] border border-[var(--border-subtle)] uppercase">
                      {{ p.type }}
                    </span>
                  </div>

                  <button
                    type="button"
                    @click="togglePlanActive(p)"
                    class="min-h-[44px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition cursor-pointer shrink-0"
                    :class="p.is_active
                      ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                      : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30'"
                  >
                    {{ p.is_active ? 'مفعلة' : 'معطلة' }}
                  </button>
                </div>

                <p v-if="p.description" class="text-sm text-[var(--text-secondary)] leading-relaxed">{{ p.description }}</p>

                <div class="grid grid-cols-2 gap-2.5 p-3.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-center">
                  <div>
                    <span class="block text-xs text-[var(--text-secondary)]">شهرياً</span>
                    <span class="text-sm font-black text-[var(--text-primary)] font-mono">{{ p.price_monthly }} ج.م</span>
                  </div>
                  <div>
                    <span class="block text-xs text-[var(--text-secondary)]">سنوياً</span>
                    <span class="text-sm font-black text-[var(--text-primary)] font-mono">{{ p.price_yearly }} ج.م</span>
                  </div>
                </div>

                <div class="space-y-2 text-xs text-[var(--text-primary)]">
                  <div class="flex items-center justify-between">
                    <span class="text-[var(--text-secondary)]">الحد الأقصى للمتاجر:</span>
                    <span class="font-mono font-bold">{{ p.max_businesses ?? 'غير محدود' }}</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-[var(--text-secondary)]">الرسائل الاعتيادية / شهر:</span>
                    <span class="font-mono font-bold">{{ p.monthly_message_quota ?? 'غير محدود' }}</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-[var(--text-secondary)]">ردود AI الذكية / شهر:</span>
                    <span class="font-mono font-bold text-purple-700 dark:text-purple-300">{{ p.monthly_ai_quota ?? 'غير محدود' }}</span>
                  </div>
                  <div class="flex items-center justify-between">
                    <span class="text-[var(--text-secondary)]">حد التلخيص اليومي:</span>
                    <span class="font-mono font-bold text-sky-700 dark:text-sky-300">{{ p.daily_summarize_limit ?? 'غير محدود' }}</span>
                  </div>
                </div>
              </div>

              <div class="pt-3.5 border-t border-[var(--border-subtle)] flex items-center justify-end gap-2.5">
                <BaseButton variant="secondary" size="sm" @click="openEditPlanModal(p)">
                  <Pencil class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>تعديل</span>
                </BaseButton>
                <BaseButton variant="danger" size="sm" @click="deletePlan(p)">
                  <Trash2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>حذف</span>
                </BaseButton>
              </div>
            </div>
          </div>
        </BaseCard>

        <!-- 9. TAB: TRANSACTIONS -->
        <BaseCard v-else-if="activeTab === 'transactions'" class="space-y-4 text-start">
          <div>
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
              <Clock class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true" />
              <span>سجل المعاملات والمدفوعات الإلكترونية ({{ paymentTransactions.length }})</span>
            </h2>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">عمليات سداد الاشتراكات وتجديد الباقات المسجلة عبر بوابة فوري بالجنيه المصري (ج.م)</p>
          </div>

          <div v-if="paymentTransactions.length === 0" class="p-8 text-center text-[var(--text-secondary)] text-sm bg-[var(--bg-elevated)] rounded-xl border border-[var(--border-subtle)]">
            لا توجد عمليات دفع مسجلة حتى الآن.
          </div>

          <template v-else>
            <!-- Mobile Stacked Transactions -->
            <div class="md:hidden space-y-3">
              <div
                v-for="t in paymentTransactions"
                :key="'tx-m-' + t.id"
                class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2 text-xs"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="font-mono text-amber-700 dark:text-amber-300 font-bold select-all" dir="ltr">{{ t.fawry_reference_number || t.reference_number }}</span>
                  <BaseBadge :tone="t.status === 'paid' ? 'success' : 'warning'">
                    {{ t.status === 'paid' ? 'مدفوع ومكتمل' : 'بانتظار السداد' }}
                  </BaseBadge>
                </div>
                <div class="font-semibold text-[var(--text-primary)] text-sm">{{ t.user?.name || 'مستخدم' }}</div>
                <div class="text-[var(--text-muted)] font-mono truncate" dir="ltr">{{ t.user?.email }}</div>
                <div class="flex items-center justify-between pt-2 border-t border-[var(--border-subtle)] text-[var(--text-secondary)]">
                  <span>{{ t.plan?.name || t.type }}</span>
                  <span class="font-bold text-[var(--text-primary)] font-mono">{{ t.amount }} ج.م</span>
                </div>
                <div class="text-[var(--text-muted)] font-mono">
                  {{ t.created_at ? new Date(t.created_at).toLocaleDateString('ar-EG') : '—' }}
                </div>
              </div>
            </div>

            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead>
                  <tr class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs font-semibold">
                    <th class="text-start py-3 px-2 font-mono">رقم المرجع (Fawry Ref)</th>
                    <th class="text-start py-3 px-2">التاجر / المستخدم</th>
                    <th class="text-start py-3 px-2">الباقة</th>
                    <th class="text-start py-3 px-2">المبلغ</th>
                    <th class="text-start py-3 px-2">الحالة</th>
                    <th class="text-start py-3 px-2">التاريخ</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="t in paymentTransactions" :key="t.id" class="text-[var(--text-secondary)] hover:bg-[var(--bg-elevated)] transition">
                    <td class="py-3.5 px-2 font-mono text-amber-700 dark:text-amber-300 font-bold select-all" dir="ltr">
                      {{ t.fawry_reference_number || t.reference_number }}
                    </td>
                    <td class="py-3.5 px-2">
                      <div class="font-semibold text-[var(--text-primary)]">{{ t.user?.name || 'مستخدم' }}</div>
                      <div class="text-xs text-[var(--text-muted)] font-mono" dir="ltr">{{ t.user?.email }}</div>
                    </td>
                    <td class="py-3.5 px-2">
                      <BaseBadge tone="neutral">{{ t.plan?.name || t.type }}</BaseBadge>
                    </td>
                    <td class="py-3.5 px-2 font-bold text-[var(--text-primary)] font-mono">{{ t.amount }} ج.م</td>
                    <td class="py-3.5 px-2">
                      <BaseBadge :tone="t.status === 'paid' ? 'success' : 'warning'">
                        {{ t.status === 'paid' ? 'مدفوع ومكتمل' : 'بانتظار السداد' }}
                      </BaseBadge>
                    </td>
                    <td class="py-3.5 px-2 font-mono text-[var(--text-secondary)] text-xs">
                      {{ t.created_at ? new Date(t.created_at).toLocaleDateString('ar-EG') : '—' }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </BaseCard>

        <!-- 9.5. TAB: MANUAL TOP-UP REQUESTS -->
        <BaseCard v-else-if="activeTab === 'topups'" class="space-y-4 text-start">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">طلبات شحن المحفظة (InstaPay &amp; Vodafone Cash)</h2>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">راجع إيصالات التحويل واعتمد لإضافة الرصيد ذرياً أو ارفض مع سبب</p>
            </div>
            <div class="flex items-center gap-1.5">
              <button
                v-for="st in [{ k: '', l: 'الكل' }, { k: 'pending', l: 'قيد المراجعة' }, { k: 'approved', l: 'مقبول' }, { k: 'rejected', l: 'مرفوض' }]"
                :key="'topup-f-' + st.k"
                type="button"
                @click="topupFilterStatus = st.k; fetchTopupRequests()"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold border cursor-pointer"
                :class="topupFilterStatus === st.k ? 'bg-purple-600 text-white border-purple-600' : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'"
              >
                {{ st.l }}
              </button>
            </div>
          </div>

          <div v-if="topupRequestsList.length === 0" class="py-10 text-center text-sm text-[var(--text-secondary)]">
            لا توجد طلبات شحن مطابقة.
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-xs sm:text-sm text-start">
              <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs">
                <tr>
                  <th class="py-3 px-2 text-start">المالك</th>
                  <th class="py-3 px-2 text-center">البوابة</th>
                  <th class="py-3 px-2 text-center">المبلغ</th>
                  <th class="py-3 px-2 text-start">المرجع</th>
                  <th class="py-3 px-2 text-center">الحالة</th>
                  <th class="py-3 px-2 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="req in topupRequestsList" :key="'tr-' + req.id" class="hover:bg-[var(--bg-elevated)]/60">
                  <td class="py-3 px-2">
                    <div class="font-semibold text-[var(--text-primary)]">{{ req.user?.name || 'غير معروف' }}</div>
                    <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ req.user?.email }}</div>
                  </td>
                  <td class="py-3 px-2 text-center font-semibold">{{ req.method === 'instapay' ? 'InstaPay' : 'Vodafone Cash' }}</td>
                  <td class="py-3 px-2 text-center font-mono font-bold" dir="ltr">{{ Number(req.amount_egp || 0).toFixed(2) }} EGP</td>
                  <td class="py-3 px-2 font-mono text-xs" dir="ltr">{{ req.sender_reference }}</td>
                  <td class="py-3 px-2 text-center">
                    <BaseBadge :tone="req.status === 'approved' ? 'success' : req.status === 'rejected' ? 'danger' : 'warning'">
                      {{ req.status === 'approved' ? 'مقبول' : req.status === 'rejected' ? 'مرفوض' : 'قيد المراجعة' }}
                    </BaseBadge>
                  </td>
                  <td class="py-3 px-2 text-end">
                    <div class="flex items-center justify-end gap-2">
                      <BaseButton size="sm" variant="secondary" @click="openTopupReviewModal(req)">
                        <span>{{ req.status === 'pending' ? 'مراجعة / إيصال' : 'عرض الإيصال' }}</span>
                      </BaseButton>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </BaseCard>

        <!-- 9.75. TAB: PUSH BROADCASTS -->
        <BaseCard v-else-if="activeTab === 'broadcasts'" class="space-y-5 text-start">
          <div>
            <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">إرسال إشعار عام (Push &amp; In-App Broadcast)</h2>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">
              أرسل إشعاراً فورياً عبر Firebase FCM ومركز الإشعارات داخل التطبيق إلى شريحة محددة.
            </p>
          </div>

          <form @submit.prevent="submitBroadcastForm" class="space-y-4 max-w-2xl">
            <div>
              <InputLabel for="bc-title" value="عنوان الإشعار" class="mb-1.5" />
              <TextInput id="bc-title" v-model="broadcastForm.title" type="text" placeholder="مثال: تحديث جديد في VERTEX" required />
            </div>

            <div>
              <InputLabel for="bc-body" value="نص الرسالة" class="mb-1.5" />
              <textarea
                id="bc-body"
                v-model="broadcastForm.body"
                rows="3"
                required
                placeholder="اكتب نص الإشعار هنا..."
                class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm text-[var(--text-primary)] focus:outline-none focus:border-[var(--accent-primary)]"
              ></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <InputLabel for="bc-target" value="الجمهور المستهدف" class="mb-1.5" />
                <BaseSelect id="bc-target" v-model="broadcastForm.target">
                  <option value="all">الجميع (الملاك + الفريق)</option>
                  <option value="owners">أصحاب المتاجر فقط</option>
                  <option value="team">أعضاء الفريق فقط</option>
                  <option value="user">مستخدم محدد</option>
                </BaseSelect>
              </div>

              <div v-if="broadcastForm.target === 'user'">
                <InputLabel for="bc-user" value="اختر المستخدم" class="mb-1.5" />
                <BaseSelect id="bc-user" v-model="broadcastForm.target_user_id" required>
                  <option value="">— اختر مستخدماً —</option>
                  <option v-for="u in allUsersSimple" :key="'bc-u-' + u.id" :value="u.id">
                    {{ u.name }} ({{ u.email }})
                  </option>
                </BaseSelect>
              </div>

              <div :class="broadcastForm.target === 'user' ? 'sm:col-span-2' : ''">
                <InputLabel for="bc-route" value="المسار عند الضغط (اختياري)" class="mb-1.5" />
                <TextInput id="bc-route" v-model="broadcastForm.deep_link_route" type="text" dir="ltr" placeholder="/dashboard" class="font-mono" />
              </div>
            </div>

            <div class="pt-2">
              <BaseButton type="submit" :loading="sendingBroadcast">
                <span>{{ sendingBroadcast ? 'جاري الإرسال...' : 'إرسال الإشعار الآن' }}</span>
              </BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- 10. TAB: WHATSAPP LIVE SESSIONS -->
        <BaseCard v-else-if="activeTab === 'sessions'" class="space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                <Radio class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                <span>جلسات واتساب الحية على خادم Baileys ({{ liveSessionsList.length }})</span>
              </h2>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">إعادة تشغيل أي جلسة متوقفة أو معلقة دون التأثير على باقي المتاجر</p>
            </div>
            <BaseBadge :tone="health.node_baileys ? 'success' : 'danger'">
              Baileys: {{ health.node_baileys ? 'متصل' : 'متوقف' }}
            </BaseBadge>
          </div>

          <div v-if="liveSessionsList.length === 0" class="p-8 text-center text-sm text-[var(--text-secondary)] bg-[var(--bg-elevated)] rounded-xl border border-[var(--border-subtle)]">
            لا توجد جلسات واتساب نشطة مسجلة حالياً على الخادم.
          </div>

          <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div
              v-for="s in liveSessionsList"
              :key="s.sessionId"
              class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-3"
            >
              <div class="min-w-0 space-y-1.5">
                <div class="text-sm font-mono font-bold text-[var(--text-primary)] truncate" dir="ltr">{{ s.sessionId }}</div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                  <BaseBadge :tone="s.status === 'connected' ? 'success' : 'warning'">
                    {{ s.status || 'unknown' }}
                  </BaseBadge>
                  <span v-if="s.phone" class="text-[var(--text-secondary)] font-mono" dir="ltr">{{ s.phone }}</span>
                </div>
              </div>

              <BaseButton
                variant="secondary"
                size="sm"
                :loading="restartingSession === s.sessionId"
                @click="restartWhatsAppSession(s.sessionId)"
              >
                <RefreshCw v-if="restartingSession !== s.sessionId" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إعادة تشغيل</span>
              </BaseButton>
            </div>
          </div>
        </BaseCard>
      </div>

      <!-- MODAL: USER CREATE / EDIT -->
      <BaseModal
        :show="userModalOpen"
        :title="userModalMode === 'create' ? 'إضافة مستخدم جديد' : 'تعديل بيانات المستخدم'"
        max-width="md"
        @close="userModalOpen = false"
      >
        <form id="admin-user-form" @submit.prevent="submitUserForm" class="space-y-4">
          <div>
            <InputLabel for="admin-user-name" value="الاسم الكامل" class="mb-1.5" />
            <TextInput
              id="admin-user-name"
              v-model="userForm.name"
              type="text"
              required
              :invalid="Boolean(userFormErrors.name)"
              placeholder="محمد علي"
            />
            <InputError :message="userFormErrors.name" class="mt-1" />
          </div>

          <div>
            <InputLabel for="admin-user-email" value="البريد الإلكتروني" class="mb-1.5" />
            <TextInput
              id="admin-user-email"
              v-model="userForm.email"
              type="email"
              required
              class="font-mono text-start"
              dir="ltr"
              :invalid="Boolean(userFormErrors.email)"
              placeholder="user@example.com"
            />
            <InputError :message="userFormErrors.email" class="mt-1" />
          </div>

          <div>
            <InputLabel
              for="admin-user-password"
              :value="`كلمة المرور ${userModalMode === 'edit' ? '(اتركها فارغة للتخطي)' : ''}`"
              class="mb-1.5"
            />
            <TextInput
              id="admin-user-password"
              v-model="userForm.password"
              type="password"
              :required="userModalMode === 'create'"
              class="font-mono"
              dir="ltr"
              :invalid="Boolean(userFormErrors.password)"
              placeholder="••••••••"
            />
            <InputError :message="userFormErrors.password" class="mt-1" />
          </div>

          <div>
            <InputLabel for="admin-user-plan" value="خطة التسعير (الاشتراك)" class="mb-1.5" />
            <BaseSelect id="admin-user-plan" v-model="userForm.plan_id">
              <option value="">بدون خطة حالياً</option>
              <option v-for="p in plans" :key="p.id" :value="p.id">
                {{ p.name }} ({{ p.price_monthly }} ج.م/شهر)
              </option>
            </BaseSelect>
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="userModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="admin-user-form" :loading="savingModal">
              {{ savingModal ? 'جاري الحفظ...' : (userModalMode === 'create' ? 'إنشاء المستخدم' : 'حفظ التعديلات') }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- MODAL: ASSIGN PLAN TO USER -->
      <BaseModal
        :show="assignPlanModalOpen"
        :title="`تعيين باقة للمستخدم: ${selectedUserForPlan?.name || ''}`"
        max-width="md"
        @close="assignPlanModalOpen = false"
      >
        <form id="admin-assign-plan-form" @submit.prevent="submitAssignPlan" class="space-y-4">
          <div>
            <InputLabel for="assign-plan-id" value="اختر باقة التسعير" class="mb-1.5" />
            <BaseSelect id="assign-plan-id" v-model="assignPlanForm.plan_id" required>
              <option v-for="p in plans" :key="p.id" :value="p.id">
                {{ p.name }} - {{ p.price_monthly }} ج.م/شهر ({{ p.type }})
              </option>
            </BaseSelect>
          </div>

          <div>
            <InputLabel for="assign-duration" value="مدة الاشتراك (بالأشهر)" class="mb-1.5" />
            <TextInput
              id="assign-duration"
              v-model="assignPlanForm.duration_months"
              type="number"
              min="1"
              max="120"
              required
              class="font-mono"
            />
            <span class="text-xs text-[var(--text-secondary)] mt-1 block">مثال: 12 شهراً تعني سنة كاملة من تاريخ اليوم</span>
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="assignPlanModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="admin-assign-plan-form" :loading="savingModal">
              {{ savingModal ? 'جاري التفعيل...' : 'تأكيد تفعيل الاشتراك' }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- MODAL: BUSINESS CREATE / EDIT -->
      <BaseModal
        :show="businessModalOpen"
        :title="businessModalMode === 'create' ? 'إضافة متجر جديد' : 'تعديل المتجر'"
        max-width="md"
        @close="businessModalOpen = false"
      >
        <form id="admin-business-form" @submit.prevent="submitBusinessForm" class="space-y-4">
          <div>
            <InputLabel for="admin-biz-name" value="اسم المتجر / الشركة" class="mb-1.5" />
            <TextInput
              id="admin-biz-name"
              v-model="businessForm.name"
              type="text"
              required
              :invalid="Boolean(businessFormErrors.name)"
              placeholder="متجر الأناقة"
            />
            <InputError :message="businessFormErrors.name" class="mt-1" />
          </div>

          <div>
            <InputLabel for="admin-biz-owner" value="مالك المتجر (المستخدم المسجل)" class="mb-1.5" />
            <BaseSelect id="admin-biz-owner" v-model="businessForm.user_id" required :invalid="Boolean(businessFormErrors.user_id)">
              <option v-for="u in allUsersSimple" :key="u.id" :value="u.id">
                {{ u.name }} ({{ u.email }})
              </option>
            </BaseSelect>
            <InputError :message="businessFormErrors.user_id" class="mt-1" />
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="businessModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="admin-business-form" :loading="savingModal">
              {{ savingModal ? 'جاري الحفظ...' : (businessModalMode === 'create' ? 'إنشاء المتجر' : 'حفظ التعديلات') }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- MODAL: PRICING PLAN CREATE / EDIT -->
      <BaseModal
        :show="planModalOpen"
        :title="planModalMode === 'create' ? 'إضافة باقة تسعير جديدة' : 'تعديل باقة التسعير'"
        max-width="lg"
        @close="planModalOpen = false"
      >
        <form id="admin-plan-form" @submit.prevent="submitPlanForm" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="plan-name" value="اسم الباقة" class="mb-1.5" />
              <TextInput
                id="plan-name"
                v-model="planForm.name"
                type="text"
                required
                :invalid="Boolean(planFormErrors.name)"
                placeholder="باقة المشاريع الناشئة"
              />
              <InputError :message="planFormErrors.name" class="mt-1" />
            </div>

            <div>
              <InputLabel for="plan-type" value="نوع الباقة" class="mb-1.5" />
              <BaseSelect id="plan-type" v-model="planForm.type" required>
                <option value="standard">Standard (أساسية)</option>
                <option value="premium">Premium (متقدمة)</option>
              </BaseSelect>
            </div>
          </div>

          <div>
            <InputLabel for="plan-desc" value="وصف الباقة (اختياري)" class="mb-1.5" />
            <TextInput
              id="plan-desc"
              v-model="planForm.description"
              type="text"
              placeholder="مناسبة للمتاجر المتوسطة..."
            />
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <InputLabel for="plan-monthly" value="السعر الشهري (ج.م)" class="mb-1.5" />
              <TextInput
                id="plan-monthly"
                v-model="planForm.price_monthly"
                type="number"
                step="0.01"
                min="0"
                required
                class="font-mono"
              />
            </div>
            <div>
              <InputLabel for="plan-yearly" value="السعر السنوي (ج.م)" class="mb-1.5" />
              <TextInput
                id="plan-yearly"
                v-model="planForm.price_yearly"
                type="number"
                step="0.01"
                min="0"
                required
                class="font-mono"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="plan-max-biz" value="الحد الأقصى للمتاجر (فارغ = ∞)" class="mb-1.5" />
              <TextInput
                id="plan-max-biz"
                v-model="planForm.max_businesses"
                type="number"
                min="1"
                class="font-mono"
                placeholder="مثال: 1"
              />
            </div>
            <div>
              <InputLabel for="plan-msg-quota" value="كوتة الرسائل الشهرية (فارغ = ∞)" class="mb-1.5" />
              <TextInput
                id="plan-msg-quota"
                v-model="planForm.monthly_message_quota"
                type="number"
                min="1"
                class="font-mono"
                placeholder="مثال: 1000"
              />
            </div>
            <div>
              <InputLabel for="plan-ai-quota" value="كوتة الذكاء الاصطناعي (فارغ = ∞)" class="mb-1.5" />
              <TextInput
                id="plan-ai-quota"
                v-model="planForm.monthly_ai_quota"
                type="number"
                min="1"
                class="font-mono"
                placeholder="مثال: 500"
              />
            </div>
            <div>
              <InputLabel for="plan-summarize" value="حد التلخيص اليومي (فارغ = ∞)" class="mb-1.5" />
              <TextInput
                id="plan-summarize"
                v-model="planForm.daily_summarize_limit"
                type="number"
                min="1"
                class="font-mono"
                placeholder="مثال: 20"
              />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
            <div class="sm:col-span-2">
              <InputLabel for="plan-ai-credit" value="رصيد AI المجاني المشمول بالباقة (ج.م)" class="mb-1.5" />
              <TextInput
                id="plan-ai-credit"
                v-model="planForm.included_ai_credit_egp"
                type="number"
                step="0.01"
                min="0"
                class="font-mono"
                dir="ltr"
                placeholder="مثال: 50"
              />
            </div>
            <label class="flex items-center justify-between min-h-[52px] p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] cursor-pointer">
              <span class="text-sm font-semibold text-[var(--text-primary)]">الباقة مفعلة للبيع</span>
              <input type="checkbox" v-model="planForm.is_active" class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-emerald-600 focus:ring-0 w-5 h-5 cursor-pointer" />
            </label>

            <label class="flex items-center justify-between min-h-[52px] p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] cursor-pointer">
              <span class="text-sm font-semibold text-amber-700 dark:text-amber-300">خطة تجريبية افتراضية</span>
              <input type="checkbox" v-model="planForm.is_trial_default" class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-amber-600 focus:ring-0 w-5 h-5 cursor-pointer" />
            </label>
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="planModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="admin-plan-form" :loading="savingModal">
              {{ savingModal ? 'جاري الحفظ...' : (planModalMode === 'create' ? 'إنشاء الباقة' : 'حفظ التعديلات') }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Manual AI Wallet Balance Modal -->
      <BaseModal
        :show="walletModalOpen"
        :title="walletTargetBusiness ? `تعديل محفظة AI: ${walletTargetBusiness.name}` : 'تعديل محفظة AI'"
        @close="walletModalOpen = false"
      >
        <form id="admin-ai-wallet-form" @submit.prevent="submitWalletForm" class="space-y-4">
          <div v-if="walletTargetBusiness" class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono" dir="ltr">
            <div>
              <span class="text-[var(--text-secondary)] block">Free AI Balance</span>
              <span class="text-base font-bold text-purple-700 dark:text-purple-300">{{ Number(walletTargetBusiness.user?.free_ai_balance || 0).toFixed(4) }} EGP</span>
            </div>
            <div>
              <span class="text-[var(--text-secondary)] block">Owner Wallet</span>
              <span class="text-base font-bold text-indigo-700 dark:text-indigo-300">{{ Number(walletTargetBusiness.user?.wallet_balance || 0).toFixed(4) }} EGP</span>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <InputLabel for="wallet-balance-type" value="نوع الرصيد" class="mb-1.5" />
              <BaseSelect id="wallet-balance-type" v-model="walletForm.balance_type">
                <option value="paid">رصيد مدفوع (Paid)</option>
                <option value="free">رصيد مجاني (Free)</option>
              </BaseSelect>
            </div>
            <div>
              <InputLabel for="wallet-operation" value="العملية" class="mb-1.5" />
              <BaseSelect id="wallet-operation" v-model="walletForm.operation">
                <option value="add">إضافة / خصم (+/-)</option>
                <option value="set">تعيين قيمة محددة (=)</option>
              </BaseSelect>
            </div>
          </div>

          <div>
            <InputLabel for="wallet-amount" value="المبلغ (ج.م)" class="mb-1.5" />
            <TextInput id="wallet-amount" v-model="walletForm.amount" type="number" step="0.01" class="font-mono" dir="ltr" required />
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="walletModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="admin-ai-wallet-form" :loading="savingModal">
              {{ savingModal ? 'جاري التحديث...' : 'تحديث الرصيد' }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Top-Up Request Review & Receipt Modal -->
      <BaseModal
        :show="topupReviewModalOpen"
        max-width="lg"
        :title="activeTopupRequest ? `مراجعة طلب شحن #${activeTopupRequest.id}` : 'مراجعة طلب شحن'"
        @close="closeTopupReviewModal"
      >
        <div v-if="activeTopupRequest" class="space-y-4">
          <div class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs">
            <div><span class="text-[var(--text-secondary)]">المالك:</span> <strong>{{ activeTopupRequest.user?.name }}</strong></div>
            <div><span class="text-[var(--text-secondary)]">البوابة:</span> <strong>{{ activeTopupRequest.method === 'instapay' ? 'InstaPay' : 'Vodafone Cash' }}</strong></div>
            <div><span class="text-[var(--text-secondary)]">المبلغ:</span> <strong class="font-mono" dir="ltr">{{ Number(activeTopupRequest.amount_egp || 0).toFixed(2) }} EGP</strong></div>
            <div><span class="text-[var(--text-secondary)]">المرجع:</span> <strong class="font-mono" dir="ltr">{{ activeTopupRequest.sender_reference }}</strong></div>
          </div>

          <div class="rounded-xl border border-[var(--border-subtle)] bg-[var(--bg-elevated)] p-2 flex items-center justify-center min-h-[180px]">
            <img v-if="topupReceiptUrl" :src="topupReceiptUrl" alt="إيصال التحويل" class="max-h-80 rounded-lg object-contain" />
            <span v-else class="text-xs text-[var(--text-secondary)]">{{ loadingReceipt ? 'جاري تحميل صورة الإيصال...' : 'تعذر عرض الإيصال.' }}</span>
          </div>

          <div v-if="activeTopupRequest.status === 'pending'">
            <InputLabel for="topup-admin-notes" value="ملاحظات الإدارة (اختياري)" class="mb-1.5" />
            <textarea
              id="topup-admin-notes"
              v-model="topupAdminNotes"
              rows="2"
              class="w-full px-3 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm text-[var(--text-primary)]"
              placeholder="ملاحظة للمالك عند القبول أو سبب الرفض..."
            ></textarea>
          </div>
          <div v-else-if="activeTopupRequest.admin_notes" class="p-3 rounded-xl bg-[var(--bg-elevated)] text-xs text-[var(--text-secondary)]">
            ملاحظات الإدارة: {{ activeTopupRequest.admin_notes }}
          </div>
        </div>

        <template #footer>
          <div class="flex flex-wrap items-center justify-end gap-2">
            <BaseButton variant="secondary" @click="closeTopupReviewModal">إغلاق</BaseButton>
            <template v-if="activeTopupRequest?.status === 'pending'">
              <BaseButton variant="danger" :loading="reviewingTopup" @click="rejectTopupRequest">رفض الطلب</BaseButton>
              <BaseButton :loading="reviewingTopup" @click="approveTopupRequest">اعتماد وإضافة للمحفظة</BaseButton>
            </template>
          </div>
        </template>
      </BaseModal>

      <!-- Direct Owner Wallet Adjust Modal -->
      <BaseModal
        :show="userWalletModalOpen"
        :title="walletTargetUser ? `محفظة المالك: ${walletTargetUser.name}` : 'تعديل محفظة المالك'"
        @close="userWalletModalOpen = false"
      >
        <form id="admin-user-wallet-form" @submit.prevent="submitUserWalletForm" class="space-y-4">
          <div v-if="walletTargetUser" class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] text-xs font-mono" dir="ltr">
            <div>
              <span class="text-[var(--text-secondary)] block">Wallet Balance</span>
              <span class="text-base font-bold text-indigo-700 dark:text-indigo-300">{{ Number(walletTargetUser.wallet_balance || 0).toFixed(4) }} EGP</span>
            </div>
            <div>
              <span class="text-[var(--text-secondary)] block">Free AI Credit</span>
              <span class="text-base font-bold text-purple-700 dark:text-purple-300">{{ Number(walletTargetUser.free_ai_balance || 0).toFixed(4) }} EGP</span>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <InputLabel for="uw-type" value="نوع الرصيد" class="mb-1.5" />
              <BaseSelect id="uw-type" v-model="userWalletForm.balance_type">
                <option value="wallet">المحفظة الأساسية (Wallet)</option>
                <option value="free_ai">رصيد AI المجاني (Free AI)</option>
              </BaseSelect>
            </div>
            <div>
              <InputLabel for="uw-op" value="العملية" class="mb-1.5" />
              <BaseSelect id="uw-op" v-model="userWalletForm.operation">
                <option value="credit">إضافة رصيد (+)</option>
                <option value="debit">خصم رصيد (-)</option>
                <option value="set">تعيين قيمة (=)</option>
              </BaseSelect>
            </div>
          </div>

          <div>
            <InputLabel for="uw-amount" value="المبلغ (ج.م)" class="mb-1.5" />
            <TextInput id="uw-amount" v-model="userWalletForm.amount" type="number" step="0.01" min="0" class="font-mono" dir="ltr" required />
          </div>
          <div>
            <InputLabel for="uw-desc" value="الوصف / السبب" class="mb-1.5" />
            <TextInput id="uw-desc" v-model="userWalletForm.description" type="text" placeholder="تعديل إداري للرصيد" />
          </div>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="secondary" @click="userWalletModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="admin-user-wallet-form" :loading="savingModal">تنفيذ التعديل</BaseButton>
          </div>
        </template>
      </BaseModal>
    </AdminLayout>
  </ion-page>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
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
const showMetaVerifyToken = ref(false);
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
const metaForm = reactive({ app_id: '', app_secret: '', config_id: '', oauth_mode: 'production', scopes: '', verify_token: '' });
const metaScopePreset = ref('production');
const tiktokForm = reactive({ client_key: '', client_secret: '', scopes: '' });
const googleForm = reactive({ client_id: '', client_secret: '', enabled: false });
const groqForm = reactive({ api_key: '', model: 'llama-3.3-70b-versatile', enabled: false });
const aiPricingForm = reactive({
  usd_to_egp_rate: 54,
  ai_markup_percentage: 15,
  models: {
    'llama-3.1-8b-instant': { input_price_per_1m_usd: 0.05, output_price_per_1m_usd: 0.08 },
    'llama-3.3-70b-versatile': { input_price_per_1m_usd: 0.59, output_price_per_1m_usd: 0.79 },
  },
});
const walletModalOpen = ref(false);
const walletTargetBusiness = ref(null);
const walletForm = reactive({
  balance_type: 'paid',
  operation: 'add',
  amount: 50,
});
const fawryForm = reactive({ merchant_code: '', security_key: '', merchant_wallet: '', mode: 'sandbox' });

const checkingOAuthHealth = ref(false);
const oauthHealthResult = ref(null);

const tiktokOptionalScopes = [
  { value: 'user.info.profile', label: 'بيانات الملف الشخصي' },
  { value: 'im.chat', label: 'رسائل Direct' },
  { value: 'comment.list', label: 'التعليقات' },
];

const oauthHealthCards = computed(() => {
  const providers = oauthHealthResult.value?.providers || {};
  return [
    { key: 'meta', label: 'Meta (FB & IG)', data: providers.meta || {} },
    { key: 'tiktok', label: 'TikTok Login Kit', data: providers.tiktok || {} },
    { key: 'google', label: 'Google OAuth', data: providers.google || {} },
  ].filter((item) => Object.keys(item.data).length > 0);
});

const parseCsvScopes = (raw) => String(raw || '').split(',').map((s) => s.trim()).filter(Boolean);

const hasTikTokScope = (scope) => parseCsvScopes(tiktokForm.scopes).includes(scope);

const toggleTikTokScope = (scope) => {
  const current = parseCsvScopes(tiktokForm.scopes).filter((s) => s !== 'user.info.basic');
  const idx = current.indexOf(scope);
  if (idx >= 0) {
    current.splice(idx, 1);
  } else {
    current.push(scope);
  }
  tiktokForm.scopes = current.join(',');
};

const applyMetaScopePreset = () => {
  if (metaScopePreset.value === 'development') {
    metaForm.oauth_mode = 'development';
    metaForm.scopes = (appSettings.value.meta?.dev_scopes || ['public_profile', 'email', 'pages_show_list']).join(',');
  } else if (metaScopePreset.value === 'production') {
    metaForm.oauth_mode = 'production';
    metaForm.scopes = '';
  }
};

const runOAuthHealthCheck = async () => {
  checkingOAuthHealth.value = true;
  try {
    const { data } = await api.post('/admin/settings/oauth-health');
    oauthHealthResult.value = data.data || null;
    showToast(data.message || 'تم فحص إعدادات OAuth بنجاح.', 'success');
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر فحص إعدادات OAuth.', 'error');
  } finally {
    checkingOAuthHealth.value = false;
  }
};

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
  included_ai_credit_egp: 50,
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
  { id: 'topups', label: 'طلبات الشحن', icon: Clock, badge: pendingTopupRequestsCount.value },
  { id: 'broadcasts', label: 'الإشعارات والبث', icon: Sparkles },
  { id: 'transactions', label: 'المعاملات المالية', icon: Clock, badge: paymentTransactions.value.length },
  { id: 'sessions', label: 'جلسات واتساب', icon: Radio, badge: liveSessionsList.value.length },
]);

const manualGatewaysForm = reactive({
  instapay_address: '',
  instapay_name: '',
  vodafone_cash_number: '',
});
const firebaseForm = reactive({
  service_account_json: '',
  enabled: true,
});
const broadcastForm = reactive({
  title: '',
  body: '',
  target: 'all',
  target_user_id: '',
  deep_link_route: '/dashboard',
});
const sendingBroadcast = ref(false);
const pendingTopupRequestsCount = ref(0);
const topupRequestsList = ref([]);
const topupFilterStatus = ref('');
const topupReviewModalOpen = ref(false);
const activeTopupRequest = ref(null);
const topupReceiptUrl = ref('');
const loadingReceipt = ref(false);
const topupAdminNotes = ref('');
const reviewingTopup = ref(false);

const userWalletModalOpen = ref(false);
const walletTargetUser = ref(null);
const userWalletForm = reactive({
  balance_type: 'wallet',
  operation: 'credit',
  amount: 100,
  description: 'تعديل إداري للرصيد',
});

const metaConfigured = computed(() => Boolean(metaForm.app_id && (metaForm.app_secret || appSettings.value.meta?.has_app_secret)));
const tiktokConfigured = computed(() => Boolean(tiktokForm.client_key && (tiktokForm.client_secret || appSettings.value.tiktok?.has_client_secret)));
const googleConfigured = computed(() => Boolean(googleForm.client_id && (googleForm.client_secret || appSettings.value.google?.has_client_secret)));
const fawryConfigured = computed(() => Boolean(fawryForm.merchant_code && (fawryForm.security_key || appSettings.value.fawry?.has_security_key)));

const hydrateAppForms = (settings) => {
  if (!settings) return;
  appSettings.value = settings;
  metaForm.app_id = settings.meta?.app_id || '';
  metaForm.app_secret = '';
  metaForm.config_id = settings.meta?.config_id || '';
  metaForm.oauth_mode = settings.meta?.oauth_mode || 'production';
  metaForm.scopes = settings.meta?.scopes || '';
  metaForm.verify_token = settings.meta?.verify_token || '';
  if (metaForm.config_id) {
    metaScopePreset.value = 'config_id';
  } else if (metaForm.scopes) {
    metaScopePreset.value = 'custom';
  } else {
    metaScopePreset.value = metaForm.oauth_mode === 'development' ? 'development' : 'production';
  }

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

  manualGatewaysForm.instapay_address = settings.manual_gateways?.instapay_address || '';
  manualGatewaysForm.instapay_name = settings.manual_gateways?.instapay_name || '';
  manualGatewaysForm.vodafone_cash_number = settings.manual_gateways?.vodafone_cash_number || '';
  firebaseForm.enabled = settings.firebase?.enabled !== undefined ? Boolean(settings.firebase.enabled) : true;
  firebaseForm.service_account_json = '';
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
    if (payload.pendingTopupRequestsCount !== undefined) {
      pendingTopupRequestsCount.value = Number(payload.pendingTopupRequestsCount || 0);
    }
    if (payload.aiPricing) {
      aiPricingForm.usd_to_egp_rate = payload.aiPricing.usd_to_egp_rate ?? 54;
      aiPricingForm.ai_markup_percentage = payload.aiPricing.ai_markup_percentage ?? 15;
      aiPricingForm.models = JSON.parse(JSON.stringify(payload.aiPricing.models || aiPricingForm.models));
    }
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

const submitAiPricingForm = async () => {
  savingApp.value = 'ai_pricing';
  try {
    const { data } = await api.post('/admin/settings/ai-pricing', {
      usd_to_egp_rate: Number(aiPricingForm.usd_to_egp_rate),
      ai_markup_percentage: Number(aiPricingForm.ai_markup_percentage),
      models: aiPricingForm.models,
    });
    showToast(data.message || 'تم حفظ تسعير الذكاء الاصطناعي بنجاح.', 'success');
    if (data.data?.aiPricing) {
      aiPricingForm.usd_to_egp_rate = data.data.aiPricing.usd_to_egp_rate;
      aiPricingForm.ai_markup_percentage = data.data.aiPricing.ai_markup_percentage;
      aiPricingForm.models = JSON.parse(JSON.stringify(data.data.aiPricing.models));
    }
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ تسعير الذكاء الاصطناعي.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const openWalletModal = (business) => {
  walletTargetBusiness.value = business;
  walletForm.balance_type = 'paid';
  walletForm.operation = 'add';
  walletForm.amount = 50;
  walletModalOpen.value = true;
};

const submitWalletForm = async () => {
  if (!walletTargetBusiness.value) return;
  savingModal.value = true;
  try {
    const { data } = await api.post(`/admin/businesses/${walletTargetBusiness.value.id}/ai-wallet`, {
      balance_type: walletForm.balance_type,
      operation: walletForm.operation,
      amount: Number(walletForm.amount),
    });
    showToast(data.message || 'تم تحديث رصيد محفظة AI بنجاح.', 'success');
    walletModalOpen.value = false;
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث رصيد محفظة AI.', 'error');
  } finally {
    savingModal.value = false;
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

const submitManualGatewaysForm = async () => {
  savingApp.value = 'manual_gateways';
  try {
    const { data } = await api.post('/admin/settings/payment-gateways', manualGatewaysForm);
    showToast(data.message || 'تم حفظ بيانات InstaPay و Vodafone Cash بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ بيانات بوابات الشحن اليدوي.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const submitFirebaseForm = async () => {
  savingApp.value = 'firebase';
  try {
    const { data } = await api.post('/admin/settings/firebase', {
      service_account_json: firebaseForm.service_account_json || null,
      enabled: Boolean(firebaseForm.enabled),
    });
    firebaseForm.service_account_json = '';
    showToast(data.message || 'تم حفظ إعدادات Firebase FCM v1 بنجاح.', 'success');
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ إعدادات Firebase.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const submitBroadcastForm = async () => {
  if (!broadcastForm.title.trim() || !broadcastForm.body.trim()) return;
  sendingBroadcast.value = true;
  try {
    const payload = {
      title: broadcastForm.title.trim(),
      body: broadcastForm.body.trim(),
      target: broadcastForm.target,
      deep_link_route: broadcastForm.deep_link_route.trim() || null,
    };
    if (broadcastForm.target === 'user') {
      payload.target_user_id = Number(broadcastForm.target_user_id);
    }
    const { data } = await api.post('/admin/notifications/broadcast', payload);
    showToast(data.message || 'تم إرسال الإشعار العام بنجاح.', 'success');
    broadcastForm.title = '';
    broadcastForm.body = '';
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إرسال الإشعار العام.', 'error');
  } finally {
    sendingBroadcast.value = false;
  }
};

const fetchTopupRequests = async () => {
  try {
    const { data } = await api.get('/admin/topup-requests', {
      params: topupFilterStatus.value ? { status: topupFilterStatus.value } : {},
    });
    topupRequestsList.value = data?.data?.topupRequests || [];
    pendingTopupRequestsCount.value = Number(data?.data?.pendingCount ?? pendingTopupRequestsCount.value);
  } catch {
    showToast('تعذر تحميل طلبات الشحن.', 'error');
  }
};

const openTopupReviewModal = async (req) => {
  activeTopupRequest.value = req;
  topupAdminNotes.value = req.admin_notes || '';
  topupReceiptUrl.value = '';
  topupReviewModalOpen.value = true;
  loadingReceipt.value = true;
  try {
    const { data } = await api.get(`/admin/topup-requests/${req.id}/receipt`, { responseType: 'blob' });
    topupReceiptUrl.value = URL.createObjectURL(data);
  } catch {
    topupReceiptUrl.value = '';
  } finally {
    loadingReceipt.value = false;
  }
};

const closeTopupReviewModal = () => {
  if (topupReceiptUrl.value) {
    URL.revokeObjectURL(topupReceiptUrl.value);
    topupReceiptUrl.value = '';
  }
  topupReviewModalOpen.value = false;
  activeTopupRequest.value = null;
};

const approveTopupRequest = async () => {
  if (!activeTopupRequest.value) return;
  reviewingTopup.value = true;
  try {
    const { data } = await api.post(`/admin/topup-requests/${activeTopupRequest.value.id}/approve`, {
      admin_notes: topupAdminNotes.value,
    });
    showToast(data.message || 'تم اعتماد طلب الشحن بنجاح.', 'success');
    closeTopupReviewModal();
    await Promise.all([fetchTopupRequests(), fetchOverview()]);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر اعتماد الطلب.', 'error');
  } finally {
    reviewingTopup.value = false;
  }
};

const rejectTopupRequest = async () => {
  if (!activeTopupRequest.value) return;
  reviewingTopup.value = true;
  try {
    const { data } = await api.post(`/admin/topup-requests/${activeTopupRequest.value.id}/reject`, {
      admin_notes: topupAdminNotes.value,
    });
    showToast(data.message || 'تم رفض طلب الشحن.', 'success');
    closeTopupReviewModal();
    await fetchTopupRequests();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر رفض الطلب.', 'error');
  } finally {
    reviewingTopup.value = false;
  }
};

const openUserWalletModal = (user) => {
  walletTargetUser.value = user;
  userWalletForm.balance_type = 'wallet';
  userWalletForm.operation = 'credit';
  userWalletForm.amount = 100;
  userWalletForm.description = 'تعديل إداري للرصيد';
  userWalletModalOpen.value = true;
};

const submitUserWalletForm = async () => {
  if (!walletTargetUser.value) return;
  savingModal.value = true;
  try {
    const { data } = await api.post(`/admin/users/${walletTargetUser.value.id}/wallet-adjust`, {
      balance_type: userWalletForm.balance_type,
      operation: userWalletForm.operation,
      amount: Number(userWalletForm.amount),
      description: userWalletForm.description,
    });
    showToast(data.message || 'تم تحديث المحفظة بنجاح.', 'success');
    userWalletModalOpen.value = false;
    await fetchOverview();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث المحفظة.', 'error');
  } finally {
    savingModal.value = false;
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
    included_ai_credit_egp: 50,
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
    included_ai_credit_egp: plan.included_ai_credit_egp ?? 50,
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
      included_ai_credit_egp: planForm.included_ai_credit_egp === '' ? 50 : Number(planForm.included_ai_credit_egp),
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

onIonViewWillEnter(() => {
  document.title = 'لوحة الإدارة العليا (Super Admin) - Vertex';
});

onMounted(() => {
  document.title = 'لوحة الإدارة العليا (Super Admin) - Vertex';
  fetchOverview();
});

onUnmounted(() => {
  clearTimeout(businessesSearchTimer);
  clearTimeout(usersSearchTimer);
});
</script>

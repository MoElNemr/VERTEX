<script setup>
import { computed, onMounted, ref } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import {
  Activity,
  ArrowUpRight,
  BarChart3,
  CheckCircle2,
  ChevronRight,
  Clock,
  Layers,
  Loader2,
  MessageSquare,
  Radio,
  Send,
  Sparkles,
  Users,
  Zap,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const loading = ref(true);
const payload = ref({
  business: { name: 'المتجر' },
  channelsCount: 0,
  autoRepliesCount: 0,
  quota: {
    limit: null,
    used: 0,
    remaining: null,
    resets_at: null,
    is_unlimited: false,
    ai_used: 0,
    ai_limit: null,
    ai_is_unlimited: false,
  },
  stats: {
    total_contacts: 0,
    contacts_today: 0,
    contacts_this_week: 0,
    total_conversations: 0,
    open: 0,
    closed: 0,
    pending: 0,
    unread: 0,
    total_messages: 0,
    messages_today: 0,
    messages_this_week: 0,
    incoming_messages: 0,
    outgoing_messages: 0,
    avg_response_minutes: 0,
    by_platform: {},
  },
  marketing: {
    total_recipients: 0,
    messages_sent: 0,
    messages_failed: 0,
    delivery_rate: 0,
    platform_distribution: {},
    time_series: [],
  },
  teamPerformance: [],
});

const activeMetric = ref('messages');
const hoveredIndex = ref(null);

const business = computed(() => payload.value.business || authStore.currentBusiness || { name: 'المتجر' });
const stats = computed(() => payload.value.stats || {});
const marketing = computed(() => payload.value.marketing || {});
const quota = computed(() => payload.value.quota || {});
const channelsCount = computed(() => payload.value.channelsCount || 0);
const autoRepliesCount = computed(() => payload.value.autoRepliesCount || 0);
const teamPerformance = computed(() => payload.value.teamPerformance || []);

const timeSeries = computed(() => marketing.value?.time_series || []);

const maxDailyMessages = computed(() => {
  const list = timeSeries.value;
  if (!list || list.length === 0) return 0;
  return Math.max(...list.map((i) => i.messages || 0));
});

const avgDailyMessages = computed(() => {
  const list = timeSeries.value;
  if (!list || list.length === 0) return '0.0';
  const sum = list.reduce((acc, i) => acc + (i.messages || 0), 0);
  return (sum / list.length).toFixed(1);
});

const chartPoints = computed(() => {
  const list = timeSeries.value;
  if (!list || list.length === 0) return { path: '', area: '', points: [] };

  const width = 640;
  const height = 180;
  const padX = 20;
  const padY = 20;

  const values = list.map((item) => {
    if (activeMetric.value === 'messages') return item.messages || 0;
    if (activeMetric.value === 'conversations') return item.conversations || 0;
    return item.contacts || 0;
  });

  const minVal = Math.min(...values);
  const maxVal = Math.max(...values, 1);
  const stepX = (width - padX * 2) / Math.max(1, list.length - 1);

  const pts = values.map((val, idx) => {
    const x = padX + idx * stepX;
    const normalized = (val - minVal) / Math.max(1, maxVal - minVal);
    const y = height - padY - normalized * (height - padY * 2);
    return { x: Math.round(x * 10) / 10, y: Math.round(y * 10) / 10, val, raw: list[idx] };
  });

  if (pts.length === 0) return { path: '', area: '', points: [] };

  let path = `M ${pts[0].x} ${pts[0].y}`;
  for (let i = 1; i < pts.length; i++) {
    const prev = pts[i - 1];
    const curr = pts[i];
    const cp1x = prev.x + (curr.x - prev.x) / 2;
    const cp1y = prev.y;
    const cp2x = prev.x + (curr.x - prev.x) / 2;
    const cp2y = curr.y;
    path += ` C ${cp1x} ${cp1y}, ${cp2x} ${cp2y}, ${curr.x} ${curr.y}`;
  }

  const last = pts[pts.length - 1];
  const first = pts[0];
  const area = `${path} L ${last.x} ${height} L ${first.x} ${height} Z`;

  return { path, area, points: pts };
});

const platformsList = computed(() => {
  const dist = marketing.value?.platform_distribution || {};
  return [
    {
      key: 'whatsapp',
      name: 'WhatsApp',
      share: dist.whatsapp?.share ?? 0,
      count: dist.whatsapp?.count ?? 0,
      newThisWeek: dist.whatsapp?.new_this_week ?? 0,
      color: 'bg-emerald-500',
      badgeBg: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30',
    },
    {
      key: 'facebook',
      name: 'Facebook',
      share: dist.facebook?.share ?? 0,
      count: dist.facebook?.count ?? 0,
      newThisWeek: dist.facebook?.new_this_week ?? 0,
      color: 'bg-blue-600',
      badgeBg: 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30',
    },
    {
      key: 'instagram',
      name: 'Instagram',
      share: dist.instagram?.share ?? 0,
      count: dist.instagram?.count ?? 0,
      newThisWeek: dist.instagram?.new_this_week ?? 0,
      color: 'bg-gradient-to-r from-pink-500 to-rose-500',
      badgeBg: 'bg-pink-50 text-pink-700 border-pink-200 dark:bg-pink-500/15 dark:text-pink-300 dark:border-pink-500/30',
    },
    {
      key: 'telegram',
      name: 'Telegram',
      share: dist.telegram?.share ?? 0,
      count: dist.telegram?.count ?? 0,
      newThisWeek: dist.telegram?.new_this_week ?? 0,
      color: 'bg-sky-500',
      badgeBg: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-500/15 dark:text-sky-300 dark:border-sky-500/30',
    },
    {
      key: 'tiktok',
      name: 'TikTok',
      share: dist.tiktok?.share ?? 0,
      count: dist.tiktok?.count ?? 0,
      newThisWeek: dist.tiktok?.new_this_week ?? 0,
      color: 'bg-cyan-500',
      badgeBg: 'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-500/15 dark:text-cyan-300 dark:border-cyan-500/30',
    },
  ];
});

async function loadDashboard() {
  loading.value = true;
  try {
    const { data } = await api.get('/dashboard');
    if (data?.data) {
      payload.value = data.data;
      document.title = `لوحة التحكم والتحليلات - ${payload.value.business?.name || 'المتجر'}`;
    }
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل بيانات لوحة التحكم.', 'error');
  } finally {
    loading.value = false;
  }
}

onIonViewWillEnter(() => {
  document.title = payload.value?.business?.name
    ? `لوحة التحكم والتحليلات - ${payload.value.business.name}`
    : 'لوحة التحكم - Vertex';
});

onMounted(() => {
  document.title = 'لوحة التحكم - Vertex';
  loadDashboard();
});
</script>

<template>
  <ion-page>
    <AppShellLayout @business-switched="loadDashboard">
      <template #header>
        <div class="flex flex-col lg:flex-row items-start lg:items-center justify-between gap-4">
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2.5">
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">
                لوحة مؤشرات الأداء والقنوات
              </h1>
              <BaseBadge tone="primary" dot pulse>
                {{ business.name }}
              </BaseBadge>
            </div>
            <p class="text-sm text-[var(--text-secondary)]">
              تحليلات الأداء الفعلية، معدل تسليم الرسائل، وتوزيع القنوات
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto">
            <router-link
              v-if="business.id && authStore.canManageChannels"
              :to="{ name: 'channels.index', params: { businessId: business.id } }"
              class="min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold bg-[var(--bg-surface)] hover:bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-strong)] transition whitespace-nowrap flex-1 sm:flex-initial"
            >
              <Radio class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
              <span>إدارة القنوات</span>
            </router-link>

            <router-link
              v-if="business.id && authStore.canManageChannels"
              :to="{ name: 'channels.index', params: { businessId: business.id }, query: { tab: 'auto_reply' } }"
              class="min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold bg-[var(--bg-surface)] hover:bg-[var(--bg-elevated)] text-[var(--text-primary)] border border-[var(--border-strong)] transition whitespace-nowrap flex-1 sm:flex-initial"
            >
              <Sparkles class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
              <span>الردود والـ AI</span>
            </router-link>

            <router-link
              :to="{ name: 'inbox.index' }"
              class="min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white transition shadow-sm shadow-indigo-500/25 whitespace-nowrap w-full sm:w-auto"
            >
              <MessageSquare class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>صندوق الوارد</span>
            </router-link>
          </div>
        </div>
      </template>

      <div v-if="loading" class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 w-full">
        <SkeletonLoader :rows="4" />
      </div>

      <div v-else class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8 space-y-6 w-full">
        <!-- 1. HIGH-DENSITY KPI STRIP -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
          <!-- Contacts -->
          <BaseCard interactive>
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-[var(--text-secondary)]">جهات الاتصال والجمهور</span>
              <BaseBadge tone="success">
                <Users class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>+{{ stats.contacts_this_week || 0 }}</span>
              </BaseBadge>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
              <span class="text-2xl sm:text-3xl font-black font-mono text-[var(--text-primary)] tabular-nums" dir="ltr">
                {{ Number(stats.total_contacts || 0).toLocaleString() }}
              </span>
              <span class="text-xs text-[var(--text-muted)]">عميل مسجل</span>
            </div>
            <div class="mt-4 pt-3 border-t border-[var(--border-subtle)] flex items-center justify-between text-xs text-[var(--text-secondary)]">
              <span>مسجلين اليوم:</span>
              <span class="font-mono text-[var(--text-primary)] font-semibold">{{ stats.contacts_today || 0 }} عميل</span>
            </div>
          </BaseCard>

          <!-- Messages & Real Delivery Rate -->
          <BaseCard interactive>
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-[var(--text-secondary)]">إجمالي الرسائل والتسليم</span>
              <BaseBadge tone="primary">
                <CheckCircle2 class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>{{ marketing.delivery_rate ?? 0 }}%</span>
              </BaseBadge>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
              <span class="text-2xl sm:text-3xl font-black font-mono text-[var(--text-primary)] tabular-nums" dir="ltr">
                {{ Number(stats.total_messages || 0).toLocaleString() }}
              </span>
              <span class="text-xs text-[var(--text-muted)]">رسالة ({{ stats.messages_today || 0 }} اليوم)</span>
            </div>
            <div class="mt-4 pt-3 border-t border-[var(--border-subtle)] flex items-center justify-between text-xs text-[var(--text-secondary)]">
              <span>الصادرة: <strong class="font-mono text-[var(--text-primary)]">{{ Number(stats.outgoing_messages || 0).toLocaleString() }}</strong></span>
              <span>فاشلة: <strong class="font-mono text-rose-600 dark:text-rose-400">{{ Number(marketing.messages_failed || 0).toLocaleString() }}</strong></span>
            </div>
          </BaseCard>

          <!-- Plan Quota -->
          <BaseCard interactive>
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-[var(--text-secondary)]">باقة الرسائل والصلاحية</span>
              <BaseBadge tone="purple">
                <Zap class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>{{ quota.is_unlimited ? 'غير محدود' : ((quota.remaining !== null && quota.remaining !== undefined ? quota.remaining : 0) + ' متبقي') }}</span>
              </BaseBadge>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
              <span class="text-2xl sm:text-3xl font-black font-mono text-[var(--text-primary)] tabular-nums" dir="ltr">
                {{ quota.is_unlimited ? '∞' : Number(quota.used || 0).toLocaleString() }}
              </span>
              <span class="text-xs text-[var(--text-muted)]">مستهلك هذا الشهر</span>
            </div>
            <div class="mt-4 pt-3 border-t border-[var(--border-subtle)] flex flex-wrap items-center justify-between gap-2 text-xs text-[var(--text-secondary)]">
              <span class="whitespace-nowrap">الحد: <strong class="font-mono text-[var(--text-primary)]">{{ quota.is_unlimited ? '∞' : Number(quota.limit || 0).toLocaleString() }}</strong></span>
              <span class="whitespace-nowrap">التجديد: <strong class="font-mono text-emerald-600 dark:text-emerald-400" dir="ltr">{{ quota.resets_at || 'نهاية الشهر' }}</strong></span>
            </div>
          </BaseCard>

          <!-- Conversations & Response Time -->
          <BaseCard interactive>
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-[var(--text-secondary)]">المحادثات وسرعة الرد</span>
              <BaseBadge tone="success">
                <Clock class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>{{ stats.open || 0 }} مفتوحة</span>
              </BaseBadge>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
              <span class="text-2xl sm:text-3xl font-black font-mono text-[var(--text-primary)] tabular-nums" dir="ltr">
                {{ Number(stats.total_conversations || 0).toLocaleString() }}
              </span>
              <span class="text-xs text-[var(--text-muted)]">محادثة</span>
            </div>
            <div class="mt-4 pt-3 border-t border-[var(--border-subtle)] flex items-center justify-between text-xs">
              <span class="text-[var(--text-secondary)]">متوسط أول استجابة:</span>
              <span class="font-mono text-[var(--accent-primary)] font-bold">{{ stats.avg_response_minutes > 0 ? stats.avg_response_minutes + ' دقيقة' : '—' }}</span>
            </div>
          </BaseCard>
        </div>

        <!-- 2. CHART & PLATFORM DISTRIBUTION -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-6">
          <BaseCard class="lg:col-span-8 flex flex-col justify-between">
            <div>
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-[var(--border-subtle)] pb-4">
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                    <BarChart3 class="w-4 h-4 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
                    <span>حركة التفاعل والمراسلات (14 يوماً)</span>
                  </h2>
                  <p class="text-xs text-[var(--text-secondary)] mt-1">
                    بيانات فعلية من واقع الرسائل والمحادثات وجهات الاتصال اليومية
                  </p>
                </div>

                <div class="inline-flex rounded-xl bg-[var(--bg-elevated)] p-1 border border-[var(--border-subtle)] self-start sm:self-auto" role="group" aria-label="اختيار مؤشر الرسم البياني">
                  <button
                    type="button"
                    @click="activeMetric = 'messages'; hoveredIndex = null"
                    :aria-pressed="activeMetric === 'messages'"
                    class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer"
                    :class="activeMetric === 'messages' ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
                  >
                    الرسائل
                  </button>
                  <button
                    type="button"
                    @click="activeMetric = 'conversations'; hoveredIndex = null"
                    :aria-pressed="activeMetric === 'conversations'"
                    class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer"
                    :class="activeMetric === 'conversations' ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
                  >
                    المحادثات
                  </button>
                  <button
                    type="button"
                    @click="activeMetric = 'contacts'; hoveredIndex = null"
                    :aria-pressed="activeMetric === 'contacts'"
                    class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer"
                    :class="activeMetric === 'contacts' ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
                  >
                    العملاء
                  </button>
                </div>
              </div>

              <div class="mt-5 relative" dir="ltr">
                <div
                  v-if="hoveredIndex !== null && chartPoints.points[hoveredIndex]"
                  class="pointer-events-none absolute -top-2 z-20 -translate-x-1/2 px-3 py-1.5 rounded-xl bg-[var(--bg-surface)] border border-[var(--accent-primary)]/50 shadow-[var(--shadow-modal)] text-xs font-mono text-[var(--text-primary)] whitespace-nowrap"
                  :style="{ left: `${Math.min(90, Math.max(10, (chartPoints.points[hoveredIndex].x / 640) * 100))}%` }"
                >
                  <span class="text-[var(--text-secondary)]">{{ chartPoints.points[hoveredIndex].raw?.short }}: </span>
                  <span class="font-bold text-[var(--accent-primary)]">{{ chartPoints.points[hoveredIndex].val }}</span>
                </div>

                <div class="w-full h-48">
                  <svg viewBox="0 0 640 180" preserveAspectRatio="none" class="w-full h-full overflow-visible">
                    <defs>
                      <linearGradient id="indigoTrendGradient" x1="0%" y1="0%" x2="0%" y2="100%">
                        <stop offset="0%" stop-color="#6366F1" stop-opacity="0.30" />
                        <stop offset="100%" stop-color="#6366F1" stop-opacity="0.00" />
                      </linearGradient>
                    </defs>

                    <line x1="20" y1="30" x2="620" y2="30" stroke="var(--border-subtle)" stroke-dasharray="3 3" stroke-width="1" />
                    <line x1="20" y1="80" x2="620" y2="80" stroke="var(--border-subtle)" stroke-dasharray="3 3" stroke-width="1" />
                    <line x1="20" y1="130" x2="620" y2="130" stroke="var(--border-subtle)" stroke-dasharray="3 3" stroke-width="1" />

                    <path v-if="chartPoints.area" :d="chartPoints.area" fill="url(#indigoTrendGradient)" />
                    <path
                      v-if="chartPoints.path"
                      :d="chartPoints.path"
                      fill="none"
                      stroke="var(--accent-primary)"
                      stroke-width="2.5"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                    />

                    <g v-for="(p, i) in chartPoints.points" :key="i">
                      <circle
                        :cx="p.x"
                        :cy="p.y"
                        r="14"
                        fill="transparent"
                        class="cursor-pointer"
                        @mouseenter="hoveredIndex = i"
                        @mouseleave="hoveredIndex = null"
                        @click="hoveredIndex = hoveredIndex === i ? null : i"
                      />
                      <circle
                        :cx="p.x"
                        :cy="p.y"
                        :r="hoveredIndex === i ? 5.5 : 3.5"
                        class="transition-all duration-150 pointer-events-none"
                        :fill="hoveredIndex === i ? 'var(--accent-primary)' : 'var(--bg-surface)'"
                        :stroke="hoveredIndex === i ? 'var(--bg-surface)' : 'var(--accent-primary)'"
                        stroke-width="2"
                      />
                    </g>
                  </svg>
                </div>

                <div class="flex justify-between text-xs font-mono text-[var(--text-muted)] mt-2 px-2">
                  <span v-for="(item, i) in timeSeries.filter((_, idx) => idx % 2 === 0)" :key="i">
                    {{ item.short }}
                  </span>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[var(--border-subtle)] grid grid-cols-1 sm:grid-cols-3 gap-3 text-center">
              <div class="p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                <span class="text-xs text-[var(--text-secondary)] block">أعلى نشاط يومي</span>
                <span class="font-mono font-bold text-[var(--text-primary)] text-sm mt-1 block">{{ maxDailyMessages }} رسالة</span>
              </div>
              <div class="p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                <span class="text-xs text-[var(--text-secondary)] block">متوسط الرسائل اليومي</span>
                <span class="font-mono font-bold text-[var(--accent-primary)] text-sm mt-1 block">{{ avgDailyMessages }} رسالة</span>
              </div>
              <div class="p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                <span class="text-xs text-[var(--text-secondary)] block">قواعد الرد الآلي النشطة</span>
                <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 text-sm mt-1 block">{{ autoRepliesCount }} قاعدة</span>
              </div>
            </div>
          </BaseCard>

          <BaseCard class="lg:col-span-4 flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between gap-2 border-b border-[var(--border-subtle)] pb-4">
                <div>
                  <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex items-center gap-2">
                    <Layers class="w-4 h-4 text-pink-600 dark:text-pink-400 shrink-0" aria-hidden="true" />
                    <span>توزيع منصات التواصل</span>
                  </h2>
                  <p class="text-xs text-[var(--text-secondary)] mt-1">توزيع جهات الاتصال على القنوات</p>
                </div>
                <BaseBadge tone="neutral">5 قنوات</BaseBadge>
              </div>

              <div class="mt-4 space-y-4">
                <div v-for="p in platformsList" :key="p.key" class="space-y-2">
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2 min-w-0">
                      <span class="font-bold text-[var(--text-primary)]">{{ p.name }}</span>
                      <span class="text-xs font-mono font-semibold px-2 py-0.5 rounded-md border whitespace-nowrap" :class="p.badgeBg">
                        {{ p.newThisWeek > 0 ? `+${p.newThisWeek}` : (p.count > 0 ? 'نشط' : '—') }}
                      </span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                      <span class="font-mono text-[var(--text-secondary)] text-xs">{{ p.count }} عميل</span>
                      <span class="font-mono font-bold text-[var(--text-primary)] text-xs">{{ p.share }}%</span>
                    </div>
                  </div>

                  <div class="h-2.5 w-full bg-[var(--bg-elevated)] rounded-full overflow-hidden p-0.5 border border-[var(--border-subtle)]">
                    <div class="h-full rounded-full transition-all duration-500" :class="p.color" :style="{ width: `${p.share}%` }"></div>
                  </div>
                </div>
              </div>
            </div>

            <div class="mt-6 pt-4 border-t border-[var(--border-subtle)] flex items-center justify-between text-xs">
              <span class="text-[var(--text-secondary)]">حالة الربط البرمجي:</span>
              <router-link
                v-if="business.id && authStore.canManageChannels"
                :to="{ name: 'channels.index', params: { businessId: business.id } }"
                class="min-h-[44px] inline-flex items-center gap-1 text-sm font-semibold text-[var(--accent-primary)] hover:underline transition"
              >
                <span>إعدادات القنوات</span>
                <ArrowUpRight class="w-4 h-4" aria-hidden="true" />
              </router-link>
            </div>
          </BaseCard>
        </div>

        <!-- 3. OMNICHANNEL & AUTOMATION ENGINE -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-6">
          <!-- Channels Card -->
          <BaseCard class="flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                  <div class="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 text-[var(--accent-primary)] shrink-0">
                    <Radio class="w-4 h-4" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-sm sm:text-base font-semibold text-[var(--text-primary)] truncate">القنوات ومنصات التواصل</h3>
                    <p class="text-xs text-[var(--text-secondary)] truncate">ربط موحد للرسائل والتعليقات</p>
                  </div>
                </div>
                <BaseBadge tone="primary" class="shrink-0">{{ channelsCount }} متصلة</BaseBadge>
              </div>

              <div class="mt-4 space-y-2.5 text-xs">
                <div class="flex items-center justify-between py-1.5 border-b border-[var(--border-subtle)] text-[var(--text-secondary)]">
                  <span>المنصات المدعومة:</span>
                  <span class="font-bold text-[var(--text-primary)] font-mono" dir="ltr">WA • FB • IG • TG • TT</span>
                </div>
                <div class="flex items-center justify-between py-1.5 border-b border-[var(--border-subtle)] text-[var(--text-secondary)]">
                  <span>حالة مزامنة الويب هوك:</span>
                  <span class="font-bold text-emerald-600 dark:text-emerald-400">فورية (Realtime)</span>
                </div>
                <div class="flex items-center justify-between py-1.5 text-[var(--text-secondary)]">
                  <span>نسبة نجاح التسليم الفعلية:</span>
                  <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400">{{ marketing.delivery_rate ?? 0 }}%</span>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[var(--border-subtle)]">
              <router-link
                v-if="business.id && authStore.canManageChannels"
                :to="{ name: 'channels.index', params: { businessId: business.id } }"
                class="min-h-[44px] w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white font-semibold text-sm transition"
              >
                <span>فتح إدارة القنوات</span>
                <ArrowUpRight class="w-4 h-4" aria-hidden="true" />
              </router-link>
            </div>
          </BaseCard>

          <!-- Groq AI Card -->
          <BaseCard class="flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                  <div class="p-2.5 rounded-xl bg-purple-50 dark:bg-purple-500/15 border border-purple-200 dark:border-purple-500/30 text-purple-600 dark:text-purple-400 shrink-0">
                    <Sparkles class="w-4 h-4" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-sm sm:text-base font-semibold text-[var(--text-primary)] truncate">الردود الذكية و Groq AI</h3>
                    <p class="text-xs text-[var(--text-secondary)] truncate">رد تلقائي وتفريغ صوتي Whisper</p>
                  </div>
                </div>
                <BaseBadge tone="purple" class="shrink-0">{{ autoRepliesCount }} قاعدة</BaseBadge>
              </div>

              <div class="mt-4 space-y-2.5 text-xs">
                <div class="flex items-center justify-between py-1.5 border-b border-[var(--border-subtle)] text-[var(--text-secondary)]">
                  <span>محرك المطابقة:</span>
                  <span class="font-mono text-purple-700 dark:text-purple-300 font-semibold" dir="ltr">Exact + Contains + Prefix</span>
                </div>
                <div class="flex items-center justify-between py-1.5 border-b border-[var(--border-subtle)] text-[var(--text-secondary)]">
                  <span>دعم تعليقات السوشيال:</span>
                  <span class="font-bold text-emerald-600 dark:text-emerald-400">رد عام + رسالة خاصة</span>
                </div>
                <div class="flex items-center justify-between py-1.5 text-[var(--text-secondary)]">
                  <span>محرك الذكاء الاصطناعي:</span>
                  <span class="font-mono font-bold text-sky-700 dark:text-sky-300" dir="ltr">Groq Llama 3.3</span>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[var(--border-subtle)]">
              <router-link
                v-if="business.id && authStore.canManageChannels"
                :to="{ name: 'channels.index', params: { businessId: business.id }, query: { tab: 'ai' } }"
                class="min-h-[44px] w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-purple-600 hover:bg-purple-500 text-white font-semibold text-sm transition"
              >
                <span>إعداد Groq AI والردود</span>
                <ArrowUpRight class="w-4 h-4" aria-hidden="true" />
              </router-link>
            </div>
          </BaseCard>

          <!-- Dual Quota Card -->
          <BaseCard class="flex flex-col justify-between">
            <div>
              <div class="flex items-center justify-between gap-2 border-b border-[var(--border-subtle)] pb-3">
                <div class="flex items-center gap-2">
                  <Zap class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                  <h3 class="text-sm sm:text-base font-semibold text-[var(--text-primary)]">سعة استهلاك الرسائل</h3>
                </div>
                <span class="text-xs font-mono text-emerald-600 dark:text-emerald-400 font-semibold">
                  {{ quota.is_unlimited ? 'سعة غير محدودة' : (quota.remaining ?? 0) + ' متبقي' }}
                </span>
              </div>

              <div class="mt-4 space-y-3 text-xs">
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                  <div class="flex items-center justify-between mb-2">
                    <span class="text-[var(--text-secondary)]">الرسائل الاعتيادية:</span>
                    <span class="font-mono font-bold text-[var(--text-primary)]" dir="ltr">
                      {{ quota.used || 0 }} / {{ quota.is_unlimited ? '∞' : (quota.limit || 0) }}
                    </span>
                  </div>
                  <div class="w-full bg-[var(--bg-canvas)] border border-[var(--border-subtle)] rounded-full h-2 overflow-hidden">
                    <div
                      class="h-full bg-[var(--accent-primary)] transition-all duration-500"
                      :style="{ width: quota.is_unlimited ? '10%' : Math.min(100, Math.round(((quota.used || 0) / (quota.limit || 1)) * 100)) + '%' }"
                    ></div>
                  </div>
                </div>

                <div class="p-3 rounded-xl bg-purple-50/70 dark:bg-purple-500/10 border border-purple-200 dark:border-purple-500/25">
                  <div class="flex items-center justify-between mb-2">
                    <span class="text-purple-700 dark:text-purple-200 flex items-center gap-1.5 font-medium">
                      <Sparkles class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                      <span>رسائل الذكاء (Groq AI):</span>
                    </span>
                    <span class="font-mono font-bold text-purple-800 dark:text-purple-200" dir="ltr">
                      {{ quota.ai_used || 0 }} / {{ quota.ai_is_unlimited ? '∞' : (quota.ai_limit || 0) }}
                    </span>
                  </div>
                  <div class="w-full bg-[var(--bg-canvas)] border border-[var(--border-subtle)] rounded-full h-2 overflow-hidden">
                    <div
                      class="h-full bg-purple-600 dark:bg-purple-500 transition-all duration-500"
                      :style="{ width: quota.ai_is_unlimited ? '10%' : Math.min(100, Math.round(((quota.ai_used || 0) / (quota.ai_limit || 1)) * 100)) + '%' }"
                    ></div>
                  </div>
                </div>

                <div class="flex items-center justify-between pt-1 text-[var(--text-secondary)]">
                  <span>تاريخ تجديد الباقة:</span>
                  <span class="font-mono text-[var(--text-primary)] font-semibold" dir="ltr">{{ quota.resets_at || 'نهاية الفاتورة' }}</span>
                </div>
              </div>
            </div>

            <div class="mt-5 pt-4 border-t border-[var(--border-subtle)]">
              <router-link
                :to="{ name: 'inbox.index' }"
                class="min-h-[44px] w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-[var(--bg-elevated)] hover:bg-[var(--bg-canvas)] text-[var(--text-primary)] border border-[var(--border-strong)] font-semibold text-sm transition"
              >
                <span>فتح صندوق الوارد والمحادثات</span>
                <ChevronRight class="w-4 h-4" aria-hidden="true" />
              </router-link>
            </div>
          </BaseCard>
        </div>

        <!-- 4. TEAM PERFORMANCE -->
        <BaseCard>
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border-subtle)] pb-4">
            <div class="flex items-center gap-2.5">
              <Users class="w-5 h-5 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true" />
              <div>
                <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">سرعة الفريق واستجابة الوكلاء</h2>
                <p class="text-xs text-[var(--text-secondary)] mt-0.5">توزيع المحادثات ومعالجة طلبات العملاء عبر الفريق</p>
              </div>
            </div>
            <router-link
              v-if="authStore.canManageTeam"
              :to="{ name: 'team.index' }"
              class="min-h-[44px] inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-semibold text-[var(--accent-primary)] hover:bg-[var(--bg-elevated)] transition"
            >
              <span>إدارة الفريق</span>
              <ArrowUpRight class="w-4 h-4" aria-hidden="true" />
            </router-link>
          </div>

          <div v-if="teamPerformance.length === 0" class="py-8 text-center text-sm text-[var(--text-secondary)]">
            لا يوجد أعضاء في الفريق حالياً.
          </div>

          <template v-else>
            <!-- Mobile Stacked Team Cards -->
            <div class="md:hidden mt-4 space-y-2.5">
              <div
                v-for="(member, idx) in teamPerformance"
                :key="'m-' + idx"
                class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-between gap-3"
              >
                <div class="flex items-center gap-3 min-w-0">
                  <div class="w-10 h-10 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] flex items-center justify-center font-bold text-[var(--text-primary)] text-sm shrink-0">
                    {{ member.name.charAt(0).toUpperCase() }}
                  </div>
                  <div class="min-w-0">
                    <p class="font-bold text-[var(--text-primary)] text-sm truncate">{{ member.name }}</p>
                    <p class="text-xs text-[var(--text-secondary)] mt-0.5">
                      {{ member.role === 'admin' ? 'مسؤول' : member.role === 'supervisor' ? 'مشرف' : 'وكيل دعم' }}
                    </p>
                  </div>
                </div>
                <div class="text-end shrink-0">
                  <span class="block text-xs text-[var(--text-muted)]">منجزة</span>
                  <span class="font-mono font-bold text-[var(--text-primary)] text-sm" dir="ltr">{{ member.handled }}</span>
                </div>
              </div>
            </div>

            <!-- Desktop Table -->
            <div class="hidden md:block mt-4 overflow-x-auto">
              <table class="w-full text-start text-sm">
                <thead class="text-[var(--text-secondary)] border-b border-[var(--border-subtle)] font-semibold text-xs">
                  <tr>
                    <th class="py-3 px-4 text-start">عضو الفريق</th>
                    <th class="py-3 px-4 text-start">الدور</th>
                    <th class="py-3 px-4 text-end">المحادثات المنجزة</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)] text-[var(--text-primary)]">
                  <tr v-for="(member, idx) in teamPerformance" :key="idx" class="hover:bg-[var(--bg-elevated)]/60 transition">
                    <td class="py-3.5 px-4">
                      <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex items-center justify-center font-bold text-[var(--text-primary)] text-xs shrink-0">
                          {{ member.name.charAt(0).toUpperCase() }}
                        </div>
                        <span class="font-bold text-[var(--text-primary)] text-sm">{{ member.name }}</span>
                      </div>
                    </td>
                    <td class="py-3.5 px-4">
                      <BaseBadge tone="neutral">
                        {{ member.role === 'admin' ? 'مسؤول' : member.role === 'supervisor' ? 'مشرف' : 'وكيل' }}
                      </BaseBadge>
                    </td>
                    <td class="py-3.5 px-4 text-end font-mono font-bold text-[var(--text-primary)]" dir="ltr">{{ member.handled }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </BaseCard>
      </div>
    </AppShellLayout>
  </ion-page>
</template>

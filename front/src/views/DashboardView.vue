<script setup>
import { computed, onMounted, ref } from 'vue';
import { IonPage, IonRefresher, IonRefresherContent, onIonViewWillEnter } from '@ionic/vue';
import {
  CategoryScale,
  Chart as ChartJS,
  Filler,
  LinearScale,
  LineElement,
  PointElement,
  Tooltip,
} from 'chart.js';
import { Line } from 'vue-chartjs';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import { useThemeStore } from '@/stores/theme';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Tooltip, Filler);
import {
  Activity,
  AlertTriangle,
  ArrowUpRight,
  BarChart3,
  CheckCircle2,
  ChevronRight,
  Clock,
  CreditCard,
  Layers,
  Loader2,
  MessageSquare,
  Radio,
  Send,
  Sparkles,
  Users,
  Wallet,
  Zap,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const themeStore = useThemeStore();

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
  revenue: {
    total_revenue: 0,
    confirmed_orders_count: 0,
    conversion_rate: 0,
    currency: 'EGP',
    by_platform: {},
    by_team_member: [],
  },
  ai_wallet: {
    free_ai_balance: 0,
    paid_ai_balance: 0,
    total_ai_balance: 0,
    currency: 'EGP',
    is_empty: false,
    ai_paused_for_billing: false,
    ai_pause_reason: null,
    usage_logs: [],
  },
  teamPerformance: [],
});

const activeMetric = ref('messages');

const business = computed(() => payload.value.business || authStore.currentBusiness || { name: 'المتجر' });
const stats = computed(() => payload.value.stats || {});
const marketing = computed(() => payload.value.marketing || {});
const revenue = computed(() => payload.value.revenue || {});
const aiWallet = computed(() => payload.value.ai_wallet || {
  free_ai_balance: 0,
  paid_ai_balance: 0,
  total_ai_balance: 0,
  currency: 'EGP',
  is_empty: false,
  ai_paused_for_billing: false,
  ai_pause_reason: null,
  usage_logs: [],
});
const aiWalletEmpty = computed(() => Number(aiWallet.value.total_ai_balance || 0) <= 0);
const aiUsageLogs = computed(() => aiWallet.value.usage_logs || []);
const formatEgp = (val, decimals = 4) => Number(val || 0).toLocaleString('en-US', {
  minimumFractionDigits: Math.min(2, decimals),
  maximumFractionDigits: decimals,
});
const deductedFromLabel = (source) => {
  if (source === 'free') return 'مجاني';
  if (source === 'paid') return 'مدفوع';
  if (source === 'split') return 'مشترك';
  return source || '—';
};
const deductedFromTone = (source) => {
  if (source === 'free') return 'purple';
  if (source === 'paid') return 'primary';
  return 'warning';
};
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

const metricLabels = {
  messages: 'الرسائل',
  conversations: 'المحادثات',
  contacts: 'جهات الاتصال',
};

const chartData = computed(() => {
  const list = timeSeries.value || [];
  const isDark = themeStore.isDark;
  const accentColor = isDark ? '#6366F1' : '#4F46E5';
  const pointBg = isDark ? '#131722' : '#FFFFFF';
  const labels = list.map((item) => item.short || item.date || '');
  const values = list.map((item) => {
    if (activeMetric.value === 'messages') return item.messages || 0;
    if (activeMetric.value === 'conversations') return item.conversations || 0;
    return item.contacts || 0;
  });

  return {
    labels,
    datasets: [
      {
        label: metricLabels[activeMetric.value] || 'الرسائل',
        data: values,
        borderColor: accentColor,
        borderWidth: 2.5,
        tension: 0.4,
        fill: true,
        backgroundColor: (context) => {
          const { ctx, chartArea } = context.chart;
          if (!chartArea) {
            return isDark ? 'rgba(99, 102, 241, 0.22)' : 'rgba(79, 70, 229, 0.16)';
          }
          const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
          gradient.addColorStop(0, isDark ? 'rgba(99, 102, 241, 0.34)' : 'rgba(79, 70, 229, 0.26)');
          gradient.addColorStop(1, isDark ? 'rgba(99, 102, 241, 0.0)' : 'rgba(79, 70, 229, 0.0)');
          return gradient;
        },
        pointRadius: 3.5,
        pointHoverRadius: 6,
        pointBackgroundColor: pointBg,
        pointBorderColor: accentColor,
        pointBorderWidth: 2,
        pointHoverBackgroundColor: accentColor,
        pointHoverBorderColor: pointBg,
        pointHoverBorderWidth: 2,
      },
    ],
  };
});

const chartOptions = computed(() => {
  const isDark = themeStore.isDark;
  const gridColor = isDark ? 'rgba(255, 255, 255, 0.08)' : 'rgba(15, 23, 42, 0.08)';
  const tickColor = isDark ? '#94A3B8' : '#71717A';
  const tooltipBg = isDark ? '#1B2030' : '#FFFFFF';
  const tooltipBorder = isDark ? 'rgba(99, 102, 241, 0.45)' : 'rgba(79, 70, 229, 0.35)';
  const tooltipTitleColor = isDark ? '#F8FAFC' : '#09090B';
  const tooltipBodyColor = isDark ? '#E2E8F0' : '#52525B';
  const metricLabel = metricLabels[activeMetric.value] || 'الرسائل';

  return {
    responsive: true,
    maintainAspectRatio: false,
    interaction: {
      mode: 'index',
      intersect: false,
    },
    plugins: {
      legend: {
        display: false,
      },
      tooltip: {
        enabled: true,
        rtl: true,
        textDirection: 'rtl',
        backgroundColor: tooltipBg,
        borderColor: tooltipBorder,
        borderWidth: 1,
        titleColor: tooltipTitleColor,
        bodyColor: tooltipBodyColor,
        padding: 10,
        cornerRadius: 10,
        displayColors: false,
        titleFont: {
          family: "'IBM Plex Sans Arabic', 'Inter', sans-serif",
          size: 12,
          weight: 'bold',
        },
        bodyFont: {
          family: "'IBM Plex Sans Arabic', 'Inter', sans-serif",
          size: 12,
        },
        callbacks: {
          label: (ctx) => `${metricLabel}: ${Number(ctx.parsed.y ?? 0).toLocaleString('ar-EG')}`,
        },
      },
    },
    scales: {
      x: {
        grid: {
          display: false,
        },
        border: {
          display: false,
        },
        ticks: {
          color: tickColor,
          maxRotation: 0,
          autoSkip: true,
          maxTicksLimit: 7,
          font: {
            family: "'IBM Plex Sans Arabic', 'Inter', sans-serif",
            size: 11,
          },
        },
      },
      y: {
        beginAtZero: true,
        grid: {
          color: gridColor,
          tickLength: 0,
        },
        border: {
          display: false,
          dash: [3, 3],
        },
        ticks: {
          color: tickColor,
          precision: 0,
          maxTicksLimit: 5,
          font: {
            family: "'IBM Plex Sans Arabic', 'Inter', sans-serif",
            size: 11,
          },
        },
      },
    },
  };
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

const revenuePlatformsList = computed(() => {
  const dist = revenue.value?.by_platform || {};
  return [
    { key: 'whatsapp', name: 'WhatsApp', color: 'bg-emerald-500', revenue: Number(dist.whatsapp?.revenue ?? 0), orders: Number(dist.whatsapp?.orders_count ?? 0), share: Number(dist.whatsapp?.share ?? 0) },
    { key: 'facebook', name: 'Facebook', color: 'bg-blue-600', revenue: Number(dist.facebook?.revenue ?? 0), orders: Number(dist.facebook?.orders_count ?? 0), share: Number(dist.facebook?.share ?? 0) },
    { key: 'instagram', name: 'Instagram', color: 'bg-pink-500', revenue: Number(dist.instagram?.revenue ?? 0), orders: Number(dist.instagram?.orders_count ?? 0), share: Number(dist.instagram?.share ?? 0) },
    { key: 'telegram', name: 'Telegram', color: 'bg-sky-500', revenue: Number(dist.telegram?.revenue ?? 0), orders: Number(dist.telegram?.orders_count ?? 0), share: Number(dist.telegram?.share ?? 0) },
    { key: 'tiktok', name: 'TikTok', color: 'bg-cyan-500', revenue: Number(dist.tiktok?.revenue ?? 0), orders: Number(dist.tiktok?.orders_count ?? 0), share: Number(dist.tiktok?.share ?? 0) },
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

async function handleRefresh(event) {
  try {
    await loadDashboard();
  } finally {
    event?.target?.complete?.();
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
    <AppShellLayout scrollable-ion-content @business-switched="loadDashboard">
      <template #refresher>
        <ion-refresher slot="fixed" @ionRefresh="handleRefresh">
          <ion-refresher-content pulling-text="اسحب للتحديث..." refreshing-spinner="crescent" />
        </ion-refresher>
      </template>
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
        <!-- 0. ZERO AI WALLET BALANCE WARNING BANNER -->
        <div
          v-if="aiWalletEmpty"
          role="alert"
          class="rounded-2xl border border-amber-300 dark:border-amber-500/40 bg-amber-50/90 dark:bg-amber-950/35 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4"
        >
          <div class="flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 border border-amber-200 dark:border-amber-500/30 flex items-center justify-center text-amber-700 dark:text-amber-300 shrink-0">
              <AlertTriangle class="w-5 h-5" aria-hidden="true" />
            </div>
            <div class="space-y-1">
              <h2 class="text-sm sm:text-base font-bold text-amber-900 dark:text-amber-200">
                تم إيقاف الرد التلقائي بالذكاء الاصطناعي مؤقتاً بسبب نفاد الرصيد
              </h2>
              <p class="text-xs sm:text-sm text-amber-800/90 dark:text-amber-200/80">
                رصيد محفظة AI الحالي هو <strong class="font-mono" dir="ltr">0.00 EGP</strong>. اشحن رصيدك لاستئناف الردود الذكية والتلخيص فوراً.
              </p>
            </div>
          </div>

          <router-link
            v-if="authStore.isOwner"
            :to="{ name: 'subscription.index', query: { topup: '1' } }"
            class="min-h-[44px] inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold bg-amber-600 hover:bg-amber-700 text-white transition shadow-sm whitespace-nowrap shrink-0"
          >
            <CreditCard class="w-4 h-4 shrink-0" aria-hidden="true" />
            <span>شحن الرصيد الآن</span>
          </router-link>
        </div>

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

        <!-- 1.5. REVENUE & ROI ANALYTICS STRIP -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5">
          <BaseCard interactive class="lg:col-span-3 flex flex-col justify-between bg-gradient-to-br from-emerald-50/70 via-[var(--bg-surface)] to-[var(--bg-surface)] dark:from-emerald-950/30">
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-[var(--text-secondary)]">إجمالي الإيرادات (ج.م)</span>
              <BaseBadge tone="success">ROI</BaseBadge>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
              <span class="text-2xl sm:text-3xl font-black font-mono text-emerald-700 dark:text-emerald-300 tabular-nums" dir="ltr">
                {{ Number(revenue.total_revenue || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
              </span>
              <span class="text-xs text-[var(--text-muted)]">ج.م</span>
            </div>
            <div class="mt-4 pt-3 border-t border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]">
              من الطلبات المؤكدة والمشحونة والمسلّمة
            </div>
          </BaseCard>

          <BaseCard interactive class="lg:col-span-3 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2">
              <span class="text-sm font-medium text-[var(--text-secondary)]">الطلبات المؤكدة</span>
              <BaseBadge tone="primary">تحويل {{ revenue.conversion_rate ?? 0 }}%</BaseBadge>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
              <span class="text-2xl sm:text-3xl font-black font-mono text-[var(--text-primary)] tabular-nums" dir="ltr">
                {{ Number(revenue.confirmed_orders_count || 0).toLocaleString() }}
              </span>
              <span class="text-xs text-[var(--text-muted)]">طلب مؤكد</span>
            </div>
            <div class="mt-4 pt-3 border-t border-[var(--border-subtle)] flex items-center justify-between text-xs text-[var(--text-secondary)]">
              <span>متوسط قيمة الطلب:</span>
              <span class="font-mono font-bold text-[var(--accent-primary)]" dir="ltr">
                {{
                  (Number(revenue.confirmed_orders_count || 0) > 0
                    ? Number(revenue.total_revenue || 0) / Number(revenue.confirmed_orders_count || 1)
                    : 0
                  ).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                }} EGP
              </span>
            </div>
          </BaseCard>

          <BaseCard class="lg:col-span-6 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2 mb-3">
              <span class="text-sm font-semibold text-[var(--text-primary)]">الإيرادات حسب القناة</span>
              <span class="text-xs text-[var(--text-secondary)] font-mono">EGP</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div v-for="rp in revenuePlatformsList" :key="'rev-' + rp.key" class="space-y-1.5">
                <div class="flex items-center justify-between text-xs gap-2">
                  <span class="font-semibold text-[var(--text-primary)]">{{ rp.name }}</span>
                  <span class="font-mono text-[var(--text-secondary)]" dir="ltr">
                    {{ rp.revenue.toLocaleString('en-US', { maximumFractionDigits: 0 }) }} ج.م ({{ rp.orders }})
                  </span>
                </div>
                <div class="h-2 w-full bg-[var(--bg-elevated)] rounded-full overflow-hidden border border-[var(--border-subtle)]">
                  <div class="h-full rounded-full transition-all duration-500" :class="rp.color" :style="{ width: `${rp.share}%` }"></div>
                </div>
              </div>
            </div>
          </BaseCard>
        </div>

        <!-- 1.75. AI PREPAID WALLET & USAGE LOGS -->
        <BaseCard class="space-y-5">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-subtle)]">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0">
                <Wallet class="w-5 h-5" aria-hidden="true" />
              </div>
              <div>
                <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] flex flex-wrap items-center gap-2">
                  <span>محفظة الذكاء الاصطناعي (AI Wallet)</span>
                  <BaseBadge :tone="aiWalletEmpty ? 'warning' : 'success'">
                    {{ aiWalletEmpty ? 'رصيد منتهي' : 'نشط' }}
                  </BaseBadge>
                </h2>
                <p class="text-xs text-[var(--text-secondary)] mt-0.5">
                  يُخصم الاستهلاك الفعلي من الرصيد المجاني أولاً ثم الرصيد المدفوع تلقائياً
                </p>
              </div>
            </div>

            <router-link
              v-if="authStore.isOwner"
              :to="{ name: 'subscription.index', query: { topup: '1' } }"
              class="min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl text-sm font-semibold bg-[var(--accent-primary)] hover:bg-[var(--accent-hover)] text-white transition shadow-sm whitespace-nowrap self-start sm:self-auto"
            >
              <CreditCard class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>شحن الرصيد</span>
            </router-link>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
              <span class="text-xs font-medium text-[var(--text-secondary)]">الرصيد المجاني (من الباقة)</span>
              <div class="text-xl sm:text-2xl font-black font-mono text-purple-700 dark:text-purple-300 tabular-nums" dir="ltr">
                {{ formatEgp(aiWallet.free_ai_balance, 4) }} <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
            </div>

            <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
              <span class="text-xs font-medium text-[var(--text-secondary)]">الرصيد المدفوع (المشحون)</span>
              <div class="text-xl sm:text-2xl font-black font-mono text-indigo-700 dark:text-indigo-300 tabular-nums" dir="ltr">
                {{ formatEgp(aiWallet.paid_ai_balance, 4) }} <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
            </div>

            <div class="p-4 rounded-xl border space-y-1.5" :class="aiWalletEmpty ? 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-300 dark:border-amber-500/40' : 'bg-emerald-50/60 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-500/30'">
              <span class="text-xs font-medium text-[var(--text-secondary)]">إجمالي الرصيد المتاح</span>
              <div class="text-xl sm:text-2xl font-black font-mono tabular-nums" :class="aiWalletEmpty ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-300'" dir="ltr">
                {{ formatEgp(aiWallet.total_ai_balance, 4) }} <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
            </div>
          </div>

          <div class="space-y-3">
            <h3 class="text-sm font-semibold text-[var(--text-primary)]">سجل استهلاك الذكاء الاصطناعي</h3>

            <div v-if="aiUsageLogs.length === 0" class="py-8 text-center text-sm text-[var(--text-secondary)] bg-[var(--bg-elevated)] rounded-xl border border-[var(--border-subtle)]">
              لا توجد عمليات استهلاك مسجّلة حتى الآن.
            </div>

            <template v-else>
              <!-- Mobile Usage Cards -->
              <div class="md:hidden space-y-2.5">
                <div
                  v-for="log in aiUsageLogs"
                  :key="'ai-log-m-' + log.id"
                  class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2 text-xs"
                >
                  <div class="flex items-center justify-between gap-2">
                    <span class="font-mono font-bold text-[var(--text-primary)] truncate" dir="ltr">{{ log.model }}</span>
                    <BaseBadge :tone="deductedFromTone(log.deducted_from)">
                      {{ deductedFromLabel(log.deducted_from) }}
                    </BaseBadge>
                  </div>
                  <div class="flex items-center justify-between text-[var(--text-secondary)]">
                    <span class="font-mono" dir="ltr">in: {{ log.prompt_tokens }} / out: {{ log.completion_tokens }}</span>
                    <span class="font-mono font-bold text-[var(--text-primary)]" dir="ltr">{{ formatEgp(log.charged_cost_egp, 4) }} EGP</span>
                  </div>
                  <div class="flex items-center justify-between text-[var(--text-muted)]">
                    <span class="font-mono" dir="ltr">{{ Number(log.exchange_rate).toFixed(2) }} × (1 + {{ Number(log.markup_percentage).toFixed(1) }}%)</span>
                    <span class="font-mono">{{ log.created_at ? new Date(log.created_at).toLocaleString('ar-EG') : '—' }}</span>
                  </div>
                </div>
              </div>

              <!-- Desktop Usage Table -->
              <div class="hidden md:block overflow-x-auto rounded-xl border border-[var(--border-subtle)]">
                <table class="w-full text-xs text-start">
                  <thead class="bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                    <tr>
                      <th class="py-2.5 px-3 text-start">الموديل</th>
                      <th class="py-2.5 px-3 text-center">إرسال (Prompt)</th>
                      <th class="py-2.5 px-3 text-center">استقبال (Completion)</th>
                      <th class="py-2.5 px-3 text-center">سعر الصرف / الهامش</th>
                      <th class="py-2.5 px-3 text-center">التكلفة (EGP)</th>
                      <th class="py-2.5 px-3 text-center">الخصم من</th>
                      <th class="py-2.5 px-3 text-end">الوقت</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="log in aiUsageLogs" :key="'ai-log-' + log.id" class="hover:bg-[var(--bg-elevated)]/70 transition">
                      <td class="py-2.5 px-3 font-mono font-semibold text-[var(--text-primary)]" dir="ltr">{{ log.model }}</td>
                      <td class="py-2.5 px-3 text-center font-mono text-[var(--text-secondary)]">{{ Number(log.prompt_tokens || 0).toLocaleString() }}</td>
                      <td class="py-2.5 px-3 text-center font-mono text-[var(--text-secondary)]">{{ Number(log.completion_tokens || 0).toLocaleString() }}</td>
                      <td class="py-2.5 px-3 text-center font-mono text-[var(--text-secondary)]" dir="ltr">
                        {{ Number(log.exchange_rate || 0).toFixed(2) }} / +{{ Number(log.markup_percentage || 0).toFixed(1) }}%
                      </td>
                      <td class="py-2.5 px-3 text-center font-mono font-bold text-[var(--text-primary)]" dir="ltr">{{ formatEgp(log.charged_cost_egp, 4) }}</td>
                      <td class="py-2.5 px-3 text-center">
                        <BaseBadge :tone="deductedFromTone(log.deducted_from)">
                          {{ deductedFromLabel(log.deducted_from) }}
                        </BaseBadge>
                      </td>
                      <td class="py-2.5 px-3 text-end font-mono text-[var(--text-muted)]">
                        {{ log.created_at ? new Date(log.created_at).toLocaleString('ar-EG') : '—' }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </template>
          </div>
        </BaseCard>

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
                    @click="activeMetric = 'messages'"
                    :aria-pressed="activeMetric === 'messages'"
                    class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer"
                    :class="activeMetric === 'messages' ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
                  >
                    الرسائل
                  </button>
                  <button
                    type="button"
                    @click="activeMetric = 'conversations'"
                    :aria-pressed="activeMetric === 'conversations'"
                    class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer"
                    :class="activeMetric === 'conversations' ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
                  >
                    المحادثات
                  </button>
                  <button
                    type="button"
                    @click="activeMetric = 'contacts'"
                    :aria-pressed="activeMetric === 'contacts'"
                    class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer"
                    :class="activeMetric === 'contacts' ? 'bg-[var(--bg-surface)] text-[var(--accent-primary)] border border-[var(--border-subtle)] shadow-xs' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)] border border-transparent'"
                  >
                    العملاء
                  </button>
                </div>
              </div>

              <div class="mt-5 w-full h-56 relative" dir="ltr">
                <div
                  v-if="timeSeries.length === 0"
                  class="w-full h-full flex items-center justify-center text-sm text-[var(--text-secondary)]"
                  dir="rtl"
                >
                  لا توجد بيانات زمنية متاحة حالياً.
                </div>
                <Line v-else :data="chartData" :options="chartOptions" />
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

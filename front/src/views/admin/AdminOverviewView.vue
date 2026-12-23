<script setup>
import { ref, computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import {
  ArcElement,
  CategoryScale,
  Chart as ChartJS,
  Filler,
  LinearScale,
  LineElement,
  PointElement,
  Tooltip,
} from 'chart.js';
import { Doughnut, Line } from 'vue-chartjs';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { useThemeStore } from '@/stores/theme';
import { showToast } from '@/services/notifications';
import {
  Activity,
  AlertTriangle,
  ArrowUpLeft,
  CheckCircle2,
  Clock,
  CreditCard,
  Crown,
  DollarSign,
  LogIn,
  Megaphone,
  MessageSquare,
  Package,
  Radio,
  RefreshCw,
  ShieldCheck,
  ShoppingBag,
  Sparkles,
  Store,
  TrendingUp,
  Users,
  Wallet,
  Wrench,
} from 'lucide-vue-next';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, ArcElement, Tooltip, Filler);

const router = useRouter();
const authStore = useAuthStore();
const themeStore = useThemeStore();

const loading = ref(true);
const initialized = ref(false);
const impersonatingId = ref(null);
const activeTab = ref('finance');
const activeTrendMetric = ref('messages');
const activeDistMode = ref('plans');
const checkedAt = ref('');

const kpis = ref({
  total_users: 0,
  active_users: 0,
  suspended_users: 0,
  new_users_today: 0,
  new_users_7d: 0,
  new_users_30d: 0,
  total_businesses: 0,
  active_businesses: 0,
  suspended_businesses: 0,
  new_businesses_7d: 0,
  total_team_members: 0,
  active_team_members: 0,
  total_messages: 0,
  messages_today: 0,
  messages_7d: 0,
  total_contacts: 0,
  total_conversations: 0,
  escalated_conversations: 0,
  total_products: 0,
  total_orders: 0,
  orders_revenue_egp: 0,
  total_plans: 0,
  mrr_egp: 0,
  arr_egp: 0,
  subscriptions_active: 0,
  subscriptions_trial: 0,
  subscriptions_frozen: 0,
  subscriptions_expiring_soon: 0,
  total_wallet_deposits_egp: 0,
  wallet_deposits_30d_egp: 0,
  paid_transactions_30d_egp: 0,
  total_wallet_balance_egp: 0,
  total_free_ai_balance_egp: 0,
  pending_topups_count: 0,
  pending_topups_amount_egp: 0,
  ai_revenue_egp: 0,
  ai_raw_cost_usd: 0,
  ai_raw_cost_egp: 0,
  ai_profit_egp: 0,
  ai_margin_pct: 0,
  ai_calls_count: 0,
  ai_calls_today: 0,
  ai_tokens_total: 0,
});

const channels = ref({ whatsapp: 0, telegram: 0, facebook: 0, instagram: 0, tiktok: 0, total: 0 });
const plansBreakdown = ref([]);
const trends = ref({ labels: [], messages: [], users: [], revenue_egp: [], ai_revenue_egp: [] });
const health = ref({
  node_baileys: false,
  reverb_websockets: false,
  reverb_port: 8080,
  queue_worker: false,
  pending_jobs: 0,
  failed_jobs: 0,
  live_sessions_count: 0,
});
const systemState = ref({ announcement: { enabled: false, text: '', type: 'info' }, maintenance: { enabled: false } });
const recentUsers = ref([]);
const recentBusinesses = ref([]);
const recentTransactions = ref([]);
const pendingTopups = ref([]);
const recentAuditLogs = ref([]);

const overviewTabs = computed(() => [
  { id: 'finance', label: 'المالية والمحافظ', icon: CreditCard, badge: kpis.value.pending_topups_count || undefined },
  { id: 'users', label: 'المستخدمون والاشتراكات', icon: Users, badge: kpis.value.total_users },
  { id: 'stores', label: 'المتاجر والتجارة', icon: Store, badge: kpis.value.total_businesses },
  { id: 'infra', label: 'البنية التحتية والقنوات', icon: Activity, badge: health.value.failed_jobs > 0 ? health.value.failed_jobs : undefined },
  { id: 'audit', label: 'سجل التدقيق', icon: ShieldCheck, badge: recentAuditLogs.value.length || undefined },
]);

const formatMoney = (val) => Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const formatCompact = (val) => Number(val || 0).toLocaleString('en-US');

const trendMeta = computed(() => {
  const map = {
    messages: { label: 'الرسائل', color: '#6366F1', fill: 'rgba(99, 102, 241, 0.16)', data: trends.value.messages || [], suffix: '' },
    revenue_egp: { label: 'الإيرادات (ج.م)', color: '#10B981', fill: 'rgba(16, 185, 129, 0.16)', data: trends.value.revenue_egp || [], suffix: ' ج.م' },
    users: { label: 'التسجيلات', color: '#0EA5E9', fill: 'rgba(14, 165, 233, 0.16)', data: trends.value.users || [], suffix: '' },
    ai_revenue_egp: { label: 'عائد AI', color: '#A855F7', fill: 'rgba(168, 85, 247, 0.16)', data: trends.value.ai_revenue_egp || [], suffix: ' ج.م' },
  };
  return map[activeTrendMetric.value] || map.messages;
});

const lineChartData = computed(() => ({
  labels: trends.value.labels || [],
  datasets: [
    {
      label: trendMeta.value.label,
      data: trendMeta.value.data,
      borderColor: trendMeta.value.color,
      backgroundColor: trendMeta.value.fill,
      borderWidth: 2.5,
      tension: 0.35,
      fill: true,
      pointRadius: 3,
      pointHoverRadius: 5,
      pointBackgroundColor: trendMeta.value.color,
    },
  ],
}));

const lineChartOptions = computed(() => {
  const isDark = themeStore.isDark;
  const gridColor = isDark ? 'rgba(255,255,255,0.06)' : 'rgba(15,23,42,0.06)';
  const tickColor = isDark ? '#94A3B8' : '#64748B';
  return {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: isDark ? '#0F172A' : '#1E293B',
        titleColor: '#F8FAFC',
        bodyColor: '#E2E8F0',
        padding: 10,
        cornerRadius: 10,
        displayColors: false,
      },
    },
    scales: {
      x: { grid: { display: false }, ticks: { color: tickColor, font: { size: 11 } } },
      y: { beginAtZero: true, grid: { color: gridColor }, ticks: { color: tickColor, font: { size: 11 } } },
    },
  };
});

const distItems = computed(() => {
  if (activeDistMode.value === 'channels') {
    const c = channels.value;
    return [
      { label: 'WhatsApp', value: Number(c.whatsapp || 0), color: '#10B981' },
      { label: 'Telegram', value: Number(c.telegram || 0), color: '#0EA5E9' },
      { label: 'Facebook', value: Number(c.facebook || 0), color: '#6366F1' },
      { label: 'Instagram', value: Number(c.instagram || 0), color: '#EC4899' },
      { label: 'TikTok', value: Number(c.tiktok || 0), color: '#06B6D4' },
    ];
  }
  const palette = ['#6366F1', '#10B981', '#F59E0B', '#A855F7', '#0EA5E9', '#EC4899'];
  return plansBreakdown.value.map((p, i) => ({
    label: p.name,
    value: Number(p.active_subscribers_count || 0),
    color: palette[i % palette.length],
  }));
});

const distTotal = computed(() => distItems.value.reduce((acc, item) => acc + item.value, 0));

const doughnutData = computed(() => {
  const hasValues = distTotal.value > 0;
  return {
    labels: hasValues ? distItems.value.map((i) => i.label) : ['لا توجد بيانات'],
    datasets: [
      {
        data: hasValues ? distItems.value.map((i) => i.value) : [1],
        backgroundColor: hasValues ? distItems.value.map((i) => i.color) : [themeStore.isDark ? '#1E293B' : '#E2E8F0'],
        borderWidth: 0,
        hoverOffset: hasValues ? 6 : 0,
      },
    ],
  };
});

const doughnutOptions = computed(() => ({
  responsive: true,
  maintainAspectRatio: false,
  cutout: '70%',
  plugins: {
    legend: { display: false },
    tooltip: { enabled: distTotal.value > 0 },
  },
}));

const channelBars = computed(() => {
  const c = channels.value;
  const max = Math.max(1, c.whatsapp || 0, c.telegram || 0, c.facebook || 0, c.instagram || 0, c.tiktok || 0);
  return [
    { key: 'wa', label: 'WhatsApp', value: c.whatsapp || 0, color: 'bg-emerald-500', pct: Math.round(((c.whatsapp || 0) / max) * 100) },
    { key: 'tg', label: 'Telegram', value: c.telegram || 0, color: 'bg-sky-500', pct: Math.round(((c.telegram || 0) / max) * 100) },
    { key: 'fb', label: 'Facebook', value: c.facebook || 0, color: 'bg-indigo-500', pct: Math.round(((c.facebook || 0) / max) * 100) },
    { key: 'ig', label: 'Instagram', value: c.instagram || 0, color: 'bg-pink-500', pct: Math.round(((c.instagram || 0) / max) * 100) },
    { key: 'tt', label: 'TikTok', value: c.tiktok || 0, color: 'bg-cyan-500', pct: Math.round(((c.tiktok || 0) / max) * 100) },
  ];
});

const formattedCheckedAt = computed(() => {
  if (!checkedAt.value) return '';
  try {
    return new Date(checkedAt.value).toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' });
  } catch {
    return '';
  }
});

const fetchDashboard = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/admin/dashboard');
    const payload = data?.data || {};
    if (payload.kpis) kpis.value = { ...kpis.value, ...payload.kpis };
    if (payload.channels) channels.value = payload.channels;
    plansBreakdown.value = payload.plans_breakdown || [];
    if (payload.trends) trends.value = payload.trends;
    if (payload.health) health.value = payload.health;
    if (payload.system) systemState.value = payload.system;
    recentUsers.value = payload.recent_users || [];
    recentBusinesses.value = payload.recent_businesses || [];
    recentTransactions.value = payload.recent_transactions || [];
    pendingTopups.value = payload.pending_topups || [];
    recentAuditLogs.value = payload.recent_audit_logs || [];
    checkedAt.value = payload.checked_at || new Date().toISOString();
    initialized.value = true;
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل مؤشرات لوحة القيادة.', 'error');
  } finally {
    loading.value = false;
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

onIonViewWillEnter(() => {
  document.title = 'مركز القيادة التنفيذي — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'مركز القيادة التنفيذي — الإدارة العليا - Vertex';
  fetchDashboard();
});
</script>

<template>
  <ion-page>
    <AdminLayout :health="health">
      <div class="space-y-5">
        <!-- EXECUTIVE COMMAND HEADER -->
        <BaseCard class="bg-gradient-to-br from-[var(--bg-surface)] via-[var(--bg-surface)] to-indigo-50/70 dark:to-indigo-950/35">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-start sm:items-center gap-3.5 min-w-0">
              <div class="w-12 h-12 rounded-2xl bg-purple-50 dark:bg-purple-500/20 border border-purple-200 dark:border-purple-500/35 flex items-center justify-center text-amber-600 dark:text-amber-300 shrink-0">
                <Crown class="w-6 h-6" aria-hidden="true" />
              </div>
              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">مركز القيادة التنفيذي</h1>
                  <BaseBadge tone="warning">Owner</BaseBadge>
                  <span v-if="formattedCheckedAt" class="text-xs font-mono text-[var(--text-muted)]">
                    آخر تحديث: {{ formattedCheckedAt }}
                  </span>
                </div>
                <p class="text-sm text-[var(--text-secondary)] mt-0.5">رؤية 360° للمستخدمين، المتاجر، الإيرادات، المحافظ، الذكاء الاصطناعي، وصحة الخوادم</p>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <router-link v-if="systemState.maintenance?.enabled" :to="{ name: 'admin.security' }">
                <BaseBadge tone="danger" dot pulse class="min-h-[36px] px-3">
                  <Wrench class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                  <span>وضع الصيانة مفعل</span>
                </BaseBadge>
              </router-link>
              <router-link v-if="systemState.announcement?.enabled" :to="{ name: 'admin.security' }">
                <BaseBadge tone="warning" class="min-h-[36px] px-3">
                  <Megaphone class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                  <span>إعلان عام نشط</span>
                </BaseBadge>
              </router-link>
              <router-link v-if="kpis.pending_topups_count > 0" :to="{ name: 'admin.finance' }">
                <BaseBadge tone="primary" dot pulse class="min-h-[36px] px-3">
                  <Clock class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                  <span>{{ kpis.pending_topups_count }} طلب شحن ({{ formatMoney(kpis.pending_topups_amount_egp) }} ج.م)</span>
                </BaseBadge>
              </router-link>
              <router-link v-if="health.failed_jobs > 0" :to="{ name: 'admin.operations' }">
                <BaseBadge tone="danger" class="min-h-[36px] px-3">
                  <AlertTriangle class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                  <span>{{ health.failed_jobs }} مهمة فاشلة</span>
                </BaseBadge>
              </router-link>
              <BaseButton variant="secondary" :loading="loading" @click="fetchDashboard">
                <RefreshCw v-if="!loading" class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>تحديث</span>
              </BaseButton>
            </div>
          </div>
        </BaseCard>

        <SkeletonLoader v-if="loading && !initialized" :rows="4" />

        <template v-else>
          <!-- 4-CARD EXECUTIVE HERO KPI BENTO -->
          <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <!-- 1. MRR / Subscriptions -->
            <BaseCard interactive class="space-y-3 border-emerald-500/20 dark:border-emerald-500/25">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-[var(--text-secondary)]">الإيراد الشهري المتكرر (MRR)</span>
                <span class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                  <DollarSign class="w-4 h-4" aria-hidden="true" />
                </span>
              </div>
              <div class="flex items-baseline gap-1.5" dir="ltr">
                <span class="text-2xl sm:text-3xl font-black font-mono tabular-nums text-[var(--text-primary)]">{{ formatMoney(kpis.mrr_egp) }}</span>
                <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
              <div class="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]">
                <span class="font-mono" dir="ltr">ARR: {{ formatMoney(kpis.arr_egp) }}</span>
                <div class="flex items-center gap-1.5">
                  <BaseBadge tone="success">{{ kpis.subscriptions_active }} نشط</BaseBadge>
                  <BaseBadge v-if="kpis.subscriptions_expiring_soon > 0" tone="warning">{{ kpis.subscriptions_expiring_soon }} ينتهي قريباً</BaseBadge>
                </div>
              </div>
            </BaseCard>

            <!-- 2. Wallet Liquidity -->
            <BaseCard interactive class="space-y-3 border-indigo-500/20 dark:border-indigo-500/25">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-[var(--text-secondary)]">السيولة وأرصدة المحافظ</span>
                <span class="w-8 h-8 rounded-xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                  <Wallet class="w-4 h-4" aria-hidden="true" />
                </span>
              </div>
              <div class="flex items-baseline gap-1.5" dir="ltr">
                <span class="text-2xl sm:text-3xl font-black font-mono tabular-nums text-[var(--text-primary)]">{{ formatMoney(kpis.total_wallet_deposits_egp) }}</span>
                <span class="text-xs font-semibold text-[var(--text-muted)]">EGP</span>
              </div>
              <div class="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]">
                <span class="font-mono" dir="ltr">محجوز: {{ formatMoney(kpis.total_wallet_balance_egp) }}</span>
                <span class="font-mono text-indigo-600 dark:text-indigo-300" dir="ltr">30d: {{ formatMoney(kpis.wallet_deposits_30d_egp) }}</span>
              </div>
            </BaseCard>

            <!-- 3. AI Economics -->
            <BaseCard interactive class="space-y-3 border-purple-500/20 dark:border-purple-500/25">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-[var(--text-secondary)]">اقتصاديات الذكاء (AI)</span>
                <span class="w-8 h-8 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                  <Sparkles class="w-4 h-4" aria-hidden="true" />
                </span>
              </div>
              <div class="flex items-baseline justify-between gap-2">
                <div class="flex items-baseline gap-1.5" dir="ltr">
                  <span class="text-2xl sm:text-3xl font-black font-mono tabular-nums text-purple-700 dark:text-purple-300">{{ formatMoney(kpis.ai_profit_egp) }}</span>
                  <span class="text-xs font-semibold text-[var(--text-muted)]">EGP صافي</span>
                </div>
                <BaseBadge tone="purple">{{ kpis.ai_margin_pct }}%</BaseBadge>
              </div>
              <div class="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-[var(--border-subtle)] text-xs text-[var(--text-secondary)] font-mono" dir="ltr">
                <span>Rev: {{ formatMoney(kpis.ai_revenue_egp) }}</span>
                <span>Cost: {{ formatMoney(kpis.ai_raw_cost_egp) }}</span>
                <span>{{ formatCompact(kpis.ai_calls_count) }} calls</span>
              </div>
            </BaseCard>

            <!-- 4. Platform Scale & Commerce -->
            <BaseCard interactive class="space-y-3 border-sky-500/20 dark:border-sky-500/25">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-[var(--text-secondary)]">حجم المنصة والتجارة</span>
                <span class="w-8 h-8 rounded-xl bg-sky-500/10 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                  <TrendingUp class="w-4 h-4" aria-hidden="true" />
                </span>
              </div>
              <div class="flex items-baseline justify-between gap-2">
                <div class="flex items-baseline gap-1.5">
                  <span class="text-2xl sm:text-3xl font-black font-mono tabular-nums text-[var(--text-primary)]">{{ formatCompact(kpis.total_users) }}</span>
                  <span class="text-xs font-semibold text-[var(--text-muted)]">تاجر • {{ formatCompact(kpis.total_businesses) }} متجر</span>
                </div>
                <BaseBadge v-if="kpis.new_users_7d > 0" tone="sky">+{{ kpis.new_users_7d }} / 7d</BaseBadge>
              </div>
              <div class="flex flex-wrap items-center justify-between gap-2 pt-2.5 border-t border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]">
                <span>{{ formatCompact(kpis.total_team_members) }} موظف</span>
                <span class="font-mono text-emerald-600 dark:text-emerald-400" dir="ltr">GMV: {{ formatMoney(kpis.orders_revenue_egp) }}</span>
              </div>
            </BaseCard>
          </div>

          <!-- ANALYTICS CHARTS ROW -->
          <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <!-- 14-day Trend Chart -->
            <BaseCard class="xl:col-span-8 space-y-4">
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                  <h2 class="text-base font-bold text-[var(--text-primary)]">نبض المنصة (آخر 14 يوماً)</h2>
                  <p class="text-xs text-[var(--text-secondary)] mt-0.5">حركة الرسائل، الإيرادات المدفوعة، تسجيل التجار، وعائد الذكاء الاصطناعي</p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-for="m in [
                      { id: 'messages', label: 'الرسائل' },
                      { id: 'revenue_egp', label: 'الإيرادات' },
                      { id: 'users', label: 'التسجيلات' },
                      { id: 'ai_revenue_egp', label: 'عائد AI' },
                    ]"
                    :key="m.id"
                    type="button"
                    @click="activeTrendMetric = m.id"
                    class="min-h-[34px] px-3 py-1 rounded-lg text-xs font-semibold border transition cursor-pointer"
                    :class="activeTrendMetric === m.id
                      ? 'bg-[var(--accent-primary)] text-white border-[var(--accent-primary)]'
                      : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
                  >
                    {{ m.label }}
                  </button>
                </div>
              </div>

              <div class="h-64 w-full">
                <Line :data="lineChartData" :options="lineChartOptions" />
              </div>

              <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-3 border-t border-[var(--border-subtle)] text-xs">
                <div>
                  <span class="text-[var(--text-muted)] block">رسائل اليوم</span>
                  <strong class="font-mono text-sm text-[var(--text-primary)]">{{ formatCompact(kpis.messages_today) }}</strong>
                </div>
                <div>
                  <span class="text-[var(--text-muted)] block">إجمالي الرسائل</span>
                  <strong class="font-mono text-sm text-[var(--text-primary)]">{{ formatCompact(kpis.total_messages) }}</strong>
                </div>
                <div>
                  <span class="text-[var(--text-muted)] block">جهات الاتصال</span>
                  <strong class="font-mono text-sm text-[var(--text-primary)]">{{ formatCompact(kpis.total_contacts) }}</strong>
                </div>
                <div>
                  <span class="text-[var(--text-muted)] block">تصعيد بشري معلق</span>
                  <strong class="font-mono text-sm" :class="kpis.escalated_conversations > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                    {{ formatCompact(kpis.escalated_conversations) }}
                  </strong>
                </div>
              </div>
            </BaseCard>

            <!-- Distribution Doughnut -->
            <BaseCard class="xl:col-span-4 space-y-4 flex flex-col justify-between">
              <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-bold text-[var(--text-primary)]">التوزيع</h2>
                <div class="flex gap-1 p-1 rounded-lg bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                  <button
                    type="button"
                    @click="activeDistMode = 'plans'"
                    class="px-2.5 py-1 rounded-md text-xs font-semibold transition cursor-pointer"
                    :class="activeDistMode === 'plans' ? 'bg-[var(--bg-surface)] text-[var(--text-primary)] shadow-xs' : 'text-[var(--text-secondary)]'"
                  >
                    الباقات
                  </button>
                  <button
                    type="button"
                    @click="activeDistMode = 'channels'"
                    class="px-2.5 py-1 rounded-md text-xs font-semibold transition cursor-pointer"
                    :class="activeDistMode === 'channels' ? 'bg-[var(--bg-surface)] text-[var(--text-primary)] shadow-xs' : 'text-[var(--text-secondary)]'"
                  >
                    القنوات
                  </button>
                </div>
              </div>

              <div class="relative h-44 w-full">
                <Doughnut :data="doughnutData" :options="doughnutOptions" />
                <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                  <span class="text-2xl font-black font-mono text-[var(--text-primary)]">{{ formatCompact(distTotal) }}</span>
                  <span class="text-[11px] text-[var(--text-muted)]">{{ activeDistMode === 'plans' ? 'اشتراك نشط' : 'قناة متصلة' }}</span>
                </div>
              </div>

              <div class="space-y-2 pt-2 border-t border-[var(--border-subtle)]">
                <div v-for="item in distItems" :key="item.label" class="flex items-center justify-between gap-2 text-xs">
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: item.color }" aria-hidden="true"></span>
                    <span class="text-[var(--text-secondary)] truncate">{{ item.label }}</span>
                  </div>
                  <span class="font-mono font-bold text-[var(--text-primary)]">{{ formatCompact(item.value) }}</span>
                </div>
              </div>
            </BaseCard>
          </div>

          <!-- 5-TAB EXECUTIVE COMMAND CENTER -->
          <BaseCard class="space-y-5">
            <AdminTabsBar v-model="activeTab" :tabs="overviewTabs" />

            <!-- TAB 1: FINANCE & WALLETS -->
            <div v-if="activeTab === 'finance'" class="space-y-5">
              <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                  <div class="text-xs text-[var(--text-secondary)]">مدفوعات آخر 30 يوم</div>
                  <div class="text-lg font-black font-mono mt-1" dir="ltr">{{ formatMoney(kpis.paid_transactions_30d_egp) }} EGP</div>
                </div>
                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                  <div class="text-xs text-[var(--text-secondary)]">رصيد AI مجاني لدى التجار</div>
                  <div class="text-lg font-black font-mono mt-1 text-purple-600 dark:text-purple-300" dir="ltr">{{ formatMoney(kpis.total_free_ai_balance_egp) }} EGP</div>
                </div>
                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                  <div class="text-xs text-[var(--text-secondary)]">إجمالي استهلاك التوكنات</div>
                  <div class="text-lg font-black font-mono mt-1">{{ formatCompact(kpis.ai_tokens_total) }}</div>
                </div>
                <div class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)]">
                  <div class="text-xs text-[var(--text-secondary)]">متوسط الإيراد للمشترك (ARPU)</div>
                  <div class="text-lg font-black font-mono mt-1 text-emerald-600 dark:text-emerald-400" dir="ltr">
                    {{ formatMoney(kpis.subscriptions_active > 0 ? kpis.mrr_egp / kpis.subscriptions_active : 0) }} EGP
                  </div>
                </div>
              </div>

              <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div class="space-y-3">
                  <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[var(--text-primary)]">مساهمة الباقات في MRR</h3>
                    <router-link :to="{ name: 'admin.finance' }" class="text-xs font-semibold text-[var(--accent-primary)] inline-flex items-center gap-1 hover:underline">
                      <span>إدارة الباقات</span><ArrowUpLeft class="w-3.5 h-3.5" aria-hidden="true" />
                    </router-link>
                  </div>
                  <EmptyState v-if="plansBreakdown.length === 0" title="لا توجد باقات" />
                  <div v-else class="overflow-x-auto rounded-xl border border-[var(--border-subtle)]">
                    <table class="w-full text-xs text-start">
                      <thead class="bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                        <tr>
                          <th class="py-2.5 px-3 text-start">الباقة</th>
                          <th class="py-2.5 px-3 text-center">المشتركين</th>
                          <th class="py-2.5 px-3 text-end">المساهمة</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-[var(--border-subtle)]">
                        <tr v-for="p in plansBreakdown" :key="p.id">
                          <td class="py-2.5 px-3 font-semibold text-[var(--text-primary)]">
                            {{ p.name }}
                            <BaseBadge v-if="!p.is_active" tone="neutral" class="ms-1">معطلة</BaseBadge>
                          </td>
                          <td class="py-2.5 px-3 text-center font-mono">{{ p.active_subscribers_count }}</td>
                          <td class="py-2.5 px-3 text-end font-mono font-bold text-emerald-600 dark:text-emerald-400" dir="ltr">{{ formatMoney(p.mrr_contribution_egp) }} EGP</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>

                <div class="space-y-3">
                  <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[var(--text-primary)]">آخر المعاملات المالية</h3>
                    <router-link :to="{ name: 'admin.finance' }" class="text-xs font-semibold text-[var(--accent-primary)] inline-flex items-center gap-1 hover:underline">
                      <span>عرض الكل</span><ArrowUpLeft class="w-3.5 h-3.5" aria-hidden="true" />
                    </router-link>
                  </div>
                  <EmptyState v-if="recentTransactions.length === 0" title="لا توجد معاملات بعد" />
                  <div v-else class="divide-y divide-[var(--border-subtle)] rounded-xl border border-[var(--border-subtle)] px-3">
                    <div v-for="tx in recentTransactions" :key="tx.id" class="py-2.5 flex items-center justify-between gap-3 text-xs">
                      <div class="min-w-0">
                        <div class="font-semibold text-[var(--text-primary)] truncate">{{ tx.user?.name || 'مستخدم' }}</div>
                        <div class="text-[var(--text-muted)] font-mono truncate" dir="ltr">{{ tx.fawry_reference_number || tx.reference_number }}</div>
                      </div>
                      <div class="text-end shrink-0">
                        <div class="font-mono font-bold text-[var(--text-primary)]" dir="ltr">{{ formatMoney(tx.amount) }} EGP</div>
                        <BaseBadge :tone="tx.status === 'paid' ? 'success' : tx.status === 'failed' ? 'danger' : 'warning'">{{ tx.status }}</BaseBadge>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div v-if="pendingTopups.length > 0" class="space-y-2.5">
                <h3 class="text-sm font-bold text-amber-700 dark:text-amber-300">طلبات الشحن اليدوي المعلقة</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                  <div v-for="req in pendingTopups" :key="req.id" class="p-3.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/25 border border-amber-200 dark:border-amber-500/30 flex items-center justify-between gap-3 text-xs">
                    <div class="min-w-0">
                      <div class="font-bold text-[var(--text-primary)] truncate">{{ req.user?.name }}</div>
                      <div class="text-[var(--text-secondary)] font-mono" dir="ltr">{{ req.method }} • {{ req.sender_reference }}</div>
                    </div>
                    <strong class="font-mono text-amber-700 dark:text-amber-300 shrink-0" dir="ltr">{{ formatMoney(req.amount_egp) }}</strong>
                  </div>
                </div>
              </div>
            </div>

            <!-- TAB 2: USERS & SUBSCRIPTIONS -->
            <div v-else-if="activeTab === 'users'" class="space-y-4">
              <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)]"><span class="text-[var(--text-muted)] block">النشطون</span><strong class="text-lg font-mono text-emerald-600 dark:text-emerald-400">{{ kpis.active_users }}</strong></div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)]"><span class="text-[var(--text-muted)] block">الموقوفون</span><strong class="text-lg font-mono text-rose-600 dark:text-rose-400">{{ kpis.suspended_users }}</strong></div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)]"><span class="text-[var(--text-muted)] block">جدد اليوم</span><strong class="text-lg font-mono">{{ kpis.new_users_today }}</strong></div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)]"><span class="text-[var(--text-muted)] block">جدد 30 يوم</span><strong class="text-lg font-mono">{{ kpis.new_users_30d }}</strong></div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)]"><span class="text-[var(--text-muted)] block">اشتراكات تجريبية</span><strong class="text-lg font-mono text-sky-600 dark:text-sky-400">{{ kpis.subscriptions_trial }}</strong></div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)]"><span class="text-[var(--text-muted)] block">اشتراكات مجمدة</span><strong class="text-lg font-mono text-amber-600 dark:text-amber-400">{{ kpis.subscriptions_frozen }}</strong></div>
              </div>

              <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold">أحدث التجار المسجلين</h3>
                <router-link :to="{ name: 'admin.tenants' }" class="text-xs font-semibold text-[var(--accent-primary)] inline-flex items-center gap-1 hover:underline">
                  <span>إدارة المستخدمين</span><ArrowUpLeft class="w-3.5 h-3.5" aria-hidden="true" />
                </router-link>
              </div>

              <EmptyState v-if="recentUsers.length === 0" title="لا يوجد تجار مسجلون بعد" />
              <div v-else class="overflow-x-auto rounded-xl border border-[var(--border-subtle)]">
                <table class="w-full text-xs sm:text-sm text-start">
                  <thead class="bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs">
                    <tr>
                      <th class="py-3 px-3 text-start">التاجر</th>
                      <th class="py-3 px-3 text-center">الباقة</th>
                      <th class="py-3 px-3 text-center">المحفظة</th>
                      <th class="py-3 px-3 text-center">المتاجر</th>
                      <th class="py-3 px-3 text-center">الحالة</th>
                      <th class="py-3 px-3 text-end">تاريخ التسجيل</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="u in recentUsers" :key="u.id" class="hover:bg-[var(--bg-elevated)]/50">
                      <td class="py-3 px-3">
                        <div class="font-semibold text-[var(--text-primary)]">{{ u.name }}</div>
                        <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ u.email }}</div>
                      </td>
                      <td class="py-3 px-3 text-center">
                        <BaseBadge v-if="u.active_subscription?.plan" tone="warning">{{ u.active_subscription.plan.name }}</BaseBadge>
                        <span v-else class="text-xs text-[var(--text-muted)]">بدون</span>
                      </td>
                      <td class="py-3 px-3 text-center font-mono text-xs font-bold text-indigo-700 dark:text-indigo-300" dir="ltr">{{ formatMoney(u.wallet_balance) }} EGP</td>
                      <td class="py-3 px-3 text-center font-mono">{{ u.businesses_count || 0 }}</td>
                      <td class="py-3 px-3 text-center"><BaseBadge :tone="u.is_suspended ? 'danger' : 'success'">{{ u.is_suspended ? 'موقوف' : 'نشط' }}</BaseBadge></td>
                      <td class="py-3 px-3 text-end font-mono text-xs text-[var(--text-muted)]">{{ u.created_at ? new Date(u.created_at).toLocaleDateString('ar-EG') : '—' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- TAB 3: STORES & COMMERCE -->
            <div v-else-if="activeTab === 'stores'" class="space-y-4">
              <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 text-xs">
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between">
                  <div><span class="text-[var(--text-muted)] block">المنتجات</span><strong class="text-lg font-mono">{{ formatCompact(kpis.total_products) }}</strong></div>
                  <Package class="w-5 h-5 text-indigo-500 opacity-80" aria-hidden="true" />
                </div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between">
                  <div><span class="text-[var(--text-muted)] block">الطلبات</span><strong class="text-lg font-mono">{{ formatCompact(kpis.total_orders) }}</strong></div>
                  <ShoppingBag class="w-5 h-5 text-amber-500 opacity-80" aria-hidden="true" />
                </div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between">
                  <div><span class="text-[var(--text-muted)] block">متاجر نشطة / موقوفة</span><strong class="text-lg font-mono"><span class="text-emerald-600 dark:text-emerald-400">{{ kpis.active_businesses }}</span> / <span class="text-rose-600 dark:text-rose-400">{{ kpis.suspended_businesses }}</span></strong></div>
                  <Store class="w-5 h-5 text-emerald-500 opacity-80" aria-hidden="true" />
                </div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between">
                  <div><span class="text-[var(--text-muted)] block">المحادثات</span><strong class="text-lg font-mono">{{ formatCompact(kpis.total_conversations) }}</strong></div>
                  <MessageSquare class="w-5 h-5 text-sky-500 opacity-80" aria-hidden="true" />
                </div>
                <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between col-span-2 sm:col-span-1">
                  <div><span class="text-[var(--text-muted)] block">متاجر جديدة (7 أيام)</span><strong class="text-lg font-mono text-indigo-600 dark:text-indigo-400">+{{ kpis.new_businesses_7d }}</strong></div>
                  <TrendingUp class="w-5 h-5 text-purple-500 opacity-80" aria-hidden="true" />
                </div>
              </div>

              <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold">أحدث المتاجر المسجلة</h3>
                <router-link :to="{ name: 'admin.tenants', query: { tab: 'businesses' } }" class="text-xs font-semibold text-[var(--accent-primary)] inline-flex items-center gap-1 hover:underline">
                  <span>إدارة المتاجر</span><ArrowUpLeft class="w-3.5 h-3.5" aria-hidden="true" />
                </router-link>
              </div>

              <EmptyState v-if="recentBusinesses.length === 0" title="لا توجد متاجر مسجلة بعد" />
              <div v-else class="overflow-x-auto rounded-xl border border-[var(--border-subtle)]">
                <table class="w-full text-xs sm:text-sm text-start">
                  <thead class="bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-b border-[var(--border-subtle)] text-xs">
                    <tr>
                      <th class="py-3 px-3 text-start">المتجر</th>
                      <th class="py-3 px-3 text-start">المالك</th>
                      <th class="py-3 px-3 text-center">القنوات</th>
                      <th class="py-3 px-3 text-center">العملاء / المحادثات</th>
                      <th class="py-3 px-3 text-center">الطلبات / المنتجات</th>
                      <th class="py-3 px-3 text-end">إجراء</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="b in recentBusinesses" :key="b.id" class="hover:bg-[var(--bg-elevated)]/50">
                      <td class="py-3 px-3">
                        <div class="flex items-center gap-2">
                          <span class="font-semibold text-[var(--text-primary)]">{{ b.name }}</span>
                          <BaseBadge v-if="b.is_suspended" tone="danger">موقوف</BaseBadge>
                        </div>
                      </td>
                      <td class="py-3 px-3">
                        <div class="text-xs text-[var(--text-primary)]">{{ b.user?.name }}</div>
                        <div class="text-[11px] font-mono text-[var(--text-muted)]" dir="ltr">{{ b.user?.email }}</div>
                      </td>
                      <td class="py-3 px-3 text-center">
                        <div class="inline-flex gap-1 font-mono text-[10px]" dir="ltr">
                          <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold">WA</span>
                          <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-500/15 text-sky-700 dark:text-sky-300 font-bold">TG</span>
                          <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold">FB</span>
                          <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-500/15 text-pink-700 dark:text-pink-300 font-bold">IG</span>
                          <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 font-bold">TT</span>
                        </div>
                      </td>
                      <td class="py-3 px-3 text-center font-mono text-xs">{{ b.contacts_count || 0 }} / {{ b.conversations_count || 0 }}</td>
                      <td class="py-3 px-3 text-center font-mono text-xs">{{ b.orders_count || 0 }} / {{ b.products_count || 0 }}</td>
                      <td class="py-3 px-3 text-end">
                        <BaseButton size="sm" :loading="impersonatingId === b.id" @click="impersonateBusiness(b.id)">
                          <LogIn class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                          <span>دخول</span>
                        </BaseButton>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- TAB 4: INFRASTRUCTURE & CHANNELS -->
            <div v-else-if="activeTab === 'infra'" class="space-y-5">
              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold">واتساب (Baileys)</span>
                    <span class="w-2.5 h-2.5 rounded-full" :class="health.node_baileys ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500'" aria-hidden="true"></span>
                  </div>
                  <div class="text-sm font-bold" :class="health.node_baileys ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">
                    {{ health.node_baileys ? 'متصل ويعمل' : 'غير متاح' }}
                  </div>
                  <div class="text-xs text-[var(--text-secondary)] font-mono">جلسات حية: {{ health.live_sessions_count || 0 }}</div>
                </div>

                <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold">Reverb WS</span>
                    <span class="w-2.5 h-2.5 rounded-full" :class="health.reverb_websockets ? 'bg-emerald-500' : 'bg-amber-500'" aria-hidden="true"></span>
                  </div>
                  <div class="text-sm font-bold" :class="health.reverb_websockets ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                    {{ health.reverb_websockets ? 'نشط' : 'غير متصل' }}
                  </div>
                  <div class="text-xs text-[var(--text-secondary)] font-mono" dir="ltr">Port: {{ health.reverb_port || 8080 }}</div>
                </div>

                <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold">Horizon / Queue</span>
                    <span class="w-2.5 h-2.5 rounded-full" :class="health.queue_worker ? 'bg-emerald-500' : 'bg-amber-500'" aria-hidden="true"></span>
                  </div>
                  <div class="text-sm font-bold" :class="health.queue_worker ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                    {{ health.queue_worker ? 'يعمل بكفاءة' : 'خامل' }}
                  </div>
                  <div class="text-xs text-[var(--text-secondary)] font-mono">معلقة: {{ health.pending_jobs || 0 }}</div>
                </div>

                <div class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-1.5">
                  <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold">حالة المهام الفاشلة</span>
                    <AlertTriangle v-if="(health.failed_jobs || 0) > 0" class="w-4 h-4 text-rose-500" aria-hidden="true" />
                    <CheckCircle2 v-else class="w-4 h-4 text-emerald-500" aria-hidden="true" />
                  </div>
                  <div class="text-sm font-bold" :class="(health.failed_jobs || 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                    {{ (health.failed_jobs || 0) > 0 ? `${health.failed_jobs} مهمة فاشلة` : 'سليم — لا توجد أعطال' }}
                  </div>
                  <div class="text-xs text-[var(--text-secondary)] font-mono">failed_jobs: {{ health.failed_jobs || 0 }}</div>
                </div>
              </div>

              <div class="space-y-3">
                <div class="flex items-center justify-between">
                  <h3 class="text-sm font-bold flex items-center gap-2"><Radio class="w-4 h-4 text-emerald-500" aria-hidden="true" /><span>القنوات المتصلة ({{ channels.total }})</span></h3>
                  <router-link :to="{ name: 'admin.operations' }" class="text-xs font-semibold text-[var(--accent-primary)] inline-flex items-center gap-1 hover:underline">
                    <span>إدارة العمليات والخوادم</span><ArrowUpLeft class="w-3.5 h-3.5" aria-hidden="true" />
                  </router-link>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3">
                  <div v-for="ch in channelBars" :key="ch.key" class="p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
                    <div class="flex items-center justify-between text-xs">
                      <span class="font-semibold text-[var(--text-primary)]">{{ ch.label }}</span>
                      <span class="font-mono font-bold">{{ ch.value }}</span>
                    </div>
                    <div class="h-1.5 rounded-full bg-[var(--bg-surface)] overflow-hidden">
                      <div class="h-full rounded-full transition-all" :class="ch.color" :style="{ width: ch.pct + '%' }"></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- TAB 5: AUDIT LOGS -->
            <div v-else class="space-y-3">
              <div class="flex justify-end">
                <router-link :to="{ name: 'admin.security' }" class="text-xs font-semibold text-[var(--accent-primary)] inline-flex items-center gap-1 hover:underline">
                  <span>عرض السجل الكامل</span><ArrowUpLeft class="w-3.5 h-3.5" aria-hidden="true" />
                </router-link>
              </div>
              <EmptyState v-if="recentAuditLogs.length === 0" title="لا توجد عمليات مسجلة بعد" />
              <div v-else class="overflow-x-auto rounded-xl border border-[var(--border-subtle)]">
                <table class="w-full text-xs text-start">
                  <thead class="bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                    <tr>
                      <th class="py-2.5 px-3 text-start">العملية</th>
                      <th class="py-2.5 px-3 text-start">الملخص</th>
                      <th class="py-2.5 px-3 text-start">المشرف</th>
                      <th class="py-2.5 px-3 text-center">IP</th>
                      <th class="py-2.5 px-3 text-end">الوقت</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[var(--border-subtle)]">
                    <tr v-for="log in recentAuditLogs" :key="log.id">
                      <td class="py-2.5 px-3 font-mono font-semibold text-indigo-700 dark:text-indigo-300" dir="ltr">{{ log.action }}</td>
                      <td class="py-2.5 px-3 text-[var(--text-primary)]">{{ log.summary }}</td>
                      <td class="py-2.5 px-3 text-[var(--text-secondary)]">{{ log.admin?.name || 'Admin' }}</td>
                      <td class="py-2.5 px-3 text-center font-mono text-[var(--text-muted)]" dir="ltr">{{ log.ip_address || '—' }}</td>
                      <td class="py-2.5 px-3 text-end font-mono text-[var(--text-muted)]">{{ log.created_at ? new Date(log.created_at).toLocaleString('ar-EG') : '' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </BaseCard>
        </template>
      </div>
    </AdminLayout>
  </ion-page>
</template>

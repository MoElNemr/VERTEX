<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { IonPage, IonRefresher, IonRefresherContent, onIonViewWillEnter } from '@ionic/vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import {
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Download,
  Link2,
  MessageSquare,
  Search,
  ShoppingBag,
  Truck,
  X,
  XCircle,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const loading = ref(true);
const orders = ref([]);
const business = ref({ name: 'المتجر', order_webhook_url: '' });
const stats = ref({ total: 0, pending: 0, confirmed: 0, shipped: 0, delivered: 0, cancelled: 0 });
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const canManageSettings = ref(false);

const searchQuery = ref('');
const statusFilter = ref('all');
const platformFilter = ref('all');
const dateFrom = ref('');
const dateTo = ref('');
const busyOrderId = ref(null);
const isExporting = ref(false);
let searchTimeout = null;

const showWebhookModal = ref(false);
const savingWebhook = ref(false);
const webhookError = ref('');
const webhookForm = reactive({
  order_webhook_url: '',
});

const isReadOnly = computed(() => authStore.isReadOnly);

const statusCards = computed(() => [
  {
    id: 'all',
    label: 'إجمالي الطلبات',
    count: stats.value.total || 0,
    labelClass: 'text-[var(--text-secondary)]',
    countClass: 'text-[var(--text-primary)]',
    activeClass: 'ring-2 ring-[var(--accent-soft)] border-[var(--accent-primary)]',
  },
  {
    id: 'pending',
    label: 'قيد الانتظار',
    count: stats.value.pending || 0,
    labelClass: 'text-amber-700 dark:text-amber-300',
    countClass: 'text-amber-600 dark:text-amber-400',
    activeClass: 'ring-2 ring-amber-500/30 border-amber-500',
  },
  {
    id: 'confirmed',
    label: 'مؤكد',
    count: stats.value.confirmed || 0,
    labelClass: 'text-indigo-700 dark:text-indigo-300',
    countClass: 'text-[var(--accent-primary)]',
    activeClass: 'ring-2 ring-[var(--accent-soft)] border-[var(--accent-primary)]',
  },
  {
    id: 'shipped',
    label: 'تم الشحن',
    count: stats.value.shipped || 0,
    labelClass: 'text-sky-700 dark:text-sky-300',
    countClass: 'text-sky-600 dark:text-sky-400',
    activeClass: 'ring-2 ring-sky-500/30 border-sky-500',
  },
  {
    id: 'delivered',
    label: 'تم التسليم',
    count: stats.value.delivered || 0,
    labelClass: 'text-emerald-700 dark:text-emerald-300',
    countClass: 'text-emerald-600 dark:text-emerald-400',
    activeClass: 'ring-2 ring-emerald-500/30 border-emerald-500',
  },
  {
    id: 'cancelled',
    label: 'ملغي',
    count: stats.value.cancelled || 0,
    labelClass: 'text-rose-700 dark:text-rose-300',
    countClass: 'text-rose-600 dark:text-rose-400',
    activeClass: 'ring-2 ring-rose-500/30 border-rose-500',
  },
]);

const platformOptions = [
  { id: 'all', label: 'كل المنصات' },
  { id: 'whatsapp', label: 'واتساب' },
  { id: 'facebook', label: 'فيسبوك' },
  { id: 'instagram', label: 'إنستجرام' },
  { id: 'telegram', label: 'تيليجرام' },
  { id: 'tiktok', label: 'تيك توك' },
];

const statusLabelMap = {
  pending: 'معلق',
  confirmed: 'مؤكد',
  shipped: 'تم الشحن',
  delivered: 'تم التسليم',
  cancelled: 'ملغي',
};

const statusVariantMap = {
  pending: 'warning',
  confirmed: 'primary',
  shipped: 'info',
  delivered: 'success',
  cancelled: 'danger',
};

const platformLabelMap = {
  whatsapp: 'واتساب',
  facebook: 'فيسبوك',
  instagram: 'إنستجرام',
  telegram: 'تيليجرام',
  tiktok: 'تيك توك',
};

function formatPrice(amount, currency = 'EGP') {
  const numeric = Number(amount || 0);
  const formatted = Number.isFinite(numeric)
    ? numeric.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    : '0.00';
  return `${formatted} ${currency || 'EGP'}`;
}

function formatDate(dateStr) {
  if (!dateStr) return '—';
  try {
    return new Date(dateStr).toLocaleDateString('ar-EG', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    });
  } catch {
    return dateStr;
  }
}

function summarizeItems(items) {
  if (!Array.isArray(items) || items.length === 0) return '—';
  return items
    .map((item) => `${item?.name || 'منتج'} × ${item?.quantity || 1}`)
    .join('، ');
}

function buildFilterParams(extra = {}) {
  const params = { ...extra };
  if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
  if (statusFilter.value !== 'all') params.status = statusFilter.value;
  if (platformFilter.value !== 'all') params.platform = platformFilter.value;
  if (dateFrom.value) params.date_from = dateFrom.value;
  if (dateTo.value) params.date_to = dateTo.value;
  return params;
}

async function fetchOrders(pageNum = 1) {
  loading.value = true;
  try {
    const { data } = await api.get('/orders', {
      params: buildFilterParams({ page: pageNum }),
    });
    orders.value = data.data || [];
    business.value = data.business || authStore.currentBusiness || { name: 'المتجر', order_webhook_url: '' };
    stats.value = data.stats || { total: 0, pending: 0, confirmed: 0, shipped: 0, delivered: 0, cancelled: 0 };
    canManageSettings.value = Boolean(data.can_manage_settings);

    const m = data.meta || {};
    meta.value = {
      current_page: Number(m.current_page || 1),
      last_page: Number(m.last_page || 1),
      total: Number(m.total || orders.value.length),
    };

    document.title = `الطلبات - ${business.value.name}`;
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل الطلبات.', 'error');
  } finally {
    loading.value = false;
  }
}

async function handleRefresh(event) {
  try {
    await fetchOrders(1);
  } finally {
    event?.target?.complete?.();
  }
}

function onSearchInput() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchOrders(1);
  }, 350);
}

function clearSearch() {
  searchQuery.value = '';
  fetchOrders(1);
}

function setStatusFilter(status) {
  statusFilter.value = status;
  fetchOrders(1);
}

async function updateOrderStatus(order, newStatus) {
  if (isReadOnly.value || busyOrderId.value || !order || order.status === newStatus) return;
  busyOrderId.value = order.id;
  try {
    const { data } = await api.patch(`/orders/${order.id}/status`, { status: newStatus });
    const updated = data?.data?.order;
    if (updated) {
      const idx = orders.value.findIndex((o) => o.id === order.id);
      if (idx !== -1) {
        orders.value.splice(idx, 1, updated);
      }
    }
    showToast(data?.message || 'تم تحديث حالة الطلب.', 'success');
    await fetchOrders(meta.value.current_page);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحديث حالة الطلب.', 'error');
  } finally {
    busyOrderId.value = null;
  }
}

async function exportCsv() {
  if (isExporting.value) return;
  isExporting.value = true;
  try {
    const response = await api.get('/orders/export', {
      params: buildFilterParams(),
      responseType: 'blob',
    });
    const url = window.URL.createObjectURL(new Blob([response.data], { type: 'text/csv;charset=utf-8;' }));
    const link = document.createElement('a');
    link.href = url;
    link.setAttribute('download', `orders-${business.value.id || 'store'}-${new Date().toISOString().slice(0, 10)}.csv`);
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(url);
    showToast('تم تصدير ملف الطلبات بنجاح.', 'success');
  } catch {
    showToast('تعذر تصدير ملف CSV.', 'error');
  } finally {
    isExporting.value = false;
  }
}

function openWebhookSettings() {
  webhookForm.order_webhook_url = business.value?.order_webhook_url || '';
  webhookError.value = '';
  showWebhookModal.value = true;
}

async function saveWebhookSettings() {
  if (savingWebhook.value || isReadOnly.value) return;
  savingWebhook.value = true;
  webhookError.value = '';
  try {
    const { data } = await api.patch('/orders/webhook-settings', {
      order_webhook_url: webhookForm.order_webhook_url.trim() || null,
    });
    business.value.order_webhook_url = data?.data?.order_webhook_url || '';
    showWebhookModal.value = false;
    showToast(data?.message || 'تم حفظ إعدادات Webhook.', 'success');
  } catch (err) {
    const errs = err?.response?.data?.errors?.order_webhook_url;
    webhookError.value = Array.isArray(errs) ? errs[0] : (err?.response?.data?.message || 'رابط غير صالح.');
  } finally {
    savingWebhook.value = false;
  }
}

function handleBusinessSwitched() {
  fetchOrders(1);
}

onMounted(() => {
  fetchOrders(1);
});

onIonViewWillEnter(() => {
  fetchOrders(meta.value.current_page || 1);
});

onUnmounted(() => {
  clearTimeout(searchTimeout);
});
</script>

<template>
  <ion-page>
    <AppShellLayout :scrollable-ion-content="true" @business-switched="handleBusinessSwitched">
      <template #header>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <h1 class="text-lg sm:text-xl font-extrabold text-[var(--text-primary)] flex items-center gap-2">
              <ShoppingBag class="w-5 h-5 text-[var(--accent-primary)] shrink-0" aria-hidden="true" />
              <span>الطلبات الملتقطة</span>
            </h1>
            <p class="text-xs sm:text-sm text-[var(--text-secondary)] mt-0.5">
              متابعة وتأكيد الطلبات الملتقطة تلقائياً من المحادثات عبر الذكاء الاصطناعي.
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <BaseButton
              v-if="canManageSettings && !isReadOnly"
              variant="secondary"
              size="sm"
              @click="openWebhookSettings"
            >
              <Link2 class="w-4 h-4" aria-hidden="true" />
              <span>Webhook التأكيد</span>
            </BaseButton>

            <BaseButton
              variant="primary"
              size="sm"
              :loading="isExporting"
              @click="exportCsv"
            >
              <Download class="w-4 h-4" aria-hidden="true" />
              <span>تصدير CSV</span>
            </BaseButton>
          </div>
        </div>
      </template>

      <template #refresher>
        <ion-refresher slot="fixed" @ionRefresh="handleRefresh">
          <ion-refresher-content />
        </ion-refresher>
      </template>

      <div class="max-w-7xl mx-auto px-4 py-5 sm:px-6 lg:px-8 space-y-5 pb-24 md:pb-8">
        <!-- Interactive Status Stats Strip (Single filter control) -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
          <button
            v-for="card in statusCards"
            :key="card.id"
            type="button"
            @click="setStatusFilter(card.id)"
            class="text-start bg-[var(--bg-surface)] border rounded-2xl p-4 cursor-pointer transition shadow-[var(--shadow-card)]"
            :class="statusFilter === card.id ? card.activeClass : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
          >
            <p class="text-xs font-semibold" :class="card.labelClass">{{ card.label }}</p>
            <p class="text-2xl font-black font-mono mt-1" :class="card.countClass">{{ card.count }}</p>
          </button>
        </div>

        <!-- Filters -->
        <BaseCard class="p-4">
          <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="relative">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute top-1/2 -translate-y-1/2 start-3 pointer-events-none" aria-hidden="true" />
              <TextInput
                v-model="searchQuery"
                type="text"
                placeholder="بحث بالاسم أو الهاتف..."
                class="w-full ps-9 pe-8"
                @input="onSearchInput"
              />
              <button
                v-if="searchQuery"
                type="button"
                @click="clearSearch"
                class="absolute top-1/2 -translate-y-1/2 end-2.5 text-[var(--text-muted)] hover:text-[var(--text-primary)] cursor-pointer"
                aria-label="مسح البحث"
              >
                <X class="w-4 h-4" aria-hidden="true" />
              </button>
            </div>

            <BaseSelect
              v-model="platformFilter"
              @update:model-value="fetchOrders(1)"
            >
              <option v-for="p in platformOptions" :key="p.id" :value="p.id">
                {{ p.label }}
              </option>
            </BaseSelect>

            <TextInput
              v-model="dateFrom"
              type="date"
              aria-label="من تاريخ"
              @change="fetchOrders(1)"
            />

            <TextInput
              v-model="dateTo"
              type="date"
              aria-label="إلى تاريخ"
              @change="fetchOrders(1)"
            />
          </div>
        </BaseCard>

        <!-- Loading State -->
        <SkeletonLoader v-if="loading" :rows="5" />

        <!-- Empty State -->
        <EmptyState
          v-else-if="orders.length === 0"
          :icon="ShoppingBag"
          title="لا توجد طلبات مطابقة"
          description="عندما يقوم المساعد الذكي بالتقاط طلب جديد من المحادثات سيظهر هنا فوراً."
        />

        <!-- Orders List -->
        <template v-else>
          <!-- Desktop Table -->
          <BaseCard class="hidden md:block overflow-hidden">
            <div class="overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="bg-[var(--bg-elevated)] border-b border-[var(--border-subtle)] text-xs text-[var(--text-secondary)]">
                  <tr>
                    <th class="px-4 py-3 font-semibold text-start">#</th>
                    <th class="px-4 py-3 font-semibold text-start">العميل</th>
                    <th class="px-4 py-3 font-semibold text-start">المنتجات</th>
                    <th class="px-4 py-3 font-semibold text-start">الإجمالي</th>
                    <th class="px-4 py-3 font-semibold text-start">المنصة</th>
                    <th class="px-4 py-3 font-semibold text-start">الحالة</th>
                    <th class="px-4 py-3 font-semibold text-start">التاريخ</th>
                    <th class="px-4 py-3 font-semibold text-end">إجراءات</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="order in orders" :key="order.id" class="hover:bg-[var(--bg-elevated)]/50 transition">
                    <td class="px-4 py-3 font-mono text-xs text-[var(--text-muted)]">#{{ order.id }}</td>
                    <td class="px-4 py-3">
                      <div class="font-bold text-[var(--text-primary)]">{{ order.customer_name }}</div>
                      <div class="text-xs text-[var(--text-secondary)] font-mono" dir="ltr">{{ order.customer_phone || '—' }}</div>
                      <div v-if="order.governorate || order.address" class="text-xs text-[var(--text-muted)] truncate max-w-[220px]">
                        {{ [order.governorate, order.address].filter(Boolean).join(' - ') }}
                      </div>
                    </td>
                    <td class="px-4 py-3 text-xs text-[var(--text-secondary)] max-w-[240px]">
                      {{ summarizeItems(order.items) }}
                    </td>
                    <td class="px-4 py-3 font-bold text-[var(--text-primary)] whitespace-nowrap" dir="ltr">
                      {{ formatPrice(order.total_amount, order.currency) }}
                    </td>
                    <td class="px-4 py-3 text-xs text-[var(--text-secondary)]">
                      {{ platformLabelMap[order.source_platform] || order.source_platform || '—' }}
                    </td>
                    <td class="px-4 py-3">
                      <BaseBadge :variant="statusVariantMap[order.status] || 'default'">
                        {{ statusLabelMap[order.status] || order.status }}
                      </BaseBadge>
                    </td>
                    <td class="px-4 py-3 text-xs text-[var(--text-muted)] whitespace-nowrap">
                      {{ formatDate(order.created_at) }}
                    </td>
                    <td class="px-4 py-3">
                      <div class="flex items-center justify-end gap-1.5">
                        <button
                          v-if="order.status === 'pending' && !isReadOnly"
                          type="button"
                          :disabled="busyOrderId === order.id"
                          @click="updateOrderStatus(order, 'confirmed')"
                          title="تأكيد الطلب"
                          class="min-h-[36px] px-2.5 py-1 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                        >
                          <CheckCircle2 class="w-3.5 h-3.5" aria-hidden="true" />
                          <span>تأكيد</span>
                        </button>
                        <button
                          v-if="order.status === 'confirmed' && !isReadOnly"
                          type="button"
                          :disabled="busyOrderId === order.id"
                          @click="updateOrderStatus(order, 'shipped')"
                          title="شحن الطلب"
                          class="min-h-[36px] px-2.5 py-1 rounded-lg text-xs font-semibold bg-sky-600 hover:bg-sky-700 text-white inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                        >
                          <Truck class="w-3.5 h-3.5" aria-hidden="true" />
                          <span>شحن</span>
                        </button>
                        <select
                          v-if="!isReadOnly"
                          :value="order.status"
                          :disabled="busyOrderId === order.id"
                          @change="updateOrderStatus(order, $event.target.value)"
                          aria-label="تغيير حالة الطلب"
                          class="min-h-[36px] text-xs rounded-lg border border-[var(--border-subtle)] bg-[var(--bg-surface)] text-[var(--text-primary)] px-2 py-1"
                        >
                          <option v-for="p in statusPills.slice(1)" :key="p.id" :value="p.id">
                            {{ p.label }}
                          </option>
                        </select>
                        <router-link
                          v-if="order.conversation_id"
                          :to="{ name: 'inbox.index', query: { conversation_id: order.conversation_id } }"
                          title="فتح المحادثة"
                          class="min-w-[36px] min-h-[36px] rounded-lg border border-[var(--border-subtle)] flex items-center justify-center text-[var(--text-secondary)] hover:text-[var(--accent-primary)] hover:bg-[var(--bg-elevated)]"
                        >
                          <MessageSquare class="w-4 h-4" aria-hidden="true" />
                        </router-link>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BaseCard>

          <!-- Mobile Cards -->
          <div class="md:hidden space-y-3">
            <BaseCard v-for="order in orders" :key="order.id" class="p-4 space-y-3">
              <div class="flex items-start justify-between gap-2">
                <div>
                  <span class="font-mono text-xs text-[var(--text-muted)]">#{{ order.id }}</span>
                  <h3 class="font-bold text-[var(--text-primary)]">{{ order.customer_name }}</h3>
                  <p class="text-xs font-mono text-[var(--text-secondary)]" dir="ltr">{{ order.customer_phone || '—' }}</p>
                </div>
                <BaseBadge :variant="statusVariantMap[order.status] || 'default'">
                  {{ statusLabelMap[order.status] || order.status }}
                </BaseBadge>
              </div>

              <div class="text-xs text-[var(--text-secondary)] space-y-1">
                <p><strong class="text-[var(--text-primary)]">المنتجات:</strong> {{ summarizeItems(order.items) }}</p>
                <p v-if="order.governorate || order.address">
                  <strong class="text-[var(--text-primary)]">العنوان:</strong>
                  {{ [order.governorate, order.address].filter(Boolean).join(' - ') }}
                </p>
              </div>

              <div class="flex items-center justify-between pt-2 border-t border-[var(--border-subtle)]">
                <span class="font-black text-sm text-[var(--text-primary)]" dir="ltr">
                  {{ formatPrice(order.total_amount, order.currency) }}
                </span>
                <span class="text-xs text-[var(--text-muted)]">
                  {{ platformLabelMap[order.source_platform] || order.source_platform || '—' }} · {{ formatDate(order.created_at) }}
                </span>
              </div>

              <div v-if="!isReadOnly" class="flex flex-wrap items-center gap-2">
                <BaseButton
                  v-if="order.status === 'pending'"
                  variant="primary"
                  size="sm"
                  class="flex-1"
                  :loading="busyOrderId === order.id"
                  @click="updateOrderStatus(order, 'confirmed')"
                >
                  <CheckCircle2 class="w-4 h-4" aria-hidden="true" />
                  <span>تأكيد</span>
                </BaseButton>
                <BaseButton
                  v-if="order.status === 'pending'"
                  variant="danger"
                  size="sm"
                  class="flex-1"
                  :disabled="busyOrderId === order.id"
                  @click="updateOrderStatus(order, 'cancelled')"
                >
                  <XCircle class="w-4 h-4" aria-hidden="true" />
                  <span>إلغاء</span>
                </BaseButton>
                <router-link
                  v-if="order.conversation_id"
                  :to="{ name: 'inbox.index', query: { conversation_id: order.conversation_id } }"
                  class="min-h-[40px] px-3 rounded-xl border border-[var(--border-subtle)] inline-flex items-center gap-1.5 text-xs font-semibold text-[var(--text-primary)]"
                >
                  <MessageSquare class="w-4 h-4" aria-hidden="true" />
                  <span>المحادثة</span>
                </router-link>
              </div>
            </BaseCard>
          </div>

          <!-- Pagination -->
          <div v-if="meta.last_page > 1" class="flex items-center justify-between gap-3 pt-2">
            <p class="text-xs text-[var(--text-secondary)]">
              صفحة {{ meta.current_page }} من {{ meta.last_page }} (إجمالي {{ meta.total }} طلب)
            </p>
            <div class="flex items-center gap-2">
              <BaseButton
                variant="secondary"
                size="sm"
                :disabled="meta.current_page <= 1"
                @click="fetchOrders(meta.current_page - 1)"
              >
                <ChevronRight class="w-4 h-4" aria-hidden="true" />
                <span>السابق</span>
              </BaseButton>
              <BaseButton
                variant="secondary"
                size="sm"
                :disabled="meta.current_page >= meta.last_page"
                @click="fetchOrders(meta.current_page + 1)"
              >
                <span>التالي</span>
                <ChevronLeft class="w-4 h-4" aria-hidden="true" />
              </BaseButton>
            </div>
          </div>
        </template>
      </div>

      <!-- Webhook Settings Modal -->
      <BaseModal :show="showWebhookModal" title="إعدادات Webhook لتأكيد الطلبات" @close="showWebhookModal = false">
        <form class="space-y-4" @submit.prevent="saveWebhookSettings">
          <div>
            <InputLabel for="order_webhook_url" value="رابط Webhook (اختياري)" />
            <TextInput
              id="order_webhook_url"
              v-model="webhookForm.order_webhook_url"
              type="url"
              dir="ltr"
              placeholder="https://example.com/webhooks/orders"
              class="mt-1.5 w-full"
            />
            <p class="text-xs text-[var(--text-muted)] mt-1.5">
              عند تحويل أي طلب إلى حالة «مؤكد»، سيتم إرسال بياناته بصيغة JSON (POST) إلى هذا الرابط.
            </p>
            <InputError :message="webhookError" class="mt-1" />
          </div>

          <div class="flex items-center justify-end gap-2 pt-2">
            <BaseButton type="button" variant="secondary" @click="showWebhookModal = false">إلغاء</BaseButton>
            <BaseButton type="submit" variant="primary" :loading="savingWebhook">حفظ الإعدادات</BaseButton>
          </div>
        </form>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>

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
import { showConfirm, showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import {
  AlertTriangle,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Edit2,
  Image as ImageIcon,
  Package,
  PackageCheck,
  PackageX,
  Plus,
  Search,
  Sparkles,
  Trash2,
  X,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const loading = ref(true);
const products = ref([]);
const business = ref({ name: 'المتجر' });
const stats = ref({ total: 0, active: 0, inactive: 0, out_of_stock: 0 });
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
const canManage = ref(false);

const searchQuery = ref('');
const statusFilter = ref('all');
let searchTimeout = null;

const showModal = ref(false);
const modalMode = ref('create');
const editingProduct = ref(null);
const processing = ref(false);
const busyProductId = ref(null);
const formErrors = ref({});

const form = reactive({
  name: '',
  sku: '',
  price: '',
  currency: 'EGP',
  stock_quantity: 0,
  sizes_text: '',
  colors_text: '',
  description: '',
  image_url: '',
  is_active: true,
});

const canWrite = computed(() => canManage.value && !authStore.isReadOnly);

function firstError(key) {
  const err = formErrors.value?.[key];
  return Array.isArray(err) ? err[0] : err || '';
}

function formatPrice(price, currency = 'EGP') {
  const numeric = Number(price || 0);
  const formatted = Number.isFinite(numeric)
    ? numeric.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    : '0.00';
  return `${formatted} ${currency || 'EGP'}`;
}

function formatVariantList(value) {
  if (Array.isArray(value)) return value.join(', ');
  if (typeof value === 'string') return value;
  return '';
}

function parseList(text) {
  return String(text || '')
    .split(/[,،]/)
    .map((item) => item.trim())
    .filter(Boolean);
}

async function fetchProducts(pageNum = 1) {
  loading.value = true;
  try {
    const params = {
      page: pageNum,
      search: searchQuery.value.trim() || undefined,
    };

    if (statusFilter.value === 'active') {
      params.is_active = '1';
    } else if (statusFilter.value === 'inactive') {
      params.is_active = '0';
    }

    const { data } = await api.get('/products', { params });
    products.value = data.data || [];
    business.value = data.business || authStore.currentBusiness || { name: 'المتجر' };
    stats.value = data.stats || { total: 0, active: 0, inactive: 0, out_of_stock: 0 };
    canManage.value = Boolean(data.can_manage);

    const m = data.meta || {};
    meta.value = {
      current_page: Number(m.current_page || 1),
      last_page: Number(m.last_page || 1),
      total: Number(m.total || products.value.length),
    };

    document.title = `كتالوج المنتجات - ${business.value.name}`;
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تحميل كتالوج المنتجات.', 'error');
  } finally {
    loading.value = false;
  }
}

async function handleRefresh(event) {
  try {
    await fetchProducts(1);
  } finally {
    event?.target?.complete?.();
  }
}

function onSearchInput() {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchProducts(1);
  }, 350);
}

function clearSearch() {
  searchQuery.value = '';
  fetchProducts(1);
}

function setStatusFilter(status) {
  statusFilter.value = status;
  fetchProducts(1);
}

function resetForm() {
  form.name = '';
  form.sku = '';
  form.price = '';
  form.currency = 'EGP';
  form.stock_quantity = 0;
  form.sizes_text = '';
  form.colors_text = '';
  form.description = '';
  form.image_url = '';
  form.is_active = true;
  formErrors.value = {};
}

function openCreateModal() {
  if (!canWrite.value) return;
  modalMode.value = 'create';
  editingProduct.value = null;
  resetForm();
  showModal.value = true;
}

function openEditModal(product) {
  if (!canWrite.value) return;
  modalMode.value = 'edit';
  editingProduct.value = product;
  form.name = product.name || '';
  form.sku = product.sku || '';
  form.price = product.price ?? '';
  form.currency = product.currency || 'EGP';
  form.stock_quantity = Number(product.stock_quantity ?? 0);
  form.sizes_text = formatVariantList(product.variants?.sizes);
  form.colors_text = formatVariantList(product.variants?.colors);
  form.description = product.description || '';
  form.image_url = product.image_url || '';
  form.is_active = Boolean(product.is_active);
  formErrors.value = {};
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  formErrors.value = {};
}

async function submitForm() {
  if (!canWrite.value || processing.value) return;

  processing.value = true;
  formErrors.value = {};

  const sizes = parseList(form.sizes_text);
  const colors = parseList(form.colors_text);
  const variants = {};
  if (sizes.length > 0) variants.sizes = sizes;
  if (colors.length > 0) variants.colors = colors;

  const payload = {
    name: form.name.trim(),
    sku: form.sku.trim() || null,
    price: form.price === '' ? null : Number(form.price),
    currency: form.currency || 'EGP',
    stock_quantity: Number(form.stock_quantity || 0),
    variants: Object.keys(variants).length > 0 ? variants : null,
    description: form.description.trim() || null,
    image_url: form.image_url.trim() || null,
    is_active: Boolean(form.is_active),
  };

  try {
    if (modalMode.value === 'edit' && editingProduct.value) {
      const { data } = await api.put(`/products/${editingProduct.value.id}`, payload);
      showToast(data.message || 'تم تحديث المنتج بنجاح.', 'success');
    } else {
      const { data } = await api.post('/products', payload);
      showToast(data.message || 'تمت إضافة المنتج بنجاح.', 'success');
    }

    closeModal();
    await fetchProducts(meta.value.current_page);
  } catch (err) {
    if (err?.response?.status === 422 && err?.response?.data?.errors) {
      formErrors.value = err.response.data.errors;
    } else {
      showToast(err?.response?.data?.message || 'حدث خطأ أثناء حفظ المنتج.', 'error');
    }
  } finally {
    processing.value = false;
  }
}

async function toggleProductActive(product) {
  if (!canWrite.value || busyProductId.value) return;
  busyProductId.value = product.id;
  try {
    const { data } = await api.patch(`/products/${product.id}/toggle-active`);
    showToast(data.message || 'تم تحديث حالة المنتج.', 'success');
    await fetchProducts(meta.value.current_page);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر تغيير حالة المنتج.', 'error');
  } finally {
    busyProductId.value = null;
  }
}

async function deleteProduct(product) {
  if (!canWrite.value || busyProductId.value) return;

  const confirmed = await showConfirm({
    header: 'حذف المنتج',
    message: `هل أنت متأكد من حذف المنتج "${product.name}" من الكتالوج؟`,
    confirmText: 'حذف المنتج',
    cancelText: 'إلغاء',
    destructive: true,
  });

  if (!confirmed) return;

  busyProductId.value = product.id;
  try {
    const { data } = await api.delete(`/products/${product.id}`);
    showToast(data.message || 'تم حذف المنتج بنجاح.', 'success');
    const targetPage = products.value.length === 1 && meta.value.current_page > 1
      ? meta.value.current_page - 1
      : meta.value.current_page;
    await fetchProducts(targetPage);
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر حذف المنتج.', 'error');
  } finally {
    busyProductId.value = null;
  }
}

onIonViewWillEnter(() => {
  document.title = `كتالوج المنتجات - ${business.value.name || 'Vertex'}`;
});

onMounted(() => {
  document.title = 'كتالوج المنتجات - Vertex';
  fetchProducts(1);
});

onUnmounted(() => {
  clearTimeout(searchTimeout);
});
</script>

<template>
  <ion-page>
    <AppShellLayout scrollable-ion-content @business-switched="() => fetchProducts(1)">
      <template #refresher>
        <ion-refresher slot="fixed" @ionRefresh="handleRefresh">
          <ion-refresher-content pulling-text="اسحب للتحديث..." refreshing-spinner="crescent" />
        </ion-refresher>
      </template>

      <!-- Hero Section -->
      <div class="border-b border-[var(--border-subtle)] bg-[var(--bg-surface)]/80 backdrop-blur-md">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8">
          <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="space-y-1.5">
              <BaseBadge tone="primary">
                <Sparkles class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                <span>مرتبط مباشرة بالمساعد الذكي (AI)</span>
              </BaseBadge>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight flex flex-wrap items-center gap-3">
                <span>كتالوج المنتجات</span>
                <BaseBadge tone="neutral">{{ stats.total }} منتج</BaseBadge>
              </h1>
              <p class="text-sm text-[var(--text-secondary)] max-w-2xl leading-relaxed">
                أدر منتجاتك وأسعارك والمخزون بدقة. يقرأ الذكاء الاصطناعي المنتجات النشطة المتوفرة في المخزون فقط للرد على العملاء دون تخمين.
              </p>
            </div>

            <div class="w-full md:w-auto">
              <BaseButton
                v-if="canManage"
                class="w-full md:w-auto"
                :disabled="authStore.isReadOnly"
                @click="openCreateModal"
              >
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة منتج</span>
              </BaseButton>
              <BaseBadge v-else tone="neutral">وضع القراءة فقط</BaseBadge>
            </div>
          </div>

          <!-- KPI Stats -->
          <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mt-6">
            <button
              type="button"
              @click="setStatusFilter('all')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="statusFilter === 'all' ? 'ring-2 ring-[var(--accent-soft)] border-[var(--accent-primary)]' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-[var(--text-secondary)]">إجمالي المنتجات</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.total }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-[var(--accent-primary)] border border-indigo-200 dark:border-indigo-500/30 shrink-0">
                <Package class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>

            <button
              type="button"
              @click="setStatusFilter('active')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="statusFilter === 'active' ? 'ring-2 ring-emerald-500/30 border-emerald-500' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-emerald-700 dark:text-emerald-300">نشط</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.active }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30 shrink-0">
                <PackageCheck class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>

            <button
              type="button"
              @click="setStatusFilter('inactive')"
              class="min-h-[84px] text-start bg-[var(--bg-surface)] border rounded-2xl p-4 flex items-center justify-between gap-3 cursor-pointer transition shadow-[var(--shadow-card)]"
              :class="statusFilter === 'inactive' ? 'ring-2 ring-slate-500/30 border-slate-500' : 'border-[var(--border-subtle)] hover:border-[var(--border-strong)]'"
            >
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-[var(--text-secondary)]">متوقف</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.inactive }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-slate-100 dark:bg-slate-500/15 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-500/30 shrink-0">
                <PackageX class="w-5 h-5" aria-hidden="true" />
              </div>
            </button>

            <div class="min-h-[84px] text-start bg-[var(--bg-surface)] border border-[var(--border-subtle)] rounded-2xl p-4 flex items-center justify-between gap-3 shadow-[var(--shadow-card)]">
              <div class="space-y-1 min-w-0">
                <span class="block text-xs font-semibold text-amber-800 dark:text-amber-300">نفد المخزون</span>
                <span class="block text-2xl font-black text-[var(--text-primary)] font-mono">{{ stats.out_of_stock }}</span>
              </div>
              <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 shrink-0">
                <AlertTriangle class="w-5 h-5" aria-hidden="true" />
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Main Content -->
      <div class="py-6 sm:py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 w-full">
        <!-- Search & Filters -->
        <BaseCard class="space-y-3">
          <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="relative flex-1">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                type="search"
                v-model="searchQuery"
                @input="onSearchInput"
                placeholder="ابحث باسم المنتج أو رمز SKU..."
                aria-label="بحث في المنتجات"
                class="w-full min-h-[44px] ps-10 pe-12 py-2.5 bg-[var(--bg-input)] border border-[var(--border-strong)] rounded-xl text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] transition"
              />
              <button
                v-if="searchQuery"
                type="button"
                @click="clearSearch"
                aria-label="مسح البحث"
                class="absolute end-0.5 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl text-[var(--text-secondary)] hover:text-[var(--text-primary)] cursor-pointer"
              >
                <X class="w-4 h-4" aria-hidden="true" />
              </button>
            </div>

            <div class="flex items-center gap-2 overflow-x-auto pb-0.5 text-sm">
              <button
                type="button"
                @click="setStatusFilter('all')"
                class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
                :class="statusFilter === 'all' ? 'bg-[var(--accent-primary)] text-white border-transparent' : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
              >
                الكل ({{ stats.total }})
              </button>
              <button
                type="button"
                @click="setStatusFilter('active')"
                class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
                :class="statusFilter === 'active' ? 'bg-emerald-600 text-white border-transparent' : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
              >
                نشط ({{ stats.active }})
              </button>
              <button
                type="button"
                @click="setStatusFilter('inactive')"
                class="min-h-[44px] px-3.5 py-2 rounded-xl font-semibold transition cursor-pointer shrink-0 border"
                :class="statusFilter === 'inactive' ? 'bg-slate-600 text-white border-transparent' : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)] hover:text-[var(--text-primary)]'"
              >
                متوقف ({{ stats.inactive }})
              </button>
            </div>
          </div>
        </BaseCard>

        <!-- Loading -->
        <SkeletonLoader v-if="loading && products.length === 0" :rows="4" />

        <!-- Empty -->
        <EmptyState
          v-else-if="products.length === 0"
          title="لا توجد منتجات مطابقة"
          description="أضف منتجاتك لتظهر هنا ويعتمد عليها المساعد الذكي في الردود والأسعار."
        >
          <template #icon>
            <Package class="w-6 h-6" aria-hidden="true" />
          </template>
          <template v-if="canManage" #action>
            <BaseButton :disabled="authStore.isReadOnly" @click="openCreateModal">
              <Plus class="w-4 h-4" aria-hidden="true" />
              <span>إضافة أول منتج</span>
            </BaseButton>
          </template>
        </EmptyState>

        <template v-else>
          <!-- Mobile Cards -->
          <div class="grid grid-cols-1 gap-4 md:hidden">
            <BaseCard
              v-for="product in products"
              :key="product.id"
              class="space-y-4"
              :class="!product.is_active ? 'opacity-85 border-slate-300 dark:border-slate-600/50' : ''"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                  <div class="w-14 h-14 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] overflow-hidden flex items-center justify-center shrink-0">
                    <img
                      v-if="product.image_url"
                      :src="product.image_url"
                      :alt="product.name"
                      class="w-full h-full object-cover"
                    />
                    <ImageIcon v-else class="w-5 h-5 text-[var(--text-muted)]" aria-hidden="true" />
                  </div>
                  <div class="min-w-0">
                    <h2 class="text-sm font-bold text-[var(--text-primary)] truncate">{{ product.name }}</h2>
                    <p v-if="product.sku" class="text-xs font-mono text-[var(--text-muted)] mt-0.5" dir="ltr">{{ product.sku }}</p>
                    <p class="text-sm font-extrabold text-[var(--accent-primary)] font-mono mt-1" dir="ltr">
                      {{ formatPrice(product.price, product.currency) }}
                    </p>
                  </div>
                </div>

                <button
                  type="button"
                  :disabled="!canWrite || busyProductId === product.id"
                  @click="toggleProductActive(product)"
                  class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed shrink-0"
                  :class="product.is_active
                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                    : 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-500/15 dark:text-slate-300 dark:border-slate-500/30'"
                >
                  <span class="w-2 h-2 rounded-full" :class="product.is_active ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                  <span>{{ product.is_active ? 'نشط' : 'متوقف' }}</span>
                </button>
              </div>

              <div class="flex flex-wrap items-center gap-2 text-xs">
                <BaseBadge :tone="product.stock_quantity > 0 ? 'neutral' : 'warning'">
                  المخزون: {{ product.stock_quantity }}
                </BaseBadge>
                <BaseBadge v-if="product.variants?.sizes?.length" tone="neutral">
                  المقاسات: {{ product.variants.sizes.join(' / ') }}
                </BaseBadge>
                <BaseBadge v-if="product.variants?.colors?.length" tone="neutral">
                  الألوان: {{ product.variants.colors.join(' / ') }}
                </BaseBadge>
              </div>

              <div v-if="canManage" class="pt-3 border-t border-[var(--border-subtle)] flex items-center gap-2">
                <BaseButton
                  variant="secondary"
                  class="flex-1"
                  :disabled="!canWrite"
                  @click="openEditModal(product)"
                >
                  <Edit2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>تعديل</span>
                </BaseButton>
                <BaseButton
                  variant="danger"
                  :disabled="!canWrite || busyProductId === product.id"
                  @click="deleteProduct(product)"
                >
                  <Trash2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>حذف</span>
                </BaseButton>
              </div>
            </BaseCard>
          </div>

          <!-- Desktop Table -->
          <BaseCard class="hidden md:block p-0 overflow-hidden">
            <div class="overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="bg-[var(--bg-elevated)] border-b border-[var(--border-subtle)] text-xs font-semibold text-[var(--text-secondary)]">
                  <tr>
                    <th class="px-5 py-3.5 text-start">المنتج</th>
                    <th class="px-4 py-3.5 text-start">SKU</th>
                    <th class="px-4 py-3.5 text-start">السعر</th>
                    <th class="px-4 py-3.5 text-start">المخزون</th>
                    <th class="px-4 py-3.5 text-start">الخيارات</th>
                    <th class="px-4 py-3.5 text-start">الحالة</th>
                    <th v-if="canManage" class="px-5 py-3.5 text-end">إجراءات</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr
                    v-for="product in products"
                    :key="product.id"
                    class="hover:bg-[var(--bg-elevated)]/60 transition"
                  >
                    <td class="px-5 py-3.5">
                      <div class="flex items-center gap-3 min-w-[200px]">
                        <div class="w-11 h-11 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] overflow-hidden flex items-center justify-center shrink-0">
                          <img
                            v-if="product.image_url"
                            :src="product.image_url"
                            :alt="product.name"
                            class="w-full h-full object-cover"
                          />
                          <ImageIcon v-else class="w-4 h-4 text-[var(--text-muted)]" aria-hidden="true" />
                        </div>
                        <div class="min-w-0">
                          <div class="font-bold text-[var(--text-primary)] truncate max-w-[240px]">{{ product.name }}</div>
                          <div v-if="product.description" class="text-xs text-[var(--text-muted)] truncate max-w-[240px]">
                            {{ product.description }}
                          </div>
                        </div>
                      </div>
                    </td>
                    <td class="px-4 py-3.5 font-mono text-xs text-[var(--text-secondary)]" dir="ltr">
                      {{ product.sku || '—' }}
                    </td>
                    <td class="px-4 py-3.5 font-mono font-bold text-[var(--text-primary)] whitespace-nowrap" dir="ltr">
                      {{ formatPrice(product.price, product.currency) }}
                    </td>
                    <td class="px-4 py-3.5">
                      <BaseBadge :tone="product.stock_quantity > 0 ? 'neutral' : 'warning'">
                        {{ product.stock_quantity > 0 ? product.stock_quantity : 'نفد (0)' }}
                      </BaseBadge>
                    </td>
                    <td class="px-4 py-3.5 text-xs text-[var(--text-secondary)] max-w-[220px]">
                      <div v-if="product.variants?.sizes?.length" class="truncate">
                        مقاسات: {{ product.variants.sizes.join('، ') }}
                      </div>
                      <div v-if="product.variants?.colors?.length" class="truncate">
                        ألوان: {{ product.variants.colors.join('، ') }}
                      </div>
                      <span v-if="!product.variants?.sizes?.length && !product.variants?.colors?.length">—</span>
                    </td>
                    <td class="px-4 py-3.5">
                      <button
                        type="button"
                        :disabled="!canWrite || busyProductId === product.id"
                        @click="toggleProductActive(product)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold border transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
                        :class="product.is_active
                          ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                          : 'bg-slate-100 text-slate-600 border-slate-200 hover:bg-slate-200 dark:bg-slate-500/15 dark:text-slate-300 dark:border-slate-500/30'"
                      >
                        <span class="w-2 h-2 rounded-full" :class="product.is_active ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                        <span>{{ product.is_active ? 'نشط' : 'متوقف' }}</span>
                      </button>
                    </td>
                    <td v-if="canManage" class="px-5 py-3.5">
                      <div class="flex items-center justify-end gap-2">
                        <BaseButton
                          variant="secondary"
                          size="sm"
                          :disabled="!canWrite"
                          @click="openEditModal(product)"
                          title="تعديل"
                        >
                          <Edit2 class="w-4 h-4" aria-hidden="true" />
                        </BaseButton>
                        <BaseButton
                          variant="danger"
                          size="sm"
                          :disabled="!canWrite || busyProductId === product.id"
                          @click="deleteProduct(product)"
                          title="حذف"
                        >
                          <Trash2 class="w-4 h-4" aria-hidden="true" />
                        </BaseButton>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BaseCard>

          <!-- Pagination -->
          <div v-if="meta.last_page > 1" class="flex items-center justify-between gap-3 pt-2">
            <span class="text-xs text-[var(--text-secondary)]">
              صفحة {{ meta.current_page }} من {{ meta.last_page }} ({{ meta.total }} منتج)
            </span>
            <div class="flex items-center gap-2">
              <BaseButton
                variant="secondary"
                size="sm"
                :disabled="meta.current_page <= 1 || loading"
                @click="fetchProducts(meta.current_page - 1)"
              >
                <ChevronRight class="w-4 h-4" aria-hidden="true" />
                <span>السابق</span>
              </BaseButton>
              <BaseButton
                variant="secondary"
                size="sm"
                :disabled="meta.current_page >= meta.last_page || loading"
                @click="fetchProducts(meta.current_page + 1)"
              >
                <span>التالي</span>
                <ChevronLeft class="w-4 h-4" aria-hidden="true" />
              </BaseButton>
            </div>
          </div>
        </template>
      </div>

      <!-- Create / Edit Modal -->
      <BaseModal :show="showModal" max-width="lg" @close="closeModal">
        <template #header>
          <div class="flex items-center gap-3 min-w-0">
            <div class="p-2.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-[var(--accent-primary)] border border-indigo-200 dark:border-indigo-500/30 shrink-0">
              <Package class="w-5 h-5" aria-hidden="true" />
            </div>
            <div class="min-w-0">
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)] truncate">
                {{ modalMode === 'create' ? 'إضافة منتج جديد' : 'تعديل بيانات المنتج' }}
              </h2>
              <p class="text-xs text-[var(--text-secondary)] truncate mt-0.5">
                أدخل تفاصيل المنتج بدقة ليعتمد عليها المساعد الذكي في ردوده
              </p>
            </div>
          </div>
        </template>

        <form id="product-form" @submit.prevent="submitForm" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="product-name" value="اسم المنتج *" class="mb-1.5" />
              <TextInput
                id="product-name"
                v-model="form.name"
                type="text"
                placeholder="مثال: هودي أوفر سايز"
                :invalid="Boolean(firstError('name'))"
                required
              />
              <InputError :message="firstError('name')" class="mt-1.5" />
            </div>

            <div>
              <InputLabel for="product-sku" value="رمز المنتج (SKU)" class="mb-1.5" />
              <TextInput
                id="product-sku"
                v-model="form.sku"
                type="text"
                dir="ltr"
                class="text-start"
                placeholder="SKU-1001"
                :invalid="Boolean(firstError('sku'))"
              />
              <InputError :message="firstError('sku')" class="mt-1.5" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
              <InputLabel for="product-price" value="السعر *" class="mb-1.5" />
              <TextInput
                id="product-price"
                v-model="form.price"
                type="number"
                step="0.01"
                min="0"
                dir="ltr"
                class="text-start"
                placeholder="450.00"
                :invalid="Boolean(firstError('price'))"
                required
              />
              <InputError :message="firstError('price')" class="mt-1.5" />
            </div>

            <div>
              <InputLabel for="product-currency" value="العملة" class="mb-1.5" />
              <BaseSelect id="product-currency" v-model="form.currency">
                <option value="EGP">EGP - جنيه مصري</option>
                <option value="SAR">SAR - ريال سعودي</option>
                <option value="AED">AED - درهم إماراتي</option>
                <option value="USD">USD - دولار أمريكي</option>
              </BaseSelect>
              <InputError :message="firstError('currency')" class="mt-1.5" />
            </div>

            <div>
              <InputLabel for="product-stock" value="الكمية بالمخزون" class="mb-1.5" />
              <TextInput
                id="product-stock"
                v-model.number="form.stock_quantity"
                type="number"
                min="0"
                step="1"
                dir="ltr"
                class="text-start"
                :invalid="Boolean(firstError('stock_quantity'))"
              />
              <InputError :message="firstError('stock_quantity')" class="mt-1.5" />
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <InputLabel for="product-sizes" value="المقاسات (مفصولة بفاصلة)" class="mb-1.5" />
              <TextInput
                id="product-sizes"
                v-model="form.sizes_text"
                type="text"
                placeholder="S, M, L, XL"
              />
            </div>

            <div>
              <InputLabel for="product-colors" value="الألوان (مفصولة بفاصلة)" class="mb-1.5" />
              <TextInput
                id="product-colors"
                v-model="form.colors_text"
                type="text"
                placeholder="أسود، أبيض، كحلي"
              />
            </div>
          </div>

          <div>
            <InputLabel for="product-image-url" value="رابط صورة المنتج" class="mb-1.5" />
            <TextInput
              id="product-image-url"
              v-model="form.image_url"
              type="url"
              dir="ltr"
              class="text-start"
              placeholder="https://example.com/product.jpg"
              :invalid="Boolean(firstError('image_url'))"
            />
            <InputError :message="firstError('image_url')" class="mt-1.5" />
          </div>

          <div>
            <InputLabel for="product-description" value="وصف المنتج" class="mb-1.5" />
            <textarea
              id="product-description"
              v-model="form.description"
              rows="3"
              placeholder="الخامة، تفاصيل العناية، أو أي ملاحظات إضافية..."
              class="w-full px-3.5 py-2.5 bg-[var(--bg-input)] border border-[var(--border-strong)] rounded-xl text-sm text-[var(--text-primary)] placeholder:text-[var(--text-muted)] focus:outline-none focus:border-[var(--accent-primary)] focus:ring-2 focus:ring-[var(--accent-soft)] transition"
            ></textarea>
            <InputError :message="firstError('description')" class="mt-1.5" />
          </div>

          <label class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] cursor-pointer min-h-[56px]">
            <div class="space-y-0.5">
              <span class="text-sm font-bold text-[var(--text-primary)] flex items-center gap-2">
                <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true" />
                تفعيل المنتج في الكتالوج
              </span>
              <p class="text-xs text-[var(--text-secondary)]">المنتجات النشطة ذات المخزون الأكبر من 0 فقط هي التي تظهر للمساعد الذكي</p>
            </div>
            <input
              type="checkbox"
              v-model="form.is_active"
              class="rounded bg-[var(--bg-input)] border-[var(--border-strong)] text-indigo-600 focus:ring-[var(--accent-soft)] w-5 h-5 shrink-0 cursor-pointer"
            />
          </label>
        </form>

        <template #footer>
          <div class="flex items-center justify-end gap-3">
            <BaseButton variant="ghost" @click="closeModal">إلغاء</BaseButton>
            <BaseButton type="submit" form="product-form" :loading="processing">
              <CheckCircle2 v-if="!processing" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>{{ processing ? 'جاري الحفظ...' : (modalMode === 'create' ? 'إضافة المنتج' : 'حفظ التغييرات') }}</span>
            </BaseButton>
          </div>
        </template>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>

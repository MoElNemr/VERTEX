<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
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
import { showToast, showConfirm } from '@/services/notifications';
import { CreditCard, Plus, Pencil, Trash2, Clock, Package, Search } from 'lucide-vue-next';

const activeTab = ref('plans');
const loading = ref(true);
const savingModal = ref(false);

const financeTabs = computed(() => [
  { id: 'plans', label: 'الباقات', icon: CreditCard, badge: plans.value.length },
  { id: 'addons', label: 'الإضافات', icon: Package, badge: addonPacks.value.length },
  { id: 'topups', label: 'طلبات الشحن', icon: Clock, badge: pendingTopupsCount.value },
  { id: 'transactions', label: 'المعاملات', icon: CreditCard, badge: transactions.value.total || 0 },
]);

const plans = ref([]);
const addonPacks = ref([]);
const topupRequests = ref([]);
const pendingTopupsCount = ref(0);
const transactions = ref({ data: [], current_page: 1, last_page: 1, total: 0 });

const topupFilterStatus = ref('');
const txSearch = ref('');
const txStatus = ref('');
const txPage = ref(1);
let txTimer = null;

// Plan Modal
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

// Addon Modal
const addonModalOpen = ref(false);
const addonModalMode = ref('create');
const editingAddon = ref(null);
const addonForm = reactive({
  name: '',
  slug: '',
  type: 'ai_quota',
  quantity: 100,
  price: 50,
  is_active: true,
});

// Top-Up Review Modal
const topupReviewModalOpen = ref(false);
const activeTopup = ref(null);
const topupReceiptUrl = ref('');
const loadingReceipt = ref(false);
const topupAdminNotes = ref('');
const reviewingTopup = ref(false);

const nullableInt = (val) => {
  if (val === '' || val === null || val === undefined) return null;
  const n = Number(val);
  return Number.isNaN(n) ? null : n;
};

const fetchFinance = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/admin/finance', {
      params: {
        tx_page: txPage.value,
        search: txSearch.value.trim() || undefined,
        status: txStatus.value || undefined,
        topup_status: topupFilterStatus.value || undefined,
      },
    });
    const payload = data?.data || {};
    plans.value = payload.plans || [];
    addonPacks.value = payload.addonPacks || [];
    topupRequests.value = payload.topupRequests || [];
    pendingTopupsCount.value = Number(payload.pendingTopupsCount || 0);
    transactions.value = payload.paymentTransactions || { data: [], current_page: 1, last_page: 1, total: 0 };
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل البيانات المالية.', 'error');
  } finally {
    loading.value = false;
  }
};

const onTxSearch = () => {
  clearTimeout(txTimer);
  txTimer = setTimeout(() => {
    txPage.value = 1;
    fetchFinance();
  }, 350);
};

// Plan CRUD
const openCreatePlan = () => {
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
  planModalOpen.value = true;
};

const openEditPlan = (p) => {
  planModalMode.value = 'edit';
  editingPlan.value = p;
  Object.assign(planForm, {
    name: p.name,
    type: p.type,
    description: p.description || '',
    price_monthly: p.price_monthly ?? 0,
    price_yearly: p.price_yearly ?? 0,
    max_businesses: p.max_businesses ?? '',
    monthly_message_quota: p.monthly_message_quota ?? '',
    monthly_ai_quota: p.monthly_ai_quota ?? '',
    daily_summarize_limit: p.daily_summarize_limit ?? '',
    included_ai_credit_egp: p.included_ai_credit_egp ?? 50,
    is_active: Boolean(p.is_active),
    is_trial_default: Boolean(p.is_trial_default),
  });
  planModalOpen.value = true;
};

const submitPlan = async () => {
  savingModal.value = true;
  try {
    const payload = {
      ...planForm,
      price_monthly: Number(planForm.price_monthly),
      price_yearly: Number(planForm.price_yearly),
      max_businesses: nullableInt(planForm.max_businesses),
      monthly_message_quota: nullableInt(planForm.monthly_message_quota),
      monthly_ai_quota: nullableInt(planForm.monthly_ai_quota),
      daily_summarize_limit: nullableInt(planForm.daily_summarize_limit),
      included_ai_credit_egp: Number(planForm.included_ai_credit_egp || 0),
    };
    if (planModalMode.value === 'create') {
      await api.post('/admin/plans', payload);
      showToast('تم إنشاء الباقة بنجاح.', 'success');
    } else {
      await api.put(`/admin/plans/${editingPlan.value.id}`, payload);
      showToast('تم تحديث الباقة بنجاح.', 'success');
    }
    planModalOpen.value = false;
    await fetchFinance();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حفظ الباقة.', 'error');
  } finally {
    savingModal.value = false;
  }
};

const togglePlan = async (p) => {
  try {
    const { data } = await api.patch(`/admin/plans/${p.id}/toggle-active`);
    showToast(data.message || 'تم التحديث.', 'success');
    await fetchFinance();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث الباقة.', 'error');
  }
};

const deletePlan = async (p) => {
  const ok = await showConfirm({ header: 'حذف الباقة', message: `حذف "${p.name}"؟`, confirmText: 'حذف', cancelText: 'إلغاء', destructive: true });
  if (!ok) return;
  try {
    await api.delete(`/admin/plans/${p.id}`);
    showToast('تم حذف الباقة.', 'success');
    await fetchFinance();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف الباقة.', 'error');
  }
};

// Addon CRUD
const openCreateAddon = () => {
  addonModalMode.value = 'create';
  editingAddon.value = null;
  Object.assign(addonForm, { name: '', slug: '', type: 'ai_quota', quantity: 100, price: 50, is_active: true });
  addonModalOpen.value = true;
};

const openEditAddon = (a) => {
  addonModalMode.value = 'edit';
  editingAddon.value = a;
  Object.assign(addonForm, { name: a.name, slug: a.slug, type: a.type, quantity: a.quantity, price: a.price, is_active: Boolean(a.is_active) });
  addonModalOpen.value = true;
};

const submitAddon = async () => {
  savingModal.value = true;
  try {
    const payload = { ...addonForm, quantity: Number(addonForm.quantity), price: Number(addonForm.price) };
    if (addonModalMode.value === 'create') {
      await api.post('/admin/addon-packs', payload);
      showToast('تم إضافة الحزمة.', 'success');
    } else {
      await api.put(`/admin/addon-packs/${editingAddon.value.id}`, payload);
      showToast('تم تحديث الحزمة.', 'success');
    }
    addonModalOpen.value = false;
    await fetchFinance();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حفظ الحزمة.', 'error');
  } finally {
    savingModal.value = false;
  }
};

const deleteAddon = async (a) => {
  const ok = await showConfirm({ header: 'حذف الحزمة', message: `حذف "${a.name}"؟`, confirmText: 'حذف', cancelText: 'إلغاء', destructive: true });
  if (!ok) return;
  try {
    await api.delete(`/admin/addon-packs/${a.id}`);
    showToast('تم حذف الحزمة.', 'success');
    await fetchFinance();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف الحزمة.', 'error');
  }
};

// Top-Up Review
const openTopupReview = async (req) => {
  activeTopup.value = req;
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

const closeTopupReview = () => {
  if (topupReceiptUrl.value) {
    URL.revokeObjectURL(topupReceiptUrl.value);
    topupReceiptUrl.value = '';
  }
  topupReviewModalOpen.value = false;
  activeTopup.value = null;
};

const reviewTopup = async (decision) => {
  if (!activeTopup.value) return;
  reviewingTopup.value = true;
  try {
    const { data } = await api.post(`/admin/topup-requests/${activeTopup.value.id}/${decision}`, {
      admin_notes: topupAdminNotes.value,
    });
    showToast(data.message || 'تمت المراجعة بنجاح.', 'success');
    closeTopupReview();
    await fetchFinance();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تنفيذ المراجعة.', 'error');
  } finally {
    reviewingTopup.value = false;
  }
};

onIonViewWillEnter(() => {
  document.title = 'المالية والاشتراكات — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'المالية والاشتراكات — الإدارة العليا - Vertex';
  fetchFinance();
});
</script>

<template>
  <ion-page>
    <AdminLayout>
      <div class="space-y-6">
        <BaseCard class="space-y-4">
          <div>
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">المالية والاشتراكات</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">إدارة الباقات، حزم الإضافات، طلبات الشحن اليدوي، وسجل المدفوعات</p>
          </div>
          <AdminTabsBar v-model="activeTab" :tabs="financeTabs" />
        </BaseCard>

        <SkeletonLoader v-if="loading && plans.length === 0" :rows="4" />

        <!-- PLANS -->
        <BaseCard v-else-if="activeTab === 'plans'" class="space-y-5">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-base font-semibold">باقات التسعير</h2>
            <BaseButton @click="openCreatePlan">
              <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>باقة جديدة</span>
            </BaseButton>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div v-for="p in plans" :key="p.id" class="p-5 rounded-2xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] flex flex-col justify-between space-y-4">
              <div class="space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <div class="font-bold text-base">{{ p.name }}</div>
                    <div class="flex gap-1.5 mt-1">
                      <BaseBadge tone="neutral">{{ p.type }}</BaseBadge>
                      <BaseBadge v-if="p.is_trial_default" tone="warning">تجريبية افتراضية</BaseBadge>
                    </div>
                  </div>
                  <button type="button" @click="togglePlan(p)" class="cursor-pointer">
                    <BaseBadge :tone="p.is_active ? 'success' : 'danger'">{{ p.is_active ? 'مفعلة' : 'معطلة' }}</BaseBadge>
                  </button>
                </div>
                <div class="grid grid-cols-2 gap-2 p-3 rounded-xl bg-[var(--bg-surface)] border border-[var(--border-subtle)] text-center font-mono text-xs">
                  <div><span class="block text-[var(--text-muted)]">شهري</span><strong>{{ p.price_monthly }} ج.م</strong></div>
                  <div><span class="block text-[var(--text-muted)]">سنوي</span><strong>{{ p.price_yearly }} ج.م</strong></div>
                </div>
                <div class="text-xs space-y-1 text-[var(--text-secondary)]">
                  <div class="flex justify-between"><span>المتاجر:</span><strong class="font-mono">{{ p.max_businesses ?? '∞' }}</strong></div>
                  <div class="flex justify-between"><span>الرسائل/شهر:</span><strong class="font-mono">{{ p.monthly_message_quota ?? '∞' }}</strong></div>
                  <div class="flex justify-between"><span>ردود AI/شهر:</span><strong class="font-mono">{{ p.monthly_ai_quota ?? '∞' }}</strong></div>
                  <div class="flex justify-between"><span>رصيد AI المجاني:</span><strong class="font-mono">{{ p.included_ai_credit_egp ?? 0 }} ج.م</strong></div>
                  <div class="flex justify-between"><span>المشتركين:</span><strong class="font-mono">{{ p.subscriptions_count || 0 }}</strong></div>
                </div>
              </div>
              <div class="flex justify-end gap-2 pt-3 border-t border-[var(--border-subtle)]">
                <BaseButton size="sm" variant="secondary" @click="openEditPlan(p)">
                  <Pencil class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                  <span>تعديل</span>
                </BaseButton>
                <BaseButton size="sm" variant="danger" @click="deletePlan(p)">
                  <Trash2 class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                </BaseButton>
              </div>
            </div>
          </div>
        </BaseCard>

        <!-- ADDONS -->
        <BaseCard v-else-if="activeTab === 'addons'" class="space-y-4">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-base font-semibold">حزم الإضافات والشحن الفوري</h2>
            <BaseButton @click="openCreateAddon">
              <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>حزمة جديدة</span>
            </BaseButton>
          </div>
          <EmptyState v-if="addonPacks.length === 0" title="لا توجد حزم إضافات حالياً" description="أضف حزمة شحن رسائل أو ذكاء اصطناعي أو متاجر إضافية.">
            <template #icon><Package class="w-6 h-6" aria-hidden="true" /></template>
            <template #action><BaseButton size="sm" @click="openCreateAddon"><Plus class="w-4 h-4 shrink-0" /><span>حزمة جديدة</span></BaseButton></template>
          </EmptyState>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm text-start">
              <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                <tr>
                  <th class="py-3 px-2 text-start">الحزمة</th>
                  <th class="py-3 px-2 text-center">النوع</th>
                  <th class="py-3 px-2 text-center">الكمية</th>
                  <th class="py-3 px-2 text-center">السعر</th>
                  <th class="py-3 px-2 text-center">الحالة</th>
                  <th class="py-3 px-2 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="a in addonPacks" :key="a.id">
                  <td class="py-3 px-2">
                    <div class="font-semibold">{{ a.name }}</div>
                    <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ a.slug }}</div>
                  </td>
                  <td class="py-3 px-2 text-center font-mono text-xs">{{ a.type }}</td>
                  <td class="py-3 px-2 text-center font-mono font-bold">{{ a.quantity }}</td>
                  <td class="py-3 px-2 text-center font-mono font-bold">{{ a.price }} ج.م</td>
                  <td class="py-3 px-2 text-center"><BaseBadge :tone="a.is_active ? 'success' : 'danger'">{{ a.is_active ? 'مفعلة' : 'معطلة' }}</BaseBadge></td>
                  <td class="py-3 px-2 text-end">
                    <div class="flex justify-end gap-1.5">
                      <BaseButton size="sm" variant="secondary" @click="openEditAddon(a)">تعديل</BaseButton>
                      <BaseButton size="sm" variant="danger" @click="deleteAddon(a)">حذف</BaseButton>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </BaseCard>

        <!-- TOPUP REQUESTS -->
        <BaseCard v-else-if="activeTab === 'topups'" class="space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold">طلبات شحن المحفظة (InstaPay &amp; Vodafone Cash)</h2>
            <div class="flex gap-1.5">
              <button
                v-for="st in [{ k: '', l: 'الكل' }, { k: 'pending', l: 'قيد المراجعة' }, { k: 'approved', l: 'مقبول' }, { k: 'rejected', l: 'مرفوض' }]"
                :key="'f-' + st.k"
                type="button"
                @click="topupFilterStatus = st.k; fetchFinance()"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold border cursor-pointer"
                :class="topupFilterStatus === st.k ? 'bg-[var(--accent-primary)] text-white border-[var(--accent-primary)]' : 'bg-[var(--bg-elevated)] text-[var(--text-secondary)] border-[var(--border-subtle)]'"
              >
                {{ st.l }}
              </button>
            </div>
          </div>
          <EmptyState v-if="topupRequests.length === 0" title="لا توجد طلبات شحن مطابقة" description="ستظهر هنا طلبات InstaPay و Vodafone Cash الجديدة للمراجعة.">
            <template #icon><Clock class="w-6 h-6" aria-hidden="true" /></template>
          </EmptyState>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm text-start">
              <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                <tr>
                  <th class="py-3 px-2 text-start">المالك</th>
                  <th class="py-3 px-2 text-center">البوابة</th>
                  <th class="py-3 px-2 text-center">المبلغ</th>
                  <th class="py-3 px-2 text-start">المرجع</th>
                  <th class="py-3 px-2 text-center">الحالة</th>
                  <th class="py-3 px-2 text-end">إجراء</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="req in topupRequests" :key="req.id">
                  <td class="py-3 px-2">
                    <div class="font-semibold">{{ req.user?.name }}</div>
                    <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ req.user?.email }}</div>
                  </td>
                  <td class="py-3 px-2 text-center font-semibold text-xs">{{ req.method === 'instapay' ? 'InstaPay' : 'Vodafone Cash' }}</td>
                  <td class="py-3 px-2 text-center font-mono font-bold" dir="ltr">{{ Number(req.amount_egp || 0).toFixed(2) }} EGP</td>
                  <td class="py-3 px-2 font-mono text-xs" dir="ltr">{{ req.sender_reference }}</td>
                  <td class="py-3 px-2 text-center">
                    <BaseBadge :tone="req.status === 'approved' ? 'success' : req.status === 'rejected' ? 'danger' : 'warning'">
                      {{ req.status === 'approved' ? 'مقبول' : req.status === 'rejected' ? 'مرفوض' : 'معلق' }}
                    </BaseBadge>
                  </td>
                  <td class="py-3 px-2 text-end">
                    <BaseButton size="sm" variant="secondary" @click="openTopupReview(req)">{{ req.status === 'pending' ? 'مراجعة' : 'الإيصال' }}</BaseButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </BaseCard>

        <!-- TRANSACTIONS -->
        <BaseCard v-else class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="relative md:col-span-9">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                v-model="txSearch"
                @input="onTxSearch"
                type="search"
                placeholder="بحث برقم المرجع أو المستخدم..."
                class="w-full min-h-[44px] ps-9 pe-3 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm"
              />
            </div>
            <div class="md:col-span-3">
              <BaseSelect v-model="txStatus" @change="txPage = 1; fetchFinance()">
                <option value="">كل الحالات</option>
                <option value="paid">مدفوع</option>
                <option value="pending">معلق</option>
                <option value="failed">فاشل</option>
              </BaseSelect>
            </div>
          </div>
          <EmptyState v-if="transactions.data.length === 0" title="لا توجد معاملات مالية مطابقة" description="ستظهر هنا عمليات الدفع عبر فوري أو المحفظة.">
            <template #icon><CreditCard class="w-6 h-6" aria-hidden="true" /></template>
          </EmptyState>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm text-start">
              <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                <tr>
                  <th class="py-3 px-2 text-start">المرجع</th>
                  <th class="py-3 px-2 text-start">المستخدم</th>
                  <th class="py-3 px-2 text-center">النوع/الباقة</th>
                  <th class="py-3 px-2 text-center">المبلغ</th>
                  <th class="py-3 px-2 text-center">الحالة</th>
                  <th class="py-3 px-2 text-end">التاريخ</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="t in transactions.data" :key="t.id">
                  <td class="py-3 px-2 font-mono text-xs text-amber-700 dark:text-amber-300 font-bold" dir="ltr">{{ t.fawry_reference_number || t.reference_number }}</td>
                  <td class="py-3 px-2">
                    <div class="font-semibold">{{ t.user?.name }}</div>
                    <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ t.user?.email }}</div>
                  </td>
                  <td class="py-3 px-2 text-center"><BaseBadge tone="neutral">{{ t.plan?.name || t.type }}</BaseBadge></td>
                  <td class="py-3 px-2 text-center font-mono font-bold">{{ t.amount }} ج.م</td>
                  <td class="py-3 px-2 text-center"><BaseBadge :tone="t.status === 'paid' ? 'success' : t.status === 'failed' ? 'danger' : 'warning'">{{ t.status }}</BaseBadge></td>
                  <td class="py-3 px-2 text-end font-mono text-xs">{{ t.created_at ? new Date(t.created_at).toLocaleDateString('ar-EG') : '—' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="(transactions.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)] text-xs">
            <span>صفحة {{ transactions.current_page }} من {{ transactions.last_page }}</span>
            <div class="flex gap-2">
              <BaseButton size="sm" variant="secondary" :disabled="transactions.current_page <= 1" @click="txPage = transactions.current_page - 1; fetchFinance()">السابق</BaseButton>
              <BaseButton size="sm" variant="secondary" :disabled="transactions.current_page >= transactions.last_page" @click="txPage = transactions.current_page + 1; fetchFinance()">التالي</BaseButton>
            </div>
          </div>
        </BaseCard>
      </div>

      <!-- Plan Modal -->
      <BaseModal :show="planModalOpen" max-width="lg" :title="planModalMode === 'create' ? 'إضافة باقة' : 'تعديل الباقة'" @close="planModalOpen = false">
        <form id="f-plan-form" @submit.prevent="submitPlan" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div><InputLabel for="fp-name" value="الاسم" class="mb-1" /><TextInput id="fp-name" v-model="planForm.name" required /></div>
            <div>
              <InputLabel for="fp-type" value="النوع" class="mb-1" />
              <BaseSelect id="fp-type" v-model="planForm.type"><option value="standard">standard</option><option value="premium">premium</option></BaseSelect>
            </div>
          </div>
          <div><InputLabel for="fp-desc" value="الوصف" class="mb-1" /><TextInput id="fp-desc" v-model="planForm.description" /></div>
          <div class="grid grid-cols-2 gap-3">
            <div><InputLabel for="fp-pm" value="السعر الشهري (ج.م)" class="mb-1" /><TextInput id="fp-pm" v-model="planForm.price_monthly" type="number" step="0.01" min="0" required class="font-mono" /></div>
            <div><InputLabel for="fp-py" value="السعر السنوي (ج.م)" class="mb-1" /><TextInput id="fp-py" v-model="planForm.price_yearly" type="number" step="0.01" min="0" required class="font-mono" /></div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div><InputLabel for="fp-mb" value="أقصى متاجر (فارغ = ∞)" class="mb-1" /><TextInput id="fp-mb" v-model="planForm.max_businesses" type="number" min="1" class="font-mono" /></div>
            <div><InputLabel for="fp-mm" value="كوتة الرسائل (فارغ = ∞)" class="mb-1" /><TextInput id="fp-mm" v-model="planForm.monthly_message_quota" type="number" min="0" class="font-mono" /></div>
            <div><InputLabel for="fp-ma" value="كوتة AI (فارغ = ∞)" class="mb-1" /><TextInput id="fp-ma" v-model="planForm.monthly_ai_quota" type="number" min="0" class="font-mono" /></div>
            <div><InputLabel for="fp-ds" value="التلخيص اليومي" class="mb-1" /><TextInput id="fp-ds" v-model="planForm.daily_summarize_limit" type="number" min="0" class="font-mono" /></div>
          </div>
          <div><InputLabel for="fp-ai-cr" value="رصيد AI المجاني المشمول (ج.م)" class="mb-1" /><TextInput id="fp-ai-cr" v-model="planForm.included_ai_credit_egp" type="number" step="0.01" min="0" class="font-mono" /></div>
          <div class="grid grid-cols-2 gap-3">
            <label class="flex items-center gap-2 text-sm cursor-pointer"><input v-model="planForm.is_active" type="checkbox" class="rounded w-4 h-4" /><span>مفعلة</span></label>
            <label class="flex items-center gap-2 text-sm cursor-pointer"><input v-model="planForm.is_trial_default" type="checkbox" class="rounded w-4 h-4" /><span>تجريبية افتراضية</span></label>
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="planModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="f-plan-form" :loading="savingModal">حفظ</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Addon Modal -->
      <BaseModal :show="addonModalOpen" max-width="md" :title="addonModalMode === 'create' ? 'إضافة حزمة شحن' : 'تعديل حزمة شحن'" @close="addonModalOpen = false">
        <form id="f-addon-form" @submit.prevent="submitAddon" class="space-y-4">
          <div><InputLabel for="fa-name" value="الاسم" class="mb-1" /><TextInput id="fa-name" v-model="addonForm.name" required /></div>
          <div><InputLabel for="fa-slug" value="المعرف (Slug)" class="mb-1" /><TextInput id="fa-slug" v-model="addonForm.slug" dir="ltr" class="font-mono" required /></div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <InputLabel for="fa-type" value="النوع" class="mb-1" />
              <BaseSelect id="fa-type" v-model="addonForm.type">
                <option value="ai_quota">ai_quota</option>
                <option value="message_quota">message_quota</option>
                <option value="extra_business">extra_business</option>
                <option value="ai_wallet">ai_wallet</option>
              </BaseSelect>
            </div>
            <div><InputLabel for="fa-qty" value="الكمية" class="mb-1" /><TextInput id="fa-qty" v-model="addonForm.quantity" type="number" min="1" required class="font-mono" /></div>
          </div>
          <div><InputLabel for="fa-price" value="السعر (ج.م)" class="mb-1" /><TextInput id="fa-price" v-model="addonForm.price" type="number" step="0.01" min="0" required class="font-mono" /></div>
          <label class="flex items-center gap-2 text-sm cursor-pointer"><input v-model="addonForm.is_active" type="checkbox" class="rounded w-4 h-4" /><span>مفعلة</span></label>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="addonModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="f-addon-form" :loading="savingModal">حفظ</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Top-Up Review Modal -->
      <BaseModal :show="topupReviewModalOpen" max-width="lg" :title="activeTopup ? `مراجعة طلب #${activeTopup.id}` : 'مراجعة'" @close="closeTopupReview">
        <div v-if="activeTopup" class="space-y-4">
          <div class="grid grid-cols-2 gap-3 p-3.5 rounded-xl bg-[var(--bg-elevated)] text-xs">
            <div>المالك: <strong>{{ activeTopup.user?.name }}</strong></div>
            <div>البوابة: <strong>{{ activeTopup.method === 'instapay' ? 'InstaPay' : 'Vodafone Cash' }}</strong></div>
            <div>المبلغ: <strong class="font-mono" dir="ltr">{{ Number(activeTopup.amount_egp || 0).toFixed(2) }} EGP</strong></div>
            <div>المرجع: <strong class="font-mono" dir="ltr">{{ activeTopup.sender_reference }}</strong></div>
          </div>
          <div class="rounded-xl border border-[var(--border-subtle)] bg-[var(--bg-elevated)] p-2 flex items-center justify-center min-h-[180px]">
            <img v-if="topupReceiptUrl" :src="topupReceiptUrl" alt="إيصال التحويل" class="max-h-80 rounded-lg object-contain" />
            <span v-else class="text-xs text-[var(--text-secondary)]">{{ loadingReceipt ? 'جاري تحميل الإيصال...' : 'تعذر عرض الإيصال.' }}</span>
          </div>
          <div v-if="activeTopup.status === 'pending'">
            <InputLabel for="f-notes" value="ملاحظات الإدارة" class="mb-1" />
            <textarea id="f-notes" v-model="topupAdminNotes" rows="2" class="w-full px-3 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm"></textarea>
          </div>
        </div>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="closeTopupReview">إغلاق</BaseButton>
            <template v-if="activeTopup?.status === 'pending'">
              <BaseButton variant="danger" :loading="reviewingTopup" @click="reviewTopup('reject')">رفض</BaseButton>
              <BaseButton :loading="reviewingTopup" @click="reviewTopup('approve')">اعتماد وإضافة للمحفظة</BaseButton>
            </template>
          </div>
        </template>
      </BaseModal>
    </AdminLayout>
  </ion-page>
</template>

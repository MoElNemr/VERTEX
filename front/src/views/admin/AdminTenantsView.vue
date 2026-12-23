<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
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
import { useAuthStore } from '@/stores/auth';
import { showToast, showConfirm } from '@/services/notifications';
import {
  Users,
  Store,
  Search,
  Plus,
  Pencil,
  Trash2,
  LogIn,
  LogOut,
  Ban,
  CheckCircle,
  CreditCard,
  Wallet,
  SlidersHorizontal,
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const activeTab = ref(route.query.tab === 'businesses' ? 'businesses' : 'users');
const loadingUsers = ref(false);
const loadingBusinesses = ref(false);
const savingModal = ref(false);
const impersonatingId = ref(null);

const users = ref({ data: [], current_page: 1, last_page: 1, total: 0 });
const businesses = ref({ data: [], current_page: 1, last_page: 1, total: 0 });
const plans = ref([]);
const allUsersSimple = ref([]);

const userFilters = reactive({ search: '', status: '', plan_id: '', page: 1 });
const businessFilters = reactive({ search: '', status: '', page: 1 });
let userSearchTimer = null;
let businessSearchTimer = null;

// Modals
const userModalOpen = ref(false);
const userModalMode = ref('create');
const editingUser = ref(null);
const userForm = reactive({ name: '', email: '', password: '', plan_id: '' });
const userFormErrors = ref({});

const assignPlanModalOpen = ref(false);
const selectedUserForPlan = ref(null);
const assignPlanForm = reactive({ plan_id: '', duration_months: 1 });

const subOverrideModalOpen = ref(false);
const subOverrideUser = ref(null);
const subOverrideForm = reactive({
  status: 'active',
  extend_days: '',
  ends_at: '',
  messages_limit: '',
  ai_messages_limit: '',
  extra_businesses_limit: 0,
  reset_usage: false,
});

const userWalletModalOpen = ref(false);
const walletTargetUser = ref(null);
const userWalletForm = reactive({
  balance_type: 'wallet',
  operation: 'credit',
  amount: 100,
  description: 'تعديل إداري للرصيد',
});

const suspendModalOpen = ref(false);
const suspendTargetType = ref('user'); // 'user' | 'business'
const suspendTarget = ref(null);
const suspendReason = ref('');

const businessModalOpen = ref(false);
const businessModalMode = ref('create');
const editingBusiness = ref(null);
const businessForm = reactive({ name: '', user_id: '' });
const businessFormErrors = ref({});

const aiWalletModalOpen = ref(false);
const aiWalletBusiness = ref(null);
const aiWalletForm = reactive({ balance_type: 'paid', operation: 'add', amount: 50 });

const teamModalOpen = ref(false);
const teamBusiness = ref(null);
const teamMembers = ref([]);
const loadingTeam = ref(false);

const fetchUsers = async (pageOverride = null) => {
  if (pageOverride !== null) userFilters.page = pageOverride;
  loadingUsers.value = true;
  try {
    const { data } = await api.get('/admin/users', {
      params: {
        page: userFilters.page,
        search: userFilters.search.trim() || undefined,
        status: userFilters.status || undefined,
        plan_id: userFilters.plan_id || undefined,
      },
    });
    const payload = data?.data || {};
    users.value = payload.users || { data: [], current_page: 1, last_page: 1, total: 0 };
    plans.value = payload.plans || plans.value;
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل المستخدمين.', 'error');
  } finally {
    loadingUsers.value = false;
  }
};

const fetchBusinesses = async (pageOverride = null) => {
  if (pageOverride !== null) businessFilters.page = pageOverride;
  loadingBusinesses.value = true;
  try {
    const { data } = await api.get('/admin/businesses', {
      params: {
        page: businessFilters.page,
        search: businessFilters.search.trim() || undefined,
        status: businessFilters.status || undefined,
      },
    });
    const payload = data?.data || {};
    businesses.value = payload.businesses || { data: [], current_page: 1, last_page: 1, total: 0 };
    allUsersSimple.value = payload.allUsersSimple || allUsersSimple.value;
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل المتاجر.', 'error');
  } finally {
    loadingBusinesses.value = false;
  }
};

const onUserSearchInput = () => {
  clearTimeout(userSearchTimer);
  userSearchTimer = setTimeout(() => fetchUsers(1), 350);
};

const onBusinessSearchInput = () => {
  clearTimeout(businessSearchTimer);
  businessSearchTimer = setTimeout(() => fetchBusinesses(1), 350);
};

const switchTab = (tab) => {
  activeTab.value = tab;
  if (tab === 'users' && users.value.data.length === 0) fetchUsers();
  if (tab === 'businesses' && businesses.value.data.length === 0) fetchBusinesses();
};

const tenantTabs = computed(() => [
  { id: 'users', label: 'المستخدمون', icon: Users, badge: users.value.total || 0 },
  { id: 'businesses', label: 'المتاجر', icon: Store, badge: businesses.value.total || 0 },
]);

// User CRUD
const openCreateUser = () => {
  userModalMode.value = 'create';
  editingUser.value = null;
  Object.assign(userForm, { name: '', email: '', password: '', plan_id: '' });
  userFormErrors.value = {};
  userModalOpen.value = true;
};

const openEditUser = (u) => {
  userModalMode.value = 'edit';
  editingUser.value = u;
  Object.assign(userForm, { name: u.name, email: u.email, password: '', plan_id: u.active_subscription?.plan_id || '' });
  userFormErrors.value = {};
  userModalOpen.value = true;
};

const submitUserForm = async () => {
  savingModal.value = true;
  userFormErrors.value = {};
  try {
    const payload = { name: userForm.name, email: userForm.email, plan_id: userForm.plan_id || null };
    if (userForm.password) payload.password = userForm.password;
    if (userModalMode.value === 'create') {
      const { data } = await api.post('/admin/users', payload);
      showToast(data.message || 'تم إنشاء المستخدم.', 'success');
    } else {
      const { data } = await api.put(`/admin/users/${editingUser.value.id}`, payload);
      showToast(data.message || 'تم تحديث المستخدم.', 'success');
    }
    userModalOpen.value = false;
    await fetchUsers();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      userFormErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر حفظ المستخدم.', 'error');
    }
  } finally {
    savingModal.value = false;
  }
};

const deleteUser = async (u) => {
  const ok = await showConfirm({
    header: 'حذف المستخدم',
    message: `هل أنت متأكد من حذف حساب "${u.name}" نهائياً؟`,
    confirmText: 'حذف',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;
  try {
    const { data } = await api.delete(`/admin/users/${u.id}`);
    showToast(data.message || 'تم حذف المستخدم.', 'success');
    await fetchUsers();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف المستخدم.', 'error');
  }
};

const forceLogoutUser = async (u) => {
  const ok = await showConfirm({
    header: 'تسجيل خروج قسري',
    message: `إنهاء جميع جلسات "${u.name}" النشطة فوراً؟`,
    confirmText: 'إنهاء الجلسات',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;
  try {
    const { data } = await api.post(`/admin/users/${u.id}/force-logout`);
    showToast(data.message || 'تم إنهاء الجلسات.', 'success');
    await fetchUsers();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تنفيذ الإجراء.', 'error');
  }
};

// Suspend User / Business
const openSuspendModal = (type, target) => {
  suspendTargetType.value = type;
  suspendTarget.value = target;
  suspendReason.value = target.suspended_reason || '';
  suspendModalOpen.value = true;
};

const submitSuspend = async () => {
  if (!suspendTarget.value) return;
  savingModal.value = true;
  const targetIsSuspended = Boolean(suspendTarget.value.is_suspended);
  const endpoint = suspendTargetType.value === 'user'
    ? `/admin/users/${suspendTarget.value.id}/suspend`
    : `/admin/businesses/${suspendTarget.value.id}/suspend`;
  try {
    const { data } = await api.post(endpoint, {
      is_suspended: !targetIsSuspended,
      reason: !targetIsSuspended ? suspendReason.value.trim() : null,
    });
    showToast(data.message || 'تم تحديث الحالة بنجاح.', 'success');
    suspendModalOpen.value = false;
    if (suspendTargetType.value === 'user') await fetchUsers();
    else await fetchBusinesses();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث الحالة.', 'error');
  } finally {
    savingModal.value = false;
  }
};

// Assign Plan
const openAssignPlan = (u) => {
  selectedUserForPlan.value = u;
  assignPlanForm.plan_id = u.active_subscription?.plan_id || plans.value[0]?.id || '';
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
    showToast(data.message || 'تم تفعيل الاشتراك.', 'success');
    assignPlanModalOpen.value = false;
    await fetchUsers();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تعيين الباقة.', 'error');
  } finally {
    savingModal.value = false;
  }
};

// Subscription Override
const openSubOverride = (u) => {
  subOverrideUser.value = u;
  const sub = u.active_subscription;
  subOverrideForm.status = sub?.status || 'active';
  subOverrideForm.extend_days = '';
  subOverrideForm.ends_at = sub?.ends_at ? String(sub.ends_at).slice(0, 10) : '';
  subOverrideForm.messages_limit = sub?.messages_limit ?? '';
  subOverrideForm.ai_messages_limit = sub?.ai_messages_limit ?? '';
  subOverrideForm.extra_businesses_limit = sub?.extra_businesses_limit ?? 0;
  subOverrideForm.reset_usage = false;
  subOverrideModalOpen.value = true;
};

const nullableInt = (val) => {
  if (val === '' || val === null || val === undefined) return null;
  const n = Number(val);
  return Number.isNaN(n) ? null : n;
};

const submitSubOverride = async () => {
  if (!subOverrideUser.value) return;
  savingModal.value = true;
  try {
    const payload = {
      status: subOverrideForm.status,
      messages_limit: nullableInt(subOverrideForm.messages_limit),
      ai_messages_limit: nullableInt(subOverrideForm.ai_messages_limit),
      extra_businesses_limit: Number(subOverrideForm.extra_businesses_limit || 0),
      reset_usage: Boolean(subOverrideForm.reset_usage),
    };
    if (subOverrideForm.extend_days) payload.extend_days = Number(subOverrideForm.extend_days);
    else if (subOverrideForm.ends_at) payload.ends_at = subOverrideForm.ends_at;

    const { data } = await api.patch(`/admin/users/${subOverrideUser.value.id}/subscription`, payload);
    showToast(data.message || 'تم تحديث الاشتراك بنجاح.', 'success');
    subOverrideModalOpen.value = false;
    await fetchUsers();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تعديل الاشتراك.', 'error');
  } finally {
    savingModal.value = false;
  }
};

// User Wallet Adjust
const openUserWallet = (u) => {
  walletTargetUser.value = u;
  Object.assign(userWalletForm, { balance_type: 'wallet', operation: 'credit', amount: 100, description: 'تعديل إداري للرصيد' });
  userWalletModalOpen.value = true;
};

const submitUserWallet = async () => {
  if (!walletTargetUser.value) return;
  savingModal.value = true;
  try {
    const { data } = await api.post(`/admin/users/${walletTargetUser.value.id}/wallet-adjust`, {
      ...userWalletForm,
      amount: Number(userWalletForm.amount),
    });
    showToast(data.message || 'تم تحديث المحفظة.', 'success');
    userWalletModalOpen.value = false;
    await fetchUsers();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث المحفظة.', 'error');
  } finally {
    savingModal.value = false;
  }
};

// Business CRUD
const openCreateBusiness = () => {
  businessModalMode.value = 'create';
  editingBusiness.value = null;
  Object.assign(businessForm, { name: '', user_id: allUsersSimple.value[0]?.id || '' });
  businessFormErrors.value = {};
  businessModalOpen.value = true;
};

const openEditBusiness = (b) => {
  businessModalMode.value = 'edit';
  editingBusiness.value = b;
  Object.assign(businessForm, { name: b.name, user_id: b.user_id || b.user?.id || '' });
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
      showToast(data.message || 'تم إنشاء المتجر.', 'success');
    } else {
      const { data } = await api.put(`/admin/businesses/${editingBusiness.value.id}`, payload);
      showToast(data.message || 'تم تحديث المتجر.', 'success');
    }
    businessModalOpen.value = false;
    await fetchBusinesses();
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      businessFormErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر حفظ المتجر.', 'error');
    }
  } finally {
    savingModal.value = false;
  }
};

const deleteBusiness = async (b) => {
  const ok = await showConfirm({
    header: 'حذف المتجر',
    message: `هل أنت متأكد من حذف متجر "${b.name}" وكل بياناته؟`,
    confirmText: 'حذف نهائي',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;
  try {
    const { data } = await api.delete(`/admin/businesses/${b.id}`);
    showToast(data.message || 'تم حذف المتجر.', 'success');
    await fetchBusinesses();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف المتجر.', 'error');
  }
};

const impersonateBusiness = async (businessId) => {
  impersonatingId.value = businessId;
  try {
    const { data } = await api.post(`/admin/businesses/${businessId}/impersonate`);
    if (data.data?.bootstrap) await authStore.applyBootstrap(data.data.bootstrap);
    showToast(data.message || 'تم الدخول إلى المتجر.', 'success');
    await router.push({ name: 'dashboard' });
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر الدخول إلى المتجر.', 'error');
  } finally {
    impersonatingId.value = null;
  }
};

const openAiWallet = (b) => {
  aiWalletBusiness.value = b;
  Object.assign(aiWalletForm, { balance_type: 'paid', operation: 'add', amount: 50 });
  aiWalletModalOpen.value = true;
};

const submitAiWallet = async () => {
  if (!aiWalletBusiness.value) return;
  savingModal.value = true;
  try {
    const { data } = await api.post(`/admin/businesses/${aiWalletBusiness.value.id}/ai-wallet`, {
      ...aiWalletForm,
      amount: Number(aiWalletForm.amount),
    });
    showToast(data.message || 'تم تحديث الرصيد.', 'success');
    aiWalletModalOpen.value = false;
    await fetchBusinesses();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحديث الرصيد.', 'error');
  } finally {
    savingModal.value = false;
  }
};

const openTeamModal = async (b) => {
  teamBusiness.value = b;
  teamMembers.value = [];
  teamModalOpen.value = true;
  loadingTeam.value = true;
  try {
    const { data } = await api.get(`/admin/businesses/${b.id}/team`);
    teamMembers.value = data?.data?.members || [];
  } catch {
    showToast('تعذر تحميل فريق العمل.', 'error');
  } finally {
    loadingTeam.value = false;
  }
};

onIonViewWillEnter(() => {
  document.title = 'المستخدمون والمتاجر — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'المستخدمون والمتاجر — الإدارة العليا - Vertex';
  fetchUsers();
  fetchBusinesses();
});

onUnmounted(() => {
  clearTimeout(userSearchTimer);
  clearTimeout(businessSearchTimer);
});
</script>

<template>
  <ion-page>
    <AdminLayout>
      <div class="space-y-6">
        <BaseCard class="space-y-4">
          <div>
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">المستخدمون والمتاجر</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">إدارة الحسابات، الإيقاف مع السبب، تسجيل الخروج القسري، الاشتراكات، وفرق العمل</p>
          </div>
          <AdminTabsBar :model-value="activeTab" :tabs="tenantTabs" @update:model-value="switchTab" />
        </BaseCard>

        <!-- USERS TAB -->
        <BaseCard v-if="activeTab === 'users'" class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="relative md:col-span-5">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                v-model="userFilters.search"
                @input="onUserSearchInput"
                type="search"
                placeholder="بحث بالاسم أو البريد..."
                class="w-full min-h-[44px] ps-9 pe-3 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] focus:outline-none focus:border-[var(--accent-primary)]"
              />
            </div>
            <div class="md:col-span-2">
              <BaseSelect v-model="userFilters.status" @change="fetchUsers(1)">
                <option value="">كل الحالات</option>
                <option value="active">نشط</option>
                <option value="suspended">موقوف</option>
              </BaseSelect>
            </div>
            <div class="md:col-span-3">
              <BaseSelect v-model="userFilters.plan_id" @change="fetchUsers(1)">
                <option value="">كل الباقات</option>
                <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
              </BaseSelect>
            </div>
            <div class="md:col-span-2">
              <BaseButton block @click="openCreateUser">
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة مستخدم</span>
              </BaseButton>
            </div>
          </div>

          <SkeletonLoader v-if="loadingUsers && users.data.length === 0" :rows="4" />
          <EmptyState
            v-else-if="users.data.length === 0"
            title="لا يوجد مستخدمون مطابقون"
            description="جرّب تغيير كلمات البحث أو الفلاتر، أو أضف حساب تاجر جديد الآن."
          >
            <template #icon><Users class="w-6 h-6" aria-hidden="true" /></template>
            <template #action>
              <BaseButton size="sm" @click="openCreateUser">
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة مستخدم</span>
              </BaseButton>
            </template>
          </EmptyState>
          <template v-else>
            <!-- Mobile Cards -->
            <div class="md:hidden space-y-3">
              <div v-for="u in users.data" :key="'um-' + u.id" class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-3">
                <div class="flex items-start justify-between gap-2">
                  <div class="min-w-0">
                    <div class="font-bold text-sm truncate">{{ u.name }}</div>
                    <div class="text-xs font-mono text-[var(--text-secondary)] truncate" dir="ltr">{{ u.email }}</div>
                  </div>
                  <BaseBadge :tone="u.is_suspended ? 'danger' : 'success'">{{ u.is_suspended ? 'موقوف' : 'نشط' }}</BaseBadge>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                  <span class="font-mono text-indigo-700 dark:text-indigo-300 font-bold" dir="ltr">{{ Number(u.wallet_balance || 0).toFixed(2) }} EGP</span>
                  <span>{{ u.active_subscription?.plan?.name || 'بدون باقة' }}</span>
                  <span>{{ u.businesses_count || 0 }} متجر • {{ u.tokens_count || 0 }} جلسة</span>
                </div>
                <div class="flex flex-wrap gap-1.5 pt-2 border-t border-[var(--border-subtle)]">
                  <BaseButton size="sm" variant="soft" @click="openUserWallet(u)">محفظة</BaseButton>
                  <BaseButton size="sm" variant="secondary" @click="openAssignPlan(u)">باقة</BaseButton>
                  <BaseButton size="sm" variant="secondary" @click="openSubOverride(u)">تمديد/حصص</BaseButton>
                  <BaseButton size="sm" :variant="u.is_suspended ? 'secondary' : 'danger'" @click="openSuspendModal('user', u)">
                    {{ u.is_suspended ? 'تفعيل' : 'إيقاف' }}
                  </BaseButton>
                </div>
              </div>
            </div>

            <!-- Desktop Table -->
            <div class="hidden md:block overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                  <tr>
                    <th class="py-3 px-2 text-start">المستخدم</th>
                    <th class="py-3 px-2 text-center">الحالة</th>
                    <th class="py-3 px-2 text-center">الباقة</th>
                    <th class="py-3 px-2 text-center">المحفظة</th>
                    <th class="py-3 px-2 text-center">المتاجر / الجلسات</th>
                    <th class="py-3 px-2 text-end">إجراءات</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="u in users.data" :key="u.id" class="hover:bg-[var(--bg-elevated)]/60">
                    <td class="py-3 px-2">
                      <div class="font-semibold text-[var(--text-primary)]">{{ u.name }}</div>
                      <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ u.email }}</div>
                      <div v-if="u.is_suspended && u.suspended_reason" class="text-[11px] text-rose-600 dark:text-rose-400 mt-0.5">
                        السبب: {{ u.suspended_reason }}
                      </div>
                    </td>
                    <td class="py-3 px-2 text-center">
                      <BaseBadge :tone="u.is_suspended ? 'danger' : 'success'">{{ u.is_suspended ? 'موقوف' : 'نشط' }}</BaseBadge>
                    </td>
                    <td class="py-3 px-2 text-center">
                      <BaseBadge v-if="u.active_subscription?.plan" tone="warning">{{ u.active_subscription.plan.name }}</BaseBadge>
                      <span v-else class="text-xs text-[var(--text-muted)]">بدون باقة</span>
                    </td>
                    <td class="py-3 px-2 text-center font-mono text-xs" dir="ltr">
                      <div class="font-bold text-indigo-700 dark:text-indigo-300">{{ Number(u.wallet_balance || 0).toFixed(2) }} EGP</div>
                      <div class="text-purple-700 dark:text-purple-300">AI: {{ Number(u.free_ai_balance || 0).toFixed(2) }}</div>
                    </td>
                    <td class="py-3 px-2 text-center font-mono text-xs">{{ u.businesses_count || 0 }} / {{ u.tokens_count || 0 }}</td>
                    <td class="py-3 px-2 text-end">
                      <div class="flex items-center justify-end gap-1.5">
                        <button type="button" @click="openUserWallet(u)" title="تعديل المحفظة" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 cursor-pointer">
                          <Wallet class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="openAssignPlan(u)" title="تعيين باقة" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 cursor-pointer">
                          <CreditCard class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="openSubOverride(u)" title="تمديد الاشتراك وتعديل الحصص" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-purple-50 dark:bg-purple-500/15 text-purple-700 dark:text-purple-300 cursor-pointer">
                          <SlidersHorizontal class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="openSuspendModal('user', u)" :title="u.is_suspended ? 'إعادة التفعيل' : 'إيقاف الحساب'" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg cursor-pointer" :class="u.is_suspended ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300'">
                          <CheckCircle v-if="u.is_suspended" class="w-4 h-4" aria-hidden="true" />
                          <Ban v-else class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="forceLogoutUser(u)" title="تسجيل خروج قسري" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-[var(--bg-elevated)] text-[var(--text-secondary)] hover:text-rose-600 cursor-pointer">
                          <LogOut class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="openEditUser(u)" title="تعديل" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-[var(--bg-elevated)] text-[var(--text-primary)] cursor-pointer">
                          <Pencil class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="deleteUser(u)" title="حذف" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 cursor-pointer">
                          <Trash2 class="w-4 h-4" aria-hidden="true" />
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <div v-if="(users.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)] text-xs">
            <span>صفحة {{ users.current_page }} من {{ users.last_page }}</span>
            <div class="flex gap-2">
              <BaseButton size="sm" variant="secondary" :disabled="users.current_page <= 1" @click="fetchUsers(users.current_page - 1)">السابق</BaseButton>
              <BaseButton size="sm" variant="secondary" :disabled="users.current_page >= users.last_page" @click="fetchUsers(users.current_page + 1)">التالي</BaseButton>
            </div>
          </div>
        </BaseCard>

        <!-- BUSINESSES TAB -->
        <BaseCard v-else class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <div class="relative md:col-span-7">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none" aria-hidden="true" />
              <input
                v-model="businessFilters.search"
                @input="onBusinessSearchInput"
                type="search"
                placeholder="بحث باسم المتجر أو المالك..."
                class="w-full min-h-[44px] ps-9 pe-3 py-2 rounded-xl bg-[var(--bg-input)] border border-[var(--border-strong)] text-sm text-[var(--text-primary)] focus:outline-none focus:border-[var(--accent-primary)]"
              />
            </div>
            <div class="md:col-span-3">
              <BaseSelect v-model="businessFilters.status" @change="fetchBusinesses(1)">
                <option value="">كل الحالات</option>
                <option value="active">نشط</option>
                <option value="suspended">موقوف</option>
              </BaseSelect>
            </div>
            <div class="md:col-span-2">
              <BaseButton block @click="openCreateBusiness">
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة متجر</span>
              </BaseButton>
            </div>
          </div>

          <SkeletonLoader v-if="loadingBusinesses && businesses.data.length === 0" :rows="4" />
          <EmptyState
            v-else-if="businesses.data.length === 0"
            title="لا توجد متاجر مطابقة"
            description="لم يتم العثور على متاجر مطابقة لمعايير البحث الحالية."
          >
            <template #icon><Store class="w-6 h-6" aria-hidden="true" /></template>
            <template #action>
              <BaseButton size="sm" @click="openCreateBusiness">
                <Plus class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>إضافة متجر</span>
              </BaseButton>
            </template>
          </EmptyState>
          <template v-else>
            <div class="overflow-x-auto">
              <table class="w-full text-sm text-start">
                <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                  <tr>
                    <th class="py-3 px-2 text-start">المتجر</th>
                    <th class="py-3 px-2 text-start">المالك</th>
                    <th class="py-3 px-2 text-center">الحالة</th>
                    <th class="py-3 px-2 text-center">القنوات</th>
                    <th class="py-3 px-2 text-center">الفريق / العملاء</th>
                    <th class="py-3 px-2 text-end">إجراءات</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--border-subtle)]">
                  <tr v-for="b in businesses.data" :key="b.id" class="hover:bg-[var(--bg-elevated)]/60">
                    <td class="py-3 px-2">
                      <div class="font-semibold text-[var(--text-primary)]">{{ b.name }}</div>
                      <div class="text-xs font-mono text-[var(--text-muted)]">#{{ b.id }}</div>
                      <div v-if="b.is_suspended && b.suspended_reason" class="text-[11px] text-rose-600 dark:text-rose-400">السبب: {{ b.suspended_reason }}</div>
                    </td>
                    <td class="py-3 px-2">
                      <div class="text-sm">{{ b.user?.name || 'غير معروف' }}</div>
                      <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ b.user?.email }}</div>
                    </td>
                    <td class="py-3 px-2 text-center">
                      <BaseBadge :tone="b.is_suspended ? 'danger' : 'success'">{{ b.is_suspended ? 'موقوف' : 'نشط' }}</BaseBadge>
                    </td>
                    <td class="py-3 px-2 text-center">
                      <div class="inline-flex gap-1 font-mono text-[10px]" dir="ltr">
                        <span v-if="b.whatsapp_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold">WA</span>
                        <span v-if="b.telegram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-sky-500/15 text-sky-700 dark:text-sky-300 font-bold">TG</span>
                        <span v-if="b.facebook_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold">FB</span>
                        <span v-if="b.instagram_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-pink-500/15 text-pink-700 dark:text-pink-300 font-bold">IG</span>
                        <span v-if="b.tiktok_account?.status === 'connected'" class="px-1.5 py-0.5 rounded bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 font-bold">TT</span>
                      </div>
                    </td>
                    <td class="py-3 px-2 text-center font-mono text-xs">
                      <button type="button" @click="openTeamModal(b)" class="underline text-[var(--accent-primary)] cursor-pointer font-bold">
                        {{ b.team_members_count || 0 }} عضو
                      </button>
                      <span class="mx-1 text-[var(--text-muted)]">•</span>
                      <span>{{ b.contacts_count || 0 }} عميل</span>
                    </td>
                    <td class="py-3 px-2 text-end">
                      <div class="flex items-center justify-end gap-1.5">
                        <BaseButton size="sm" :loading="impersonatingId === b.id" @click="impersonateBusiness(b.id)">
                          <LogIn class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
                          <span>دخول</span>
                        </BaseButton>
                        <BaseButton size="sm" variant="soft" @click="openAiWallet(b)">AI</BaseButton>
                        <button type="button" @click="openSuspendModal('business', b)" :title="b.is_suspended ? 'تفعيل المتجر' : 'إيقاف المتجر'" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg cursor-pointer" :class="b.is_suspended ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300'">
                          <CheckCircle v-if="b.is_suspended" class="w-4 h-4" aria-hidden="true" />
                          <Ban v-else class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="openEditBusiness(b)" title="تعديل" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-[var(--bg-elevated)] cursor-pointer">
                          <Pencil class="w-4 h-4" aria-hidden="true" />
                        </button>
                        <button type="button" @click="deleteBusiness(b)" title="حذف" class="min-w-[36px] min-h-[36px] flex items-center justify-center rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 cursor-pointer">
                          <Trash2 class="w-4 h-4" aria-hidden="true" />
                        </button>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <div v-if="(businesses.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)] text-xs">
            <span>صفحة {{ businesses.current_page }} من {{ businesses.last_page }}</span>
            <div class="flex gap-2">
              <BaseButton size="sm" variant="secondary" :disabled="businesses.current_page <= 1" @click="fetchBusinesses(businesses.current_page - 1)">السابق</BaseButton>
              <BaseButton size="sm" variant="secondary" :disabled="businesses.current_page >= businesses.last_page" @click="fetchBusinesses(businesses.current_page + 1)">التالي</BaseButton>
            </div>
          </div>
        </BaseCard>
      </div>

      <!-- Suspend User/Business Modal -->
      <BaseModal
        :show="suspendModalOpen"
        max-width="md"
        :title="suspendTarget?.is_suspended ? 'إعادة تفعيل الحساب/المتجر' : (suspendTargetType === 'user' ? 'إيقاف حساب مستخدم' : 'إيقاف متجر')"
        @close="suspendModalOpen = false"
      >
        <form id="suspend-form" @submit.prevent="submitSuspend" class="space-y-4">
          <p class="text-sm text-[var(--text-secondary)]">
            <template v-if="suspendTarget?.is_suspended">
              هل تريد إعادة تفعيل <strong>{{ suspendTarget?.name }}</strong> والسماح له بالوصول مجدداً؟
            </template>
            <template v-else>
              سيتم منع <strong>{{ suspendTarget?.name }}</strong> من الوصول فوراً
              <span v-if="suspendTargetType === 'user'"> وإبطال جميع جلساته النشطة (Tokens)</span>.
            </template>
          </p>
          <div v-if="!suspendTarget?.is_suspended">
            <InputLabel for="suspend-reason" value="سبب الإيقاف (يظهر للمستخدم)" class="mb-1.5" />
            <TextInput id="suspend-reason" v-model="suspendReason" type="text" placeholder="مخالفة السياسات / تأخر سداد..." />
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="suspendModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="suspend-form" :variant="suspendTarget?.is_suspended ? 'primary' : 'danger'" :loading="savingModal">
              {{ suspendTarget?.is_suspended ? 'تأكيد إعادة التفعيل' : 'تأكيد الإيقاف' }}
            </BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Subscription Override Modal -->
      <BaseModal
        :show="subOverrideModalOpen"
        max-width="md"
        :title="`تعديل اشتراك: ${subOverrideUser?.name || ''}`"
        @close="subOverrideModalOpen = false"
      >
        <form id="sub-override-form" @submit.prevent="submitSubOverride" class="space-y-4">
          <div>
            <InputLabel for="sub-ov-status" value="حالة الاشتراك" class="mb-1.5" />
            <BaseSelect id="sub-ov-status" v-model="subOverrideForm.status">
              <option value="active">نشط (active)</option>
              <option value="trial">تجريبي (trial)</option>
              <option value="frozen">مجمد (frozen)</option>
              <option value="expired">منتهي (expired)</option>
              <option value="cancelled">ملغي (cancelled)</option>
            </BaseSelect>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <InputLabel for="sub-ov-days" value="تمديد بالأيام (+)" class="mb-1.5" />
              <TextInput id="sub-ov-days" v-model="subOverrideForm.extend_days" type="number" min="1" class="font-mono" placeholder="مثال: 30" />
            </div>
            <div>
              <InputLabel for="sub-ov-ends" value="أو تاريخ انتهاء محدد" class="mb-1.5" />
              <TextInput id="sub-ov-ends" v-model="subOverrideForm.ends_at" type="date" class="font-mono" />
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <InputLabel for="sub-ov-msg" value="حد الرسائل (فارغ = ∞)" class="mb-1.5" />
              <TextInput id="sub-ov-msg" v-model="subOverrideForm.messages_limit" type="number" min="0" class="font-mono" />
            </div>
            <div>
              <InputLabel for="sub-ov-ai" value="حد AI (فارغ = ∞)" class="mb-1.5" />
              <TextInput id="sub-ov-ai" v-model="subOverrideForm.ai_messages_limit" type="number" min="0" class="font-mono" />
            </div>
          </div>
          <div>
            <InputLabel for="sub-ov-extra" value="متاجر إضافية مسموحة" class="mb-1.5" />
            <TextInput id="sub-ov-extra" v-model="subOverrideForm.extra_businesses_limit" type="number" min="0" class="font-mono" />
          </div>
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input v-model="subOverrideForm.reset_usage" type="checkbox" class="rounded w-4 h-4" />
            <span>تصفير العدادات المستخدمة لهذا الشهر</span>
          </label>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="subOverrideModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="sub-override-form" :loading="savingModal">حفظ التغييرات</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Store Team Members Modal -->
      <BaseModal :show="teamModalOpen" max-width="lg" :title="`فريق عمل متجر: ${teamBusiness?.name || ''}`" @close="teamModalOpen = false">
        <div v-if="loadingTeam" class="py-8 text-center text-sm text-[var(--text-secondary)]">جاري التحميل...</div>
        <div v-else-if="teamMembers.length === 0" class="py-8 text-center text-sm text-[var(--text-secondary)]">لا يوجد أعضاء فريق مرتبطين بهذا المتجر.</div>
        <div v-else class="divide-y divide-[var(--border-subtle)]">
          <div v-for="m in teamMembers" :key="m.id" class="py-3 flex items-center justify-between gap-3">
            <div>
              <div class="font-semibold text-sm">{{ m.name }}</div>
              <div class="text-xs font-mono text-[var(--text-muted)]" dir="ltr">{{ m.email }}</div>
            </div>
            <div class="flex items-center gap-2">
              <BaseBadge tone="primary">{{ m.role }}</BaseBadge>
              <BaseBadge :tone="m.is_active ? 'success' : 'danger'">{{ m.is_active ? 'نشط' : 'معطل' }}</BaseBadge>
            </div>
          </div>
        </div>
      </BaseModal>

      <!-- Create/Edit User Modal -->
      <BaseModal :show="userModalOpen" max-width="md" :title="userModalMode === 'create' ? 'إضافة مستخدم جديد' : 'تعديل المستخدم'" @close="userModalOpen = false">
        <form id="t-user-form" @submit.prevent="submitUserForm" class="space-y-4">
          <div>
            <InputLabel for="tu-name" value="الاسم" class="mb-1.5" />
            <TextInput id="tu-name" v-model="userForm.name" type="text" required />
            <InputError :message="userFormErrors.name" />
          </div>
          <div>
            <InputLabel for="tu-email" value="البريد الإلكتروني" class="mb-1.5" />
            <TextInput id="tu-email" v-model="userForm.email" type="email" dir="ltr" class="font-mono" required />
            <InputError :message="userFormErrors.email" />
          </div>
          <div>
            <InputLabel for="tu-pass" :value="userModalMode === 'edit' ? 'كلمة المرور (اختياري)' : 'كلمة المرور'" class="mb-1.5" />
            <TextInput id="tu-pass" v-model="userForm.password" type="password" dir="ltr" :required="userModalMode === 'create'" />
            <InputError :message="userFormErrors.password" />
          </div>
          <div>
            <InputLabel for="tu-plan" value="الباقة (اختياري)" class="mb-1.5" />
            <BaseSelect id="tu-plan" v-model="userForm.plan_id">
              <option value="">بدون باقة</option>
              <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
            </BaseSelect>
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="userModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="t-user-form" :loading="savingModal">حفظ</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Assign Plan Modal -->
      <BaseModal :show="assignPlanModalOpen" max-width="md" :title="`تعيين باقة: ${selectedUserForPlan?.name || ''}`" @close="assignPlanModalOpen = false">
        <form id="t-assign-plan" @submit.prevent="submitAssignPlan" class="space-y-4">
          <div>
            <InputLabel for="tap-plan" value="الباقة" class="mb-1.5" />
            <BaseSelect id="tap-plan" v-model="assignPlanForm.plan_id" required>
              <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }} ({{ p.price_monthly }} ج.م/شهر)</option>
            </BaseSelect>
          </div>
          <div>
            <InputLabel for="tap-months" value="المدة بالأشهر" class="mb-1.5" />
            <TextInput id="tap-months" v-model="assignPlanForm.duration_months" type="number" min="1" max="120" required class="font-mono" />
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="assignPlanModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="t-assign-plan" :loading="savingModal">تفعيل</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- User Wallet Adjust Modal -->
      <BaseModal :show="userWalletModalOpen" max-width="md" :title="`محفظة: ${walletTargetUser?.name || ''}`" @close="userWalletModalOpen = false">
        <form id="t-uw-form" @submit.prevent="submitUserWallet" class="space-y-4">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <InputLabel for="tuw-type" value="النوع" class="mb-1.5" />
              <BaseSelect id="tuw-type" v-model="userWalletForm.balance_type">
                <option value="wallet">المحفظة الأساسية</option>
                <option value="free_ai">رصيد AI المجاني</option>
              </BaseSelect>
            </div>
            <div>
              <InputLabel for="tuw-op" value="العملية" class="mb-1.5" />
              <BaseSelect id="tuw-op" v-model="userWalletForm.operation">
                <option value="credit">إضافة (+)</option>
                <option value="debit">خصم (-)</option>
                <option value="set">تعيين (=)</option>
              </BaseSelect>
            </div>
          </div>
          <div>
            <InputLabel for="tuw-amt" value="المبلغ (ج.م)" class="mb-1.5" />
            <TextInput id="tuw-amt" v-model="userWalletForm.amount" type="number" step="0.01" min="0" dir="ltr" class="font-mono" required />
          </div>
          <div>
            <InputLabel for="tuw-desc" value="الوصف" class="mb-1.5" />
            <TextInput id="tuw-desc" v-model="userWalletForm.description" type="text" />
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="userWalletModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="t-uw-form" :loading="savingModal">تنفيذ</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Create/Edit Business Modal -->
      <BaseModal :show="businessModalOpen" max-width="md" :title="businessModalMode === 'create' ? 'إضافة متجر جديد' : 'تعديل المتجر'" @close="businessModalOpen = false">
        <form id="t-biz-form" @submit.prevent="submitBusinessForm" class="space-y-4">
          <div>
            <InputLabel for="tb-name" value="اسم المتجر" class="mb-1.5" />
            <TextInput id="tb-name" v-model="businessForm.name" type="text" required />
            <InputError :message="businessFormErrors.name" />
          </div>
          <div>
            <InputLabel for="tb-owner" value="المالك" class="mb-1.5" />
            <BaseSelect id="tb-owner" v-model="businessForm.user_id" required>
              <option v-for="u in allUsersSimple" :key="u.id" :value="u.id">{{ u.name }} ({{ u.email }})</option>
            </BaseSelect>
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="businessModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="t-biz-form" :loading="savingModal">حفظ</BaseButton>
          </div>
        </template>
      </BaseModal>

      <!-- Business AI Wallet Modal -->
      <BaseModal :show="aiWalletModalOpen" max-width="md" :title="`رصيد AI لمتجر: ${aiWalletBusiness?.name || ''}`" @close="aiWalletModalOpen = false">
        <form id="t-aiw-form" @submit.prevent="submitAiWallet" class="space-y-4">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <InputLabel for="taiw-type" value="النوع" class="mb-1.5" />
              <BaseSelect id="taiw-type" v-model="aiWalletForm.balance_type">
                <option value="paid">مدفوع (Paid)</option>
                <option value="free">مجاني (Free)</option>
              </BaseSelect>
            </div>
            <div>
              <InputLabel for="taiw-op" value="العملية" class="mb-1.5" />
              <BaseSelect id="taiw-op" v-model="aiWalletForm.operation">
                <option value="add">إضافة / خصم (+/-)</option>
                <option value="set">تعيين (=)</option>
              </BaseSelect>
            </div>
          </div>
          <div>
            <InputLabel for="taiw-amt" value="المبلغ (ج.م)" class="mb-1.5" />
            <TextInput id="taiw-amt" v-model="aiWalletForm.amount" type="number" step="0.01" dir="ltr" class="font-mono" required />
          </div>
        </form>
        <template #footer>
          <div class="flex justify-end gap-2">
            <BaseButton variant="secondary" @click="aiWalletModalOpen = false">إلغاء</BaseButton>
            <BaseButton type="submit" form="t-aiw-form" :loading="savingModal">تحديث</BaseButton>
          </div>
        </template>
      </BaseModal>
    </AdminLayout>
  </ion-page>
</template>

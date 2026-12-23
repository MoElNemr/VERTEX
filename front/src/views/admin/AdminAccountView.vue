<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import api from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import { showToast, showConfirm } from '@/services/notifications';
import { UserCog, KeyRound, Laptop, LogOut, Save } from 'lucide-vue-next';

const authStore = useAuthStore();
const activeTab = ref('profile');
const loading = ref(true);
const savingProfile = ref(false);
const savingPassword = ref(false);
const revokingId = ref(null);
const revokingOthers = ref(false);

const profileForm = reactive({ name: '', email: '' });
const savedProfile = ref(JSON.stringify({ name: '', email: '' }));
const profileErrors = ref({});

const passwordForm = reactive({ current_password: '', password: '', password_confirmation: '' });
const passwordErrors = ref({});

const tokens = ref([]);
const recentAuditLogs = ref([]);

const isProfileDirty = computed(() => JSON.stringify({ name: profileForm.name, email: profileForm.email }) !== savedProfile.value);
const isPasswordDirty = computed(() => Boolean(passwordForm.current_password || passwordForm.password || passwordForm.password_confirmation));

const tabs = computed(() => [
  { id: 'profile', label: 'البيانات الشخصية', icon: UserCog, dirty: isProfileDirty.value },
  { id: 'password', label: 'كلمة المرور', icon: KeyRound, dirty: isPasswordDirty.value },
  { id: 'sessions', label: 'الجلسات النشطة', icon: Laptop, badge: tokens.value.length },
]);

const fetchAccount = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/admin/account');
    const payload = data?.data || {};
    if (payload.user) {
      profileForm.name = payload.user.name || '';
      profileForm.email = payload.user.email || '';
      savedProfile.value = JSON.stringify({ name: profileForm.name, email: profileForm.email });
    }
    tokens.value = payload.tokens || [];
    recentAuditLogs.value = payload.recentAuditLogs || [];
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل بيانات الحساب.', 'error');
  } finally {
    loading.value = false;
  }
};

const saveProfile = async () => {
  savingProfile.value = true;
  profileErrors.value = {};
  try {
    const { data } = await api.patch('/admin/account/profile', {
      name: profileForm.name.trim(),
      email: profileForm.email.trim(),
    });
    if (data.data?.user && authStore.user) {
      authStore.user = { ...authStore.user, ...data.data.user };
    }
    profileForm.name = data.data?.user?.name ?? profileForm.name;
    profileForm.email = data.data?.user?.email ?? profileForm.email;
    savedProfile.value = JSON.stringify({ name: profileForm.name, email: profileForm.email });
    showToast(data.message || 'تم تحديث بيانات حسابك بنجاح.', 'success');
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      profileErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر تحديث البيانات.', 'error');
    }
  } finally {
    savingProfile.value = false;
  }
};

const savePassword = async () => {
  savingPassword.value = true;
  passwordErrors.value = {};
  try {
    const { data } = await api.put('/admin/account/password', { ...passwordForm });
    passwordForm.current_password = '';
    passwordForm.password = '';
    passwordForm.password_confirmation = '';
    showToast(data.message || 'تم تغيير كلمة المرور بنجاح.', 'success');
  } catch (err) {
    if (err.response?.status === 422 && err.response?.data?.errors) {
      passwordErrors.value = err.response.data.errors;
    } else {
      showToast(err.response?.data?.message || 'تعذر تغيير كلمة المرور.', 'error');
    }
  } finally {
    savingPassword.value = false;
  }
};

const revokeSession = async (token) => {
  const ok = await showConfirm({
    header: 'إنهاء الجلسة',
    message: `هل تريد إنهاء الجلسة "${token.name}"؟`,
    confirmText: 'إنهاء',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;
  revokingId.value = token.id;
  try {
    const { data } = await api.delete(`/admin/account/sessions/${token.id}`);
    showToast(data.message || 'تم إنهاء الجلسة.', 'success');
    await fetchAccount();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إنهاء الجلسة.', 'error');
  } finally {
    revokingId.value = null;
  }
};

const revokeOthers = async () => {
  const ok = await showConfirm({
    header: 'إنهاء باقي الجلسات',
    message: 'سيتم تسجيل الخروج من جميع الأجهزة الأخرى والإبقاء على جلستك الحالية فقط.',
    confirmText: 'إنهاء الكل',
    cancelText: 'إلغاء',
    destructive: true,
  });
  if (!ok) return;
  revokingOthers.value = true;
  try {
    const { data } = await api.post('/admin/account/sessions/revoke-others');
    showToast(data.message || 'تم إنهاء باقي الجلسات.', 'success');
    await fetchAccount();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إنهاء الجلسات.', 'error');
  } finally {
    revokingOthers.value = false;
  }
};

onIonViewWillEnter(() => {
  document.title = 'الحساب الشخصي — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'الحساب الشخصي — الإدارة العليا - Vertex';
  fetchAccount();
});
</script>

<template>
  <ion-page>
    <AdminLayout>
      <div class="space-y-5">
        <BaseCard class="space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">الحساب الشخصي للمشرف العام</h1>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">إدارة بياناتك الشخصية، كلمة المرور، وجلسات تسجيل الدخول النشطة</p>
            </div>
            <BaseBadge tone="warning">Super Admin</BaseBadge>
          </div>
          <AdminTabsBar v-model="activeTab" :tabs="tabs" />
        </BaseCard>

        <SkeletonLoader v-if="loading" :rows="3" />

        <BaseCard v-else-if="activeTab === 'profile'" class="max-w-2xl space-y-5">
          <form @submit.prevent="saveProfile" class="space-y-4">
            <div>
              <InputLabel for="adm-name" value="الاسم الكامل" class="mb-1.5" />
              <TextInput id="adm-name" v-model="profileForm.name" type="text" required />
              <InputError :message="profileErrors.name?.[0]" />
            </div>
            <div>
              <InputLabel for="adm-email" value="البريد الإلكتروني" class="mb-1.5" />
              <TextInput id="adm-email" v-model="profileForm.email" type="email" dir="ltr" class="font-mono" required />
              <InputError :message="profileErrors.email?.[0]" />
            </div>
            <div class="flex items-center justify-between gap-3 pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="isProfileDirty" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" />
                توجد تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">كافة التعديلات محفوظة</span>
              <BaseButton type="submit" :loading="savingProfile" :disabled="!isProfileDirty">
                <Save class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>حفظ البيانات</span>
              </BaseButton>
            </div>
          </form>
        </BaseCard>

        <BaseCard v-else-if="activeTab === 'password'" class="max-w-2xl space-y-5">
          <form @submit.prevent="savePassword" class="space-y-4">
            <div>
              <InputLabel for="adm-cur-pass" value="كلمة المرور الحالية" class="mb-1.5" />
              <TextInput id="adm-cur-pass" v-model="passwordForm.current_password" type="password" dir="ltr" class="font-mono" required />
              <InputError :message="passwordErrors.current_password?.[0]" />
            </div>
            <div>
              <InputLabel for="adm-new-pass" value="كلمة المرور الجديدة" class="mb-1.5" />
              <TextInput id="adm-new-pass" v-model="passwordForm.password" type="password" dir="ltr" class="font-mono" minlength="8" required />
              <InputError :message="passwordErrors.password?.[0]" />
            </div>
            <div>
              <InputLabel for="adm-conf-pass" value="تأكيد كلمة المرور الجديدة" class="mb-1.5" />
              <TextInput id="adm-conf-pass" v-model="passwordForm.password_confirmation" type="password" dir="ltr" class="font-mono" minlength="8" required />
            </div>
            <div class="flex items-center justify-between gap-3 pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="isPasswordDirty" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" />
                توجد تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">أدخل كلمة المرور الحالية والجديدة</span>
              <BaseButton type="submit" :loading="savingPassword" :disabled="!isPasswordDirty">
                <Save class="w-4 h-4 shrink-0" aria-hidden="true" />
                <span>تغيير كلمة المرور</span>
              </BaseButton>
            </div>
          </form>
        </BaseCard>

        <BaseCard v-else class="space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-bold">الجلسات النشطة</h2>
            <BaseButton
              size="sm"
              variant="danger"
              :loading="revokingOthers"
              :disabled="tokens.filter((t) => !t.is_current).length === 0"
              @click="revokeOthers"
            >
              <LogOut class="w-3.5 h-3.5 shrink-0" aria-hidden="true" />
              <span>إنهاء باقي الجلسات</span>
            </BaseButton>
          </div>
          <div v-if="tokens.length === 0" class="py-8 text-center text-sm text-[var(--text-secondary)]">لا توجد جلسات مسجلة.</div>
          <div v-else class="divide-y divide-[var(--border-subtle)]">
            <div v-for="token in tokens" :key="token.id" class="py-3 flex flex-wrap items-center justify-between gap-3">
              <div>
                <div class="flex items-center gap-2">
                  <span class="font-semibold text-sm font-mono" dir="ltr">{{ token.name }}</span>
                  <BaseBadge v-if="token.is_current" tone="success">الجلسة الحالية</BaseBadge>
                </div>
                <div class="text-xs text-[var(--text-muted)] mt-0.5 font-mono">
                  آخر استخدام: {{ token.last_used_at ? new Date(token.last_used_at).toLocaleString('ar-EG') : '—' }}
                </div>
              </div>
              <BaseButton
                v-if="!token.is_current"
                size="sm"
                variant="danger"
                :loading="revokingId === token.id"
                @click="revokeSession(token)"
              >
                <span>إنهاء</span>
              </BaseButton>
            </div>
          </div>
        </BaseCard>
      </div>
    </AdminLayout>
  </ion-page>
</template>

<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import DangerButton from '@/components/DangerButton.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
import NotificationPreferencesCard from '@/components/notifications/NotificationPreferencesCard.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import { Loader2 } from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const loading = ref(true);
const mustVerifyEmail = ref(false);
const verificationSent = ref(false);

const name = ref('');
const email = ref('');
const profileProcessing = ref(false);
const profileErrors = ref({});
const profileSaved = ref(false);

const currentPassword = ref('');
const newPassword = ref('');
const newPasswordConfirmation = ref('');
const passwordProcessing = ref(false);
const passwordErrors = ref({});
const passwordSaved = ref(false);

const confirmingUserDeletion = ref(false);
const deletePassword = ref('');
const deleteProcessing = ref(false);
const deleteErrors = ref({});
const deletePasswordInput = ref(null);

async function loadProfile() {
  loading.value = true;
  try {
    const { data } = await api.get('/profile');
    const user = data?.data?.user || authStore.user || {};
    name.value = user.name || '';
    email.value = user.email || '';
    mustVerifyEmail.value = Boolean(data?.data?.mustVerifyEmail);
  } catch {
    const user = authStore.user || {};
    name.value = user.name || '';
    email.value = user.email || '';
  } finally {
    loading.value = false;
  }
}

async function updateProfile() {
  profileProcessing.value = true;
  profileErrors.value = {};
  profileSaved.value = false;
  try {
    const { data } = await api.patch('/profile', {
      name: name.value,
      email: email.value,
    });
    if (data?.data?.user) {
      authStore.user = data.data.user;
    }
    profileSaved.value = true;
    showToast(data?.message || 'تم تحديث بيانات الملف الشخصي بنجاح.');
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      profileErrors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر تحديث البيانات.', 'error');
    }
  } finally {
    profileProcessing.value = false;
  }
}

async function resendVerification() {
  try {
    const { data } = await api.post('/auth/email/verification-notification');
    verificationSent.value = true;
    showToast(data?.message || 'تم إرسال رابط التفعيل إلى بريدك الإلكتروني.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر إرسال رابط التفعيل.', 'error');
  }
}

async function updatePassword() {
  passwordProcessing.value = true;
  passwordErrors.value = {};
  passwordSaved.value = false;
  try {
    const { data } = await api.put('/password', {
      current_password: currentPassword.value,
      password: newPassword.value,
      password_confirmation: newPasswordConfirmation.value,
    });
    currentPassword.value = '';
    newPassword.value = '';
    newPasswordConfirmation.value = '';
    passwordSaved.value = true;
    showToast(data?.message || 'تم تحديث كلمة المرور بنجاح.');
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      passwordErrors.value = responseErrors;
      if (responseErrors.password) {
        newPassword.value = '';
        newPasswordConfirmation.value = '';
      }
      if (responseErrors.current_password) {
        currentPassword.value = '';
      }
    } else {
      showToast(err?.response?.data?.message || 'تعذر تغيير كلمة المرور.', 'error');
    }
  } finally {
    passwordProcessing.value = false;
  }
}

function openDeleteModal() {
  confirmingUserDeletion.value = true;
  deleteErrors.value = {};
  deletePassword.value = '';
  nextTick(() => deletePasswordInput.value?.focus());
}

function closeDeleteModal() {
  confirmingUserDeletion.value = false;
  deletePassword.value = '';
  deleteErrors.value = {};
}

async function deleteAccount() {
  deleteProcessing.value = true;
  deleteErrors.value = {};
  try {
    await api.delete('/profile', { data: { password: deletePassword.value } });
    closeDeleteModal();
    await authStore.clearAuth();
    showToast('تم حذف الحساب نهائياً.', 'info');
    await router.replace({ name: 'login' });
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      deleteErrors.value = responseErrors;
      deletePasswordInput.value?.focus();
    } else {
      showToast(err?.response?.data?.message || 'تعذر حذف الحساب.', 'error');
    }
  } finally {
    deleteProcessing.value = false;
  }
}

onIonViewWillEnter(() => {
  document.title = 'الملف الشخصي - Vertex';
});

onMounted(() => {
  document.title = 'الملف الشخصي - Vertex';
  loadProfile();
});
</script>

<template>
  <ion-page>
    <AppShellLayout>
      <template #header>
        <div class="flex items-center justify-between gap-3">
          <div>
            <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)] tracking-tight">إعدادات الملف الشخصي والحساب</h1>
            <p class="text-sm text-[var(--text-secondary)] mt-0.5">تحديث بياناتك الشخصية، البريد الإلكتروني، وكلمة المرور</p>
          </div>
        </div>
      </template>

      <div v-if="loading" class="py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
        <SkeletonLoader :rows="3" />
      </div>

      <div v-else class="py-6 sm:py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 w-full">
        <!-- Profile Info -->
        <BaseCard>
          <section class="max-w-xl">
            <header>
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">بيانات الحساب الأساسية</h2>
              <p class="mt-1 text-sm text-[var(--text-secondary)]">تحديث الاسم وعنوان البريد الإلكتروني المرتبط بحسابك.</p>
            </header>

            <form @submit.prevent="updateProfile" class="mt-6 space-y-5">
              <div>
                <InputLabel for="profile-name" value="الاسم الكامل" />
                <TextInput
                  id="profile-name"
                  v-model="name"
                  type="text"
                  class="mt-1.5"
                  :invalid="Boolean(profileErrors.name)"
                  required
                  autocomplete="name"
                />
                <InputError class="mt-2" :message="profileErrors.name" />
              </div>

              <div>
                <InputLabel for="profile-email" value="البريد الإلكتروني" />
                <TextInput
                  id="profile-email"
                  v-model="email"
                  type="email"
                  dir="ltr"
                  class="mt-1.5"
                  :invalid="Boolean(profileErrors.email)"
                  required
                  autocomplete="username"
                />
                <InputError class="mt-2" :message="profileErrors.email" />
              </div>

              <div v-if="mustVerifyEmail && authStore.user?.email_verified_at === null" class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/25 space-y-2">
                <p class="text-sm text-amber-800 dark:text-amber-200 leading-relaxed">
                  بريدك الإلكتروني غير موثق بعد.
                </p>
                <button
                  type="button"
                  @click="resendVerification"
                  class="min-h-[44px] inline-flex items-center text-sm font-semibold text-[var(--accent-primary)] underline cursor-pointer"
                >
                  اضغط هنا لإعادة إرسال رابط التفعيل
                </button>
                <div v-show="verificationSent" role="status" class="text-xs font-medium text-emerald-700 dark:text-emerald-300">
                  تم إرسال رابط تفعيل جديد إلى بريدك الإلكتروني.
                </div>
              </div>

              <div class="flex flex-wrap items-center gap-4 pt-1">
                <PrimaryButton :disabled="profileProcessing" :loading="profileProcessing">
                  حفظ التغييرات
                </PrimaryButton>
                <p v-if="profileSaved" role="status" class="text-sm text-emerald-600 dark:text-emerald-400 font-semibold">تم الحفظ بنجاح.</p>
              </div>
            </form>
          </section>
        </BaseCard>

        <!-- Notification Preferences -->
        <BaseCard>
          <NotificationPreferencesCard />
        </BaseCard>

        <!-- Update Password -->
        <BaseCard>
          <section class="max-w-xl">
            <header>
              <h2 class="text-base sm:text-lg font-semibold text-[var(--text-primary)]">تغيير كلمة المرور</h2>
              <p class="mt-1 text-sm text-[var(--text-secondary)]">تأكد من استخدام كلمة مرور قوية وعشوائية للحفاظ على أمان حسابك.</p>
            </header>

            <form @submit.prevent="updatePassword" class="mt-6 space-y-5">
              <div>
                <InputLabel for="current_password" value="كلمة المرور الحالية" />
                <TextInput
                  id="current_password"
                  v-model="currentPassword"
                  type="password"
                  class="mt-1.5"
                  :invalid="Boolean(passwordErrors.current_password)"
                  autocomplete="current-password"
                />
                <InputError :message="passwordErrors.current_password" class="mt-2" />
              </div>

              <div>
                <InputLabel for="new_password" value="كلمة المرور الجديدة" />
                <TextInput
                  id="new_password"
                  v-model="newPassword"
                  type="password"
                  class="mt-1.5"
                  :invalid="Boolean(passwordErrors.password)"
                  autocomplete="new-password"
                />
                <InputError :message="passwordErrors.password" class="mt-2" />
              </div>

              <div>
                <InputLabel for="password_confirmation" value="تأكيد كلمة المرور الجديدة" />
                <TextInput
                  id="password_confirmation"
                  v-model="newPasswordConfirmation"
                  type="password"
                  class="mt-1.5"
                  :invalid="Boolean(passwordErrors.password_confirmation)"
                  autocomplete="new-password"
                />
                <InputError :message="passwordErrors.password_confirmation" class="mt-2" />
              </div>

              <div class="flex flex-wrap items-center gap-4 pt-1">
                <PrimaryButton :disabled="passwordProcessing" :loading="passwordProcessing">
                  تحديث كلمة المرور
                </PrimaryButton>
                <p v-if="passwordSaved" role="status" class="text-sm text-emerald-600 dark:text-emerald-400 font-semibold">تم التحديث بنجاح.</p>
              </div>
            </form>
          </section>
        </BaseCard>

        <!-- Delete Account -->
        <BaseCard class="border-rose-300 dark:border-rose-500/30">
          <section class="max-w-xl space-y-5">
            <header>
              <h2 class="text-base sm:text-lg font-semibold text-rose-700 dark:text-rose-300">حذف الحساب نهائياً</h2>
              <p class="mt-1 text-sm text-[var(--text-secondary)] leading-relaxed">
                عند حذف حسابك، سيتم حذف جميع المتاجر والمحادثات والبيانات المرتبطة به نهائياً ولا يمكن التراجع عن هذا الإجراء.
              </p>
            </header>

            <DangerButton type="button" @click="openDeleteModal">
              حذف الحساب
            </DangerButton>
          </section>
        </BaseCard>
      </div>

      <BaseModal
        :show="confirmingUserDeletion"
        title="تأكيد حذف الحساب نهائياً"
        max-width="md"
        @close="closeDeleteModal"
      >
        <div class="space-y-4">
          <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
            سيؤدي ذلك إلى إزالة كافة البيانات والمحادثات بشكل دائم. يرجى إدخال كلمة المرور لتأكيد الحذف.
          </p>

          <div>
            <InputLabel for="delete-password" value="كلمة المرور" class="sr-only" />
            <TextInput
              id="delete-password"
              ref="deletePasswordInput"
              v-model="deletePassword"
              type="password"
              placeholder="أدخل كلمة المرور للتأكيد"
              :invalid="Boolean(deleteErrors.password)"
              @keyup.enter="deleteAccount"
            />
            <InputError :message="deleteErrors.password" class="mt-2" />
          </div>
        </div>

        <template #footer>
          <div class="flex justify-end gap-3">
            <SecondaryButton type="button" @click="closeDeleteModal">إلغاء</SecondaryButton>
            <DangerButton type="button" :disabled="deleteProcessing" :loading="deleteProcessing" @click="deleteAccount">
              تأكيد حذف الحساب
            </DangerButton>
          </div>
        </template>
      </BaseModal>
    </AppShellLayout>
  </ion-page>
</template>

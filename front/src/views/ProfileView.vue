<script setup>
import { nextTick, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonPage } from '@ionic/vue';
import DangerButton from '@/components/DangerButton.vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import Modal from '@/components/Modal.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import SecondaryButton from '@/components/SecondaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import AppShellLayout from '@/layouts/AppShellLayout.vue';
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

onMounted(() => {
  document.title = 'الملف الشخصي - Vertex';
  loadProfile();
});
</script>

<template>
  <ion-page>
    <AppShellLayout>
      <template #header>
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-lg font-bold text-white">إعدادات الملف الشخصي والحساب</h2>
            <p class="text-xs text-slate-400 mt-0.5">تحديث بياناتك الشخصية، البريد الإلكتروني، وكلمة المرور</p>
          </div>
        </div>
      </template>

      <div v-if="loading" class="py-12 flex items-center justify-center text-xs text-slate-400 gap-2">
        <Loader2 class="w-4 h-4 animate-spin text-blue-400" />
        <span>جاري تحميل بيانات الحساب...</span>
      </div>

      <div v-else class="py-8 max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6 w-full">
        <!-- Profile Info -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl">
          <section class="max-w-xl">
            <header>
              <h2 class="text-base font-bold text-white">بيانات الحساب الأساسية</h2>
              <p class="mt-1 text-xs text-slate-400">تحديث الاسم وعنوان البريد الإلكتروني المرتبط بحسابك.</p>
            </header>

            <form @submit.prevent="updateProfile" class="mt-6 space-y-5">
              <div>
                <InputLabel for="profile-name" value="الاسم الكامل" class="!text-slate-300 !text-xs" />
                <TextInput
                  id="profile-name"
                  v-model="name"
                  type="text"
                  class="mt-1.5 block w-full py-2.5 px-3 text-xs"
                  required
                  autocomplete="name"
                />
                <InputError class="mt-2" :message="profileErrors.name" />
              </div>

              <div>
                <InputLabel for="profile-email" value="البريد الإلكتروني" class="!text-slate-300 !text-xs" />
                <TextInput
                  id="profile-email"
                  v-model="email"
                  type="email"
                  dir="ltr"
                  class="mt-1.5 block w-full py-2.5 px-3 text-xs"
                  required
                  autocomplete="username"
                />
                <InputError class="mt-2" :message="profileErrors.email" />
              </div>

              <div v-if="mustVerifyEmail && authStore.user?.email_verified_at === null">
                <p class="mt-2 text-xs text-amber-300">
                  بريدك الإلكتروني غير موثق بعد.
                  <button type="button" @click="resendVerification" class="underline text-blue-400 hover:text-blue-300 ms-1 cursor-pointer">
                    اضغط هنا لإعادة إرسال رابط التفعيل.
                  </button>
                </p>
                <div v-show="verificationSent" class="mt-2 text-xs font-medium text-emerald-400">
                  تم إرسال رابط تفعيل جديد إلى بريدك الإلكتروني.
                </div>
              </div>

              <div class="flex items-center gap-4">
                <PrimaryButton :disabled="profileProcessing">
                  <Loader2 v-if="profileProcessing" class="w-3.5 h-3.5 animate-spin me-1.5" />
                  <span>حفظ التغييرات</span>
                </PrimaryButton>
                <p v-if="profileSaved" class="text-xs text-emerald-400 font-semibold">تم الحفظ بنجاح.</p>
              </div>
            </form>
          </section>
        </div>

        <!-- Update Password -->
        <div class="bg-slate-900/90 border border-slate-800 rounded-2xl p-6 shadow-xl">
          <section class="max-w-xl">
            <header>
              <h2 class="text-base font-bold text-white">تغيير كلمة المرور</h2>
              <p class="mt-1 text-xs text-slate-400">تأكد من استخدام كلمة مرور قوية وعشوائية للحفاظ على أمان حسابك.</p>
            </header>

            <form @submit.prevent="updatePassword" class="mt-6 space-y-5">
              <div>
                <InputLabel for="current_password" value="كلمة المرور الحالية" class="!text-slate-300 !text-xs" />
                <TextInput
                  id="current_password"
                  v-model="currentPassword"
                  type="password"
                  class="mt-1.5 block w-full py-2.5 px-3 text-xs"
                  autocomplete="current-password"
                />
                <InputError :message="passwordErrors.current_password" class="mt-2" />
              </div>

              <div>
                <InputLabel for="new_password" value="كلمة المرور الجديدة" class="!text-slate-300 !text-xs" />
                <TextInput
                  id="new_password"
                  v-model="newPassword"
                  type="password"
                  class="mt-1.5 block w-full py-2.5 px-3 text-xs"
                  autocomplete="new-password"
                />
                <InputError :message="passwordErrors.password" class="mt-2" />
              </div>

              <div>
                <InputLabel for="password_confirmation" value="تأكيد كلمة المرور الجديدة" class="!text-slate-300 !text-xs" />
                <TextInput
                  id="password_confirmation"
                  v-model="newPasswordConfirmation"
                  type="password"
                  class="mt-1.5 block w-full py-2.5 px-3 text-xs"
                  autocomplete="new-password"
                />
                <InputError :message="passwordErrors.password_confirmation" class="mt-2" />
              </div>

              <div class="flex items-center gap-4">
                <PrimaryButton :disabled="passwordProcessing">
                  <Loader2 v-if="passwordProcessing" class="w-3.5 h-3.5 animate-spin me-1.5" />
                  <span>تحديث كلمة المرور</span>
                </PrimaryButton>
                <p v-if="passwordSaved" class="text-xs text-emerald-400 font-semibold">تم التحديث بنجاح.</p>
              </div>
            </form>
          </section>
        </div>

        <!-- Delete Account -->
        <div class="bg-slate-900/90 border border-rose-900/40 rounded-2xl p-6 shadow-xl">
          <section class="max-w-xl space-y-5">
            <header>
              <h2 class="text-base font-bold text-rose-400">حذف الحساب نهائياً</h2>
              <p class="mt-1 text-xs text-slate-400 leading-relaxed">
                عند حذف حسابك، سيتم حذف جميع المتاجر والمحادثات والبيانات المرتبطة به نهائياً ولا يمكن التراجع عن هذا الإجراء.
              </p>
            </header>

            <DangerButton type="button" @click="openDeleteModal">
              حذف الحساب
            </DangerButton>
          </section>
        </div>
      </div>

      <Modal :show="confirmingUserDeletion" @close="closeDeleteModal">
        <div class="p-6 bg-slate-900 text-slate-100 border border-slate-800 rounded-2xl">
          <h2 class="text-base font-bold text-white">هل أنت متأكد من رغبتك في حذف الحساب نهائياً؟</h2>
          <p class="mt-2 text-xs text-slate-400 leading-relaxed">
            سيؤدي ذلك إلى إزالة كافة البيانات والمحادثات بشكل دائم. يرجى إدخال كلمة المرور لتأكيد الحذف.
          </p>

          <div class="mt-5">
            <InputLabel for="delete-password" value="كلمة المرور" class="sr-only" />
            <TextInput
              id="delete-password"
              ref="deletePasswordInput"
              v-model="deletePassword"
              type="password"
              class="mt-1 block w-full py-2.5 px-3 text-xs"
              placeholder="أدخل كلمة المرور للتأكيد"
              @keyup.enter="deleteAccount"
            />
            <InputError :message="deleteErrors.password" class="mt-2" />
          </div>

          <div class="mt-6 flex justify-end gap-3">
            <SecondaryButton type="button" @click="closeDeleteModal">إلغاء</SecondaryButton>
            <DangerButton type="button" :disabled="deleteProcessing" @click="deleteAccount">
              <Loader2 v-if="deleteProcessing" class="w-3.5 h-3.5 animate-spin me-1.5" />
              <span>تأكيد حذف الحساب</span>
            </DangerButton>
          </div>
        </div>
      </Modal>
    </AppShellLayout>
  </ion-page>
</template>

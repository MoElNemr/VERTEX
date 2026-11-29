<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { Eye, EyeOff, KeyRound, Loader2, Lock, Mail } from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();

const token = ref(String(route.params.token || ''));
const email = ref(String(route.query.email || ''));
const password = ref('');
const passwordConfirmation = ref('');
const showPassword = ref(false);
const processing = ref(false);
const errors = ref({});

onMounted(() => {
  document.title = 'إعادة تعيين كلمة المرور - Vertex';
});

async function submit() {
  processing.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/auth/reset-password', {
      token: token.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });

    password.value = '';
    passwordConfirmation.value = '';
    showToast(data?.message || 'تمت إعادة تعيين كلمة المرور بنجاح.');
    await router.replace({ name: 'login' });
  } catch (err) {
    password.value = '';
    passwordConfirmation.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر إعادة تعيين كلمة المرور.', 'error');
    }
  } finally {
    processing.value = false;
  }
}
</script>

<template>
  <ion-page>
    <ion-content :fullscreen="true">
      <GuestLayout>
        <div class="mb-6 text-center">
          <h2 class="text-xl font-extrabold text-white tracking-tight">إعادة تعيين كلمة المرور</h2>
          <p class="text-xs text-slate-400 mt-1">أدخل كلمة المرور الجديدة لحسابك للمتابعة</p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <label for="email" class="block text-xs font-semibold text-slate-300 mb-1.5 text-start">
              البريد الإلكتروني
            </label>
            <div class="relative">
              <Mail class="w-4 h-4 text-slate-500 absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                id="email"
                v-model="email"
                type="email"
                required
                autofocus
                autocomplete="username"
                class="w-full ps-10 pe-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition"
              />
            </div>
            <InputError class="mt-1.5" :message="errors.email" />
          </div>

          <div>
            <label for="password" class="block text-xs font-semibold text-slate-300 mb-1.5 text-start">
              كلمة المرور الجديدة
            </label>
            <div class="relative">
              <Lock class="w-4 h-4 text-slate-500 absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="new-password"
                placeholder="••••••••"
                class="w-full ps-10 pe-10 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                class="absolute end-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-300 transition cursor-pointer"
              >
                <EyeOff v-if="showPassword" class="w-4 h-4" />
                <Eye v-else class="w-4 h-4" />
              </button>
            </div>
            <InputError class="mt-1.5" :message="errors.password" />
          </div>

          <div>
            <label for="password_confirmation" class="block text-xs font-semibold text-slate-300 mb-1.5 text-start">
              تأكيد كلمة المرور الجديدة
            </label>
            <div class="relative">
              <Lock class="w-4 h-4 text-slate-500 absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                id="password_confirmation"
                v-model="passwordConfirmation"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="new-password"
                placeholder="••••••••"
                class="w-full ps-10 pe-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition"
              />
            </div>
            <InputError class="mt-1.5" :message="errors.password_confirmation" />
          </div>

          <button
            type="submit"
            :disabled="processing"
            class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg shadow-blue-600/20 transition disabled:opacity-50 mt-2 cursor-pointer"
          >
            <Loader2 v-if="processing" class="w-4 h-4 animate-spin" />
            <KeyRound v-else class="w-4 h-4" />
            <span>حفظ كلمة المرور الجديدة</span>
          </button>
        </form>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>

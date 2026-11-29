<script setup>
import { onMounted, ref } from 'vue';
import { IonContent, IonPage } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { ArrowRight, Loader2, Mail, Send } from 'lucide-vue-next';

const email = ref('');
const statusMessage = ref('');
const processing = ref(false);
const errors = ref({});

onMounted(() => {
  document.title = 'استعادة كلمة المرور - Vertex';
});

async function submit() {
  processing.value = true;
  errors.value = {};
  statusMessage.value = '';
  try {
    const { data } = await api.post('/auth/forgot-password', { email: email.value });
    statusMessage.value = data?.message || 'تم إرسال رابط استعادة كلمة المرور إلى بريدك الإلكتروني.';
    showToast(statusMessage.value);
  } catch (err) {
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر إرسال رابط الاستعادة.', 'error');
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
          <h2 class="text-xl font-extrabold text-white tracking-tight">استعادة كلمة المرور</h2>
          <p class="text-xs text-slate-400 mt-1">
            أدخل بريدك الإلكتروني وسنرسل لك رابطاً آمناً لإعادة تعيين كلمة المرور
          </p>
        </div>

        <div
          v-if="statusMessage"
          class="mb-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-xs font-semibold text-emerald-400 text-center"
        >
          {{ statusMessage }}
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
                placeholder="name@company.com"
                class="w-full ps-10 pe-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition"
              />
            </div>
            <InputError class="mt-1.5" :message="errors.email" />
          </div>

          <button
            type="submit"
            :disabled="processing"
            class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg shadow-blue-600/20 transition disabled:opacity-50 cursor-pointer"
          >
            <Loader2 v-if="processing" class="w-4 h-4 animate-spin" />
            <Send v-else class="w-4 h-4" />
            <span>إرسال رابط إعادة التعيين</span>
          </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-800/80 text-center text-xs text-slate-400">
          <router-link :to="{ name: 'login' }" class="inline-flex items-center gap-1 font-bold text-blue-400 hover:text-blue-300 transition">
            <ArrowRight class="w-3.5 h-3.5" />
            <span>العودة لصفحة تسجيل الدخول</span>
          </router-link>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>

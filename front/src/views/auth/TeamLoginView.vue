<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonContent, IonPage } from '@ionic/vue';
import Checkbox from '@/components/Checkbox.vue';
import InputError from '@/components/InputError.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { isNativePlatform } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import { Eye, EyeOff, Headphones, Loader2, Lock, LogIn, Mail, ShieldCheck, Store, Users } from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const email = ref('');
const password = ref('');
const remember = ref(false);
const showPassword = ref(false);
const processing = ref(false);
const errors = ref({});

onMounted(() => {
  document.title = 'تسجيل دخول فريق العمل - Vertex';
});

async function submit() {
  processing.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/auth/team/login', {
      email: email.value,
      password: password.value,
      remember: remember.value,
      device_name: isNativePlatform() ? 'vertex-team-mobile' : 'vertex-team-web',
    });

    await authStore.setSession(data.data.token, data.data.bootstrap);
    password.value = '';
    await router.replace({ name: 'inbox.index' });
  } catch (err) {
    password.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'بيانات الدخول غير صحيحة أو الحساب معطل.', 'error');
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
          <h2 class="text-xl font-extrabold text-white tracking-tight">تسجيل دخول فريق العمل</h2>
          <p class="text-xs text-slate-400 mt-1">مرحباً بك! أدخل بياناتك للوصول إلى محادثات ومهام المتاجر المسندة إليك</p>
        </div>

        <div class="grid grid-cols-2 p-1 rounded-xl bg-slate-950/80 border border-slate-800 mb-6 text-xs font-semibold">
          <router-link
            :to="{ name: 'login' }"
            class="flex items-center justify-center gap-1.5 py-1.5 rounded-lg text-slate-400 hover:text-white transition"
          >
            <Store class="w-3.5 h-3.5" />
            <span>صاحب المتجر</span>
          </router-link>
          <button
            type="button"
            class="flex items-center justify-center gap-1.5 py-1.5 rounded-lg bg-blue-600 text-white shadow-sm transition cursor-default"
          >
            <Users class="w-3.5 h-3.5" />
            <span>عضو الفريق</span>
          </button>
        </div>

        <div class="grid grid-cols-3 gap-2 mb-5">
          <div class="flex items-center justify-center gap-1 p-1.5 rounded-lg bg-slate-950/60 border border-slate-800/80 text-[10px] font-medium text-slate-300">
            <ShieldCheck class="w-3 h-3 text-purple-400 shrink-0" />
            <span>مسؤول</span>
          </div>
          <div class="flex items-center justify-center gap-1 p-1.5 rounded-lg bg-slate-950/60 border border-slate-800/80 text-[10px] font-medium text-slate-300">
            <Users class="w-3 h-3 text-amber-400 shrink-0" />
            <span>مشرف</span>
          </div>
          <div class="flex items-center justify-center gap-1 p-1.5 rounded-lg bg-slate-950/60 border border-slate-800/80 text-[10px] font-medium text-slate-300">
            <Headphones class="w-3 h-3 text-emerald-400 shrink-0" />
            <span>وكيل دعم</span>
          </div>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <label for="email" class="block text-xs font-semibold text-slate-300 mb-1.5 text-start">
              البريد الإلكتروني للعمل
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
                placeholder="agent@company.com"
                class="w-full ps-10 pe-3.5 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition text-start"
              />
            </div>
            <InputError class="mt-1.5" :message="errors.email" />
          </div>

          <div>
            <label for="password" class="block text-xs font-semibold text-slate-300 mb-1.5 text-start">
              كلمة المرور
            </label>
            <div class="relative">
              <Lock class="w-4 h-4 text-slate-500 absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
                placeholder="••••••••"
                class="w-full ps-10 pe-10 py-2.5 rounded-xl bg-slate-950 border border-slate-800 text-xs text-white placeholder-slate-500 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition text-start"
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

          <div class="flex items-center justify-between text-xs">
            <label class="flex items-center gap-2 cursor-pointer select-none">
              <Checkbox v-model:checked="remember" />
              <span class="text-slate-400">تذكرني على هذا الجهاز</span>
            </label>
          </div>

          <button
            type="submit"
            :disabled="processing"
            class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg shadow-blue-600/20 transition disabled:opacity-50 cursor-pointer"
          >
            <Loader2 v-if="processing" class="w-4 h-4 animate-spin" />
            <LogIn v-else class="w-4 h-4" />
            <span>تسجيل الدخول للمنصة</span>
          </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-800/80 text-center text-xs text-slate-400">
          <span>أنت مالك المتجر؟ </span>
          <router-link :to="{ name: 'login' }" class="font-bold text-blue-400 hover:text-blue-300 transition ms-1">
            تسجيل الدخول كمالك متجر
          </router-link>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { IonContent, IonPage } from '@ionic/vue';
import Checkbox from '@/components/Checkbox.vue';
import InputError from '@/components/InputError.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { getClientMode, isNativePlatform, openExternalUrl } from '@/services/platform';
import { useAuthStore } from '@/stores/auth';
import { Eye, EyeOff, Loader2, Lock, LogIn, Mail, Store, Users } from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const email = ref('');
const password = ref('');
const remember = ref(false);
const showPassword = ref(false);
const processing = ref(false);
const socialLoading = ref('');
const errors = ref({});

onMounted(async () => {
  document.title = 'تسجيل الدخول - Vertex';
  try {
    const { data } = await api.get('/public/plans');
    if (typeof data?.data?.google_auth_enabled === 'boolean') {
      authStore.googleAuthEnabled = data.data.google_auth_enabled;
    }
  } catch {
    // ignore public check failure
  }
});

async function submit() {
  processing.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/auth/login', {
      email: email.value,
      password: password.value,
      remember: remember.value,
      device_name: isNativePlatform() ? 'vertex-mobile' : 'vertex-web',
    });

    await authStore.setSession(data.data.token, data.data.bootstrap);
    password.value = '';

    if (authStore.isSuperAdmin) {
      await router.replace({ name: 'admin.overview' });
    } else if (authStore.isTeam) {
      await router.replace({ name: 'inbox.index' });
    } else {
      await router.replace({ name: 'dashboard' });
    }
  } catch (err) {
    password.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'تعذر تسجيل الدخول. تأكد من بياناتك.', 'error');
    }
  } finally {
    processing.value = false;
  }
}

async function loginWithProvider(provider) {
  if (socialLoading.value) return;
  socialLoading.value = provider;
  try {
    const client = getClientMode();
    const { data } = await api.get(`/auth/${provider}/url`, { params: { client } });
    const url = data?.data?.url;
    if (!url) {
      showToast('تعذر تجهيز رابط المصادقة الخارجية.', 'error');
      return;
    }
    await openExternalUrl(url);
  } catch (err) {
    showToast(err?.response?.data?.message || 'فشل بدء تسجيل الدخول الخارجي.', 'error');
  } finally {
    socialLoading.value = '';
  }
}
</script>

<template>
  <ion-page>
    <ion-content :fullscreen="true">
      <GuestLayout>
        <div class="mb-6 text-center">
          <h2 class="text-xl font-extrabold text-white tracking-tight">تسجيل دخول صاحب المتجر</h2>
          <p class="text-xs text-slate-400 mt-1">مرحباً بك مجدداً! أدخل بياناتك للوصول إلى لوحة المتاجر</p>
        </div>

        <div class="grid grid-cols-2 p-1 rounded-xl bg-slate-950/80 border border-slate-800 mb-6 text-xs font-semibold">
          <button
            type="button"
            class="flex items-center justify-center gap-1.5 py-1.5 rounded-lg bg-blue-600 text-white shadow-sm transition cursor-default"
          >
            <Store class="w-3.5 h-3.5" />
            <span>صاحب المتجر</span>
          </button>
          <router-link
            :to="{ name: 'team.login' }"
            class="flex items-center justify-center gap-1.5 py-1.5 rounded-lg text-slate-400 hover:text-white transition"
          >
            <Users class="w-3.5 h-3.5" />
            <span>عضو الفريق</span>
          </router-link>
        </div>

        <div class="space-y-2 mb-4">
          <button
            v-if="authStore.googleAuthEnabled"
            type="button"
            :disabled="Boolean(socialLoading)"
            @click="loginWithProvider('google')"
            class="w-full flex items-center justify-center gap-2.5 py-2.5 px-4 rounded-xl bg-slate-950/90 hover:bg-slate-800 border border-slate-700 hover:border-slate-600 text-slate-200 font-bold text-xs transition shadow-sm cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="socialLoading === 'google'" class="w-4 h-4 animate-spin" />
            <svg v-else class="w-4 h-4 shrink-0" viewBox="0 0 24 24">
              <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
              <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
              <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
              <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
            </svg>
            <span>المتابعة باستخدام حساب Google</span>
          </button>

          <button
            type="button"
            :disabled="Boolean(socialLoading)"
            @click="loginWithProvider('facebook')"
            class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-[#1877F2]/10 hover:bg-[#1877F2]/20 border border-[#1877F2]/30 text-[#1877F2] hover:text-[#388af6] font-bold text-xs transition cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="socialLoading === 'facebook'" class="w-4 h-4 animate-spin" />
            <svg v-else class="w-4 h-4 fill-current shrink-0" viewBox="0 0 24 24">
              <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
            </svg>
            <span>المتابعة باستخدام حساب فيسبوك</span>
          </button>

          <div class="relative my-4">
            <div class="absolute inset-0 flex items-center">
              <div class="w-full border-t border-slate-800"></div>
            </div>
            <div class="relative flex justify-center text-[10px] uppercase">
              <span class="bg-slate-900 px-2 text-slate-500 font-semibold">أو بالبريد الإلكتروني</span>
            </div>
          </div>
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

          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label for="password" class="block text-xs font-semibold text-slate-300">كلمة المرور</label>
              <router-link
                :to="{ name: 'password.request' }"
                class="text-[11px] font-semibold text-blue-400 hover:text-blue-300 transition"
              >
                نسيت كلمة المرور؟
              </router-link>
            </div>
            <div class="relative">
              <Lock class="w-4 h-4 text-slate-500 absolute start-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                id="password"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                required
                autocomplete="current-password"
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

          <div class="flex items-center justify-between text-xs">
            <label class="flex items-center gap-2 cursor-pointer select-none">
              <Checkbox v-model:checked="remember" />
              <span class="text-slate-400">تذكر تسجيل دخولي</span>
            </label>
          </div>

          <button
            type="submit"
            :disabled="processing"
            class="w-full flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg shadow-blue-600/20 transition disabled:opacity-50 cursor-pointer"
          >
            <Loader2 v-if="processing" class="w-4 h-4 animate-spin" />
            <LogIn v-else class="w-4 h-4" />
            <span>تسجيل الدخول</span>
          </button>
        </form>

        <div class="mt-6 pt-5 border-t border-slate-800/80 text-center text-xs text-slate-400">
          <span>ليس لديك حساب بعد؟ </span>
          <router-link :to="{ name: 'register' }" class="font-bold text-blue-400 hover:text-blue-300 transition ms-1">
            إنشاء حساب مجاني الآن
          </router-link>
        </div>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>

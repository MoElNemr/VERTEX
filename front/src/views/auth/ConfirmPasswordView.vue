<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage, onIonViewWillEnter } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { ShieldAlert } from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();

const password = ref('');
const processing = ref(false);
const errors = ref({});

function setPageTitle() {
  document.title = 'تأكيد كلمة المرور - Vertex';
}

onIonViewWillEnter(setPageTitle);
onMounted(setPageTitle);

async function submit() {
  processing.value = true;
  errors.value = {};
  try {
    const { data } = await api.post('/auth/confirm-password', { password: password.value });
    password.value = '';
    showToast(data?.message || 'تم تأكيد كلمة المرور بنجاح.');
    const target = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/')
      ? route.query.redirect
      : '/dashboard';
    await router.replace(target);
  } catch (err) {
    password.value = '';
    const responseErrors = err?.response?.data?.errors;
    if (responseErrors) {
      errors.value = responseErrors;
    } else {
      showToast(err?.response?.data?.message || 'كلمة المرور غير صحيحة.', 'error');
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
        <div class="mb-5 text-center space-y-2">
          <div class="w-12 h-12 rounded-2xl bg-amber-50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 text-amber-600 dark:text-amber-400 flex items-center justify-center mx-auto">
            <ShieldAlert class="w-6 h-6" aria-hidden="true" />
          </div>
          <h1 class="text-xl font-bold text-[var(--text-primary)] tracking-tight">تأكيد كلمة المرور</h1>
          <p class="text-sm text-[var(--text-secondary)] leading-relaxed">
            هذه منطقة محمية في النظام. يرجى تأكيد كلمة المرور للمتابعة.
          </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <InputLabel for="password" value="كلمة المرور" class="mb-1.5" />
            <TextInput
              id="password"
              v-model="password"
              type="password"
              :invalid="Boolean(errors.password)"
              required
              autocomplete="current-password"
              autofocus
            />
            <InputError :message="errors.password" />
          </div>

          <PrimaryButton :loading="processing" :disabled="processing" class="w-full">
            تأكيد
          </PrimaryButton>
        </form>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>

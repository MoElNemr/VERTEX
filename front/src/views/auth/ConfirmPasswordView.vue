<script setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { IonContent, IonPage } from '@ionic/vue';
import InputError from '@/components/InputError.vue';
import InputLabel from '@/components/InputLabel.vue';
import PrimaryButton from '@/components/PrimaryButton.vue';
import TextInput from '@/components/TextInput.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';

const route = useRoute();
const router = useRouter();

const password = ref('');
const processing = ref(false);
const errors = ref({});

onMounted(() => {
  document.title = 'تأكيد كلمة المرور - Vertex';
});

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
        <div class="mb-4 text-xs text-slate-300 leading-relaxed">
          هذه منطقة محمية في النظام. يرجى تأكيد كلمة المرور للمتابعة.
        </div>

        <form @submit.prevent="submit" class="space-y-4">
          <div>
            <InputLabel for="password" value="كلمة المرور" class="!text-slate-300 !text-xs" />
            <TextInput
              id="password"
              v-model="password"
              type="password"
              class="mt-1.5 block w-full py-2.5 px-3.5 text-xs"
              required
              autocomplete="current-password"
              autofocus
            />
            <InputError class="mt-2" :message="errors.password" />
          </div>

          <div class="flex justify-end">
            <PrimaryButton :disabled="processing">
              تأكيد
            </PrimaryButton>
          </div>
        </form>
      </GuestLayout>
    </ion-content>
  </ion-page>
</template>

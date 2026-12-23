import { createApp } from 'vue';
import { createPinia } from 'pinia';
import { IonicVue } from '@ionic/vue';
import App from './App.vue';
import router from './router';
import { registerApiHandlers } from './services/api';
import { hideNativeSplash, initNativePlatform } from './services/platform';
import { initPushNotifications } from './services/pushNotifications';
import { useAuthStore } from './stores/auth';
import { useThemeStore } from './stores/theme';
import './assets/main.css';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(IonicVue, {
  mode: 'md',
});
app.use(router);

const authStore = useAuthStore(pinia);
const themeStore = useThemeStore(pinia);

registerApiHandlers({
  onUnauthorized: async () => {
    const isAdminRoute = String(router.currentRoute.value?.name || '').startsWith('admin');
    await authStore.clearAuth();
    if (!router.currentRoute.value?.meta?.public && !router.currentRoute.value?.meta?.requiresGuest) {
      router.replace({ name: isAdminRoute ? 'admin.login' : 'login' });
    }
  },
  onReadOnly: () => {
    authStore.markReadOnly();
  },
  onAccountDisabled: async () => {
    await authStore.clearAuth();
    router.replace({ name: 'team.login' });
  },
  onAccountSuspended: async () => {
    await authStore.clearAuth();
    router.replace({ name: 'login' });
  },
});

async function bootstrap() {
  await themeStore.init();
  await router.isReady();
  await initNativePlatform(router, themeStore.isDark);
  app.mount('#app');
  if (authStore.isAuthenticated) {
    initPushNotifications(router, authStore);
  }
  await hideNativeSplash();
}

bootstrap();

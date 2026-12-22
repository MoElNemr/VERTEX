import { Capacitor } from '@capacitor/core';
import { Preferences } from '@capacitor/preferences';
import { PushNotifications } from '@capacitor/push-notifications';
import api from './api';
import { showToast } from './notifications';
import { isNativePlatform } from './platform';

const FCM_TOKEN_STORAGE_KEY = 'vertex_fcm_token';
let initialized = false;
let activeRouter = null;
let activeAuthStore = null;

const ANDROID_CHANNELS = [
  { id: 'messages', name: 'رسائل العملاء', description: 'إشعارات الرسائل الواردة الجديدة', importance: 4 },
  { id: 'escalations', name: 'تصعيدات عاجلة', description: 'حالات تحتاج تدخل بشري فوري', importance: 5 },
  { id: 'orders', name: 'الطلبات الجديدة', description: 'الطلبات الملتقطة أو المضافة حديثاً', importance: 4 },
  { id: 'billing', name: 'المحفظة والاشتراكات', description: 'حركات الشحن وتفعيل الباقات وتنبيهات الرصيد', importance: 3 },
  { id: 'broadcasts', name: 'إعلانات وتحديثات النظام', description: 'تنبيهات عامة من إدارة المنصة', importance: 3 },
];

export async function navigateFromNotificationData(rawData, router, authStore) {
  const data = rawData && typeof rawData === 'object' ? rawData : {};
  const targetRouter = router || activeRouter;
  const targetAuth = authStore || activeAuthStore;
  if (!targetRouter) return;

  try {
    const bizId = data.business_id ? Number(data.business_id) : null;
    if (bizId && targetAuth && Number(targetAuth.currentBusiness?.id) !== bizId) {
      try {
        const res = await api.post(`/businesses/${bizId}/switch`);
        if (res?.data?.data?.bootstrap) {
          await targetAuth.applyBootstrap(res.data.data.bootstrap);
        } else {
          await targetAuth.fetchBootstrap();
        }
      } catch {
        // Proceed with navigation even if switching fails
      }
    }

    const type = String(data.type || '');
    const deepLink = String(data.route || data.deep_link_route || '');

    if ((type === 'message' || type === 'escalation') && data.conversation_id) {
      await targetRouter.push({
        name: 'inbox.index',
        query: { conversation_id: String(data.conversation_id) },
      });
      return;
    }

    if (type === 'order') {
      await targetRouter.push({ name: 'orders.index' });
      return;
    }

    if (type === 'billing') {
      if (targetAuth?.isOwner) {
        await targetRouter.push({ name: 'subscription.index' });
      } else {
        await targetRouter.push({ name: 'dashboard' });
      }
      return;
    }

    if (deepLink.startsWith('/')) {
      await targetRouter.push(deepLink);
    } else {
      await targetRouter.push({ name: 'dashboard' });
    }
  } catch {
    // Ignore navigation cancellation errors
  }
}

export async function initPushNotifications(router, authStore) {
  activeRouter = router || activeRouter;
  activeAuthStore = authStore || activeAuthStore;

  if (!isNativePlatform() || Capacitor.getPlatform() !== 'android') {
    return;
  }

  if (initialized) {
    try {
      const { value: cachedToken } = await Preferences.get({ key: FCM_TOKEN_STORAGE_KEY });
      if (cachedToken) {
        await api.post('/notifications/devices', {
          token: cachedToken,
          platform: 'android',
          device_name: 'VERTEX Android App',
        });
      }
    } catch {
      // ignore
    }
    return;
  }

  initialized = true;

  try {
    for (const channel of ANDROID_CHANNELS) {
      try {
        await PushNotifications.createChannel({
          id: channel.id,
          name: channel.name,
          description: channel.description,
          importance: channel.importance,
          sound: 'default',
          visibility: 1,
        });
      } catch {
        // ignore unsupported channel errors
      }
    }

    await PushNotifications.addListener('registration', async ({ value: token }) => {
      if (!token) return;
      try {
        await Preferences.set({ key: FCM_TOKEN_STORAGE_KEY, value: token });
        await api.post('/notifications/devices', {
          token,
          platform: 'android',
          device_name: 'VERTEX Android App',
        });
      } catch {
        // ignore registration errors when offline
      }
    });

    await PushNotifications.addListener('registrationError', () => {
      // ignore when Firebase google-services.json is not bundled yet
    });

    await PushNotifications.addListener('pushNotificationReceived', (notification) => {
      if (activeAuthStore) {
        activeAuthStore.unreadNotificationsCount = Number(activeAuthStore.unreadNotificationsCount || 0) + 1;
      }
      const title = notification?.title || 'إشعار جديد';
      const body = notification?.body || '';
      const tone = notification?.data?.type === 'escalation' ? 'warning' : 'info';
      showToast(body ? `${title}: ${body}` : title, tone);
    });

    await PushNotifications.addListener('pushNotificationActionPerformed', async (action) => {
      const data = action?.notification?.data || {};
      await navigateFromNotificationData(data, activeRouter, activeAuthStore);
    });

    let permStatus = await PushNotifications.checkPermissions();
    if (permStatus.receive === 'prompt') {
      permStatus = await PushNotifications.requestPermissions();
    }

    if (permStatus.receive === 'granted') {
      await PushNotifications.register();
    }
  } catch {
    initialized = false;
  }
}

export async function unregisterPushNotifications() {
  if (!isNativePlatform()) return;

  try {
    const { value: token } = await Preferences.get({ key: FCM_TOKEN_STORAGE_KEY });
    if (token) {
      await api.delete('/notifications/devices', { data: { token } });
      await Preferences.remove({ key: FCM_TOKEN_STORAGE_KEY });
    }
  } catch {
    // ignore errors during logout cleanup
  }
}

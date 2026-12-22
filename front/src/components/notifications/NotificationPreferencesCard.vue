<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { useAuthStore } from '@/stores/auth';
import BaseButton from '@/components/ui/BaseButton.vue';
import { Bell, Save } from 'lucide-vue-next';

const authStore = useAuthStore();
const saving = ref(false);

const items = [
  { key: 'messages', title: 'رسائل العملاء الواردة', desc: 'تنبيه فوري عند وصول رسالة جديدة في المحادثات.' },
  { key: 'escalations', title: 'التصعيدات العاجلة', desc: 'أولوية قصوى عند غضب عميل أو وجود شكوى أو إيصال دفع.' },
  { key: 'orders', title: 'الطلبات الجديدة', desc: 'إشعار عند التقاط طلب بالـ AI أو إنشاء طلب يدوي.' },
  { key: 'billing', title: 'المحفظة والاشتراكات', desc: 'تنبيهات الشحن وتفعيل الباقات ونفاد رصيد الـ AI.' },
  { key: 'broadcasts', title: 'إعلانات النظام', desc: 'التنبيهات والتحديثات العامة من إدارة المنصة.' },
];

const prefs = reactive({
  messages: true,
  escalations: true,
  orders: true,
  billing: true,
  broadcasts: true,
});

function hydrateFromStore() {
  const source = authStore.notificationPreferences || {};
  for (const item of items) {
    prefs[item.key] = source[item.key] !== undefined ? Boolean(source[item.key]) : true;
  }
}

async function savePreferences() {
  saving.value = true;
  try {
    const { data } = await api.patch('/notifications/preferences', {
      messages: Boolean(prefs.messages),
      escalations: Boolean(prefs.escalations),
      orders: Boolean(prefs.orders),
      billing: Boolean(prefs.billing),
      broadcasts: Boolean(prefs.broadcasts),
    });
    if (data?.data?.preferences) {
      authStore.notificationPreferences = data.data.preferences;
    }
    showToast(data?.message || 'تم تحديث تفضيلات الإشعارات بنجاح.');
  } catch (err) {
    showToast(err?.response?.data?.message || 'تعذر حفظ تفضيلات الإشعارات.', 'error');
  } finally {
    saving.value = false;
  }
}

onMounted(() => {
  hydrateFromStore();
});
</script>

<template>
  <div class="space-y-4">
    <div class="flex items-center gap-2.5">
      <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center text-indigo-600 dark:text-indigo-400 shrink-0">
        <Bell class="w-4 h-4" aria-hidden="true" />
      </div>
      <div>
        <h3 class="text-sm sm:text-base font-semibold text-[var(--text-primary)]">تفضيلات الإشعارات</h3>
        <p class="text-xs text-[var(--text-secondary)]">اختر قنوات الإشعارات التي ترغب في تلقي تنبيهات لها على جهازك.</p>
      </div>
    </div>

    <div class="space-y-2.5">
      <label
        v-for="item in items"
        :key="item.key"
        class="flex items-center justify-between gap-3 p-3 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] cursor-pointer hover:border-[var(--border-strong)] transition"
      >
        <div class="min-w-0">
          <div class="text-sm font-semibold text-[var(--text-primary)]">{{ item.title }}</div>
          <div class="text-xs text-[var(--text-secondary)] mt-0.5">{{ item.desc }}</div>
        </div>
        <input
          v-model="prefs[item.key]"
          type="checkbox"
          class="w-5 h-5 rounded border-[var(--border-strong)] text-indigo-600 focus:ring-0 cursor-pointer shrink-0"
        />
      </label>
    </div>

    <div class="flex justify-end pt-1">
      <BaseButton :loading="saving" @click="savePreferences">
        <Save v-if="!saving" class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span>{{ saving ? 'جاري الحفظ...' : 'حفظ تفضيلات الإشعارات' }}</span>
      </BaseButton>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseModal from '@/components/ui/BaseModal.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import api from '@/services/api';
import { showToast, showConfirm } from '@/services/notifications';
import { Radio, RefreshCw, Trash2, AlertTriangle, RotateCcw, Search, Eye } from 'lucide-vue-next';

const activeTab = ref('whatsapp');
const loadingWa = ref(true);
const loadingJobs = ref(true);
const waHealth = ref({ node_baileys: false, reverb_websockets: false, queue_worker: false, pending_jobs: 0, failed_jobs: 0 });
const sessions = ref([]);
const busySession = ref('');

const failedJobs = ref({ data: [], current_page: 1, last_page: 1, total: 0 });
const jobSearch = ref('');
const jobPage = ref(1);
let jobTimer = null;

const traceModalOpen = ref(false);
const activeJob = ref(null);

const tabs = computed(() => [
  { id: 'whatsapp', label: 'جلسات واتساب', icon: Radio, badge: sessions.value.length },
  { id: 'jobs', label: 'المهام الفاشلة', icon: AlertTriangle, badge: failedJobs.value.total || 0 },
]);

const fetchWhatsApp = async () => {
  loadingWa.value = true;
  try {
    const { data } = await api.get('/admin/operations/whatsapp');
    waHealth.value = data?.data?.health || waHealth.value;
    sessions.value = data?.data?.sessions || [];
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل جلسات واتساب.', 'error');
  } finally {
    loadingWa.value = false;
  }
};

const fetchFailedJobs = async (pageOverride = null) => {
  if (pageOverride !== null) jobPage.value = pageOverride;
  loadingJobs.value = true;
  try {
    const { data } = await api.get('/admin/operations/failed-jobs', {
      params: { page: jobPage.value, search: jobSearch.value.trim() || undefined },
    });
    failedJobs.value = data?.data?.failedJobs || { data: [], current_page: 1, last_page: 1, total: 0 };
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل المهام الفاشلة.', 'error');
  } finally {
    loadingJobs.value = false;
  }
};

const onJobSearch = () => {
  clearTimeout(jobTimer);
  jobTimer = setTimeout(() => fetchFailedJobs(1), 350);
};

const restartSession = async (sessionId) => {
  const ok = await showConfirm({ header: 'إعادة تشغيل الجلسة', message: `إعادة تشغيل جلسة "${sessionId}"؟`, confirmText: 'إعادة تشغيل', cancelText: 'إلغاء' });
  if (!ok) return;
  busySession.value = sessionId;
  try {
    const { data } = await api.post(`/admin/whatsapp/${encodeURIComponent(sessionId)}/restart`);
    showToast(data.message || 'تمت إعادة التشغيل.', 'success');
    await fetchWhatsApp();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إعادة التشغيل.', 'error');
  } finally {
    busySession.value = '';
  }
};

const disconnectSession = async (sessionId) => {
  const ok = await showConfirm({ header: 'فصل وحذف جلسة واتساب', message: `سيتم فصل "${sessionId}" وحذف ملف المصادقة وتحديث حالتها إلى disconnected.`, confirmText: 'فصل نهائي', cancelText: 'إلغاء', destructive: true });
  if (!ok) return;
  busySession.value = sessionId;
  try {
    const { data } = await api.delete(`/admin/whatsapp/${encodeURIComponent(sessionId)}`);
    showToast(data.message || 'تم فصل الجلسة.', 'success');
    await fetchWhatsApp();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر فصل الجلسة.', 'error');
  } finally {
    busySession.value = '';
  }
};

const retryJob = async (uuid) => {
  try {
    const { data } = await api.post(`/admin/operations/failed-jobs/${encodeURIComponent(uuid)}/retry`);
    showToast(data.message || 'تمت إعادة المحاولة.', 'success');
    await fetchFailedJobs();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر إعادة المحاولة.', 'error');
  }
};

const deleteJob = async (uuid) => {
  try {
    const { data } = await api.delete(`/admin/operations/failed-jobs/${encodeURIComponent(uuid)}`);
    showToast(data.message || 'تم حذف المهمة.', 'success');
    await fetchFailedJobs();
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر حذف المهمة.', 'error');
  }
};

const retryAllJobs = async () => {
  const ok = await showConfirm({ header: 'إعادة محاولة الكل', message: 'جدولة إعادة تشغيل جميع المهام الفاشلة؟', confirmText: 'تنفيذ', cancelText: 'إلغاء' });
  if (!ok) return;
  try {
    const { data } = await api.post('/admin/operations/failed-jobs/retry-all');
    showToast(data.message || 'تمت الجدولة.', 'success');
    await fetchFailedJobs(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر التنفيذ.', 'error');
  }
};

const flushJobs = async () => {
  const ok = await showConfirm({ header: 'مسح جميع المهام الفاشلة', message: 'سيتم حذف سجل المهام الفاشلة نهائياً!', confirmText: 'مسح الكل', cancelText: 'إلغاء', destructive: true });
  if (!ok) return;
  try {
    const { data } = await api.delete('/admin/operations/failed-jobs/flush');
    showToast(data.message || 'تم مسح السجل.', 'success');
    await fetchFailedJobs(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر مسح السجل.', 'error');
  }
};

const openTrace = (job) => {
  activeJob.value = job;
  traceModalOpen.value = true;
};

onIonViewWillEnter(() => {
  document.title = 'العمليات والخوادم — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'العمليات والخوادم — الإدارة العليا - Vertex';
  fetchWhatsApp();
  fetchFailedJobs();
});

onUnmounted(() => {
  clearTimeout(jobTimer);
});
</script>

<template>
  <ion-page>
    <AdminLayout :health="waHealth">
      <div class="space-y-5">
        <BaseCard class="space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">العمليات والخوادم</h1>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">إدارة جلسات WhatsApp (Baileys) ومراقبة المهام الفاشلة</p>
            </div>
            <div class="flex flex-wrap gap-2">
              <BaseBadge :tone="waHealth.node_baileys ? 'success' : 'danger'" dot>Baileys: {{ waHealth.node_baileys ? 'متصل' : 'متوقف' }}</BaseBadge>
              <BaseBadge :tone="waHealth.reverb_websockets ? 'success' : 'warning'" dot>Reverb: {{ waHealth.reverb_websockets ? 'نشط' : 'خامل' }}</BaseBadge>
            </div>
          </div>
          <AdminTabsBar v-model="activeTab" :tabs="tabs" />
        </BaseCard>

        <!-- WHATSAPP TAB -->
        <BaseCard v-if="activeTab === 'whatsapp'" class="space-y-4">
          <div class="flex items-center justify-between gap-3">
            <h2 class="text-base font-bold">جلسات واتساب الحية والمربوطة</h2>
            <BaseButton size="sm" variant="secondary" :loading="loadingWa" @click="fetchWhatsApp">
              <RefreshCw v-if="!loadingWa" class="w-4 h-4 shrink-0" /><span>تحديث</span>
            </BaseButton>
          </div>
          <SkeletonLoader v-if="loadingWa && sessions.length === 0" :rows="3" />
          <EmptyState v-else-if="sessions.length === 0" title="لا توجد جلسات واتساب مسجلة" description="ستظهر هنا جلسات Baileys النشطة والمربوطة بالمتاجر.">
            <template #icon><Radio class="w-6 h-6" aria-hidden="true" /></template>
          </EmptyState>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm text-start">
              <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                <tr>
                  <th class="py-3 px-2 text-start">معرف الجلسة</th>
                  <th class="py-3 px-2 text-start">المتجر / المالك</th>
                  <th class="py-3 px-2 text-center">الهاتف</th>
                  <th class="py-3 px-2 text-center">الحالة</th>
                  <th class="py-3 px-2 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="s in sessions" :key="s.session_id">
                  <td class="py-3 px-2 font-mono text-xs font-bold" dir="ltr">
                    {{ s.session_id }}
                    <span v-if="s.live_on_node" class="ms-1.5 inline-block w-2 h-2 rounded-full bg-emerald-500" title="Live on Baileys"></span>
                  </td>
                  <td class="py-3 px-2">
                    <div class="font-semibold">{{ s.business_name || 'غير مرتبط' }}</div>
                    <div class="text-xs text-[var(--text-muted)]">{{ s.owner_email || '' }}</div>
                  </td>
                  <td class="py-3 px-2 text-center font-mono text-xs" dir="ltr">{{ s.phone_number || '—' }}</td>
                  <td class="py-3 px-2 text-center">
                    <BaseBadge :tone="s.status === 'connected' ? 'success' : s.status === 'disconnected' ? 'neutral' : 'warning'">{{ s.status }}</BaseBadge>
                  </td>
                  <td class="py-3 px-2 text-end">
                    <div class="flex justify-end gap-1.5">
                      <BaseButton size="sm" variant="secondary" :loading="busySession === s.session_id" @click="restartSession(s.session_id)">
                        <RefreshCw class="w-3.5 h-3.5 shrink-0" /><span>إعادة</span>
                      </BaseButton>
                      <BaseButton size="sm" variant="danger" :loading="busySession === s.session_id" @click="disconnectSession(s.session_id)">
                        <Trash2 class="w-3.5 h-3.5 shrink-0" /><span>فصل</span>
                      </BaseButton>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </BaseCard>

        <!-- FAILED JOBS TAB -->
        <BaseCard v-else class="space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="relative flex-1 min-w-[200px] max-w-sm">
              <Search class="w-4 h-4 text-[var(--text-muted)] absolute start-3 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input v-model="jobSearch" @input="onJobSearch" type="search" placeholder="بحث في المهام الفاشلة..." class="w-full min-h-[44px] ps-9 pe-3 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-sm" />
            </div>
            <div class="flex gap-2">
              <BaseButton size="sm" variant="soft" :disabled="(failedJobs.total || 0) === 0" @click="retryAllJobs">
                <RotateCcw class="w-3.5 h-3.5 shrink-0" /><span>إعادة الكل</span>
              </BaseButton>
              <BaseButton size="sm" variant="danger" :disabled="(failedJobs.total || 0) === 0" @click="flushJobs">
                <Trash2 class="w-3.5 h-3.5 shrink-0" /><span>مسح الكل</span>
              </BaseButton>
            </div>
          </div>

          <SkeletonLoader v-if="loadingJobs && failedJobs.data.length === 0" :rows="3" />
          <EmptyState v-else-if="failedJobs.data.length === 0" title="لا توجد مهام فاشلة حالياً" description="جميع مهام الطابور تعمل بدون أخطاء.">
            <template #icon><AlertTriangle class="w-6 h-6 text-emerald-500" aria-hidden="true" /></template>
          </EmptyState>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm text-start">
              <thead class="text-xs text-[var(--text-secondary)] border-b border-[var(--border-subtle)]">
                <tr>
                  <th class="py-3 px-2 text-start">المهمة / الطابور</th>
                  <th class="py-3 px-2 text-start">الخطأ</th>
                  <th class="py-3 px-2 text-center">الوقت</th>
                  <th class="py-3 px-2 text-end">إجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--border-subtle)]">
                <tr v-for="job in failedJobs.data" :key="job.uuid">
                  <td class="py-3 px-2">
                    <div class="font-mono text-xs font-bold" dir="ltr">{{ job.display_name }}</div>
                    <div class="text-[11px] text-[var(--text-muted)] font-mono" dir="ltr">{{ job.queue }} • {{ job.uuid.slice(0, 8) }}</div>
                  </td>
                  <td class="py-3 px-2 text-xs text-rose-600 dark:text-rose-400 max-w-md truncate font-mono" dir="ltr">{{ job.exception_preview }}</td>
                  <td class="py-3 px-2 text-center font-mono text-xs">{{ job.failed_at }}</td>
                  <td class="py-3 px-2 text-end">
                    <div class="flex justify-end gap-1.5">
                      <BaseButton size="sm" variant="secondary" @click="openTrace(job)"><Eye class="w-3.5 h-3.5" /></BaseButton>
                      <BaseButton size="sm" variant="soft" @click="retryJob(job.uuid)"><RotateCcw class="w-3.5 h-3.5" /></BaseButton>
                      <BaseButton size="sm" variant="danger" @click="deleteJob(job.uuid)"><Trash2 class="w-3.5 h-3.5" /></BaseButton>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="(failedJobs.last_page || 1) > 1" class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)] text-xs">
            <span>صفحة {{ failedJobs.current_page }} من {{ failedJobs.last_page }}</span>
            <div class="flex gap-2">
              <BaseButton size="sm" variant="secondary" :disabled="failedJobs.current_page <= 1" @click="fetchFailedJobs(failedJobs.current_page - 1)">السابق</BaseButton>
              <BaseButton size="sm" variant="secondary" :disabled="failedJobs.current_page >= failedJobs.last_page" @click="fetchFailedJobs(failedJobs.current_page + 1)">التالي</BaseButton>
            </div>
          </div>
        </BaseCard>
      </div>

      <BaseModal :show="traceModalOpen" max-width="3xl" :title="activeJob ? `تفاصيل الخطأ: ${activeJob.display_name}` : 'Stack Trace'" @close="traceModalOpen = false">
        <div v-if="activeJob" class="space-y-3">
          <div class="text-xs font-mono text-[var(--text-secondary)]" dir="ltr">UUID: {{ activeJob.uuid }} • Queue: {{ activeJob.queue }}</div>
          <pre dir="ltr" class="p-4 rounded-xl bg-slate-950 text-rose-200 text-xs overflow-auto max-h-[60vh] whitespace-pre-wrap break-words font-mono">{{ activeJob.exception }}</pre>
        </div>
      </BaseModal>
    </AdminLayout>
  </ion-page>
</template>

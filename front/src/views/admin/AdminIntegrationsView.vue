<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { IonPage, onIonViewWillEnter } from '@ionic/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AdminTabsBar from '@/components/admin/AdminTabsBar.vue';
import InputLabel from '@/components/InputLabel.vue';
import TextInput from '@/components/TextInput.vue';
import BaseBadge from '@/components/ui/BaseBadge.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import BaseCard from '@/components/ui/BaseCard.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import SkeletonLoader from '@/components/ui/SkeletonLoader.vue';
import api from '@/services/api';
import { showToast } from '@/services/notifications';
import { Activity, Sparkles, CreditCard, Copy, Check, Save, Bell, Globe, Wallet } from 'lucide-vue-next';

const activeTab = ref('meta');
const loading = ref(true);
const savingApp = ref('');
const copiedItem = ref('');
const checkingOAuthHealth = ref(false);
const oauthHealthResult = ref(null);
const appSettings = ref({ meta: {}, tiktok: {}, google: {}, groq: {}, fawry: {}, manual_gateways: {}, firebase: {} });

const metaForm = reactive({ app_id: '', app_secret: '', config_id: '', oauth_mode: 'production', scopes: '', verify_token: '' });
const tiktokForm = reactive({ client_key: '', client_secret: '', scopes: '' });
const googleForm = reactive({ client_id: '', client_secret: '', enabled: false });
const groqForm = reactive({ api_key: '', model: 'llama-3.3-70b-versatile', enabled: false });
const aiPricingForm = reactive({
  usd_to_egp_rate: 54,
  ai_markup_percentage: 15,
  models: {
    'llama-3.1-8b-instant': { input_price_per_1m_usd: 0.05, output_price_per_1m_usd: 0.08 },
    'llama-3.3-70b-versatile': { input_price_per_1m_usd: 0.59, output_price_per_1m_usd: 0.79 },
  },
});
const fawryForm = reactive({ merchant_code: '', security_key: '', merchant_wallet: '', mode: 'sandbox' });
const manualGatewaysForm = reactive({ instapay_address: '', instapay_name: '', vodafone_cash_number: '' });
const firebaseForm = reactive({ service_account_json: '', enabled: true });

const savedSnapshots = reactive({
  meta: '',
  tiktok: '',
  google: '',
  groq: '',
  ai_pricing: '',
  fawry: '',
  manual: '',
  firebase: '',
});

const snap = (obj) => JSON.stringify(obj);

const dirtyMap = computed(() => ({
  meta: Boolean(savedSnapshots.meta) && snap(metaForm) !== savedSnapshots.meta,
  tiktok: Boolean(savedSnapshots.tiktok) && snap(tiktokForm) !== savedSnapshots.tiktok,
  google: Boolean(savedSnapshots.google) && snap(googleForm) !== savedSnapshots.google,
  groq: Boolean(savedSnapshots.groq) && snap(groqForm) !== savedSnapshots.groq,
  ai_pricing: Boolean(savedSnapshots.ai_pricing) && snap(aiPricingForm) !== savedSnapshots.ai_pricing,
  fawry: Boolean(savedSnapshots.fawry) && snap(fawryForm) !== savedSnapshots.fawry,
  manual: Boolean(savedSnapshots.manual) && snap(manualGatewaysForm) !== savedSnapshots.manual,
  firebase: Boolean(savedSnapshots.firebase) && snap(firebaseForm) !== savedSnapshots.firebase,
}));

const tabs = computed(() => [
  { id: 'meta', label: 'Meta', icon: Globe, dirty: dirtyMap.value.meta },
  { id: 'tiktok', label: 'TikTok', icon: Globe, dirty: dirtyMap.value.tiktok },
  { id: 'google', label: 'Google', icon: Globe, dirty: dirtyMap.value.google },
  { id: 'groq', label: 'Groq AI', icon: Sparkles, dirty: dirtyMap.value.groq },
  { id: 'ai_pricing', label: 'تسعير AI', icon: CreditCard, dirty: dirtyMap.value.ai_pricing },
  { id: 'fawry', label: 'FawryPay', icon: CreditCard, dirty: dirtyMap.value.fawry },
  { id: 'manual', label: 'الشحن اليدوي', icon: Wallet, dirty: dirtyMap.value.manual },
  { id: 'firebase', label: 'Firebase FCM', icon: Bell, dirty: dirtyMap.value.firebase },
  { id: 'health', label: 'فحص OAuth', icon: Activity },
]);

const oauthHealthCards = computed(() => {
  const providers = oauthHealthResult.value?.providers || {};
  return [
    { key: 'meta', label: 'Meta (FB & IG)', data: providers.meta || {} },
    { key: 'tiktok', label: 'TikTok Login Kit', data: providers.tiktok || {} },
    { key: 'google', label: 'Google OAuth', data: providers.google || {} },
  ].filter((item) => Object.keys(item.data).length > 0);
});

const hydrate = (settings, aiPricing) => {
  if (settings) {
    appSettings.value = settings;
    Object.assign(metaForm, {
      app_id: settings.meta?.app_id || '',
      app_secret: '',
      config_id: settings.meta?.config_id || '',
      oauth_mode: settings.meta?.oauth_mode || 'production',
      scopes: settings.meta?.scopes || '',
      verify_token: settings.meta?.verify_token || '',
    });
    savedSnapshots.meta = snap(metaForm);

    Object.assign(tiktokForm, {
      client_key: settings.tiktok?.client_key || '',
      client_secret: '',
      scopes: settings.tiktok?.scopes || '',
    });
    savedSnapshots.tiktok = snap(tiktokForm);

    Object.assign(googleForm, {
      client_id: settings.google?.client_id || '',
      client_secret: '',
      enabled: Boolean(settings.google?.enabled),
    });
    savedSnapshots.google = snap(googleForm);

    Object.assign(groqForm, {
      api_key: '',
      model: settings.groq?.model || 'llama-3.3-70b-versatile',
      enabled: Boolean(settings.groq?.enabled),
    });
    savedSnapshots.groq = snap(groqForm);

    Object.assign(fawryForm, {
      merchant_code: settings.fawry?.merchant_code || '',
      security_key: '',
      merchant_wallet: settings.fawry?.merchant_wallet || '',
      mode: settings.fawry?.mode || 'sandbox',
    });
    savedSnapshots.fawry = snap(fawryForm);

    Object.assign(manualGatewaysForm, {
      instapay_address: settings.manual_gateways?.instapay_address || '',
      instapay_name: settings.manual_gateways?.instapay_name || '',
      vodafone_cash_number: settings.manual_gateways?.vodafone_cash_number || '',
    });
    savedSnapshots.manual = snap(manualGatewaysForm);

    firebaseForm.enabled = settings.firebase?.enabled !== undefined ? Boolean(settings.firebase.enabled) : true;
    firebaseForm.service_account_json = '';
    savedSnapshots.firebase = snap(firebaseForm);
  }
  if (aiPricing) {
    aiPricingForm.usd_to_egp_rate = aiPricing.usd_to_egp_rate ?? 54;
    aiPricingForm.ai_markup_percentage = aiPricing.ai_markup_percentage ?? 15;
    aiPricingForm.models = JSON.parse(JSON.stringify(aiPricing.models || aiPricingForm.models));
    savedSnapshots.ai_pricing = snap(aiPricingForm);
  }
};

const fetchIntegrations = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/admin/integrations');
    hydrate(data?.data?.appSettings, data?.data?.aiPricing);
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر تحميل إعدادات التكاملات.', 'error');
  } finally {
    loading.value = false;
  }
};

const saveSetting = async (key, endpoint, payload, formRef) => {
  savingApp.value = key;
  try {
    const { data } = await api.post(endpoint, payload);
    if (key === 'meta') metaForm.app_secret = '';
    if (key === 'tiktok') tiktokForm.client_secret = '';
    if (key === 'google') googleForm.client_secret = '';
    if (key === 'groq') groqForm.api_key = '';
    if (key === 'fawry') fawryForm.security_key = '';
    if (key === 'firebase') firebaseForm.service_account_json = '';
    savedSnapshots[key] = snap(formRef);
    showToast(data.message || 'تم الحفظ بنجاح.', 'success');
    // Refresh masked previews without clobbering other dirty tabs
    const { data: fresh } = await api.get('/admin/integrations');
    if (fresh?.data?.appSettings) appSettings.value = fresh.data.appSettings;
  } catch (err) {
    showToast(err.response?.data?.message || 'فشل حفظ الإعدادات.', 'error');
  } finally {
    savingApp.value = '';
  }
};

const runOAuthHealth = async () => {
  checkingOAuthHealth.value = true;
  try {
    const { data } = await api.post('/admin/settings/oauth-health');
    oauthHealthResult.value = data.data || null;
    showToast(data.message || 'تم فحص OAuth.', 'success');
  } catch (err) {
    showToast(err.response?.data?.message || 'تعذر فحص OAuth.', 'error');
  } finally {
    checkingOAuthHealth.value = false;
  }
};

const copyText = async (text, key) => {
  if (!text) return;
  try {
    await navigator.clipboard?.writeText(text);
    copiedItem.value = key;
    showToast('تم النسخ.', 'success');
    setTimeout(() => { if (copiedItem.value === key) copiedItem.value = ''; }, 1600);
  } catch {
    showToast('تعذر النسخ التلقائي.', 'error');
  }
};

onIonViewWillEnter(() => {
  document.title = 'التكاملات والمفاتيح — الإدارة العليا - Vertex';
});

onMounted(() => {
  document.title = 'التكاملات والمفاتيح — الإدارة العليا - Vertex';
  fetchIntegrations();
});
</script>

<template>
  <ion-page>
    <AdminLayout>
      <div class="space-y-5">
        <BaseCard class="space-y-4">
          <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h1 class="text-xl sm:text-2xl font-bold text-[var(--text-primary)]">التكاملات والمفاتيح السرية</h1>
              <p class="text-sm text-[var(--text-secondary)] mt-0.5">Meta، TikTok، Google، Groq AI، تسعير التوكنات، بوابات الدفع، وFirebase FCM</p>
            </div>
            <span v-if="Object.values(dirtyMap).some(Boolean)" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
              <span class="w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse" />
              توجد تبويبات بها تعديلات غير محفوظة
            </span>
          </div>
          <AdminTabsBar v-model="activeTab" :tabs="tabs" />
        </BaseCard>

        <SkeletonLoader v-if="loading" :rows="4" />

        <!-- META -->
        <BaseCard v-else-if="activeTab === 'meta'" class="space-y-5">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold">Meta App (Facebook &amp; Instagram)</h2>
            <BaseBadge :tone="appSettings.meta?.has_app_secret ? 'success' : 'warning'">
              {{ appSettings.meta?.has_app_secret ? 'مهيأ' : 'غير مكتمل' }}
            </BaseBadge>
          </div>
          <form @submit.prevent="saveSetting('meta', '/admin/settings/meta', metaForm, metaForm)" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div><InputLabel for="im-id" value="App ID" class="mb-1.5" /><TextInput id="im-id" v-model="metaForm.app_id" dir="ltr" class="font-mono" /></div>
              <div><InputLabel for="im-sec" value="App Secret" class="mb-1.5" /><TextInput id="im-sec" v-model="metaForm.app_secret" type="password" dir="ltr" class="font-mono" :placeholder="appSettings.meta?.app_secret_preview || 'اتركه فارغاً للإبقاء'" /></div>
              <div><InputLabel for="im-ver" value="Webhook Verify Token" class="mb-1.5" /><TextInput id="im-ver" v-model="metaForm.verify_token" dir="ltr" class="font-mono" /></div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div><InputLabel for="im-cfg" value="Business config_id (اختياري)" class="mb-1.5" /><TextInput id="im-cfg" v-model="metaForm.config_id" dir="ltr" class="font-mono" /></div>
              <div>
                <InputLabel for="im-mode" value="OAuth Mode" class="mb-1.5" />
                <BaseSelect id="im-mode" v-model="metaForm.oauth_mode">
                  <option value="production">production</option>
                  <option value="development">development</option>
                </BaseSelect>
              </div>
              <div><InputLabel for="im-scopes" value="Scopes" class="mb-1.5" /><TextInput id="im-scopes" v-model="metaForm.scopes" dir="ltr" class="font-mono" /></div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs font-mono">
              <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between gap-2">
                <span class="truncate" dir="ltr">{{ appSettings.meta?.webhook_url }}</span>
                <button type="button" @click="copyText(appSettings.meta?.webhook_url, 'm_wh')" class="cursor-pointer text-[var(--accent-primary)] shrink-0">
                  <Check v-if="copiedItem === 'm_wh'" class="w-4 h-4" /><Copy v-else class="w-4 h-4" />
                </button>
              </div>
              <div class="p-3 rounded-xl bg-[var(--bg-elevated)] flex items-center justify-between gap-2">
                <span class="truncate" dir="ltr">{{ appSettings.meta?.redirect_uri }}</span>
                <button type="button" @click="copyText(appSettings.meta?.redirect_uri, 'm_rd')" class="cursor-pointer text-[var(--accent-primary)] shrink-0">
                  <Check v-if="copiedItem === 'm_rd'" class="w-4 h-4" /><Copy v-else class="w-4 h-4" />
                </button>
              </div>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.meta" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'meta'"><Save class="w-4 h-4 shrink-0" /><span>حفظ إعدادات Meta</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- TIKTOK -->
        <BaseCard v-else-if="activeTab === 'tiktok'" class="space-y-5 max-w-3xl">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold">TikTok Login Kit</h2>
            <BaseBadge :tone="appSettings.tiktok?.has_client_secret ? 'success' : 'neutral'">{{ appSettings.tiktok?.has_client_secret ? 'مهيأ' : 'غير مهيأ' }}</BaseBadge>
          </div>
          <form @submit.prevent="saveSetting('tiktok', '/admin/settings/tiktok', tiktokForm, tiktokForm)" class="space-y-4">
            <div><InputLabel for="it-key" value="Client Key" class="mb-1.5" /><TextInput id="it-key" v-model="tiktokForm.client_key" dir="ltr" class="font-mono" /></div>
            <div><InputLabel for="it-sec" value="Client Secret" class="mb-1.5" /><TextInput id="it-sec" v-model="tiktokForm.client_secret" type="password" dir="ltr" class="font-mono" :placeholder="appSettings.tiktok?.client_secret_preview || 'اتركه فارغاً للإبقاء'" /></div>
            <div><InputLabel for="it-sc" value="Scopes" class="mb-1.5" /><TextInput id="it-sc" v-model="tiktokForm.scopes" dir="ltr" class="font-mono" /></div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.tiktok" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'tiktok'"><Save class="w-4 h-4 shrink-0" /><span>حفظ TikTok</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- GOOGLE -->
        <BaseCard v-else-if="activeTab === 'google'" class="space-y-5 max-w-3xl">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold">Google OAuth</h2>
            <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
              <input v-model="googleForm.enabled" type="checkbox" class="rounded w-4 h-4" />
              <span>مفعّل</span>
            </label>
          </div>
          <form @submit.prevent="saveSetting('google', '/admin/settings/google', googleForm, googleForm)" class="space-y-4">
            <div><InputLabel for="ig-id" value="Client ID" class="mb-1.5" /><TextInput id="ig-id" v-model="googleForm.client_id" dir="ltr" class="font-mono" /></div>
            <div><InputLabel for="ig-sec" value="Client Secret" class="mb-1.5" /><TextInput id="ig-sec" v-model="googleForm.client_secret" type="password" dir="ltr" class="font-mono" :placeholder="appSettings.google?.client_secret_preview || 'اتركه فارغاً للإبقاء'" /></div>
            <div class="text-xs font-mono p-3 rounded-xl bg-[var(--bg-elevated)] truncate" dir="ltr">{{ appSettings.google?.redirect_uri }}</div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.google" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'google'"><Save class="w-4 h-4 shrink-0" /><span>حفظ Google</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- GROQ -->
        <BaseCard v-else-if="activeTab === 'groq'" class="space-y-5 max-w-3xl">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold flex items-center gap-2"><Sparkles class="w-4 h-4 text-purple-500" /><span>Groq AI المركزي</span></h2>
            <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
              <input v-model="groqForm.enabled" type="checkbox" class="rounded w-4 h-4" />
              <span>تفعيل AI للمنصة</span>
            </label>
          </div>
          <form @submit.prevent="saveSetting('groq', '/admin/settings/groq', groqForm, groqForm)" class="space-y-4">
            <div><InputLabel for="igr-key" value="API Key" class="mb-1.5" /><TextInput id="igr-key" v-model="groqForm.api_key" type="password" dir="ltr" class="font-mono" :placeholder="appSettings.groq?.api_key_preview || 'gsk_...'" /></div>
            <div>
              <InputLabel for="igr-mod" value="Model" class="mb-1.5" />
              <BaseSelect id="igr-mod" v-model="groqForm.model">
                <option value="llama-3.3-70b-versatile">llama-3.3-70b-versatile</option>
                <option value="llama-3.1-8b-instant">llama-3.1-8b-instant</option>
              </BaseSelect>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.groq" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'groq'"><Save class="w-4 h-4 shrink-0" /><span>حفظ Groq</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- AI PRICING -->
        <BaseCard v-else-if="activeTab === 'ai_pricing'" class="space-y-5">
          <h2 class="text-base font-bold flex items-center gap-2 border-b border-[var(--border-subtle)] pb-3"><CreditCard class="w-4 h-4 text-emerald-500" /><span>حاسبة تسعير الـ AI الديناميكية</span></h2>
          <form @submit.prevent="saveSetting('ai_pricing', '/admin/settings/ai-pricing', { usd_to_egp_rate: Number(aiPricingForm.usd_to_egp_rate), ai_markup_percentage: Number(aiPricingForm.ai_markup_percentage), models: aiPricingForm.models }, aiPricingForm)" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><InputLabel for="ip-usd" value="سعر الصرف (USD → EGP)" class="mb-1.5" /><TextInput id="ip-usd" v-model="aiPricingForm.usd_to_egp_rate" type="number" step="0.01" dir="ltr" class="font-mono" /></div>
              <div><InputLabel for="ip-mk" value="هامش الربح (%)" class="mb-1.5" /><TextInput id="ip-mk" v-model="aiPricingForm.ai_markup_percentage" type="number" step="0.01" dir="ltr" class="font-mono" /></div>
            </div>
            <div class="space-y-2.5">
              <div v-for="(mp, modelKey) in aiPricingForm.models" :key="modelKey" class="p-3.5 rounded-xl bg-[var(--bg-elevated)] grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                <div class="font-mono text-sm font-bold" dir="ltr">{{ modelKey }}</div>
                <div><InputLabel :for="'in-' + modelKey" value="Input / 1M (USD)" class="mb-1" /><TextInput :id="'in-' + modelKey" v-model="mp.input_price_per_1m_usd" type="number" step="0.0001" dir="ltr" class="font-mono" /></div>
                <div><InputLabel :for="'out-' + modelKey" value="Output / 1M (USD)" class="mb-1" /><TextInput :id="'out-' + modelKey" v-model="mp.output_price_per_1m_usd" type="number" step="0.0001" dir="ltr" class="font-mono" /></div>
              </div>
            </div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.ai_pricing" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'ai_pricing'"><Save class="w-4 h-4 shrink-0" /><span>حفظ التسعير</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- FAWRY -->
        <BaseCard v-else-if="activeTab === 'fawry'" class="space-y-5 max-w-3xl">
          <h2 class="text-base font-bold border-b border-[var(--border-subtle)] pb-3">بوابة FawryPay</h2>
          <form @submit.prevent="saveSetting('fawry', '/admin/fawry/settings', fawryForm, fawryForm)" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div><InputLabel for="ifw-code" value="Merchant Code" class="mb-1.5" /><TextInput id="ifw-code" v-model="fawryForm.merchant_code" dir="ltr" class="font-mono" required /></div>
              <div>
                <InputLabel for="ifw-mode" value="Mode" class="mb-1.5" />
                <BaseSelect id="ifw-mode" v-model="fawryForm.mode"><option value="sandbox">sandbox</option><option value="live">live</option></BaseSelect>
              </div>
            </div>
            <div><InputLabel for="ifw-sec" value="Security Key" class="mb-1.5" /><TextInput id="ifw-sec" v-model="fawryForm.security_key" type="password" dir="ltr" class="font-mono" :placeholder="appSettings.fawry?.security_key_preview || 'اتركه فارغاً للإبقاء'" /></div>
            <div><InputLabel for="ifw-wal" value="Merchant Wallet" class="mb-1.5" /><TextInput id="ifw-wal" v-model="fawryForm.merchant_wallet" dir="ltr" class="font-mono" /></div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.fawry" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'fawry'"><Save class="w-4 h-4 shrink-0" /><span>حفظ Fawry</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- MANUAL GATEWAYS -->
        <BaseCard v-else-if="activeTab === 'manual'" class="space-y-5 max-w-3xl">
          <h2 class="text-base font-bold border-b border-[var(--border-subtle)] pb-3">InstaPay &amp; Vodafone Cash</h2>
          <form @submit.prevent="saveSetting('manual', '/admin/settings/payment-gateways', manualGatewaysForm, manualGatewaysForm)" class="space-y-4">
            <div><InputLabel for="img-ip" value="عنوان InstaPay" class="mb-1.5" /><TextInput id="img-ip" v-model="manualGatewaysForm.instapay_address" dir="ltr" class="font-mono" /></div>
            <div><InputLabel for="img-name" value="اسم المستلم" class="mb-1.5" /><TextInput id="img-name" v-model="manualGatewaysForm.instapay_name" /></div>
            <div><InputLabel for="img-vf" value="رقم فودافون كاش" class="mb-1.5" /><TextInput id="img-vf" v-model="manualGatewaysForm.vodafone_cash_number" dir="ltr" class="font-mono" /></div>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.manual" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'manual'"><Save class="w-4 h-4 shrink-0" /><span>حفظ البوابات اليدوية</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- FIREBASE -->
        <BaseCard v-else-if="activeTab === 'firebase'" class="space-y-5 max-w-3xl">
          <div class="flex items-center justify-between border-b border-[var(--border-subtle)] pb-3">
            <h2 class="text-base font-bold">Firebase Cloud Messaging (FCM v1)</h2>
            <label class="inline-flex items-center gap-2 text-xs font-semibold cursor-pointer">
              <input v-model="firebaseForm.enabled" type="checkbox" class="rounded w-4 h-4" />
              <span>تفعيل الإشعارات</span>
            </label>
          </div>
          <div v-if="appSettings.firebase?.configured" class="text-xs font-mono p-3 rounded-xl bg-[var(--bg-elevated)]" dir="ltr">
            Project: <strong>{{ appSettings.firebase.project_id }}</strong> • Client: <strong>{{ appSettings.firebase.client_email_preview }}</strong>
          </div>
          <form @submit.prevent="saveSetting('firebase', '/admin/settings/firebase', { service_account_json: firebaseForm.service_account_json || null, enabled: Boolean(firebaseForm.enabled) }, firebaseForm)" class="space-y-4">
            <textarea v-model="firebaseForm.service_account_json" rows="5" dir="ltr" placeholder='{"type":"service_account",...}' class="w-full px-3 py-2.5 rounded-xl bg-[var(--bg-input)] border border-[var(--border-subtle)] text-xs font-mono"></textarea>
            <div class="flex items-center justify-between pt-3 border-t border-[var(--border-subtle)]">
              <span v-if="dirtyMap.firebase" class="inline-flex items-center gap-1.5 text-xs font-semibold text-amber-600 dark:text-amber-400">
                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse" /> تعديلات غير محفوظة
              </span>
              <span v-else class="text-xs text-[var(--text-muted)]">الإعدادات محفوظة</span>
              <BaseButton type="submit" :loading="savingApp === 'firebase'"><Save class="w-4 h-4 shrink-0" /><span>حفظ Firebase</span></BaseButton>
            </div>
          </form>
        </BaseCard>

        <!-- OAUTH HEALTH -->
        <BaseCard v-else class="space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-bold">فحص صحة إعدادات OAuth</h2>
            <BaseButton variant="soft" :loading="checkingOAuthHealth" @click="runOAuthHealth">
              <Activity v-if="!checkingOAuthHealth" class="w-4 h-4 shrink-0" aria-hidden="true" />
              <span>تشغيل الفحص الآن</span>
            </BaseButton>
          </div>
          <div v-if="!oauthHealthResult" class="py-10 text-center text-sm text-[var(--text-secondary)]">اضغط على "تشغيل الفحص الآن" للتحقق من روابط إعادة التوجيه وتشفير المفاتيح.</div>
          <div v-else class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div v-for="item in oauthHealthCards" :key="item.key" class="p-4 rounded-xl bg-[var(--bg-elevated)] border border-[var(--border-subtle)] space-y-2">
              <div class="flex items-center justify-between">
                <span class="font-bold text-sm">{{ item.label }}</span>
                <BaseBadge :tone="item.data.status === 'healthy' ? 'success' : item.data.status === 'warning' ? 'warning' : 'neutral'">{{ item.data.status }}</BaseBadge>
              </div>
              <div class="text-xs text-[var(--text-secondary)] space-y-1">
                <div>Secret: <strong>{{ item.data.secret_encrypted ? 'مشفّر ✓' : item.data.has_secret ? 'غير مشفّر' : 'مفقود' }}</strong></div>
                <div>Redirect: <strong>{{ item.data.redirect_uri_valid ? 'صالح' : 'غير صالح' }}</strong></div>
              </div>
              <ul v-if="item.data.issues?.length" class="text-xs text-amber-700 dark:text-amber-300 space-y-0.5">
                <li v-for="(issue, idx) in item.data.issues" :key="idx">• {{ issue }}</li>
              </ul>
            </div>
          </div>
        </BaseCard>
      </div>
    </AdminLayout>
  </ion-page>
</template>

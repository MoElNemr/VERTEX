import { ref, computed } from 'vue';
import { defineStore } from 'pinia';
import { Preferences } from '@capacitor/preferences';
import { syncNativeStatusBar } from '@/services/platform';

const STORAGE_KEY = 'vertex_theme_mode';
const VALID_MODES = ['light', 'dark', 'system'];

export const useThemeStore = defineStore('theme', () => {
  const mode = ref('system');
  const initialized = ref(false);

  const mediaQuery =
    typeof window !== 'undefined' && typeof window.matchMedia === 'function'
      ? window.matchMedia('(prefers-color-scheme: dark)')
      : null;

  const systemPrefersDark = ref(mediaQuery ? mediaQuery.matches : false);

  const resolvedTheme = computed(() => {
    if (mode.value === 'system') {
      return systemPrefersDark.value ? 'dark' : 'light';
    }
    return mode.value;
  });

  const isDark = computed(() => resolvedTheme.value === 'dark');

  function updateDocumentTheme(dark) {
    if (typeof document === 'undefined') return;

    const root = document.documentElement;
    root.classList.toggle('dark', dark);
    root.classList.toggle('ion-palette-dark', dark);
    root.dataset.theme = dark ? 'dark' : 'light';

    const themeColorMeta = document.querySelector('meta[name="theme-color"]');
    if (themeColorMeta) {
      themeColorMeta.setAttribute('content', dark ? '#0B0D14' : '#F7F8FA');
    }

    const iosStatusMeta = document.querySelector('meta[name="apple-mobile-web-app-status-bar-style"]');
    if (iosStatusMeta) {
      iosStatusMeta.setAttribute('content', dark ? 'black-translucent' : 'default');
    }
  }

  function applyTheme() {
    const dark = isDark.value;
    updateDocumentTheme(dark);
    syncNativeStatusBar(dark);
  }

  function handleSystemChange(event) {
    systemPrefersDark.value = !!event.matches;
    if (mode.value === 'system') {
      applyTheme();
    }
  }

  async function init() {
    if (!initialized.value) {
      initialized.value = true;
      if (mediaQuery) {
        if (typeof mediaQuery.addEventListener === 'function') {
          mediaQuery.addEventListener('change', handleSystemChange);
        } else if (typeof mediaQuery.addListener === 'function') {
          mediaQuery.addListener(handleSystemChange);
        }
      }
    }

    try {
      const { value } = await Preferences.get({ key: STORAGE_KEY });
      if (value && VALID_MODES.includes(value)) {
        mode.value = value;
      }
    } catch {
      // ignore storage errors and fall back to default system mode
    }

    applyTheme();
  }

  async function setMode(nextMode) {
    if (!VALID_MODES.includes(nextMode)) return;
    mode.value = nextMode;
    applyTheme();

    try {
      await Preferences.set({ key: STORAGE_KEY, value: nextMode });
    } catch {
      // ignore persistence errors
    }
  }

  async function toggle() {
    await setMode(isDark.value ? 'light' : 'dark');
  }

  async function cycleMode() {
    const order = ['light', 'dark', 'system'];
    const currentIndex = order.indexOf(mode.value);
    const nextMode = order[(currentIndex + 1) % order.length];
    await setMode(nextMode);
  }

  return {
    mode,
    isDark,
    resolvedTheme,
    init,
    setMode,
    toggle,
    cycleMode,
  };
});

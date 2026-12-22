import { Capacitor } from '@capacitor/core';
import { App } from '@capacitor/app';
import { Browser } from '@capacitor/browser';
import { StatusBar, Style } from '@capacitor/status-bar';
import { SplashScreen } from '@capacitor/splash-screen';

export function isNativePlatform() {
  return Capacitor.isNativePlatform();
}

export function getClientMode() {
  return isNativePlatform() ? 'mobile' : 'web';
}

export async function syncNativeStatusBar(isDark) {
  if (!isNativePlatform()) return;

  try {
    await StatusBar.setStyle({ style: isDark ? Style.Dark : Style.Light });
    await StatusBar.setBackgroundColor({ color: isDark ? '#0B0D14' : '#F7F8FA' });
  } catch {
    // ignore on platforms without status bar config
  }
}

export async function openExternalUrl(url) {
  if (!url) return;
  if (isNativePlatform()) {
    await Browser.open({ url, presentationStyle: 'popover' });
  } else {
    window.location.href = url;
  }
}

export async function closeExternalBrowser() {
  if (isNativePlatform()) {
    try {
      await Browser.close();
    } catch {
      // ignore if already closed
    }
  }
}

export async function hideNativeSplash() {
  if (!isNativePlatform()) return;

  try {
    await SplashScreen.hide({ fadeOutDuration: 200 });
  } catch {
    // ignore
  }
}

export async function initNativePlatform(router, isDark = false) {
  if (!isNativePlatform()) return;

  const platform = Capacitor.getPlatform();
  document.documentElement.classList.add('is-native');
  if (platform === 'android' || platform === 'ios') {
    document.documentElement.classList.add(`is-${platform}`);
  }

  const viewportMeta = document.querySelector('meta[name="viewport"]');
  if (viewportMeta) {
    viewportMeta.setAttribute(
      'content',
      'viewport-fit=cover, width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no',
    );
  }

  await syncNativeStatusBar(isDark);

  const rootRoutes = ['login', 'dashboard', 'inbox.index', 'admin.overview', 'team.login', 'admin.login'];

  App.addListener('backButton', async ({ canGoBack }) => {
    const overlay = document.querySelector('ion-modal, ion-action-sheet, ion-alert, ion-popover');
    if (overlay?.dismiss) {
      await overlay.dismiss();
      return;
    }

    const currentName = router.currentRoute.value?.name;
    if (rootRoutes.includes(currentName) || !canGoBack) {
      App.exitApp();
      return;
    }

    router.back();
  });

  App.addListener('appUrlOpen', async ({ url }) => {
    if (!url || !url.startsWith('vertex://oauth/callback')) return;
    await closeExternalBrowser();
    try {
      const parsed = new URL(url.replace('vertex://', 'https://vertex.local/'));
      const code = parsed.searchParams.get('code');
      if (code) {
        router.replace({ name: 'oauth.callback', query: { code } });
      }
    } catch {
      // ignore malformed URL
    }
  });
}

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

export async function initNativePlatform(router, isDark = false) {
  if (!isNativePlatform()) return;

  await syncNativeStatusBar(isDark);

  try {
    await SplashScreen.hide();
  } catch {
    // ignore
  }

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

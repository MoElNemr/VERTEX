import { Capacitor } from '@capacitor/core';
import { Preferences } from '@capacitor/preferences';
import { SecureStorage } from '@aparajita/capacitor-secure-storage';

const TOKEN_KEY = 'vertex_auth_token';
const BUSINESS_KEY = 'vertex_active_business_id';

let cachedToken = null;
let cachedBusinessId = null;

async function readSecureToken() {
  try {
    const value = await SecureStorage.get(TOKEN_KEY, false);
    return typeof value === 'string' && value !== '' ? value : null;
  } catch {
    return null;
  }
}

async function writeSecureToken(token) {
  await SecureStorage.set(TOKEN_KEY, token, false);
}

async function removeSecureToken() {
  try {
    await SecureStorage.remove(TOKEN_KEY);
  } catch {
    // Ignore missing key or OS storage errors during cleanup.
  }
}

export async function hydrateStorage() {
  const isNative = Capacitor.isNativePlatform();

  const [tokenResult, { value: businessId }] = await Promise.all([
    isNative ? readSecureToken() : Preferences.get({ key: TOKEN_KEY }).then((res) => res.value || null),
    Preferences.get({ key: BUSINESS_KEY }),
  ]);

  let token = tokenResult;

  if (isNative && !token) {
    const { value: legacyToken } = await Preferences.get({ key: TOKEN_KEY });
    if (legacyToken) {
      token = legacyToken;
      await writeSecureToken(legacyToken);
      await Preferences.remove({ key: TOKEN_KEY });
    }
  }

  cachedToken = token || null;
  cachedBusinessId = businessId ? Number(businessId) : null;

  return {
    token: cachedToken,
    businessId: cachedBusinessId,
  };
}

export function getTokenSync() {
  return cachedToken;
}

export async function setToken(token) {
  cachedToken = token || null;
  const isNative = Capacitor.isNativePlatform();

  if (cachedToken) {
    if (isNative) {
      await writeSecureToken(cachedToken);
    } else {
      await Preferences.set({ key: TOKEN_KEY, value: cachedToken });
    }
  } else if (isNative) {
    await removeSecureToken();
  } else {
    await Preferences.remove({ key: TOKEN_KEY });
  }
}

export function getBusinessIdSync() {
  return cachedBusinessId;
}

export async function setBusinessId(id) {
  cachedBusinessId = id ? Number(id) : null;
  if (cachedBusinessId) {
    await Preferences.set({ key: BUSINESS_KEY, value: String(cachedBusinessId) });
  } else {
    await Preferences.remove({ key: BUSINESS_KEY });
  }
}

export async function clearSessionStorage() {
  cachedToken = null;
  cachedBusinessId = null;

  const removals = [
    Preferences.remove({ key: TOKEN_KEY }),
    Preferences.remove({ key: BUSINESS_KEY }),
  ];

  if (Capacitor.isNativePlatform()) {
    removals.push(removeSecureToken());
  }

  await Promise.all(removals);
}

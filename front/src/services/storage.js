import { Preferences } from '@capacitor/preferences';

const TOKEN_KEY = 'vertex_auth_token';
const BUSINESS_KEY = 'vertex_active_business_id';

let cachedToken = null;
let cachedBusinessId = null;

export async function hydrateStorage() {
  const [{ value: token }, { value: businessId }] = await Promise.all([
    Preferences.get({ key: TOKEN_KEY }),
    Preferences.get({ key: BUSINESS_KEY }),
  ]);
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
  if (cachedToken) {
    await Preferences.set({ key: TOKEN_KEY, value: cachedToken });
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
  await Promise.all([
    Preferences.remove({ key: TOKEN_KEY }),
    Preferences.remove({ key: BUSINESS_KEY }),
  ]);
}

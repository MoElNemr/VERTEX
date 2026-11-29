import { createRouter, createWebHistory } from '@ionic/vue-router';
import { useAuthStore } from '@/stores/auth';
import PlaceholderView from '@/views/PlaceholderView.vue';

const routes = [
  { path: '/', name: 'welcome', component: PlaceholderView, meta: { public: true } },
  { path: '/login', name: 'login', component: PlaceholderView, meta: { requiresGuest: true } },
  { path: '/register', name: 'register', component: PlaceholderView, meta: { requiresGuest: true } },
  { path: '/team/login', name: 'team.login', component: PlaceholderView, meta: { requiresGuest: true } },
  { path: '/admin/login', name: 'admin.login', component: PlaceholderView, meta: { requiresGuest: true } },
  { path: '/forgot-password', name: 'password.request', component: PlaceholderView, meta: { requiresGuest: true } },
  { path: '/reset-password/:token', name: 'password.reset', component: PlaceholderView, meta: { requiresGuest: true } },
  { path: '/oauth/callback', name: 'oauth.callback', component: PlaceholderView, meta: { public: true } },

  { path: '/verify-email', name: 'verification.notice', component: PlaceholderView, meta: { requiresAuth: true } },
  { path: '/confirm-password', name: 'password.confirm', component: PlaceholderView, meta: { requiresAuth: true } },

  { path: '/dashboard', name: 'dashboard', component: PlaceholderView, meta: { requiresAuth: true } },
  { path: '/inbox', name: 'inbox.index', component: PlaceholderView, meta: { requiresAuth: true } },
  { path: '/contacts', name: 'contacts.index', component: PlaceholderView, meta: { requiresAuth: true } },
  { path: '/guide', name: 'guide.index', component: PlaceholderView, meta: { requiresAuth: true } },

  { path: '/businesses', name: 'businesses.index', component: PlaceholderView, meta: { requiresAuth: true, requiresOwner: true } },
  { path: '/subscription', name: 'subscription.index', component: PlaceholderView, meta: { requiresAuth: true, requiresOwner: true } },
  { path: '/profile', name: 'profile.edit', component: PlaceholderView, meta: { requiresAuth: true, requiresOwner: true } },

  { path: '/businesses/:businessId/channels', name: 'channels.index', component: PlaceholderView, meta: { requiresAuth: true, requiresCanManageChannels: true } },
  { path: '/team', name: 'team.index', component: PlaceholderView, meta: { requiresAuth: true, requiresCanManageTeam: true } },

  { path: '/admin', name: 'admin.overview', component: PlaceholderView, meta: { requiresAuth: true, requiresSuperAdmin: true } },
];

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes,
});

router.beforeEach(async (to) => {
  const authStore = useAuthStore();
  if (!authStore.bootstrapped) {
    await authStore.init();
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return to.meta.requiresSuperAdmin ? { name: 'admin.login' } : { name: 'login' };
  }

  if (to.meta.requiresGuest && authStore.isAuthenticated) {
    if (authStore.isSuperAdmin) {
      return { name: 'admin.overview' };
    }
    return authStore.isTeam ? { name: 'inbox.index' } : { name: 'dashboard' };
  }

  if (to.meta.requiresSuperAdmin && !authStore.isSuperAdmin) {
    return { name: 'dashboard' };
  }

  if (to.meta.requiresOwner && !authStore.isOwner) {
    return { name: 'inbox.index' };
  }

  if (to.meta.requiresCanManageChannels && !authStore.canManageChannels) {
    return { name: 'dashboard' };
  }

  if (to.meta.requiresCanManageTeam && !authStore.canManageTeam) {
    return { name: 'dashboard' };
  }

  return true;
});

export default router;

import { createRouter, createWebHistory } from '@ionic/vue-router';
import { useAuthStore } from '@/stores/auth';
import { isNativePlatform } from '@/services/platform';

const routes = [
  { path: '/', name: 'welcome', component: () => import('@/views/WelcomeView.vue'), meta: { public: true } },
  { path: '/login', name: 'login', component: () => import('@/views/auth/LoginView.vue'), meta: { requiresGuest: true } },
  { path: '/register', name: 'register', component: () => import('@/views/auth/RegisterView.vue'), meta: { requiresGuest: true } },
  { path: '/team/login', name: 'team.login', component: () => import('@/views/auth/TeamLoginView.vue'), meta: { requiresGuest: true } },
  { path: '/admin/login', name: 'admin.login', component: () => import('@/views/auth/AdminLoginView.vue'), meta: { requiresGuest: true } },
  { path: '/forgot-password', name: 'password.request', component: () => import('@/views/auth/ForgotPasswordView.vue'), meta: { requiresGuest: true } },
  { path: '/reset-password/:token', name: 'password.reset', component: () => import('@/views/auth/ResetPasswordView.vue'), meta: { requiresGuest: true } },
  { path: '/oauth/callback', name: 'oauth.callback', component: () => import('@/views/auth/OAuthCallbackView.vue'), meta: { public: true } },

  { path: '/verify-email', name: 'verification.notice', component: () => import('@/views/auth/VerifyEmailView.vue'), meta: { requiresAuth: true } },
  { path: '/confirm-password', name: 'password.confirm', component: () => import('@/views/auth/ConfirmPasswordView.vue'), meta: { requiresAuth: true } },

  { path: '/dashboard', name: 'dashboard', component: () => import('@/views/DashboardView.vue'), meta: { requiresAuth: true } },
  { path: '/inbox', name: 'inbox.index', component: () => import('@/views/InboxView.vue'), meta: { requiresAuth: true } },
  { path: '/contacts', name: 'contacts.index', component: () => import('@/views/ContactsView.vue'), meta: { requiresAuth: true } },
  { path: '/products', name: 'products.index', component: () => import('@/views/ProductsView.vue'), meta: { requiresAuth: true } },
  { path: '/orders', name: 'orders.index', component: () => import('@/views/OrdersView.vue'), meta: { requiresAuth: true } },
  { path: '/guide', name: 'guide.index', component: () => import('@/views/GuideView.vue'), meta: { requiresAuth: true } },

  { path: '/businesses', name: 'businesses.index', component: () => import('@/views/BusinessesView.vue'), meta: { requiresAuth: true, requiresOwner: true } },
  { path: '/subscription', name: 'subscription.index', component: () => import('@/views/SubscriptionView.vue'), meta: { requiresAuth: true, requiresOwner: true } },
  { path: '/profile', name: 'profile.edit', component: () => import('@/views/ProfileView.vue'), meta: { requiresAuth: true, requiresOwner: true } },

  { path: '/businesses/:businessId/channels', name: 'channels.index', component: () => import('@/views/ChannelsView.vue'), meta: { requiresAuth: true, requiresCanManageChannels: true } },
  { path: '/team', name: 'team.index', component: () => import('@/views/TeamView.vue'), meta: { requiresAuth: true, requiresCanManageTeam: true } },

  { path: '/admin', name: 'admin.overview', component: () => import('@/views/admin/AdminOverviewView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
  { path: '/admin/tenants', name: 'admin.tenants', component: () => import('@/views/admin/AdminTenantsView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
  { path: '/admin/finance', name: 'admin.finance', component: () => import('@/views/admin/AdminFinanceView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
  { path: '/admin/integrations', name: 'admin.integrations', component: () => import('@/views/admin/AdminIntegrationsView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
  { path: '/admin/operations', name: 'admin.operations', component: () => import('@/views/admin/AdminOperationsView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
  { path: '/admin/security', name: 'admin.security', component: () => import('@/views/admin/AdminSecurityView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
  { path: '/admin/account', name: 'admin.account', component: () => import('@/views/admin/AdminAccountView.vue'), meta: { requiresAuth: true, requiresSuperAdmin: true } },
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

  if (to.name === 'welcome' && isNativePlatform()) {
    if (authStore.isSuperAdmin) {
      return { name: 'admin.overview', replace: true };
    }
    if (authStore.isTeam) {
      return { name: 'inbox.index', replace: true };
    }
    if (authStore.isAuthenticated) {
      return { name: 'dashboard', replace: true };
    }
    return { name: 'login', replace: true };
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

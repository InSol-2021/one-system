import { watch } from 'vue';
// Apps without vue-router compile this file too.
// @ts-ignore
import type { NavigationGuardWithThis, RouteLocationNormalized } from 'vue-router';
import type { CasGuardOptions, CasAuthContext } from '../types';

/**
 * Augment Vue Router's `RouteMeta` interface so that TypeScript recognises
 * `meta.requiresAuth` and `meta.roles` on route definitions.
 */
// @ts-ignore
declare module 'vue-router' {
  interface RouteMeta {
    /**
     * When `true`, the route requires an authenticated CAS session.
     */
    requiresAuth?: boolean;

    /**
     * Roles required to access this route. The user must have **all** of
     * the specified roles.
     */
    roles?: string[];
  }
}

/**
 * Factory function that creates a Vue Router `beforeEach` navigation guard
 * for CAS authentication.
 *
 * The guard inspects `meta.requiresAuth` (and optionally `meta.roles`) on
 * each route record. If the user is not authenticated, they are redirected
 * to the CAS login page (unless `redirectToLogin` is `false`). The page they
 * asked for is remembered, and your callback page gets it from
 * `consumeReturnUrl()`.
 *
 * The callback page itself must be public. A server that renders the app lets
 * everybody pass, because only the browser knows who is signed in.
 *
 * @param casContext - The CAS auth context (client + reactive state).
 *   You can obtain this by calling `inject(CAS_AUTH_KEY)` in your router
 *   setup, or by passing the context from the plugin.
 * @param options - Optional guard configuration.
 * @returns A `beforeEach` navigation guard function.
 *
 * @example
 * ```ts
 * // router/index.ts
 * import { createRouter, createWebHistory } from 'vue-router';
 * import { createCasAuthGuard, CAS_AUTH_KEY } from '@cas-system/vue-cas-client';
 *
 * export function setupRouter(app) {
 *   const router = createRouter({ ... });
 *
 *   // The guard needs access to the injected CAS context.
 *   // Because router guards run outside the component tree, we read
 *   // the context from the app instance.
 *   const casContext = app._context.provides[CAS_AUTH_KEY];
 *
 *   router.beforeEach(createCasAuthGuard(casContext, {
 *     redirectToLogin: true,
 *   }));
 *
 *   return router;
 * }
 * ```
 *
 * @example Route definition with meta
 * ```ts
 * const routes = [
 *   { path: '/',       component: Home },
 *   { path: '/login',  component: Login },
 *   {
 *     path: '/dashboard',
 *     component: Dashboard,
 *     meta: { requiresAuth: true },
 *   },
 *   {
 *     path: '/admin',
 *     component: Admin,
 *     // Your backend adds the roles, because the CAS server sends none.
 *     meta: { requiresAuth: true, roles: ['admin'] },
 *   },
 * ];
 * ```
 */
export function createCasAuthGuard(
  casContext: CasAuthContext,
  options: CasGuardOptions = {},
): NavigationGuardWithThis<undefined> {
  const { redirectToLogin = true } = options;

  return (to: RouteLocationNormalized) => {
    // Walk the matched route records — any record may declare `requiresAuth`.
    const requiresAuth = to.matched.some(
      (record: { meta?: { requiresAuth?: boolean } }) => record.meta?.requiresAuth,
    );

    if (!requiresAuth || typeof window === 'undefined') {
      return true;
    }

    const { client, state } = casContext;
    const isOpenedByCas = client.isOpenedByCas((to.redirectedFrom ?? to).fullPath);

    const isAllowed = (): boolean => {
      // -- Check authentication ------------------------------------------
      if (!state.isAuthenticated) {
        if (redirectToLogin && !isOpenedByCas) {
          client.rememberReturnUrl(to.fullPath);
          window.location.href = options.loginUrl ?? client.getLoginUrl();
        }
        return false;
      }

      // -- Check roles ----------------------------------------------------
      // Merge guard-level roles with per-route roles.
      const requiredRoles: string[] = [
        ...(options.roles ?? []),
        ...(to.meta?.roles ?? []),
      ];
      const userRoles = state.user?.roles ?? [];

      return requiredRoles.every((role) => userRoles.includes(role));
    };

    if (!state.isLoading) return isAllowed();

    // The backend is still validating a token.
    return new Promise<boolean>((resolve) => {
      watch(() => state.isLoading, () => resolve(isAllowed()), { once: true, flush: 'sync' });
    });
  };
}

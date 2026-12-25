import { useEffect, useState, type ReactNode } from 'react';
import { countSignOuts, hasSignInFailedHere } from '../cas-client.js';
import { useCasAuth } from '../hooks/useCasAuth.js';

/**
 * Props for the {@link CasProtectedRoute} component.
 */
export interface CasProtectedRouteProps {
  /** The content to render when the user is authenticated (and authorised). */
  children: ReactNode;

  /**
   * Component to render while there is nothing else to show: during token
   * validation, on the way to the login page, and after a sign-in that failed.
   * For the last case it can show `error` from `useCasAuth()` and a button that
   * calls `login()`. Defaults to `null` (renders nothing).
   */
  fallback?: ReactNode;

  /**
   * Roles required to access this route. If specified, the user must have
   * **at least one** of these roles to see the children.
   *
   * The CAS server does not send roles. Without roles from your own backend,
   * nobody sees the children.
   */
  roles?: string[];

  /**
   * Component to render when the user is authenticated but lacks the
   * required roles. If omitted, `fallback` is rendered.
   */
  unauthorizedComponent?: ReactNode;
}

/**
 * Protects a route (or any component subtree) behind CAS authentication.
 *
 * - If the user is **not authenticated**, they are automatically redirected
 *   to the CAS SSO login page. The callback page gets the address of this page
 *   from `consumeReturnUrl()`.
 * - After a sign-in that failed on this page, they are not redirected, because
 *   that could go on for ever.
 * - If **roles** are specified and the user does not have any of them,
 *   `unauthorizedComponent` is rendered.
 * - While auth state is loading, `fallback` is rendered (default: nothing).
 *
 * @example
 * ```tsx
 * import { CasProtectedRoute } from '@cas-system/react-cas-client';
 *
 * // Basic protection
 * <CasProtectedRoute fallback={<Spinner />}>
 *   <Dashboard />
 * </CasProtectedRoute>
 *
 * // Role-based protection
 * <CasProtectedRoute
 *   roles={['admin', 'manager']}
 *   unauthorizedComponent={<ForbiddenPage />}
 *   fallback={<Spinner />}
 * >
 *   <AdminPanel />
 * </CasProtectedRoute>
 * ```
 */
export function CasProtectedRoute({
  children,
  fallback = null,
  roles,
  unauthorizedComponent,
}: CasProtectedRouteProps) {
  const { isAuthenticated, isLoading, login, hasAnyRole } = useCasAuth();
  const [signOutsBefore] = useState(countSignOuts);

  // After every render, because a router can show another address with the same
  // component.
  useEffect(() => {
    if (isLoading || isAuthenticated || hasSignInFailedHere()) return;
    // When somebody signs out here, logout() decides where the browser goes.
    if (countSignOuts() === signOutsBefore) login();
  });

  if (!isAuthenticated) {
    return <>{fallback}</>;
  }

  // Authenticated but missing required roles
  if (roles && roles.length > 0 && !hasAnyRole(roles)) {
    return <>{unauthorizedComponent ?? fallback}</>;
  }

  // Authenticated and authorised
  return <>{children}</>;
}

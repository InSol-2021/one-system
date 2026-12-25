/**
 * @module @cas-system/react-cas-client
 * @description React SDK for CAS (Central Authentication System) integration.
 *
 * Provides hooks, components, and a context provider for seamless SSO
 * authentication with a CAS server.
 *
 * @example
 * ```tsx
 * import {
 *   CasProvider,
 *   useCasAuth,
 *   CasProtectedRoute,
 * } from '@cas-system/react-cas-client';
 * ```
 */

// ---------------------------------------------------------------------------
// Types
// ---------------------------------------------------------------------------
export type {
  CasConfig,
  CasUser,
  CasAuthState,
  CasAuthActions,
  CasContextValue,
} from './types.js';

// ---------------------------------------------------------------------------
// Core client
// ---------------------------------------------------------------------------
export { CasClient } from './cas-client.js';

// ---------------------------------------------------------------------------
// React Context & Provider
// ---------------------------------------------------------------------------
export { CasProvider, CasContext } from './CasProvider.js';
export type { CasProviderProps } from './CasProvider.js';

// ---------------------------------------------------------------------------
// Hooks
// ---------------------------------------------------------------------------
export { useCasAuth } from './hooks/useCasAuth.js';
export { useCasUser } from './hooks/useCasUser.js';
export type { UseCasUserReturn } from './hooks/useCasUser.js';

// ---------------------------------------------------------------------------
// Components
// ---------------------------------------------------------------------------
export { CasProtectedRoute } from './components/CasProtectedRoute.js';
export type { CasProtectedRouteProps } from './components/CasProtectedRoute.js';

export { CasLoginButton } from './components/CasLoginButton.js';
export type { CasLoginButtonProps } from './components/CasLoginButton.js';

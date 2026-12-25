import {
  createContext,
  useCallback,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from 'react';
import { CasClient, isCallbackPending, takeTokenFromUrl } from './cas-client.js';
import type { CasConfig, CasContextValue, CasUser } from './types.js';

/**
 * React Context for CAS authentication state and actions.
 *
 * Access this through the {@link useCasAuth} or {@link useCasUser} hooks
 * rather than consuming it directly.
 */
export const CasContext = createContext<CasContextValue | null>(null);
CasContext.displayName = 'CasContext';

/**
 * Props for the {@link CasProvider} component.
 */
export interface CasProviderProps {
  /** CAS configuration (server URL, client ID, etc.). */
  config: CasConfig;

  /** Child components that need access to CAS auth state. */
  children: ReactNode;

  /**
   * Callback invoked after successful authentication.
   * Useful for analytics, redirects, or syncing with app state.
   */
  onAuthSuccess?: (user: CasUser) => void;

  /**
   * Callback invoked when an authentication error occurs.
   * Useful for error reporting or showing notifications.
   */
  onAuthError?: (error: string) => void;
}

/**
 * CAS Authentication Provider.
 *
 * Wrap your application (or a subtree) in `<CasProvider>` to enable CAS
 * authentication. On mount the provider will:
 *
 * 1. If this is the callback page and the URL contains a `?token=` parameter,
 *    take it out of the URL, validate it via the backend and establish a
 *    session.
 * 2. Otherwise restore an existing user session.
 *
 * A token that the backend refuses sets `error`. A user who was signed in before
 * stays signed in.
 *
 * Render it outside your router (`<CasProvider><BrowserRouter>`). A router
 * copies the address when it is created, and only in that order the token is
 * gone by then.
 *
 * @example
 * ```tsx
 * import { CasProvider } from '@cas-system/react-cas-client';
 *
 * function App() {
 *   return (
 *     <CasProvider
 *       config={{
 *         serverUrl: 'https://cas.example.com',
 *         clientId: 'my-app',
 *         callbackUrl: 'https://myapp.com/auth/callback',
 *         backendValidateUrl: '/api/auth/validate',
 *       }}
 *       onAuthSuccess={() => console.log('Signed in')}
 *       onAuthError={(err) => console.error('Auth failed:', err)}
 *     >
 *       <YourApp />
 *     </CasProvider>
 *   );
 * }
 * ```
 */
export function CasProvider({
  config,
  children,
  onAuthSuccess,
  onAuthError,
}: CasProviderProps) {
  const [user, setUser] = useState<CasUser | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  // Stable reference to the CAS client — recreated only when config changes
  const client = useMemo(() => {
    // Here and not in the effect below, because the effects of the children
    // run before it and could read the token or send it in a Referer header.
    takeTokenFromUrl(config);
    return new CasClient(config);
  }, [config]);

  // -------------------------------------------------------------------------
  // Initialisation
  // -------------------------------------------------------------------------
  useEffect(() => {
    let cancelled = false;

    async function init() {
      try {
        // 1. If there was a ?token= in the URL, handle the callback. Strict
        //    mode and a new `config` object run this effect again. The second
        //    run then waits for the validation that the first one started.
        if (isCallbackPending()) {
          const validatedUser = await client.handleCallback();

          if (!cancelled && validatedUser) {
            setUser(validatedUser);
            setError(null);
            onAuthSuccess?.(validatedUser);
          }
        } else {
          // 2. Otherwise, try to restore a session
          const existingUser = client.getUser();

          if (!cancelled && existingUser) {
            setUser(existingUser);
          }
        }
      } catch (err) {
        if (!cancelled) {
          const message =
            err instanceof Error ? err.message : 'Authentication failed';
          setError(message);
          setUser(client.getUser());
          onAuthError?.(message);
        }
      } finally {
        if (!cancelled) {
          setIsLoading(false);
        }
      }
    }

    init();

    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [client]);

  // -------------------------------------------------------------------------
  // Actions
  // -------------------------------------------------------------------------

  const login = useCallback(
    (returnUrl?: string) => {
      client.login(returnUrl);
    },
    [client],
  );

  const consumeReturnUrl = useCallback(() => client.consumeReturnUrl(), [client]);

  const logout = useCallback(
    async (redirectUrl?: string) => {
      setUser(null);
      setError(null);
      await client.logout(redirectUrl);
    },
    [client],
  );

  const hasRole = useCallback(
    (role: string): boolean => {
      return user?.roles?.includes(role) ?? false;
    },
    [user],
  );

  const hasAnyRole = useCallback(
    (roles: string[]): boolean => {
      if (!user?.roles) return false;
      return roles.some((role) => user.roles!.includes(role));
    },
    [user],
  );

  // -------------------------------------------------------------------------
  // Context value
  // -------------------------------------------------------------------------

  const value = useMemo<CasContextValue>(
    () => ({
      user,
      isAuthenticated: user !== null,
      isLoading,
      error,
      login,
      consumeReturnUrl,
      logout,
      hasRole,
      hasAnyRole,
    }),
    [user, isLoading, error, login, consumeReturnUrl, logout, hasRole, hasAnyRole],
  );

  return <CasContext.Provider value={value}>{children}</CasContext.Provider>;
}

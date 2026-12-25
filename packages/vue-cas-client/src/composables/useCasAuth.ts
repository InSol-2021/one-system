import { computed, inject, type ComputedRef } from 'vue';
import type { CasUser, CasAuthContext } from '../types';
import { CAS_AUTH_KEY } from '../types';

/**
 * Return type of {@link useCasAuth}.
 */
export interface UseCasAuthReturn {
  /** Reactive reference to the authenticated user (or `null`). */
  user: ComputedRef<CasUser | null>;

  /** `true` when a valid session exists. */
  isAuthenticated: ComputedRef<boolean>;

  /** `true` while an async auth operation is in-flight. */
  isLoading: ComputedRef<boolean>;

  /**
   * The last error message, or `null`. A user who was signed in before a failed
   * validation stays signed in.
   */
  error: ComputedRef<string | null>;

  /**
   * Redirect to the CAS SSO login page.
   *
   * @param returnUrl - Address of your app to open after the sign-in, as for
   *   `router.push()`. Defaults to the current page. Your callback page gets it
   *   from `consumeReturnUrl()`.
   */
  login: (returnUrl?: string) => void;

  /**
   * Sign out of this app: forget the user, tell the CAS server, then leave the
   * page.
   *
   * @param redirectUrl - Address of your app to open. If omitted, or if the
   *   address is on another site, the start page of your site opens.
   */
  logout: (redirectUrl?: string) => Promise<void>;

  /**
   * Handle the CAS callback — take the token out of the URL, validate it, and
   * keep the user.
   *
   * @returns The authenticated user. Without a token, as after a reload of the
   *   callback page, the user who is already signed in.
   */
  handleCallback: () => Promise<CasUser>;

  /**
   * Read the address that `login()` or the router guard remembered, and delete
   * it. Call it on your callback page after the sign-in.
   *
   * @returns An address for `router.replace()`, or `null` if there is none.
   */
  consumeReturnUrl: () => string | null;
}

/**
 * Primary Composition API composable for CAS authentication.
 *
 * Must be called inside a component that is a descendant of an `app` where
 * `CasPlugin` has been installed.
 *
 * @example
 * ```vue
 * <script setup lang="ts">
 * import { useCasAuth } from '@cas-system/vue-cas-client';
 *
 * const { user, isAuthenticated, login, logout } = useCasAuth();
 * </script>
 *
 * <template>
 *   <div v-if="isAuthenticated">
 *     Hello, {{ user?.username }}!
 *     <button @click="logout()">Logout</button>
 *   </div>
 *   <div v-else>
 *     <button @click="login()">Login with CAS</button>
 *   </div>
 * </template>
 * ```
 *
 * @throws If called outside the `CasPlugin` provider scope.
 */
export function useCasAuth(): UseCasAuthReturn {
  const ctx = inject<CasAuthContext>(CAS_AUTH_KEY);

  if (!ctx) {
    throw new Error(
      '[vue-cas-client] useCasAuth() was called outside the CasPlugin provider scope. ' +
        'Make sure you have called `app.use(CasPlugin, { ... })` before using this composable.',
    );
  }

  const { client, state } = ctx;

  // -- Reactive computed refs derived from the shared state ---------------
  const user = computed(() => state.user);
  const isAuthenticated = computed(() => state.isAuthenticated);
  const isLoading = computed(() => state.isLoading);
  const error = computed(() => state.error);

  // -- Actions -----------------------------------------------------------

  /** Take over from the client who is signed in. */
  const refreshUser = (): void => {
    state.user = client.getUser();
    state.isAuthenticated = client.isAuthenticated();
  };

  const login = (returnUrl?: string): void => {
    client.login(returnUrl);
  };

  const logout = (redirectUrl?: string): Promise<void> => {
    const isDone = client.logout(redirectUrl);
    refreshUser();
    state.error = null;
    return isDone;
  };

  const handleCallback = async (): Promise<CasUser> => {
    const signOuts = client.countSignOuts();
    state.isLoading = true;
    state.error = null;

    try {
      return await client.handleCallback();
    } catch (err: unknown) {
      const isSignedOut = client.countSignOuts() !== signOuts;
      if (!isSignedOut) {
        state.error = err instanceof Error ? err.message : 'Authentication failed.';
      }
      throw err;
    } finally {
      refreshUser();
      state.isLoading = false;
    }
  };

  const consumeReturnUrl = (): string | null => client.consumeReturnUrl();

  return {
    user,
    isAuthenticated,
    isLoading,
    error,
    login,
    logout,
    handleCallback,
    consumeReturnUrl,
  };
}

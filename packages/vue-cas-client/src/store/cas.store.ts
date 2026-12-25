import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { CasClient } from '../cas-client';
import type { CasConfig, CasUser } from '../types';

/**
 * Pinia store for CAS authentication state management.
 *
 * This is an **optional** alternative to the plugin + composable approach.
 * It can be used standalone or alongside the Vue plugin.
 *
 * @example
 * ```ts
 * import { useCasStore } from '@cas-system/vue-cas-client';
 *
 * const auth = useCasStore();
 *
 * // Initialize once (e.g. in App.vue setup)
 * auth.init({
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://my-app.com/auth/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * });
 *
 * // Actions
 * auth.login();
 * await auth.handleCallback();
 * await auth.logout();
 * ```
 */
export const useCasStore = defineStore('cas-auth', () => {
  // -----------------------------------------------------------------------
  // State
  // -----------------------------------------------------------------------

  /** The authenticated user, or `null`. */
  const user = ref<CasUser | null>(null);

  /**
   * Copy of the client's token. The store does not return it, which keeps it
   * out of `$state` and so away from plugins that save the state.
   */
  const currentToken = ref<string | null>(null);

  /** Whether the user is authenticated. */
  const isAuthenticated = ref(false);

  /** Whether an async auth operation is in-flight. */
  const isLoading = ref(false);

  /** Last error message, or `null`. */
  const error = ref<string | null>(null);

  /** @internal The underlying CAS client instance. */
  let client: CasClient | null = null;

  // -----------------------------------------------------------------------
  // Getters
  // -----------------------------------------------------------------------

  /** The currently authenticated user (alias for `user`). */
  const currentUser = computed(() => user.value);

  /**
   * The JWT token of the sign-in that happened on this page, or `null`. It is
   * `null` after a page reload unless `persistToken` is on.
   */
  const token = computed(() => currentToken.value);

  /**
   * Returns a function to check whether the user has a specific role.
   *
   * @example
   * ```ts
   * if (auth.hasRole('admin')) { ... }
   * ```
   */
  const hasRole = computed(() => {
    return (role: string): boolean => {
      return user.value?.roles?.includes(role) ?? false;
    };
  });

  /**
   * Returns a function to check whether the user has **at least one** of
   * the given roles.
   */
  const hasAnyRole = computed(() => {
    return (roles: string[]): boolean => {
      if (!user.value?.roles) return false;
      return roles.some((r) => user.value!.roles!.includes(r));
    };
  });

  // -----------------------------------------------------------------------
  // Actions
  // -----------------------------------------------------------------------

  /**
   * Initialise the store with CAS configuration.
   *
   * Must be called once before any other action. Creates the underlying
   * `CasClient` and restores the user from `sessionStorage`.
   *
   * @param config - CAS configuration.
   */
  function init(config: CasConfig): void {
    client = new CasClient(config);
    checkAuth();
  }

  /**
   * Ensure the client has been initialised.
   *
   * @internal
   */
  function requireClient(): CasClient {
    if (!client) {
      throw new Error(
        '[vue-cas-client] CAS store has not been initialised. Call `init()` first.',
      );
    }
    return client;
  }

  /**
   * Redirect to the CAS login page.
   *
   * @param returnUrl - Address of your app to open after the sign-in. Defaults
   *   to the current page. Your callback page gets it from
   *   {@link consumeReturnUrl}.
   */
  function login(returnUrl?: string): void {
    requireClient().login(returnUrl);
  }

  /**
   * Handle the CAS callback — validate token and persist session.
   *
   * @returns The authenticated user. Without a token, as after a reload of the
   *   callback page, the user who is already signed in.
   */
  async function handleCallback(): Promise<CasUser> {
    const c = requireClient();
    const signOuts = c.countSignOuts();
    isLoading.value = true;
    error.value = null;

    try {
      return await c.handleCallback();
    } catch (err: unknown) {
      const isSignedOut = c.countSignOuts() !== signOuts;
      if (!isSignedOut) {
        error.value = err instanceof Error ? err.message : 'Authentication failed.';
      }
      throw err;
    } finally {
      checkAuth();
      isLoading.value = false;
    }
  }

  /**
   * Read the address that `login()` remembered, and delete it. Call it on your
   * callback page after the sign-in.
   *
   * @returns An address of your app like `/orders?page=2`, or `null`.
   */
  function consumeReturnUrl(): string | null {
    return requireClient().consumeReturnUrl();
  }

  /**
   * Sign out of this app: forget the user, tell the CAS server, then leave the
   * page.
   *
   * @param redirectUrl - Address of your app to open. If omitted, or if the
   *   address is on another site, the start page of your site opens.
   */
  function logout(redirectUrl?: string): Promise<void> {
    const isDone = requireClient().logout(redirectUrl);
    checkAuth();
    error.value = null;
    return isDone;
  }

  /**
   * Re-check the auth state of the client.
   *
   * Useful after navigating between pages or when you suspect the session
   * may have changed externally.
   */
  function checkAuth(): void {
    const c = requireClient();
    user.value = c.getUser();
    currentToken.value = c.getToken();
    isAuthenticated.value = c.isAuthenticated();
  }

  return {
    // State
    user,
    isAuthenticated,
    isLoading,
    error,

    // Getters
    currentUser,
    token,
    hasRole,
    hasAnyRole,

    // Actions
    init,
    login,
    handleCallback,
    consumeReturnUrl,
    logout,
    checkAuth,
  };
});

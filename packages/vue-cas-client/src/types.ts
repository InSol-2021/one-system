import type { InjectionKey } from 'vue';

// ---------------------------------------------------------------------------
// Configuration
// ---------------------------------------------------------------------------

/**
 * Configuration object for the CAS client.
 *
 * @example
 * ```ts
 * const config: CasConfig = {
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://my-app.com/auth/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * };
 * ```
 */
export interface CasConfig {
  /**
   * Base URL of the CAS server (no trailing slash).
   *
   * @example 'https://cas.example.com'
   */
  serverUrl: string;

  /**
   * The `client_id` registered on the CAS server for this application.
   */
  clientId: string;

  /**
   * The callback URL that is registered for your client. The CAS server always
   * returns there, whatever you set here.
   *
   * Set it. The SDK then handles `?token=` only on that page, and leaves a
   * `token` parameter of your own app on other pages alone. Without
   * `callbackUrl` every page counts as the callback page.
   */
  callbackUrl?: string;

  /**
   * URL of your **backend** endpoint that proxies token validation to the
   * CAS server. Tokens must **never** be validated in the browser because
   * that would expose the `client_secret`.
   *
   * Your backend should accept `POST { token }` and forward it to
   * `{serverUrl}/api/validate-token` along with `client_id` and
   * `client_secret`. It may reply with the user, with `{ user }`, or with the
   * CAS server's own reply `{ valid: true, user }`.
   *
   * @example '/api/auth/validate'
   */
  backendValidateUrl?: string;

  /**
   * Keep the user in `sessionStorage`, so that a page reload stays signed in.
   * With `false` the user is kept in memory only, and a reload signs the user
   * out of your app.
   *
   * @default true
   */
  persistUser?: boolean;

  /**
   * Keep the SSO token in `sessionStorage` too.
   *
   * Turn this on only if your app still sends the SSO token as a `Bearer`
   * credential after a page reload. Any script on your pages can read it there.
   * By default the token is kept in memory for the current page, and a token
   * that an older version of this SDK stored is deleted.
   *
   * @default false
   */
  persistToken?: boolean;
}

// ---------------------------------------------------------------------------
// User
// ---------------------------------------------------------------------------

/**
 * Authenticated CAS user object.
 */
export interface CasUser {
  /** Unique user identifier from the CAS server, which sends a number. It never changes. */
  id: string | number;

  /** Username (login handle). */
  username: string;

  /** E-mail address, unless `is_linked` is `true`. */
  email: string;

  /**
   * `true` when the person connected an account of your own app. `username` and
   * `email` then both hold the name of that account.
   */
  is_linked?: boolean;

  /**
   * Roles of this user. The CAS server does not send any. Your backend can add
   * them to its reply.
   *
   * @example ['admin', 'editor']
   */
  roles?: string[];
}

// ---------------------------------------------------------------------------
// Auth State
// ---------------------------------------------------------------------------

/**
 * Reactive authentication state exposed by the plugin and composables.
 */
export interface CasAuthState {
  /** The currently authenticated user, or `null`. */
  user: CasUser | null;

  /** `true` when a valid user session exists. */
  isAuthenticated: boolean;

  /** `true` while an async auth operation is in-flight. */
  isLoading: boolean;

  /**
   * The last error message, or `null`. A user who was signed in before a failed
   * validation stays signed in.
   */
  error: string | null;
}

// ---------------------------------------------------------------------------
// Plugin options
// ---------------------------------------------------------------------------

/**
 * Options accepted by `CasPlugin.install()`.
 */
export interface CasPluginOptions extends CasConfig {
  /**
   * When `true`, the plugin will automatically call `handleCallback()` on
   * install if the callback page was opened with a `token` query parameter.
   *
   * @default true
   */
  autoHandleCallback?: boolean;
}

// ---------------------------------------------------------------------------
// Navigation-guard options
// ---------------------------------------------------------------------------

/**
 * Options for the Vue Router navigation guard factory.
 */
export interface CasGuardOptions {
  /**
   * Override the CAS login URL used for unauthenticated redirects.
   * When omitted the guard uses the URL produced by `CasClient.getLoginUrl()`.
   */
  loginUrl?: string;

  /**
   * Global roles required to access *any* guarded route.
   * Per-route roles can be specified via `meta.roles`.
   */
  roles?: string[];

  /**
   * When `true` (default), unauthenticated users are redirected to the CAS
   * login page. When `false`, the guard simply rejects navigation.
   *
   * @default true
   */
  redirectToLogin?: boolean;
}

// ---------------------------------------------------------------------------
// Injection key
// ---------------------------------------------------------------------------

/**
 * Vue injection key used by the CAS plugin and composables to share the
 * reactive auth context across the component tree.
 */
export interface CasAuthContext {
  /** The underlying CAS client instance. */
  client: import('./cas-client').CasClient;

  /** Reactive auth state. */
  state: import('vue').Reactive<CasAuthState>;
}

/**
 * Symbol-based injection key for the CAS auth context. It is the same in every
 * copy of this package, because Vite's development server loads two.
 *
 * @example
 * ```ts
 * // Inside a component
 * const ctx = inject(CAS_AUTH_KEY);
 * ```
 */
export const CAS_AUTH_KEY: InjectionKey<CasAuthContext> = Symbol.for('cas-auth');

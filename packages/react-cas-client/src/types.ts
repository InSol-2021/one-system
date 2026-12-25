/**
 * @module types
 * @description Core TypeScript interfaces for the CAS Client SDK.
 */

/**
 * Configuration for the CAS client.
 *
 * @example
 * ```ts
 * const config: CasConfig = {
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://myapp.com/auth/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * };
 * ```
 */
export interface CasConfig {
  /**
   * The base URL of the CAS server (no trailing slash).
   * @example 'https://cas.example.com'
   */
  serverUrl: string;

  /**
   * The OAuth client ID registered with the CAS server.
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
   * URL of your backend endpoint that proxies token validation to the CAS server.
   * Tokens are NEVER validated in the browser — they must be sent to your backend,
   * which calls `POST {serverUrl}/api/validate-token` with the `client_secret`.
   *
   * It may reply with the user, or with the CAS server's own reply
   * `{ valid: true, user: {...} }`.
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

/**
 * Represents an authenticated CAS user.
 */
export interface CasUser {
  /** Unique user identifier from the CAS server, which sends a number. It never changes. */
  id: string | number;

  /** The user's login name. */
  username: string;

  /** The user's email address, unless `is_linked` is `true`. */
  email: string;

  /**
   * `true` when the person connected an account of your own app. `username` and
   * `email` then both hold the name of that account.
   */
  is_linked?: boolean;

  /**
   * Roles of this user (e.g. `['admin', 'editor']`). The CAS server does not
   * send any. Your backend can add them to its reply.
   */
  roles?: string[];
}

/**
 * The authentication state exposed by the CAS context and hooks.
 */
export interface CasAuthState {
  /** The currently authenticated user, or `null` if not authenticated. */
  user: CasUser | null;

  /** Whether the user is currently authenticated. */
  isAuthenticated: boolean;

  /** Whether the SDK is performing an authentication operation (e.g. validating a callback token). */
  isLoading: boolean;

  /**
   * The last authentication error, or `null` if no error occurred. A user who was
   * signed in before stays signed in.
   */
  error: string | null;
}

/**
 * Actions available through the CAS context.
 */
export interface CasAuthActions {
  /**
   * Redirect the user to the CAS SSO login page.
   * @param returnUrl - Address of your app to open after the login (defaults to the
   *   current page). Your callback page gets it from `consumeReturnUrl()`.
   */
  login: (returnUrl?: string) => void;

  /**
   * Read the address that `login()` remembered, and delete it. Call it on your
   * callback page in an effect, when `isAuthenticated` is `true`.
   * @returns An address of your app like `/orders?page=2`, or `null`.
   */
  consumeReturnUrl: () => string | null;

  /**
   * Sign out of this app: forget the user, tell the CAS server, then leave the page.
   * @param redirectUrl - Address of your app to open. If omitted, the page is loaded
   *   again. An address on another site opens the start page instead.
   */
  logout: (redirectUrl?: string) => Promise<void>;

  /**
   * Check whether the current user has a specific role.
   * @param role - The role to check.
   * @returns `true` if the user has the given role.
   */
  hasRole: (role: string) => boolean;

  /**
   * Check whether the current user has at least one of the given roles.
   * @param roles - The roles to check.
   * @returns `true` if the user has any of the given roles.
   */
  hasAnyRole: (roles: string[]) => boolean;
}

/**
 * The full context value provided by {@link CasProvider}.
 */
export interface CasContextValue extends CasAuthState, CasAuthActions {}

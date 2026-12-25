/**
 * @module @cas-system/nextjs-cas-client/types
 * @description Core TypeScript type definitions for the CAS Client SDK.
 */

// ---------------------------------------------------------------------------
// CAS Configuration
// ---------------------------------------------------------------------------

/**
 * Base configuration for connecting to the CAS server.
 *
 * @example
 * ```ts
 * const config: CasConfig = {
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://myapp.com/api/cas/callback',
 * };
 * ```
 */
export interface CasConfig {
  /** Base URL of the CAS server (no trailing slash). */
  serverUrl: string;

  /** OAuth / SSO client identifier registered on the CAS server. */
  clientId: string;

  /**
   * The callback URL as registered on the CAS server, which redirects there
   * after login whatever this says. The handlers take the public host name and
   * `https` of the app from it.
   */
  callbackUrl?: string;
}

/**
 * Server-side CAS configuration — extends {@link CasConfig} with the
 * client secret that **must never be exposed to the browser**.
 *
 * @example
 * ```ts
 * const serverConfig: CasServerConfig = {
 *   serverUrl: process.env.CAS_SERVER_URL!,
 *   clientId: process.env.CAS_CLIENT_ID!,
 *   clientSecret: process.env.CAS_CLIENT_SECRET!,
 * };
 * ```
 */
export interface CasServerConfig extends CasConfig {
  /** Secret key used for server-to-server token validation & generation. */
  clientSecret: string;
}

// ---------------------------------------------------------------------------
// CAS User
// ---------------------------------------------------------------------------

/**
 * Authenticated user object returned by the CAS server after token validation.
 *
 * @example
 * ```ts
 * const user = await cas.validateToken(token);
 * // { id: 7, username: 'jdoe', email: 'jdoe@example.com' }
 * ```
 */
export interface CasUser {
  /** Identifies the user and never changes. The CAS server sends a number: compare `String(user.id)`. */
  id: string;

  /** Login username. For a linked account, the name of that account in your app. */
  username: string;

  /** E-mail address. For a linked account the same as `username`, so not always an address. */
  email: string;

  /** `true` if the user has linked the CAS account to an account of your app. */
  is_linked?: boolean;

  /** Role names. The CAS server sends none: your app can add them before it calls `setCasSession()`. */
  roles?: string[];
}

// ---------------------------------------------------------------------------
// Session / Cookie
// ---------------------------------------------------------------------------

/**
 * Shape of the data persisted in the encrypted session cookie.
 * @internal
 */
export interface CasSessionData {
  /** The authenticated user. */
  user: CasUser;

  /**
   * Always `null`: the SSO token is single use and is not stored.
   * @deprecated Versions up to 1.0.1 returned the raw JWT here.
   */
  token: string | null;

  /** Unix-ms timestamp when the session was created. */
  createdAt: number;

  /** Unix-ms timestamp after which the server no longer accepts the session. */
  expiresAt?: number;
}

// ---------------------------------------------------------------------------
// Middleware
// ---------------------------------------------------------------------------

/**
 * Configuration for the Next.js CAS authentication middleware.
 *
 * @example
 * ```ts
 * const mwConfig: CasMiddlewareConfig = {
 *   protectedPaths: ['/dashboard', '/admin'],
 *   publicPaths: ['/dashboard/help'],
 *   loginPath: '/login',
 * };
 * ```
 */
export interface CasMiddlewareConfig {
  /**
   * Path prefixes that require authentication.
   * A request for one of these paths, or for anything below it, will be
   * checked for a valid CAS session cookie. That includes static files, and
   * other spellings of the path (upper case, percent-encoding).
   *
   * An entry is a plain path without `basePath`. Patterns such as `/admin/*`
   * are refused with an error.
   */
  protectedPaths: string[];

  /**
   * Custom path for the login page within the app.
   * When provided, unauthenticated users are redirected here instead of
   * directly to the CAS server login URL.
   * @default undefined — redirects straight to CAS server
   */
  loginPath?: string;

  /**
   * Paths that are explicitly public even if they match a protected prefix.
   * Useful for health-check endpoints nested under a protected prefix.
   * When both lists match, the longer entry decides: `'/'` here does not open
   * a protected `'/dashboard'`. These entries match only as they are written.
   */
  publicPaths?: string[];
}

// ---------------------------------------------------------------------------
// Auth Context (client-side)
// ---------------------------------------------------------------------------

/**
 * Shape of the value provided by `CasProvider` through React Context.
 */
export interface CasAuthContext {
  /** The current user, or `null` when not authenticated. */
  user: CasUser | null;

  /** `true` while the initial session fetch is in progress. */
  isLoading: boolean;

  /** `true` when a valid session exists. */
  isAuthenticated: boolean;

  /** Error from the last session fetch, if any. */
  error: Error | null;

  /**
   * Redirect the browser to the CAS login page. After the login, the callback
   * handler opens `returnUrl`, if that is another page of this app.
   */
  login: (returnUrl?: string) => void;

  /** End the session of this app and open its start page. The user stays signed in at the CAS server. */
  logout: () => Promise<void>;

  /** Re-fetch the session from the server. */
  refresh: () => Promise<void>;
}

// ---------------------------------------------------------------------------
// Handler helpers
// ---------------------------------------------------------------------------

/**
 * Configuration for the API route handlers.
 */
export interface CasHandlerConfig {
  /** Server-side CAS configuration. */
  cas: CasServerConfig;

  /**
   * URL to redirect to after successful login callback.
   * @default '/'
   */
  afterLoginUrl?: string;

  /**
   * URL to redirect to after logout.
   * @default '/'
   */
  afterLogoutUrl?: string;

  /**
   * How long a login lasts, in seconds. The server checks it, so a copied
   * cookie stops working after this time as well.
   * @default 28800 (8 hours)
   */
  maxAge?: number;
}

// ---------------------------------------------------------------------------
// Internal fetch helpers
// ---------------------------------------------------------------------------

/**
 * Response shape returned by `POST {CAS_BASE}/api/validate-token`.
 * Success: `{ valid: true, user: { id, username, email }, expires_at }`.
 * Failure: HTTP 401 with `{ error }`.
 * @internal
 */
export interface CasValidateResponse {
  valid?: boolean;
  user?: CasUser;
  expires_at?: string;
  error?: string;
}

/**
 * Response shape returned by `POST {CAS_BASE}/api/sso/token`.
 * Success: `{ redirect_url, token }`.
 * @internal
 */
export interface CasTokenResponse {
  redirect_url?: string;
  token?: string;
  error?: string;
}

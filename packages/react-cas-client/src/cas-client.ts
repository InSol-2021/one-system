import type { CasConfig, CasUser } from './types.js';

/** Key used to persist user data in sessionStorage. */
const STORAGE_KEY = 'cas_user';

/** Key of the JWT in sessionStorage. Only written when `persistToken` is on. */
const TOKEN_STORAGE_KEY = 'cas_token';

/** Key of the address to open after the sign-in. */
const RETURN_URL_STORAGE_KEY = 'cas_return_url';

/** The longest wait for an answer of the CAS server, in milliseconds. */
const TIME_LIMIT = 10_000;

/**
 * What this page load knows about the sign-in.
 *
 * It belongs to the page and not to one client, because apps create their own
 * client next to `<CasProvider>` to call `getToken()`, and the provider creates
 * a new client whenever its `config` object changes. It is never filled on a
 * server, where all visitors would share it.
 */
const page = {
  /** Token of the completed sign-in. */
  token: null as string | null,
  /** The user, when sessionStorage does not hold it. */
  user: null as CasUser | null,
  /** Last token found in the URL. Each token is sent to the backend once. */
  seenToken: null as string | null,
  /** Token found in the URL that still has to be sent to the backend. */
  waitingToken: null as string | null,
  /** The validation that is running now. */
  callback: null as Promise<CasUser | null> | null,
  /** Address of the page on which the sign-in failed. */
  failedAt: null as string | null,
  /** How often somebody signed out here. */
  signOuts: 0,
  /** The return address, while the code that asked for it is running. */
  returnUrl: null as string | null,
};

function readTokenFromUrl(): string | null {
  if (typeof window === 'undefined') return null;
  return new URLSearchParams(window.location.search).get('token');
}

/** The address without its `token` parameter. All other characters stay as they are. */
function withoutToken(address: string): string {
  const [, path, query = '', hash = ''] = /^([^?#]*)(\?[^#]*)?(#.*)?$/.exec(address)!;
  const otherParams = query
    .slice(1)
    .split('&')
    .filter((param) => !new URLSearchParams(param).has('token'))
    .join('&');

  return path + (otherParams && `?${otherParams}`) + hash;
}

/** Take this token out of the address bar and the session history. */
function removeTokenFromUrl(token: string): void {
  if (readTokenFromUrl() !== token) return;

  try {
    // Routers keep their own data in history.state, so pass it on.
    window.history.replaceState(window.history.state, '', withoutToken(window.location.href));
  } catch {
    // Browsers refuse this in a sandboxed frame. The sign-in still works there.
  }
}

/**
 * Whether this page is the app's callback page. A `token` parameter on another
 * page is the app's own, for example in a password-reset link.
 */
function isCallbackPage(config: CasConfig): boolean {
  return !config.callbackUrl || isHere(config.callbackUrl, pathOf);
}

const pathOf = (url: URL) => url.pathname.replace(/\/+$/, '');

/** The path, and the page that some routers keep in the hash, as in `/#/orders`. */
const routeOf = (url: URL) => pathOf(url) + (url.hash.startsWith('#/') ? url.hash : '#/');

/** Whether the address leads to the page that is open now. */
function isHere(address: string, partOf: (url: URL) => string): boolean {
  const here = new URL(window.location.href);

  try {
    return partOf(new URL(address, here)) === partOf(here);
  } catch {
    return true;
  }
}

/**
 * The address as a path of this app, like `/orders?page=2`, or `null` if it
 * leads to another site. Click handlers can pass an event instead of a text.
 */
function toOwnPath(address: unknown): string | null {
  if (typeof address !== 'string') return null;

  try {
    const { origin, pathname, search, hash } = new URL(address, document.baseURI);
    // As an address, a path that starts with "//" is another host.
    const isOwn = origin === window.location.origin && /^\/(?!\/)/.test(pathname);
    return isOwn ? pathname + search + hash : null;
  } catch {
    return null;
  }
}

/**
 * Remember the token of a CAS callback for {@link CasClient.handleCallback}, and
 * remove it from the address bar. Only on the callback page.
 *
 * @internal Not exported from the package. `CasProvider` calls it while it
 *   renders, which is before its children can read or send the URL.
 */
export function takeTokenFromUrl(config: CasConfig): void {
  const token = readTokenFromUrl();
  if (!token || !isCallbackPage(config)) return;

  removeTokenFromUrl(token);

  if (token !== page.seenToken) {
    page.seenToken = token;
    page.waitingToken = token;
  }
}

/**
 * Whether {@link CasClient.handleCallback} has a token to validate, or is doing so.
 * @internal Not exported from the package.
 */
export function isCallbackPending(): boolean {
  return page.waitingToken !== null || page.callback !== null;
}

/**
 * How often somebody signed out since this page was loaded.
 * @internal Not exported from the package.
 */
export function countSignOuts(): number {
  return page.signOuts;
}

/**
 * Whether a sign-in failed on the page that is open now.
 * @internal Not exported from the package.
 */
export function hasSignInFailedHere(): boolean {
  return page.failedAt !== null && isHere(page.failedAt, routeOf);
}

/** A signal that ends a request without an answer. */
function timeLimit(): AbortSignal {
  if (AbortSignal.timeout) return AbortSignal.timeout(TIME_LIMIT);

  const controller = new AbortController();
  setTimeout(() => controller.abort(), TIME_LIMIT);
  return controller.signal;
}

/**
 * Read the user from the reply of the backend, which is either the user itself
 * or the CAS server's envelope `{ valid: true, user: {...} }`.
 *
 * @returns `null` for any other reply. That includes every `valid` except `true`.
 */
function readUser(reply: unknown): CasUser | null {
  if (!isObject(reply)) return null;
  if ('valid' in reply && reply.valid !== true) return null;

  const user = 'user' in reply ? reply.user : reply;
  const isUser =
    isObject(user) &&
    (typeof user.id === 'number' || isText(user.id)) &&
    isText(user.username);

  return isUser ? (user as unknown as CasUser) : null;
}

function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

function isText(value: unknown): boolean {
  return typeof value === 'string' && value !== '';
}

// sessionStorage throws when the browser blocks it, for example in a frame
// without third-party storage.

function readStorage(key: string): string | null {
  try {
    return sessionStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeStorage(key: string, value: string): boolean {
  try {
    sessionStorage.setItem(key, value);
    return true;
  } catch {
    return false;
  }
}

function deleteStorage(key: string): void {
  try {
    sessionStorage.removeItem(key);
  } catch {
    // Nothing is stored then.
  }
}

/**
 * Core CAS (Central Authentication System) client for browser-side operations.
 *
 * This class handles the SSO redirect flow, token extraction from callback URLs,
 * session management, and role-based access checks. It keeps the user in
 * `sessionStorage` and the token in memory, see {@link CasConfig.persistUser}
 * and {@link CasConfig.persistToken}.
 *
 * **Security note:** Token validation is ALWAYS delegated to your backend.
 * This client never sends `client_secret` or validates JWTs in the browser.
 *
 * @example
 * ```ts
 * import { CasClient } from '@cas-system/react-cas-client';
 *
 * const client = new CasClient({
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://myapp.com/auth/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * });
 *
 * // Redirect to CAS login
 * client.login();
 *
 * // Handle the callback (after redirect back)
 * const user = await client.handleCallback();
 * ```
 */
export class CasClient {
  private readonly config: CasConfig;

  /**
   * Create a new CAS client instance.
   *
   * Deletes what the configuration does not allow in `sessionStorage`, such as
   * the token that version 1.0 of this SDK stored there.
   *
   * @param config - The CAS configuration object. Clients on the same page
   *   share one session, so give all of them the same configuration.
   */
  constructor(config: CasConfig) {
    this.config = config;

    if (typeof window === 'undefined') return;
    if (!config.persistToken) deleteStorage(TOKEN_STORAGE_KEY);
    if (config.persistUser === false) deleteStorage(STORAGE_KEY);
  }

  // ---------------------------------------------------------------------------
  // Login / Redirect
  // ---------------------------------------------------------------------------

  /**
   * Build the full CAS SSO login URL.
   *
   * The CAS server reads only `client_id`. It always returns to the callback
   * URL that is registered for the client, whatever `redirect_uri` says. To come
   * back to another page of your app, use {@link login}.
   *
   * @param returnUrl - Sent as `redirect_uri`. Falls back to
   *   `config.callbackUrl`, then to `window.location.href` without its `token`
   *   parameter.
   * @returns The complete login URL including query parameters.
   */
  getLoginUrl(returnUrl?: string): string {
    const redirectUri =
      returnUrl ??
      this.config.callbackUrl ??
      (typeof window !== 'undefined'
        ? withoutToken(window.location.href)
        : '');

    const params = new URLSearchParams({
      client_id: this.config.clientId,
      response_type: 'token',
      redirect_uri: redirectUri,
    });

    return `${this.config.serverUrl}/sso/login?${params.toString()}`;
  }

  /**
   * Redirect the browser to the CAS SSO login page.
   *
   * @param returnUrl - Address of your app that the person wants to see after
   *   the sign-in. Defaults to the current page. Addresses on other sites are
   *   ignored. The callback page gets it from {@link consumeReturnUrl}.
   */
  login(returnUrl?: string): void {
    if (typeof window === 'undefined') return;

    this.rememberReturnUrl(returnUrl);
    window.location.href = this.getLoginUrl(returnUrl);
  }

  /** @internal */
  private rememberReturnUrl(returnUrl: unknown): void {
    const { callbackUrl } = this.config;
    const isChosen = typeof returnUrl === 'string';
    // Another try on the callback page still leads to the page of the first one.
    if (!isChosen && callbackUrl && isHere(callbackUrl, routeOf)) return;

    const path = toOwnPath(isChosen ? returnUrl : window.location.href);
    if (path) writeStorage(RETURN_URL_STORAGE_KEY, path);
    else deleteStorage(RETURN_URL_STORAGE_KEY);
  }

  /**
   * Read the address that {@link login} remembered, and delete it. Call this on
   * your callback page after the sign-in, in an effect or an event handler.
   *
   * @returns An address of your app without its origin, like `/orders?page=2`,
   *   or `null` if there is none.
   */
  consumeReturnUrl(): string | null {
    const path = page.returnUrl ?? toOwnPath(readStorage(RETURN_URL_STORAGE_KEY));
    deleteStorage(RETURN_URL_STORAGE_KEY);

    // In strict mode React runs an effect twice in a row. Both get the address.
    page.returnUrl = path;
    queueMicrotask(() => {
      page.returnUrl = null;
    });

    return path && !isHere(path, routeOf) ? path : null;
  }

  // ---------------------------------------------------------------------------
  // Token Handling
  // ---------------------------------------------------------------------------

  /**
   * Extract the JWT token from the current URL's `?token=` query parameter.
   *
   * After the CAS server authenticates the user, it redirects back to
   * `callbackUrl?token=JWT_TOKEN`. This method reads that parameter and leaves
   * the URL as it is. {@link handleCallback}, {@link validateTokenViaBackend}
   * and `<CasProvider>` remove the parameter, and after that it is `null` here.
   *
   * @returns The JWT token string, or `null` if not present.
   */
  extractTokenFromUrl(): string | null {
    return readTokenFromUrl();
  }

  /**
   * Send the token to your backend for validation.
   *
   * Your backend should forward the token to
   * `POST {casServerUrl}/api/validate-token` along with `client_id` and
   * `client_secret` — values that must **never** be exposed to the browser.
   *
   * It may answer with the user object, or pass on the whole reply of the CAS
   * server, `{ valid: true, user: {...} }`. If the token is in the address bar
   * of the callback page, it is removed there first.
   *
   * @param token - The JWT token to validate.
   * @returns The validated {@link CasUser} object.
   * @throws {Error} If `backendValidateUrl` is not configured, the request
   *   fails, or the reply does not hold a user. The message holds the HTTP
   *   status but nothing from the reply.
   *
   * @example
   * ```ts
   * const user = await client.validateTokenViaBackend(token);
   * user.username; // 'john_doe'
   * ```
   */
  async validateTokenViaBackend(token: string): Promise<CasUser> {
    const { backendValidateUrl } = this.config;

    if (token === readTokenFromUrl() && isCallbackPage(this.config)) {
      removeTokenFromUrl(token);
    }

    if (!backendValidateUrl) {
      throw new Error(
        '[CAS Client] backendValidateUrl is not configured. ' +
          'Token validation must be performed by your backend server.',
      );
    }

    const response = await fetch(backendValidateUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token }),
      credentials: 'include',
    });

    if (!response.ok) {
      throw new Error(
        `[CAS Client] Token validation failed (${response.status}).`,
      );
    }

    // The parser's own error would quote the reply.
    const reply: unknown = await response.json().catch(() => null);
    const user = readUser(reply);

    if (!user) {
      throw new Error(
        `[CAS Client] Token validation failed (${response.status}): ` +
          'the backend did not reply with a valid user.',
      );
    }

    // On any other page than the callback page the token is still in the URL.
    removeTokenFromUrl(token);

    return user;
  }

  /**
   * Full callback handler: take the token out of the URL, validate it via the
   * backend, and keep the user for the session.
   *
   * Call this on the page the CAS server redirects to after login.
   *
   * A token works only once. If several parts of a page call this method while
   * the token is being validated, they all get the same result.
   *
   * With `config.callbackUrl`, a `token` parameter on any other page is left
   * alone, because it belongs to your own app.
   *
   * @returns The validated {@link CasUser}. Without a token, as after a reload
   *   of the callback page, the user who is already signed in, or `null`. Also
   *   `null` if somebody called {@link logout} in the meantime.
   * @throws {Error} If token validation fails. A user who was signed in before
   *   stays signed in. The same token is not tried again: send the user to
   *   {@link login} for a new one.
   */
  async handleCallback(): Promise<CasUser | null> {
    takeTokenFromUrl(this.config);

    if (page.waitingToken) {
      page.callback = this.signIn(page.waitingToken);
      page.waitingToken = null;
    }

    return page.callback ?? this.getUser();
  }

  /**
   * Validate the token and keep the user and the token.
   * @internal
   */
  private async signIn(token: string): Promise<CasUser | null> {
    const { signOuts } = page;

    try {
      const user = await this.validateTokenViaBackend(token);
      if (page.signOuts !== signOuts) return null;

      this.setUser(user);
      this.setToken(token);
      return user;
    } catch (error) {
      if (page.signOuts !== signOuts) return null;

      page.failedAt = window.location.href;
      throw error;
    } finally {
      page.callback = null;
    }
  }

  // ---------------------------------------------------------------------------
  // Session Management
  // ---------------------------------------------------------------------------

  /**
   * Retrieve the current user: from `sessionStorage`, or from memory with
   * `persistUser: false`.
   *
   * @returns The {@link CasUser}, or `null` if no session exists.
   */
  getUser(): CasUser | null {
    if (typeof window === 'undefined') return null;
    if (page.user || this.config.persistUser === false) return page.user;

    try {
      return readUser(JSON.parse(readStorage(STORAGE_KEY) ?? 'null'));
    } catch {
      return null;
    }
  }

  /**
   * Retrieve the JWT token of the sign-in that happened on this page.
   *
   * The token is kept in memory only, so this is `null` after a page reload,
   * unless `persistToken` is on. The CAS server accepts the token once, and
   * that has happened by now.
   *
   * @returns The token string, or `null`.
   */
  getToken(): string | null {
    if (typeof window === 'undefined') return null;

    return page.token ?? (this.config.persistToken ? readStorage(TOKEN_STORAGE_KEY) : null);
  }

  /**
   * Check whether a user session currently exists. Does not depend on the token.
   *
   * @returns `true` if there is a user.
   */
  isAuthenticated(): boolean {
    return this.getUser() !== null;
  }

  /**
   * Keep a {@link CasUser} in `sessionStorage`, or else in memory.
   * @internal
   */
  private setUser(user: CasUser): void {
    if (typeof window === 'undefined') return;

    const isStored =
      this.config.persistUser !== false &&
      writeStorage(STORAGE_KEY, JSON.stringify(user));
    page.user = isStored ? null : user;
  }

  /**
   * Keep the JWT token in memory, and with `persistToken` in `sessionStorage`.
   * @internal
   */
  private setToken(token: string): void {
    if (typeof window === 'undefined') return;

    page.token = token;
    if (this.config.persistToken) writeStorage(TOKEN_STORAGE_KEY, token);
  }

  /**
   * Clear all CAS-related data from memory and `sessionStorage`.
   * @internal
   */
  private clearSession(): void {
    if (typeof window === 'undefined') return;

    page.user = null;
    page.token = null;
    page.waitingToken = null;
    deleteStorage(STORAGE_KEY);
    deleteStorage(TOKEN_STORAGE_KEY);
    deleteStorage(RETURN_URL_STORAGE_KEY);
  }

  // ---------------------------------------------------------------------------
  // Logout
  // ---------------------------------------------------------------------------

  /**
   * Sign out of this app: forget the user, tell the CAS server, then leave the
   * page. The page is also left when the CAS server fails or does not answer.
   *
   * @param redirectUrl - Address of your app to open. If omitted, the page is
   *   loaded again. An address on another site opens the start page instead.
   */
  async logout(redirectUrl?: string): Promise<void> {
    page.signOuts += 1;
    this.clearSession();

    try {
      await fetch(`${this.config.serverUrl}/api/logout`, {
        method: 'POST',
        credentials: 'include',
        signal: timeLimit(),
      });
    } catch {
      // The person is signed out of this app all the same.
    }

    if (typeof window === 'undefined') return;

    if (redirectUrl) {
      window.location.href = toOwnPath(redirectUrl) ?? window.location.origin;
    } else {
      window.location.reload();
    }
  }

  // ---------------------------------------------------------------------------
  // Role Helpers
  // ---------------------------------------------------------------------------

  /**
   * Check whether the current user has a specific role.
   *
   * @param role - The role to check (case-sensitive).
   * @returns `true` if the stored user has the given role.
   */
  userHasRole(role: string): boolean {
    const user = this.getUser();
    return user?.roles?.includes(role) ?? false;
  }

  /**
   * Check whether the current user has **at least one** of the given roles.
   *
   * @param roles - The roles to check.
   * @returns `true` if the user has any of the specified roles.
   */
  userHasAnyRole(roles: string[]): boolean {
    const user = this.getUser();
    if (!user?.roles) return false;
    return roles.some((role) => user.roles!.includes(role));
  }

  /**
   * Check whether the current user has **all** of the given roles.
   *
   * @param roles - The roles to check.
   * @returns `true` if the user has every specified role.
   */
  userHasAllRoles(roles: string[]): boolean {
    const user = this.getUser();
    if (!user?.roles) return false;
    return roles.every((role) => user.roles!.includes(role));
  }
}

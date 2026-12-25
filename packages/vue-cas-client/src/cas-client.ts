import type { CasConfig, CasUser } from './types';

/** Key of the JWT in sessionStorage. Only written when `persistToken` is on. */
const TOKEN_STORAGE_KEY = 'cas_token';

/** Key used to persist the serialised user in sessionStorage. */
const USER_STORAGE_KEY = 'cas_user';

/** Key of the address to open after the sign-in. */
const RETURN_URL_STORAGE_KEY = 'cas_return_url';

/** The longest wait for an answer of the CAS server, in milliseconds. */
const TIME_LIMIT = 10_000;

/** What this SDK needs of a vue-router. */
interface AppRouter {
  afterEach(callback: () => void): unknown;
  readonly options: {
    readonly history: { readonly location: string; replace(to: string): void };
  };
}

/**
 * What this page load knows about the sign-in.
 *
 * It belongs to the page and not to one client, because the plugin, the Pinia
 * store and the app each create their own. It is never filled on a server,
 * where all visitors would share it.
 */
const page = {
  /** Token of the completed sign-in. */
  token: null as string | null,
  /** The user, when sessionStorage does not hold it. */
  user: null as CasUser | null,
  /** Last token that `handleCallback()` found in the URL. */
  callbackToken: null as string | null,
  /** Its validation, running or finished. */
  callback: null as Promise<CasUser> | null,
  /** The page that the CAS server opened with it. */
  callbackAddress: '',
  /** Token that must not show up in the address bar any more. */
  removedToken: null as string | null,
  /** How often somebody signed out here. */
  signOuts: 0,
  /** The vue-router of the app, if it has one. */
  router: null as AppRouter | null,
};

function readTokenFromUrl(): string | null {
  if (typeof window === 'undefined') return null;
  return new URLSearchParams(window.location.search).get('token');
}

/** The address without this token. All other characters stay as they are. */
function withoutToken(address: string, token: string): string {
  const [, path, query = '', hash = ''] = /^([^?#]*)(\?[^#]*)?(#[^]*)?$/.exec(address)!;
  const otherParams = query
    .slice(1)
    .split('&')
    .filter((param) => new URLSearchParams(param).get('token') !== token)
    .join('&');

  return path + (otherParams && `?${otherParams}`) + hash;
}

/**
 * Keep the token out of the addresses of a vue-router, and use its addresses
 * for the way back. With a base path or a hash history they differ from those
 * of the browser, and `router.replace()` expects them.
 *
 * @internal Not exported from the package. The plugin calls it.
 */
export function connectRouter(router: AppRouter): void {
  page.router = router;
  keepTokenOutOfUrl();
  router.afterEach(keepTokenOutOfUrl);
}

/** The page that is open now. */
function currentAddress(): string {
  return page.router?.options.history.location ?? window.location.href;
}

/** Take the token out of the address bar and the session history, for good. */
function removeTokenFromUrl(token: string): void {
  page.removedToken = token;
  keepTokenOutOfUrl();
}

/**
 * Take the token out of the address bar again if vue-router has put it back.
 *
 * vue-router copies the address when it is created, and writes that copy to the
 * address bar when its first navigation ends. It also keeps the addresses of
 * the current page and its neighbours in `history.state`, and writes the
 * current one back when it leaves the page.
 */
function keepTokenOutOfUrl(): void {
  const token = page.removedToken;
  if (token === null || typeof window === 'undefined') return;

  const address = withoutToken(window.location.href, token);
  const state = { ...window.history.state };
  let isStateClean = true;

  for (const [key, value] of Object.entries(state)) {
    if (typeof value !== 'string') continue;
    state[key] = withoutToken(value, token);
    isStateClean &&= state[key] === value;
  }

  try {
    if (address !== window.location.href || !isStateClean) {
      window.history.replaceState(isStateClean ? window.history.state : state, '', address);
    }
  } catch {
    // Browsers refuse this in a sandboxed frame. The sign-in still works there.
    return;
  }

  const routerHistory = page.router?.options.history;
  if (!routerHistory) return;

  const location = withoutToken(routerHistory.location, token);
  if (location !== routerHistory.location) routerHistory.replace(location);
}

/**
 * Whether this page is the app's callback page. A `token` parameter on another
 * page is the app's own, for example in a password-reset link.
 */
function isCallbackPage(callbackUrl: string | undefined): boolean {
  return !callbackUrl || isSame(pathOf, callbackUrl, window.location.href);
}

const pathOf = (url: URL) => url.pathname.replace(/\/+$/, '');

/** The path, and the page that some routers keep in the hash, as in `/#/orders`. */
const routeOf = (url: URL) => pathOf(url) + (url.hash.startsWith('#/') ? url.hash : '#/');

function isSame(partOf: (url: URL) => string, a: string, b: string): boolean {
  const [first, second] = [a, b].map((address) => {
    try {
      return partOf(new URL(address, window.location.href));
    } catch {
      return null;
    }
  });
  return first === null || second === null || first === second;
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

/** A signal that ends a request without an answer. */
function timeLimit(): AbortSignal {
  if (AbortSignal.timeout) return AbortSignal.timeout(TIME_LIMIT);

  const controller = new AbortController();
  setTimeout(() => controller.abort(), TIME_LIMIT);
  return controller.signal;
}

/**
 * Read the user from the reply of the backend, which is the user itself, or
 * `{ user }`, or the CAS server's envelope `{ valid: true, user }`.
 *
 * @returns `null` for any other reply. That includes every `valid` except `true`.
 */
function readUser(reply: unknown): CasUser | null {
  if (!isObject(reply)) return null;
  if ('valid' in reply && reply.valid !== true) return null;

  const user = ('user' in reply ? reply.user : reply) as Partial<CasUser> | null;
  const isUser =
    isObject(user) &&
    (typeof user.id === 'number' || isText(user.id)) &&
    isText(user.username);

  return isUser ? (user as CasUser) : null;
}

function isObject(value: unknown): value is object {
  return typeof value === 'object' && value !== null;
}

function isText(value: unknown): boolean {
  return typeof value === 'string' && value !== '';
}

// There is no window on a server, and its sessionStorage throws when the
// browser blocks it, for example in a frame without third-party storage.

function readStorage(key: string): string | null {
  try {
    return window.sessionStorage.getItem(key);
  } catch {
    return null;
  }
}

function writeStorage(key: string, value: string): boolean {
  try {
    window.sessionStorage.setItem(key, value);
    return true;
  } catch {
    return false;
  }
}

function deleteStorage(key: string): void {
  try {
    window.sessionStorage.removeItem(key);
  } catch {
    // Nothing is stored then.
  }
}

/**
 * Browser-side CAS client.
 *
 * Handles the SSO redirect flow, token extraction, backend-delegated
 * validation, user retrieval, role checks, and logout. It keeps the user in
 * `sessionStorage` and the token in memory, see {@link CasConfig.persistUser}
 * and {@link CasConfig.persistToken}.
 *
 * > **Security note** — Token validation is **never** performed in the
 * > browser. The `validateTokenViaBackend()` method delegates to your own
 * > backend, which has access to the `client_secret`.
 *
 * @example
 * ```ts
 * const client = new CasClient({
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://my-app.com/auth/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * });
 *
 * // Redirect to CAS login
 * client.login();
 *
 * // On callback page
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
   * @param config - CAS configuration. See {@link CasConfig}. Clients on the
   *   same page share one session, so give all of them the same configuration.
   */
  constructor(config: CasConfig) {
    if (!config.serverUrl) {
      throw new Error('[vue-cas-client] "serverUrl" is required.');
    }
    if (!config.clientId) {
      throw new Error('[vue-cas-client] "clientId" is required.');
    }

    this.config = {
      serverUrl: config.serverUrl.replace(/\/+$/, ''),
      clientId: config.clientId,
      callbackUrl: config.callbackUrl,
      backendValidateUrl: config.backendValidateUrl,
      persistUser: config.persistUser ?? true,
      persistToken: config.persistToken ?? false,
    };

    if (typeof window === 'undefined') return;
    if (!this.config.persistToken) deleteStorage(TOKEN_STORAGE_KEY);
    if (!this.config.persistUser) deleteStorage(USER_STORAGE_KEY);
  }

  // -----------------------------------------------------------------------
  // Login helpers
  // -----------------------------------------------------------------------

  /**
   * Build the full CAS SSO login URL.
   *
   * Per the CAS protocol the browser is redirected to
   * `GET {serverUrl}/sso/login?client_id={clientId}`. The CAS server uses the
   * callback URL **registered** for this `client_id` and then 302-redirects
   * back to it with the issued token appended as `?token=<jwt>`. The client
   * does not pass a `redirect_uri`/`response_type` on this request.
   *
   * @param _returnUrl - Unused. Kept for backwards-compatible call sites; the
   *   post-login destination is the callback URL registered on the CAS server.
   * @returns The CAS login URL.
   */
  getLoginUrl(_returnUrl?: string): string {
    const params = new URLSearchParams({
      client_id: this.config.clientId,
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
    window.location.href = this.getLoginUrl();
  }

  /** @internal The router guard calls it with the page that was asked for. */
  rememberReturnUrl(returnUrl?: unknown): void {
    const { callbackUrl } = this.config;
    const isChosen = typeof returnUrl === 'string';
    // Another try on the callback page still leads to the page of the first one.
    if (!isChosen && callbackUrl && isSame(routeOf, callbackUrl, window.location.href)) return;

    const path = toOwnPath(isChosen ? returnUrl : currentAddress());
    if (path) writeStorage(RETURN_URL_STORAGE_KEY, path);
    else deleteStorage(RETURN_URL_STORAGE_KEY);
  }

  /**
   * Read the address that {@link login} or the router guard remembered, and
   * delete it. Call this on your callback page after the sign-in.
   *
   * @returns An address of your app like `/orders?page=2`, for
   *   `router.replace()`, or `null` if there is none.
   */
  consumeReturnUrl(): string | null {
    const path = toOwnPath(readStorage(RETURN_URL_STORAGE_KEY));
    deleteStorage(RETURN_URL_STORAGE_KEY);

    return path && !isSame(routeOf, path, currentAddress()) ? path : null;
  }

  // -----------------------------------------------------------------------
  // Token handling
  // -----------------------------------------------------------------------

  /**
   * Extract the JWT `token` from the current page URL query string.
   *
   * The CAS server redirects back to the callback URL with
   * `?token=JWT_TOKEN`. This method reads that value and leaves the URL as it
   * is. {@link handleCallback} and {@link validateTokenViaBackend} remove the
   * parameter, and after that it is `null` here.
   *
   * @returns The JWT string, or `null` if not present.
   */
  extractTokenFromUrl(): string | null {
    return readTokenFromUrl();
  }

  /**
   * Validate a JWT token by delegating to your **backend** validation
   * endpoint.
   *
   * Your backend should accept `POST { token }` and forward it to the CAS
   * server at `{serverUrl}/api/validate-token` along with the `client_id`
   * and `client_secret` stored server-side.
   *
   * It may answer with the user object, with `{ user }`, or pass on the whole
   * reply of the CAS server, `{ valid: true, user }`. If the token is in the
   * address bar of the callback page, it is removed there first.
   *
   * @param token - The JWT string to validate.
   * @returns The validated {@link CasUser} object.
   * @throws If no `backendValidateUrl` is configured, the request fails, or the
   *   reply does not hold a user. The message holds the HTTP status but nothing
   *   from the reply.
   */
  async validateTokenViaBackend(token: string): Promise<CasUser> {
    const validateUrl = this.config.backendValidateUrl;
    const isInUrl = token === readTokenFromUrl();

    if (isInUrl && isCallbackPage(this.config.callbackUrl)) {
      removeTokenFromUrl(token);
    }

    if (!validateUrl) {
      throw new Error(
        '[vue-cas-client] "backendValidateUrl" must be configured to validate tokens. ' +
          'Tokens must never be validated in the browser.',
      );
    }

    const response = await fetch(validateUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ token }),
    });

    if (!response.ok) {
      throw new Error(
        `[vue-cas-client] Token validation failed (${response.status}).`,
      );
    }

    // The parser's own error would quote the reply.
    const reply: unknown = await response.json().catch(() => null);
    const user = readUser(reply);

    if (!user) {
      throw new Error(
        '[vue-cas-client] Backend validation returned an invalid user object.',
      );
    }

    // On any other page than the callback page the token is still in the URL.
    if (isInUrl) removeTokenFromUrl(token);

    return user;
  }

  // -----------------------------------------------------------------------
  // Callback handling
  // -----------------------------------------------------------------------

  /**
   * Handle the CAS callback — take the token out of the URL, validate it via
   * the backend, and keep the user for the session.
   *
   * Call this method on your callback page (e.g. `/auth/callback`).
   *
   * A token works only once. The plugin (with `autoHandleCallback`) and your
   * callback page may both call this method: the token is sent to the backend
   * once, and every call on this page gets the same result.
   *
   * With `config.callbackUrl`, a `token` parameter on any other page is left
   * alone, because it belongs to your own app.
   *
   * @returns The authenticated {@link CasUser}. Without a token, as after a
   *   reload of the callback page, the user who is already signed in.
   * @throws If there is neither a token nor a user, if validation fails, or if
   *   somebody called {@link logout} in the meantime. A user who was signed in
   *   before a failed validation stays signed in. The same token is not tried
   *   again: send the user to {@link login} for a new one.
   */
  async handleCallback(): Promise<CasUser> {
    const token = this.readCallbackToken();

    if (token && token !== page.callbackToken) {
      page.callbackToken = token;
      page.callbackAddress = withoutToken(window.location.href, token);
      page.callback = this.signIn(token);
    }

    const user = (await page.callback) ?? this.getUser();
    if (!user) {
      throw new Error(
        '[vue-cas-client] No token found in the callback URL.',
      );
    }

    return user;
  }

  /**
   * The token of the CAS server, if it is still in the URL of the callback page.
   * @internal
   */
  readCallbackToken(): string | null {
    const token = readTokenFromUrl();
    return token && isCallbackPage(this.config.callbackUrl) ? token : null;
  }

  /**
   * Whether the CAS server opened this page of the app. If nobody is signed in
   * all the same, an automatic login from here might never end.
   *
   * @param address - The page in question, if it may be another one than the
   *   page that is open now.
   * @internal
   */
  isOpenedByCas(address?: string): boolean {
    const isOpened =
      this.readCallbackToken() !== null ||
      (page.callback !== null && isSame(routeOf, page.callbackAddress, window.location.href));

    return isOpened && (address === undefined || isSame(routeOf, address, currentAddress()));
  }

  /** @internal Validate the token and keep the user and the token. */
  private async signIn(token: string): Promise<CasUser> {
    const { signOuts } = page;

    try {
      const user = await this.validateTokenViaBackend(token);
      if (page.signOuts !== signOuts) {
        throw new Error('[vue-cas-client] Signed out during the sign-in.');
      }

      this.setToken(token);
      this.setUser(user);
      return user;
    } finally {
      keepTokenOutOfUrl();
    }
  }

  // -----------------------------------------------------------------------
  // Session accessors
  // -----------------------------------------------------------------------

  /**
   * Retrieve the currently authenticated user: from `sessionStorage`, or from
   * memory with `persistUser: false`.
   *
   * @returns The {@link CasUser}, or `null` if no session exists.
   */
  getUser(): CasUser | null {
    if (page.user || !this.config.persistUser) return page.user;

    try {
      return JSON.parse(readStorage(USER_STORAGE_KEY) ?? 'null') as CasUser | null;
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
   * @returns The JWT string, or `null`.
   */
  getToken(): string | null {
    return page.token ?? (this.config.persistToken ? readStorage(TOKEN_STORAGE_KEY) : null);
  }

  /**
   * Check whether the user is currently authenticated, i.e. whether there is a
   * user. Does not depend on the token.
   */
  isAuthenticated(): boolean {
    return this.getUser() !== null;
  }

  // -----------------------------------------------------------------------
  // Logout
  // -----------------------------------------------------------------------

  /**
   * Sign out of this app: forget the user, tell the CAS server, then leave the
   * page. The page is also left when the CAS server fails or does not answer.
   * No token is sent.
   *
   * @param redirectUrl - Address of your app to open. If omitted, or if the
   *   address is on another site, the start page of your site opens.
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

    if (typeof window !== 'undefined') {
      window.location.href = toOwnPath(redirectUrl) ?? window.location.origin;
    }
  }

  /** @internal How often somebody signed out since this page was loaded. */
  countSignOuts(): number {
    return page.signOuts;
  }

  // -----------------------------------------------------------------------
  // Role helpers
  // -----------------------------------------------------------------------

  /**
   * Check if the current user has a specific role.
   *
   * @param role - The role to check for.
   */
  userHasRole(role: string): boolean {
    const user = this.getUser();
    return user?.roles?.includes(role) ?? false;
  }

  /**
   * Check if the current user has **at least one** of the given roles.
   *
   * @param roles - Roles to check.
   */
  userHasAnyRole(roles: string[]): boolean {
    const user = this.getUser();
    if (!user?.roles) return false;
    return roles.some((role) => user.roles!.includes(role));
  }

  /**
   * Check if the current user has **all** of the given roles.
   *
   * @param roles - Roles to check.
   */
  userHasAllRoles(roles: string[]): boolean {
    const user = this.getUser();
    if (!user?.roles) return false;
    return roles.every((role) => user.roles!.includes(role));
  }

  // -----------------------------------------------------------------------
  // Internal helpers
  // -----------------------------------------------------------------------

  /** @internal Keep the token in memory, and with `persistToken` in sessionStorage. */
  private setToken(token: string): void {
    page.token = token;
    if (this.config.persistToken) writeStorage(TOKEN_STORAGE_KEY, token);
  }

  /** @internal Keep the user in sessionStorage, or else in memory. */
  private setUser(user: CasUser): void {
    const isStored =
      this.config.persistUser && writeStorage(USER_STORAGE_KEY, JSON.stringify(user));
    page.user = isStored ? null : user;
  }

  /** @internal Forget the user and the token, in memory and in sessionStorage. */
  clearSession(): void {
    page.token = null;
    page.user = null;
    page.callback = null;
    deleteStorage(TOKEN_STORAGE_KEY);
    deleteStorage(USER_STORAGE_KEY);
    deleteStorage(RETURN_URL_STORAGE_KEY);
  }
}

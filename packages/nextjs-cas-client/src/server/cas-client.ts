/**
 * @module @cas-system/nextjs-cas-client/server/cas-client
 * @description Server-side CAS client for token validation, generation, and
 * SSO login URL construction.  Uses only the built-in `fetch` API — zero
 * external dependencies.
 *
 * **IMPORTANT:** This module must only run on the server. It requires the
 * `clientSecret` which must never be sent to the browser.
 */

import type {
  CasServerConfig,
  CasUser,
  CasValidateResponse,
  CasTokenResponse,
} from '../types.js';

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** How long a request to the CAS server may take, in milliseconds. */
const TIMEOUT = 10_000;

/**
 * Normalise a base URL by stripping a trailing slash.
 * @internal
 */
function normaliseUrl(url: string): string {
  return url.replace(/\/+$/, '');
}

/**
 * Only an error code or class: messages can contain parts of the response.
 * @internal
 */
function describeError(err: unknown): string {
  const { name, cause } = err as Error & { cause?: { code?: string } };
  return cause?.code ?? name;
}

/**
 * The status of a reply that is not 200. For a redirect it adds the server that it leads to, but not
 * the whole address, which can contain anything.
 * @internal
 */
function describeStatus(res: Response, url: string): string {
  // Some runtimes hide the status of a redirect that is not followed.
  const isRedirect = (res.status >= 300 && res.status < 400) || res.type === 'opaqueredirect';
  if (!isRedirect) return String(res.status);

  let target = 'an unknown address';
  try {
    target = new URL(res.headers.get('location')!, url).origin;
  } catch {
    // no address, or not a valid one
  }
  return (
    `${res.status}, a redirect to ${target}. It is not followed, because the request contains ` +
    'secrets. Set serverUrl (CAS_SERVER_URL) to the address that answers without a redirect.'
  );
}

/**
 * Whether the `user` in a reply is somebody: it needs an ID and a name.
 * @internal
 */
function isUser(user: CasUser | null | undefined): user is CasUser {
  const { id, username }: { id?: unknown; username?: unknown } = user ?? {};
  const hasId = typeof id === 'number' || (typeof id === 'string' && id !== '');
  return hasId && typeof username === 'string' && username !== '';
}

// ---------------------------------------------------------------------------
// CasClient
// ---------------------------------------------------------------------------

/**
 * Server-side CAS client.
 *
 * @example
 * ```ts
 * import { CasClient } from '@cas-system/nextjs-cas-client/server';
 *
 * const cas = new CasClient({
 *   serverUrl: process.env.CAS_SERVER_URL!,
 *   clientId: process.env.CAS_CLIENT_ID!,
 *   clientSecret: process.env.CAS_CLIENT_SECRET!,
 *   callbackUrl: process.env.CAS_CALLBACK_URL,
 * });
 *
 * // Validate a token received from the callback
 * const user = await cas.validateToken(token);
 * ```
 */
export class CasClient {
  private readonly config: CasServerConfig & { serverUrl: string };

  constructor(config: CasServerConfig) {
    if (!config.serverUrl) throw new Error('[CasClient] serverUrl is required');
    if (!config.clientId) throw new Error('[CasClient] clientId is required');
    if (!config.clientSecret)
      throw new Error('[CasClient] clientSecret is required');

    this.config = {
      ...config,
      serverUrl: normaliseUrl(config.serverUrl),
    };
  }

  // -----------------------------------------------------------------------
  // Login URL
  // -----------------------------------------------------------------------

  /**
   * Build the CAS SSO login URL.
   *
   * @param returnUrl - Sent as `redirect_uri`, with `config.callbackUrl` as
   *                    the default. The CAS server ignores it and always
   *                    returns to the registered callback URL.
   * @returns Fully-qualified CAS login URL.
   *
   * @example
   * ```ts
   * redirect(cas.getLoginUrl());
   * ```
   */
  getLoginUrl(returnUrl?: string): string {
    const callbackUrl =
      returnUrl ?? this.config.callbackUrl ?? '/api/cas/callback';
    const params = new URLSearchParams({
      client_id: this.config.clientId,
      response_type: 'token',
      redirect_uri: callbackUrl,
    });
    return `${this.config.serverUrl}/sso/login?${params.toString()}`;
  }

  // -----------------------------------------------------------------------
  // Token Validation
  // -----------------------------------------------------------------------

  /**
   * Validate a JWT token with the CAS server (server-to-server call).
   *
   * The server accepts a token once. It has no use afterwards: keep the
   * returned user in your session, not the token.
   *
   * @param token - The JWT token received from the CAS callback.
   * @returns The authenticated {@link CasUser} or `null` if invalid.
   *
   * @example
   * ```ts
   * const user = await cas.validateToken(token);
   * if (!user) throw new Error('Invalid token');
   * ```
   */
  async validateToken(token: string): Promise<CasUser | null> {
    const data = await this.post<CasValidateResponse>('validateToken', '/api/validate-token', {
      token,
      client_id: this.config.clientId,
      client_secret: this.config.clientSecret,
    });
    return data?.valid === true && isUser(data.user) ? data.user : null;
  }

  // -----------------------------------------------------------------------
  // Token Generation
  // -----------------------------------------------------------------------

  /**
   * Generate a JWT token for the given username (server-to-server).
   *
   * This is useful for machine-to-machine auth flows or impersonation
   * when the calling service already knows the target user.  The token signs
   * that user in, so do not store or log it.
   *
   * @param username - The username to issue a token for.
   * @returns The JWT string or `null` on failure.
   */
  async generateToken(username: string): Promise<string | null> {
    const data = await this.post<CasTokenResponse>('generateToken', '/api/sso/token', {
      client_id: this.config.clientId,
      client_secret: this.config.clientSecret,
      username,
    });
    return data?.token || null;
  }

  // -----------------------------------------------------------------------
  // Logout
  // -----------------------------------------------------------------------

  /**
   * Notify the CAS server of a logout event.
   *
   * @param _token - Ignored. The CAS server has no use for a token here, so
   *                 it is not sent.
   * @returns `true` if the server acknowledged the logout.
   */
  async logout(_token?: string | null): Promise<boolean> {
    const reply = await this.post('logout', '/api/logout', { client_id: this.config.clientId });
    return reply !== null;
  }

  // -----------------------------------------------------------------------
  // Requests
  // -----------------------------------------------------------------------

  /**
   * Send a request to the CAS server. Redirects are not followed, so the secrets in it only go to
   * the configured server.
   *
   * @returns The JSON body of a reply with status 200. Anything else is logged and returns `null`.
   */
  private async post<Reply>(method: string, path: string, body: object): Promise<Reply | null> {
    const url = this.config.serverUrl + path;
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(body),
        cache: 'no-store',
        redirect: 'manual',
        signal: AbortSignal.timeout(TIMEOUT),
      });
      if (res.status !== 200) {
        console.error(`[CasClient] ${method} failed: ${describeStatus(res, url)}`);
        return null;
      }
      return (await res.json()) as Reply;
    } catch (err) {
      console.error(`[CasClient] ${method} error:`, describeError(err));
      return null;
    }
  }

  // -----------------------------------------------------------------------
  // Role helpers
  // -----------------------------------------------------------------------

  /**
   * Check whether a user has **all** of the specified roles. The CAS server
   * sends no roles, so your app has to add them.
   *
   * @param user  - The CAS user.
   * @param roles - Required roles.
   * @returns `true` if the user possesses every role.
   */
  static hasRoles(user: CasUser, roles: string[]): boolean {
    if (!user.roles) return roles.length === 0;
    return roles.every((r) => user.roles!.includes(r));
  }

  /**
   * Check whether a user has **at least one** of the specified roles. The CAS
   * server sends no roles, so your app has to add them.
   *
   * @param user  - The CAS user.
   * @param roles - Roles to check.
   * @returns `true` if the user possesses any of the roles.
   */
  static hasAnyRole(user: CasUser, roles: string[]): boolean {
    if (!user.roles) return false;
    return roles.some((r) => user.roles!.includes(r));
  }
}

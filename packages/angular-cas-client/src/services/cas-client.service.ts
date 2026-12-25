import { Inject, Injectable } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Observable, of, catchError, map, throwError } from 'rxjs';

import { CAS_CONFIG, type CasConfig, type CasUser } from '../models/cas-config.model';
import { readTokenFromUrl, removeTokenFromUrl } from '../utils/address-bar';
import { readUser } from '../utils/read-user';
import { CasSession, rememberReturnUrl } from '../utils/session';
import { timeLimit } from '../utils/time-limit';
import { toLocalPath } from '../utils/urls';

/**
 * Low-level CAS client service.
 *
 * Handles direct interactions with the CAS server and local session
 * management (user retrieval, role checks). It keeps the user in
 * `sessionStorage` and the token in memory, see `persistUser` and
 * `persistToken` in {@link CasConfig}.
 *
 * > **Tip:** For most application code prefer the higher-level
 * > {@link CasAuthService} which wraps this service with reactive
 * > `Observable` streams.
 *
 * @example
 * ```typescript
 * constructor(private cas: CasClientService) {}
 *
 * onLogin(): void {
 *   this.cas.login('/dashboard');
 * }
 * ```
 */
@Injectable({ providedIn: 'root' })
export class CasClientService {
  /** Resolved callback URL — falls back to `origin + '/cas/callback'`. */
  private readonly callbackUrl: string;

  private readonly session: CasSession;

  constructor(
    @Inject(CAS_CONFIG) private readonly config: CasConfig,
    private readonly http: HttpClient,
  ) {
    this.callbackUrl =
      this.config.callbackUrl ??
      `${typeof window !== 'undefined' ? window.location.origin : ''}/cas/callback`;
    this.session = new CasSession(this.config);
  }

  // ---------------------------------------------------------------------------
  //  Login helpers
  // ---------------------------------------------------------------------------

  /**
   * Build the full CAS SSO login URL.
   *
   * @param returnUrl - Optional URL to redirect the user to after the CAS
   *   callback has been processed.  Stored in `sessionStorage` so the
   *   callback component can read it later.  It must be a page of this app.
   * @returns The absolute CAS login URL.
   *
   * @example
   * ```typescript
   * const url = this.cas.getLoginUrl('/settings');
   * ```
   */
  getLoginUrl(returnUrl?: string): string {
    if (returnUrl) {
      rememberReturnUrl(returnUrl);
    }

    const params = new URLSearchParams({
      client_id: this.config.clientId,
      response_type: 'token',
      redirect_uri: this.callbackUrl,
    });

    return `${this.config.serverUrl}/sso/login?${params.toString()}`;
  }

  /**
   * Redirect the browser to the CAS SSO login page.
   *
   * @param returnUrl - URL to navigate to after successful authentication.
   */
  login(returnUrl?: string): void {
    if (typeof window !== 'undefined') {
      window.location.href = this.getLoginUrl(returnUrl);
    }
  }

  // ---------------------------------------------------------------------------
  //  Token handling
  // ---------------------------------------------------------------------------

  /**
   * Extract the JWT token from the current page URL's query string.
   *
   * The CAS server redirects to `{callbackUrl}?token=JWT_TOKEN` after a
   * successful login. This method leaves the URL as it is.
   * {@link handleCallback} and {@link validateTokenViaBackend} remove the
   * parameter, and after that it is `null` here.
   *
   * @returns The token string, or `null` if not present.
   */
  extractTokenFromUrl(): string | null {
    return readTokenFromUrl();
  }

  /**
   * Validate a JWT token by POSTing it to your backend, at
   * `backendValidateUrl` in {@link CasConfig}.
   *
   * If the token is in the address bar, it is removed there first. On success
   * the returned `CasUser` is kept for the session.
   *
   * @param token - JWT token obtained from the CAS callback URL.
   * @returns An `Observable` that emits the validated `CasUser` or `null`
   *   if validation fails. It fails with an error if `backendValidateUrl` is
   *   not configured.
   */
  validateTokenViaBackend(token: string): Observable<CasUser | null> {
    removeTokenFromUrl(token);

    const url = this.config.backendValidateUrl;
    if (!url) {
      return throwError(
        () =>
          new Error(
            '[CAS Client] backendValidateUrl is not configured. ' +
              'Token validation must be performed by your backend server.',
          ),
      );
    }

    const headers = new HttpHeaders({ 'Content-Type': 'application/json' });
    const body = { token, client_id: this.config.clientId };
    const { signOuts } = this.session;

    return this.http.post<unknown>(url, body, { headers }).pipe(
      map((reply) => {
        const user = readUser(reply);
        // Whoever has signed out in the meantime stays signed out.
        if (!user || this.session.signOuts !== signOuts) return null;

        this.session.start(user, token);
        return user;
      }),
      catchError(() => of(null)),
    );
  }

  /**
   * Full callback handler: takes the token out of the URL and validates it
   * via the backend in one step.
   *
   * A token works only once, so call this once per login. Without a token in
   * the URL, as after Back or a reload, it emits the user who is signed in.
   *
   * @returns An `Observable` that emits the validated `CasUser` or `null`. It
   *   fails with an error if `backendValidateUrl` is not configured.
   */
  handleCallback(): Observable<CasUser | null> {
    const token = this.extractTokenFromUrl();
    return token ? this.validateTokenViaBackend(token) : of(this.getUser());
  }

  // ---------------------------------------------------------------------------
  //  Session helpers
  // ---------------------------------------------------------------------------

  /**
   * Retrieve the JWT token of the sign-in that happened on this page.
   *
   * The token is kept in memory only, so this is `null` after a page reload,
   * unless `persistToken` is on. The CAS server accepts the token once, and
   * that has happened by now.
   *
   * @returns The token string or `null`.
   */
  getToken(): string | null {
    return this.session.getToken();
  }

  /**
   * Retrieve the `CasUser`: from `sessionStorage`, or from memory with
   * `persistUser: false`.
   *
   * @returns The user object or `null` if not authenticated.
   */
  getUser(): CasUser | null {
    return this.session.getUser();
  }

  /**
   * Check whether a user session exists. Does not depend on the token.
   *
   * @returns `true` when the user is authenticated.
   */
  isAuthenticated(): boolean {
    return this.getUser() !== null;
  }

  /**
   * End only this client application's session and redirect locally.
   *
   * The central One System SSO session is intentionally preserved, so signing
   * out of one connected application does not sign the user out everywhere.
   *
   * @param redirectUrl - Address of your app to open. If omitted, or if it is
   *   on another site, the start page opens.
   */
  logout(redirectUrl?: string): void {
    this.session.clear();
    this.leavePage(redirectUrl);
  }

  /**
   * End this client session, then ask One System to end its session too, and
   * then leave the page. The page is also left when One System fails or does
   * not answer.
   *
   * One System ends its session only if its cookie comes along. That needs an
   * app on the same site, like `app.example.com` and `sso.example.com`, and the
   * origin of the app in `CORS_ALLOWED_ORIGINS` of One System. From another
   * site, send the browser to `{serverUrl}/auth/logout` instead.
   *
   * @param redirectUrl - Address of your app to open. If omitted, or if it is
   *   on another site, the start page opens.
   */
  async logoutEverywhere(redirectUrl?: string): Promise<void> {
    this.session.clear();

    if (typeof window === 'undefined') {
      return;
    }

    try {
      await fetch(`${this.config.serverUrl}/api/logout`, {
        method: 'POST',
        credentials: 'include',
        signal: timeLimit(),
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
      });
    } catch {
      // The person is signed out of this app all the same.
    }

    this.leavePage(redirectUrl);
  }

  private leavePage(redirectUrl = '/'): void {
    if (typeof window === 'undefined') return;

    const { origin } = window.location;
    window.location.assign(origin + toLocalPath(redirectUrl, origin));
  }

  // ---------------------------------------------------------------------------
  //  Role helpers
  // ---------------------------------------------------------------------------

  /**
   * Check whether the current user has a specific role.
   *
   * @param role - Role name to check (case-sensitive).
   * @returns `true` when the user possesses the role.
   */
  userHasRole(role: string): boolean {
    const user = this.getUser();
    return user?.roles?.includes(role) ?? false;
  }

  /**
   * Check whether the current user has **at least one** of the given roles.
   *
   * @param roles - Array of role names.
   * @returns `true` when the user possesses any of the listed roles.
   */
  userHasAnyRole(roles: string[]): boolean {
    const user = this.getUser();
    if (!user?.roles) {
      return false;
    }
    return roles.some((role) => user.roles!.includes(role));
  }

  /**
   * Check whether the current user has **all** of the given roles.
   *
   * @param roles - Array of role names.
   * @returns `true` only when the user possesses every listed role.
   */
  userHasAllRoles(roles: string[]): boolean {
    const user = this.getUser();
    if (!user?.roles) {
      return false;
    }
    return roles.every((role) => user.roles!.includes(role));
  }
}

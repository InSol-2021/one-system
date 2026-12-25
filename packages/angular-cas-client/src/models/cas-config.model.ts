import { InjectionToken } from '@angular/core';

/**
 * Configuration options for the CAS client SDK.
 *
 * @remarks
 * Provide this via `CasModule.forRoot(config)` or the `CAS_CONFIG` injection token.
 *
 * @example
 * ```typescript
 * const casConfig: CasConfig = {
 *   serverUrl: 'https://cas.example.com',
 *   clientId: 'my-app',
 *   callbackUrl: 'https://my-app.com/cas/callback',
 *   backendValidateUrl: '/api/auth/validate',
 * };
 * ```
 */
export interface CasConfig {
  /**
   * Base URL of the CAS server (no trailing slash).
   *
   * @example `'https://cas.example.com'`
   */
  serverUrl: string;

  /**
   * The OAuth / SSO client identifier registered with the CAS server.
   */
  clientId: string;

  /**
   * URL to which the CAS server redirects after successful login.
   * Defaults to `window.location.origin + '/cas/callback'` when omitted.
   *
   * The CAS server always uses the callback URL that is registered for your
   * client, so set the same URL here.
   */
  callbackUrl?: string;

  /**
   * Your backend endpoint that validates the token with the CAS server.
   *
   * You need it to sign users in: `validateTokenViaBackend()` POSTs the token
   * here, and fails with an error when this option is missing. The browser
   * cannot ask the CAS server itself, because that takes the client secret.
   *
   * The endpoint may reply with the user, with `{ user }`, or with the CAS
   * server's own reply `{ valid: true, user }`.
   *
   * @example `'/api/auth/validate'`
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
 * Represents an authenticated user returned by the CAS server.
 *
 * @example
 * ```typescript
 * const user: CasUser = {
 *   id: 42,
 *   username: 'jdoe',
 *   email: 'jdoe@example.com',
 *   roles: ['admin', 'editor'],
 * };
 * ```
 */
export interface CasUser {
  /** Unique identifier of the user from the CAS server, which sends a number. It never changes. */
  id: string | number;

  /** Login username. */
  username: string;

  /** Email address, unless `is_linked` is `true`. */
  email: string;

  /**
   * `true` when the person connected an account of your own app. `username` and
   * `email` then both hold the name of that account.
   */
  is_linked?: boolean;

  /**
   * Roles of the user (e.g. `['admin', 'editor']`). The CAS server does not
   * send any. Your backend can add them to its reply.
   */
  roles?: string[];
}

/**
 * Envelope returned by the CAS server's token-validation endpoint
 * (`POST {serverUrl}/api/sso/validate` or `/api/validate-token`).
 *
 * @example
 * ```typescript
 * const response: CasValidateResponse = {
 *   valid: true,
 *   user: { id: 42, username: 'jdoe', email: 'jdoe@example.com' },
 *   expires_at: '2026-01-01T00:00:00Z',
 * };
 * ```
 */
export interface CasValidateResponse {
  /** `true` when the token validated successfully. */
  valid: boolean;

  /** The authenticated user (present only when `valid` is `true`). */
  user?: CasUser;

  /** Until when your app may keep the user signed in (ISO date and time). It is not about the token. */
  expires_at?: string;
}

/**
 * Angular injection token used to provide `CasConfig` at the module level.
 *
 * @example
 * ```typescript
 * providers: [{ provide: CAS_CONFIG, useValue: casConfig }]
 * ```
 */
export const CAS_CONFIG = new InjectionToken<CasConfig>('CAS_CONFIG');

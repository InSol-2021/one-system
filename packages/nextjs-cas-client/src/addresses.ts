/**
 * @module @cas-system/nextjs-cas-client/addresses
 * @description Addresses of the app in the browser. The server has its own part of this in
 * `server/addresses.ts` and `server/return-cookie.ts`.
 *
 * @internal
 */

/**
 * Cookie with the page that was given to `login()`. The middleware uses another one, because a
 * script cannot replace an HttpOnly cookie.
 */
export const LOGIN_RETURN_COOKIE = 'cas_login_return_to';

/** Add the `basePath` of next.config.js. Next.js writes this constant into the code. */
export function withBasePath(path: string): string {
  return (process.env.__NEXT_ROUTER_BASEPATH ?? '') + path;
}

/** The current page, as an address within the app. */
export function currentPage(): string {
  return window.location.pathname + window.location.search;
}

/**
 * The page in the `returnUrl` parameter, which the middleware adds to `loginPath`. Anyone can write
 * a link with another one, so addresses of other sites are ignored.
 */
export function requestedPage(): string | null {
  const address = new URLSearchParams(window.location.search).get('returnUrl');
  return address && /^\/(?![/\\\s])/.test(address) ? address : null;
}

/** Tell the callback handler which page to open after the login. */
export function rememberPage(address: string): void {
  const secure = window.location.protocol === 'https:' ? '; Secure' : '';
  document.cookie =
    `${LOGIN_RETURN_COOKIE}=${encodeURIComponent(address)}; Path=/; Max-Age=600; SameSite=Lax${secure}`;
}

/**
 * @module @cas-system/nextjs-cas-client/server/addresses
 * @description Addresses of the app as the browser sees them.
 *
 * `request.url` has the host name that this server knows. Behind a proxy or in a container that can
 * be an internal one, such as `https://0.0.0.0:3000`, so the browser must not be sent there.
 *
 * @internal
 */

import type { NextRequest } from 'next/server.js';

/** Where the browser finds the app: the origin of `CAS_CALLBACK_URL`, else the one of the request. */
export function publicOrigin(request: NextRequest): string {
  const callbackUrl = process.env.CAS_CALLBACK_URL;
  return new URL(callbackUrl?.startsWith('http') ? callbackUrl : request.url).origin;
}

/**
 * Turn an address from the configuration into one for a `Location` header. A path belongs to this
 * app: it gets the `basePath`, if it has none, and `origin`. Full addresses stay as they are.
 */
export function locationOf(address: string, request: NextRequest, origin = ''): string {
  const { href, pathname, search, hash } = new URL(address, request.url);
  if (/^(?:[a-z][a-z\d+.-]*:|\/\/)/i.test(address)) return href;

  // Route handlers find the basePath only in this constant, which Next.js fills in at build time.
  const basePath = request.nextUrl.basePath || process.env.__NEXT_ROUTER_BASEPATH || '';
  const hasBasePath = pathname === basePath || pathname.startsWith(`${basePath}/`);
  const path = hasBasePath ? pathname : basePath + pathname.replace(/^\/$/, '');
  return origin + path + search + hash;
}

/**
 * Take the requested address apart: `basePath`, language ("/de", empty for the default one), and the
 * path within the app.
 *
 * `nextUrl` does that, too, with one gap. It gets "/base/de/news" as "/de/base/de/news", takes off
 * the first language only, and has the rest as path.
 */
export function readAddress(request: NextRequest) {
  const { basePath, locale, defaultLocale, pathname } = request.nextUrl;
  const language = locale && locale !== defaultLocale ? `/${locale}` : '';

  const appBasePath = process.env.__NEXT_ROUTER_BASEPATH;
  const start = `${appBasePath}${language}`;
  if (appBasePath && !basePath && language && startsWithPath(pathname, start)) {
    return { basePath: appBasePath, language, pathname: pathname.slice(start.length) || '/' };
  }
  return { basePath, language, pathname };
}

/** Whether `path` is `start` or below it, without regard to upper and lower case. */
export function startsWithPath(path: string, start: string): boolean {
  return `${path}/`.toLowerCase().startsWith(`${start}/`.toLowerCase());
}

/** Whether the browser uses https, as far as the request and the callback address tell. */
export function usesHttps(request: NextRequest, callbackUrl?: string): boolean {
  const forwarded = request.headers.get('x-forwarded-proto')?.split(',')[0]?.trim();
  return (
    request.nextUrl.protocol === 'https:' ||
    forwarded === 'https' ||
    !!callbackUrl?.startsWith('https:')
  );
}

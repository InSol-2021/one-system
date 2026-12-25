/**
 * @module @cas-system/nextjs-cas-client/server/return-cookie
 * @description The cookies that remember, during the sign-in, which page the visitor asked for.
 *
 * The CAS server returns to the registered callback address and to nothing else, so the page has to
 * be kept here.
 *
 * @internal
 */

import type { ReadonlyRequestCookies } from 'next/dist/server/web/spec-extension/adapters/request-cookies';
import type { NextRequest, NextResponse } from 'next/server.js';
import { LOGIN_RETURN_COOKIE } from '../addresses.js';
import { readAddress, usesHttps } from './addresses.js';
import { isSecure } from './session-cookie.js';

const RETURN_COOKIE = 'cas_return_to';
const MAX_AGE = 60 * 10; // 10 minutes

/** Proxies limit the size of response headers, and `Location` often has the address as well. */
const MAX_LENGTH = 1000;

/** Add the cookie to a response that sends a visitor away to sign in. */
export function keepReturnPath(request: NextRequest, response: NextResponse): void {
  // Next.js loads links in advance, too. Only a page that the visitor opens is asked for as HTML.
  if (request.method !== 'GET' || !request.headers.get('accept')?.includes('text/html')) return;

  const { basePath, language, pathname } = readAddress(request);
  const path = basePath + language + pathname + request.nextUrl.search;
  if (path.length > MAX_LENGTH) return;

  response.cookies.set(RETURN_COOKIE, path, {
    httpOnly: true,
    secure: isSecure(usesHttps(request)),
    sameSite: 'lax',
    path: '/',
    maxAge: MAX_AGE,
  });
  if (request.cookies.has(LOGIN_RETURN_COOKIE)) response.cookies.delete(LOGIN_RETURN_COOKIE);
}

/**
 * Read the pages and forget them. The one that was given to `login()` comes first: the middleware
 * deletes it, so it is the later one. Visitors can change cookies, so the values have to be checked.
 */
export function takeReturnPaths(cookies: ReadonlyRequestCookies): string[] {
  return [LOGIN_RETURN_COOKIE, RETURN_COOKIE].flatMap((name) => {
    const cookie = cookies.get(name);
    if (!cookie) return [];
    (cookies as any).delete(name);
    return [cookie.value];
  });
}

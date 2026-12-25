/**
 * @module @cas-system/nextjs-cas-client/middleware
 * @description Factory for creating a Next.js middleware that guards routes
 * behind CAS authentication.
 *
 * @example
 * ```ts
 * // middleware.ts (project root)
 * import { createCasMiddleware } from '@cas-system/nextjs-cas-client/middleware';
 *
 * export default createCasMiddleware({
 *   protectedPaths: ['/dashboard', '/admin', '/settings'],
 *   publicPaths: ['/dashboard/help'],
 *   loginPath: '/login',
 * });
 * ```
 *
 * Do not add a `matcher`. The middleware lets the files of Next.js through by
 * itself, and it cannot protect what it does not see.
 */

import { NextRequest, NextResponse } from 'next/server.js';
import type { CasMiddlewareConfig, CasUser } from './types.js';
import { locationOf, publicOrigin, readAddress, startsWithPath } from './server/addresses.js';
import { getCasSessionFromRequest } from './server/auth.js';
import { keepReturnPath } from './server/return-cookie.js';

/** Request headers that tell the app who is signed in. Only this middleware may set them. */
const USER_HEADER = 'x-cas-user';
const AUTHENTICATED_HEADER = 'x-cas-authenticated';

/**
 * The page that the visitor comes from. With an intercepting route such as `members/(..)news`,
 * Next.js shows "/news" to visitors from "/members" as a part of "/members".
 */
const FROM_HEADER = 'next-url';

/** What Next.js itself serves and every page needs, the login page included. */
const NEXT_STATIC = '/_next/static';
const NEXT_FILES = ['/_next/image', '/favicon.ico'];

/** Characters that make an entry a pattern. As part of an address they are percent-encoded. */
const PATTERN = /[*()[\]?#]|\/:/;

/**
 * Check configured paths and spell them the same way: "/a" for "a", "/a" and "/a/", "" for "/".
 * @internal
 */
function readPaths(option: 'protectedPaths' | 'publicPaths', paths: string[]): string[] {
  return paths.map((path) => {
    const pattern = path.search(PATTERN);
    if (pattern >= 0) {
      throw new Error(
        `[CasMiddleware] ${option}: "${path}" is a pattern, but an entry is a plain path. It covers ` +
          `everything below it, so write "${normalisePrefix(path.slice(0, pattern)) || '/'}". ` +
          'A character that belongs to the address must be percent-encoded.',
      );
    }
    return normalisePrefix(path);
  });
}

/** @internal */
function normalisePrefix(path: string): string {
  return path.replace(/^\/*/, '/').replace(/\/+$/, '');
}

/**
 * Find the closest of the given prefixes that one of the spellings equals or is below, and count its
 * segments: 2 for "/a/b/c" below "/a/b", 0 for anything below "/", -1 if there is none.
 * @internal
 */
function matchDepth(spellings: string[], prefixes: string[]): number {
  const depths = prefixes
    .filter((prefix) => spellings.some((path) => path === prefix || path.startsWith(`${prefix}/`)))
    .map((prefix) => prefix.split('/').length - 1);
  return Math.max(-1, ...depths);
}

/**
 * Decode `%xx` once. What is malformed stays as it is and does not hide the rest.
 * @internal
 */
function decodePath(path: string): string {
  return path.replace(/%[0-7][\da-f]|(?:%[89a-f][\da-f])+/gi, (encoded) => {
    try {
      return decodeURIComponent(encoded);
    } catch {
      return encoded;
    }
  });
}

/**
 * Remove differences that some part of Next.js or a server behind it overlooks. For example,
 * `rewrites()` ignores upper and lower case.
 * @internal
 */
function fold(path: string): string {
  return path.replace(/[\\/]+/g, '/').toLowerCase();
}

/**
 * Pass the request on to the app as an open page. Headers of the caller that
 * would name a user do not arrive.
 * @internal
 */
function passOn(request: NextRequest, ...withoutHeaders: string[]): NextResponse {
  const headers = new Headers(request.headers);
  for (const name of [USER_HEADER, AUTHENTICATED_HEADER, ...withoutHeaders]) headers.delete(name);
  return NextResponse.next({ request: { headers } });
}

/**
 * Pass the request on to the app with the signed-in user.
 * @internal
 */
function passOnAs(user: CasUser, request: NextRequest): NextResponse {
  // Header values are limited to Latin-1. JSON.parse() turns the escapes back.
  const json = JSON.stringify(user).replace(
    /[^\x20-\x7e]/g,
    (character) => `\\u${character.charCodeAt(0).toString(16).padStart(4, '0')}`,
  );
  const headers = new Headers(request.headers);
  headers.set(USER_HEADER, json);
  headers.set(AUTHENTICATED_HEADER, 'true');

  const response = NextResponse.next({ request: { headers } });
  // Next.js lets shared caches keep prerendered pages for a year. They would hand them to anybody.
  response.headers.set('Cache-Control', 'private, no-store');
  return response;
}

/**
 * Send the visitor away to sign in, and remember the requested page.
 * @internal
 */
function signInAt(url: string | URL, request: NextRequest): NextResponse {
  const response = NextResponse.redirect(url);
  keepReturnPath(request, response);
  return response;
}

/**
 * Create a Next.js middleware function that enforces CAS authentication on
 * the configured protected paths.
 *
 * @param config - Middleware configuration.
 * @returns A Next.js-compatible middleware function.
 *
 * @remarks
 * - If the request targets a **protected path** and there is no valid CAS
 *   session cookie, the user is redirected to either the `loginPath` (if
 *   set) or the CAS server SSO login page. This includes static files below
 *   that path.
 * - If the request targets a **public path** it is allowed through. When a
 *   path is below entries of both lists, the longer entry decides, and a
 *   path that is in both lists is protected.
 * - Protected paths match without regard to upper and lower case and to
 *   percent-encoding, public paths only as they are written.
 * - `/_next/static`, `/_next/image` and `/favicon.ico` count as public, so
 *   protecting `/` does not break the login page.
 * - The app receives `x-cas-user` and `x-cas-authenticated` request headers
 *   for a signed-in user on a protected path. The middleware removes the ones
 *   a caller sends, so they can be trusted wherever the `matcher` applies.
 * - Signed-in users get protected paths with `Cache-Control: private, no-store`.
 * - Without the settings it needs, it refuses protected paths with status 500.
 * - The requested page is kept in a cookie for 10 minutes, and the callback
 *   handler returns there. The login page also gets it as `?returnUrl=…`.
 */
export function createCasMiddleware(config: CasMiddlewareConfig) {
  const {
    protectedPaths,
    publicPaths = [],
    loginPath,
  } = config;

  const protectedPrefixes = readPaths('protectedPaths', protectedPaths)
    .flatMap((path) => [path, decodePath(path)])
    .map(fold);
  // Spelled as a browser sends them: "/größe" is requested as "/gr%C3%B6%C3%9Fe".
  const publicPrefixes = readPaths('publicPaths', publicPaths).map((path) =>
    normalisePrefix(new URL(`http://n${path}`).pathname),
  );

  /** In doubt a path is protected: those entries are compared loosely, the public ones exactly. */
  function isProtected(pathname: string, basePath: string, locale: string): boolean {
    const decoded = decodePath(pathname);
    // A ".." that only appears by decoding ("/public/..%2Fprivate") can lead anywhere, and so can
    // the name of an intercepting route: "/feed/(..)photos" shows "/photos".
    const leadsElsewhere = decoded
      .split(/[\\/]/)
      .some((segment) => /^(?:\.\.$|\(\.{1,3}\))/.test(segment));
    // With the basePath "/base", `rewrites()` also serves "/BASE/…". Next.js itself does not find the
    // basePath there, so `pathname` still has it, and the language.
    const appBasePath = process.env.__NEXT_ROUTER_BASEPATH;
    const misspellsBasePath = !basePath && !!appBasePath && startsWithPath(decoded, appBasePath);
    if (leadsElsewhere || misspellsBasePath) return protectedPrefixes.length > 0;

    // `pathname` has no language and no `basePath`, but an entry may be written with them.
    const spellings = ['', `/${locale}`, basePath, `${basePath}/${locale}`]
      .flatMap((start) => [start + pathname, start + decoded])
      .map(fold);
    const protectedDepth = matchDepth(spellings, protectedPrefixes);
    const publicDepth = matchDepth(
      [pathname],
      NEXT_FILES.includes(pathname) ? NEXT_FILES : [NEXT_STATIC, ...publicPrefixes],
    );
    return protectedDepth >= 0 && protectedDepth >= publicDepth;
  }

  return async function casMiddleware(
    request: NextRequest,
  ): Promise<NextResponse> {
    // 1. Check whether this path requires authentication
    const { basePath, pathname } = readAddress(request);
    const { locale, search } = request.nextUrl;
    const from = request.headers.get(FROM_HEADER);
    const isOpen = !isProtected(pathname, basePath, locale);
    const comesFromProtected = !!from && isProtected(from, basePath, locale);
    if (isOpen && !comesFromProtected) {
      return passOn(request);
    }

    // 2. Attempt to read the session from cookies. Attach the user so downstream
    //    Server Components / Route Handlers need not parse the cookie again.
    const session = await getCasSessionFromRequest(request);
    if (session) {
      return passOnAs(session.user, request);
    }
    if (isOpen) {
      return passOn(request, FROM_HEADER);
    }

    // 3. Not authenticated — redirect to login
    const returnUrl = pathname + search;

    if (loginPath) {
      // Redirect to the app's own login page
      const loginUrl = new URL(locationOf(loginPath, request, publicOrigin(request)));
      loginUrl.searchParams.set('returnUrl', returnUrl);
      return signInAt(loginUrl, request);
    }

    // Redirect directly to the CAS SSO login page.
    // The browser must reach CAS at its PUBLIC base url, which may differ from
    // the internal back-channel url used for server-to-server validation.
    // Prefer CAS_PUBLIC_URL; fall back to CAS_SERVER_URL for single-url setups.
    const casServerUrl = process.env.CAS_PUBLIC_URL || process.env.CAS_SERVER_URL;
    const casClientId = process.env.CAS_CLIENT_ID;
    const casCallbackUrl =
      process.env.CAS_CALLBACK_URL ??
      `${request.nextUrl.origin}/api/cas/callback`;

    if (!casServerUrl || !casClientId) {
      console.error(
        '[CasMiddleware] CAS_SERVER_URL and CAS_CLIENT_ID env vars are required ' +
          'when no loginPath is configured.',
      );
      return new NextResponse('Sign-in is not configured.', {
        status: 500,
        headers: { 'Cache-Control': 'no-store' },
      });
    }

    // Encode the return URL into the callback so we can redirect after login
    const callbackWithReturn = new URL(casCallbackUrl);
    callbackWithReturn.searchParams.set('returnUrl', returnUrl);

    const params = new URLSearchParams({
      client_id: casClientId,
      response_type: 'token',
      redirect_uri: callbackWithReturn.toString(),
    });

    const casLoginUrl = `${casServerUrl.replace(/\/+$/, '')}/sso/login?${params.toString()}`;
    return signInAt(casLoginUrl, request);
  };
}

/**
 * @module @cas-system/nextjs-cas-client/handlers/callback
 * @description API route handler for the CAS SSO callback endpoint.
 *
 * After the CAS server authenticates the user it redirects to
 * `{callbackUrl}?token=JWT_TOKEN`.  This handler:
 *
 * 1. Extracts the `token` query parameter.
 * 2. Validates it server-side via the CAS `/api/validate-token` endpoint.
 * 3. Sets an encrypted session cookie with the user in it, not the token.
 * 4. Redirects to the page that the visitor asked for before the login, and to
 *    `afterLoginUrl` if there is none. The middleware and `login()` keep that
 *    page in a cookie. A `returnUrl` query parameter wins over the cookies. All
 *    of them only lead to pages of this app.
 *
 * @example
 * ```ts
 * // app/api/cas/callback/route.ts
 * import { createCallbackHandler } from '@cas-system/nextjs-cas-client/handlers';
 *
 * const handler = createCallbackHandler({
 *   cas: {
 *     serverUrl: process.env.CAS_SERVER_URL!,
 *     clientId: process.env.CAS_CLIENT_ID!,
 *     clientSecret: process.env.CAS_CLIENT_SECRET!,
 *   },
 *   afterLoginUrl: '/dashboard',
 * });
 *
 * export { handler as GET };
 * ```
 */

import { NextRequest, NextResponse } from 'next/server.js';
import { cookies } from 'next/headers.js';
import type { CasHandlerConfig } from '../types.js';
import { locationOf, usesHttps } from '../server/addresses.js';
import { CasClient } from '../server/cas-client.js';
import { takeReturnPaths } from '../server/return-cookie.js';
import { writeSession } from '../server/session-cookie.js';

/**
 * Reduce a return URL from the query string or a cookie to a path on this site. Anyone can
 * put anything there, so the result is `null` if it leads anywhere else.
 * @internal
 */
function safeReturnPath(
  value: string | null,
  request: NextRequest,
  callbackUrl = request.url,
): string | null {
  // URL parsers drop tabs and line breaks, so "/<tab>/evil.example" is "//evil.example".
  if (!value || /[\u0000-\u001f\u007f]/.test(value)) return null;

  let url: URL;
  try {
    url = new URL(value, request.url);
  } catch {
    return null;
  }

  // Behind a reverse proxy, request.url can be an internal address; the callback URL is the public one.
  const ownOrigins = [request.url, callbackUrl].map((own) => new URL(own, request.url).origin);
  if (!ownOrigins.includes(url.origin)) return null;

  const path = url.pathname + url.search + url.hash;
  return /^\/(?!\/)/.test(path) ? path : null;
}

/** Redirect without a host name: the browser knows the right one, this server may not. @internal */
function redirectTo(address: string, request: NextRequest): NextResponse {
  return new NextResponse(null, { status: 307, headers: { Location: locationOf(address, request) } });
}

/**
 * Create a GET handler for `/api/cas/callback`.
 *
 * @param config - Handler configuration including CAS server details.
 * @returns A Next.js App Router GET handler.
 */
export function createCallbackHandler(config: CasHandlerConfig) {
  const cas = new CasClient(config.cas);
  const afterLoginUrl = config.afterLoginUrl ?? '/';

  return async function GET(request: NextRequest): Promise<NextResponse> {
    const { searchParams } = request.nextUrl;
    const token = searchParams.get('token');

    if (!token) {
      console.error('[CasCallback] No token query parameter received.');
      return redirectTo('/login?error=no_token', request);
    }

    // Validate the token server-side
    const user = await cas.validateToken(token);

    if (!user) {
      console.error('[CasCallback] Token validation failed.');
      return redirectTo('/login?error=invalid_token', request);
    }

    // Set session cookie
    const cookieStore = await cookies();
    await writeSession(cookieStore, user, {
      maxAge: config.maxAge,
      https: usesHttps(request, config.cas.callbackUrl),
    });

    // Redirect to the intended URL
    const requested = [searchParams.get('returnUrl'), ...takeReturnPaths(cookieStore)]
      .map((value) => safeReturnPath(value, request, config.cas.callbackUrl))
      .find((path) => path !== null);
    return redirectTo(requested ?? afterLoginUrl, request);
  };
}

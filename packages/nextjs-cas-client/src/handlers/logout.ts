/**
 * @module @cas-system/nextjs-cas-client/handlers/logout
 * @description API route handler for the CAS logout endpoint.
 *
 * 1. Clears the session cookies.
 * 2. Notifies the CAS server of the logout, if there was a session.
 * 3. Redirects the user (or returns 200 for API calls) without waiting for
 *    the CAS server.
 *
 * The user stays signed in at the CAS server. Only the user's browser can end
 * that session, at `{CAS_SERVER_URL}/auth/logout`.
 *
 * @example
 * ```ts
 * // app/api/cas/logout/route.ts
 * import { createLogoutHandler } from '@cas-system/nextjs-cas-client/handlers';
 *
 * const handler = createLogoutHandler({
 *   cas: {
 *     serverUrl: process.env.CAS_SERVER_URL!,
 *     clientId: process.env.CAS_CLIENT_ID!,
 *     clientSecret: process.env.CAS_CLIENT_SECRET!,
 *   },
 *   afterLogoutUrl: '/',
 * });
 *
 * export { handler as POST };
 * ```
 */

import { NextRequest, NextResponse } from 'next/server.js';
import { cookies } from 'next/headers.js';
import type { CasHandlerConfig } from '../types.js';
import { locationOf } from '../server/addresses.js';
import { CasClient } from '../server/cas-client.js';
import { getCasSession, clearCasSession } from '../server/auth.js';

/**
 * Create a POST handler for `/api/cas/logout`.
 *
 * @param config - Handler configuration.
 * @returns A Next.js App Router POST handler.
 */
export function createLogoutHandler(config: CasHandlerConfig) {
  const cas = new CasClient(config.cas);
  const afterLogoutUrl = config.afterLogoutUrl ?? '/';

  return async function POST(request: NextRequest): Promise<NextResponse> {
    const cookieStore = await cookies();
    const session = await getCasSession(cookieStore);

    // Clear local session cookies
    clearCasSession(cookieStore);

    // Not awaited: the browser drops the cookies when it gets the reply, so that must not depend
    // on the CAS server. The client logs its errors and never throws.
    if (session) void cas.logout();

    // If the request expects JSON (e.g. fetch from client), return 200
    const accept = request.headers.get('accept') ?? '';
    if (accept.includes('application/json')) {
      return NextResponse.json({ success: true });
    }

    // Otherwise redirect. 303 makes the browser load the page with GET instead of repeating the POST.
    return new NextResponse(null, {
      status: 303,
      headers: { Location: locationOf(afterLogoutUrl, request) },
    });
  };
}

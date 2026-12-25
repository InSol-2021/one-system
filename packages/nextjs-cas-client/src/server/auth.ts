/**
 * @module @cas-system/nextjs-cas-client/server/auth
 * @description Server-side session helpers for reading / writing CAS session
 * data to Next.js cookies.
 *
 * The session is one `HttpOnly`, `SameSite=Lax` cookie. It is stateless: the
 * server keeps no copy, so a session ends when it expires or when the browser
 * drops the cookie.
 *
 * **Security model:**
 * - The cookie is encrypted and authenticated with AES-256-GCM, so nobody
 *   outside the server can read or change it.
 * - It holds the user and two timestamps. The SSO token is never stored.
 * - The expiry time is inside the encrypted value and is checked on the
 *   server, whatever the browser does with the cookie.
 * - Token validation always happens server-side via {@link CasClient}.
 */

import type { ReadonlyRequestCookies } from 'next/dist/server/web/spec-extension/adapters/request-cookies';
import type { CasUser, CasSessionData } from '../types.js';
import { NextRequest, NextResponse } from 'next/server.js';
import { readSession, removeSession, writeSession } from './session-cookie.js';

// ---------------------------------------------------------------------------
// Public API
// ---------------------------------------------------------------------------

/**
 * Read the CAS session from Next.js **request** cookies.
 *
 * Works in Server Components, Route Handlers, and middleware — anywhere
 * you have access to the Next.js `cookies()` helper.
 *
 * @param cookies - The Next.js `cookies()` read-only store.
 * @returns The session data, or `null` if no valid session exists.
 *
 * @example
 * ```ts
 * import { cookies } from 'next/headers';
 * import { getCasSession } from '@cas-system/nextjs-cas-client/server';
 *
 * export default async function DashboardPage() {
 *   const session = await getCasSession(await cookies());
 *   if (!session) redirect('/login');
 *   return <h1>Hello {session.user.username}</h1>;
 * }
 * ```
 */
export async function getCasSession(
  cookies: ReadonlyRequestCookies,
): Promise<CasSessionData | null> {
  return readSession(cookies);
}

/**
 * Write the CAS session into Next.js **response** cookies.
 *
 * @param cookies - The Next.js `cookies()` store (must be writable — only
 *                  available inside Route Handlers and Server Actions).
 * @param user    - The authenticated user.
 * @param _token  - Ignored. The SSO token is single use and is not stored.
 * @param options - `maxAge`: how long the session lasts, in seconds (default 8 hours).
 *
 * @example
 * ```ts
 * import { cookies } from 'next/headers';
 * import { setCasSession } from '@cas-system/nextjs-cas-client/server';
 *
 * await setCasSession(await cookies(), user);
 * ```
 */
export async function setCasSession(
  cookies: ReadonlyRequestCookies,
  user: CasUser,
  _token?: string | null,
  options: { maxAge?: number } = {},
): Promise<void> {
  await writeSession(cookies, user, { maxAge: options.maxAge });
}

/**
 * Delete the CAS session cookies.
 *
 * @param cookies - The Next.js `cookies()` store.
 *
 * @example
 * ```ts
 * import { cookies } from 'next/headers';
 * import { clearCasSession } from '@cas-system/nextjs-cas-client/server';
 *
 * clearCasSession(await cookies());
 * ```
 */
export function clearCasSession(cookies: ReadonlyRequestCookies): void {
  removeSession(cookies);
}

// ---------------------------------------------------------------------------
// HOF: withCasAuth
// ---------------------------------------------------------------------------

/**
 * The handler that `withCasAuth` returns. When the app gives the context a
 * type, it is not optional: Next.js 15 refuses one that can be `undefined`.
 */
type RouteHandler<Context> = unknown extends Context
  ? (req: NextRequest, ctx?: any) => Promise<Response>
  : (req: NextRequest, ctx: Context) => Promise<Response>;

/**
 * Higher-order function that wraps a Next.js App Router route handler,
 * automatically extracting and verifying the CAS session and injecting the
 * `CasUser` into the handler.
 *
 * If no valid session exists, responds with `401 Unauthorized`. Errors thrown
 * by the handler itself are passed on.
 *
 * @param handler - The protected route handler. It receives the request, the
 *   route context as Next.js gives it, and the user. In the context, `params`
 *   is a Promise since Next.js 15.
 * @returns A standard Next.js route handler.
 *
 * @example
 * ```ts
 * // app/api/orders/[id]/route.ts
 * import { withCasAuth } from '@cas-system/nextjs-cas-client/server';
 *
 * export const GET = withCasAuth(async (req, ctx, user) => {
 *   const { id } = await ctx.params;
 *   return Response.json({ id, message: `Hello ${user.username}` });
 * });
 * ```
 */
export function withCasAuth<Context = any>(
  handler: (req: NextRequest, ctx: Context, user: CasUser) => Promise<Response> | Response,
): RouteHandler<Context> {
  const route = async (req: NextRequest, ctx = {} as Context) => {
    // In App Router route handlers, we can read cookies directly from the request.
    const session = await readSession(req.cookies);
    if (!session) {
      return NextResponse.json({ error: 'Unauthorized' }, { status: 401 });
    }
    return handler(req, ctx, session.user);
  };
  return route as RouteHandler<Context>;
}

/**
 * Read the CAS session from a plain `NextRequest` (useful in middleware
 * and edge functions where the `cookies()` helper is not available).
 *
 * @param request - The incoming Next.js request.
 * @returns Session data or `null`.
 *
 * @internal
 */
export async function getCasSessionFromRequest(
  request: NextRequest,
): Promise<CasSessionData | null> {
  return readSession(request.cookies);
}

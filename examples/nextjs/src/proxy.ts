/**
 * CAS authentication middleware. Before Next.js 16, this file was called
 * middleware.ts.
 *
 * `createCasMiddleware` guards the configured `protectedPaths`. If a request
 * hits a protected path with no valid CAS session cookie, the middleware
 * redirects the browser straight to the CAS SSO login page:
 *   {CAS_PUBLIC_URL}/sso/login?client_id=...
 *
 * It reads CAS_PUBLIC_URL (or CAS_SERVER_URL), CAS_CLIENT_ID and CAS_CALLBACK_URL
 * from the environment (we do NOT set `loginPath`, so it goes directly to CAS).
 *
 * There is no `matcher`, so the middleware runs for every address. It lets the
 * files of Next.js itself through.
 */
import { createCasMiddleware } from '@cas-system/nextjs-cas-client/middleware';

export default createCasMiddleware({
  protectedPaths: ['/dashboard'],
  publicPaths: ['/api/health'],
});

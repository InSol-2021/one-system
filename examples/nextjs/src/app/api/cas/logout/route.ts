/**
 * CAS logout — POST /api/cas/logout
 *
 * `createLogoutHandler` clears THIS app's session cookie and tells the CAS server
 * (POST {CAS_SERVER_URL}/api/logout) if you were signed in. The session at the CAS
 * server goes on: only the browser can end it, at {CAS_PUBLIC_URL}/auth/logout.
 * The client-side <CasProvider>.logout() calls this.
 */
import { createLogoutHandler } from '@cas-system/nextjs-cas-client/handlers';

export const POST = createLogoutHandler({
  cas: {
    serverUrl: process.env.CAS_SERVER_URL!,
    clientId: process.env.CAS_CLIENT_ID!,
    clientSecret: process.env.CAS_CLIENT_SECRET!,
  },
  afterLogoutUrl: '/',
});

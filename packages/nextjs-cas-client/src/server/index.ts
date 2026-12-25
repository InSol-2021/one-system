/**
 * @module @cas-system/nextjs-cas-client/server
 * @description Server-only entry point for the Next.js CAS Client SDK.
 *
 * Exposes the {@link CasClient} (token validation / generation / logout) and
 * the cookie-based session helpers.  These modules require the
 * `clientSecret` / cookie encryption secret and must never run in the browser.
 */

export { CasClient } from './cas-client.js';
export {
  getCasSession,
  setCasSession,
  clearCasSession,
  withCasAuth,
  getCasSessionFromRequest,
} from './auth.js';

export type {
  CasConfig,
  CasServerConfig,
  CasUser,
  CasSessionData,
  CasHandlerConfig,
} from '../types.js';

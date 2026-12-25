/**
 * @module @cas-system/nextjs-cas-client/server/session-cookie
 * @description The encrypted cookie that is the session.
 *
 * The cookie holds the user and two timestamps, encrypted and authenticated with AES-256-GCM. Only
 * WebCrypto is used, so the middleware (Edge runtime) and the route handlers (Node) share this code.
 *
 * @internal
 */

import type { ReadonlyRequestCookies } from 'next/dist/server/web/spec-extension/adapters/request-cookies';
import type { CasSessionData, CasUser } from '../types.js';

const SESSION_COOKIE = 'cas_session';

/** Versions up to 1.0.1 kept a signature in this second cookie. */
const LEGACY_SIGNATURE_COOKIE = 'cas_session_sig';

const DEFAULT_MAX_AGE = 60 * 60 * 8; // 8 hours

/** Marks the format, so that cookies of older versions are recognised as not ours. */
const VERSION = 'v2.';

/** HKDF label. Changing it makes every existing session invalid. */
const KEY_LABEL = '@cas-system/nextjs-cas-client session cookie v2';

const MIN_SECRET_LENGTH = 32;
let warnedAboutSecret = false;

const IV_BYTES = 12;

/** Whether cookies are for https only: always in production, else when the browser uses https. */
export function isSecure(https = false): boolean {
  return (
    https ||
    process.env.NODE_ENV === 'production' ||
    !!process.env.CAS_CALLBACK_URL?.startsWith('https:')
  );
}

/** Encrypt the session and put it into the response cookies. */
export async function writeSession(
  cookies: ReadonlyRequestCookies,
  user: CasUser,
  { maxAge = DEFAULT_MAX_AGE, https }: { maxAge?: number; https?: boolean } = {},
): Promise<void> {
  if (!Number.isInteger(maxAge) || maxAge <= 0) {
    throw new Error('[CasAuth] maxAge must be a whole number of seconds above zero.');
  }

  (cookies as any).set(SESSION_COOKIE, await seal(user, maxAge), {
    httpOnly: true,
    secure: isSecure(https),
    sameSite: 'lax' as const,
    path: '/',
    maxAge,
  });
  (cookies as any).delete(LEGACY_SIGNATURE_COOKIE);
}

/** Read the session from the request cookies: `null` unless it is ours, unchanged and not expired. */
export async function readSession(
  cookies: Pick<ReadonlyRequestCookies, 'get'>,
): Promise<CasSessionData | null> {
  const value = cookies.get(SESSION_COOKIE)?.value;
  if (!value?.startsWith(VERSION)) return null;

  try {
    const { user, createdAt, expiresAt } = await open(value);
    return user && expiresAt > Date.now() ? { user, token: null, createdAt, expiresAt } : null;
  } catch {
    return null; // changed, cut off, or made with another secret
  }
}

/** Remove the session, including what older versions left behind. */
export function removeSession(cookies: ReadonlyRequestCookies): void {
  (cookies as any).delete(SESSION_COOKIE);
  (cookies as any).delete(LEGACY_SIGNATURE_COOKIE);
}

// ---------------------------------------------------------------------------
// Encryption
// ---------------------------------------------------------------------------

async function seal(user: CasUser, maxAge: number): Promise<string> {
  const createdAt = Date.now();
  const text = JSON.stringify({ user, createdAt, expiresAt: createdAt + maxAge * 1000 });

  const iv = crypto.getRandomValues(new Uint8Array(IV_BYTES));
  const encrypted = await crypto.subtle.encrypt(
    { name: 'AES-GCM', iv },
    await deriveKey(),
    new TextEncoder().encode(text),
  );
  return VERSION + toBase64Url([...iv, ...new Uint8Array(encrypted)]);
}

async function open(value: string) {
  const bytes = fromBase64Url(value.slice(VERSION.length));
  const text = await crypto.subtle.decrypt(
    { name: 'AES-GCM', iv: bytes.subarray(0, IV_BYTES) },
    await deriveKey(),
    bytes.subarray(IV_BYTES),
  );
  return JSON.parse(new TextDecoder().decode(text));
}

/**
 * Derive the key instead of using the configured secret itself: when that is the client secret, the
 * same value must not serve two purposes. The client ID is part of it, so that apps with the same
 * secret do not accept each other's sessions.
 */
async function deriveKey(): Promise<CryptoKey> {
  const secret = process.env.CAS_COOKIE_SECRET || process.env.CAS_CLIENT_SECRET;
  if (!secret) {
    throw new Error(
      '[CasAuth] Neither CAS_COOKIE_SECRET nor CAS_CLIENT_SECRET environment variable is set. ' +
        'One of these is required to encrypt the session cookie.',
    );
  }
  warnAboutShortSecret();

  const encoder = new TextEncoder();
  const material = await crypto.subtle.importKey('raw', encoder.encode(secret), 'HKDF', false, [
    'deriveKey',
  ]);
  const info = encoder.encode(`${KEY_LABEL} for ${process.env.CAS_CLIENT_ID ?? ''}`);
  return crypto.subtle.deriveKey(
    { name: 'HKDF', hash: 'SHA-256', salt: new Uint8Array(), info },
    material,
    { name: 'AES-GCM', length: 256 },
    false,
    ['encrypt', 'decrypt'],
  );
}

function warnAboutShortSecret(): void {
  const length = process.env.CAS_COOKIE_SECRET?.length;
  if (warnedAboutSecret || !length || length >= MIN_SECRET_LENGTH) return;
  warnedAboutSecret = true;
  console.warn(
    `[CasAuth] CAS_COOKIE_SECRET has fewer than ${MIN_SECRET_LENGTH} characters. Whoever has a session ` +
      'cookie can find a short secret by trying, and then sign in as anybody. Use a long random ' +
      'value, for example from "openssl rand -base64 32". Changing it signs everybody out.',
  );
}

function toBase64Url(bytes: number[]): string {
  return btoa(String.fromCharCode(...bytes))
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '');
}

function fromBase64Url(text: string) {
  const binary = atob(text.replace(/-/g, '+').replace(/_/g, '/'));
  return Uint8Array.from(binary, (character) => character.charCodeAt(0));
}

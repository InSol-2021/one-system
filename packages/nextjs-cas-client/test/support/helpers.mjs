import crypto from 'node:crypto';
import { createRequire } from 'node:module';
import util from 'node:util';

/** The part of Next's cookies() store that the SDK uses. */
export function cookieJar(values = {}) {
  const jar = new Map(Object.entries(values).map(([name, value]) => [name, { value }]));
  return {
    get: (name) => (jar.has(name) ? { name, value: jar.get(name).value } : undefined),
    set: (name, value, options) => void jar.set(name, { value, options }),
    delete: (name) => void jar.delete(name),
    value: (name) => jar.get(name)?.value,
    options: (name) => jar.get(name)?.options,
    names: () => [...jar.keys()],
    header: () => [...jar].map(([name, { value }]) => `${name}=${encodeURIComponent(value)}`).join('; '),
  };
}

/**
 * The route handlers, for tests without a Next.js server. Outside of one, cookies() of next/headers
 * throws, so they get `cookies` instead.
 */
export function loadHandlers(cookies) {
  const require = createRequire(import.meta.url);
  require.cache[require.resolve('next/headers.js')] = { loaded: true, exports: { cookies } };
  return require('@cas-system/nextjs-cas-client/handlers');
}

/** The two cookies that versions up to 1.0.1 set: signed, but readable, and with the token inside. */
export function legacyCookies(user, secret, createdAt = Date.now()) {
  const payload = Buffer.from(
    JSON.stringify({ user, token: 'eyJhbGciOiJIUzI1NiJ9.old.sig', createdAt }),
    'latin1',
  ).toString('base64');
  const signature = crypto.createHmac('sha256', secret).update(payload).digest('base64');
  return { cas_session: payload, cas_session_sig: signature };
}

/** Wait until `check` returns something that is not empty, and return it. */
export async function eventually(check) {
  for (let i = 0; i < 100; i++) {
    const result = check();
    if (result.length > 0) return result;
    await new Promise((resolve) => setTimeout(resolve, 20));
  }
  return check();
}

/** A Cookie header from the cookies of a response, or from plain names and values. */
export const cookieHeader = (cookies) =>
  Object.entries(cookies)
    .map(([name, cookie]) => `${name}=${encodeURIComponent(cookie.value ?? cookie)}`)
    .join('; ');

/** Collect everything written to the console until the test ends. */
export function captureConsole(t) {
  const lines = [];
  for (const level of ['log', 'info', 'warn', 'error']) {
    t.mock.method(console, level, (...args) => lines.push(util.format(...args)));
  }
  return lines;
}

/** Move the clock until the test ends. */
export function travel(t, milliseconds) {
  const realNow = Date.now;
  t.mock.method(Date, 'now', () => realNow.call(Date) + milliseconds);
}

/** Set environment variables until the test ends; undefined removes one. */
export function setEnv(t, values) {
  const before = Object.fromEntries(Object.keys(values).map((name) => [name, process.env[name]]));
  apply(values);
  t.after(() => apply(before));
}

function apply(values) {
  for (const [name, value] of Object.entries(values)) {
    if (value === undefined) delete process.env[name];
    else process.env[name] = value;
  }
}

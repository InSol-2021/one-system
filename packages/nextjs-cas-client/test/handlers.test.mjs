import { test, describe, before, after, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { NextRequest } from 'next/server.js';

import { CLIENT_ID, CLIENT_SECRET, startStubCas } from './support/stub-cas.mjs';
import { captureConsole, cookieJar, eventually, loadHandlers, setEnv } from './support/helpers.mjs';

/** What a server in a container or behind a proxy knows about itself. */
const INTERNAL = 'http://0.0.0.0:3000';

let jar;
const { createCallbackHandler, createLogoutHandler, createUserHandler } = loadHandlers(async () => jar);

let cas;
let settings;
before(async () => {
  cas = await startStubCas();
  settings = { serverUrl: cas.url, clientId: CLIENT_ID, clientSecret: CLIENT_SECRET };
});
after(() => cas.close());

beforeEach((t) => {
  jar = cookieJar();
  cas.requests.length = 0;
  setEnv(t, {
    CAS_CLIENT_ID: CLIENT_ID,
    CAS_COOKIE_SECRET: 'a-cookie-secret-with-32-characters',
    CAS_CALLBACK_URL: undefined,
    NODE_ENV: 'development',
  });
});

/** Send one request to a handler. `config` is what the app passes to the factory. */
async function call(createHandler, path, { config = {}, cas: options, origin = INTERNAL, ...init } = {}) {
  const handler = createHandler({ cas: { ...settings, ...options }, ...config });
  const response = await handler(new NextRequest(origin + path, init));
  return { response, status: response.status, location: response.headers.get('location') };
}
const callback = (query, options) => call(createCallbackHandler, `/api/cas/callback?${new URLSearchParams(query)}`, options);
const logout = (options) => call(createLogoutHandler, '/api/cas/logout', { method: 'POST', ...options });

describe('the callback handler', () => {
  test('sends the browser to addresses without a host name, which can be an internal one', async (t) => {
    captureConsole(t);
    for (const callbackUrl of [undefined, 'https://app.example/api/cas/callback']) {
      const options = { cas: { callbackUrl }, config: { afterLoginUrl: '/dashboard?tab=1#top' } };
      const locations = [];
      for (const query of [{ token: cas.issue() }, { token: cas.issue(), returnUrl: '/reports' }, { token: 'unknown' }, {}]) {
        const { status, location } = await callback(query, options);
        assert.equal(status, 307);
        locations.push(location);
      }
      assert.deepEqual(locations, ['/dashboard?tab=1#top', '/reports', '/login?error=invalid_token', '/login?error=no_token']);
    }
  });

  test('adds the basePath, once', async (t) => {
    captureConsole(t);
    const options = { nextConfig: { basePath: '/base' }, origin: `${INTERNAL}/base`, config: { afterLoginUrl: '/dashboard' } };
    for (const [query, expected] of [
      [{ token: cas.issue() }, '/base/dashboard'],
      [{ token: cas.issue(), returnUrl: '/reports?x=1' }, '/base/reports?x=1'],
      [{ token: cas.issue(), returnUrl: '/base/reports' }, '/base/reports'],
      [{ token: cas.issue(), returnUrl: '/baseline' }, '/base/baseline'],
      [{ token: cas.issue(), returnUrl: '/' }, '/base'],
      [{ token: 'unknown' }, '/base/login?error=invalid_token'],
      [{}, '/base/login?error=no_token'],
    ]) {
      assert.equal((await callback(query, options)).location, expected);
    }
  });

  test('accepts the public address of the app in returnUrl, when callbackUrl has it', async () => {
    const query = () => ({ token: cas.issue(), returnUrl: 'https://app.example/reports?x=1' });
    const config = { afterLoginUrl: '/start' };
    const callbackUrl = 'https://app.example/api/cas/callback';
    assert.equal((await callback(query(), { config, cas: { callbackUrl } })).location, '/reports?x=1');
    assert.equal((await callback(query(), { config })).location, '/start');
  });

  test('can continue on another site when the app says so', async () => {
    const config = { afterLoginUrl: 'https://portal.example/start?x=1' };
    assert.equal((await callback({ token: cas.issue() }, { config })).location, config.afterLoginUrl);
  });

  test('uses the configured maxAge', async () => {
    await callback({ token: cas.issue() }, { config: { maxAge: 60 } });
    assert.equal(jar.options('cas_session').maxAge, 60);
  });

  test('marks the session cookie Secure outside production when the browser uses https', async () => {
    for (const [expected, options] of [
      [false, {}],
      [false, { headers: { 'x-forwarded-proto': 'http' } }],
      [false, { cas: { callbackUrl: 'http://localhost:3000/api/cas/callback' } }],
      [true, { origin: 'https://localhost:3000' }],
      [true, { headers: { 'x-forwarded-proto': 'https' } }],
      [true, { headers: { 'x-forwarded-proto': 'https, http' } }],
      [true, { cas: { callbackUrl: 'https://app.example/api/cas/callback' } }],
    ]) {
      await callback({ token: cas.issue() }, options);
      assert.equal(jar.options('cas_session').secure, expected, JSON.stringify(options));
    }
  });
});

describe('the page that the visitor asked for before the sign-in', () => {
  const returnTo = async (address, query = {}, others = {}) => {
    jar = cookieJar({ cas_return_to: address, ...others });
    return (await callback({ token: cas.issue(), ...query }, { config: { afterLoginUrl: '/start' } })).location;
  };

  test('is opened, and forgotten', async () => {
    assert.equal(await returnTo('/dashboard/a.b?tab=1&x=%2F'), '/dashboard/a.b?tab=1&x=%2F');
    assert.deepEqual(jar.names(), ['cas_session']);
  });

  test('is only used when the callback address has no returnUrl of its own', async () => {
    assert.equal(await returnTo('/dashboard', { returnUrl: '/reports' }), '/reports');
    assert.deepEqual(jar.names(), ['cas_session']);
  });

  test('gives way to the page that was given to login() in the browser', async () => {
    assert.equal(await returnTo('/dashboard', {}, { cas_login_return_to: '/reports' }), '/reports');
    assert.deepEqual(jar.names(), ['cas_session']);
  });

  test('must be a page of the app', async () => {
    for (const address of ['https://evil.test/', '//evil.test/', '/\\evil.test/', '/\t/evil.test/', '/x/..//evil.test/', 'javascript:alert(1)', '']) {
      assert.equal(await returnTo(address), '/start', JSON.stringify(address));
      assert.equal(await returnTo('/dashboard', {}, { cas_login_return_to: address }), '/dashboard', JSON.stringify(address));
      assert.deepEqual(jar.names(), ['cas_session']);
    }
  });

  test('is still known after a sign-in that failed, for the next try', async (t) => {
    captureConsole(t);
    jar = cookieJar({ cas_return_to: '/dashboard' });
    assert.equal((await callback({ token: 'unknown' })).location, '/login?error=invalid_token');
    assert.deepEqual(jar.names(), ['cas_return_to']);
  });
});

describe('the logout handler', () => {
  const signIn = async () => {
    await callback({ token: cas.issue() });
    cas.requests.length = 0;
  };
  /** The CAS server is told in the background. */
  const callsToTheServer = () => eventually(() => cas.requests.map(({ method, url }) => `${method} ${url}`));

  test('answers a form with 303, so that the browser does not repeat the POST', async () => {
    for (const [options, expected] of [
      [{}, '/'],
      [{ config: { afterLogoutUrl: '/bye' } }, '/bye'],
      [{ config: { afterLogoutUrl: 'https://portal.example/' } }, 'https://portal.example/'],
      [{ config: { afterLogoutUrl: '/bye' }, nextConfig: { basePath: '/base' }, origin: `${INTERNAL}/base` }, '/base/bye'],
    ]) {
      const { status, location } = await logout(options);
      assert.deepEqual([status, location], [303, expected]);
    }
  });

  test('answers a script with JSON', async () => {
    const { response, status } = await logout({ headers: { accept: 'application/json' } });
    assert.equal(status, 200);
    assert.deepEqual(await response.json(), { success: true });
  });

  test('ends the session at once when the CAS server does not answer', { timeout: 5000 }, async (t) => {
    captureConsole(t);
    await signIn();
    t.after(() => cas.release());
    cas.hold = true;

    assert.equal((await logout()).status, 303);
    assert.deepEqual(jar.names(), []);
    assert.deepEqual(await callsToTheServer(), ['POST /api/logout']);
  });

  test('does not call the CAS server when nobody is signed in', async () => {
    await logout();
    await callback({ token: cas.issue() }); // this call comes after the one that must not be there
    assert.deepEqual(cas.requests.map(({ url }) => url), ['/api/validate-token']);
  });

  test('ends the session when the CAS server fails', async (t) => {
    captureConsole(t);
    for (const failure of [{ status: 500 }, { status: 302, location: 'http://127.0.0.1:1/' }]) {
      await signIn();
      cas.redirect = failure;
      t.after(() => (cas.redirect = null));
      assert.equal((await logout()).status, 303);
      assert.deepEqual(jar.names(), []);
      assert.equal((await callsToTheServer()).length, 1);
      cas.redirect = null;
    }
  });
});

test('the answer of the user handler is not kept by caches', async () => {
  const handler = createUserHandler();
  for (const status of [401, 200]) {
    const response = await handler();
    assert.deepEqual([response.status, response.headers.get('cache-control')], [status, 'no-store']);
    await callback({ token: cas.issue() });
  }
});

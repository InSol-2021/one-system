/**
 * The SDK in a real Next.js server: the middleware runs in the Edge runtime, the route handlers in
 * Node, and both have to agree on the session cookie.
 */

import { test, describe, before, after, beforeEach } from 'node:test';
import assert from 'node:assert/strict';

import { CLIENT_ID, CLIENT_SECRET, startStubCas } from './support/stub-cas.mjs';
import { buildApp, startApp } from './support/next-app.mjs';
import { cookieHeader, eventually, legacyCookies } from './support/helpers.mjs';

const COOKIE_SECRET = 'a-cookie-secret-with-32-characters';
const AMIRA = { id: 7, username: 'amira', email: 'amira@example.test' };

let cas;
let app;
let settings;

before(async () => {
  cas = await startStubCas();
  settings = {
    CAS_SERVER_URL: cas.url,
    CAS_CLIENT_ID: CLIENT_ID,
    CAS_CLIENT_SECRET: CLIENT_SECRET,
    CAS_COOKIE_SECRET: COOKIE_SECRET,
  };
  await buildApp(settings);
  app = await startApp(settings);
});

after(async () => {
  await app?.close();
  await cas?.close();
});

beforeEach(() => {
  cas.requests.length = 0;
});

const callback = (token, returnUrl) =>
  app.get(`/api/cas/callback?token=${token}${returnUrl === undefined ? '' : `&returnUrl=${encodeURIComponent(returnUrl)}`}`);

async function signIn(user = AMIRA) {
  return cookieHeader((await callback(cas.issue(user))).cookies);
}

describe('the login callback', () => {
  test('signs the user in and goes to the requested page', async () => {
    const response = await callback(cas.issue(), '/dashboard/a.b?tab=1#top');
    assert.equal(response.status, 307);
    assert.equal(response.headers.location, '/dashboard/a.b?tab=1#top');

    const { value, attributes } = response.cookies.cas_session;
    assert.match(value, /^v2\./);
    const { expires, ...others } = attributes;
    assert.deepEqual(others, { path: '/', 'max-age': '28800', secure: true, httponly: true, samesite: 'lax' });
  });

  test('stores nothing readable in the browser: not the token, not the user', async () => {
    const token = cas.issue();
    const { headers } = await callback(token);
    const cookies = decodeURIComponent(headers['set-cookie'].join('\n'));
    const decoded = cookies + cookies.split(/[=;\s]/).map((part) => Buffer.from(part, 'base64').toString('latin1'));
    for (const secret of [token, 'amira', 'example.test']) assert.ok(!decoded.includes(secret), secret);
  });

  test('refuses a token that was used before', async () => {
    const token = cas.issue();
    await callback(token);
    const replay = await callback(token);

    assert.equal(replay.headers.location, '/login?error=invalid_token');
    assert.deepEqual(replay.cookies, {});
  });

  for (const [name, answer] of [
    ['valid is the string "true"', { status: 200, body: { valid: 'true', user: AMIRA } }],
    ['valid is missing', { status: 200, body: { user: AMIRA } }],
    ['user is a string', { status: 200, body: { valid: true, user: 'admin' } }],
    ['user is an array', { status: 200, body: { valid: true, user: [AMIRA] } }],
    ['the status is 500', { status: 500, body: { valid: true, user: AMIRA } }],
    ['the body is not JSON', { status: 200, body: 'amira@example.test' }],
  ]) {
    test(`fails when ${name}`, async (t) => {
      t.after(() => (cas.override = null));
      cas.override = answer;
      const response = await callback('any-token');
      assert.equal(response.headers.location, '/login?error=invalid_token');
      assert.deepEqual(response.cookies, {});
    });
  }

  for (const value of [
    'https://evil.test/',
    '//evil.test/',
    '/\\evil.test/',
    '\\\\evil.test/',
    '/\t/evil.test/',
    '/\n/evil.test/',
    '/.//evil.test/',
    '/x/..//evil.test/',
    ' //evil.test/',
    'https:evil.test',
    'javascript:alert(1)',
    'http://localhost@evil.test/',
    'http://127.0.0.1:1/',
    '',
  ]) {
    test(`does not redirect to ${JSON.stringify(value)}`, async () => {
      assert.equal((await callback(cas.issue(), value)).headers.location, '/dashboard');
    });
  }

  test('accepts an absolute URL of the app itself', async () => {
    const { headers } = await callback(cas.issue(), `http://localhost:${app.port}/dashboard?tab=2`);
    assert.equal(headers.location, '/dashboard?tab=2');
  });

  test('returns to the page that the middleware sent the visitor away from', async () => {
    const away = await app.get('/reports/1.2?tab=1&x=%2F', { accept: 'text/html' });
    assert.equal(new URL(away.headers.location).pathname, '/sso/login');
    const { value, attributes } = away.cookies.cas_return_to;
    const { expires, ...others } = attributes;
    assert.deepEqual(others, { path: '/', 'max-age': '600', secure: true, httponly: true, samesite: 'lax' });

    const back = await app.get(`/api/cas/callback?token=${cas.issue()}`, { cookie: cookieHeader({ cas_return_to: value }) });
    assert.equal(back.headers.location, '/reports/1.2?tab=1&x=%2F');
    assert.equal(back.cookies.cas_return_to.value, '');
    assert.equal(new Date(back.cookies.cas_return_to.attributes.expires).getTime(), 0);
  });
});

describe('the middleware', () => {
  test('and the route handlers accept the same session', async () => {
    for (const user of [AMIRA, { id: 8, username: 'Łukasz 山田 🙂', email: 'łukasz@example.test' }]) {
      const cookie = await signIn(user);
      const page = await app.get('/dashboard/a.b', { cookie });
      assert.equal(page.status, 200);
      const header = /PROTECTED PAGE (?:<!-- -->)?(\{.*?\})<\/pre>/.exec(page.body)[1].replaceAll('&quot;', '"');
      assert.deepEqual(JSON.parse(header), user);

      const api = await app.get('/api/cas/user', { cookie });
      assert.deepEqual(JSON.parse(api.body), { user });
      assert.equal(api.headers['cache-control'], 'no-store');
    }
  });

  for (const path of [
    '/dashboard',
    '/dashboard/a.b',
    '/dashboard/secret.txt',
    '/dashboard/%73ecret.txt',
    '/%64ashboard/secret.txt',
    '/dashboard%2Fsecret.txt',
    '/%64ashboard%2Fsecret%2Etxt',
    '/dashboard/help/..%2Fsecret.txt',
    '/dashboard/help/..%2F..%2Fsettings',
    '/x/../dashboard/a.b',
    '/x/%2e%2e/dashboard/a.b',
    '/dashboard.rsc',
    '/settings',
    '/settings.rsc',
    '/reports/1.2',
    '/reports/1.2.rsc',
    '/members',
    '/_next/data/test/members.json',
    '/feed/(..)settings',
    '/feed/%28..%29settings',
    '/reports/(..)news',
  ]) {
    test(`does not serve ${path} without a session`, async () => {
      for (const headers of [{}, { rsc: '1' }]) {
        const response = await app.get(path, headers);
        assert.doesNotMatch(response.body, /PROTECTED/);
        // Next.js 15 has another header for the target when the browser asks for page data.
        const { location, 'x-nextjs-redirect': target = location } = response.headers;
        assert.equal(new URL(target).pathname, '/sso/login');
      }
    });
  }

  test('protects what rewrites() serves, in any letter case', async () => {
    for (const path of ['/dashboard/before', '/dashboard/after/users', '/settings/fallback/users']) {
      for (const spelling of [path, path.toUpperCase(), path.replace('s', 'S')]) {
        cas.requests.length = 0;
        const response = await app.get(spelling);
        assert.equal(response.status, 307, spelling);
        assert.equal(new URL(response.headers.location).pathname, '/sso/login', spelling);
        assert.deepEqual(cas.requests, [], `${spelling} reached the server behind the app`);
      }
    }

    const cookie = await signIn();
    assert.match((await app.get('/Dashboard/Before', { cookie })).body, /PROTECTED PAGE/);
    for (const path of ['/Dashboard/After/users', '/Settings/Fallback/users']) {
      cas.requests.length = 0;
      await app.get(path, { cookie });
      assert.deepEqual(cas.requests.map(({ url }) => url), ['/internal/users'], path);
    }
  });

  test('shows an open page without its variant from a protected path, unless there is a session', async () => {
    /** Next.js 16 redirects its own router once, to an address with a checksum of the headers. */
    const open = async (path, headers) => {
      const response = await app.get(path, headers);
      const { location } = response.headers;
      return location?.startsWith('/news?_rsc') ? app.get(location, headers) : response;
    };

    for (const headers of [{ 'next-url': '/reports/1.2' }, { 'next-url': '/reports', rsc: '1' }]) {
      const signedOut = await open('/news', headers);
      assert.equal(signedOut.status, 200);
      assert.match(signedOut.body, /open page/);
      assert.doesNotMatch(signedOut.body, /PROTECTED/);

      const signedIn = await open('/news', { ...headers, cookie: await signIn() });
      assert.match(signedIn.body, /PROTECTED PAGE/);
      assert.equal(signedIn.headers['cache-control'], 'private, no-store');
    }
  });

  test('does not let shared caches keep protected pages, also when they are prerendered', async () => {
    const cookie = await signIn();
    for (const path of ['/settings', '/members', '/reports/1.2', '/dashboard', '/dashboard/secret.txt']) {
      const { status, headers } = await app.get(path, { cookie });
      assert.deepEqual([status, headers['cache-control']], [200, 'private, no-store'], path);
    }
    assert.match((await app.get('/', { cookie })).headers['cache-control'], /s-maxage/, 'open pages stay as they are');
  });

  test('does not let the image optimizer give away a protected file, or a copy it kept', async () => {
    const image = '/_next/image?url=%2Fdashboard%2Fphoto.png&w=640&q=75';
    for (const cookie of ['', await signIn(), '']) {
      const response = await app.get(image, { cookie });
      if (!cookie) assert.doesNotMatch(response.headers['content-type'] ?? '', /^image\//);
    }
    assert.match((await app.get('/dashboard/photo.png', { cookie: await signIn() })).headers['content-type'], /^image\//);
  });

  test('serves open pages and files without a session', async () => {
    assert.equal((await app.get('/')).status, 200);
    assert.equal((await app.get('/open.txt')).body, 'open file\n');
  });

  test('removes forged x-cas-* headers', async () => {
    const forged = { 'x-cas-user': '{"id":1}', 'X-CAS-Authenticated': 'true', 'x-other': 'kept' };
    const response = await app.get('/api/whoami', forged);
    assert.deepEqual(JSON.parse(response.body), { user: null, authenticated: null, other: 'kept' });
  });

  test('refuses protected paths when the CAS settings are missing', async (t) => {
    const { CAS_SERVER_URL, CAS_CLIENT_ID, ...incomplete } = settings;
    const unconfigured = await startApp(incomplete);
    t.after(() => unconfigured.close());

    for (const path of ['/dashboard', '/settings', '/dashboard/secret.txt']) {
      const response = await unconfigured.get(path);
      assert.equal(response.status, 500);
      assert.doesNotMatch(response.body, /PROTECTED/);
    }
    assert.equal((await unconfigured.get('/')).status, 200);
  });
});

test('logout clears the cookies of this and older versions, and sends no token to the CAS server', async () => {
  const cookie = `${await signIn()}; cas_session_sig=old`;
  cas.requests.length = 0;
  const response = await app.post('/api/cas/logout', { cookie, accept: 'application/json' });

  assert.equal(response.status, 200);
  for (const name of ['cas_session', 'cas_session_sig']) {
    assert.equal(response.cookies[name].value, '', name);
    assert.equal(new Date(response.cookies[name].attributes.expires).getTime(), 0, name);
  }
  // The reply does not wait for the CAS server.
  const calls = await eventually(() => cas.requests.map(({ method, url }) => `${method} ${url}`));
  assert.deepEqual(calls, ['POST /api/logout']);
  assert.equal(cas.requests[0].headers.authorization, undefined);
});

test('logout answers a form with a redirect that the browser follows with GET', async () => {
  const { status, headers } = await app.post('/api/cas/logout', { accept: 'text/html' });
  assert.deepEqual([status, headers.location], [303, '/']);
});

test('cookies of versions up to 1.0.1 count as signed out', async () => {
  const cookie = cookieHeader(legacyCookies(AMIRA, COOKIE_SECRET));
  assert.equal((await app.get('/api/cas/user', { cookie })).status, 401);
  assert.equal(new URL((await app.get('/dashboard', { cookie })).headers.location).pathname, '/sso/login');
});

test('the server log contains no tokens, secrets or user data', () => {
  assert.match(app.log(), /validateToken failed: 401/, 'failures are logged');
  for (const secret of ['eyJ', CLIENT_SECRET, COOKIE_SECRET, 'amira', 'example.test']) {
    assert.ok(!app.log().includes(secret), secret);
  }
});

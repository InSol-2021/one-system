import { test, describe, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { NextRequest } from 'next/server.js';
import { createCasMiddleware } from '@cas-system/nextjs-cas-client/middleware';
import { setCasSession } from '@cas-system/nextjs-cas-client/server';

import { captureConsole, cookieJar, setEnv } from './support/helpers.mjs';

const ORIGIN = 'http://app.test';
const AMIRA = { id: 7, username: 'amira', email: 'amira@example.test' };
const FORGED = { 'x-cas-user': '{"id":1,"username":"admin"}', 'x-cas-authenticated': 'true' };

beforeEach((t) => {
  setEnv(t, {
    CAS_SERVER_URL: 'http://cas.test',
    CAS_PUBLIC_URL: undefined,
    CAS_CLIENT_ID: 'test-client',
    CAS_CALLBACK_URL: undefined,
    CAS_COOKIE_SECRET: 'a-cookie-secret-with-32-characters',
  });
});

/** Send one request through the middleware; `headers` is what the app would receive, or null. */
async function visit(config, path, { headers = {}, user, nextConfig, method, origin = ORIGIN } = {}) {
  const jar = cookieJar();
  if (user) await setCasSession(jar, user, 'unused');
  const cookie = user ? { cookie: jar.header() } : {};
  const request = new NextRequest(origin + path, {
    method,
    headers: { host: 'app.test', ...headers, ...cookie },
    nextConfig, // basePath and i18n from next.config.js, which Next.js passes on
  });

  const response = await createCasMiddleware(config)(request);
  const passed = response.headers.get('x-middleware-next') === '1';
  return {
    passed,
    status: response.status,
    location: response.headers.get('location'),
    cacheControl: response.headers.get('cache-control'),
    cookies: response.cookies,
    headers: passed ? headersTheAppSees(request, response) : null,
  };
}

/** Next.js replaces the request headers by the listed ones, if the middleware lists any. */
function headersTheAppSees(request, response) {
  const names = response.headers.get('x-middleware-override-headers');
  if (!names) return Object.fromEntries(request.headers);
  return Object.fromEntries(
    names.split(',').map((name) => [name, response.headers.get(`x-middleware-request-${name}`)]),
  );
}

describe('a protected path', () => {
  const config = { protectedPaths: ['/dashboard'], publicPaths: ['/dashboard/help'], loginPath: '/login' };

  for (const path of [
    '/dashboard',
    '/dashboard/',
    '/dashboard/a.b',
    '/dashboard/secret.txt',
    '/dashboard/.well-known',
    '/dashboard/%ZZ',
    '/%64ashboard/secret.txt',
    '/dashboard%2Fsecret.txt',
    '/%64ashboard%2Fsecret%2Etxt',
    '/dashboard/help%2Fsecret.txt',
    '/dashboard/help/..%2Fsecret.txt',
    '/dashboard/help/..%5Csecret.txt',
    '/dashboard/helpful',
    '/Dashboard',
    '/DASHBOARD/x',
    '/dash%42oard/x',
    '/Dashboard/help',
    '/dashboard/Help',
    '/%64ashboard/help',
    '//dashboard',
    '/dashboard%5Csecret.txt',
    '/%64ashboard/%ZZ',
    '/dashboard%2F%FF',
    '/open/..%2Fdashboard/secret.txt',
  ]) {
    test(`needs a session: ${path}`, async () => {
      const signedOut = await visit(config, path);
      assert.equal(signedOut.passed, false);
      assert.equal(signedOut.location, `${ORIGIN}/login?returnUrl=${encodeURIComponent(path)}`);

      assert.equal((await visit(config, path, { user: AMIRA })).passed, true);
    });
  }

  for (const path of ['/dashboard/help', '/dashboard/help/a.png', '/dashboards', '/DASHBOARDS', '/', '/open.txt', '/a%20b/50%25', '/%ZZ']) {
    test(`does not include ${path}`, async () => {
      assert.equal((await visit(config, path)).passed, true);
    });
  }

  for (const [spelling, path] of [
    ['/dashboard/', '/dashboard'],
    ['dashboard', '/dashboard/x'],
    ['/Dashboard', '/dashboard/x'],
    ['/größe', '/gr%C3%B6%C3%9Fe/x'],
    ['/größe', '/gr%c3%b6%c3%9fe/x'],
    ['/gr%C3%B6%C3%9Fe', '/gr%C3%B6%C3%9Fe/x'],
    ['/gr%C3%B6%C3%9Fe', '/gr%c3%b6%c3%9fe/x'],
    ['/gr%C3%B6%C3%9Fe', '/GR%C3%96%C3%9FE/x'],
    ['/50%25', '/50%25/x'],
    ['/50%', '/50%25/x'],
    ['/a%20b', '/a%2520b/x'], // a folder with that name
    ['/what%3F', '/what%3F'],
  ]) {
    test(`can be configured as "${spelling}" for ${path}`, async () => {
      assert.equal((await visit({ protectedPaths: [spelling], loginPath: '/login' }, path)).passed, false);
    });
  }

  test('needs a session under the name of an intercepting route that shows it', async () => {
    const photos = { protectedPaths: ['/photos'], loginPath: '/login' };
    for (const path of [
      '/feed/(..)photos/1',
      '/(.)photos/1',
      '/feed/(...)photos/1',
      '/a/b/(..)(..)photos/1',
      '/feed/%28..%29photos/1',
      '/feed%2F(..)photos/1',
    ]) {
      assert.equal((await visit(photos, path)).passed, false, path);
    }
    for (const path of ['/(photos)/1', '/feed/a(..)b']) assert.equal((await visit(photos, path)).passed, true, path);
  });

  test('wins over the exception for the files of Next.js when it is listed itself', async () => {
    const listed = { protectedPaths: ['/favicon.ico', '/faviconic', '/_next/image'], loginPath: '/login' };
    for (const path of listed.protectedPaths) assert.equal((await visit(listed, path)).passed, false, path);
  });
});

describe('when a path is in both lists, the more specific entry decides', () => {
  for (const [protectedPaths, publicPaths, closed, open] of [
    [['/dashboard', '/admin'], ['/', '/about', '/api/health'], ['/dashboard', '/admin/x'], ['/', '/about', '/other']],
    [['/api/private'], ['/api'], ['/api/private', '/api/private/x', '/api/private%2Fx'], ['/api', '/api/x']],
    [['/a', '/a/b/c'], ['/a/b'], ['/a/x', '/a/b/c'], ['/a/b', '/a/b/x']],
    [['/größe/intern'], ['/gr%C3%B6%C3%9Fe'], ['/gr%C3%B6%C3%9Fe/intern'], ['/gr%C3%B6%C3%9Fe']],
    [['/admin'], ['/admin'], ['/admin'], []],
  ]) {
    test(`protected ${protectedPaths}, public ${publicPaths}`, async () => {
      const config = { protectedPaths, publicPaths, loginPath: '/login' };
      for (const path of closed) assert.equal((await visit(config, path)).passed, false, path);
      for (const path of open) assert.equal((await visit(config, path)).passed, true, path);
    });
  }
});

test('a public path can be written with or without percent-encoding', async () => {
  for (const spelling of ['/größe', '/gr%C3%B6%C3%9Fe']) {
    const config = { protectedPaths: ['/'], publicPaths: [spelling], loginPath: '/login' };
    for (const path of ['/gr%C3%B6%C3%9Fe', '/gr%C3%B6%C3%9Fe/a.png']) {
      assert.equal((await visit(config, path)).passed, true, `${spelling} for ${path}`);
    }
    assert.equal((await visit(config, '/gr%C3%B6%C3%9Fe%2Fa.png')).passed, false, spelling);
  }
});

describe('a pattern matches no address, so it is refused at the start', () => {
  for (const pattern of ['/admin/*', '/admin/:path*', '/admin/(.*)', '/admin/[id]', '/admin?tab=1', '/admin#top']) {
    test(pattern, () => {
      for (const option of ['protectedPaths', 'publicPaths']) {
        assert.throws(
          () => createCasMiddleware({ protectedPaths: ['/dashboard'], [option]: ['/ok', pattern] }),
          (error) => error.message.includes(option) && error.message.includes(`"${pattern}"`) && error.message.includes('write "/admin"'),
        );
      }
    });
  }

  test('but not a colon within a name', async () => {
    assert.equal((await visit({ protectedPaths: ['/team:a'], loginPath: '/login' }, '/team:a/x')).passed, false);
  });
});

describe('with languages and a basePath in next.config.js', () => {
  const nextConfig = { basePath: '/base', i18n: { locales: ['en', 'de'], defaultLocale: 'en' } };
  beforeEach((t) => setEnv(t, { __NEXT_ROUTER_BASEPATH: '/base' })); // Next.js writes this constant into the code.

  /** The address, and the form in which Next.js passes it on: "/de/base/de/x" for "/base/de/x". */
  const forms = (path) => new Set([path, path.replace(/^\/base\/de(?=[/?]|$)/i, '/de$&')]);

  for (const [entry, closed, open] of [
    ['/intern', ['/base/intern', '/base/de/intern', '/base/DE/Intern/x'], ['/base', '/base/de', '/base/other', '/base/de/other']],
    ['/de/intern', ['/base/de/intern', '/base/DE/intern/x'], ['/base/intern', '/base/en/intern']],
    ['/en/intern', ['/base/intern', '/base/en/intern'], ['/base/de/intern']],
    ['/base/intern', ['/base/intern', '/base/de/intern'], ['/base/other', '/base/de/other']],
    ['/base/de/intern', ['/base/de/intern'], ['/base/intern']],
  ]) {
    test(`protectedPaths: ["${entry}"]`, async () => {
      const config = { protectedPaths: [entry], loginPath: '/login' };
      for (const path of closed.flatMap((path) => [...forms(path)])) {
        assert.equal((await visit(config, path, { nextConfig })).passed, false, path);
      }
      for (const path of open.flatMap((path) => [...forms(path)])) {
        assert.equal((await visit(config, path, { nextConfig })).passed, true, path);
      }
    });
  }

  test('publicPaths apply to every language', async () => {
    const config = { protectedPaths: ['/'], publicPaths: ['/login'] };
    for (const path of ['/base/login', ...forms('/base/de/login')]) {
      assert.equal((await visit(config, path, { nextConfig })).passed, true, path);
    }
  });

  test('protects every address with the basePath in other letters, because rewrites() accepts it', async () => {
    const config = { protectedPaths: ['/intern'], loginPath: '/login' };
    for (const path of ['/BASE/intern', '/Base/de/intern/x', '/BASE', '/BASE/de/other', '/b%41se/other']) {
      assert.equal((await visit(config, path, { nextConfig })).passed, false, path);
    }
    for (const path of ['/other', '/BASEMENT', '/']) {
      assert.equal((await visit(config, path, { nextConfig })).passed, true, path);
    }
    assert.equal((await visit({ protectedPaths: [] }, '/BASE/other', { nextConfig })).passed, true);
  });

  test('the login returns to the address with both', async () => {
    const config = { protectedPaths: ['/intern'], loginPath: '/login' };
    for (const [path, expected] of [
      ...[...forms('/base/de/intern?a=1')].map((path) => [path, '/base/de/intern?a=1']),
      ['/base/intern?a=1', '/base/intern?a=1'],
    ]) {
      const { cookies, location } = await visit(config, path, { nextConfig, headers: { accept: 'text/html' } });
      assert.equal(cookies.get('cas_return_to').value, expected, path);
      assert.equal(location, `${ORIGIN}/base/login?returnUrl=%2Fintern%3Fa%3D1`, path);
    }
  });
});

describe('an open page with a variant for visitors who come from a protected page', () => {
  // Next.js reads that page from the header next-url and then shows an intercepting route below it.
  const config = { protectedPaths: ['/members', '/base/team'], publicPaths: ['/members/help'], loginPath: '/login' };
  const from = (page, options) =>
    visit(config, `${options?.nextConfig?.basePath ?? ''}/news/1`, { ...options, headers: { ...FORGED, 'next-url': page } });

  test('is shown without the variant to signed-out visitors', async () => {
    for (const page of ['/members', '/members/', '/members/x', '/Members', '/%6dembers', '//members', '/x/../members']) {
      const { passed, headers } = await from(page);
      assert.equal(passed, true, page);
      assert.equal(headers['next-url'], undefined, page);
    }
    assert.equal((await from('/team', { nextConfig: { basePath: '/base' } })).headers['next-url'], undefined);
  });

  test('is shown with the variant and the user to signed-in visitors', async () => {
    const { headers, cacheControl } = await from('/members', { user: AMIRA });
    assert.equal(headers['next-url'], '/members');
    assert.deepEqual(JSON.parse(headers['x-cas-user']), AMIRA);
    assert.equal(cacheControl, 'private, no-store');
  });

  test('stays as it is for visitors who come from an open page', async () => {
    for (const page of ['/', '/news', '/members/help', '/membership']) {
      assert.equal((await from(page)).headers['next-url'], page);
    }
  });
});

describe('protectedPaths: ["/"]', () => {
  const config = { protectedPaths: ['/'], publicPaths: ['/login'], loginPath: '/login' };

  test('protects every page and file', async () => {
    for (const path of [
      '/',
      '/reports/2.0',
      '/export.csv',
      '/favicon-secret',
      '/favicon.ico/x',
      '/_next/image/x',
      '/_next/static/..%2F..%2Fexport.csv',
    ]) {
      assert.equal((await visit(config, path)).passed, false, path);
    }
  });

  test('leaves open what the login page needs', async () => {
    for (const path of ['/login', '/_next/static/chunks/main.js', '/_next/image?url=%2Flogo.png&w=64&q=75', '/favicon.ico']) {
      assert.equal((await visit(config, path)).passed, true, path);
    }
  });
});

describe('a page for signed-in visitors', () => {
  const config = { protectedPaths: ['/dashboard'], publicPaths: ['/dashboard/help'] };

  test('is not kept by shared caches', async () => {
    assert.equal((await visit(config, '/dashboard', { user: AMIRA })).cacheControl, 'private, no-store');
  });

  test('is the only one whose caching the middleware changes', async () => {
    for (const path of ['/', '/dashboard/help']) {
      assert.equal((await visit(config, path, { user: AMIRA })).cacheControl, null, path);
    }
  });
});

describe('without the CAS settings', () => {
  for (const missing of ['CAS_SERVER_URL', 'CAS_CLIENT_ID']) {
    test(`a protected path is refused, not served (${missing})`, async (t) => {
      setEnv(t, { [missing]: undefined });
      const lines = captureConsole(t);
      const result = await visit({ protectedPaths: ['/dashboard'] }, '/dashboard');

      assert.equal(result.passed, false);
      assert.equal(result.status, 500);
      assert.equal(result.cacheControl, 'no-store');
      assert.match(lines.join('\n'), /CAS_SERVER_URL and CAS_CLIENT_ID/);
    });
  }

  test('signed-in users and open paths still work', async (t) => {
    setEnv(t, { CAS_SERVER_URL: undefined, CAS_CLIENT_ID: undefined });
    assert.equal((await visit({ protectedPaths: ['/dashboard'] }, '/dashboard', { user: AMIRA })).passed, true);
    assert.equal((await visit({ protectedPaths: ['/dashboard'] }, '/')).passed, true);
  });
});

describe('the x-cas-* request headers', () => {
  const config = { protectedPaths: ['/dashboard'], publicPaths: ['/dashboard/help'] };

  for (const path of ['/', '/api/whoami', '/dashboard/help', '/open.txt', '/_next/data.json', '/favicon.ico']) {
    test(`cannot be forged on ${path}`, async () => {
      const { headers } = await visit(config, path, { headers: { ...FORGED, 'x-other': 'kept' } });
      assert.equal(headers['x-cas-user'], undefined);
      assert.equal(headers['x-cas-authenticated'], undefined);
      assert.equal(headers['x-other'], 'kept');
    });
  }

  test('name the signed-in user on protected paths, whatever the caller sent', async () => {
    const { headers } = await visit(config, '/dashboard', { user: AMIRA, headers: FORGED });
    assert.deepEqual(JSON.parse(headers['x-cas-user']), AMIRA);
    assert.equal(headers['x-cas-authenticated'], 'true');
  });

  test('carry names in any script, written in ASCII', async () => {
    const user = { id: 8, username: 'José Łukasz 山田 🙂', email: 'łukasz@example.test' };
    const { headers } = await visit(config, '/dashboard', { user });
    assert.deepEqual(JSON.parse(headers['x-cas-user']), user);
    assert.match(headers['x-cas-user'], /^[\x20-\x7e]+$/);
  });
});

test('signed-out visitors go to the CAS server when there is no loginPath', async (t) => {
  setEnv(t, { CAS_PUBLIC_URL: 'https://sso.test/', CAS_CALLBACK_URL: 'https://app.test/api/cas/callback' });
  const { status, location } = await visit({ protectedPaths: ['/dashboard'] }, '/dashboard/a.b?tab=1&x=%2F');

  const url = new URL(location);
  assert.equal(status, 307);
  assert.equal(url.origin + url.pathname, 'https://sso.test/sso/login');
  assert.equal(url.searchParams.get('client_id'), 'test-client');
  const callback = new URL(url.searchParams.get('redirect_uri'));
  assert.equal(callback.origin + callback.pathname, 'https://app.test/api/cas/callback');
  assert.equal(callback.searchParams.get('returnUrl'), '/dashboard/a.b?tab=1&x=%2F');
});

describe('the redirect to loginPath', () => {
  const locationFor = async (loginPath, options) =>
    (await visit({ protectedPaths: ['/dashboard'], loginPath }, `${options?.nextConfig?.basePath ?? ''}/dashboard`, options)).location;

  test('uses the public address of the app when CAS_CALLBACK_URL has it', async (t) => {
    const internal = { origin: 'https://0.0.0.0:3000' };
    setEnv(t, { CAS_CALLBACK_URL: 'https://app.example/api/cas/callback' });
    assert.equal(await locationFor('/login', internal), 'https://app.example/login?returnUrl=%2Fdashboard');

    for (const without of [undefined, '', '/api/cas/callback']) {
      setEnv(t, { CAS_CALLBACK_URL: without });
      assert.equal(await locationFor('/login', internal), 'https://0.0.0.0:3000/login?returnUrl=%2Fdashboard');
    }
  });

  test('has the basePath, once', async () => {
    const nextConfig = { basePath: '/base' };
    for (const loginPath of ['/login', '/base/login']) {
      assert.equal(await locationFor(loginPath, { nextConfig }), `${ORIGIN}/base/login?returnUrl=%2Fdashboard`);
    }
    assert.equal(await locationFor('/baseline', { nextConfig }), `${ORIGIN}/base/baseline?returnUrl=%2Fdashboard`);
  });

  test('can lead to another site', async () => {
    assert.equal(
      await locationFor('https://accounts.example/login?app=1', { nextConfig: { basePath: '/base' } }),
      'https://accounts.example/login?app=1&returnUrl=%2Fdashboard',
    );
  });
});

describe('the page to return to after the sign-in', () => {
  const PAGE = { accept: 'text/html,application/xhtml+xml,*/*;q=0.8' };
  const kept = async (path, options, config = {}) =>
    (await visit({ protectedPaths: ['/dashboard'], ...config }, path, { headers: PAGE, ...options })).cookies.get('cas_return_to');

  test('is kept for ten minutes, with and without a loginPath', async () => {
    for (const config of [{}, { loginPath: '/login' }]) {
      const { value, maxAge, path, httpOnly, sameSite, secure } = await kept('/dashboard/a.b?tab=1&x=%2F', {}, config);
      assert.equal(value, '/dashboard/a.b?tab=1&x=%2F');
      assert.deepEqual({ maxAge, path, httpOnly, sameSite }, { maxAge: 600, path: '/', httpOnly: true, sameSite: 'lax' });
      assert.ok(!secure, 'http outside production');
    }
  });

  test('is marked Secure like the session cookie', async (t) => {
    assert.equal((await kept('/dashboard', { origin: 'https://app.test' })).secure, true);
    assert.equal((await kept('/dashboard', { headers: { ...PAGE, 'x-forwarded-proto': 'https' } })).secure, true);
    setEnv(t, { CAS_CALLBACK_URL: 'https://app.example/api/cas/callback' });
    assert.equal((await kept('/dashboard')).secure, true);
  });

  test('is only taken from pages that the visitor opens', async () => {
    assert.equal(await kept('/dashboard', { headers: { accept: '*/*' } }), undefined, 'a link that Next.js loads in advance');
    assert.equal(await kept('/dashboard', { headers: {} }), undefined);
    assert.equal(await kept('/dashboard', { method: 'POST' }), undefined);
    assert.equal(await kept('/'), undefined);
    assert.equal(await kept('/dashboard', { user: AMIRA }), undefined);
  });

  test('takes the place of a page that was given to login() before', async () => {
    const response = (headers) => visit({ protectedPaths: ['/dashboard'] }, '/dashboard', { headers });
    const { cookies } = await response({ ...PAGE, cookie: 'cas_login_return_to=%2Freports' });
    assert.equal(cookies.get('cas_return_to').value, '/dashboard');
    assert.equal(cookies.get('cas_login_return_to').value, '');
    assert.equal(cookies.get('cas_login_return_to').expires.getTime(), 0);
    assert.equal((await response(PAGE)).cookies.get('cas_login_return_to'), undefined);
  });

  test('is not kept when it is very long, because headers have a size limit', async () => {
    assert.ok(await kept(`/dashboard?q=${'x'.repeat(900)}`));
    assert.equal(await kept(`/dashboard?q=${'x'.repeat(1100)}`), undefined);
  });
});

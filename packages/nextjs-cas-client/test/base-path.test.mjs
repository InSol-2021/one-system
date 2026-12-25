/** The app of server.test.mjs below another path, in two languages, behind a proxy, and with a login page of its own. */

import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';

import { CLIENT_ID, CLIENT_SECRET, startStubCas } from './support/stub-cas.mjs';
import { buildApp, startApp } from './support/next-app.mjs';
import { cookieHeader } from './support/helpers.mjs';

let cas;
let app;

before(async () => {
  cas = await startStubCas();
  const settings = {
    CAS_SERVER_URL: cas.url,
    CAS_CLIENT_ID: CLIENT_ID,
    CAS_CLIENT_SECRET: CLIENT_SECRET,
    CAS_COOKIE_SECRET: 'a-cookie-secret-with-32-characters',
    CAS_CALLBACK_URL: 'https://app.example/base/api/cas/callback',
    TEST_BASE_PATH: '/base',
    TEST_LOGIN_PATH: '/login',
  };
  await buildApp(settings);
  app = await startApp(settings);
});

after(async () => {
  await app?.close();
  await cas?.close();
});

const callback = (query, cookies = {}) =>
  app.get(`/base/api/cas/callback?${new URLSearchParams(query)}`, { cookie: cookieHeader(cookies) });

test('visitors go to the login page of the app and return to the requested page', async () => {
  const { headers, cookies } = await app.get('/base/settings?tab=1', { accept: 'text/html' });
  assert.equal(headers.location, 'https://app.example/base/login?returnUrl=%2Fsettings%3Ftab%3D1');
  assert.equal(cookies.cas_return_to.value, '/base/settings?tab=1');

  const back = await callback({ token: cas.issue() }, { cas_return_to: cookies.cas_return_to });
  assert.equal(back.headers.location, '/base/settings?tab=1');
  const page = await app.get('/base/settings', { cookie: cookieHeader(back.cookies) });
  assert.match(page.body, /PROTECTED PAGE/);
});

test('every language of a protected page is protected, and the login returns to it', async () => {
  for (const path of ['/base/members', '/base/de/members', '/base/_next/data/test/de/members.json', '/base/de/dashboard/before']) {
    const { status, body } = await app.get(path);
    assert.equal(status, 307, path);
    assert.doesNotMatch(body, /PROTECTED/, path);
  }

  const { cookies } = await app.get('/base/de/members?tab=1', { accept: 'text/html' });
  const back = await callback({ token: cas.issue() }, { cas_return_to: cookies.cas_return_to });
  assert.equal(back.headers.location, '/base/de/members?tab=1');
  const page = await app.get(back.headers.location, { cookie: cookieHeader(back.cookies) });
  assert.match(page.body, /PROTECTED PAGE/);
});

test('open pages stay open in every language', async () => {
  for (const path of ['/base', '/base/contact', '/base/de/contact', '/base/_next/data/test/de/contact.json']) {
    const { status } = await app.get(path);
    assert.equal(status, 200, path);
  }
});

test('every other address has the basePath, too', async () => {
  assert.equal((await callback({ token: cas.issue() })).headers.location, '/base/dashboard');
  assert.equal((await callback({ token: cas.issue(), returnUrl: '/reports/1.2' })).headers.location, '/base/reports/1.2');
  assert.equal((await callback({ token: 'unknown' })).headers.location, '/base/login?error=invalid_token');
  assert.equal((await callback({})).headers.location, '/base/login?error=no_token');
  assert.equal((await app.post('/base/api/cas/logout')).headers.location, '/base');
});

test('the basePath in other letters does not lead past the middleware', async () => {
  for (const path of ['/BASE/dashboard/before', '/Base/Dashboard/Before', '/BASE/settings']) {
    const { status, body } = await app.get(path);
    assert.equal(status, 307, path);
    assert.doesNotMatch(body, /PROTECTED/, path);
  }
});

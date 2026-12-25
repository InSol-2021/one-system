/** The provider and the components, in a real React with a small stand-in for the browser. */

import { test, describe, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { createElement as h } from 'react';

const renderer = await import('react-test-renderer').catch(() => null);
const skip = renderer ? false : 'react-test-renderer is not installed (npm install installs it)';

const ORIGIN = 'https://app.example';
const AMIRA = { id: 7, username: 'amira', email: 'amira@example.test' };
const CAS = { casServerUrl: 'https://sso.example', casClientId: 'shop' };

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

/** Load the SDK as a bundle for this basePath; Next.js puts the value into the code. */
let copies = 0;
async function loadSdk(basePath = '') {
  process.env.__NEXT_ROUTER_BASEPATH = basePath;
  const load = (file) => import(`../dist/esm/${file}?copy=${copies}`);
  copies += 1;
  return { ...(await load('index.js')) };
}

let browser;
beforeEach((t) => {
  browser = { navigations: [], cookies: [], requests: [], signedIn: null };
  t.mock.method(globalThis, 'fetch', async (url, init = {}) => {
    browser.requests.push({ url, method: init.method ?? 'GET', accept: new Headers(init.headers).get('accept') });
    if (init.method === 'POST') browser.signedIn = null;
    return Response.json({ user: browser.signedIn }, { status: browser.signedIn || init.method === 'POST' ? 200 : 401 });
  });
  t.after(() => {
    delete globalThis.window;
    delete globalThis.document;
    delete process.env.__NEXT_ROUTER_BASEPATH;
  });
});

/** Show `children` inside the provider on the page `address`, and return what the page can see. */
async function show(t, address, { props = CAS, user = null, basePath, origin = ORIGIN } = {}, children = () => []) {
  const sdk = await loadSdk(basePath);
  const url = new URL(address, origin);
  browser.signedIn = user;
  globalThis.window = {
    location: {
      origin: url.origin,
      protocol: url.protocol,
      pathname: url.pathname,
      search: url.search,
      get href() {
        return url.href;
      },
      set href(value) {
        browser.navigations.push(new URL(value, url).href);
      },
    },
  };
  globalThis.document = {
    set cookie(value) {
      browser.cookies.push(value);
    },
  };

  let auth;
  const Child = () => {
    auth = sdk.useCasAuth();
    return null;
  };
  let root;
  await renderer.act(async () => {
    root = renderer.create(h(sdk.CasProvider, props, h(Child), ...children(sdk)));
  });
  t.after(() => renderer.act(() => root.unmount()));
  return { root, auth: () => auth, act: (action) => renderer.act(async () => void (await action())) };
}

const remembered = (address, more = '; Secure') =>
  `cas_login_return_to=${encodeURIComponent(address)}; Path=/; Max-Age=600; SameSite=Lax${more}`;

describe('after the login, people return', { skip }, () => {
  const button = (props) => (sdk) => [h(sdk.CasLoginButton, props)];
  const click = async ({ root, act }) => act(() => root.root.findByType('button').props.onClick());

  test('to the page given to login()', async (t) => {
    const page = await show(t, '/about');
    await page.act(() => page.auth().login('/reports?tab=1'));
    assert.deepEqual(browser.cookies, [remembered('/reports?tab=1')]);
    assert.match(browser.navigations[0], /^https:\/\/sso\.example\/sso\/login\?client_id=shop&/);
  });

  test('to the page given to CasLoginButton', async (t) => {
    await click(await show(t, '/about', {}, button({ returnUrl: '/reports' })));
    assert.deepEqual(browser.cookies, [remembered('/reports')]);
  });

  test('to the page that CasProtectedRoute did not show them', async (t) => {
    await show(t, '/private?x=1', {}, (sdk) => [h(sdk.CasProtectedRoute, null, 'content')]);
    assert.deepEqual(browser.cookies, [remembered('/private?x=1')]);
    assert.equal(browser.navigations.length, 1);
  });

  test('to the page for which the middleware sent them to the login page', async (t) => {
    await click(await show(t, '/login?returnUrl=%2Fdashboard%3Ftab%3D1', {}, button()));
    assert.deepEqual(browser.cookies, [remembered('/dashboard?tab=1')]);
  });

  test('not to the page with the button, which can be the login page', async (t) => {
    await click(await show(t, '/login', {}, button()));
    assert.deepEqual(browser.cookies, []);
  });

  test('not to another site that a link to the login page names', async (t) => {
    for (const address of ['https://evil.test/', '//evil.test/', '/\\evil.test/', '/\t/evil.test/', '/\n/evil.test/']) {
      await click(await show(t, `/login?returnUrl=${encodeURIComponent(address)}`, {}, button()));
      assert.deepEqual(browser.cookies, [], address);
    }
  });

  test('not to the event of onClick={login}', async (t) => {
    const page = await show(t, '/about', { props: {} });
    await page.act(() => page.auth().login({ type: 'click' }));
    assert.deepEqual([browser.cookies, browser.navigations], [[], [`${ORIGIN}/login`]]);
  });

  test('also without https in development', async (t) => {
    const page = await show(t, '/', { origin: 'http://localhost:3000' });
    await page.act(() => page.auth().login('/reports'));
    assert.deepEqual(browser.cookies, [remembered('/reports', '')]);
  });

  test('and login pages still get the address as a parameter', async (t) => {
    for (const [props, address, expected] of [
      [{}, '/about?x=1', `${ORIGIN}/login?returnUrl=%2Fabout%3Fx%3D1`],
      [{ loginUrl: 'https://accounts.example/in' }, '/about', 'https://accounts.example/in?returnUrl=%2Fabout'],
      [{ loginUrl: 'https://accounts.example/in' }, '/login?returnUrl=%2Fdashboard', 'https://accounts.example/in?returnUrl=%2Fdashboard'],
    ]) {
      browser.navigations = [];
      await click(await show(t, address, { props }, button()));
      assert.deepEqual(browser.navigations, [expected]);
    }
  });
});

describe('role checks', { skip }, () => {
  const EDITOR = { ...AMIRA, roles: ['editor', 'auditor'] };

  test('CasProtectedRoute shows its content only to people who have all the roles', async (t) => {
    for (const [user, roles, expected] of [
      [EDITOR, ['editor', 'auditor'], 'content'],
      [EDITOR, ['editor', 'admin'], 'refused'],
      [AMIRA, ['admin'], 'refused'], // as One System sends the user
      [AMIRA, undefined, 'content'],
    ]) {
      const { root } = await show(t, '/private', { user }, (sdk) => [
        h(sdk.CasProtectedRoute, { roles, unauthorizedFallback: 'refused' }, 'content'),
      ]);
      assert.equal(root.toJSON(), expected, `${user.roles} for ${roles}`);
    }
    assert.deepEqual(browser.navigations, [], 'nobody is sent to the login page: they are signed in');
  });

  test('CasProtectedRoute shows nothing to people who are not signed in', async (t) => {
    const { root } = await show(t, '/private', {}, (sdk) => [h(sdk.CasProtectedRoute, null, 'content')]);
    assert.doesNotMatch(JSON.stringify(root.toJSON()), /content/);
  });

  test('useCasUser compares with the roles that the app added', async (t) => {
    const ask = async (user) => {
      let answer;
      const Page = (sdk) => () => {
        answer = sdk.useCasUser();
        return null;
      };
      await show(t, '/', { user }, (sdk) => [h(Page(sdk))]);
      return answer;
    };

    const editor = await ask(EDITOR);
    assert.deepEqual(editor.roles, ['editor', 'auditor']);
    assert.deepEqual([editor.hasRole('editor', 'auditor'), editor.hasRole('editor', 'admin')], [true, false]);
    assert.deepEqual([editor.hasAnyRole('admin', 'auditor'), editor.hasAnyRole('admin', 'owner')], [true, false]);

    for (const user of [AMIRA, null]) { // as One System sends the user, and nobody
      const { roles, hasRole, hasAnyRole } = await ask(user);
      assert.deepEqual([roles, hasRole('admin'), hasAnyRole('admin')], [[], false, false]);
    }
  });
});

describe('logout()', { skip }, () => {
  test('ends the session and goes to the start page, also from a page of CasProtectedRoute', async (t) => {
    const page = await show(t, '/private', { user: AMIRA }, (sdk) => [h(sdk.CasProtectedRoute, null, 'content')]);
    assert.equal(page.auth().isAuthenticated, true);

    await page.act(() => page.auth().logout());
    assert.deepEqual(browser.requests.at(-1), { url: '/api/cas/logout', method: 'POST', accept: 'application/json' });
    assert.deepEqual(browser.navigations, [`${ORIGIN}/`], 'and not to the login page');
  });

  test('goes to the start page when the request fails', async (t) => {
    const page = await show(t, '/', { user: AMIRA });
    t.mock.method(globalThis, 'fetch', () => Promise.reject(new TypeError('offline')));
    await page.act(() => page.auth().logout());
    assert.deepEqual(browser.navigations, [`${ORIGIN}/`]);
  });
});

test('the addresses of the app have its basePath', { skip }, async (t) => {
  const page = await show(t, '/base/about', { props: {}, basePath: '/base', user: AMIRA });
  await page.act(() => page.auth().login('/reports'));
  await page.act(() => page.auth().logout());

  assert.deepEqual(browser.requests.map(({ url }) => url), ['/base/api/cas/user', '/base/api/cas/logout']);
  assert.deepEqual(browser.navigations, [`${ORIGIN}/base/login?returnUrl=%2Freports`, `${ORIGIN}/base`]);
});

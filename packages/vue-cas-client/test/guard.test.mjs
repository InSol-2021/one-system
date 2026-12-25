/** createCasAuthGuard() in a real vue-router. */
import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { createApp } from 'vue';
import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab } from './support/tab.mjs';
import { until } from './support/time.mjs';

const CALLBACK = 'https://app.example.com/auth/callback';
const ORDERS = 'https://app.example.com/orders?page=2';

const page = (path, meta) => ({ path, meta, component: { render: () => null } });

/** An app with a guard on its router. */
async function setUp(t, { user, guard, plugin, base, routes = [] } = {}) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas);
  const tab = new Tab();
  if (user) tab.storage.setItem('cas_user', JSON.stringify(user));

  async function open(url) {
    const sdk = await tab.load(url);
    // Not at the top of this file: vue-router looks for a browser when it loads.
    const { createRouter, createWebHistory } = await import('vue-router');

    const app = createApp({ render: () => null });
    app.use(sdk.CasPlugin, {
      serverUrl: cas.url,
      clientId: 'test-client',
      callbackUrl: CALLBACK,
      backendValidateUrl: backend.url,
      ...plugin,
    });

    const router = createRouter({
      history: createWebHistory(base),
      routes: [
        ...routes,
        page('/'),
        page('/auth/callback'),
        page('/orders', { requiresAuth: true }),
        page('/admin', { requiresAuth: true, roles: ['admin', 'editor'] }),
        { ...page('/account', { requiresAuth: true }), children: [page('address')] },
      ],
    });
    router.beforeEach(sdk.createCasAuthGuard(app._context.provides[sdk.CAS_AUTH_KEY], guard));
    app.use(router);
    const auth = app.runWithContext(() => sdk.useCasAuth());

    return {
      auth,
      router,
      /** The page that vue-router shows, or `undefined`. */
      get shown() {
        return router.currentRoute.value.matched.at(-1)?.path;
      },
      /** Wait until the first navigation has ended, with or without a page. */
      ready: () => router.isReady().catch(() => {}),
    };
  }

  return {
    cas,
    backend,
    tab,
    open,
    loginUrl: `${cas.url}/sso/login?client_id=test-client`,
  };
}

describe('createCasAuthGuard()', () => {
  test('lets everybody open a public page', async (t) => {
    const { tab, open } = await setUp(t);
    const app = await open('https://app.example.com/');
    await app.ready();

    assert.equal(app.shown, '/');
    assert.deepEqual(tab.navigations, []);
  });

  test('sends a visitor to the login page, and remembers the requested page', async (t) => {
    const { tab, open, loginUrl } = await setUp(t);
    const app = await open(ORDERS);
    await app.ready();

    assert.equal(app.shown, undefined);
    assert.deepEqual(tab.navigations, [loginUrl]);
    assert.equal(tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });

  test('does the same on the way to another page of the app', async (t) => {
    const { tab, open, loginUrl } = await setUp(t);
    const app = await open('https://app.example.com/');
    await app.ready();

    await app.router.push('/orders?page=2');

    assert.equal(app.shown, '/');
    assert.deepEqual(tab.navigations, [loginUrl]);
    assert.equal(tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });

  test('protects the children of a protected route', async (t) => {
    const { tab, open, loginUrl } = await setUp(t);
    const app = await open('https://app.example.com/account/address');
    await app.ready();

    assert.equal(app.shown, undefined);
    assert.deepEqual(tab.navigations, [loginUrl]);
  });

  test('lets a user open a protected page', async (t) => {
    const { tab, open } = await setUp(t, { user: JANE });
    const app = await open(ORDERS);
    await app.ready();

    assert.equal(app.shown, '/orders');
    assert.deepEqual(tab.navigations, []);
  });

  for (const [name, roles, guard, path, expected] of [
    ['all roles of the route', ['admin', 'editor'], {}, '/admin', '/admin'],
    ['only one role of the route', ['admin'], {}, '/admin', '/'],
    ['no roles', undefined, {}, '/admin', '/'],
    ['the roles of the guard', ['staff'], { roles: ['staff'] }, '/orders', '/orders'],
    ['no roles, although the guard asks for one', undefined, { roles: ['staff'] }, '/orders', '/'],
  ]) {
    test(`leads a user with ${name} from / to ${expected}`, async (t) => {
      const { tab, open } = await setUp(t, { user: { ...JANE, roles }, guard });
      const app = await open('https://app.example.com/');
      await app.ready();

      await app.router.push(path);

      assert.equal(app.shown, expected);
      assert.deepEqual(tab.navigations, []);
    });
  }

  test('only refuses the page with redirectToLogin: false', async (t) => {
    const { tab, open } = await setUp(t, { guard: { redirectToLogin: false } });
    const app = await open(ORDERS);
    await app.ready();

    assert.equal(app.shown, undefined);
    assert.deepEqual(tab.navigations, []);
  });

  test('goes to loginUrl instead, and remembers the requested page', async (t) => {
    const { tab, open } = await setUp(t, { guard: { loginUrl: 'https://cas.example.com/other' } });
    const app = await open(ORDERS);
    await app.ready();

    assert.deepEqual(tab.navigations, ['https://cas.example.com/other']);
    assert.equal(tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });
});

describe('a callback page that is protected itself', () => {
  const routes = [page('/auth/callback', { requiresAuth: true })];

  test('waits for the validation of the token', async (t) => {
    const { cas, tab, open } = await setUp(t, { routes });
    const app = await open(`${CALLBACK}?token=${cas.issueToken()}`);
    await app.ready();

    assert.equal(app.shown, '/auth/callback');
    assert.deepEqual(app.auth.user.value, JANE);
    assert.deepEqual(tab.navigations, []);
  });

  for (const [name, redirect] of [
    ['', []],
    [', also when it redirects to another page', [{ path: '/auth/callback', redirect: '/orders' }]],
  ]) {
    test(`does not ask for the next login after a failed one, because that might never end${name}`, async (t) => {
      const { tab, open, loginUrl } = await setUp(t, { routes: [...redirect, ...routes] });
      const app = await open(`${CALLBACK}?token=header.payload.used`);
      await app.ready();

      assert.match(app.auth.error.value, /401/);
      assert.equal(app.shown, undefined);
      assert.deepEqual(tab.navigations, []);

      await app.router.push('/account');
      assert.deepEqual(tab.navigations, [loginUrl]);
      assert.equal(tab.storage.getItem('cas_return_url'), '/account');
    });
  }

  test('does not ask for the next login below a base path either', async (t) => {
    const { tab, open } = await setUp(t, {
      routes,
      base: '/shop/',
      plugin: { callbackUrl: 'https://app.example.com/shop/auth/callback' },
    });
    const app = await open('https://app.example.com/shop/auth/callback?token=header.payload.used');
    await app.ready();

    assert.match(app.auth.error.value, /401/);
    assert.deepEqual(tab.navigations, []);
  });

  test('does not ask for a login while nobody has handled the token', async (t) => {
    const { cas, tab, open } = await setUp(t, { routes, plugin: { autoHandleCallback: false } });
    const app = await open(`${CALLBACK}?token=${cas.issueToken()}`);
    await app.ready();

    assert.equal(app.shown, undefined);
    assert.deepEqual(tab.navigations, []);
  });
});

describe('a public callback page', () => {
  test('leads to a login again after a failed one, when the person opens a protected page', async (t) => {
    const { tab, open, loginUrl } = await setUp(t);
    const app = await open(`${CALLBACK}?token=header.payload.used`);
    await until(() => app.auth.error.value);
    assert.equal(app.shown, '/auth/callback');

    await app.router.push('/orders');

    assert.deepEqual(tab.navigations, [loginUrl]);
  });

  test('lets the person open a protected page when the token is accepted', async (t) => {
    const { cas, backend, tab, open } = await setUp(t);
    let answer;
    backend.answerWaitsFor = new Promise((resolve) => {
      answer = resolve;
    });
    const app = await open(`${CALLBACK}?token=${cas.issueToken()}`);
    await app.ready();

    const isOpen = app.router.push('/orders');
    await until(() => backend.requests.length > 0);
    answer();
    await isOpen;

    assert.equal(app.shown, '/orders');
    assert.deepEqual(tab.navigations, []);
  });
});

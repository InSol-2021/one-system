/** The plugin, the composable and vue-router together on one page. */
import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { createApp } from 'vue';
import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab } from './support/tab.mjs';
import { until } from './support/time.mjs';

const CALLBACK = 'https://app.example.com/auth/callback';

async function setUp(t, options) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas);
  const tab = new Tab();
  const settings = {
    serverUrl: cas.url,
    clientId: 'test-client',
    callbackUrl: CALLBACK,
    backendValidateUrl: backend.url,
    ...options,
  };
  return { cas, backend, tab, settings };
}

/** Load a page. `createAppRouter()` makes a vue-router for it. */
async function openPage(tab, url) {
  const sdk = await tab.load(url);
  // Not at the top of this file: vue-router looks for a browser when it loads.
  const { createRouter, createWebHashHistory, createWebHistory } = await import('vue-router');

  const createAppRouter = ({ base = '', hash = false } = {}) =>
    createRouter({
      history: hash ? createWebHashHistory(base) : createWebHistory(base),
      routes: [{ path: '/:path(.*)*', component: { render: () => null } }],
    });

  return { sdk, app: createApp({ render: () => null }), createAppRouter };
}

/** Load a page with the plugin, and return what a component there gets. */
async function openWithPlugin({ tab, settings }, url) {
  const { sdk, app } = await openPage(tab, url);
  app.use(sdk.CasPlugin, settings);
  return app.runWithContext(() => sdk.useCasAuth());
}

describe('the plugin and the callback page', () => {
  test('share one validation while it is running', async (t) => {
    const page = await setUp(t);
    const url = `${CALLBACK}?token=${page.cas.issueToken()}`;
    const auth = await openWithPlugin(page, url);
    assert.equal(auth.isLoading.value, true);

    assert.deepEqual(await auth.handleCallback(), JANE);

    assert.deepEqual(auth.user.value, JANE);
    assert.equal(auth.isAuthenticated.value, true);
    assert.equal(auth.error.value, null);
    assert.equal(page.backend.requests.length, 1);
  });

  test('share the result when the callback page opens later', async (t) => {
    const page = await setUp(t);
    const url = `${CALLBACK}?token=${page.cas.issueToken()}`;
    const auth = await openWithPlugin(page, url);
    await until(() => !auth.isLoading.value);
    assert.deepEqual(auth.user.value, JANE);

    assert.deepEqual(await auth.handleCallback(), JANE);

    assert.equal(auth.isAuthenticated.value, true);
    assert.equal(page.backend.requests.length, 1);
  });

  test('share the error when the token is refused', async (t) => {
    const page = await setUp(t);
    const auth = await openWithPlugin(page, `${CALLBACK}?token=header.payload.used`);

    await assert.rejects(auth.handleCallback(), /401/);

    assert.equal(auth.isAuthenticated.value, false);
    assert.match(auth.error.value, /401/);
    assert.equal(page.backend.requests.length, 1);
  });

  test('keep the user who is signed in when the token is refused', async (t) => {
    const page = await setUp(t);
    page.tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const auth = await openWithPlugin(page, `${CALLBACK}?token=header.payload.used`);

    await assert.rejects(auth.handleCallback(), /401/);

    assert.deepEqual(auth.user.value, JANE);
    assert.equal(auth.isAuthenticated.value, true);
    assert.match(auth.error.value, /401/);
  });

  test('keep the user who is signed in after Back or a reload, when there is no token', async (t) => {
    const page = await setUp(t);
    page.tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const auth = await openWithPlugin(page, CALLBACK);

    assert.deepEqual(await auth.handleCallback(), JANE);

    assert.deepEqual(auth.user.value, JANE);
    assert.deepEqual([auth.isAuthenticated.value, auth.isLoading.value, auth.error.value], [true, false, null]);
  });

  test('leave a token parameter of the app itself alone', async (t) => {
    const page = await setUp(t);
    page.tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const url = 'https://app.example.com/reset-password?token=5f2c9a';
    const auth = await openWithPlugin(page, url);

    assert.equal(auth.isLoading.value, false);
    assert.deepEqual(auth.user.value, JANE);
    assert.equal(page.tab.address, url);
    assert.equal(page.backend.requests.length, 0);
  });
});

describe('logout()', () => {
  test('forgets the user before the CAS server answers', async (t) => {
    const page = await setUp(t);
    page.tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const auth = await openWithPlugin(page, 'https://app.example.com/orders');

    const isDone = auth.logout('/bye');

    assert.deepEqual([auth.user.value, auth.isAuthenticated.value], [null, false]);
    assert.deepEqual([auth.isLoading.value, auth.error.value], [false, null]);
    await isDone;
    assert.deepEqual(page.tab.navigations, ['https://app.example.com/bye']);
  });

  for (const [name, issue] of [
    ['accepted', (cas) => cas.issueToken()],
    ['refused', () => 'header.payload.used'],
  ]) {
    test(`is final: a token that is ${name} later changes nothing`, async (t) => {
      const page = await setUp(t);
      let answer;
      page.backend.answerWaitsFor = new Promise((resolve) => {
        answer = resolve;
      });
      const auth = await openWithPlugin(page, `${CALLBACK}?token=${issue(page.cas)}`);

      await auth.logout('/bye');
      answer();
      await until(() => !auth.isLoading.value);

      assert.deepEqual([auth.user.value, auth.isAuthenticated.value, auth.error.value], [null, false, null]);
      assert.deepEqual(page.tab.navigations, ['https://app.example.com/bye']);
    });
  }
});

// Vite's development server puts the SDK's TypeScript into one bundle and loads
// its .vue component, with a second copy of the TypeScript, on its own.
test('the plugin is found by a component from another copy of the SDK', async (t) => {
  const { tab, settings } = await setUp(t);
  const { sdk, app } = await openPage(tab, 'https://app.example.com/');
  const copy = await import('./support/sdk.ts?load=copy');
  assert.notEqual(copy.useCasAuth, sdk.useCasAuth);
  app.use(sdk.CasPlugin, settings);

  const auth = app.runWithContext(() => copy.useCasAuth());

  assert.equal(auth.isAuthenticated.value, false);
});

describe('vue-router, which copies the address when it is created', () => {
  /**
   * The token must be in no address and in no history.state of the tab, and not
   * in the router's own copy, which it saves together with scroll positions.
   */
  function assertForgotten(tab, token, router) {
    const places = JSON.stringify([tab.entries, router.options.history.location], null, 2);
    assert.ok(!places.includes(token), places);
  }

  for (const order of ['router created first', 'router installed first', 'plugin first']) {
    test(`does not bring the token back (${order})`, async (t) => {
      const page = await setUp(t);
      const token = page.cas.issueToken();
      const url = `${CALLBACK}?token=${token}&x=1`;
      const { sdk, app, createAppRouter } = await openPage(page.tab, url);

      const steps = {
        'router created first': ['create', 'plugin', 'router'],
        'router installed first': ['create', 'router', 'plugin'],
        'plugin first': ['plugin', 'create', 'router'],
      };
      let router;
      for (const step of steps[order]) {
        if (step === 'create') router = createAppRouter();
        if (step === 'plugin') app.use(sdk.CasPlugin, page.settings);
        if (step === 'router') app.use(router);
      }

      // A view renders in a microtask after its navigation. It must not see the
      // token in the address bar either.
      const seenByViews = [];
      router.afterEach(() => queueMicrotask(() => seenByViews.push(page.tab.address)));

      await router.isReady();
      assert.equal(page.tab.address, `${CALLBACK}?x=1`);
      assertForgotten(page.tab, token, router);

      const auth = app.runWithContext(() => sdk.useCasAuth());
      assert.deepEqual(await auth.handleCallback(), JANE);
      assertForgotten(page.tab, token, router);

      await router.push('/dashboard');
      assertForgotten(page.tab, token, router);

      await router.replace('/dashboard?tab=2');
      assertForgotten(page.tab, token, router);

      page.tab.back();
      await until(() => router.currentRoute.value.fullPath === '/auth/callback?x=1');
      assertForgotten(page.tab, token, router);
      assert.ok(!seenByViews.join().includes(token), seenByViews.join('\n'));
    });
  }

  test('never shows the token to the app when the plugin is installed first', async (t) => {
    const page = await setUp(t);
    const url = `${CALLBACK}?token=${page.cas.issueToken()}&x=1`;
    const { sdk, app, createAppRouter } = await openPage(page.tab, url);
    const router = createAppRouter();
    app.use(sdk.CasPlugin, page.settings);
    app.use(router);
    await router.isReady();

    assert.equal(router.currentRoute.value.fullPath, '/auth/callback?x=1');
  });

  test('keeps the token for a callback page that handles it without the plugin', async (t) => {
    const page = await setUp(t, { autoHandleCallback: false });
    const token = page.cas.issueToken();
    const { sdk, app, createAppRouter } = await openPage(page.tab, `${CALLBACK}?token=${token}`);
    const router = createAppRouter();
    app.use(sdk.CasPlugin, page.settings);
    app.use(router);
    await router.isReady();
    const auth = app.runWithContext(() => sdk.useCasAuth());
    assert.equal(auth.isLoading.value, false);

    assert.deepEqual(await auth.handleCallback(), JANE);
    assertForgotten(page.tab, token, router);

    await router.push('/dashboard');
    assertForgotten(page.tab, token, router);
  });

  for (const [name, isLate] of [
    ['while the token is validated', false],
    ['after the validation', true],
  ]) {
    test(`does not bring the token back when it is installed ${name}`, async (t) => {
      const page = await setUp(t);
      const token = page.cas.issueToken();
      let answer;
      page.backend.answerWaitsFor = new Promise((resolve) => {
        answer = resolve;
      });
      const { sdk, app, createAppRouter } = await openPage(page.tab, `${CALLBACK}?token=${token}`);
      const router = createAppRouter();
      app.use(sdk.CasPlugin, page.settings);
      const auth = app.runWithContext(() => sdk.useCasAuth());

      if (isLate) {
        answer();
        await until(() => auth.user.value);
      } else {
        await until(() => page.backend.requests.length > 0);
      }
      app.use(router);
      await router.isReady();

      assertForgotten(page.tab, token, router);
      assert.equal(app.config.globalProperties.$router, router);
      answer();
      await until(() => auth.user.value);
    });
  }
});

describe('the address to return to, with vue-router', () => {
  const HISTORIES = {
    'the web history': {
      options: {},
      page: 'https://app.example.com/orders?page=2',
      callback: CALLBACK,
    },
    'the web history with a base': {
      options: { base: '/shop/' },
      page: 'https://app.example.com/shop/orders?page=2',
      callback: 'https://app.example.com/shop/auth/callback',
    },
    'the hash history': {
      options: { hash: true },
      page: 'https://app.example.com/#/orders?page=2',
      callback: 'https://app.example.com/',
    },
  };

  for (const [name, { options, page: address, callback }] of Object.entries(HISTORIES)) {
    /** Load a page of the app. */
    async function open(page, url) {
      const { sdk, app, createAppRouter } = await openPage(page.tab, url);
      app.use(sdk.CasPlugin, { ...page.settings, callbackUrl: callback });
      const router = createAppRouter(options);
      app.use(router);
      return { router, auth: app.runWithContext(() => sdk.useCasAuth()) };
    }

    for (const [moment, isEarly] of [
      ['', false],
      [', also when the login starts before the router is ready', true],
    ]) {
      test(`fits router.replace() with ${name}${moment}`, async (t) => {
        const page = await setUp(t);
        const app = await open(page, address);
        if (isEarly) app.auth.login();
        await app.router.isReady();
        if (!isEarly) app.auth.login();

        const { router, auth } = await open(page, `${callback}?token=${page.cas.issueToken()}`);
        await auth.handleCallback();
        await router.replace(auth.consumeReturnUrl());

        assert.equal(router.currentRoute.value.fullPath, '/orders?page=2');
        assert.equal(page.tab.address, address);
      });
    }

    test(`is never the callback page itself with ${name}`, async (t) => {
      const page = await setUp(t);
      const { router, auth } = await open(page, `${callback}?token=${page.cas.issueToken()}`);
      await auth.handleCallback();
      await router.isReady();
      page.tab.storage.setItem('cas_return_url', router.currentRoute.value.fullPath);

      assert.equal(auth.consumeReturnUrl(), null);
    });
  }

  test('does not hold a token that was refused', async (t) => {
    const page = await setUp(t, { callbackUrl: undefined });
    const { sdk, app, createAppRouter } = await openPage(
      page.tab,
      'https://app.example.com/orders?token=header.payload.used&page=2',
    );
    app.use(createAppRouter());
    app.use(sdk.CasPlugin, page.settings);
    const auth = app.runWithContext(() => sdk.useCasAuth());
    await assert.rejects(auth.handleCallback(), /401/);

    auth.login();

    assert.equal(page.tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });
});

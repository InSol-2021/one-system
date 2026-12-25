/** The SDK on a server that renders the app. There is no window and no user. */
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { createPinia } from 'pinia';
import { createSSRApp, h } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { renderToString } from 'vue/server-renderer';
import './support/modules.mjs';

const sdk = await import('./support/sdk.ts?load=server');

const SETTINGS = {
  serverUrl: 'https://cas.example.com',
  clientId: 'test-client',
  callbackUrl: 'https://app.example.com/auth/callback',
  backendValidateUrl: '/api/auth/validate',
};

function createApp(render = () => null) {
  const app = createSSRApp({ render });
  app.use(sdk.CasPlugin, SETTINGS);
  return app;
}

test('there is no window here', () => {
  assert.equal(typeof window, 'undefined');
});

test('nobody is signed in, and login() does nothing', async () => {
  const app = createApp();
  const store = sdk.useCasStore(createPinia());
  store.init(SETTINGS);

  for (const auth of [app.runWithContext(sdk.useCasAuth), store]) {
    auth.login();
    assert.equal(auth.consumeReturnUrl(), null);
    await assert.rejects(auth.handleCallback(), /No token found/);
  }

  assert.deepEqual([store.user, store.isAuthenticated], [null, false]);
});

test('the router guard lets the server render a page, because only the browser knows the user', async () => {
  const app = createApp();
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/orders',
        component: { render: () => 'orders' },
        meta: { requiresAuth: true, roles: ['admin'] },
      },
    ],
  });
  router.beforeEach(sdk.createCasAuthGuard(app._context.provides[sdk.CAS_AUTH_KEY]));
  app.use(router);

  await router.push('/orders');
  await router.isReady();

  assert.equal(router.currentRoute.value.path, '/orders');
});

for (const [props, expected] of [
  [{ redirect: true }, 'please wait'],
  [{}, 'no access'],
]) {
  test(`<CasProtectedView> shows "${expected}" with ${JSON.stringify(props)}`, async () => {
    const app = createApp(() =>
      h(sdk.CasProtectedView, props, {
        default: () => 'secret',
        fallback: () => 'no access',
        loading: () => 'please wait',
      }),
    );

    const html = await renderToString(app);

    assert.equal(html.replace(/<!--.*?-->/g, ''), expected);
  });
}

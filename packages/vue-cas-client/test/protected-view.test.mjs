/** <CasProtectedView> in a real Vue app. */
import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { h, nextTick } from 'vue';
import { createTextApp } from './support/renderer.mjs';
import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab } from './support/tab.mjs';
import { until } from './support/time.mjs';

const CALLBACK = 'https://app.example.com/auth/callback';
const ORDERS = 'https://app.example.com/orders?page=2';

async function setUp(t, { user, plugin } = {}) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas);
  const tab = new Tab();
  if (user) tab.storage.setItem('cas_user', JSON.stringify(user));

  /** Every name for which the protected content was rendered. */
  const seen = [];
  const settings = {
    serverUrl: cas.url,
    clientId: 'test-client',
    callbackUrl: CALLBACK,
    backendValidateUrl: backend.url,
    ...plugin,
  };

  const view = (sdk, props) => () =>
    h(sdk.CasProtectedView, props, {
      default: () => {
        seen.push(user?.username);
        return 'secret';
      },
      fallback: () => 'no access',
      loading: () => 'please wait',
    });

  return {
    cas,
    backend,
    tab,
    seen,
    loginUrl: `${cas.url}/sso/login?client_id=test-client`,
    /** @param nextPage Where the app has gone before it shows the view. */
    async open(url, props, nextPage) {
      const sdk = await tab.load(url);
      const { app, mount, text } = createTextApp({ render: view(sdk, props) });
      app.use(sdk.CasPlugin, settings);
      const auth = app.runWithContext(() => sdk.useCasAuth());
      if (nextPage) window.history.pushState(null, '', nextPage);
      mount();
      return { auth, text };
    },
  };
}

describe('<CasProtectedView>', () => {
  test('shows its content to a user', async (t) => {
    const { tab, open } = await setUp(t, { user: JANE });
    const { text } = await open(ORDERS, { redirect: true });

    assert.equal(text(), 'secret');
    assert.deepEqual(tab.navigations, []);
  });

  test('shows the fallback to everybody else', async (t) => {
    const { tab, seen, open } = await setUp(t);
    const { text } = await open(ORDERS);

    assert.equal(text(), 'no access');
    assert.deepEqual(seen, []);
    assert.deepEqual(tab.navigations, []);
  });

  for (const [name, roles, expected] of [
    ['all roles', ['admin', 'editor'], 'secret'],
    ['only one of the roles', ['admin'], 'no access'],
    ['no roles', undefined, 'no access'],
  ]) {
    test(`shows "${expected}" to a user with ${name}, and does not ask for a login`, async (t) => {
      const { tab, seen, open } = await setUp(t, { user: { ...JANE, roles } });
      const { text } = await open(ORDERS, { roles: ['admin', 'editor'], redirect: true });

      assert.equal(text(), expected);
      assert.equal(seen.length > 0, expected === 'secret');
      assert.deepEqual(tab.navigations, []);
    });
  }

  test('sends a visitor to the login page with `redirect`, and remembers the page', async (t) => {
    const { tab, seen, open, loginUrl } = await setUp(t);
    const { text } = await open(ORDERS, { redirect: true });

    assert.equal(text(), 'please wait');
    assert.deepEqual(seen, []);
    assert.deepEqual(tab.navigations, [loginUrl]);
    assert.equal(tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });

  for (const [name, nextPage] of [
    ['on the callback page', undefined],
    ['on the next page', ORDERS],
  ]) {
    test(`waits for the validation of a token ${name}`, async (t) => {
      const { cas, tab, open } = await setUp(t);
      const url = `${CALLBACK}?token=${cas.issueToken()}`;
      const { auth, text } = await open(url, { redirect: true }, nextPage);
      assert.equal(text(), 'please wait');

      await until(() => auth.user.value);
      await nextTick();

      assert.equal(text(), 'secret');
      assert.deepEqual(tab.navigations, []);
    });
  }

  test('does not ask for the next login after a failed one, because that might never end', async (t) => {
    const { tab, open } = await setUp(t);
    const { auth, text } = await open(`${CALLBACK}?token=header.payload.used`, { redirect: true });
    await until(() => auth.error.value);
    await nextTick();

    assert.equal(text(), 'no access');
    assert.deepEqual(tab.navigations, []);
  });

  test('does not ask for a login while the callback page still has to handle the token', async (t) => {
    const { cas, tab, open } = await setUp(t, { plugin: { autoHandleCallback: false } });
    await open(`${CALLBACK}?token=${cas.issueToken()}`, { redirect: true });

    assert.deepEqual(tab.navigations, []);
  });

  test('leaves it to logout() where the browser goes', async (t) => {
    const { tab, open } = await setUp(t, { user: JANE });
    const { auth, text } = await open(ORDERS, { redirect: true });

    await auth.logout('/bye');
    await nextTick();

    assert.equal(text(), 'no access');
    assert.deepEqual(tab.navigations, ['https://app.example.com/bye']);
  });
});

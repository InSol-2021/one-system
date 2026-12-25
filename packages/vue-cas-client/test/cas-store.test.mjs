import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { createPinia, setActivePinia, storeToRefs } from 'pinia';
import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab } from './support/tab.mjs';
import { until } from './support/time.mjs';

const CALLBACK = 'https://app.example.com/auth/callback';

async function setUp(t) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas);
  const tab = new Tab();

  return {
    cas,
    backend,
    tab,
    async open(url) {
      const { useCasStore } = await tab.load(url);
      setActivePinia(createPinia());
      const store = useCasStore();
      store.init({
        serverUrl: cas.url,
        clientId: 'test-client',
        callbackUrl: CALLBACK,
        backendValidateUrl: backend.url,
      });
      return store;
    },
  };
}

describe('useCasStore()', () => {
  test('gives the token to the page but not to plugins that save the state', async (t) => {
    const { cas, open } = await setUp(t);
    const token = cas.issueToken();
    const store = await open(`${CALLBACK}?token=${token}`);

    await store.handleCallback();

    assert.equal(store.token, token);
    assert.equal(storeToRefs(store).token.value, token);
    assert.ok(!JSON.stringify(store.$state).includes(token));
  });

  test('stays signed in after a reload', async (t) => {
    const { cas, tab, open } = await setUp(t);
    await (await open(`${CALLBACK}?token=${cas.issueToken()}`)).handleCallback();

    const store = await open(tab.address);

    assert.equal(store.isAuthenticated, true);
    assert.deepEqual(store.user, JANE);
    assert.equal(store.token, null);
  });

  test('sends no token when it logs out', async (t) => {
    const { cas, open } = await setUp(t);
    const token = cas.issueToken();
    const store = await open(`${CALLBACK}?token=${token}`);
    await store.handleCallback();

    await store.logout();

    assert.equal(cas.logouts.length, 1);
    assert.ok(!JSON.stringify(cas.logouts).includes(token));
    assert.equal(store.token, null);
    assert.equal(store.isAuthenticated, false);
  });

  test('keeps the user who is signed in after Back or a reload, when there is no token', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const store = await open(CALLBACK);

    assert.deepEqual(await store.handleCallback(), JANE);

    assert.deepEqual(store.user, JANE);
    assert.deepEqual([store.isAuthenticated, store.isLoading, store.error], [true, false, null]);
  });

  test('keeps the user who is signed in when a token is refused', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const store = await open(`${CALLBACK}?token=header.payload.used`);

    await assert.rejects(store.handleCallback(), /401/);

    assert.deepEqual(store.user, JANE);
    assert.equal(store.isAuthenticated, true);
    assert.match(store.error, /401/);
  });

  test('tells the callback page where to go on', async (t) => {
    const { cas, open } = await setUp(t);
    (await open('https://app.example.com/orders')).login();
    const store = await open(`${CALLBACK}?token=${cas.issueToken()}`);
    await store.handleCallback();

    assert.equal(store.consumeReturnUrl(), '/orders');
    assert.equal(store.consumeReturnUrl(), null);
  });

  test('forgets the user before the CAS server answers when somebody signs out', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_user', JSON.stringify(JANE));
    const store = await open('https://app.example.com/orders');

    const isDone = store.logout('/bye');

    assert.deepEqual([store.user, store.isAuthenticated, store.isLoading], [null, false, false]);
    await isDone;
    assert.deepEqual(tab.navigations, ['https://app.example.com/bye']);
  });

  for (const [name, issue] of [
    ['accepted', (cas) => cas.issueToken()],
    ['refused', () => 'header.payload.used'],
  ]) {
    test(`ignores a token that is ${name} after the sign-out`, async (t) => {
      const { cas, backend, open } = await setUp(t);
      let answer;
      backend.answerWaitsFor = new Promise((resolve) => {
        answer = resolve;
      });
      const store = await open(`${CALLBACK}?token=${issue(cas)}`);
      const signIn = assert.rejects(store.handleCallback());

      await store.logout('/bye');
      answer();
      await signIn;
      await until(() => !store.isLoading);

      assert.deepEqual([store.user, store.isAuthenticated, store.token, store.error], [null, false, null, null]);
    });
  }
});

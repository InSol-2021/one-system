import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab, removeBrowser } from './support/tab.mjs';
import { controlTimeLimits, until } from './support/time.mjs';

const CALLBACK = 'https://app.example.com/auth/callback';

/** Addresses that lead to another site, or that run a script. */
const FOREIGN = [
  'https://evil.test/', '//evil.test/', '/\\evil.test/', '\\\\evil.test', '/\t/evil.test/', '/\n/evil.test/',
  '/.//evil.test/', ' //evil.test/', 'http://app.example.com/', 'https://app.example.com:444/',
  'https://app.example.com@evil.test/', 'javascript:alert(1)', 'data:text/html,x', 'blob:https://app.example.com/x',
];

/** A stub CAS server, a stub backend and an empty tab. */
async function setUp(t, { config, reply } = {}) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas, reply);
  const tab = new Tab();
  const settings = {
    serverUrl: cas.url,
    clientId: 'test-client',
    callbackUrl: CALLBACK,
    backendValidateUrl: backend.url,
    ...config,
  };

  return {
    cas,
    backend,
    tab,
    async open(url) {
      const { CasClient } = await tab.load(url);
      return new CasClient(settings);
    },
    async reload() {
      const { CasClient } = await tab.reload();
      return new CasClient(settings);
    },
    /** Open a page of the app where JANE is signed in. */
    async openSignedIn(url = 'https://app.example.com/orders') {
      tab.storage.setItem('cas_user', JSON.stringify(JANE));
      return this.open(url);
    },
    /** A second client on the page that is open now, as apps create for getToken(). */
    anotherClient: (client) => new client.constructor(settings),
  };
}

describe('what stays in the browser', () => {
  test('the SSO token is not written to sessionStorage', async (t) => {
    const { cas, tab, open } = await setUp(t);
    const token = cas.issueToken();
    const client = await open(`${CALLBACK}?token=${token}`);

    await client.handleCallback();

    assert.deepEqual(tab.storage.dump(), { cas_user: JSON.stringify(JANE) });
  });

  test('getToken() works for every client on the page, and only until a reload', async (t) => {
    const { cas, open, reload, anotherClient } = await setUp(t);
    const token = cas.issueToken();
    const client = await open(`${CALLBACK}?token=${token}`);

    await client.handleCallback();
    assert.equal(client.getToken(), token);
    assert.equal(anotherClient(client).getToken(), token);

    assert.equal((await reload()).getToken(), null);
  });

  test('a reload stays signed in without the token', async (t) => {
    const { cas, open, reload } = await setUp(t);
    await (await open(`${CALLBACK}?token=${cas.issueToken()}`)).handleCallback();

    const client = await reload();

    assert.equal(client.isAuthenticated(), true);
    assert.deepEqual(client.getUser(), JANE);
  });

  test('a token stored by an older version is deleted on load', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_token', 'left.by.v1');
    tab.storage.setItem('cas_user', JSON.stringify(JANE));

    const client = await open('https://app.example.com/');

    assert.equal(tab.storage.getItem('cas_token'), null);
    assert.equal(client.getToken(), null);
    assert.equal(client.isAuthenticated(), true);
  });

  test('persistToken keeps the token across a reload', async (t) => {
    const { cas, open, reload } = await setUp(t, { config: { persistToken: true } });
    const token = cas.issueToken();
    await (await open(`${CALLBACK}?token=${token}`)).handleCallback();

    assert.equal((await reload()).getToken(), token);
  });

  test('persistUser: false keeps the user in memory only', async (t) => {
    const { cas, tab, open, reload, anotherClient } = await setUp(t, {
      config: { persistUser: false },
    });
    tab.storage.setItem('cas_user', JSON.stringify({ ...JANE, username: 'left by v1' }));
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    await client.handleCallback();
    assert.deepEqual(tab.storage.dump(), {});
    assert.deepEqual(client.getUser(), JANE);
    assert.deepEqual(anotherClient(client).getUser(), JANE);

    assert.equal((await reload()).isAuthenticated(), false);
  });

  test('a blocked sessionStorage does not stop the sign-in', async (t) => {
    const { cas, tab, open } = await setUp(t);
    for (const method of ['getItem', 'setItem', 'removeItem']) {
      tab.storage[method] = () => {
        throw new DOMException('The operation is insecure.', 'SecurityError');
      };
    }
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    await client.handleCallback();

    assert.deepEqual(client.getUser(), JANE);
  });

  test('logout forgets the user and the token, and sends no token', async (t) => {
    const { cas, tab, open } = await setUp(t, { config: { persistToken: true } });
    const token = cas.issueToken();
    const client = await open(`${CALLBACK}?token=${token}`);
    await client.handleCallback();

    await client.logout('/bye');

    assert.deepEqual(tab.storage.dump(), {});
    assert.equal(client.getToken(), null);
    assert.equal(client.isAuthenticated(), false);
    assert.deepEqual(tab.navigations, ['https://app.example.com/bye']);
    assert.equal(cas.logouts.length, 1);
    assert.ok(!JSON.stringify(cas.logouts).includes(token));
  });

  test('nothing is remembered while a server renders the app', async (t) => {
    const { cas, open, anotherClient } = await setUp(t);
    const client = await open('https://app.example.com/');
    removeBrowser();

    assert.equal(await client.handleCallback(), null);
    assert.deepEqual(await client.validateTokenViaBackend(cas.issueToken()), JANE);
    assert.equal(anotherClient(client).getUser(), null);
    assert.equal(anotherClient(client).getToken(), null);
  });
});

describe('the reply of the backend', () => {
  const answer = (body, status = 200) => ({ reply: () => ({ status, body }) });

  for (const [name, body] of [
    ['the bare user', JANE],
    ['the envelope of the CAS server', { valid: true, user: JANE, expires_at: '2030-01-01' }],
    ['the user under "user"', { user: JANE }],
  ]) {
    test(`${name} is accepted`, async (t) => {
      const { cas, open } = await setUp(t, answer(body));
      const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

      assert.deepEqual(await client.handleCallback(), JANE);
      assert.deepEqual(client.getUser(), JANE);
    });
  }

  for (const [name, body, status] of [
    ['valid: false', { valid: false, user: JANE }],
    ['valid: "true"', { valid: 'true', user: JANE }],
    ['valid: 1', { valid: 1, user: JANE }],
    ['valid: null', { valid: null, user: JANE }],
    ['valid: false next to a bare user', { valid: false, ...JANE }],
    ['valid: true without a user', { valid: true }],
    ['valid: true with an empty user', { valid: true, user: {} }],
    ['valid: true with a list', { valid: true, user: [JANE] }],
    ['a user without an id', { valid: true, user: { username: 'jane' } }],
    ['a user with the id null', { valid: true, user: { ...JANE, id: null } }],
    ['a user with an empty id', { valid: true, user: { ...JANE, id: '' } }],
    ['a user without a name', { valid: true, user: { id: 7 } }],
    ['a user with an empty name', { valid: true, user: { ...JANE, username: '' } }],
    ['a user with a number as the name', { valid: true, user: { ...JANE, username: 7 } }],
    ['a bare user without an id', { username: 'jane', email: 'jane@example.com' }],
    ['an error with status 200', { error: 'Invalid token' }],
    ['an empty object', {}],
    ['a list', [JANE]],
    ['null', null],
    ['text', '"signed in"'],
    ['a reply that is not JSON', '<h1>Welcome</h1>'],
    ['status 401', { valid: true, user: JANE }, 401],
    ['status 500', { valid: true, user: JANE }, 500],
  ]) {
    test(`${name} is refused`, async (t) => {
      const { cas, tab, open } = await setUp(t, answer(body, status));
      const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

      await assert.rejects(client.handleCallback(), /Token validation failed/);

      assert.equal(client.isAuthenticated(), false);
      assert.equal(client.getToken(), null);
      assert.deepEqual(tab.storage.dump(), {});
    });
  }

  test('an unreachable backend is a failure', async (t) => {
    const { cas, open } = await setUp(t, {
      config: { backendValidateUrl: 'http://127.0.0.1:1/validate' },
    });
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    await assert.rejects(client.handleCallback());

    assert.equal(client.isAuthenticated(), false);
  });

  for (const [name, body, status] of [
    ['a refusal', { error: 'No access for jane@example.com' }, 403],
    ['a reply that is not JSON', 'jane@example.com', 200],
  ]) {
    test(`${name} is not repeated in the error message`, async (t) => {
      const { cas, open } = await setUp(t, answer(body, status));
      const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

      await assert.rejects(client.handleCallback(), (error) => !/jane/.test(error.message));
    });
  }

  test('a whole reply stored as the user by an older version is read as the user', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_user', JSON.stringify({ valid: true, user: JANE }));
    assert.deepEqual((await open('https://app.example.com/')).getUser(), JANE);

    tab.storage.setItem('cas_user', JSON.stringify({ valid: false, error: 'Invalid token' }));
    assert.equal((await open('https://app.example.com/')).isAuthenticated(), false);
  });
});

describe('the token in the address bar', () => {
  test('is gone before the backend is asked', async (t) => {
    const { cas, backend, open } = await setUp(t);
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    await client.handleCallback();

    assert.equal(backend.requests[0].addressBar, CALLBACK);
  });

  test('is gone when the backend refuses it', async (t) => {
    const { tab, open } = await setUp(t);
    const client = await open(`${CALLBACK}?token=header.payload.used`);

    await assert.rejects(client.handleCallback(), /401/);

    assert.equal(tab.address, CALLBACK);
  });

  test('is gone when backendValidateUrl is missing', async (t) => {
    const { cas, tab, open } = await setUp(t, { config: { backendValidateUrl: undefined } });
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    await assert.rejects(client.handleCallback(), /backendValidateUrl is not configured/);

    assert.equal(tab.address, CALLBACK);
  });

  test('is removed alone: other parameters and the hash stay as they were', async (t) => {
    const { cas, tab, open } = await setUp(t);
    const client = await open(
      `${CALLBACK}?next=%2Fa%20b&token=${cas.issueToken()}&my_token=1&flag#part?token=x`,
    );

    await client.handleCallback();

    assert.equal(tab.address, `${CALLBACK}?next=%2Fa%20b&my_token=1&flag#part?token=x`);
  });

  test('is gone when the app reads it and validates it itself', async (t) => {
    const { cas, backend, open } = await setUp(t);
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    const token = client.extractTokenFromUrl();
    assert.deepEqual(await client.validateTokenViaBackend(token), JANE);

    assert.equal(backend.requests[0].addressBar, CALLBACK);
  });

  test('never ends up in the login URL', async (t) => {
    const { cas, open } = await setUp(t, { config: { callbackUrl: undefined } });
    const token = cas.issueToken();
    const client = await open(`${CALLBACK}?token=${token}&x=1`);

    const loginUrl = new URL(client.getLoginUrl());

    assert.equal(loginUrl.searchParams.get('redirect_uri'), `${CALLBACK}?x=1`);
  });

  test('belongs to the app on every page but the callback page', async (t) => {
    const app = await setUp(t);
    const invitation = 'https://app.example.com/invite?token=5f2c9a';
    const client = await app.openSignedIn(invitation);

    assert.deepEqual(await client.handleCallback(), JANE);

    assert.equal(app.tab.address, invitation);
    assert.equal(app.backend.requests.length, 0);
  });

  test('is taken on the callback page also when a hash router was faster', async (t) => {
    const { cas, tab, open } = await setUp(t);
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}#/home`);

    assert.deepEqual(await client.handleCallback(), JANE);

    assert.equal(tab.address, `${CALLBACK}#/home`);
  });

  test('is taken on every page when no callbackUrl is set', async (t) => {
    const { cas, tab, open } = await setUp(t, { config: { callbackUrl: undefined } });
    const client = await open(`https://app.example.com/other?token=${cas.issueToken()}`);

    assert.deepEqual(await client.handleCallback(), JANE);

    assert.equal(tab.address, 'https://app.example.com/other');
  });
});

describe('a token that works only once', () => {
  test('is sent once when two parts of the page handle the callback', async (t) => {
    const { cas, backend, open, anotherClient } = await setUp(t);
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);

    const users = await Promise.all([
      client.handleCallback(),
      anotherClient(client).handleCallback(),
    ]);

    assert.deepEqual(users, [JANE, JANE]);
    assert.equal(backend.requests.length, 1);
  });

  test('is not sent again when a router writes the old address back', async (t) => {
    const { cas, backend, tab, open, anotherClient } = await setUp(t);
    const address = `${CALLBACK}?token=${cas.issueToken()}`;
    const client = await open(address);
    await client.handleCallback();

    window.history.replaceState(null, '', address);

    assert.deepEqual(await anotherClient(client).handleCallback(), JANE);
    assert.equal(backend.requests.length, 1);
    assert.equal(tab.address, CALLBACK);
  });

  test('is not sent again after a refusal, also where it has to stay in the URL', async (t) => {
    const { backend, open } = await setUp(t);
    const client = await open(`${CALLBACK}?token=header.payload.used`);
    window.history.replaceState = () => {
      throw new Error('SecurityError, as in a sandboxed frame');
    };
    await assert.rejects(client.handleCallback(), /401/);

    assert.equal(await client.handleCallback(), null);

    assert.equal(backend.requests.length, 1);
  });

  test('is nothing to wait for on an ordinary page', async (t) => {
    const { backend, open } = await setUp(t);
    const client = await open('https://app.example.com/');

    assert.equal(await client.handleCallback(), null);

    assert.equal(backend.requests.length, 0);
  });
});

describe('a callback page that is opened again', () => {
  test('gives the user who is already signed in, as after Back or a reload', async (t) => {
    const { cas, backend, open, reload } = await setUp(t);
    await (await open(`${CALLBACK}?token=${cas.issueToken()}`)).handleCallback();

    assert.deepEqual(await (await reload()).handleCallback(), JANE);

    assert.equal(backend.requests.length, 1);
  });

  test('keeps the user who is signed in when a token is refused', async (t) => {
    const app = await setUp(t);
    const client = await app.openSignedIn(`${CALLBACK}?token=header.payload.used`);

    await assert.rejects(client.handleCallback(), /401/);

    assert.deepEqual(client.getUser(), JANE);
    assert.deepEqual((await app.reload()).getUser(), JANE);
  });
});

describe('the address to return to', () => {
  /** Ask for a login on `page`, and sign in. The result is what the callback page gets. */
  async function roundTrip(t, page, returnUrl, config) {
    const { cas, tab, open } = await setUp(t, { config });
    tab.storage.setItem('cas_return_url', '/page-of-an-earlier-login');
    tab.base = config?.base ?? '';
    (await open(page)).login(returnUrl);

    tab.base = '';
    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);
    await client.handleCallback();
    return client.consumeReturnUrl();
  }

  test('is the page that asked for the login', async (t) => {
    const page = 'https://app.example.com/orders?page=2&token=own#top';
    assert.equal(await roundTrip(t, page), '/orders?page=2&token=own#top');
  });

  for (const [returnUrl, expected] of [
    ['/dashboard?tab=1#top', '/dashboard?tab=1#top'],
    ['https://app.example.com/dashboard', '/dashboard'],
    ['checkout', '/shop/checkout'],
    ['?page=3', '/shop/list?page=3'],
  ]) {
    test(`can be chosen: ${returnUrl}`, async (t) => {
      assert.equal(await roundTrip(t, 'https://app.example.com/shop/list', returnUrl), expected);
    });
  }

  test('follows the <base> element, as links do', async (t) => {
    const page = 'https://app.example.com/shop/list';
    assert.equal(await roundTrip(t, page, 'checkout', { base: '/shop/en/' }), '/shop/en/checkout');
  });

  test('is the page itself when a click handler passes its event on', async (t) => {
    assert.equal(await roundTrip(t, 'https://app.example.com/orders', { type: 'click' }), '/orders');
  });

  for (const address of FOREIGN) {
    test(`is never on another site: ${JSON.stringify(address)}`, async (t) => {
      assert.equal(await roundTrip(t, 'https://app.example.com/orders', address), null);

      const { tab, open } = await setUp(t);
      tab.storage.setItem('cas_return_url', address);
      assert.equal((await open(CALLBACK)).consumeReturnUrl(), null);
    });
  }

  test('is given to effects that React runs twice in a row, and then deleted', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_return_url', '/orders');
    const client = await open(CALLBACK);

    assert.deepEqual([client.consumeReturnUrl(), client.consumeReturnUrl()], ['/orders', '/orders']);
    assert.deepEqual(tab.storage.dump(), {});

    await Promise.resolve();
    assert.equal(client.consumeReturnUrl(), null);
  });

  test('can be passed on to another login', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_return_url', '/orders');
    const client = await open(CALLBACK);

    client.login(client.consumeReturnUrl());
    await Promise.resolve();

    assert.deepEqual(tab.storage.dump(), { cas_return_url: '/orders' });
  });

  test('survives another try on the callback page', async (t) => {
    const { cas, open } = await setUp(t);
    (await open('https://app.example.com/orders')).login();
    const failed = await open(`${CALLBACK}?token=header.payload.used`);
    await assert.rejects(failed.handleCallback());
    failed.login();

    const client = await open(`${CALLBACK}?token=${cas.issueToken()}`);
    await client.handleCallback();

    assert.equal(client.consumeReturnUrl(), '/orders');
  });

  test('is never the callback page, which would wait for a token for ever', async (t) => {
    assert.equal(await roundTrip(t, CALLBACK, undefined, { callbackUrl: undefined }), null);
    assert.equal(await roundTrip(t, 'https://app.example.com/', `${CALLBACK}?x=1#top`), null);
  });

  test('may differ from the callback page in the hash alone, as with a hash router', async (t) => {
    const { cas, open } = await setUp(t, { config: { callbackUrl: 'https://app.example.com/' } });
    (await open('https://app.example.com/#/orders')).login();
    const failed = await open('https://app.example.com/?token=header.payload.used#/');
    await assert.rejects(failed.handleCallback());
    failed.login();

    const client = await open(`https://app.example.com/?token=${cas.issueToken()}`);
    await client.handleCallback();

    assert.equal(client.consumeReturnUrl(), '/#/orders');
  });

  test('is forgotten when somebody signs out', async (t) => {
    const app = await setUp(t);
    const client = await app.openSignedIn();
    app.tab.storage.setItem('cas_return_url', '/orders');

    await client.logout();

    assert.deepEqual(app.tab.storage.dump(), {});
  });
});

describe('logout()', () => {
  for (const [name, oldBrowser] of [['', false], [', also in browsers without AbortSignal.timeout()', true]]) {
    test(`leaves the page after 10 seconds when the CAS server does not answer${name}`, { timeout: 10_000 }, async (t) => {
      const limits = controlTimeLimits(t, { oldBrowser });
      const app = await setUp(t);
      app.cas.logoutWaitsFor = new Promise(() => {});
      const client = await app.openSignedIn();

      const done = client.logout('/bye');
      assert.equal(client.isAuthenticated(), false);
      assert.deepEqual(app.tab.storage.dump(), {});

      await until(() => app.cas.logouts.length === 1);
      assert.deepEqual(app.tab.navigations, []);
      limits.forEach(({ end }) => end());
      await done;

      assert.deepEqual(app.tab.navigations, ['https://app.example.com/bye']);
      assert.deepEqual(limits.map(({ ms }) => ms), [10_000]);
    });
  }

  test('sends the cookies of the CAS server along', async (t) => {
    const app = await setUp(t);
    const client = await app.openSignedIn();
    const { mock } = t.mock.method(globalThis, 'fetch');

    await client.logout('/bye');

    const [url, { method, credentials }] = mock.calls[0].arguments;
    assert.deepEqual([url, method, credentials], [`${app.cas.url}/api/logout`, 'POST', 'include']);
  });

  test('leaves the page when the CAS server cannot be reached', async (t) => {
    const app = await setUp(t, { config: { serverUrl: 'http://127.0.0.1:1' } });
    await (await app.openSignedIn()).logout('/bye');
    assert.deepEqual(app.tab.navigations, ['https://app.example.com/bye']);
  });

  test('loads the page again when no address is given', async (t) => {
    const app = await setUp(t);
    await (await app.openSignedIn()).logout();
    assert.deepEqual(app.tab.navigations, ['reload']);
  });

  for (const address of FOREIGN) {
    test(`goes to the start page of the app instead of ${JSON.stringify(address)}`, async (t) => {
      const app = await setUp(t);
      await (await app.openSignedIn()).logout(address);
      assert.deepEqual(app.tab.navigations, ['https://app.example.com/']);
    });
  }

  for (const [name, issue] of [
    ['accepted', (cas) => cas.issueToken()],
    ['refused', () => 'header.payload.used'],
  ]) {
    test(`is final: a token that is ${name} later changes nothing`, async (t) => {
      const app = await setUp(t);
      let answer;
      app.backend.answerWaitsFor = new Promise((resolve) => {
        answer = resolve;
      });
      const client = await app.open(`${CALLBACK}?token=${issue(app.cas)}`);
      const user = client.handleCallback();

      await client.logout('/bye');
      answer();

      assert.equal(await user, null);
      assert.equal(client.isAuthenticated(), false);
      assert.equal(client.getToken(), null);
      assert.deepEqual(app.tab.storage.dump(), {});
    });
  }
});

test('a server that renders the app touches no browser and redirects nobody', async (t) => {
  const { tab, open, anotherClient } = await setUp(t);
  const browserClient = await open('https://app.example.com/orders');
  removeBrowser();

  const client = anotherClient(browserClient);
  client.login();

  assert.equal(await client.handleCallback(), null);
  assert.equal(client.isAuthenticated(), false);
  assert.equal(client.consumeReturnUrl(), null);
  assert.equal(client.extractTokenFromUrl(), null);
  assert.match(client.getLoginUrl(), /\/sso\/login\?client_id=test-client/);
  assert.deepEqual([tab.navigations, tab.storage.dump()], [[], {}]);
});

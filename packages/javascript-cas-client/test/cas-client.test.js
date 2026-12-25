const { test, describe, before, after, beforeEach } = require('node:test');
const assert = require('node:assert/strict');

const { openPage, storage } = require('./support/browser.js');
const { startStubServer } = require('./support/stub-server.js');

const AMIRA = { id: 7, username: 'amira', email: 'amira@example.test' };
const TOKEN = 'eyJhbGciOiJIUzI1NiJ9.payload.sig';

let server;
before(async () => { server = await startStubServer(); });
after(() => server.close());
beforeEach(() => {
  server.requests.length = 0;
  server.override = null;
  server.waitFor = {};
});

/** A page of the app with a client on it. `path` starts at the site root. */
function visit(path, { options = {}, ...tab } = {}) {
  const page = openPage(server.url + path, tab);
  page.cas = new page.CasClient({ serverUrl: 'http://cas.test', clientId: 'test-client', ...options });
  return page;
}

const stored = (page) => JSON.stringify([page.sessionStorage.dump(), page.localStorage.dump()]);

/** Where the browser goes, or an empty list when it stays on the page. */
async function navigationsOf(page) {
  for (let i = 0; i < 400 && page.navigations.length === 0; i++) await new Promise((resolve) => setTimeout(resolve, 5));
  return page.navigations;
}

/** Addresses that lead to another site, or that run a script. */
const FOREIGN = [
  'https://evil.test/', '//evil.test/', '/\\evil.test/', '\\\\evil.test', '/\t/evil.test/', '/\n/evil.test/',
  '/.//evil.test/', ' //evil.test/', 'https:evil.test', 'javascript:alert(1)', 'data:text/html,x', 'http://127.0.0.1:1/',
  'blob:null/x',
];

describe('the token in the address bar', () => {
  for (const [name, path, cleaned] of [
    ['alone', `/cas/callback?token=${TOKEN}`, '/cas/callback'],
    ['first', `/cas/callback?token=${TOKEN}&a=1`, '/cas/callback?a=1'],
    ['between others, with a hash', `/cas/callback?a=1&token=${TOKEN}&b=x%20y+z&c#/inbox?x=1`, '/cas/callback?a=1&b=x%20y+z&c#/inbox?x=1'],
    ['twice', `/cas/callback?token=${TOKEN}&a=1&token=second`, '/cas/callback?a=1'],
    ['with an encoded name', `/cas/callback?%74oken=${TOKEN}&mytoken=2`, '/cas/callback?mytoken=2'],
    ['on a path that starts with two slashes', `//cas/callback?token=${TOKEN}`, '//cas/callback'],
  ]) {
    test(`is removed as soon as it is read: ${name}`, () => {
      const page = visit(path, { historyState: { router: 1 } });
      assert.equal(page.cas.extractTokenFromUrl(), TOKEN);
      assert.equal(page.location.href, server.url + cleaned);
      assert.deepEqual(page.history.state, { router: 1 });
    });
  }

  test('is gone before the backend is asked', () => {
    const page = visit(`/cas/callback?token=${TOKEN}`);
    const pending = page.cas.handleCallback();
    assert.equal(page.location.search, '');
    return pending;
  });

  test('stays readable on this page until it is used', async () => {
    const token = server.issue();
    const page = visit(`/cas/callback?token=${token}`);
    assert.equal(page.cas.extractTokenFromUrl(), token);
    assert.equal(page.cas.extractTokenFromUrl(), token);

    assert.deepEqual({ ...(await page.cas.handleCallback()) }, AMIRA);
    assert.equal(page.cas.extractTokenFromUrl(), null);
  });

  test('leaves a URL without a token alone', () => {
    const page = visit('/cas/callback?a=b%20c&#x');
    assert.equal(page.cas.extractTokenFromUrl(), null);
    assert.equal(page.location.href, `${server.url}/cas/callback?a=b%20c&#x`);
  });

  test('does not stop the login when the address cannot be changed', async () => {
    const page = visit(`/cas/callback?token=${server.issue()}`);
    page.history.replaceState = () => { throw new Error('SecurityError'); };
    assert.equal((await page.cas.handleCallback()).username, 'amira');
  });
});

describe('storage', () => {
  test('never contains the token', async () => {
    const token = server.issue();
    const page = visit(`/cas/callback?token=${token}`);
    await page.cas.handleCallback();
    assert.ok(!stored(page).includes(token));
  });

  test('loses a token that an older version left behind, whatever the settings', () => {
    for (const options of [{}, { persistUser: true }, { persistUser: false }]) {
      const old = () => storage({ cas_token: TOKEN, basket: '3' });
      const page = visit('/', { options, sessionStorage: old(), localStorage: old() });
      assert.deepEqual([page.sessionStorage.dump(), page.localStorage.dump()], [{ basket: '3' }, { basket: '3' }]);
    }
  });

  test('keeps the user by default, so a reload stays signed in', async () => {
    const page = visit(`/cas/callback?token=${server.issue()}`);
    await page.cas.handleCallback();
    const reloaded = visit('/dashboard', page);
    assert.deepEqual({ ...reloaded.cas.getUser() }, AMIRA);
  });

  test('stays empty with persistUser: false', async () => {
    const options = { persistUser: false };
    const page = visit(`/cas/callback?token=${server.issue()}`, { options });
    await page.cas.handleCallback();

    assert.deepEqual({ ...page.cas.getUser() }, AMIRA);
    assert.deepEqual(page.sessionStorage.dump(), {});
    assert.equal(visit('/dashboard', { ...page, options }).cas.isAuthenticated(), false);
  });

  test('loses the stored user when persistUser is turned off', () => {
    const sessionStorage = storage({ cas_user: JSON.stringify(AMIRA) });
    const page = visit('/', { options: { persistUser: false }, sessionStorage });
    assert.equal(page.cas.getUser(), null);
    assert.deepEqual(sessionStorage.dump(), {});
  });

  test('is empty after logout', async () => {
    const sessionStorage = storage({ cas_user: JSON.stringify(AMIRA), cas_return_url: '/x', cas_token: TOKEN });
    const page = visit(`/?token=${TOKEN}`, { sessionStorage, options: { serverUrl: server.url } });
    page.cas.extractTokenFromUrl();
    page.cas.logout('/bye');

    assert.deepEqual(sessionStorage.dump(), {});
    assert.equal(page.cas.extractTokenFromUrl(), null);
    assert.equal(page.cas.isAuthenticated(), false);
    assert.deepEqual(await navigationsOf(page), [`${server.url}/bye`]);
  });

  test('that is blocked by the browser does not stop the login', async () => {
    const blocked = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); }, removeItem() { throw new Error('denied'); } };
    const page = visit(`/cas/callback?token=${server.issue()}`, { sessionStorage: blocked, localStorage: blocked });
    assert.equal((await page.cas.handleCallback()).username, 'amira');
    assert.equal(page.cas.consumeReturnUrl(), null);
  });
});

describe('the return URL', () => {
  /** Sign in from `/shop/list` with this return URL; the result is what the callback page gets. */
  function roundTrip(returnUrl) {
    const page = visit('/shop/list?page=2');
    page.cas.login(returnUrl);
    const callback = visit('/cas/callback', page);
    return { url: callback.cas.consumeReturnUrl(), again: callback.cas.consumeReturnUrl(), left: callback.sessionStorage.dump() };
  }

  test('is given back once, unchanged, and then deleted', () => {
    assert.deepEqual(roundTrip('/dashboard?tab=1#top'), { url: '/dashboard?tab=1#top', again: null, left: {} });
  });

  test('may be the full address of a page of the app, as in cas.login(window.location.href)', () => {
    const address = `${server.url}/shop/list?page=2#x`;
    assert.equal(roundTrip(address).url, address);
  });

  for (const [value, expected] of [
    ['checkout', '/shop/checkout'],
    ['../help?q=1#top', '/help?q=1#top'],
    ['?page=3', '/shop/list?page=3'],
    ['#reviews', '/shop/list?page=2#reviews'],
  ]) {
    test(`means the page of the login, not the callback page: ${value}`, () => {
      assert.equal(roundTrip(value).url, expected);
    });
  }

  test('follows the <base> element, as links do', () => {
    const page = visit('/shop/list', { base: '/shop/en/' });
    page.cas.login('checkout');
    assert.equal(visit('/cas/callback', page).cas.consumeReturnUrl(), '/shop/en/checkout');
  });

  for (const value of FOREIGN) {
    test(`is dropped when it leads elsewhere: ${JSON.stringify(value)}`, () => {
      assert.deepEqual(roundTrip(value), { url: null, again: null, left: {} });

      // The same value, stored by an older version or by another script on the page.
      const sessionStorage = storage({ cas_return_url: value });
      assert.equal(visit('/cas/callback', { sessionStorage }).cas.consumeReturnUrl(), null);
      assert.deepEqual(sessionStorage.dump(), {});
    });
  }

  test('of an abandoned login is not used by the next one', () => {
    const page = visit('/');
    page.cas.login('/old');
    page.cas.login();
    assert.equal(visit('/cas/callback', page).cas.consumeReturnUrl(), null);
  });

  test('does not appear in the login URL', () => {
    const page = visit('/');
    page.cas.login('/dashboard');
    assert.deepEqual(page.navigations, ['http://cas.test/sso/login?client_id=test-client']);
  });
});

describe('handleCallback()', () => {
  test('sends the token once when it is called twice, and both calls get the user', async () => {
    const page = visit(`/cas/callback?token=${server.issue()}`);
    const users = await Promise.all([page.cas.handleCallback(), page.cas.handleCallback()]);

    assert.deepEqual(users.map((user) => user && user.username), ['amira', 'amira']);
    assert.equal(server.requests.length, 1);
  });

  test('can be repeated after a failure', async () => {
    const page = visit(`/cas/callback?token=${server.issue()}`);
    server.override = { status: 503, body: {} };
    assert.equal(await page.cas.handleCallback(), null);

    server.override = null;
    assert.equal((await page.cas.handleCallback()).username, 'amira');
  });

  test('without a token gives the user who is already signed in, as after Back or a reload', async () => {
    const page = visit(`/cas/callback?token=${server.issue()}`);
    await page.cas.handleCallback();
    server.requests.length = 0;

    const reloaded = visit('/cas/callback', page);
    assert.deepEqual({ ...(await reloaded.cas.handleCallback()) }, AMIRA);
    assert.deepEqual([server.requests, reloaded.console], [[], []]);
  });

  test('without a token and without a user says so', async () => {
    const page = visit('/cas/callback');
    assert.equal(await page.cas.handleCallback(), null);
    assert.match(page.console.join(), /No token found/);
  });

  test('with a refused token does not sign out the user who is signed in', async () => {
    const page = visit(`/cas/callback?token=${TOKEN}`, { sessionStorage: storage({ cas_user: JSON.stringify(AMIRA) }) });
    assert.equal(await page.cas.handleCallback(), null);
    assert.equal(page.cas.getUser().username, 'amira');
    assert.equal(visit('/', page).cas.getUser().username, 'amira');
  });
});

describe('logout()', () => {
  const signedIn = (tab = {}) => visit('/shop/list', {
    sessionStorage: storage({ cas_user: JSON.stringify(AMIRA) }), options: { serverUrl: server.url }, ...tab,
  });

  for (const [name, tab] of [['', {}], [', also in a browser without AbortSignal.timeout()', { oldBrowser: true }]]) {
    test(`leaves the page after 10 seconds when the CAS server does not answer${name}`, async () => {
      server.waitFor['/api/logout'] = new Promise(() => {});
      const page = signedIn(tab);
      page.cas.logout('/bye');

      assert.equal(page.cas.isAuthenticated(), false);
      assert.deepEqual(await navigationsOf(page), [`${server.url}/bye`]);
      assert.deepEqual(page.timeLimits, [10_000]);
    });
  }

  test('leaves the page when the CAS server cannot be reached', async () => {
    const page = signedIn({ options: { serverUrl: 'http://127.0.0.1:1' } });
    page.cas.logout('/bye');
    assert.deepEqual(await navigationsOf(page), [`${server.url}/bye`]);
  });

  test('sends the cookies of the CAS server along', () => {
    const page = signedIn();
    page.cas.logout();
    assert.deepEqual([page.sent[0].url, page.sent[0].method, page.sent[0].credentials], [`${server.url}/api/logout`, 'POST', 'include']);
  });

  for (const value of [undefined, ...FOREIGN]) {
    test(`goes to the start page of this site instead of ${JSON.stringify(value)}`, async () => {
      const page = signedIn();
      page.cas.logout(value);
      assert.deepEqual(await navigationsOf(page), [`${server.url}/`]);
    });
  }

  test('is final: a validation that ends later signs nobody in', async () => {
    let answer;
    server.waitFor['/api/auth/validate'] = new Promise((resolve) => { answer = resolve; });
    const page = visit(`/cas/callback?token=${server.issue()}`, { options: { serverUrl: server.url } });
    const user = page.cas.handleCallback();
    page.cas.logout();
    answer();

    assert.equal(await user, null);
    assert.equal(page.cas.isAuthenticated(), false);
    assert.deepEqual(page.sessionStorage.dump(), {});
  });
});

describe('the answer of the backend', () => {
  const signIn = async (answer) => {
    server.override = answer;
    const page = visit(`/cas/callback?token=${TOKEN}`);
    return { user: await page.cas.handleCallback(), page };
  };

  for (const [name, body] of [
    ['a user', { user: AMIRA }],
    ['the unchanged CAS answer', { valid: true, user: AMIRA, expires_at: '2030-01-01T00:00:00Z' }],
  ]) {
    test(`signs in with ${name}`, async () => {
      const { user, page } = await signIn({ status: 200, body });
      assert.deepEqual({ ...user }, AMIRA);
      assert.equal(page.cas.isAuthenticated(), true);
    });
  }

  for (const [name, answer] of [
    ['valid is false', { status: 200, body: { valid: false, user: AMIRA } }],
    ['valid is the string "true"', { status: 200, body: { valid: 'true', user: AMIRA } }],
    ['valid is null', { status: 200, body: { valid: null, user: AMIRA } }],
    ['user is missing', { status: 200, body: { valid: true } }],
    ['user is a string', { status: 200, body: { user: 'admin' } }],
    ['user is an array', { status: 200, body: { user: [AMIRA] } }],
    ['the user is empty', { status: 200, body: { valid: true, user: {} } }],
    ['the user has no id', { status: 200, body: { valid: true, user: { username: 'amira' } } }],
    ['the id is null', { status: 200, body: { valid: true, user: { ...AMIRA, id: null } } }],
    ['the id is empty', { status: 200, body: { valid: true, user: { ...AMIRA, id: '' } } }],
    ['the user has no name', { status: 200, body: { valid: true, user: { id: 7 } } }],
    ['the name is empty', { status: 200, body: { valid: true, user: { ...AMIRA, username: '' } } }],
    ['the name is not a text', { status: 200, body: { valid: true, user: { ...AMIRA, username: 7 } } }],
    ['the status is 401', { status: 401, body: { user: AMIRA } }],
    ['the status is 500', { status: 500, body: { user: AMIRA } }],
    ['the body is not JSON', { status: 200, body: `${TOKEN} amira@example.test` }],
    ['the body is null', { status: 200, body: null }],
  ]) {
    test(`does not sign in when ${name}`, async () => {
      const { user, page } = await signIn(answer);
      assert.equal(user, null);
      assert.equal(page.cas.isAuthenticated(), false);
      assert.deepEqual(page.sessionStorage.dump(), {});
      for (const secret of [TOKEN, 'eyJ', 'amira']) assert.ok(!page.console.join('\n').includes(secret), page.console.join('\n'));
    });
  }

  test('is checked again when it comes from the storage', () => {
    for (const value of ['{}', '{"id":7}', '{"username":"amira"}', '"amira"', 'null', '{', '[]']) {
      const page = visit('/', { sessionStorage: storage({ cas_user: value }) });
      assert.equal(page.cas.getUser(), null, value);
      assert.equal(page.cas.isAuthenticated(), false, value);
    }
  });

  test('is always asked for: a used token does not sign in again', async () => {
    const token = server.issue();
    assert.ok(await visit(`/cas/callback?token=${token}`).cas.handleCallback());
    assert.equal(await visit(`/cas/callback?token=${token}`).cas.handleCallback(), null);
    assert.equal(server.requests.length, 2);
  });
});

test('can still be loaded with require()', () => {
  assert.equal(typeof require('..'), 'function');
});

/** The SDK's services, guard, interceptor and callback page in a real Angular. */
import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { angular, startApp } from './support/angular.mjs';
import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab, removeBrowser } from './support/tab.mjs';
import { controlTimeLimits, controlTimers, until } from './support/time.mjs';

const { firstValueFrom, of } = await import('rxjs').catch(() => ({}));
const { common, http, router, sdk } = angular ?? {};
const skip = angular ? false : 'Angular and TypeScript are not installed, see support/angular.mjs';

const START_PAGE = 'https://app.example.com/';
const CALLBACK = 'https://app.example.com/cas/callback';

/** Addresses that lead to another site, or run a script. */
const FOREIGN = ['https://evil.com/', '//evil.com/', '/\\evil.com/', '/.//evil.com/', 'javascript:alert(1)'];

/** A stub CAS server, a stub backend and an empty tab. */
async function setUp(t, { config, reply, routes } = {}) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas, reply);
  const tab = new Tab();
  const settings = {
    serverUrl: cas.url,
    clientId: 'test-client',
    backendValidateUrl: backend.url,
    ...config,
  };

  /** Load a page and start the app on it. */
  function open(url) {
    tab.load(url);
    return startApp({ config: settings, routes });
  }

  return {
    cas,
    backend,
    tab,
    open,
    openSignedIn(url = START_PAGE, user = JANE) {
      tab.storage.setItem('cas_user', JSON.stringify(user));
      return open(url);
    },
    reload() {
      tab.reload();
      return startApp({ config: settings, routes });
    },
  };
}

/** Let the answers of a stub server wait until the test calls the returned function. */
function hold(server, name) {
  let release;
  server[name] = new Promise((resolve) => {
    release = resolve;
  });
  return release;
}

describe('CasClientService', { skip }, () => {
  const signIn = (get) => firstValueFrom(get(sdk.CasClientService).handleCallback());

  test('keeps the user in sessionStorage, but not the token', async (t) => {
    const { cas, tab, open, reload } = await setUp(t);
    const token = cas.issueToken();
    let get = open(`${CALLBACK}?token=${token}`);

    assert.deepEqual(await signIn(get), JANE);
    assert.deepEqual(tab.storage.dump(), { cas_user: JSON.stringify(JANE) });
    assert.equal(get(sdk.CasClientService).getToken(), token);

    get = reload();
    assert.equal(get(sdk.CasClientService).getToken(), null);
    assert.equal(get(sdk.CasClientService).isAuthenticated(), true);
    assert.equal(get(sdk.CasAuthService).isAuthenticated, true);
    assert.deepEqual(get(sdk.CasAuthService).currentUser, JANE);
  });

  test('deletes the token that an older version stored', async (t) => {
    const { tab, open } = await setUp(t);
    tab.storage.setItem('cas_token', 'left.by.v1');
    tab.storage.setItem('cas_user', JSON.stringify(JANE));

    const cas = open(START_PAGE)(sdk.CasClientService);

    assert.equal(tab.storage.getItem('cas_token'), null);
    assert.equal(cas.getToken(), null);
    assert.equal(cas.isAuthenticated(), true);
  });

  test('keeps the token after a reload with persistToken', async (t) => {
    const { cas, open, reload } = await setUp(t, { config: { persistToken: true } });
    const token = cas.issueToken();
    await signIn(open(`${CALLBACK}?token=${token}`));

    assert.equal(reload()(sdk.CasClientService).getToken(), token);
  });

  test('writes nothing to sessionStorage with persistUser: false', async (t) => {
    const { cas, tab, open, reload } = await setUp(t, { config: { persistUser: false } });
    const get = open(`${CALLBACK}?token=${cas.issueToken()}`);

    await signIn(get);

    assert.deepEqual(tab.storage.dump(), {});
    assert.deepEqual(get(sdk.CasClientService).getUser(), JANE);
    assert.equal(reload()(sdk.CasClientService).isAuthenticated(), false);
  });

  test('takes the token out of the URL before it asks the backend', async (t) => {
    const { cas, backend, tab, open } = await setUp(t);
    const get = open(`${CALLBACK}?next=%2Fa%20b&token=${cas.issueToken()}&flag#part`);

    await signIn(get);

    assert.equal(backend.requests[0].addressBar, `${CALLBACK}?next=%2Fa%20b&flag#part`);
    assert.equal(tab.address, `${CALLBACK}?next=%2Fa%20b&flag#part`);
  });

  test('takes the token out of the URL when the app validates it itself', async (t) => {
    const { cas, backend, open } = await setUp(t);
    const client = open(`${CALLBACK}?token=${cas.issueToken()}`)(sdk.CasClientService);

    const token = client.extractTokenFromUrl();
    assert.deepEqual(await firstValueFrom(client.validateTokenViaBackend(token)), JANE);

    assert.equal(backend.requests[0].addressBar, CALLBACK);
  });

  test('works in a sandboxed frame, which may not change its address', async (t) => {
    const { cas, open } = await setUp(t);
    const get = open(`${CALLBACK}?token=${cas.issueToken()}`);
    window.history.replaceState = () => {
      throw new Error('SecurityError, as in a sandboxed frame');
    };

    assert.deepEqual(await signIn(get), JANE);
  });

  for (const [name, answer] of [
    ['valid: "true"', { status: 200, body: { valid: 'true', user: JANE } }],
    ['valid: false next to a bare user', { status: 200, body: { valid: false, ...JANE } }],
    ['an error with status 200', { status: 200, body: { error: 'Invalid token' } }],
    ['status 401', { status: 401, body: { valid: true, user: JANE } }],
    ['a reply that is not JSON', { status: 200, body: '<h1>Welcome</h1>' }],
  ]) {
    test(`refuses ${name}`, async (t) => {
      const { cas, tab, open } = await setUp(t, { reply: () => answer });
      const get = open(`${CALLBACK}?token=${cas.issueToken()}`);

      assert.equal(await signIn(get), null);

      assert.equal(get(sdk.CasClientService).isAuthenticated(), false);
      assert.deepEqual(tab.storage.dump(), {});
      assert.equal(tab.address, CALLBACK);
    });
  }

  test('gives the user who is already signed in when there is no token, as after Back or a reload', async (t) => {
    const { backend, openSignedIn } = await setUp(t);
    const auth = openSignedIn(CALLBACK)(sdk.CasAuthService);

    assert.deepEqual(await firstValueFrom(auth.handleCallback()), JANE);

    assert.deepEqual(auth.currentUser, JANE);
    assert.deepEqual(backend.requests, []);
  });

  test('keeps the user who is signed in when the token is refused', async (t) => {
    const { tab, openSignedIn } = await setUp(t);
    const auth = openSignedIn(`${CALLBACK}?token=header.payload.used`)(sdk.CasAuthService);

    assert.equal(await firstValueFrom(auth.handleCallback()), null);

    assert.deepEqual(auth.currentUser, JANE);
    assert.deepEqual(tab.storage.dump(), { cas_user: JSON.stringify(JANE) });
  });

  test('fails without backendValidateUrl and does not ask the CAS server', async (t) => {
    const requests = [];
    const { tab } = await setUp(t);
    tab.load(`${CALLBACK}?token=header.payload.signature`);
    const get = startApp({
      config: { serverUrl: 'https://cas.example.com', clientId: 'test-client' },
      httpBackend: {
        handle: (request) => {
          requests.push(request.url);
          return of(new http.HttpResponse({ body: { valid: true, user: JANE } }));
        },
      },
    });

    await assert.rejects(signIn(get), /backendValidateUrl/);

    assert.deepEqual(requests, []);
    assert.equal(get(sdk.CasClientService).isAuthenticated(), false);
    assert.equal(tab.address, CALLBACK);
  });

  test('forgets everything at logout', async (t) => {
    const { cas, tab, open } = await setUp(t, { config: { persistToken: true } });
    const client = open(`${CALLBACK}?token=${cas.issueToken()}`)(sdk.CasClientService);
    client.getLoginUrl('/dashboard');
    await firstValueFrom(client.handleCallback());

    client.logout('/bye');

    assert.deepEqual(tab.storage.dump(), {});
    assert.equal(client.getToken(), null);
    assert.equal(client.isAuthenticated(), false);
    assert.deepEqual(tab.navigations, ['https://app.example.com/bye']);
  });

  test('works while a server renders the app', async (t) => {
    const { cas, open } = await setUp(t);
    const get = open(START_PAGE);
    removeBrowser();

    const client = get(sdk.CasClientService);
    client.login('/orders');
    client.logout();
    await client.logoutEverywhere();

    assert.equal(client.getToken(), null);
    assert.equal(client.getUser(), null);
    assert.equal(await signIn(get), null);
    assert.deepEqual(cas.logouts, []);
  });
});

describe('CasAuthService', { skip }, () => {
  test('isAuthenticated$ follows the user, and keeps nobody who has unsubscribed', async (t) => {
    const { cas, open } = await setUp(t);
    const auth = open(`${CALLBACK}?token=${cas.issueToken()}`)(sdk.CasAuthService);
    const values = [];
    const subscription = auth.isAuthenticated$.subscribe((value) => values.push(value));

    await firstValueFrom(auth.handleCallback());
    subscription.unsubscribe();

    assert.deepEqual(values, [false, true]);
    assert.equal(auth.userSubject.observed, false);
  });

  test('isLoading$ is true while the token is validated', async (t) => {
    const { cas, open } = await setUp(t);
    const auth = open(`${CALLBACK}?token=${cas.issueToken()}`)(sdk.CasAuthService);
    const values = [];
    auth.isLoading$.subscribe((value) => values.push(value));

    await firstValueFrom(auth.handleCallback());

    assert.deepEqual(values, [false, true, false]);
  });
});

describe('sign-out', { skip }, () => {
  for (const method of ['logout', 'logoutEverywhere']) {
    for (const [name, address, expected] of [
      ['the address', '/bye?x=1#part', 'https://app.example.com/bye?x=1#part'],
      ['the start page by default', undefined, START_PAGE],
      ...FOREIGN.map((foreign) => [`the start page instead of ${foreign}`, foreign, START_PAGE]),
    ]) {
      test(`${method}() opens ${name}`, async (t) => {
        const { tab, openSignedIn } = await setUp(t);

        await openSignedIn()(sdk.CasAuthService)[method](address);

        assert.deepEqual(tab.navigations, [expected]);
      });
    }

    test(`${method}() tells the app at once that nobody is signed in`, async (t) => {
      const { openSignedIn } = await setUp(t);
      const auth = openSignedIn()(sdk.CasAuthService);
      const users = [];
      auth.user$.subscribe((user) => users.push(user));

      const done = auth[method]('/bye');

      assert.deepEqual(users, [JANE, null]);
      await done;
    });

    for (const [name, issue] of [
      ['accepted', (cas) => cas.issueToken()],
      ['refused', () => 'header.payload.used'],
    ]) {
      test(`${method}() is final: a token that is ${name} later changes nothing`, async (t) => {
        const { cas, backend, tab, open } = await setUp(t);
        const answer = hold(backend, 'answerWaitsFor');
        const get = open(`${CALLBACK}?token=${issue(cas)}`);
        const auth = get(sdk.CasAuthService);
        const user = firstValueFrom(auth.handleCallback());

        await auth[method]('/bye');
        answer();

        assert.equal(await user, null);
        assert.equal(auth.isAuthenticated, false);
        assert.equal(get(sdk.CasClientService).getToken(), null);
        assert.deepEqual(tab.storage.dump(), {});
      });
    }
  }

  test('logout() does not tell One System', async (t) => {
    const { cas, openSignedIn } = await setUp(t);
    const fetch = t.mock.method(globalThis, 'fetch');

    openSignedIn()(sdk.CasAuthService).logout('/bye');

    assert.equal(fetch.mock.callCount(), 0);
    assert.deepEqual(cas.logouts, []);
  });

  for (const [name, oldBrowser] of [['', false], [', also in browsers without AbortSignal.timeout()', true]]) {
    test(`logoutEverywhere() leaves the page after 10 seconds when One System does not answer${name}`, { timeout: 10_000 }, async (t) => {
      const limits = controlTimeLimits(t, { oldBrowser });
      const { cas, tab, openSignedIn } = await setUp(t);
      hold(cas, 'logoutWaitsFor');
      const auth = openSignedIn()(sdk.CasAuthService);

      const done = auth.logoutEverywhere('/bye');
      assert.equal(auth.currentUser, null);
      assert.deepEqual(tab.storage.dump(), {});

      await until(() => cas.logouts.length === 1);
      assert.deepEqual(tab.navigations, []);
      limits.forEach(({ end }) => end());
      await done;

      assert.deepEqual(tab.navigations, ['https://app.example.com/bye']);
      assert.deepEqual(limits.map(({ ms }) => ms), [10_000]);
    });
  }

  test('logoutEverywhere() sends the cookies of One System along', async (t) => {
    const { cas, openSignedIn } = await setUp(t);
    const { mock } = t.mock.method(globalThis, 'fetch');

    await openSignedIn()(sdk.CasAuthService).logoutEverywhere('/bye');

    const [url, { method, credentials }] = mock.calls[0].arguments;
    assert.deepEqual([url, method, credentials], [`${cas.url}/api/logout`, 'POST', 'include']);
  });

  test('logoutEverywhere() leaves the page when One System cannot be reached', async (t) => {
    const { tab, openSignedIn } = await setUp(t, { config: { serverUrl: 'http://127.0.0.1:1' } });

    await openSignedIn()(sdk.CasAuthService).logoutEverywhere('/bye');

    assert.deepEqual(tab.navigations, ['https://app.example.com/bye']);
  });
});

describe('CasAuthGuard', { skip }, () => {
  const canActivate = angular && [sdk.CasAuthGuard];
  const routes = [
    { path: 'orders', canActivate, children: [] },
    { path: 'open-to-every-role', canActivate, data: { roles: [] }, children: [] },
    { path: 'reports', canActivate, data: { roles: ['admin', 'analyst'] }, children: [] },
  ];

  /** Follow a link of the app. The router stays where it is when the guard refuses. */
  async function follow(link, get) {
    const { url } = get(router.Router);
    await get(router.Router).navigateByUrl(link);
    return get(router.Router).url === link ? 'opened' : (assert.equal(get(router.Router).url, url), 'refused');
  }

  test('sends a visitor to the login page, and remembers the page', async (t) => {
    const { cas, tab, open } = await setUp(t, { routes });

    assert.equal(await follow('/orders?page=2', open(START_PAGE)), 'refused');

    assert.equal(tab.navigations.length, 1);
    assert.ok(tab.navigations[0].startsWith(`${cas.url}/sso/login?client_id=test-client&`));
    assert.equal(tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });

  for (const [link, roles, expected] of [
    ['/orders?page=2', undefined, 'opened'],
    ['/open-to-every-role', undefined, 'opened'],
    ['/reports', ['analyst'], 'opened'],
    ['/reports', ['editor'], 'refused'],
    ['/reports', [], 'refused'],
    ['/reports', undefined, 'refused'],
  ]) {
    test(`${link} is ${expected} for a user with roles ${JSON.stringify(roles)}`, async (t) => {
      const { tab, openSignedIn } = await setUp(t, { routes });

      assert.equal(await follow(link, openSignedIn(START_PAGE, { ...JANE, roles })), expected);

      assert.deepEqual(tab.navigations, []);
    });
  }

  test('lets a server render the page, because only the browser knows the user', async (t) => {
    const { tab, open } = await setUp(t, { routes });
    const get = open(START_PAGE);
    get(router.Router);
    removeBrowser();

    assert.equal(await follow('/reports', get), 'opened');

    assert.deepEqual(tab.navigations, []);
    assert.deepEqual(tab.storage.dump(), {});
  });
});

describe('CasTokenInterceptor', { skip }, () => {
  /** The requested URLs that would leave the browser with the token. */
  async function urlsWithToken(t, urls, { interceptUrls, base = '/' } = {}) {
    const { cas, backend, tab } = await setUp(t);
    const token = cas.issueToken();
    tab.base = base;
    tab.load(`${CALLBACK}?token=${token}`);

    const received = [];
    const get = startApp({
      config: { serverUrl: cas.url, clientId: 'test-client', backendValidateUrl: backend.url },
      interceptUrls,
      httpBackend: {
        handle(request) {
          if (request.headers.get('Authorization') === `Bearer ${token}`) {
            received.push(request.url);
          }
          return of(new http.HttpResponse({ body: { valid: true, user: JANE } }));
        },
      },
    });

    await firstValueFrom(get(sdk.CasClientService).handleCallback());
    for (const url of urls) {
      await firstValueFrom(get(http.HttpClient).get(url));
    }
    return received;
  }

  test('sends the token to the app\'s own origin only', async (t) => {
    const own = ['/api/users', 'api/users', 'https://app.example.com/api/users'];
    const foreign = [
      'https://api.example.com/users',
      '//evil.com/users',
      'http://app.example.com/api/users',
      'https://app.example.com:8443/api/users',
    ];

    assert.deepEqual(await urlsWithToken(t, [...own, ...foreign]), own);
  });

  test('sends the token to the listed URLs only', async (t) => {
    const listed = ['/api/users', 'https://backend.example.com/users'];
    const others = [
      '/apiary',
      'https://backend.example.com.evil.com/users',
      'https://backend.example.com@evil.com/users',
      'https://backend.example.com:8443/users',
      'http://backend.example.com/users',
    ];

    assert.deepEqual(
      await urlsWithToken(t, [...listed, ...others], {
        interceptUrls: ['/api', 'https://backend.example.com'],
      }),
      listed,
    );
  });

  test('does not follow a <base> to another host', async (t) => {
    const base = 'https://evil.com/';
    const urls = ['/api/users', 'https://app.example.com/api/users'];

    assert.deepEqual(await urlsWithToken(t, urls, { base }), urls.slice(1));
    assert.deepEqual(await urlsWithToken(t, urls, { base, interceptUrls: ['/api'] }), urls.slice(1));
  });
});

describe('CasCallbackComponent', { skip }, () => {
  const routes = [
    { path: 'members-only', canActivate: [() => false], children: [] },
    { path: '**', children: [] },
  ];

  /** Show the page in an app that `open()` or `openSignedIn()` has started on its address. */
  async function show(get) {
    get(router.Router).initialNavigation();
    await until(() => get(router.Router).navigated);

    const component = new sdk.CasCallbackComponent(get(sdk.CasAuthService), get(router.Router));
    component.ngOnInit();
    return component;
  }

  /** Come back from the CAS server, after `login(returnUrl)`. */
  async function comeBack(t, returnUrl, { prepare, ...options } = {}) {
    const app = await setUp(t, { routes, ...options });
    app.open(START_PAGE)(sdk.CasClientService).getLoginUrl(returnUrl);
    const token = app.cas.issueToken();
    const get = app.open(`${CALLBACK}?token=${token}&x=1`);
    prepare?.(app);
    return { ...app, get, token, component: await show(get) };
  }

  /** Open another page as the user does, and list what the router is asked for after that. */
  async function leave(get, component) {
    const asked = [];
    await get(router.Router).navigateByUrl('/help');
    component.ngOnDestroy();
    get(router.Router).events.subscribe((event) => {
      if (event instanceof router.NavigationStart) asked.push(event.url);
    });
    return asked;
  }

  const refuse = () => ({ status: 401, body: { error: 'Invalid token' } });

  test('goes to the page that asked for the login, and forgets it', async (t) => {
    const { tab, get, token } = await comeBack(t, '/orders?page=2#row-7');
    await until(() => get(router.Router).url.startsWith('/orders'));

    // The callback page is not left behind for Back.
    assert.deepEqual(tab.entries.map(({ url }) => url), [
      START_PAGE,
      'https://app.example.com/orders?page=2#row-7',
    ]);
    assert.equal(tab.storage.getItem('cas_return_url'), null);
    assert.ok(!JSON.stringify(tab.entries).includes(token));
  });

  for (const returnUrl of FOREIGN) {
    test(`goes to the start page instead of ${returnUrl}`, async (t) => {
      const { tab, get } = await comeBack(t, returnUrl);
      await until(() => !get(router.Router).url.startsWith('/cas/callback'));

      assert.equal(tab.address, START_PAGE);
      assert.equal(tab.storage.getItem('cas_return_url'), null);
    });
  }

  test('goes on with the user who is signed in after Back or a reload, when there is no token', async (t) => {
    const { tab, openSignedIn } = await setUp(t, { routes });
    const get = openSignedIn(CALLBACK);
    const component = await show(get);
    await until(() => get(router.Router).url === '/');

    assert.equal(component.error, null);
    assert.equal(get(sdk.CasAuthService).isAuthenticated, true);
    assert.deepEqual(tab.entries.map(({ url }) => url), [START_PAGE]);
  });

  test('goes to /login three seconds after a failure', async (t) => {
    const timers = controlTimers(t, 3000);
    const { tab, get, component } = await comeBack(t, '/orders', { reply: refuse });
    await until(() => component.error);
    assert.equal(tab.address, `${CALLBACK}?x=1`);

    timers.forEach(({ end }) => end());
    await until(() => get(router.Router).url === '/login');

    assert.deepEqual(tab.entries.map(({ url }) => url), [START_PAGE, 'https://app.example.com/login']);
  });

  test('does not send somebody to /login who has left the page', async (t) => {
    const timers = controlTimers(t, 3000);
    const { get, component } = await comeBack(t, '/', { reply: refuse });
    await until(() => component.error);
    const asked = await leave(get, component);

    assert.equal(timers.length, 1);
    timers.forEach(({ end }) => end());
    await new Promise((resolve) => setImmediate(resolve));

    assert.deepEqual(asked, []);
  });

  for (const [name, reply, user] of [
    ['accepted', undefined, JANE],
    ['refused', refuse, null],
  ]) {
    test(`leaves somebody alone who has left the page before the token is ${name}`, async (t) => {
      const timers = controlTimers(t, 3000);
      let answer;
      const { get, component } = await comeBack(t, '/orders', {
        reply,
        prepare: ({ backend }) => {
          answer = hold(backend, 'answerWaitsFor');
        },
      });
      const asked = await leave(get, component);

      answer();
      await until(() => !component.isLoading);
      timers.forEach(({ end }) => end());
      await new Promise((resolve) => setImmediate(resolve));

      assert.deepEqual(get(sdk.CasAuthService).currentUser, user);
      assert.deepEqual(asked, []);
    });
  }

  test('leaves the token to the browser while a server renders the page', async (t) => {
    const timers = controlTimers(t, 3000);
    const { cas, backend, tab, open } = await setUp(t, { routes });
    const url = `${CALLBACK}?token=${cas.issueToken()}`;
    const get = open(url);
    get(router.Router).initialNavigation();
    await until(() => get(router.Router).navigated);
    removeBrowser();

    const component = new sdk.CasCallbackComponent(get(sdk.CasAuthService), get(router.Router));
    component.ngOnInit();
    await new Promise((resolve) => setImmediate(resolve));
    component.ngOnDestroy();

    assert.deepEqual([component.isLoading, component.error], [true, null]);
    assert.equal(tab.address, url);
    assert.deepEqual(backend.requests, []);
    assert.equal(timers.length, 0);
  });

  test('leaves no token in the URL when a guard refuses the next page', async (t) => {
    const cancelled = [];
    const { tab, get, token } = await comeBack(t, '/members-only');
    get(router.Router).events.subscribe((event) => {
      if (event instanceof router.NavigationCancel) cancelled.push(event.url);
    });
    await until(() => cancelled.includes('/members-only'));
    await until(() => tab.address.startsWith(CALLBACK));

    assert.equal(tab.address, `${CALLBACK}?x=1`);
    assert.ok(!JSON.stringify(tab.entries.slice(1)).includes(token));
  });

  // New Angular versions draw a template again when a signal that it reads has
  // changed. computed() notices changes in the same way.
  test('shows its error message also in new Angular versions', async (t) => {
    const { component, backend } = await comeBack(t, '/', { reply: refuse });
    const shown = angular.core.computed(() => [component.isLoading, component.error]);
    assert.deepEqual(shown(), [true, null]);

    await until(() => backend.requests.length > 0 && !component.isLoading);

    assert.deepEqual(shown(), [false, 'Authentication failed. Please try again.']);
  });

  test('says on the console which option is missing', async (t) => {
    const logged = t.mock.method(console, 'error', () => {});
    const { component, token } = await comeBack(t, '/', {
      config: { backendValidateUrl: undefined, serverUrl: 'http://127.0.0.1:1' },
    });
    await until(() => component.error);

    assert.match(component.error, /unexpected error/);
    assert.match(String(logged.mock.calls[0]?.arguments), /backendValidateUrl/);
    assert.ok(!String(logged.mock.calls[0]?.arguments).includes(token));
  });
});

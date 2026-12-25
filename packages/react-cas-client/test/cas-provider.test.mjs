/**
 * <CasProvider> and <CasProtectedRoute> in a real React. The package does not
 * depend on a renderer, so these tests are skipped until you install one:
 *
 *   npm install --no-save react-test-renderer
 */
import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import './support/modules.mjs';
import { JANE, startBackend, startCas } from './support/servers.mjs';
import { Tab } from './support/tab.mjs';
import { until } from './support/time.mjs';

const renderer = await import('react-test-renderer').catch(() => null);
const { StrictMode, createElement: h, useEffect } = await import('react').catch(() => ({}));
const skip = renderer ? false : 'react-test-renderer is not installed';

const CALLBACK = 'https://app.example.com/auth/callback';

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

async function setUp(t) {
  const cas = await startCas(t);
  const backend = await startBackend(t, cas);
  const tab = new Tab();
  const events = [];
  /** Every address a child of the provider could read. */
  const seenByChildren = [];
  let auth;

  const createConfig = () => ({
    serverUrl: cas.url,
    clientId: 'test-client',
    callbackUrl: CALLBACK,
    backendValidateUrl: backend.url,
  });

  /** Open a page of the app, with this user in the sessionStorage. */
  async function open(url, user) {
    if (user) tab.storage.setItem('cas_user', JSON.stringify(user));
    const sdk = await tab.load(url, '../../src/index.ts');

    function Child() {
      auth = sdk.useCasAuth();
      seenByChildren.push(tab.address);
      useEffect(() => {
        seenByChildren.push(tab.address);
      }, []);
      return null;
    }

    const provider = (config, children = h(Child)) =>
      h(sdk.CasProvider, {
        config,
        onAuthSuccess: (user) => events.push(user),
        onAuthError: (message) => events.push(message),
        children,
      });

    return { sdk, provider };
  }

  return {
    cas,
    backend,
    tab,
    events,
    seenByChildren,
    createConfig,
    open,
    get auth() {
      return auth;
    },
  };
}

function render(t, element) {
  let root;
  renderer.act(() => {
    root = renderer.create(element, { unstable_isConcurrent: true });
  });
  t.after(() => renderer.act(() => root.unmount()));
  return root;
}

/** Let React and the stub servers work for a moment. */
async function pause(ms = 50) {
  await renderer.act(() => new Promise((resolve) => setTimeout(resolve, ms)));
}

describe('<CasProvider>', { skip }, () => {
  test('removes the token before a child can read the URL', async (t) => {
    const app = await setUp(t);
    const { provider } = await app.open(`${CALLBACK}?token=${app.cas.issueToken()}`);

    render(t, provider(app.createConfig()));
    await until(() => app.auth.user);

    assert.deepEqual(new Set(app.seenByChildren), new Set([CALLBACK]));
    assert.deepEqual(app.auth.user, JANE);
  });

  test('signs in once in strict mode, where React runs every effect twice', async (t) => {
    const app = await setUp(t);
    const { provider } = await app.open(`${CALLBACK}?token=${app.cas.issueToken()}`);

    render(t, h(StrictMode, null, provider(app.createConfig())));
    await until(() => !app.auth.isLoading);
    await pause();

    assert.deepEqual(app.auth.user, JANE);
    assert.equal(app.auth.isLoading, false);
    assert.deepEqual(app.events, [JANE]);
    assert.equal(app.backend.requests.length, 1);
  });

  test('signs in once when the app passes a new config object on every render', async (t) => {
    const app = await setUp(t);
    const { provider } = await app.open(`${CALLBACK}?token=${app.cas.issueToken()}`);

    const root = render(t, provider(app.createConfig()));
    renderer.act(() => root.update(provider(app.createConfig())));
    await until(() => app.auth.user);
    renderer.act(() => root.update(provider(app.createConfig())));
    await pause();

    assert.deepEqual(app.auth.user, JANE);
    assert.deepEqual(app.events, [JANE]);
    assert.equal(app.backend.requests.length, 1);
  });

  test('does not send a visitor back to the login page while the token is validated', async (t) => {
    const app = await setUp(t);
    const { sdk, provider } = await app.open(`${CALLBACK}?token=${app.cas.issueToken()}`);
    const route = h(sdk.CasProtectedRoute, null, 'secret');

    const root = render(t, h(StrictMode, null, provider(app.createConfig(), route)));
    await until(() => root.toJSON() === 'secret');

    assert.deepEqual(app.tab.navigations, []);
  });

  test('reports a refused token once and does not send it again', async (t) => {
    const app = await setUp(t);
    const { provider } = await app.open(`${CALLBACK}?token=header.payload.used`);

    const root = render(t, provider(app.createConfig()));
    await until(() => app.auth.error);
    renderer.act(() => root.update(provider(app.createConfig())));
    await pause();

    assert.equal(app.auth.user, null);
    assert.equal(app.auth.isLoading, false);
    assert.match(app.auth.error, /401/);
    assert.equal(app.events.length, 1);
    assert.equal(app.backend.requests.length, 1);
  });

  test('keeps the user who is signed in when a token is refused', async (t) => {
    const app = await setUp(t);
    const { provider } = await app.open(`${CALLBACK}?token=header.payload.used`, JANE);

    render(t, provider(app.createConfig()));
    await until(() => app.auth.error);

    assert.deepEqual(app.auth.user, JANE);
    assert.equal(app.auth.isAuthenticated, true);
  });

  test('leaves a token parameter of the app itself alone', async (t) => {
    const app = await setUp(t);
    const invitation = 'https://app.example.com/invite?token=5f2c9a';
    const { provider } = await app.open(invitation, JANE);

    render(t, provider(app.createConfig()));
    await pause();

    assert.deepEqual(app.auth.user, JANE);
    assert.deepEqual([app.auth.error, app.events, app.backend.requests], [null, [], []]);
    assert.equal(app.tab.address, invitation);
  });

  for (const [name, url] of [
    ['any page', 'https://app.example.com/'],
    ['the callback page without a token, as after Back or a reload', CALLBACK],
  ]) {
    test(`restores a session on ${name}, without waiting for anything`, async (t) => {
      const app = await setUp(t);
      const { provider } = await app.open(url, JANE);

      render(t, provider(app.createConfig()));

      assert.deepEqual(app.auth.user, JANE);
      assert.deepEqual([app.auth.isLoading, app.auth.error], [false, null]);
    });
  }

  for (const [name, isLate] of [
    ['that is there from the start', false],
    ['that is loaded after the sign-in', true],
  ]) {
    test(`tells a callback page ${name} where to go on, also in strict mode`, async (t) => {
      const app = await setUp(t);
      app.tab.storage.setItem('cas_return_url', '/orders?page=2');
      const { sdk, provider } = await app.open(`${CALLBACK}?token=${app.cas.issueToken()}`);
      const opened = new Set();

      function CallbackPage() {
        const { isAuthenticated, consumeReturnUrl } = sdk.useCasAuth();
        useEffect(() => {
          if (isAuthenticated) opened.add(consumeReturnUrl() ?? '/dashboard');
        }, [isAuthenticated, consumeReturnUrl]);
        return null;
      }

      const config = app.createConfig();
      const withPage = h(StrictMode, null, provider(config, h(CallbackPage)));
      const root = render(t, isLate ? h(StrictMode, null, provider(config)) : withPage);
      await until(() => app.tab.storage.getItem('cas_user'));
      renderer.act(() => root.update(withPage));
      await until(() => opened.size > 0);

      assert.deepEqual([...opened], ['/orders?page=2']);
      assert.equal(app.tab.storage.getItem('cas_return_url'), null);
    });
  }

  test('forgets the user at once when somebody signs out', async (t) => {
    const app = await setUp(t);
    app.cas.logoutWaitsFor = new Promise(() => {});
    const { provider } = await app.open('https://app.example.com/orders', JANE);
    render(t, provider(app.createConfig()));

    renderer.act(() => void app.auth.logout('/bye'));

    assert.equal(app.auth.user, null);
    assert.equal(app.auth.isAuthenticated, false);
  });

  for (const [name, issue] of [
    ['accepted', (cas) => cas.issueToken()],
    ['refused', () => 'header.payload.used'],
  ]) {
    test(`ignores a token that is ${name} after the sign-out`, async (t) => {
      const app = await setUp(t);
      let answer;
      app.backend.answerWaitsFor = new Promise((resolve) => {
        answer = resolve;
      });
      const { provider } = await app.open(`${CALLBACK}?token=${issue(app.cas)}`);
      render(t, provider(app.createConfig()));

      await renderer.act(() => app.auth.logout('/bye'));
      answer();
      await until(() => !app.auth.isLoading);

      assert.deepEqual([app.auth.user, app.auth.error, app.events], [null, null, []]);
    });
  }
});

describe('<CasProtectedRoute>', { skip }, () => {
  const ORDERS = 'https://app.example.com/orders?page=2';

  /** The page of an app whose content only some people may see. */
  async function openProtected(t, url, { user, props, callbackUrl = CALLBACK } = {}) {
    const app = await setUp(t);
    const { sdk, provider } = await app.open(url, user);
    const seen = [];
    const config = { ...app.createConfig(), callbackUrl };

    function Secret() {
      seen.push(sdk.useCasAuth().user?.username);
      return 'secret';
    }
    /** `key` tells React whether this is the same component as before. */
    const page = (key = 'orders') =>
      provider(config, [
        h(sdk.CasProtectedRoute, { key, fallback: 'please wait', ...props }, h(Secret)),
        h(() => {
          app.current = sdk.useCasAuth();
          return null;
        }, { key: 'auth' }),
      ]);

    return Object.assign(app, { provider, page, seen, config, loginUrl: `${app.cas.url}/sso/login` });
  }

  const loginsIn = (app) => app.tab.navigations.filter((url) => url.startsWith(app.loginUrl));

  test('shows its children to a user', async (t) => {
    const app = await openProtected(t, ORDERS, { user: JANE });
    const root = render(t, app.page());

    assert.equal(root.toJSON(), 'secret');
    assert.deepEqual(app.tab.navigations, []);
  });

  test('sends everybody else to the login page, and remembers the page', async (t) => {
    const app = await openProtected(t, ORDERS);
    const root = render(t, app.page());

    assert.equal(root.toJSON(), 'please wait');
    assert.deepEqual(app.seen, []);
    assert.ok(loginsIn(app).length > 0);
    assert.equal(app.tab.storage.getItem('cas_return_url'), '/orders?page=2');
  });

  for (const [name, roles, unauthorizedComponent, expected] of [
    ['with one of the roles sees the children', ['editor'], 'no access', 'secret'],
    ['without the roles sees unauthorizedComponent', ['guest'], 'no access', 'no access'],
    ['without any role sees unauthorizedComponent', undefined, 'no access', 'no access'],
    ['without the roles sees the fallback when there is nothing else', ['guest'], undefined, 'please wait'],
  ]) {
    test(`a user ${name}, and is not sent to the login page`, async (t) => {
      const app = await openProtected(t, ORDERS, {
        user: { ...JANE, roles },
        props: { roles: ['admin', 'editor'], unauthorizedComponent },
      });
      const root = render(t, app.page());

      assert.equal(root.toJSON(), expected);
      assert.equal(app.seen.length > 0, expected === 'secret');
      assert.deepEqual(app.tab.navigations, []);
    });
  }

  for (const [name, isLate] of [['', false], [', also when it is loaded later', true]]) {
    test(`does not ask for the next login after a failed one, because that might never end${name}`, async (t) => {
      const app = await openProtected(t, `${CALLBACK}?token=header.payload.used`);
      const root = render(t, isLate ? app.provider(app.config) : app.page());
      await until(() => app.events.length > 0);
      renderer.act(() => root.update(app.page()));
      await pause();

      assert.equal(root.toJSON(), 'please wait');
      assert.deepEqual(app.tab.navigations, []);
      assert.match(app.current.error, /401/);
    });
  }

  for (const [callbackUrl, nextPage] of [
    [CALLBACK, '/orders'],
    ['https://app.example.com/', '/#/orders'],
  ]) {
    test(`asks for a login again when the person opens another page after a failure: ${nextPage}`, async (t) => {
      const app = await openProtected(t, `${callbackUrl}?token=header.payload.used`, { callbackUrl });
      const root = render(t, app.page());
      await until(() => app.events.length > 0);

      app.tab.route(`${callbackUrl}?error=1#top`);
      renderer.act(() => root.update(app.page()));
      assert.deepEqual(app.tab.navigations, []);

      app.tab.route(nextPage);
      renderer.act(() => root.update(app.page()));
      assert.ok(loginsIn(app).length > 0);
      assert.equal(app.tab.storage.getItem('cas_return_url'), nextPage);
    });
  }

  test('leaves it to logout() where the browser goes', async (t) => {
    const app = await openProtected(t, ORDERS, { user: JANE });
    const root = render(t, app.page());

    await renderer.act(() => app.current.logout('/bye'));

    assert.equal(root.toJSON(), 'please wait');
    assert.deepEqual(app.tab.navigations, ['https://app.example.com/bye']);
  });

  test('leaves it to logout() also when nobody was signed in yet', async (t) => {
    const app = await openProtected(t, `${CALLBACK}?token=header.payload.used`);
    app.backend.answerWaitsFor = new Promise((resolve) => {
      app.answer = resolve;
    });
    render(t, app.page());

    await renderer.act(() => app.current.logout('/bye'));
    app.answer();
    await until(() => !app.current.isLoading);

    assert.deepEqual(app.tab.navigations, ['https://app.example.com/bye']);
  });

  test('asks for a login on the next page of an app that went on after logout()', async (t) => {
    const app = await openProtected(t, 'https://app.example.com/#/orders', { user: JANE });
    const root = render(t, app.page());
    await renderer.act(() => app.current.logout('#/bye'));
    app.tab.route('/#/bye');
    renderer.act(() => root.update(app.provider(app.config, 'bye')));
    assert.deepEqual(loginsIn(app), []);

    app.tab.route('/#/orders');
    renderer.act(() => root.update(app.page('orders again')));

    assert.ok(loginsIn(app).length > 0);
    assert.equal(app.tab.storage.getItem('cas_return_url'), '/#/orders');
  });
});

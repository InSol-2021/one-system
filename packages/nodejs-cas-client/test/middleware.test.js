'use strict';

const { test, describe, beforeEach, afterEach } = require('node:test');
const assert = require('node:assert/strict');

const CasClient = require('../src/index.js');
const { casAuth, casRole } = require('../src/middleware.js');
const { startStubCas } = require('./support/stub-cas.js');
const { startMiniApp, sessionIdFrom } = require('./support/mini-app.js');
const { captureConsole } = require('./support/helpers.js');

let cas;
let app;
beforeEach(async () => {
  cas = await startStubCas();
});
afterEach(async () => {
  await app?.close();
  await cas.close();
  app = undefined;
});

function client(options = {}) {
  return new CasClient({
    serverUrl: cas.url,
    clientId: cas.clientId,
    clientSecret: cas.clientSecret,
    callbackUrl: 'http://app.test/callback',
    ...options,
  });
}

const showUser = (req, res) => res.json({ user: req.casUser.username });
const bearer = (token) => ({ Authorization: `Bearer ${token}` });

describe('Bearer tokens', () => {
  for (const enableTokenCache of [false, true]) {
    test(`a token of the login callback cannot be replayed (enableTokenCache: ${enableTokenCache})`, async (t) => {
      captureConsole(t);
      const sso = client({ enableTokenCache });
      app = await startMiniApp([casAuth(sso), showUser]);

      // The victim signs in: the callback validates the token once.
      const token = cas.issue();
      assert.equal((await sso.validateToken(token)).username, 'amira');

      // Somebody copies the token out of an access log and sends it.
      const replay = await app.get('/dashboard', bearer(token));
      assert.equal(replay.status, 401);
    });
  }

  test('are validated by the server once, then refused', async (t) => {
    captureConsole(t);
    app = await startMiniApp([casAuth(client()), showUser]);
    const token = cas.issue();

    const first = await app.get('/api/me', bearer(token));
    assert.equal(first.status, 200);
    assert.deepEqual(await first.json(), { user: 'amira' });
    assert.equal((await app.get('/api/me', bearer(token))).status, 401);
    assert.equal(cas.validateCalls().length, 2);
  });

  test('can be repeated when enableTokenCache is on, until logout', async (t) => {
    captureConsole(t);
    const sso = client({ enableTokenCache: true });
    app = await startMiniApp([casAuth(sso), showUser]);
    const token = cas.issue();

    for (let i = 0; i < 3; i++) {
      assert.equal((await app.get('/api/me', bearer(token))).status, 200);
    }
    assert.equal(cas.validateCalls().length, 1);

    await sso.logout(token);
    assert.equal((await app.get('/api/me', bearer(token))).status, 401);
  });

  test('work with a client that only has the public methods, such as a test double', async () => {
    const double = { getUserFromToken: () => null, validateToken: async () => ({ id: 1, username: 'sam' }) };
    app = await startMiniApp([casAuth(double), showUser]);
    assert.deepEqual(await (await app.get('/api/me', bearer('any'))).json(), { user: 'sam' });
  });

  test('work without any session', async () => {
    app = await startMiniApp([casAuth(client()), showUser], { sessions: false });
    assert.equal((await app.get('/api/me', bearer(cas.issue()))).status, 200);
  });
});

describe('the session a Bearer token signs in', () => {
  test('gets a new id and keeps the data that was in it', async () => {
    const visit = (req, res, next) => {
      if (req.url !== '/visit') return next();
      req.session.basket = ['book'];
      return res.json({});
    };
    const showSession = (req, res) => res.json({ user: req.casUser.username, basket: req.session.basket });
    app = await startMiniApp([visit, casAuth(client()), showSession]);

    // An attacker can plant this id in the victim's browser before the login.
    const planted = sessionIdFrom(await app.get('/visit'));
    assert.ok(planted);

    const login = await app.get('/api/me', { ...bearer(cas.issue()), Cookie: `sid=${planted}` });
    assert.deepEqual(await login.json(), { user: 'amira', basket: ['book'] });
    const fresh = sessionIdFrom(login);
    assert.ok(fresh, 'the login must send a new session id');
    assert.notEqual(fresh, planted);

    assert.equal((await app.get('/api/me', { Cookie: `sid=${planted}` })).status, 401);
    assert.equal((await app.get('/api/me', { Cookie: `sid=${fresh}` })).status, 200);
  });

  test('is not created when the session id cannot be changed', async () => {
    app = await startMiniApp([casAuth(client()), showUser]);
    app.store.failRegenerate = true;

    const login = await app.get('/api/me', bearer(cas.issue()));
    assert.equal(login.status, 500);
    assert.equal(app.store.sessions.size, 0);
  });

  test('is still created by session libraries that have no regenerate()', async () => {
    const cookieSession = (req, res, next) => {
      Object.defineProperty(req.session, 'regenerate', { value: undefined });
      next();
    };
    app = await startMiniApp([cookieSession, casAuth(client()), showUser]);
    const login = await app.get('/api/me', bearer(cas.issue()));
    assert.equal(login.status, 200);
    assert.ok(sessionIdFrom(login));
  });

  test('never contains the token', async () => {
    app = await startMiniApp([casAuth(client()), showUser]);
    const token = cas.issue();
    await app.get('/api/me', bearer(token));
    assert.equal(app.store.sessions.size, 1);
    assert.ok(!JSON.stringify([...app.store.sessions]).includes(token));
  });
});

describe('role checks', () => {
  // One System sends no roles. This is how the README tells applications to add them.
  const ROLES = { 7: ['admin'], 8: ['editor', 'auditor'], 9: ['editor'] };
  const addRoles = (req, res, next) => {
    req.casUser = { ...req.casUser, roles: ROLES[req.casUser.id] || [] };
    next();
  };

  const signedIn = (id) => bearer(cas.issue({ id, username: `user${id}`, email: `user${id}@example.test` }));

  let opened;
  const adminPage = (req, res) => {
    opened.push(req.casUser.id);
    res.json({ page: 'admin' });
  };
  beforeEach(() => {
    opened = [];
  });

  test('let a user through who has one of the named roles', async () => {
    const sso = client();
    app = await startMiniApp([casAuth(sso), addRoles, casRole(sso, 'admin', 'auditor'), adminPage]);

    for (const id of [7, 8]) {
      const response = await app.get('/admin', signedIn(id));
      assert.equal(response.status, 200, `user ${id}`);
      assert.deepEqual(await response.json(), { page: 'admin' });
    }
    assert.deepEqual(opened, [7, 8]);
  });

  test('refuse a user who has other roles only, or none', async () => {
    const sso = client();
    app = await startMiniApp([casAuth(sso), addRoles, casRole(sso, 'admin', 'auditor'), adminPage]);

    for (const id of [9, 10]) {
      const response = await app.get('/admin', signedIn(id));
      assert.equal(response.status, 403, `user ${id}`);
      assert.deepEqual(await response.json(), { error: 'Insufficient permissions' });
    }
    assert.deepEqual(opened, []);
  });

  test('refuse a user as One System sends them, without a roles field', async () => {
    const sso = client();
    app = await startMiniApp([casAuth(sso), casRole(sso, 'admin'), adminPage]);

    assert.equal((await app.get('/admin', signedIn(7))).status, 403);
    assert.deepEqual(opened, []);
  });

  test('answer 401 when nobody is signed in', async () => {
    const sso = client();
    app = await startMiniApp([casAuth(sso), addRoles, casRole(sso, 'admin'), adminPage]);
    assert.equal((await app.get('/admin')).status, 401);
    await app.close();

    // casRole() on a route without casAuth(): it cannot know the user, so it lets nobody in.
    app = await startMiniApp([casRole(sso, 'admin'), adminPage]);
    const response = await app.get('/admin', signedIn(7));
    assert.equal(response.status, 401);
    assert.deepEqual(await response.json(), { error: 'Authentication required' });
    assert.deepEqual(opened, []);
  });
});

test('the return URL is encoded in the redirect to the login route', async () => {
  app = await startMiniApp([casAuth(client()), showUser]);
  const response = await app.get('/reports?from=1&to=2#x', { Accept: 'text/html' });
  assert.equal(response.status, 302);
  assert.equal(response.headers.get('location'), '/auth/login?return_url=%2Freports%3Ffrom%3D1%26to%3D2');
});

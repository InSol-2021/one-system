import { test, describe, before, after, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import http from 'node:http';
import { CasClient } from '@cas-system/nextjs-cas-client/server';

import { CLIENT_ID, CLIENT_SECRET, startStubCas } from './support/stub-cas.mjs';
import { captureConsole } from './support/helpers.mjs';

const AMIRA = { id: 7, username: 'amira', email: 'amira@example.test' };

let cas;
before(async () => {
  cas = await startStubCas();
});
after(() => cas.close());
beforeEach(() => {
  cas.requests.length = 0;
  cas.override = null;
});

const client = (serverUrl = cas.url) =>
  new CasClient({ serverUrl, clientId: CLIENT_ID, clientSecret: CLIENT_SECRET });

/** Every method that sends a request, with what it returns when that fails. */
const REQUESTS = {
  validateToken: [(sso) => sso.validateToken('the-token'), null],
  generateToken: [(sso) => sso.generateToken('amira'), null],
  logout: [(sso) => sso.logout(), false],
};

describe('validateToken', () => {
  for (const [reason, user] of Object.entries({
    'there is no user': undefined,
    'the user is null': null,
    'the user is empty': {},
    'the user is an error message': { error: 'not found' },
    'the user is a list': [AMIRA],
    'the user is a string': 'amira',
    'the id is missing': { username: 'amira' },
    'the id is null': { ...AMIRA, id: null },
    'the id is empty': { ...AMIRA, id: '' },
    'the id is an object': { ...AMIRA, id: {} },
    'the id is true': { ...AMIRA, id: true },
    'the username is missing': { id: 7 },
    'the username is null': { ...AMIRA, username: null },
    'the username is empty': { ...AMIRA, username: '' },
    'the username is a number': { ...AMIRA, username: 7 },
  })) {
    test(`returns null when ${reason}`, async () => {
      cas.override = { status: 200, body: { valid: true, user } };
      assert.equal(await client().validateToken('the-token'), null);
    });
  }

  test('returns null when the status is not 200, whatever the body says', async (t) => {
    captureConsole(t);
    for (const status of [201, 203, 401, 500]) {
      cas.override = { status, body: { valid: true, user: AMIRA } };
      assert.equal(await client().validateToken('the-token'), null, String(status));
    }
  });

  test('returns the user with everything the server says about it', async () => {
    for (const user of [AMIRA, { id: '7', username: 'amira.linked', email: 'amira.linked', is_linked: true }]) {
      assert.deepEqual(await client().validateToken(cas.issue(user)), user);
    }
  });
});

describe('a redirect by the CAS server', () => {
  let other;
  let received;
  before(async () => {
    other = http.createServer((request, response) => {
      received.push(request.url);
      response.setHeader('Content-Type', 'application/json');
      response.end(JSON.stringify({ valid: true, user: AMIRA, token: 'a-token' }));
    });
    await new Promise((resolve) => other.listen(0, '127.0.0.1', resolve));
  });
  after(() => other.close());

  for (const [method, [call, failure]] of Object.entries(REQUESTS)) {
    test(`is not followed by ${method}()`, async (t) => {
      const lines = captureConsole(t);
      const origin = `http://127.0.0.1:${other.address().port}`;
      for (const status of [301, 302, 303, 307, 308]) {
        received = [];
        cas.redirect = { status, location: `${origin}/a-path?token=the-token` };
        t.after(() => (cas.redirect = null));
        assert.deepEqual(await call(client()), failure, String(status));
        assert.deepEqual(received, [], `${status} was followed`);
      }

      assert.equal(lines.length, 5);
      for (const line of lines) {
        assert.match(line, /redirect/);
        assert.ok(line.includes(origin), 'names the server that the redirect leads to');
        assert.match(line, /serverUrl.*CAS_SERVER_URL/, 'names the setting');
        for (const secret of ['a-path', 'the-token', CLIENT_SECRET]) assert.ok(!line.includes(secret), secret);
      }
    });
  }

  test('may have no usable address', async (t) => {
    const lines = captureConsole(t);
    t.after(() => (cas.redirect = null));
    for (const location of [undefined, 'http://', '/api/v2/validate-token']) {
      cas.redirect = { status: 302, location };
      assert.equal(await client().validateToken('the-token'), null);
    }
    assert.equal(lines.length, 3);
    assert.ok(lines[2].includes(cas.url), 'an address on the same server');
  });
});

test('no reply is kept in the cache of Next.js 14, which can also keep replies to POST', async (t) => {
  captureConsole(t);
  const { fetch } = globalThis;
  const modes = [];
  t.mock.method(globalThis, 'fetch', (url, options) => {
    modes.push(options.cache);
    return fetch(url, options);
  });
  for (const [call] of Object.values(REQUESTS)) await call(client());
  assert.deepEqual(modes, ['no-store', 'no-store', 'no-store']);
});

describe('a CAS server that does not answer', () => {
  for (const [method, [call, failure]] of Object.entries(REQUESTS)) {
    test(`lets ${method}() wait for 10 seconds at most`, { timeout: 5000 }, async (t) => {
      const lines = captureConsole(t);
      const limits = [];
      const { timeout } = AbortSignal;
      t.mock.method(AbortSignal, 'timeout', (milliseconds) => {
        limits.push(milliseconds);
        return timeout.call(AbortSignal, 50);
      });
      t.after(() => cas.release());
      cas.hold = true;

      assert.deepEqual(await call(client()), failure);
      assert.deepEqual(limits, [10_000]);
      assert.match(lines.join('\n'), /TimeoutError/);
    });
  }
});

test('the role checks compare with the roles that the app added', () => {
  const editor = { ...AMIRA, roles: ['editor', 'auditor'] };

  assert.equal(CasClient.hasRoles(editor, ['editor', 'auditor']), true);
  assert.equal(CasClient.hasRoles(editor, ['editor', 'admin']), false);
  assert.equal(CasClient.hasRoles(AMIRA, ['admin']), false, 'as One System sends the user');

  assert.equal(CasClient.hasAnyRole(editor, ['admin', 'auditor']), true);
  assert.equal(CasClient.hasAnyRole(editor, ['admin', 'owner']), false);
  assert.equal(CasClient.hasAnyRole(AMIRA, ['admin']), false, 'as One System sends the user');
});

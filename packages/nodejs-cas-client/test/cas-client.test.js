'use strict';

const { test, describe, beforeEach, afterEach } = require('node:test');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const https = require('node:https');
const os = require('node:os');
const path = require('node:path');

const CasClient = require('../src/index.js');
const { casAuth } = require('../src/middleware.js');
const { startStubCas } = require('./support/stub-cas.js');
const { captureConsole, travel, until } = require('./support/helpers.js');

let cas;
beforeEach(async () => {
  cas = await startStubCas();
});
afterEach(() => cas.close());

function client(options = {}) {
  return new CasClient({
    serverUrl: cas.url,
    clientId: cas.clientId,
    clientSecret: cas.clientSecret,
    callbackUrl: 'http://app.test/callback',
    ...options,
  });
}

/** Send a Bearer token through casAuth(). Returns the user, or the status of the refusal. */
function authenticate(sso, token) {
  return new Promise((resolve, reject) => {
    const req = { headers: { authorization: `Bearer ${token}` } };
    const res = { status: (code) => ({ json: () => resolve(code) }) };
    casAuth(sso)(req, res, (err) => (err ? reject(err) : resolve(req.casUser)));
  });
}

describe('validateToken', () => {
  for (const enableTokenCache of [false, true]) {
    test(`asks the server every time (enableTokenCache: ${enableTokenCache})`, async (t) => {
      captureConsole(t);
      const sso = client({ enableTokenCache });
      const token = cas.issue();

      assert.equal((await sso.validateToken(token)).username, 'amira');
      assert.equal(await sso.validateToken(token), null, 'a used token must be refused');
      assert.equal(cas.validateCalls().length, 2);
    });
  }

  const user = { id: 7, username: 'amira', email: 'amira@example.test' };
  const refused = {
    'valid is missing': { status: 200, body: { user } },
    'valid is the string "true"': { status: 200, body: { valid: 'true', user } },
    'valid is 1': { status: 200, body: { valid: 1, user } },
    'valid is false': { status: 200, body: { valid: false, user } },
    'user is missing': { status: 200, body: { valid: true } },
    'user is a string': { status: 200, body: { valid: true, user: 'amira' } },
    'user is an array': { status: 200, body: { valid: true, user: ['amira'] } },
    'user is empty': { status: 200, body: { valid: true, user: {} } },
    'user is an error message': { status: 200, body: { valid: true, user: { error: 'x' } } },
    'the id is missing': { status: 200, body: { valid: true, user: { username: 'amira' } } },
    'the id is null': { status: 200, body: { valid: true, user: { ...user, id: null } } },
    'the id is empty': { status: 200, body: { valid: true, user: { ...user, id: '' } } },
    'the id is an object': { status: 200, body: { valid: true, user: { ...user, id: {} } } },
    'the id is true': { status: 200, body: { valid: true, user: { ...user, id: true } } },
    'the username is missing': { status: 200, body: { valid: true, user: { id: 7 } } },
    'the username is null': { status: 200, body: { valid: true, user: { ...user, username: null } } },
    'the username is empty': { status: 200, body: { valid: true, user: { ...user, username: '' } } },
    'the username is a number': { status: 200, body: { valid: true, user: { ...user, username: 7 } } },
    'the status is 201': { status: 201, body: { valid: true, user } },
    'the status is 401': { status: 401, body: { valid: true, user } },
    'the status is 500': { status: 500, body: { valid: true, user } },
    'the body is not JSON': { status: 200, body: '<html>valid</html>' },
    'the body is cut off': { status: 200, body: '{"valid":true,"user":{"id":7' },
    'the body is empty': { status: 200, body: '' },
  };
  for (const [reason, answer] of Object.entries(refused)) {
    test(`fails when ${reason}`, async (t) => {
      captureConsole(t);
      cas.override = answer;
      assert.equal(await client().validateToken(cas.issue()), null);
    });
  }

  test('fails when the server cannot be reached', async (t) => {
    captureConsole(t);
    const sso = client();
    const token = cas.issue();
    await cas.close();
    assert.equal(await sso.validateToken(token), null);
  });

  test('refuses a missing or malformed token without calling the server', async (t) => {
    captureConsole(t);
    const sso = client();
    for (const token of [undefined, null, '', ['a', 'b'], { a: 1 }]) {
      assert.equal(await sso.validateToken(token), null);
    }
    assert.equal(cas.requests.length, 0);
  });
});

describe('token cache', () => {
  for (const enableTokenCache of [undefined, false, 'false', 'true', 1]) {
    test(`is off unless enableTokenCache is true: ${JSON.stringify(enableTokenCache)}`, async () => {
      const sso = client({ enableTokenCache });
      const token = cas.issue();
      assert.equal((await authenticate(sso, token)).username, 'amira');
      assert.equal(sso.getUserFromToken(token), null);
    });
  }

  test('does not learn tokens from validateToken(), which login callbacks use', async () => {
    const sso = client({ enableTokenCache: true });
    const token = cas.issue();
    assert.equal((await sso.validateToken(token)).username, 'amira');
    assert.equal(sso.getUserFromToken(token), null);
  });

  test('keeps the user of a Bearer token, and never the token itself', async () => {
    const sso = client({ enableTokenCache: true });
    const token = cas.issue();
    await authenticate(sso, token);

    assert.equal(sso.getUserFromToken(token).username, 'amira');
    const keys = [...sso._cache.keys()];
    assert.deepEqual(keys, [crypto.createHash('sha256').update(token).digest('hex')]);
  });

  test('forgets a user after an hour, without anybody reading that entry again', async (t) => {
    const sso = client({ enableTokenCache: true });
    const first = cas.issue();
    await authenticate(sso, first);

    travel(t, 60 * 60 * 1000 + 1);
    await authenticate(sso, cas.issue());

    assert.equal(sso._cache.size, 1, 'the expired entry must be gone');
    assert.equal(sso.getUserFromToken(first), null);
  });

  test('logout forgets the token', async () => {
    const sso = client({ enableTokenCache: true });
    const token = cas.issue();
    await authenticate(sso, token);

    assert.equal(await sso.logout(token), true);
    assert.equal(sso.getUserFromToken(token), null);
  });

  test('requests that arrive together share one validation', async () => {
    const sso = client({ enableTokenCache: true });
    const token = cas.issue();
    cas.hold = true;
    const answers = Promise.all(Array.from({ length: 4 }, () => authenticate(sso, token)));
    await until(() => cas.requests.length > 0);
    cas.release();

    assert.deepEqual((await answers).map((user) => user.username), ['amira', 'amira', 'amira', 'amira']);
    assert.equal(cas.validateCalls().length, 1);
  });

  test('a validation that failed is not remembered', async (t) => {
    captureConsole(t);
    const sso = client({ enableTokenCache: true });
    const token = cas.issue();
    cas.override = { status: 500, body: {} };
    assert.equal(await authenticate(sso, token), 401);

    cas.override = null;
    assert.equal((await authenticate(sso, token)).username, 'amira');
  });

  test('a validation that ends after the logout is discarded', async () => {
    const sso = client({ enableTokenCache: true });
    const token = cas.issue();
    cas.hold = true;
    const answers = Promise.all([authenticate(sso, token), authenticate(sso, token)]);
    await until(() => cas.requests.length > 0);

    const logout = sso.logout(token);
    cas.release();
    assert.deepEqual(await answers, [401, 401]);
    assert.equal(sso.getUserFromToken(token), null);
    await logout;
  });
});

/** Every request to the CAS server, with the value it returns when it fails. */
const REQUESTS = {
  validateToken: [(sso) => sso.validateToken(cas.issue()), null],
  generateSSOToken: [(sso) => sso.generateSSOToken('amira'), null],
  logout: [(sso) => sso.logout(), false],
};

describe('a redirect by the CAS server', () => {
  for (const [name, [send, failure]] of Object.entries(REQUESTS)) {
    test(`is not followed by ${name}()`, async (t) => {
      const lines = captureConsole(t);
      const other = await startStubCas();
      t.after(() => other.close());

      for (const status of [301, 302, 303, 307, 308]) {
        cas.redirect = { status, location: `${other.url}/api/validate-token?secret-part` };
        assert.equal(await send(client()), failure, String(status));

        const line = lines.pop();
        assert.match(line, new RegExp(`${status}.*${other.url}[^/].*serverUrl \\(CAS_SERVER_URL\\)`));
        assert.doesNotMatch(line, /secret-part/);
      }
      assert.equal(other.requests.length, 0);
    });
  }

  test('may have no usable address', async (t) => {
    const lines = captureConsole(t);
    for (const location of [undefined, 'http://', '/login']) {
      cas.redirect = { status: 302, location };
      assert.equal(await client().validateToken(cas.issue()), null);
    }
    assert.equal(lines.length, 3);
    assert.ok(lines[2].includes(cas.url), 'an address on the same server');
  });
});

describe('a CAS server that does not answer', () => {
  for (const [name, [send, failure]] of Object.entries(REQUESTS)) {
    test(`does not keep ${name}() waiting`, { timeout: 5000 }, async (t) => {
      captureConsole(t);
      cas.hold = true;
      assert.equal(await send(client({ timeout: 100 })), failure);
    });
  }

  test('has 30 seconds, unless the timeout option says something else', () => {
    for (const timeout of [undefined, null, 0, Number.NaN, 'soon']) {
      assert.equal(client({ timeout }).httpClient.defaults.timeout, 30000, String(timeout));
    }
    assert.equal(client().httpClient.defaults.timeout, 30000);
    assert.equal(client({ timeout: 5000 }).httpClient.defaults.timeout, 5000);
    assert.equal(client({ timeout: '5000' }).httpClient.defaults.timeout, 5000, 'from an environment variable');
  });
});

describe('request signature', () => {
  test('is not sent when no signature secret is configured', async (t) => {
    captureConsole(t);
    const sso = client({ enableSignatureValidation: true });
    await sso.validateToken(cas.issue());
    await sso.generateSSOToken('amira');

    assert.equal(cas.requests.length, 2);
    for (const request of cas.requests) assert.equal(request.headers['x-signature'], undefined);
  });

  test('is made with the configured secret', async () => {
    const sso = client({ enableSignatureValidation: true, signatureSecret: 'shared-signature-secret' });
    await sso.validateToken(cas.issue());

    const { headers, raw } = cas.requests[0];
    const payload = ['POST', '/api/validate-token', raw, headers['x-timestamp'], cas.clientId].join('|');
    const expected = crypto.createHmac('sha256', 'shared-signature-secret').update(payload).digest('hex');
    assert.equal(headers['x-signature'], `sha256=${expected}`);
  });
});

test('failures are logged without tokens, secrets or user data', async (t) => {
  const lines = captureConsole(t);
  const sso = client({ enableTokenCache: true });
  const token = cas.issue();
  await authenticate(sso, token);
  await sso.validateToken(token); // refused: already used

  cas.override = { status: 500, body: { error: `boom ${token} amira@example.test` } };
  await sso.validateToken(token);
  await cas.close();
  await sso.validateToken(token);
  await sso.generateSSOToken('amira');
  await sso.logout(token);

  const output = lines.join('\n');
  assert.match(output, /401/, 'the status code is logged');
  assert.match(output, /500/);
  for (const secret of [token, cas.clientSecret, 'amira']) {
    assert.ok(!output.includes(secret), `the log must not contain ${secret}`);
  }
});

test('verifySsl does not turn certificate checks off', async (t) => {
  captureConsole(t);
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'cas-tls-'));
  t.after(() => fs.rmSync(dir, { recursive: true, force: true }));
  try {
    execFileSync(
      'openssl',
      ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=127.0.0.1',
        '-keyout', path.join(dir, 'key'), '-out', path.join(dir, 'cert')],
      { stdio: 'ignore' },
    );
  } catch {
    return t.skip('openssl is not available');
  }

  let reached = false;
  const server = https.createServer(
    { key: fs.readFileSync(path.join(dir, 'key')), cert: fs.readFileSync(path.join(dir, 'cert')) },
    (req, res) => {
      reached = true;
      res.setHeader('Content-Type', 'application/json');
      res.end(JSON.stringify({ valid: true, user: { id: 1, username: 'mallory' } }));
    },
  );
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  t.after(() => server.close());

  for (const verifySsl of [false, 'false']) {
    const sso = client({ serverUrl: `https://127.0.0.1:${server.address().port}`, verifySsl });
    assert.equal(await sso.validateToken('any-token'), null);
    assert.equal(reached, false, 'the token must not reach a server with an untrusted certificate');
  }
});

test('the role checks compare with the roles that the application added', () => {
  const sso = client();
  const editor = { id: 8, username: 'user8', roles: ['editor', 'auditor'] };
  const plain = { id: 7, username: 'user7' }; // as One System sends them

  assert.equal(sso.userHasRole(editor, 'editor'), true);
  assert.equal(sso.userHasRole(editor, 'admin'), false);
  assert.equal(sso.userHasRole(plain, 'admin'), false);

  assert.equal(sso.userHasAnyRole(editor, ['admin', 'auditor']), true);
  assert.equal(sso.userHasAnyRole(editor, ['admin', 'owner']), false);
  assert.equal(sso.userHasAnyRole(plain, ['admin']), false);

  assert.equal(sso.userHasAllRoles(editor, ['editor', 'auditor']), true);
  assert.equal(sso.userHasAllRoles(editor, ['editor', 'admin']), false);
  assert.equal(sso.userHasAllRoles(plain, ['admin']), false);
});

test('the token cache drops its oldest entry when it is full', () => {
  const TokenCache = require('../src/token-cache.js');
  const cache = new TokenCache({ ttlMs: 60000, maxEntries: 2 });
  cache.set('one', { id: 1 });
  cache.set('two', { id: 2 });
  cache.set('one', { id: 1 }); // renewed, so "two" is now the oldest
  cache.set('three', { id: 3 });

  assert.equal(cache.size, 2);
  assert.equal(cache.get('two'), null);
  assert.deepEqual([cache.get('one'), cache.get('three')], [{ id: 1 }, { id: 3 }]);
});

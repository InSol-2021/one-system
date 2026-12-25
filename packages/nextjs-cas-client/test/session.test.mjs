import { test, describe, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import crypto from 'node:crypto';
import { NextRequest } from 'next/server.js';
import {
  clearCasSession,
  getCasSession,
  getCasSessionFromRequest,
  setCasSession,
  withCasAuth,
} from '@cas-system/nextjs-cas-client/server';

import { captureConsole, cookieJar, legacyCookies, setEnv, travel } from './support/helpers.mjs';

const SECRET = 'a-cookie-secret-with-32-characters';
const TOKEN = 'eyJhbGciOiJIUzI1NiJ9.payload.signature';
const AMIRA = { id: 7, username: 'amira', email: 'amira@example.test' };
const HOUR = 60 * 60 * 1000;

beforeEach((t) => {
  setEnv(t, {
    CAS_COOKIE_SECRET: SECRET,
    CAS_CLIENT_ID: 'shop',
    CAS_CLIENT_SECRET: 'the-client-secret',
    CAS_CALLBACK_URL: undefined,
    NODE_ENV: 'test',
  });
});

async function signIn(user = AMIRA, options) {
  const jar = cookieJar();
  await setCasSession(jar, user, TOKEN, options);
  return jar;
}

const requestWith = (jar) => new NextRequest('http://localhost/', { headers: { cookie: jar.header() } });

describe('the session cookie', () => {
  test('cannot be read by whoever holds it', async () => {
    const jar = await signIn();
    const everything = jar.names().map((name) => jar.value(name)).join('\n');
    const decoded = everything + Buffer.from(everything, 'base64').toString('latin1');
    for (const secret of [TOKEN, 'amira', 'example.test']) {
      assert.ok(!decoded.includes(secret), `the cookie reveals ${secret}`);
    }
  });

  test('does not contain the token: reading it back gives null', async () => {
    const session = await getCasSession(await signIn());
    assert.deepEqual(session.user, AMIRA);
    assert.equal(session.token, null);
  });

  test('keeps the roles that the app added, and is_linked', async () => {
    const user = { ...AMIRA, email: 'amira', is_linked: true, roles: ['admin'] };
    const jar = await signIn(user);
    assert.deepEqual((await getCasSession(jar)).user, user);
    assert.deepEqual((await getCasSessionFromRequest(requestWith(jar))).user, user);
  });

  test('is AES-256-GCM with a key derived by HKDF, not the secret itself', async () => {
    const value = (await signIn()).value('cas_session');
    assert.match(value, /^v2\.[\w-]+$/);

    // Opened here with node:crypto, independently of the SDK's WebCrypto code.
    const bytes = Buffer.from(value.slice(3), 'base64url');
    const label = '@cas-system/nextjs-cas-client session cookie v2 for shop';
    const key = crypto.hkdfSync('sha256', SECRET, '', label, 32);
    const decipher = crypto.createDecipheriv('aes-256-gcm', Buffer.from(key), bytes.subarray(0, 12));
    decipher.setAuthTag(bytes.subarray(-16));
    const plain = Buffer.concat([decipher.update(bytes.subarray(12, -16)), decipher.final()]);

    const { user, createdAt, expiresAt, ...rest } = JSON.parse(plain);
    assert.deepEqual(user, AMIRA);
    assert.equal(expiresAt - createdAt, 8 * HOUR);
    assert.deepEqual(rest, {}, 'only the user and two timestamps are stored');
  });

  test('uses a fresh nonce every time', async () => {
    const [one, two] = [await signIn(), await signIn()].map((jar) => jar.value('cas_session'));
    assert.notEqual(one.slice(0, 19), two.slice(0, 19));
  });

  test('works for names in any script, wherever it is read', async () => {
    const user = { id: 8, username: 'Łukasz 山田 🙂', email: 'łukasz@example.test' };
    const jar = await signIn(user);

    assert.deepEqual((await getCasSession(jar)).user, user);
    assert.deepEqual((await getCasSessionFromRequest(requestWith(jar))).user, user);
    const handler = withCasAuth((request, context, signedIn) => Response.json(signedIn));
    assert.deepEqual(await (await handler(requestWith(jar))).json(), user);
  });

  test('is refused after any change to it', async () => {
    const value = (await signIn()).value('cas_session');
    for (let i = 3; i < value.length; i++) {
      const changed = value.slice(0, i) + (value[i] === 'A' ? 'B' : 'A') + value.slice(i + 1);
      // The last character can carry unused bits, so a change there may decode to the same bytes.
      if (Buffer.from(changed.slice(3), 'base64url').equals(Buffer.from(value.slice(3), 'base64url'))) continue;
      assert.equal(await getCasSession(cookieJar({ cas_session: changed })), null, `position ${i}`);
    }
  });

  test('is refused when it was made with another secret', async (t) => {
    const jar = await signIn();
    setEnv(t, { CAS_COOKIE_SECRET: 'another-secret-with-32-characters' });
    assert.equal(await getCasSession(jar), null);
  });

  test('is refused by another app that has the same cookie secret', async (t) => {
    const jar = await signIn();
    for (const id of ['payroll', undefined]) {
      setEnv(t, { CAS_CLIENT_ID: id });
      assert.equal(await getCasSession(jar), null, String(id));
      assert.equal(await getCasSessionFromRequest(requestWith(jar)), null, String(id));
    }
    setEnv(t, { CAS_CLIENT_ID: 'shop' });
    assert.ok(await getCasSession(jar));
  });

  test('needs a secret that nobody can guess: a short one is reported, once', async (t) => {
    const lines = captureConsole(t);
    await signIn();
    assert.deepEqual(lines, []);

    setEnv(t, { CAS_COOKIE_SECRET: 'thirty-one-characters-are-short' });
    assert.ok(await getCasSession(await signIn()), 'sessions still work');
    assert.equal(lines.length, 1);
    assert.match(lines[0], /CAS_COOKIE_SECRET.*32 characters/);
    assert.ok(!lines[0].includes('thirty-one'));
  });

  test('uses the client secret when there is no cookie secret, and refuses to work with neither', async (t) => {
    setEnv(t, { CAS_COOKIE_SECRET: undefined });
    assert.ok(await getCasSession(await signIn()));

    setEnv(t, { CAS_COOKIE_SECRET: undefined, CAS_CLIENT_SECRET: undefined });
    await assert.rejects(signIn(), /CAS_COOKIE_SECRET/);
  });
});

describe('the session lifetime', () => {
  const readers = {
    getCasSession: async (jar) => (await getCasSession(jar)) !== null,
    getCasSessionFromRequest: async (jar) => (await getCasSessionFromRequest(requestWith(jar))) !== null,
    withCasAuth: async (jar) => (await withCasAuth(() => new Response())(requestWith(jar))).status === 200,
  };
  for (const [name, isSignedIn] of Object.entries(readers)) {
    test(`ends after 8 hours even if the browser keeps the cookie (${name})`, async (t) => {
      const jar = await signIn();
      assert.equal(jar.options('cas_session').maxAge, 8 * 3600);

      travel(t, 8 * HOUR - 5000);
      assert.equal(await isSignedIn(jar), true);
      t.mock.restoreAll();
      travel(t, 8 * HOUR + 1);
      assert.equal(await isSignedIn(jar), false);
    });
  }

  test('can be changed with maxAge', async (t) => {
    const jar = await signIn(AMIRA, { maxAge: 60 });
    assert.equal(jar.options('cas_session').maxAge, 60);
    assert.ok(await getCasSession(jar));
    travel(t, 60 * 1000 + 1);
    assert.equal(await getCasSession(jar), null);
  });

  test('must be a positive number of seconds', async () => {
    for (const maxAge of [0, -1, 0.5, NaN, Infinity, '3600']) {
      await assert.rejects(signIn(AMIRA, { maxAge }), /maxAge/, String(maxAge));
    }
  });
});

describe('the Secure flag', () => {
  const secure = async (t, env) => {
    setEnv(t, env);
    return (await signIn()).options('cas_session').secure;
  };
  test('is always set in production', async (t) => {
    assert.equal(await secure(t, { NODE_ENV: 'production', CAS_CALLBACK_URL: 'http://localhost:3000/cb' }), true);
  });
  test('is set when the configured app URL is https', async (t) => {
    assert.equal(await secure(t, { NODE_ENV: 'development', CAS_CALLBACK_URL: 'https://app.test/cb' }), true);
  });
  test('is left out on plain http in development, so localhost works in every browser', async (t) => {
    assert.equal(await secure(t, { NODE_ENV: 'development', CAS_CALLBACK_URL: 'http://localhost:3000/cb' }), false);
    assert.equal(await secure(t, { NODE_ENV: 'development', CAS_CALLBACK_URL: undefined }), false);
  });
});

describe('cookies of versions up to 1.0.1', () => {
  test('count as signed out, silently', async (t) => {
    const lines = captureConsole(t);
    const jar = cookieJar(legacyCookies(AMIRA, SECRET));

    assert.equal(await getCasSession(jar), null);
    assert.equal(await getCasSessionFromRequest(requestWith(jar)), null);
    const response = await withCasAuth(() => new Response('secret'))(requestWith(jar));
    assert.equal(response.status, 401);
    assert.deepEqual(lines, []);
  });

  test('are removed when a session is set or cleared', async () => {
    const jar = cookieJar(legacyCookies(AMIRA, SECRET));
    await setCasSession(jar, AMIRA, TOKEN);
    assert.deepEqual(jar.names(), ['cas_session']);

    const other = cookieJar(legacyCookies(AMIRA, SECRET));
    clearCasSession(other);
    assert.deepEqual(other.names(), []);
  });
});

test('withCasAuth passes on the request, the route context and the user', async () => {
  const request = requestWith(await signIn());
  const context = { params: Promise.resolve({ id: '42' }) };
  let received;
  await withCasAuth((...args) => {
    received = args;
    return new Response();
  })(request, context);

  assert.equal(received[0], request);
  assert.equal(received[1], context);
  assert.deepEqual(received[2], AMIRA);
});

test('withCasAuth lets errors of the wrapped handler through', async () => {
  const jar = await signIn();
  const broken = withCasAuth(() => {
    throw new Error('bug in the app');
  });
  await assert.rejects(async () => broken(requestWith(jar)), /bug in the app/);
});

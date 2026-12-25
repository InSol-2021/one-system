import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import './support/modules.mjs';
import { Tab, removeBrowser } from './support/tab.mjs';

const { CasSession, rememberReturnUrl, takeReturnUrl } = await import('../src/utils/session.ts');

const JANE = { id: 7, username: 'jane', email: 'jane@example.com' };
const STORED_JANE = JSON.stringify(JANE);
const TOKEN = 'header.payload.signature';

/** A page of the app. Its sessionStorage holds what an older version left there. */
function openTab({ stored = {} } = {}) {
  const tab = new Tab();
  tab.load('https://app.example.com/');
  for (const [key, value] of Object.entries(stored)) tab.storage.setItem(key, value);
  return tab;
}

describe('CasSession', () => {
  for (const [name, config, stored, afterReload] of [
    ['by default', {}, { cas_user: STORED_JANE }, { user: JANE, token: null }],
    [
      'with persistToken',
      { persistToken: true },
      { cas_user: STORED_JANE, cas_token: TOKEN },
      { user: JANE, token: TOKEN },
    ],
    ['with persistUser: false', { persistUser: false }, {}, { user: null, token: null }],
  ]) {
    test(`stores ${Object.keys(stored).join(' and ') || 'nothing'} ${name}`, () => {
      const tab = openTab();
      const session = new CasSession(config);

      session.start(JANE, TOKEN);

      assert.deepEqual(tab.storage.dump(), stored);
      assert.deepEqual(session.getUser(), JANE);
      assert.equal(session.getToken(), TOKEN);

      const reloaded = new CasSession(config);
      assert.deepEqual(
        { user: reloaded.getUser(), token: reloaded.getToken() },
        afterReload,
      );
    });
  }

  test('deletes a token that an older version stored', () => {
    const tab = openTab({ stored: { cas_token: TOKEN, cas_user: STORED_JANE } });

    new CasSession({});

    assert.deepEqual(tab.storage.dump(), { cas_user: STORED_JANE });
  });

  test('deletes a stored user with persistUser: false', () => {
    const tab = openTab({ stored: { cas_user: STORED_JANE } });

    const session = new CasSession({ persistUser: false });

    assert.deepEqual(tab.storage.dump(), {});
    assert.equal(session.getUser(), null);
  });

  test('forgets everything', () => {
    const tab = openTab();
    const session = new CasSession({ persistToken: true });
    session.start(JANE, TOKEN);
    rememberReturnUrl('/orders');

    session.clear();

    assert.deepEqual(tab.storage.dump(), {});
    assert.equal(session.getUser(), null);
    assert.equal(session.getToken(), null);
  });

  for (const [name, stored] of [
    ['cannot be read', '{"id":'],
    ['is an error that version 1.0 took for a user', '{"error":"Invalid token"}'],
    ['has no id', '{"username":"jane"}'],
  ]) {
    test(`has no user when the stored one ${name}`, () => {
      openTab({ stored: { cas_user: stored } });

      assert.equal(new CasSession({}).getUser(), null);
    });
  }

  test('keeps the user in memory when the browser blocks sessionStorage', () => {
    const tab = openTab();
    for (const method of ['getItem', 'setItem', 'removeItem']) {
      tab.storage[method] = () => {
        throw new DOMException('The operation is insecure.', 'SecurityError');
      };
    }
    const session = new CasSession({ persistToken: true });

    session.start(JANE, TOKEN);

    assert.deepEqual(session.getUser(), JANE);
    assert.equal(session.getToken(), TOKEN);
  });

  test('does not use the sessionStorage of a server, which all visitors share', () => {
    const { storage } = openTab();
    removeBrowser();
    globalThis.sessionStorage = storage;

    new CasSession({ persistToken: true }).start(JANE, TOKEN);

    assert.deepEqual(storage.dump(), {});
    assert.equal(new CasSession({ persistToken: true }).getUser(), null);
  });
});

test('the return URL can be read once', () => {
  openTab();
  assert.equal(takeReturnUrl(), null);

  rememberReturnUrl('/orders');

  assert.equal(takeReturnUrl(), '/orders');
  assert.equal(takeReturnUrl(), null);
});

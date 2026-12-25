import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { readTokenFromUrl, removeTokenFromUrl } from '../src/utils/address-bar.ts';
import { Tab, removeBrowser } from './support/tab.mjs';

const PAGE = 'https://app.example.com/cas/callback';

describe('removeTokenFromUrl()', () => {
  for (const [before, after] of [
    ['?token=a.b.c', ''],
    ['?token=a.b.c&x=1', '?x=1'],
    ['?x=1&token=a.b.c', '?x=1'],
    ['?next=%2Fa%20b&token=a.b.c&my_token=1&flag#part?token=x', '?next=%2Fa%20b&my_token=1&flag#part?token=x'],
    ['?%74oken=a.b.c&x=1', '?x=1'],
    ['?token=a.b.c&token=d.e.f', ''],
    ['?x=1#token=a.b.c', '?x=1#token=a.b.c'],
  ]) {
    test(`${before} becomes ${after || 'empty'}`, () => {
      const tab = new Tab();
      tab.load(PAGE + before);

      removeTokenFromUrl('a.b.c');

      assert.equal(tab.address, PAGE + after);
      assert.equal(tab.entries.length, 1);
    });
  }

  test('keeps the state of the router', () => {
    const tab = new Tab();
    tab.load(`${PAGE}?token=a.b.c`);
    window.history.replaceState({ navigationId: 1 }, '');

    removeTokenFromUrl('a.b.c');

    assert.deepEqual(tab.entries, [{ url: PAGE, state: { navigationId: 1 } }]);
  });

  test('leaves another token alone, which belongs to the app', () => {
    const tab = new Tab();
    tab.load(`${PAGE}?token=5f2c9a`);

    removeTokenFromUrl('a.b.c');

    assert.equal(tab.address, `${PAGE}?token=5f2c9a`);
  });

  test('does nothing on a server', () => {
    removeBrowser();

    assert.equal(readTokenFromUrl(), null);
    removeTokenFromUrl('a.b.c');
  });
});

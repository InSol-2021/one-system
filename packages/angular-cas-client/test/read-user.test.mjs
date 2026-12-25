import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { readUser } from '../src/utils/read-user.ts';

const JANE = { id: 7, username: 'jane', email: 'jane@example.com' };

describe('readUser()', () => {
  for (const [name, reply] of [
    ['the bare user', JANE],
    ['the envelope of the CAS server', { valid: true, user: JANE, expires_at: '2030-01-01' }],
    ['the user under "user"', { user: JANE }],
  ]) {
    test(`accepts ${name}`, () => assert.deepEqual(readUser(reply), JANE));
  }

  test('accepts an id that is text', () => {
    assert.equal(readUser({ ...JANE, id: 'jane-7' }).id, 'jane-7');
  });

  for (const [name, user] of [
    ['no id', { ...JANE, id: undefined }],
    ['the id null', { ...JANE, id: null }],
    ['an empty id', { ...JANE, id: '' }],
    ['an id that is a list', { ...JANE, id: [7] }],
    ['no name', { ...JANE, username: undefined }],
    ['an empty name', { ...JANE, username: '' }],
    ['a number as the name', { ...JANE, username: 7 }],
  ]) {
    test(`refuses a user with ${name}`, () => {
      assert.equal(readUser(user), null);
      assert.equal(readUser({ valid: true, user }), null);
    });
  }

  for (const [name, reply] of [
    ['valid: false', { valid: false, user: JANE }],
    ['valid: "true"', { valid: 'true', user: JANE }],
    ['valid: 1', { valid: 1, user: JANE }],
    ['valid: null', { valid: null, user: JANE }],
    ['valid: false next to a bare user', { valid: false, ...JANE }],
    ['valid: true without a user', { valid: true }],
    ['valid: true with an empty user', { valid: true, user: {} }],
    ['valid: true with a list', { valid: true, user: [JANE] }],
    ['valid: true with a name', { valid: true, user: 'jane' }],
    ['an error', { error: 'Invalid token' }],
    ['an empty object', {}],
    ['a list', [JANE]],
    ['text', 'signed in'],
    ['null', null],
  ]) {
    test(`refuses ${name}`, () => assert.equal(readUser(reply), null));
  }
});

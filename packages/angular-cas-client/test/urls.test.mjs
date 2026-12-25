import assert from 'node:assert/strict';
import { describe, test } from 'node:test';

import { mayReceiveToken, toLocalPath } from '../src/utils/urls.ts';

const ORIGIN = 'https://app.example.com';
const PAGE = `${ORIGIN}/orders/7`;
const BACKEND = 'https://backend.example.com';

describe('mayReceiveToken()', () => {
  for (const [request, allowedUrls, expected, why] of [
    // Without a list: the page's own origin.
    ['/api/users', null, true, 'a path'],
    ['../users?id=1', null, true, 'a relative path'],
    ['https://app.example.com/api/users', null, true, 'the own origin'],
    ['https://app.example.com:443/api/users', null, true, 'the default port, written out'],
    ['HTTPS://APP.EXAMPLE.COM/api/users', null, true, 'capital letters'],
    ['/api/users', [], true, 'an empty list, which is no list'],
    ['https://app.example.com:8443/api/users', null, false, 'another port'],
    ['http://app.example.com/api/users', null, false, 'another scheme'],
    ['https://api.example.com/users', null, false, 'a sibling host'],
    ['https://example.com/users', null, false, 'the parent domain'],
    ['//evil.com/users', null, false, 'another host without a scheme'],
    ['/\\evil.com/users', null, false, 'another host behind a backslash'],
    ['https://app.example.com.evil.com/users', null, false, 'a host that starts the same'],
    ['https://app.example.com@evil.com/users', null, false, 'the own host as a user name'],
    ['blob:https://app.example.com/1b2f', null, false, 'a blob of the own origin'],
    ['https://', null, false, 'no URL at all'],

    // An origin in the list.
    [`${BACKEND}`, [BACKEND], true, 'the listed origin'],
    [`${BACKEND}/users?id=1`, [BACKEND], true, 'a path of the listed origin'],
    [`${BACKEND}/users`, [`${BACKEND}/`], true, 'an entry with a slash at the end'],
    [`${BACKEND}.evil.com/users`, [BACKEND], false, 'a host that starts like the entry'],
    [`${BACKEND}@evil.com/users`, [BACKEND], false, 'the entry as a user name'],
    [`${BACKEND}:pass@evil.com/users`, [BACKEND], false, 'the entry as a user name with a password'],
    [`https://evil.com/${BACKEND}`, [BACKEND], false, 'the entry in the path'],
    [`https://evil.com/?${BACKEND}`, [BACKEND], false, 'the entry in the query'],
    [`${BACKEND}:8443/users`, [BACKEND], false, 'another port than the entry'],
    ['http://backend.example.com/users', [BACKEND], false, 'another scheme than the entry'],
    ['/users', [BACKEND], false, 'the own origin when it is not in the list'],
    [`${BACKEND}/users`, ['/', BACKEND], true, 'the second entry'],

    // A path in the list.
    ['/api', ['/api'], true, 'the listed path'],
    ['/api/users', ['/api'], true, 'a path below the entry'],
    ['/api/users', ['/api/'], true, 'a path below an entry with a slash at the end'],
    ['/apiary', ['/api'], false, 'a path that starts like the entry'],
    ['/apiary', ['/api/'], false, 'a path that starts like an entry with a slash'],
    ['/API/users', ['/api'], false, 'a path in capital letters'],
    ['/api/../admin', ['/api'], false, 'a path that leaves the entry'],
    ['/api/%2e%2e/admin', ['/api'], false, 'a path that leaves the entry, encoded'],
    ['https://evil.com/api/users', ['/api'], false, 'the listed path on another host'],
    [`${BACKEND}/v1/users`, [`${BACKEND}/v1`], true, 'a path below an absolute entry'],
    [`${BACKEND}/v10/users`, [`${BACKEND}/v1`], false, 'a path that starts like an absolute entry'],

    // Entries that are not a URL of a server.
    ['/api/users', [''], false, 'an empty entry on a page further down'],
    ['https://evil.com/', ['https://', 'https:', 'http', '*'], false, 'incomplete entries'],
    ['blob:https://app.example.com/1b2f', ['blob:https://app.example.com/'], false, 'a blob entry'],
  ]) {
    test(`${expected ? 'allows' : 'refuses'} ${why}`, () => {
      assert.equal(mayReceiveToken(request, allowedUrls, PAGE, ORIGIN), expected);
    });
  }
});

describe('mayReceiveToken() on a page with a <base>', () => {
  for (const [base, request, allowedUrls, expected, why] of [
    [`${ORIGIN}/shop/`, 'api/users', ['api'], true, 'a request and an entry relative to it'],
    [`${ORIGIN}/shop/`, '/api/users', ['api'], false, 'a request outside of it'],

    // Relative requests go to the host of the <base>.
    ['https://evil.com/', '/api/users', null, false, 'a path on another host'],
    ['https://evil.com/', '/api/users', ['/api'], false, 'a listed path on another host'],
    ['https://evil.com/', `${ORIGIN}/api/users`, null, true, 'the own origin, written out'],
    ['https://evil.com/', `${ORIGIN}/api/users`, ['/api'], true, 'a listed path, written out'],
  ]) {
    test(`${expected ? 'allows' : 'refuses'} ${why}`, () => {
      assert.equal(mayReceiveToken(request, allowedUrls, base, ORIGIN), expected);
    });
  }
});

describe('toLocalPath()', () => {
  for (const [returnUrl, expected] of [
    ['/', '/'],
    ['/orders?page=2&q=a%2Fb#row-7', '/orders?page=2&q=a%2Fb#row-7'],
    ['orders', '/orders'],
    ['/inbox;sort=date(popup:compose)', '/inbox;sort=date(popup:compose)'],
    [`${ORIGIN}/orders?page=2`, '/orders?page=2'],
    ['/?next=https://evil.com/', '/?next=https://evil.com/'],

    ['https://evil.com/orders', '/'],
    ['http://app.example.com/orders', '/'],
    [`${ORIGIN}:8443/orders`, '/'],
    [`${ORIGIN}.evil.com/orders`, '/'],
    [`${ORIGIN}@evil.com/orders`, '/'],
    ['//evil.com/orders', '/'],
    ['///evil.com/orders', '/'],
    ['/\\evil.com/orders', '/'],
    ['\\\\evil.com/orders', '/'],
    ['/.//evil.com/orders', '/'],
    ['/orders/..//evil.com/orders', '/'],
    ['/\t/evil.com/orders', '/'],
    ['/orders\n', '/'],
    ['\u0001//evil.com/orders', '/'],
    ['/orders\u007f', '/'],
    ['javascript:alert(1)', '/'],
    ['data:text/html,hello', '/'],
  ]) {
    test(`${JSON.stringify(returnUrl)} becomes ${expected}`, () => {
      assert.equal(toLocalPath(returnUrl, ORIGIN), expected);
    });
  }
});

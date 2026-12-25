/**
 * Just enough of a browser tab to load the real SDK file: a location, a history, the two storages
 * and fetch() with relative URLs. Nothing of the SDK itself is replaced.
 */

const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const SDK = path.join(__dirname, '../../src/cas-client.js');

function storage(values = {}) {
  const items = new Map(Object.entries(values));
  return {
    getItem: (key) => (items.has(key) ? items.get(key) : null),
    setItem: (key, value) => void items.set(key, String(value)),
    removeItem: (key) => void items.delete(key),
    dump: () => Object.fromEntries(items),
  };
}

/** Requests run into their time limit after this time, so that no test has to wait for the real one. */
const SHORT_TIME_LIMIT = 60;

/**
 * Open `url` in a tab. Pass the storages of another tab object to stay in the same browser tab,
 * for example after a page change. `base` is the address of a <base> element, and `oldBrowser`
 * has no AbortSignal.timeout().
 */
function openPage(url, { sessionStorage = storage(), localStorage = storage(), historyState = null, base = '', oldBrowser = false } = {}) {
  let current = new URL(url);
  const page = { sessionStorage, localStorage, console: [], navigations: [], sent: [], timeLimits: [] };
  const limited = (start) => (...args) => {
    page.timeLimits.push(args.pop());
    return start(...args, SHORT_TIME_LIMIT);
  };

  const location = {
    get href() { return current.href; },
    set href(target) { page.navigations.push(new URL(target, window.document.baseURI).href); },
    get origin() { return current.origin; },
    get protocol() { return current.protocol; },
    get host() { return current.host; },
    get pathname() { return current.pathname; },
    get search() { return current.search; },
    get hash() { return current.hash; },
  };
  const history = {
    state: historyState,
    replaceState(state, title, target) {
      const next = new URL(target, current);
      if (next.origin !== current.origin) throw new Error('SecurityError');
      history.state = state;
      current = next;
    },
  };
  const log = (level) => (...args) =>
    page.console.push([level, ...args.map((arg) => (arg instanceof Error ? arg.stack : String(arg)))].join(' '));

  const window = {
    location, history, sessionStorage, localStorage, URL, URLSearchParams, AbortController,
    AbortSignal: oldBrowser ? {} : { timeout: limited((ms) => AbortSignal.timeout(ms)) },
    setTimeout: limited(setTimeout),
    document: { get baseURI() { return new URL(base, current).href; } },
    console: { log: log('log'), warn: log('warn'), error: log('error') },
    fetch: (target, options) => {
      page.sent.push({ url: new URL(target, current).href, ...options });
      const { method, headers, body, signal } = options;
      return fetch(new URL(target, current), { method, headers, body, signal });
    },
  };
  window.window = window.self = window;
  vm.runInNewContext(fs.readFileSync(SDK, 'utf8'), window, { filename: SDK });

  return Object.assign(page, { CasClient: window.CasClient, location, history });
}

module.exports = { openPage, storage };

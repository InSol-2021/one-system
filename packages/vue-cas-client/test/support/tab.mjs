/**
 * One browser tab, as far as the SDK and vue-router can tell: an address, a
 * session history and a sessionStorage. A page load keeps the history and the
 * storage and starts the JavaScript again, so every load() imports the SDK
 * afresh.
 */
import './modules.mjs';

let pageLoads = 0;

class MemoryStorage {
  #items = new Map();

  getItem(key) {
    return this.#items.get(key) ?? null;
  }

  setItem(key, value) {
    this.#items.set(key, String(value));
  }

  removeItem(key) {
    this.#items.delete(key);
  }

  /** Everything stored, for assertions. */
  dump() {
    return Object.fromEntries(this.#items);
  }
}

export class Tab {
  storage = new MemoryStorage();

  /** Session history, oldest first: `{ url, state }`. */
  entries = [];

  /** Where the page sent the browser, by `location.href = ...`. */
  navigations = [];

  /** The address in the page's <base> element. */
  base = '';

  #position = -1;
  #listeners = [];

  get address() {
    return this.#entry.url;
  }

  get #entry() {
    return this.entries[this.#position];
  }

  /** Open a page and run the SDK's modules on it. */
  async load(url) {
    this.#push({ url, state: null });
    this.#listeners = [];
    this.#installGlobals();

    pageLoads += 1;
    return import(`./sdk.ts?load=${pageLoads}`);
  }

  /** Load the address shown now again. */
  reload() {
    return this.load(this.address);
  }

  /** Press the Back button. */
  back() {
    this.#position -= 1;
    const event = { type: 'popstate', state: this.#entry.state };
    this.#listeners.forEach(([type, listener]) => type === event.type && listener(event));
  }

  #push(entry) {
    this.entries.splice(this.#position + 1, Infinity, entry);
    this.#position += 1;
  }

  #installGlobals() {
    const tab = this;

    const location = {
      get href() {
        return tab.address;
      },
      set href(url) {
        tab.navigations.push(new URL(url, document.baseURI).href);
      },
    };
    for (const part of ['origin', 'protocol', 'host', 'pathname', 'search', 'hash']) {
      Object.defineProperty(location, part, { get: () => new URL(tab.address)[part] });
    }

    const history = {
      get length() {
        return tab.entries.length;
      },
      get state() {
        return tab.#entry.state;
      },
      pushState(state, _title, url) {
        tab.#push({ state: structuredClone(state), url: new URL(url, tab.address).href });
      },
      replaceState(state, _title, url = tab.address) {
        tab.#entry.state = structuredClone(state);
        tab.#entry.url = new URL(url, tab.address).href;
      },
    };

    const events = {
      addEventListener: (type, listener) => tab.#listeners.push([type, listener]),
      removeEventListener: (_type, listener) => {
        tab.#listeners = tab.#listeners.filter(([, other]) => other !== listener);
      },
    };

    const document = {
      ...events,
      title: 'Test page',
      querySelector: () => null,
      get baseURI() {
        return new URL(tab.base, tab.address).href;
      },
    };

    setGlobal('window', { ...events, location, history, document, sessionStorage: this.storage });
    setGlobal('document', document);
    setGlobal('location', location);
    setGlobal('history', history);
    setGlobal('sessionStorage', this.storage);
  }
}

/** Make this process look like a server that renders the app. */
export function removeBrowser() {
  for (const name of ['window', 'document', 'location', 'history', 'sessionStorage']) {
    setGlobal(name, undefined);
  }
}

function setGlobal(name, value) {
  Object.defineProperty(globalThis, name, { value, configurable: true, writable: true });
}

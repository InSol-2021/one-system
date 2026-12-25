/**
 * One browser tab, as far as the SDK and Angular's router can tell: an address,
 * a session history and a sessionStorage. A page load keeps the history and the
 * storage. Everything else starts again, so a test creates new objects for it.
 */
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

  /** `<base href>` of the pages. */
  base = '/';

  /** Where the page sent the browser with `location.href` or `location.assign()`. */
  navigations = [];

  #listeners = [];

  get address() {
    return this.entries.at(-1).url;
  }

  /** Open a page. */
  load(url) {
    this.entries.push({ url, state: null });
    this.#listeners = [];
    this.#installGlobals();
  }

  /** Load the address shown now again. */
  reload() {
    this.load(this.address);
  }

  #installGlobals() {
    const tab = this;

    const location = {
      get href() {
        return tab.address;
      },
      set href(url) {
        this.assign(url);
      },
      assign(url) {
        tab.navigations.push(new URL(url, document.baseURI).href);
      },
    };
    for (const part of ['origin', 'protocol', 'hostname', 'port', 'pathname', 'search', 'hash']) {
      Object.defineProperty(location, part, { get: () => new URL(tab.address)[part] });
    }

    const history = {
      get state() {
        return tab.entries.at(-1).state;
      },
      pushState(state, _title, url) {
        tab.entries.push({ state: structuredClone(state), url: new URL(url, tab.address).href });
      },
      replaceState(state, _title, url = tab.address) {
        tab.entries[tab.entries.length - 1] = {
          state: structuredClone(state),
          url: new URL(url, tab.address).href,
        };
      },
    };

    const document = {
      title: 'Test page',
      cookie: '',
      get baseURI() {
        return new URL(tab.base, tab.address).href;
      },
    };

    const events = {
      addEventListener: (type, listener) => tab.#listeners.push([type, listener]),
      removeEventListener: (_type, listener) => {
        tab.#listeners = tab.#listeners.filter(([, other]) => other !== listener);
      },
    };

    setGlobal('window', { ...events, location, history, document, sessionStorage: this.storage });
    setGlobal('document', document);
    setGlobal('sessionStorage', this.storage);
  }
}

/** Make this process look like a server that renders the app. */
export function removeBrowser() {
  for (const name of ['window', 'document', 'sessionStorage']) {
    setGlobal(name, undefined);
  }
}

function setGlobal(name, value) {
  Object.defineProperty(globalThis, name, { value, configurable: true, writable: true });
}

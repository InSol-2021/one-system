/**
 * One browser tab, as far as the SDK can tell: an address, a session history
 * and a sessionStorage. A page load keeps the history and the storage and
 * starts the JavaScript again, so every load() imports the SDK afresh.
 */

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

  /** Where the page sent the browser, by `location.href = ...` or `reload()`. */
  navigations = [];

  /** The address in the page's <base> element. */
  base = '';

  get address() {
    return this.entries.at(-1).url;
  }

  /** Open a page and run the SDK's modules on it. */
  async load(url, module = '../../src/cas-client.ts') {
    this.entries.push({ url, state: null });
    this.#installGlobals();

    pageLoads += 1;
    return import(`${new URL(module, import.meta.url)}?load=${pageLoads}`);
  }

  /** Load the address shown now again. */
  reload(module) {
    return this.load(this.address, module);
  }

  /** Show another page of the app without loading it, as a router does. */
  route(path) {
    this.entries.push({ url: new URL(path, this.address).href, state: null });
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
      get origin() {
        return new URL(tab.address).origin;
      },
      get pathname() {
        return new URL(tab.address).pathname;
      },
      get search() {
        return new URL(tab.address).search;
      },
      get hash() {
        return new URL(tab.address).hash;
      },
      reload() {
        tab.navigations.push('reload');
      },
    };

    const history = {
      get state() {
        return tab.entries.at(-1).state;
      },
      replaceState(state, _title, url = tab.address) {
        const entry = tab.entries.at(-1);
        entry.state = state;
        entry.url = new URL(url, entry.url).href;
      },
    };

    setGlobal('window', { location, history, sessionStorage: this.storage });
    setGlobal('document', {
      title: 'Test page',
      get baseURI() {
        return new URL(tab.base, tab.address).href;
      },
    });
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

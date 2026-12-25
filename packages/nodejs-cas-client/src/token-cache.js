/**
 * Remembers which user a Bearer token belongs to. Lives in the memory of this process only.
 * @private
 */

const crypto = require('crypto');

class TokenCache {
  /**
   * @param {Object} limits
   * @param {number} limits.ttlMs - How long an entry is kept
   * @param {number} limits.maxEntries - The oldest entry is dropped when this number is reached
   */
  constructor({ ttlMs, maxEntries }) {
    this._ttlMs = ttlMs;
    this._maxEntries = maxEntries;
    this._entries = new Map();
    this._validations = new Map(); // the ones that are running
  }

  get size() {
    return this._entries.size;
  }

  keys() {
    return this._entries.keys();
  }

  get(token) {
    this._purge();
    const entry = this._entries.get(keyFor(token));
    return entry && entry.expires > Date.now() ? entry.user : null;
  }

  set(token, user) {
    this._purge();
    const key = keyFor(token);
    this._entries.delete(key); // so that a renewed entry moves to the end
    if (this._entries.size >= this._maxEntries) {
      this._entries.delete(this._entries.keys().next().value);
    }
    this._entries.set(key, { user, expires: Date.now() + this._ttlMs });
  }

  /**
   * The user of a token: the remembered one, or the result of `validate`. The CAS server accepts a
   * token once, so requests that arrive during a validation wait for its result.
   * @returns {Promise<Object|null>}
   */
  async getOrValidate(token, validate) {
    const key = keyFor(token);
    const known = this.get(token) || this._validations.get(key);
    if (known) return known;

    const validation = validate().then((user) => {
      const isWanted = this._validations.get(key) === validation; // not after delete()
      if (isWanted && user) this.set(token, user);
      return isWanted ? user : null;
    });
    this._validations.set(key, validation);
    try {
      return await validation;
    } finally {
      if (this._validations.get(key) === validation) this._validations.delete(key);
    }
  }

  /** Forget a token. A validation that is still running does not count any more. */
  delete(token) {
    this._entries.delete(keyFor(token));
    this._validations.delete(keyFor(token));
  }

  /** Every entry lives equally long, so the map is in the order in which entries expire. */
  _purge() {
    const now = Date.now();
    for (const [key, entry] of this._entries) {
      if (entry.expires > now) break;
      this._entries.delete(key);
    }
  }
}

/** The token itself is never kept, only its hash. */
function keyFor(token) {
  return crypto.createHash('sha256').update(String(token)).digest('hex');
}

module.exports = TokenCache;

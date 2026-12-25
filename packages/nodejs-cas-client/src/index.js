/**
 * CAS SSO Client for Node.js
 * @module @cas-system/node-cas-client
 */

const crypto = require('crypto');
const axios = require('axios');
const TokenCache = require('./token-cache');

const DEFAULT_TIMEOUT_MS = 30000;
const TOKEN_CACHE_TTL_MS = 60 * 60 * 1000;
const TOKEN_CACHE_MAX_ENTRIES = 10000;

class CasClient {
  /**
   * @param {Object} config
   * @param {string} config.serverUrl - CAS server URL used for back-channel/server-to-server calls
   *   (e.g. https://your-cas-server.com). Redirects are not followed, so give the final address.
   * @param {string} [config.publicUrl] - Public, browser-facing CAS base URL used ONLY to build the SSO login redirect. Falls back to serverUrl when unset.
   * @param {string} config.clientId - Registered client ID
   * @param {string} config.clientSecret - Registered client secret
   * @param {string} config.callbackUrl - Your callback URL. For your own use: the CAS server
   *   returns to the one that is registered there.
   * @param {string} [config.signatureSecret] - Secret for the request signature
   * @param {boolean} [config.enableSignatureValidation=false] - Add an HMAC signature to requests.
   *   One System does not check it. Without signatureSecret, requests are sent unsigned.
   * @param {number} [config.timeout=30000] - Request timeout in ms
   * @param {boolean} [config.enableTokenCache=false] - For APIs whose callers send the SSO token as
   *   `Authorization: Bearer` on every request. The CAS server accepts a token once, so casAuth()
   *   then remembers the user of such a token for an hour, in the memory of this process. Anyone who
   *   gets hold of the token can use it for that long, so leave this off if you do not need it.
   * @param {boolean} [config.verifySsl=true] - Has no effect: TLS certificates are always checked.
   *   To trust a private certificate authority, set NODE_EXTRA_CA_CERTS.
   */
  constructor(config) {
    this.config = {
      verifySsl: true,
      enableSignatureValidation: false,
      enableTokenCache: false,
      ...config,
    };
    // axios takes 0 and undefined as "no limit".
    this.config.timeout = Number(this.config.timeout) > 0 ? Number(this.config.timeout) : DEFAULT_TIMEOUT_MS;

    if (!this.config.serverUrl) throw new Error('serverUrl is required');
    if (!this.config.clientId) throw new Error('clientId is required');
    if (!this.config.clientSecret) throw new Error('clientSecret is required');

    this.httpClient = axios.create({
      baseURL: this.config.serverUrl,
      timeout: this.config.timeout,
      maxRedirects: 0, // Requests contain the client secret, so they only go to the configured server.
      headers: { 'Content-Type': 'application/json' },
    });

    if (this.config.enableSignatureValidation && !this.config.signatureSecret) {
      console.warn('[CAS] enableSignatureValidation is on but signatureSecret is not set: requests are sent unsigned. One System does not check signatures, so you can turn the option off.');
    }

    this._cache = this.config.enableTokenCache === true
      ? new TokenCache({ ttlMs: TOKEN_CACHE_TTL_MS, maxEntries: TOKEN_CACHE_MAX_ENTRIES })
      : null;
  }

  /**
   * Generate CAS SSO login URL
   * The CAS server uses the client's registered callback_url, so only
   * client_id is sent as documented by the protocol.
   *
   * The browser must reach CAS at its PUBLIC address, which may differ from the
   * internal back-channel address used for token validation. Prefer publicUrl
   * for the redirect and fall back to serverUrl for single-url setups.
   * @returns {string}
   */
  getLoginUrl() {
    const params = new URLSearchParams({
      client_id: this.config.clientId,
    });
    const loginBase = this.config.publicUrl || this.config.serverUrl;
    return `${loginBase}/sso/login?${params.toString()}`;
  }

  /**
   * Generate SSO token for a user via client credentials.
   * The token signs that user in, so do not store or log it.
   * @param {string} username
   * @returns {Promise<Object|null>} Token data or null
   */
  async generateSSOToken(username) {
    try {
      const timestamp = Math.floor(Date.now() / 1000);
      const requestData = {
        client_id: this.config.clientId,
        client_secret: this.config.clientSecret,
        username,
      };

      const headers = {
        'X-Client-ID': this.config.clientId,
        'X-Timestamp': timestamp.toString(),
      };

      if (this.config.enableSignatureValidation && this.config.signatureSecret) {
        headers['X-Signature'] = this._generateSignature(
          'POST', '/api/sso/token', requestData, timestamp
        );
      }

      const response = await this.httpClient.post('/api/sso/token', requestData, { headers });

      if (response.status === 200 && response.data.token) {
        return response.data;
      }
      return null;
    } catch (err) {
      console.error('[CAS] SSO token generation failed:', describeError(err));
      return null;
    }
  }

  /**
   * Validate SSO token with CAS server. This always asks the server, which accepts a token once.
   * The token has no use afterwards: keep the returned user in your session, not the token.
   * @param {string} token - JWT token to validate
   * @returns {Promise<Object|null>} User data or null
   */
  async validateToken(token) {
    if (typeof token !== 'string' || token === '') return null;

    try {
      const timestamp = Math.floor(Date.now() / 1000);
      const requestData = {
        token,
        client_id: this.config.clientId,
        client_secret: this.config.clientSecret,
      };

      const headers = {
        'X-Client-ID': this.config.clientId,
        'X-Timestamp': timestamp.toString(),
      };

      if (this.config.enableSignatureValidation && this.config.signatureSecret) {
        headers['X-Signature'] = this._generateSignature(
          'POST', '/api/validate-token', requestData, timestamp
        );
      }

      const response = await this.httpClient.post('/api/validate-token', requestData, { headers });

      const { valid, user } = response.data || {};
      return response.status === 200 && valid === true && isUser(user) ? user : null;
    } catch (err) {
      console.error('[CAS] Token validation failed:', describeError(err));
      return null;
    }
  }

  /**
   * Get the user of a Bearer token that casAuth() remembers. This does not ask the CAS server, so
   * never use it to sign somebody in at a login callback.
   * @param {string} token
   * @returns {Object|null} Always null unless enableTokenCache is on
   */
  getUserFromToken(token) {
    return this._cache ? this._cache.get(token) : null;
  }

  /**
   * Tell the CAS server about a logout. End your own session first: this can take as long as the
   * timeout. It does not end the user's session at the CAS server, only their browser can do that,
   * at `{publicUrl}/auth/logout`.
   * @param {string} [token] - Only needed with enableTokenCache: the Bearer token to forget. It is
   *   not sent to the server.
   * @returns {Promise<boolean>}
   */
  async logout(token) {
    if (this._cache && token) this._cache.delete(token);

    try {
      const response = await this.httpClient.post('/api/logout');
      return response.status === 200;
    } catch (err) {
      console.error('[CAS] Logout failed:', describeError(err));
      return false;
    }
  }

  /**
   * Check if user has a specific role. One System sends no roles: this and the next two checks
   * refuse everybody unless your application adds `roles` to the user.
   * @param {Object} user
   * @param {string} role
   * @returns {boolean}
   */
  userHasRole(user, role) {
    return (user.roles || []).includes(role);
  }

  /**
   * Check if user has any of the specified roles
   * @param {Object} user
   * @param {string[]} roles
   * @returns {boolean}
   */
  userHasAnyRole(user, roles) {
    const userRoles = user.roles || [];
    return roles.some((r) => userRoles.includes(r));
  }

  /**
   * Check if user has all specified roles
   * @param {Object} user
   * @param {string[]} roles
   * @returns {boolean}
   */
  userHasAllRoles(user, roles) {
    const userRoles = user.roles || [];
    return roles.every((r) => userRoles.includes(r));
  }

  /**
   * Generate HMAC SHA-256 signature
   * @private
   */
  _generateSignature(method, uri, data, timestamp) {
    const body = JSON.stringify(data);
    const payload = [method, uri, body, timestamp, this.config.clientId].join('|');
    const hmac = crypto.createHmac('sha256', this.config.signatureSecret).update(payload).digest('hex');
    return `sha256=${hmac}`;
  }
}

/** Whether the `user` in a reply is somebody: it needs an ID and a name. */
function isUser(user) {
  const { id, username } = user || {};
  const hasId = typeof id === 'number' || (typeof id === 'string' && id !== '');
  return hasId && typeof username === 'string' && username !== '';
}

/** Only a status code or an error class: messages can contain tokens or personal data. */
function describeError(err) {
  if (err && err.response) return describeStatus(err.response);
  return (err && (err.code || err.name)) || 'unknown error';
}

/** For a redirect, name the server that it leads to, but not the address, which can contain anything. */
function describeStatus({ status, headers, config }) {
  if (status < 300 || status >= 400) return `HTTP ${status}`;

  let target = 'an unknown address';
  try {
    target = new URL(headers.location, config.baseURL).origin;
  } catch {
    // not a valid address
  }
  return `HTTP ${status}, a redirect to ${target}. It is not followed, because the request contains `
    + 'secrets. Set serverUrl (CAS_SERVER_URL) to the address that answers without a redirect.';
}

module.exports = CasClient;

/**
 * CAS SSO Client for the Browser
 * Lightweight JavaScript SDK for browser-based SSO integration.
 *
 * IMPORTANT: Token validation should always be done on your backend server.
 * This SDK handles login redirects, token extraction from URLs, and role checking.
 *
 * @version 1.0.0
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) {
    module.exports = factory();
  } else {
    root.CasClient = factory();
  }
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /** The longest wait for an answer of the CAS server, in milliseconds. */
  var TIME_LIMIT = 10000;

  /**
   * @param {Object} config
   * @param {string} config.serverUrl - CAS server URL
   * @param {string} config.clientId - Registered client ID
   * @param {string} config.callbackUrl - OAuth callback URL
   * @param {string} [config.backendValidateUrl] - Your backend's token validation endpoint
   * @param {boolean} [config.persistUser=true] - Keep the user in sessionStorage, so that a page
   *   load stays signed in. With false the user is only held in memory and is gone after a page load.
   */
  function CasClient(config) {
    if (!config) throw new Error('config is required');
    if (!config.serverUrl) throw new Error('serverUrl is required');
    if (!config.clientId) throw new Error('clientId is required');

    this.config = {
      serverUrl: config.serverUrl.replace(/\/$/, ''),
      clientId: config.clientId,
      callbackUrl: config.callbackUrl || window.location.origin + '/cas/callback',
      backendValidateUrl: config.backendValidateUrl || '/api/auth/validate',
      persistUser: config.persistUser !== false,
    };

    this._user = null;
    this._token = null;
    this._callback = null;
    this._signOuts = 0;

    // Nothing may keep the token. Remove one that an older version left behind.
    try { sessionStorage.removeItem('cas_token'); } catch (e) {}
    try { localStorage.removeItem('cas_token'); } catch (e) {}
    if (!this.config.persistUser) {
      try { sessionStorage.removeItem('cas_user'); } catch (e) {}
    }
  }

  /**
   * Generate CAS SSO login URL and redirect the browser.
   * @param {string} [returnUrl] - App URL to return to after a successful callback. Addresses on
   *   other sites are ignored.
   */
  CasClient.prototype.login = function (returnUrl) {
    try {
      if (isLocalUrl(returnUrl)) sessionStorage.setItem('cas_return_url', forAnyPage(returnUrl));
      else sessionStorage.removeItem('cas_return_url');
    } catch (e) {}
    var url = this.getLoginUrl();
    window.location.href = url;
  };

  /**
   * Generate CAS SSO login URL without redirecting.
   * The CAS server redirects to the client's registered callback_url with the
   * token appended, so the login request only needs the client_id.
   * @returns {string}
   */
  CasClient.prototype.getLoginUrl = function () {
    var params = new URLSearchParams({
      client_id: this.config.clientId,
    });
    return this.config.serverUrl + '/sso/login?' + params.toString();
  };

  /**
   * Read (and clear) the return URL stashed by login(), if any.
   * @returns {string|null} Always an address of this site
   */
  CasClient.prototype.consumeReturnUrl = function () {
    try {
      var url = sessionStorage.getItem('cas_return_url');
      if (url) {
        sessionStorage.removeItem('cas_return_url');
        return isLocalUrl(url) ? url : null;
      }
    } catch (e) {}
    return null;
  };

  /**
   * Extract token from the current URL query string, and remove it from the address bar.
   * Call this on your callback page.
   *
   * The token is only held in memory: further calls on this page return it until it has been
   * validated, but it does not survive a page load. Do not store it, it can only be used once.
   *
   * @returns {string|null} The token, or null if not found
   */
  CasClient.prototype.extractTokenFromUrl = function () {
    var token = new URLSearchParams(window.location.search).get('token');
    if (token) {
      this._token = token;
      removeTokenFromUrl();
    }
    return this._token;
  };

  /**
   * Send token to your backend for server-side validation.
   * NEVER validate tokens in the browser — always delegate to your backend.
   *
   * @param {string} token - JWT token from CAS callback
   * @returns {Promise<Object|null>} User data from your backend. It counts only with an "id" and a
   *   "username", and is null when logout() was called in the meantime
   */
  CasClient.prototype.validateTokenViaBackend = function (token) {
    var self = this;
    var signOuts = this._signOuts;
    return fetch(this.config.backendValidateUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ token: token }),
    })
      .then(function (response) {
        if (!response.ok) return null;
        return response.json();
      })
      .then(function (data) {
        if (signOuts !== self._signOuts) return null;
        // Your backend may pass on the whole answer of the CAS server. Its "valid" must be true.
        if (!data || (data.valid !== undefined && data.valid !== true)) return null;
        if (!isUser(data.user)) return null;

        self._token = null;
        self._user = data.user;
        self._storeUser(data.user);
        return data.user;
      })
      .catch(function (err) {
        // Not the message: it can contain a part of the response.
        console.error('[CAS] Backend validation failed:', err && err.name);
        return null;
      });
  };

  /**
   * Handle the full callback flow: extract token → validate via backend → store user.
   *
   * Calls at the same time share one validation. Without a token in the URL, as after a reload of
   * the callback page, the result is the user who is already signed in.
   *
   * @returns {Promise<Object|null>} User data or null
   */
  CasClient.prototype.handleCallback = function () {
    var self = this;
    if (this._callback) return this._callback;

    var token = this.extractTokenFromUrl();
    if (!token) {
      var user = this.getUser();
      if (!user) console.error('[CAS] No token found in URL');
      return Promise.resolve(user);
    }

    this._callback = this.validateTokenViaBackend(token).finally(function () {
      self._callback = null;
    });
    return this._callback;
  };

  /**
   * Get the currently stored user.
   * @returns {Object|null}
   */
  CasClient.prototype.getUser = function () {
    if (this._user) return this._user;
    try {
      var stored = JSON.parse(sessionStorage.getItem('cas_user'));
      if (isUser(stored)) this._user = stored;
    } catch (e) {}
    return this._user;
  };

  /**
   * Check if user is authenticated.
   * @returns {boolean}
   */
  CasClient.prototype.isAuthenticated = function () {
    return this.getUser() !== null;
  };

  /**
   * Sign out of this application: forget the user, tell the CAS server, then leave the page. The
   * page is also left when the CAS server fails or does not answer.
   * @param {string} [redirectUrl] - Where to go then: an address of your site. Default: its start page
   */
  CasClient.prototype.logout = function (redirectUrl) {
    this._signOuts += 1;
    this._user = null;
    this._token = null;
    try {
      sessionStorage.removeItem('cas_user');
      sessionStorage.removeItem('cas_return_url');
    } catch (e) {}
    var target = isLocalUrl(redirectUrl) ? redirectUrl : window.location.origin;
    fetch(this.config.serverUrl + '/api/logout', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'include',
      signal: timeLimit(),
    })
      .catch(function () {})
      .finally(function () {
        window.location.href = target;
      });
  };

  /**
   * Check if user has a specific role.
   * @param {string} role
   * @returns {boolean}
   */
  CasClient.prototype.userHasRole = function (role) {
    var user = this.getUser();
    if (!user || !user.roles) return false;
    return user.roles.indexOf(role) !== -1;
  };

  /**
   * Check if user has any of the specified roles.
   * @param {string[]} roles
   * @returns {boolean}
   */
  CasClient.prototype.userHasAnyRole = function (roles) {
    var user = this.getUser();
    if (!user || !user.roles) return false;
    for (var i = 0; i < roles.length; i++) {
      if (user.roles.indexOf(roles[i]) !== -1) return true;
    }
    return false;
  };

  /**
   * Check if user has all specified roles.
   * @param {string[]} roles
   * @returns {boolean}
   */
  CasClient.prototype.userHasAllRoles = function (roles) {
    var user = this.getUser();
    if (!user || !user.roles) return false;
    for (var i = 0; i < roles.length; i++) {
      if (user.roles.indexOf(roles[i]) === -1) return false;
    }
    return true;
  };

  // --- Internal ---

  CasClient.prototype._storeUser = function (user) {
    if (!this.config.persistUser) return;
    try { sessionStorage.setItem('cas_user', JSON.stringify(user)); } catch (e) {}
  };

  /** Drop every "token" parameter from the address bar and leave the rest exactly as it is. */
  function removeTokenFromUrl() {
    var url = new URL(window.location.href);
    url.search = window.location.search.slice(1).split('&').filter(function (parameter) {
      return !new URLSearchParams(parameter).has('token');
    }).join('&');
    // The login goes on even where a page may not change its address.
    try { window.history.replaceState(window.history.state, '', url.href); } catch (e) {}
  }

  function isUser(value) {
    return !!value
      && (typeof value.id === 'number' || (typeof value.id === 'string' && value.id !== ''))
      && typeof value.username === 'string' && value.username !== '';
  }

  /** A signal that ends a request without an answer. */
  function timeLimit() {
    if (AbortSignal.timeout) return AbortSignal.timeout(TIME_LIMIT);
    var controller = new AbortController();
    setTimeout(function () { controller.abort(); }, TIME_LIMIT);
    return controller.signal;
  }

  /** "checkout" is another address on the callback page, so it becomes "/shop/checkout". */
  function forAnyPage(address) {
    if (/^(\/|https?:\/\/)/i.test(address)) return address;
    var url = new URL(address, document.baseURI);
    return url.pathname + url.search + url.hash;
  }

  /** Whether an address belongs to this site. */
  function isLocalUrl(value) {
    // Browsers drop tabs and line breaks, so "/<tab>/evil.example" is "//evil.example".
    if (!value || /[\u0000-\u001f\u007f]/.test(value)) return false;
    try {
      var url = new URL(value, document.baseURI);
      return url.protocol === window.location.protocol
        && url.host === window.location.host
        && url.pathname.indexOf('//') !== 0;
    } catch (e) {
      return false;
    }
  }

  return CasClient;
});

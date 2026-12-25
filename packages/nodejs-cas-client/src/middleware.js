/**
 * Express middleware for CAS authentication
 * @module @cas-system/node-cas-client/src/middleware
 */

/**
 * CAS Authentication middleware for Express
 * Validates the user session and redirects to CAS login if not authenticated.
 *
 * Also accepts `Authorization: Bearer <SSO token>`. The token is validated with the CAS server,
 * which accepts it once; the user is then kept in the session, if there is one. To let callers
 * repeat the same token, create the client with `enableTokenCache: true`.
 *
 * Visitors go to `loginRoute`, a route of your own, which gets the requested address as
 * `return_url`.
 *
 * @param {CasClient} casClient - Initialized CasClient instance
 * @param {Object} [options]
 * @param {string} [options.sessionKey='cas_user'] - Session key for user data
 * @param {string} [options.loginRoute='/auth/login'] - Redirect path on auth failure
 * @returns {Function} Express middleware
 *
 * @example
 * const { casAuth } = require('@cas-system/node-cas-client/src/middleware');
 * app.use('/dashboard', casAuth(casClient, { loginRoute: '/login' }));
 */
function casAuth(casClient, options = {}) {
  const sessionKey = options.sessionKey || 'cas_user';
  const loginRoute = options.loginRoute || '/auth/login';

  return (req, res, next) => {
    if (req.session && req.session[sessionKey]) {
      req.casUser = req.session[sessionKey];
      return next();
    }

    // Check Authorization header
    const authHeader = req.headers.authorization;
    if (authHeader && authHeader.startsWith('Bearer ')) {
      const token = authHeader.slice(7);
      const cachedUser = casClient.getUserFromToken(token); // null unless enableTokenCache is on
      if (cachedUser) {
        req.casUser = cachedUser;
        return next();
      }

      // Validate with CAS server
      const validate = () => casClient.validateToken(token);
      const validation = casClient._cache ? casClient._cache.getOrValidate(token, validate) : validate();
      return validation.then((user) => {
        if (!user) return res.status(401).json({ error: 'Invalid or expired token' });

        return signIn(req, sessionKey, user, (err) => {
          if (err) return next(err);
          req.casUser = user;
          return next();
        });
      }).catch(() => res.status(401).json({ error: 'Authentication failed' }));
    }

    // Redirect to login
    if (req.accepts('html')) {
      const returnUrl = encodeURIComponent(req.originalUrl);
      return res.redirect(`${loginRoute}?return_url=${returnUrl}`);
    }
    return res.status(401).json({ error: 'Authentication required' });
  };
}

/**
 * Keep the user in the session, under a new session id: somebody who knew the id from before the
 * login must not end up in a signed-in session. Other data in the session is kept.
 */
function signIn(req, sessionKey, user, done) {
  const session = req.session;
  if (!session) return done();

  // Sessions that live in a cookie (cookie-session) have no id to change.
  if (typeof session.regenerate !== 'function') {
    session[sessionKey] = user;
    return done();
  }

  return session.regenerate((err) => {
    if (err) return done(err);
    const { cookie, ...data } = session;
    Object.assign(req.session, data, { [sessionKey]: user });
    return done();
  });
}

/**
 * CAS Role middleware for Express
 * Checks if authenticated user has the required role(s). One System sends no roles, so a middleware
 * of your own has to set `req.casUser.roles` between casAuth() and casRole().
 *
 * @param {CasClient} casClient
 * @param {...string} roles - Required roles (user needs ANY of these)
 * @returns {Function} Express middleware
 *
 * @example
 * app.use('/admin', casAuth(casClient), addRoles, casRole(casClient, 'admin', 'superadmin'));
 */
function casRole(casClient, ...roles) {
  return (req, res, next) => {
    if (!req.casUser) {
      return res.status(401).json({ error: 'Authentication required' });
    }

    if (casClient.userHasAnyRole(req.casUser, roles)) {
      return next();
    }

    return res.status(403).json({ error: 'Insufficient permissions' });
  };
}

module.exports = { casAuth, casRole };

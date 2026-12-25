'use strict';

/**
 * Just enough of Express and express-session to run the middleware over real HTTP. The package has
 * no dependency on either, so the tests do not add one. The session follows express-session:
 * regenerate() destroys the stored session, puts a new empty one with a new id on the request, and
 * reports back through a callback.
 */

const http = require('node:http');
const crypto = require('node:crypto');

class MiniSession {
  constructor(req, store) {
    this.cookie = { path: '/', httpOnly: true };
    Object.defineProperty(this, 'req', { value: req });
    Object.defineProperty(this, 'store', { value: store });
  }

  regenerate(callback) {
    const { req, store } = this;
    if (store.failRegenerate) {
      setImmediate(callback, new Error('session store is down'));
      return this;
    }
    store.sessions.delete(req.sessionID);
    req.sessionID = crypto.randomUUID();
    req.session = new MiniSession(req, store);
    setImmediate(callback);
    return this;
  }
}

/**
 * @param {Array<Function>} handlers - Express-style handlers, run in order.
 * @param {Object} [options]
 * @param {boolean} [options.sessions=true] - Attach a session to each request.
 */
async function startMiniApp(handlers, { sessions = true } = {}) {
  const store = { sessions: new Map(), failRegenerate: false };

  const server = http.createServer((req, res) => {
    req.originalUrl = req.url;
    req.accepts = (type) =>
      /\*\/\*/.test(req.headers.accept || '*/*') || (req.headers.accept || '').includes(type);
    res.status = (code) => {
      res.statusCode = code;
      return res;
    };
    res.json = (body) => {
      finish('application/json', JSON.stringify(body));
    };
    res.redirect = (location) => {
      res.statusCode = 302;
      res.setHeader('Location', location);
      finish('text/plain', '');
    };

    function finish(type, body) {
      if (sessions) {
        const { cookie, ...data } = req.session;
        if (Object.keys(data).length > 0) {
          store.sessions.set(req.sessionID, data);
          if (req.sessionID !== sentId) res.setHeader('Set-Cookie', `sid=${req.sessionID}; HttpOnly`);
        }
      }
      res.setHeader('Content-Type', type);
      res.end(body);
    }

    const sentId = /(?:^|; )sid=([^;]+)/.exec(req.headers.cookie || '')?.[1];
    if (sessions) {
      const known = store.sessions.has(sentId);
      req.sessionID = known ? sentId : crypto.randomUUID();
      req.session = new MiniSession(req, store);
      if (known) Object.assign(req.session, structuredClone(store.sessions.get(sentId)));
    }

    let index = 0;
    const next = (err) => {
      if (err) return res.status(500).json({ error: 'internal' });
      const handler = handlers[index++];
      if (!handler) return res.status(404).json({ error: 'not found' });
      try {
        return handler(req, res, next);
      } catch (error) {
        return next(error);
      }
    };
    next();
  });

  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  const url = `http://127.0.0.1:${server.address().port}`;
  return {
    url,
    store,
    get: (path, headers = {}) =>
      fetch(url + path, { redirect: 'manual', headers: { Accept: 'application/json', ...headers } }),
    close: () =>
      new Promise((resolve) => {
        server.closeAllConnections();
        server.close(resolve);
      }),
  };
}

/** The value of the session cookie set by a response, or null. */
function sessionIdFrom(response) {
  return /sid=([^;]+)/.exec(response.headers.get('set-cookie') || '')?.[1] ?? null;
}

module.exports = { startMiniApp, sessionIdFrom };

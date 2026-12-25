'use strict';

/**
 * A small CAS server for the tests. It behaves like the real one where it matters: a token is
 * issued for one user, is accepted once, and needs the right client credentials.
 */

const http = require('node:http');
const crypto = require('node:crypto');

const CLIENT_ID = 'test-client';
const CLIENT_SECRET = 'test-client-secret';

async function startStubCas() {
  const tokens = new Map(); // token -> { user, used }
  const waiting = [];
  const stub = {
    clientId: CLIENT_ID,
    clientSecret: CLIENT_SECRET,
    requests: [],
    /** Set to { status, body } to answer the validate call with something else. */
    override: null,
    /** Set to { status, location } to answer every call with a redirect. */
    redirect: null,
    /** Set to true to leave every call without an answer until release(). */
    hold: false,
    release() {
      stub.hold = false;
      for (const answer of waiting.splice(0)) answer();
    },

    issue(user = { id: 7, username: 'amira', email: 'amira@example.test' }) {
      const token = `eyJhbGciOiJIUzI1NiJ9.${crypto.randomBytes(24).toString('base64url')}.sig`;
      tokens.set(token, { user, used: false });
      return token;
    },

    validateCalls() {
      return stub.requests.filter((r) => r.url === '/api/validate-token');
    },
  };

  const server = http.createServer(async (req, res) => {
    let raw = '';
    for await (const chunk of req) raw += chunk;
    stub.requests.push({ method: req.method, url: req.url, headers: req.headers, raw });

    if (stub.hold) await new Promise((resolve) => waiting.push(resolve));
    if (stub.redirect) {
      const { status, location } = stub.redirect;
      return res.writeHead(status, location === undefined ? {} : { Location: location }).end();
    }

    const send = (status, body) => {
      res.writeHead(status, { 'Content-Type': 'application/json' });
      res.end(typeof body === 'string' ? body : JSON.stringify(body));
    };

    if (req.method === 'POST' && req.url === '/api/logout') return send(200, { success: true });
    if (req.method !== 'POST') return send(404, { error: 'Not found' });

    let body;
    try {
      body = JSON.parse(raw);
    } catch {
      return send(422, { error: 'Malformed request' });
    }
    if (body.client_id !== CLIENT_ID || body.client_secret !== CLIENT_SECRET) {
      return send(401, { error: 'Invalid client credentials' });
    }

    if (req.url === '/api/sso/token') {
      const token = stub.issue({ id: 9, username: body.username, email: `${body.username}@example.test` });
      return send(200, { token, redirect_url: `http://app.test/callback?token=${token}` });
    }

    if (req.url === '/api/validate-token') {
      if (stub.override) return send(stub.override.status, stub.override.body);
      const entry = tokens.get(body.token);
      if (!entry) return send(401, { error: 'Invalid or expired token' });
      if (entry.used) return send(401, { error: 'Token has already been used' });
      entry.used = true;
      return send(200, {
        valid: true,
        user: entry.user,
        expires_at: new Date(Date.now() + 8 * 3600 * 1000).toISOString(),
      });
    }

    return send(404, { error: 'Not found' });
  });

  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  stub.url = `http://127.0.0.1:${server.address().port}`;
  stub.close = () =>
    new Promise((resolve) => {
      server.closeAllConnections();
      server.close(resolve);
    });
  return stub;
}

module.exports = { startStubCas, CLIENT_ID, CLIENT_SECRET };

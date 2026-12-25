/**
 * Stands in for the app's backend (/api/auth/validate) and for the CAS server (/api/logout).
 * A token is accepted once, as by the real CAS server.
 */

const http = require('node:http');
const crypto = require('node:crypto');

async function startStubServer() {
  const unused = new Map(); // token -> user
  const stub = {
    requests: [],
    /** Set to { status, body } to answer the validate call with something else. */
    override: null,
    /** path -> promise that the answer waits for */
    waitFor: {},

    issue(user = { id: 7, username: 'amira', email: 'amira@example.test' }) {
      const token = `eyJhbGciOiJIUzI1NiJ9.${crypto.randomBytes(24).toString('base64url')}.sig`;
      unused.set(token, user);
      return token;
    },
  };

  const server = http.createServer(async (req, res) => {
    let raw = '';
    for await (const chunk of req) raw += chunk;
    stub.requests.push({ method: req.method, url: req.url, raw });

    const send = (status, body) => {
      res.writeHead(status, { 'Content-Type': 'application/json' });
      res.end(typeof body === 'string' ? body : JSON.stringify(body));
    };
    await stub.waitFor[req.url];
    if (req.url === '/api/logout') return send(200, { success: true });
    if (req.url !== '/api/auth/validate') return send(404, { error: 'Not found' });
    if (stub.override) return send(stub.override.status, stub.override.body);

    const { token } = JSON.parse(raw);
    const user = unused.get(token);
    unused.delete(token);
    return user ? send(200, { user }) : send(401, { error: 'Invalid or expired token' });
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

module.exports = { startStubServer };

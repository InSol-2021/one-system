/**
 * A stub CAS server and a stub backend of the integrator, on random ports of
 * 127.0.0.1. The CAS server accepts each token once and only with the client
 * secret, like the real one.
 */
import { randomBytes } from 'node:crypto';
import { createServer } from 'node:http';

const CLIENT_ID = 'test-client';
const CLIENT_SECRET = 'test-secret';

export const JANE = { id: 7, username: 'jane', email: 'jane@example.com' };

export async function startCas(t) {
  const unused = new Set();
  const cas = {
    logouts: [],
    /** A promise that the answer to a logout waits for. */
    logoutWaitsFor: null,
    issueToken() {
      const token = ['header', 'payload', randomBytes(12).toString('hex')].join('.');
      unused.add(token);
      return token;
    },
  };

  cas.url = await listen(t, async (req, res) => {
    const body = await readBody(req);

    if (req.url === '/api/logout') {
      cas.logouts.push({ headers: req.headers, body });
      await cas.logoutWaitsFor;
      return send(res, 200, { success: true });
    }

    const { token, client_id, client_secret } = JSON.parse(body);
    const accepted =
      client_id === CLIENT_ID && client_secret === CLIENT_SECRET && unused.delete(token);

    return accepted
      ? send(res, 200, { valid: true, user: JANE, expires_at: '2030-01-01T00:00:00Z' })
      : send(res, 401, { error: 'Invalid token' });
  });

  return cas;
}

/**
 * @param reply Turns the CAS answer into the backend's answer to the browser.
 *   By default it is passed on as it is. `{ status, body }`; a string body is
 *   sent unchanged, anything else as JSON.
 */
export async function startBackend(t, cas, reply = (answer) => answer) {
  const backend = {
    requests: [],
    /** A promise that the answer to a validation waits for. */
    answerWaitsFor: null,
  };

  const url = await listen(t, async (req, res) => {
    const { token } = JSON.parse(await readBody(req));
    // The stub runs in the same process as the "browser", so it can look at
    // the address bar at the moment the request arrives.
    backend.requests.push({ token, addressBar: globalThis.window?.location.href });

    const response = await fetch(`${cas.url}/api/validate-token`, {
      method: 'POST',
      body: JSON.stringify({ token, client_id: CLIENT_ID, client_secret: CLIENT_SECRET }),
    });
    const { status, body } = reply({ status: response.status, body: await response.json() });
    await backend.answerWaitsFor;
    send(res, status, body);
  });

  return Object.assign(backend, { url: `${url}/api/auth/validate` });
}

async function listen(t, handler) {
  const server = createServer(handler);
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  t.after(() => {
    server.closeAllConnections();
    server.close();
  });
  return `http://127.0.0.1:${server.address().port}`;
}

async function readBody(req) {
  let body = '';
  for await (const chunk of req) body += chunk;
  return body;
}

function send(res, status, body) {
  res.writeHead(status, { 'Content-Type': 'application/json' });
  res.end(typeof body === 'string' ? body : JSON.stringify(body));
}

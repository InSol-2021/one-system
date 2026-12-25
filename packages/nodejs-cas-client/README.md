# Node.js CAS Client

A Node.js package for signing in with **One System**, a CAS (Central Authentication Service) SSO server. The client works in every Node.js framework. The middleware is for Express.

## Features

- 🔐 **Secure SSO Authentication** — JWT token-based authentication
- 👥 **Role-Based Access Control** — Middleware for the roles that your application gives, see [Roles](#roles)
- ⚡ **Express Middleware** — Drop-in authentication & role middleware
- 🔄 **Token Caching** — Optional, for APIs that receive the same token on every request

## Installation

```bash
npm install @cas-system/node-cas-client
```

**Requirements:** Node.js >= 18. The package's only runtime dependency is `axios` (^1.23.0).

## Quick Start

### 1. Initialize the Client

```javascript
const CasClient = require('@cas-system/node-cas-client');

const cas = new CasClient({
  serverUrl: 'https://your-cas-server.com',
  clientId: 'your_client_id',
  clientSecret: 'your_client_secret',
  callbackUrl: 'https://your-app.com/cas/callback',
  // Optional
  timeout: 30000, // in milliseconds, for every request to the CAS server
  enableTokenCache: false, // see "Bearer tokens"
});
```

`serverUrl` must be the final address, with `https://`. Requests with the token and the client secret
do not follow redirects. If browsers reach the CAS server at another address than your server does,
set that one as `publicUrl`.

### 2. Express Middleware (Recommended)

```javascript
const express = require('express');
const session = require('express-session');
const CasClient = require('@cas-system/node-cas-client');
const { casAuth } = require('@cas-system/node-cas-client/src/middleware');

const app = express();
app.use(session({ secret: process.env.SESSION_SECRET, resave: false, saveUninitialized: false }));

const cas = new CasClient({
  serverUrl: process.env.CAS_SERVER_URL,
  clientId: process.env.CAS_CLIENT_ID,
  clientSecret: process.env.CAS_CLIENT_SECRET,
  callbackUrl: process.env.CAS_CALLBACK_URL,
});

// Protect routes. "/login" is a route of yours, see "Login, callback and logout".
const requireLogin = casAuth(cas, { loginRoute: '/login' });

app.get('/dashboard', requireLogin, (req, res) => {
  res.json({ user: req.casUser });
});
```

| Option of `casAuth()` | Default | Meaning |
|-----------------------|---------|---------|
| `loginRoute` | `/auth/login` | The route of your app that starts the login. Visitors who are not signed in are sent there, with the requested address as `return_url`. Requests that do not accept HTML get a 401 instead |
| `sessionKey` | `cas_user` | Where the user is in `req.session` |

#### Bearer tokens

`casAuth()` also accepts the SSO token as `Authorization: Bearer <token>`. The CAS server accepts a
token once, so the first request signs the user in and, if your app has sessions, puts the user
into the session. A second request that only has the token gets a 401.

If your callers have no session and send the same token on every request, create the client with
`enableTokenCache: true`. `casAuth()` then remembers the user of such a token for an hour.
Whoever gets hold of the token can use it for that long, so leave this off if you only need the
login callback. `validateToken()` always asks the CAS server and never fills the cache.

The cache belongs to one Node.js process. If your app runs in several processes or on several
servers, each of them has to ask the CAS server, which refuses the token the second time. Then send a
caller always to the same process, or use a session.

### 3. Login, callback and logout

```javascript
// Login
app.get('/login', (req, res) => {
  // One System always returns to the registered callback URL, so the requested page stays here.
  // Accept only paths of this app: anyone can write a link with another address.
  const page = String(req.query.return_url);
  req.session.return_to = /^\/(?![/\\\s])/.test(page) ? page : '/dashboard';
  res.redirect(cas.getLoginUrl());
});

// Callback
app.get('/cas/callback', async (req, res, next) => {
  const user = await cas.validateToken(req.query.token);
  // No redirect to /login here: that leads straight back to One System, again and again.
  if (!user) return res.status(401).send('The login did not work. <a href="/login">Try again</a>');

  // Change the session id at login. Keep the user, not the token: it has been used up.
  const page = req.session.return_to || '/dashboard';
  req.session.regenerate((err) => {
    if (err) return next(err);
    req.session.cas_user = user;
    res.redirect(page);
  });
});

// Logout
app.post('/logout', (req, res, next) => {
  // End your own session first, so that a slow CAS server keeps nobody signed in.
  req.session.destroy((err) => {
    if (err) return next(err);
    cas.logout(); // Nothing has to wait for this. It logs its errors itself.
    res.redirect('/');
  });
});
```

Signing out of your application does not end the session at One System. To end that too, send the
browser to `{CAS URL}/auth/logout`, where the person confirms it. For example, put a link on the page
that people see after signing out:

```html
<a href="https://your-cas-server.com/auth/logout">Also sign out of One System</a>
```

### 4. Generate SSO Token (Server-to-Server)

```javascript
const tokenData = await cas.generateSSOToken('john_doe');
if (tokenData) {
  // Both sign john_doe in, so do not store or log them.
  const { token, redirect_url } = tokenData;
}
```

## What the CAS server sends

The user has the fields `id`, `username` and `email`.

### Roles

One System does not send roles. `casRole()` and the role checks of the client refuse everybody unless
your application adds `roles` to the user itself. Do that between `casAuth()` and `casRole()`:

```javascript
const { casRole } = require('@cas-system/node-cas-client/src/middleware');

// In a real application, a query of your database.
const ROLES = { 7: ['admin'] };

function addRoles(req, res, next) {
  req.casUser = { ...req.casUser, roles: ROLES[req.casUser.id] || [] };
  next();
}

app.get('/admin', requireLogin, addRoles, casRole(cas, 'admin'), (req, res) => {
  res.json({ message: 'Admin area', user: req.casUser });
});
```

### Linked accounts

People can connect their One System account with an account they already have in your application. One
System then sends the name of that account in both `username` and `email`, together with
`is_linked: true`. So `email` is not always an address. Look for an existing account of your own by name
only if `is_linked` is `true`; otherwise recognise people by `id`, which never changes.

## Configuration

### Environment Variables

The package does not read environment variables itself. The examples above use these:

```env
CAS_SERVER_URL=https://your-cas-server.com
CAS_CLIENT_ID=your_client_id
CAS_CLIENT_SECRET=your_client_secret
CAS_CALLBACK_URL=https://your-app.com/cas/callback
SESSION_SECRET=a_long_random_value
```

### Options without a use

`enableSignatureValidation` and `signatureSecret` add an HMAC signature to each request. One System does
not check it, so you do not need them.

`verifySsl` has no effect: TLS certificates are always checked. To trust a private certificate
authority, set `NODE_EXTRA_CA_CERTS`.

## API Reference

| Method | Description |
|--------|-------------|
| `getLoginUrl()` | Generate CAS SSO login URL |
| `generateSSOToken(username)` | Generate SSO token via client credentials |
| `validateToken(token)` | Ask the CAS server to check a token; returns the user or `null` |
| `getUserFromToken(token)` | Get the user of a Bearer token that `casAuth()` remembers; `null` unless `enableTokenCache` is on. Not for login callbacks |
| `logout(token?)` | Tell the CAS server about a logout, and forget the given Bearer token. This does not end the user's session at the CAS server |
| `userHasRole(user, role)` | Check single role |
| `userHasAnyRole(user, roles)` | Check any of roles |
| `userHasAllRoles(user, roles)` | Check all roles |

## What this SDK stores

| Where | What | How long | How to turn it off |
|-------|------|----------|--------------------|
| Your session, key `cas_user` (or your `sessionKey`), when `casAuth()` accepts a Bearer token | The user from the CAS server (`id`, `username`, `email`, and `is_linked` for a linked account) | As long as your session lasts | Use `casAuth()` on routes without sessions |
| Memory of the Node.js process, only with `enableTokenCache: true` | The SHA-256 hash of each Bearer token and its user, at most 10,000 | 1 hour, or until `logout(token)` or a restart | Off by default |

The token itself is never stored or logged. Your own callback decides what your session keeps.

## Upgrading from 1.0.0

- **A Bearer token works once.** Before, every validated token was accepted for another 60 minutes,
  including a used one copied from the URL of a login callback. If your API callers repeat
  the same token, set `enableTokenCache: true`.
- **Do not keep the token in the session.** The README of 1.0.0 stored it as
  `req.session.cas_token`. Remove that line, and call `cas.logout()` without a token.
- **`casAuth()` changes the session id** when it signs in the user of a Bearer token. The other
  data in the session is kept.
- **`getUserFromToken()` returns `null`** unless `enableTokenCache` is on and `casAuth()` has accepted the
  token. `validateToken()` no longer fills the cache.
- **Redirects of the CAS server are refused.** If the log shows one, set `serverUrl` to the final
  address. Before, the client secret was sent on to the new address.
- **Every request to the CAS server has a time limit.** `timeout: 0` or an undefined value now means the
  default of 30 seconds, not "no limit".
- **Requests are not signed without a `signatureSecret`.** Before, a fixed secret that is part of the
  published code was used.
- **`validateToken()` needs `valid: true` and a user with `id` and `username`** in the answer of the CAS
  server.
- **Error messages in your log** contain only the HTTP status or the error code.

## License

MIT

# JavaScript CAS Client (Browser)

A lightweight JavaScript SDK for browser-based CAS SSO integration. No build tools required — works with a simple `<script>` tag (UMD: exposes a global `CasClient`, and is `require()`-able via CommonJS).

## Features

- 🔐 **SSO Login/Logout** — One-click login redirects
- 🔄 **Token Handling** — Extract tokens from callback URLs and remove them from the address bar
- 🛡️ **Backend Validation** — Send tokens to your server for secure validation
- 👥 **Role Checking** — Client-side role-based UI control
- 📦 **Zero Dependencies** — Pure vanilla JavaScript, UMD compatible
- 💾 **Session Storage** — Persists user data across page navigations (can be turned off)

> **⚠️ Important:** Never validate tokens in the browser. This SDK sends tokens to your backend for server-side validation.

## Installation

### npm

```bash
npm install @cas-system/js-cas-client
```

### Script tag

The SDK is one file without dependencies. Copy it from the npm package to your own site, and include
it from there. Copy it again after each update of the package.

```bash
cp node_modules/@cas-system/js-cas-client/src/cas-client.js public/js/cas-client.js
```

```html
<script src="/js/cas-client.js"></script>
```

## Quick Start

### 1. Initialize

```html
<script src="/js/cas-client.js"></script>
<script>
  var cas = new CasClient({
    serverUrl: 'https://your-cas-server.com',
    clientId: 'your_client_id',
    callbackUrl: 'https://your-app.com/cas/callback',  // The address registered for this client
    backendValidateUrl: '/api/auth/validate',  // Your backend endpoint
    persistUser: true,  // Optional. false: keep the user in memory only
  });
</script>
```

### 2. Login Button

```html
<button onclick="cas.login()">Login with CAS</button>

<!-- Or with a return URL -->
<button onclick="cas.login('/dashboard')">Login</button>
```

### 3. Callback Page

```html
<!-- On your callback page (e.g., /cas/callback) -->
<script>
  cas.handleCallback().then(function(user) {
    if (user) {
      console.log('Welcome,', user.username);
      // replace(): the Back button then skips this page
      window.location.replace(cas.consumeReturnUrl() || '/dashboard');
    } else {
      alert('Login failed');
      window.location.replace('/login');
    }
  });
</script>
```

When the address has no token, for example after a reload of this page, `handleCallback()` gives the
user who is already signed in.

### 4. Protected Pages

```html
<script>
  if (!cas.isAuthenticated()) {
    cas.login(window.location.href);
  } else {
    document.getElementById('username').textContent = cas.getUser().username;

    // Role-based UI, see "Roles" below
    if (cas.userHasRole('admin')) {
      document.getElementById('admin-panel').style.display = 'block';
    }
  }
</script>
```

### 5. Logout

```html
<button onclick="cas.logout('/')">Logout</button>
```

`logout()` first forgets the user in this browser. Then it tells One System, and opens the address you
give. It also does so when One System does not answer within 10 seconds. The address must be on your
own site. Without one, or with any other address, the start page of your site opens.

**Signing out of your application does not end the session at One System.** To end that too, send the
browser to `{CAS URL}/auth/logout`, where the person confirms it. For example, put a link on the page
that opens after the sign-out:

```html
<a href="https://your-cas-server.com/auth/logout">Also sign out of One System</a>
```

`logout()` also calls `POST {CAS URL}/api/logout`. That ends the session at One System only if both of
these are true:

- Your application and One System are on the same site, like `app.example.com` and `sso.example.com`.
  From another site, the browser does not send the cookie of One System along. The request then
  changes nothing, although it is answered with success.
- The origin of your application is in `CORS_ALLOWED_ORIGINS` of One System.

## API Reference

| Method | Description |
|--------|-------------|
| `login(returnUrl?)` | Redirect to CAS login (stashes `returnUrl`, an address of your site, for after the callback) |
| `getLoginUrl()` | Get login URL without redirect |
| `consumeReturnUrl()` | Read + clear the `returnUrl` stashed by `login()` |
| `handleCallback()` | Extract + validate token on callback page. Without a token: the user who is already signed in |
| `extractTokenFromUrl()` | Read the token from the URL query string and remove it from the address bar |
| `validateTokenViaBackend(token)` | Send token to backend for validation |
| `getUser()` | Get stored user data |
| `isAuthenticated()` | Check if user is logged in |
| `logout(redirectUrl?)` | Forget the user, tell One System, then open `redirectUrl`, an address of your site |
| `userHasRole(role)` | Check single role |
| `userHasAnyRole(roles)` | Check any of roles |
| `userHasAllRoles(roles)` | Check all roles |

## Backend Validation Contract

This browser SDK never holds your `client_secret` and never validates tokens itself.
`validateTokenViaBackend(token)` POSTs `{ "token": "<jwt>" }` to your `backendValidateUrl`.
Your backend must then validate the token **server-to-server** against the CAS server:

```
POST {CAS_BASE}/api/validate-token        Content-Type: application/json
{ "token": "<jwt>", "client_id": "...", "client_secret": "..." }

200 → { "valid": true, "user": { "id", "username", "email" }, "expires_at": "..." }
401 → { "error": "<message>" }
```

Accept only a reply with status 200, with `valid` exactly `true`, and with a `user` that has an `id`
and a `username`. Do not follow redirects, because they would take your client secret to another
address. Set a time limit for the request, for example 10 seconds.

The token is **single-use** — validate it once, then establish your own app session. Your
backend endpoint should return a JSON body containing a `user` object back to the browser.
The SDK accepts it only with an `id` and a `username`. If the body also has a `valid` field, it must
be `true`.

### Linked accounts

People can connect their One System account with an account they already have in your application. One
System then sends the name of that account in both `username` and `email`, together with
`is_linked: true`. So `email` is not always an address. Look for an existing account of your own by
name only if `is_linked` is `true`. Otherwise recognise people by `id`, which never changes.

### Roles

One System does not send roles. `userHasRole()`, `userHasAnyRole()` and `userHasAllRoles()` refuse
everybody unless your application adds a role to the user itself. Your backend can do that in its
answer to the browser:

```json
{ "user": { "id": 7, "username": "jane", "email": "jane@example.com", "roles": ["admin"] } }
```

## What this SDK stores

| Where | What | How long | How to turn it off |
|-------|------|----------|--------------------|
| `sessionStorage`, key `cas_user` | The `user` object from your backend. Every script on your site can read it | Until `logout()`, or until the tab is closed | `persistUser: false`. The user is then gone after each page load, so ask your backend who is signed in |
| `sessionStorage`, key `cas_return_url` | The address passed to `login(returnUrl)` | Until `consumeReturnUrl()`, `logout()` or the next `login()` | Call `login()` without an address |

The token is never stored. `extractTokenFromUrl()` and `handleCallback()` remove it from the address
bar and keep it in memory until your backend has accepted it.

`isAuthenticated()` and the role methods only read this stored user. Use them to show or hide parts
of a page, and check the session on your backend for every request. `logout()` does not end that
session: call your own logout endpoint first.

## Upgrading from 1.0.0

- **The token disappears from the address bar** as soon as it is read. Other parameters and the hash
  stay. If your code reads the token from `location.search` itself, use `extractTokenFromUrl()`: it
  returns the token on this page until it has been validated. Reloading the callback page
  no longer sends it again.
- **`login()` and `consumeReturnUrl()` ignore addresses on other sites.** To go to another site
  after login, do so in your own code after `handleCallback()`.
- **`validateTokenViaBackend()` returns `null`** when `user` has no `id` or no `username`, or when your
  backend sends a `valid` field that is not `true`. A `cas_user` entry without them, for example one
  that your own code wrote, does not count either.
- **`handleCallback()` without a token returns the user who is already signed in.** It returned `null`.
- **`login('checkout')` means the page next to the one that calls it**, as in a link. It was looked up
  next to the callback page. Addresses that start with `/` stay as they are.
- **`logout()` opens only addresses of your own site.** For any other address it opens your start page.
- A `cas_token` entry that an older version left in `sessionStorage` or `localStorage` is deleted.

## License

MIT

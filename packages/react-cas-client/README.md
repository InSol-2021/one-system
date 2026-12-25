# @cas-system/react-cas-client

React SDK for integrating with the **One System CAS (Central Authentication System)** server. Provides hooks, components, and a context provider for seamless SSO authentication in React 18+ applications.

## Features

- 🔐 **SSO Login Flow** — Redirect-based login via the CAS server
- 🛡️ **Secure by Design** — Token validation is always delegated to your backend; secrets never reach the browser
- ⚛️ **React 18+ Hooks & Context** — `useCasAuth`, `useCasUser`, and `<CasProvider>`
- 🚪 **Route Protection** — `<CasProtectedRoute>` with role-based access control
- 🌳 **Tree-Shakeable** — Named exports only, `sideEffects: false`
- 📦 **Zero Dependencies** — Only peer-depends on `react >=18.2`

---

## Installation

```bash
npm install @cas-system/react-cas-client
# or
yarn add @cas-system/react-cas-client
# or
pnpm add @cas-system/react-cas-client
```

> **Peer dependency:** `react >= 18.2`

### Compatibility

| Requirement      | Version                                        |
| ---------------- | ---------------------------------------------- |
| React (peer)     | `>= 18.2`                                       |
| Built with       | TypeScript `5.x`                                 |
| Reference sample | Vite `6`, React `18.3`, Node `24`               |

---

## Quick Start

### 1. Wrap your app with `<CasProvider>`

```tsx
import { CasProvider } from '@cas-system/react-cas-client';

const casConfig = {
  serverUrl: 'https://cas.example.com',
  clientId: 'my-app',
  callbackUrl: 'https://myapp.com/auth/callback', // the callback URL registered for your client
  backendValidateUrl: '/api/auth/validate',
};

function App() {
  return (
    <CasProvider
      config={casConfig}
      onAuthSuccess={() => console.log('Signed in')}
      onAuthError={(err) => console.error('Auth failed:', err)}
    >
      <YourApp />
    </CasProvider>
  );
}
```

### 2. Use hooks in any component

```tsx
import { useCasAuth } from '@cas-system/react-cas-client';

function Header() {
  const { user, isAuthenticated, isLoading, login, logout } = useCasAuth();

  if (isLoading) return <p>Loading…</p>;

  if (!isAuthenticated) {
    return <button onClick={() => login()}>Sign in</button>;
  }

  return (
    <div>
      Welcome, {user?.username}!
      <button onClick={() => logout()}>Sign out</button>
    </div>
  );
}
```

### 3. Protect routes

```tsx
import { CasProtectedRoute } from '@cas-system/react-cas-client';

function AppRoutes() {
  return (
    <Routes>
      <Route path="/" element={<HomePage />} />
      <Route
        path="/dashboard"
        element={
          <CasProtectedRoute fallback={<Spinner />}>
            <Dashboard />
          </CasProtectedRoute>
        }
      />
      <Route
        path="/admin"
        element={
          <CasProtectedRoute
            roles={['admin']}
            unauthorizedComponent={<Forbidden />}
            fallback={<Spinner />}
          >
            <AdminPanel />
          </CasProtectedRoute>
        }
      />
    </Routes>
  );
}
```

Whoever is not signed in is sent to One System. The address of the page is kept for later, see step 4.

One System does not send roles. Role checks refuse everybody unless your application adds a role to the
user itself. Your backend can do that in its reply, see
[the validate endpoint](#backend-validate-endpoint-express-example).

> **This decides what the page shows. It does not protect data**, because people can change what their
> own browser stores. Let your backend start a session when it has validated the token, and check that
> session in every API request.

### 4. Add the callback page

One System always returns to the callback URL that is registered for your client. `<CasProvider>`
handles the token there. Your page then opens the address that the person asked for:

```tsx
import { useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useCasAuth } from '@cas-system/react-cas-client';

function AuthCallback() {
  const { isAuthenticated, isLoading, login, consumeReturnUrl } = useCasAuth();
  const navigate = useNavigate();

  useEffect(() => {
    if (isAuthenticated) {
      navigate(consumeReturnUrl() ?? '/dashboard', { replace: true });
    }
  }, [isAuthenticated, consumeReturnUrl, navigate]);

  if (isLoading || isAuthenticated) return <p>Signing you in…</p>;

  return (
    <p>
      The sign-in did not work. <button onClick={() => login()}>Try again</button>
    </p>
  );
}
```

`consumeReturnUrl()` gives an address of your app, like `/orders?page=2`, or `null`. If your router has a
base path, remove that path from the address first, because the router adds it again. If your router keeps
the page in the hash (`/#/orders`), give it only the part after `#`.

---

## How It Works

```
┌──────────┐     1. login()      ┌────────────┐
│  React   │ ──────────────────► │ CAS Server │
│   App    │                     │ /sso/login  │
└──────────┘                     └─────┬──────┘
     ▲                                 │
     │  4. User + session established  │ 2. User authenticates
     │                                 │
┌────┴─────┐   3. POST /validate ┌────▼──────┐
│  React   │ ◄────────────────── │ Your      │
│   App    │ ──────────────────► │ Backend   │
│ callback │    { token }        │           │
└──────────┘                     └───────────┘
```

1. **`login()`** redirects the browser to the CAS SSO login page.
2. The user authenticates on the CAS server.
3. CAS redirects back to the callback URL that is registered for your client, with `?token=JWT_TOKEN`.
4. `<CasProvider>` automatically takes the token out of the URL and sends it to your backend (`backendValidateUrl`) for validation.
5. Your backend calls `POST {casServerUrl}/api/validate-token` with `{ token, client_id, client_secret }` and returns the user object.
6. The SDK stores the user in `sessionStorage` and updates React state. It does not store the token, which works only once.

> **Security:** The `client_secret` never leaves your backend. The browser only sends the JWT to *your* backend, which proxies the validation request.

---

## Configuration

### `CasConfig`

| Property             | Type     | Required | Description                                                                 |
| -------------------- | -------- | -------- | --------------------------------------------------------------------------- |
| `serverUrl`          | `string` | ✅       | Base URL of the CAS server (no trailing slash)                              |
| `clientId`           | `string` | ✅       | OAuth client ID registered with the CAS server                             |
| `callbackUrl`        | `string` | Recommended | The callback URL that is registered for your client. With it, the SDK handles `?token=` only on this page, and leaves a `token` parameter of your own app alone, for example in an invitation link. Without it, every page counts as the callback page. |
| `backendValidateUrl` | `string` | To sign in | Your backend endpoint for token validation (e.g. `/api/auth/validate`). It may reply with the user, or with the CAS server's own reply `{ valid: true, user }`. |
| `persistUser`        | `boolean` | No      | Keep the user in `sessionStorage`, so that a page reload stays signed in. Default `true`. |
| `persistToken`       | `boolean` | No      | Keep the SSO token in `sessionStorage` too. Default `false`. See [What this SDK stores](#what-this-sdk-stores). |

---

## API Reference

### Provider

#### `<CasProvider>`

Wrap your app to provide CAS authentication context.

| Prop            | Type                      | Description                               |
| --------------- | ------------------------- | ----------------------------------------- |
| `config`        | `CasConfig`               | CAS configuration (required)              |
| `children`      | `ReactNode`               | Child components                          |
| `onAuthSuccess` | `(user: CasUser) => void` | Callback after successful authentication  |
| `onAuthError`   | `(error: string) => void` | Callback when authentication fails        |

---

### Hooks

#### `useCasAuth()`

Returns the full authentication state and actions.

```ts
const {
  user,            // CasUser | null
  isAuthenticated, // boolean
  isLoading,       // boolean
  error,           // string | null
  login,           // (returnUrl?: string) => void
  consumeReturnUrl, // () => string | null
  logout,          // (redirectUrl?: string) => Promise<void>
  hasRole,         // (role: string) => boolean
  hasAnyRole,      // (roles: string[]) => boolean
} = useCasAuth();
```

- `login(returnUrl)` keeps `returnUrl`, an address of your app, for the callback page. Without it, that is
  the current page.
- `consumeReturnUrl()` reads this address and deletes it. Call it in an effect, as in step 4 above.
- `error` is set when a token was refused. A user who was signed in before stays signed in.

#### `useCasUser()`

Returns just user data and role helpers (no login/logout actions).

```ts
const {
  user,            // CasUser | null
  isAuthenticated, // boolean
  isLoading,       // boolean
  hasRole,         // (role: string) => boolean
  hasAnyRole,      // (roles: string[]) => boolean
  hasAllRoles,     // (roles: string[]) => boolean
} = useCasUser();
```

---

### Components

#### `<CasProtectedRoute>`

Protects children behind authentication. Redirects to CAS login if unauthenticated.

| Prop                    | Type        | Description                                           |
| ----------------------- | ----------- | ----------------------------------------------------- |
| `children`              | `ReactNode` | Content to render when authenticated                  |
| `fallback`              | `ReactNode` | Shown while a token is validated, and after a sign-in that failed (default: `null`) |
| `roles`                 | `string[]`  | Required roles (user needs at least one)              |
| `unauthorizedComponent` | `ReactNode` | Shown when user lacks roles (default: `fallback`)     |

After a sign-in that failed on the same page, nobody is redirected, because that could go on for ever.
This matters if your callback page is protected too. Let `fallback` then show `error` from
`useCasAuth()` and a button that calls `login()`.

#### `<CasLoginButton>`

A button that triggers CAS login on click. Accepts all standard `<button>` attributes.

| Prop        | Type        | Description                                    |
| ----------- | ----------- | ---------------------------------------------- |
| `returnUrl` | `string`    | Address of your app to open after login (default: the current page) |
| `className` | `string`    | CSS class name(s)                              |
| `children`  | `ReactNode` | Button content (default: `"Sign in"`)          |
| `...rest`   | `ButtonHTMLAttributes` | Any standard button HTML attribute  |

```tsx
<CasLoginButton className="btn btn-primary">
  🔑 Log in with SSO
</CasLoginButton>
```

---

### Core Client

#### `CasClient`

Low-level client class for advanced use cases. Most users should use the hooks/provider instead.

```ts
import { CasClient } from '@cas-system/react-cas-client';

const client = new CasClient({
  serverUrl: 'https://cas.example.com',
  clientId: 'my-app',
  callbackUrl: 'https://myapp.com/auth/callback',
  backendValidateUrl: '/api/auth/validate',
});

// Build login URL
const url = client.getLoginUrl();

// Redirect to CAS login, and keep an address for afterwards
client.login('/dashboard');

// Extract token from callback URL
const token = client.extractTokenFromUrl();

// Validate token via backend
const user = await client.validateTokenViaBackend(token);

// Full callback flow (extract + clean URL + validate + store the user).
// Without a token: the user who is already signed in, or null
const user = await client.handleCallback();

// The address that login() kept. Reads and deletes it
client.consumeReturnUrl(); // string | null

// Session management
client.getUser();          // CasUser | null
client.getToken();         // string | null, always null after a page reload
client.isAuthenticated();  // boolean

// Sign out, then open a page of your app
await client.logout('/login');

// Role checks
client.userHasRole('admin');
client.userHasAnyRole(['admin', 'editor']);
client.userHasAllRoles(['admin', 'editor']);
```

---

## Types

### `CasUser`

```ts
interface CasUser {
  id: string | number;   // One System sends a number
  username: string;
  email: string;
  is_linked?: boolean;   // see "Linked accounts"
  roles?: string[];      // only if your backend adds them
}
```

### `CasAuthState`

```ts
interface CasAuthState {
  user: CasUser | null;
  isAuthenticated: boolean;
  isLoading: boolean;
  error: string | null;
}
```

---

## Examples

### Custom Login Flow

```tsx
import { useCasAuth } from '@cas-system/react-cas-client';

function LoginPage() {
  const { login, isAuthenticated, error } = useCasAuth();

  if (isAuthenticated) {
    return <Navigate to="/dashboard" replace />;
  }

  return (
    <div className="login-page">
      <h1>Welcome</h1>
      {error && <p className="error">{error}</p>}
      <button onClick={() => login('/dashboard')}>
        Sign in with SSO
      </button>
    </div>
  );
}
```

### Role-Based UI

This works only if your backend adds roles to the user. One System does not send any.

```tsx
import { useCasUser } from '@cas-system/react-cas-client';

function Sidebar() {
  const { user, hasRole, hasAnyRole } = useCasUser();

  return (
    <nav>
      <a href="/dashboard">Dashboard</a>
      {hasAnyRole(['admin', 'manager']) && (
        <a href="/reports">Reports</a>
      )}
      {hasRole('admin') && (
        <a href="/admin">Admin Panel</a>
      )}
    </nav>
  );
}
```

### Backend Validate Endpoint (Express Example)

Your backend needs an endpoint that proxies token validation:

```ts
// server/routes/auth.ts
app.post('/api/auth/validate', async (req, res) => {
  try {
    const response = await fetch(`${CAS_SERVER_URL}/api/validate-token`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      redirect: 'error', // the client secret goes to this address only
      signal: AbortSignal.timeout(10_000),
      body: JSON.stringify({
        token: req.body.token,
        client_id: process.env.CAS_CLIENT_ID,
        client_secret: process.env.CAS_CLIENT_SECRET,
      }),
    });

    // CAS responds with { valid, user: { id, username, email }, expires_at }.
    const { valid, user } = await response.json();
    if (response.status !== 200 || valid !== true || !user?.id || !user.username) {
      return res.status(401).json({ error: 'Invalid token' });
    }

    // Start a session of your own here. If your app has roles, add them:
    // res.json({ ...user, roles: await rolesOf(user.id) });
    res.json(user);
  } catch (error) {
    console.error('One System could not be asked:', error.cause?.message ?? error.name);
    res.status(502).json({ error: 'The sign-in is not available' });
  }
});
```

**Linked accounts.** People can connect their One System account with an account they already have in your
application. One System then sends the name of that account in both `username` and `email`, together with
`is_linked: true`. So `email` is not always an address. Look for an existing account of your own by name
only if `is_linked` is `true`. Otherwise recognise people by `id`, which never changes.

### Sign-out

```tsx
<button onClick={() => logout('/bye')}>Sign out</button>
```

`logout()` first forgets the user in this browser. Then it tells One System, and opens the address you
give. It also does so when One System does not answer within 10 seconds. The address must belong to your
app, otherwise the start page opens. Without an address the page is loaded again. On a protected page
that starts a new sign-in, so give the address of a public page. If your backend has a session of its
own, end that too.

**Signing out of your application does not end the session at One System.** To end that too, send the
browser to `{CAS URL}/auth/logout`, where the person confirms it. For example, put a link on the page that
opens after the sign-out:

```tsx
<a href="https://cas.example.com/auth/logout">Also sign out of One System</a>
```

`logout()` also calls `POST {CAS URL}/api/logout`. From another site that changes nothing, although the
answer is a success, because the browser does not send the cookie of One System along. Between addresses of
the same site, like `app.example.com` and `sso.example.com`, it ends the session at One System, if the
origin of your application is in `CORS_ALLOWED_ORIGINS` of One System.

### Using with React Router

```tsx
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { CasProvider, CasProtectedRoute } from '@cas-system/react-cas-client';

function App() {
  return (
    <CasProvider config={casConfig}>
      <BrowserRouter>
        <Routes>
          <Route path="/" element={<Home />} />
          <Route path="/auth/callback" element={<AuthCallback />} />
          <Route
            path="/dashboard/*"
            element={
              <CasProtectedRoute fallback={<Loading />}>
                <DashboardRoutes />
              </CasProtectedRoute>
            }
          />
        </Routes>
      </BrowserRouter>
    </CasProvider>
  );
}

```

`AuthCallback` is the component from [step 4](#4-add-the-callback-page). Its path must be the callback URL
that is registered for your client.

Keep `<CasProvider>` outside the router. A router copies the address when it is created, so with the
router outside, `useLocation()` on the callback page still contains the token. For the same reason,
call `createBrowserRouter()` in a component below `<CasProvider>`, for example with
`useState(() => createBrowserRouter(routes))`.

---

## What this SDK stores

| Where | What | How long | How to turn it off |
| ----- | ---- | -------- | ------------------ |
| `sessionStorage`, key `cas_user` | The user that your backend returned, as JSON | Until `logout()`, or until the browser tab is closed | `persistUser: false`. The user is then kept in memory, and a page reload signs the user out of your app |
| `sessionStorage`, key `cas_return_url` | The address to open after the sign-in | Until `consumeReturnUrl()` or `logout()`, or until the browser tab is closed. The next `login()` replaces it | Not possible |
| Memory of the page | The SSO token, for `getToken()` | Until `logout()`, or until the page is reloaded or left | Not possible |
| `sessionStorage`, key `cas_token`, only with `persistToken: true` | The SSO token | Until `logout()`, or until the browser tab is closed | Off by default |

If the browser blocks `sessionStorage`, the user is kept in memory. The SDK sets no cookies and logs
nothing.

The token works only once, and your backend uses it up when it validates it. It arrives in the callback
URL, so it can still appear in the access log of the server that delivers your callback page.

## Upgrading from 1.0.1

- **The token is no longer in `sessionStorage`.** `getToken()` returns it until the page is reloaded,
  and `null` after that. The SDK deletes a `cas_token` that an older version left. If your app sends the
  SSO token as a `Bearer` credential after a reload, set `persistToken: true`. Any script on your pages
  can then read it.
- **The token leaves the URL before your components render.** On the callback page, components inside
  `<CasProvider>` no longer see `?token=`. Before, it stayed in the URL during the validation, and also
  after a failed one.
- **The callback page sends a token to your backend once.** After a failed validation, a reload or a
  second `handleCallback()` does not try the same token again. Call `login()` to get a new one.
- **`valid` must be `true`.** If your backend passes on the reply of the CAS server,
  `{ valid: true, user }`, the SDK now takes the user out of it. Any other `valid`, and a reply without a
  user, is a failure. Before, every reply with a success status counted as the user.
- **Error messages contain only the HTTP status**, no longer the reply of your backend.
- **With `callbackUrl`, the SDK handles `?token=` only on that page.** Before, it took the parameter on
  every page. Check that `callbackUrl` is the address that is registered for your client.
- **A refused token no longer signs out** a user who was signed in.
- **A user needs an `id` and a `username`.** A reply without them is a failure.
- **`CasUser.id` has the type `string | number`**, because One System sends a number. If TypeScript now
  reports your code, use `String(user.id)`.
- **`login()` keeps the address of the page.** To open it after the sign-in, call `consumeReturnUrl()` on
  your callback page.
- **`handleCallback()` without a token returns the user who is already signed in.** It returned `null`.
- **`<CasProtectedRoute>` no longer redirects in two cases.** After a sign-in that failed on the same page,
  it shows `fallback`. A signed-in user without the required role sees `unauthorizedComponent`, or else
  `fallback`.
- **`logout()` signs out at once**, and waits for One System for 10 seconds at most. It opens only addresses
  of your own app. For any other address it opens the start page.

---

## License

MIT

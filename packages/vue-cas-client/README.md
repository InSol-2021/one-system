# @cas-system/vue-cas-client

> Vue 3 CAS (Central Authentication System) Client SDK — composables, plugin, router guards, Pinia store, and components for seamless SSO integration.

---

## Table of Contents

- [Features](#features)
- [Installation](#installation)
- [Auth Flow](#auth-flow)
- [Quick Start](#quick-start)
- [Plugin Setup](#plugin-setup)
- [Composables](#composables)
  - [useCasAuth](#usecasauth)
  - [useCasUser](#usecasuser)
- [Vue Router Integration](#vue-router-integration)
- [Pinia Store](#pinia-store)
- [CasProtectedView Component](#casprotectedview-component)
- [Backend Setup](#backend-setup)
- [Sign-out](#sign-out)
- [API Reference](#api-reference)
- [Examples](#examples)
- [What this SDK stores](#what-this-sdk-stores)
- [Upgrading from 1.0.0](#upgrading-from-100)

---

## Features

- 🔐 **SSO Login / Logout** — redirect-based CAS authentication flow
- 🧩 **Vue 3 Plugin** — `app.use(CasPlugin, config)` for app-level setup
- ⚡ **Composables** — `useCasAuth()` and `useCasUser()` with full reactivity
- 🛡️ **Router Guards** — factory-based `beforeEach` guard with role support
- 📦 **Pinia Store** — optional store for Pinia-based state management
- 🎰 **Slot Component** — `<CasProtectedView>` for declarative access control
- 🌳 **Tree-Shakeable** — named exports only, import what you need
- 🔒 **Secure by Design** — tokens are validated server-side only
- 📝 **TypeScript First** — complete type definitions and JSDoc

---

## Installation

```bash
# npm
npm install @cas-system/vue-cas-client

# yarn
yarn add @cas-system/vue-cas-client pinia

# pnpm
pnpm add @cas-system/vue-cas-client
```

### Peer Dependencies

| Package      | Version | Required |
| ------------ | ------- | -------- |
| `vue`        | ≥ 3.4   | ✅ Yes   |
| `pinia`      | ≥ 2.2   | ✅ Yes, also if you do not use the store. npm and pnpm install it by themselves |
| `vue-router` | ≥ 4.4   | Only for `createCasAuthGuard()` |

---

## Auth Flow

```
┌──────────┐     1. login()      ┌────────────┐
│  Vue App │ ──────────────────▶ │ CAS Server │
│          │                     │ /sso/login  │
└──────────┘                     └─────┬──────┘
                                       │
                         2. User authenticates
                                       │
                                       ▼
┌──────────┐   3. Redirect with   ┌────────────┐
│  Vue App │ ◀───── ?token=JWT ── │ CAS Server │
│ /callback│                      └────────────┘
└────┬─────┘
     │
     │  4. POST token to backend
     ▼
┌──────────┐   5. Validate via         ┌────────────┐
│ Your     │ ─ POST /api/validate-token ▶│ CAS Server │
│ Backend  │   { token, client_id,     │            │
│          │     client_secret }       │            │
│          │ ◀ { valid, user,          │            │
│          │     expires_at } ─────────│            │
└────┬─────┘                           └────────────┘
     │
     │  6. Return validated user
     ▼
┌──────────┐
│  Vue App │  ← user stored in sessionStorage
│          │
└──────────┘
```

> **Security**: The JWT is **never** validated in the browser. Your backend
> receives the token, combines it with `client_id` + `client_secret`, and
> forwards it to the CAS server. This prevents exposing the `client_secret`.

---

## Quick Start

### 1. Install the plugin

```ts
// main.ts
import { createApp } from 'vue';
import { CasPlugin } from '@cas-system/vue-cas-client';
import App from './App.vue';

const app = createApp(App);

app.use(CasPlugin, {
  serverUrl: 'https://cas.example.com',
  clientId: 'my-vue-app',
  callbackUrl: 'https://my-app.com/auth/callback',
  backendValidateUrl: '/api/auth/validate',
});

app.mount('#app');
```

### 2. Use in components

```vue
<script setup lang="ts">
import { useCasAuth } from '@cas-system/vue-cas-client';

const { user, isAuthenticated, login, logout } = useCasAuth();
</script>

<template>
  <div v-if="isAuthenticated">
    <p>Welcome, {{ user?.username }}!</p>
    <button @click="logout()">Logout</button>
  </div>
  <div v-else>
    <button @click="login()">Login with SSO</button>
  </div>
</template>
```

### 3. Create a callback page

```vue
<!-- views/AuthCallback.vue -->
<script setup lang="ts">
import { onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { useCasAuth } from '@cas-system/vue-cas-client';

const router = useRouter();
const { handleCallback, consumeReturnUrl, login, error } = useCasAuth();

onMounted(async () => {
  try {
    await handleCallback();
    router.replace(consumeReturnUrl() ?? '/dashboard');
  } catch (e) {
    console.error('Auth failed:', e);
  }
});
</script>

<template>
  <p v-if="error">
    The sign-in did not work. <button @click="login()">Try again</button>
  </p>
  <p v-else>Signing you in…</p>
</template>
```

One System always returns to the callback URL that is registered for your client. `consumeReturnUrl()` gives
the page of your app that asked for the sign-in, like `/orders?page=2`, or `null`. It fits
`router.replace()`, also if your router has a base path or a hash history.

---

## Plugin Setup

### CasPlugin Options

```ts
interface CasPluginOptions {
  /** Base URL of the CAS server (no trailing slash). */
  serverUrl: string;

  /** The client_id registered on the CAS server. */
  clientId: string;

  /**
   * Recommended. The callback URL that is registered for your client. With it,
   * the SDK handles `?token=` only on this page, and leaves a `token` parameter
   * of your own app alone, for example in an invitation link. Without it, every
   * page counts as the callback page.
   */
  callbackUrl?: string;

  /** Your backend's token validation endpoint. Needed to sign users in. */
  backendValidateUrl?: string;

  /**
   * Keep the user in `sessionStorage`, so that a page reload stays signed in.
   * @default true
   */
  persistUser?: boolean;

  /**
   * Keep the SSO token in `sessionStorage` too. See "What this SDK stores".
   * @default false
   */
  persistToken?: boolean;

  /**
   * Auto-handle callback if the callback page was opened with `?token=`.
   * @default true
   */
  autoHandleCallback?: boolean;
}
```

### Auto Callback Handling

By default, the plugin looks for `?token=` on the callback page when you install
it, takes it out of the URL, and automatically validates it. Set
`autoHandleCallback: false` to disable this and handle callbacks manually.

Your callback page can call `handleCallback()` in both cases. The token is sent
to your backend once, and every call on that page gets the same result.

Install the plugin before the router. If you call `app.use(router)` first,
`useRoute().query.token` on the callback page contains the token until you leave
that page.

---

## Composables

### `useCasAuth()`

Primary composable for authentication state and actions.

```ts
const {
  user,            // ComputedRef<CasUser | null>
  isAuthenticated, // ComputedRef<boolean>
  isLoading,       // ComputedRef<boolean>
  error,           // ComputedRef<string | null>
  login,           // (returnUrl?: string) => void
  logout,          // (redirectUrl?: string) => Promise<void>
  handleCallback,  // () => Promise<CasUser>
  consumeReturnUrl, // () => string | null
} = useCasAuth();
```

- `login(returnUrl)` keeps `returnUrl` for the callback page. Give a path of your app, as for
  `router.push()`. Without it, that is the current page.
- `consumeReturnUrl()` reads this address and deletes it.
- `handleCallback()` returns the user who is already signed in if there is no token, for example after a
  reload of the callback page.
- `error` is set when a token was refused. A user who was signed in before stays signed in.
- `logout(redirectUrl)` is explained in [Sign-out](#sign-out).

### `useCasUser()`

User-focused composable with reactive role checks.

```ts
const {
  user,        // ComputedRef<CasUser | null>
  roles,       // ComputedRef<string[]>
  hasRole,     // (role: string) => ComputedRef<boolean>
  hasAnyRole,  // (roles: string[]) => ComputedRef<boolean>
  hasAllRoles, // (roles: string[]) => ComputedRef<boolean>
} = useCasUser();

// Usage in templates:
const isAdmin = hasRole('admin');       // ComputedRef<boolean>
const canEdit = hasAnyRole(['editor', 'admin']);
```

One System does not send roles. Role checks refuse everybody unless your application adds a role to the
user itself. Your backend can do that in its reply, see [Backend Setup](#backend-setup).

---

## Vue Router Integration

### 1. Define routes with `meta`

```ts
// router/index.ts
import { createRouter, createWebHistory } from 'vue-router';

const routes = [
  {
    path: '/',
    component: () => import('../views/Home.vue'),
  },
  {
    path: '/auth/callback', // stays public
    component: () => import('../views/AuthCallback.vue'),
  },
  {
    path: '/dashboard',
    component: () => import('../views/Dashboard.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/admin',
    component: () => import('../views/Admin.vue'),
    meta: { requiresAuth: true, roles: ['admin'] }, // your backend adds the roles
  },
];

export const router = createRouter({
  history: createWebHistory(),
  routes,
});
```

### 2. Attach the guard

```ts
// main.ts
import { createApp } from 'vue';
import { CasPlugin, createCasAuthGuard, CAS_AUTH_KEY } from '@cas-system/vue-cas-client';
import { router } from './router';
import App from './App.vue';

const app = createApp(App);

app.use(CasPlugin, {
  serverUrl: 'https://cas.example.com',
  clientId: 'my-vue-app',
  callbackUrl: 'https://my-app.com/auth/callback',
  backendValidateUrl: '/api/auth/validate',
});

// Access the CAS context from the app's provides
const casContext = app._context.provides[CAS_AUTH_KEY as symbol];

router.beforeEach(createCasAuthGuard(casContext, {
  redirectToLogin: true,    // Redirect to CAS if not authenticated
  // roles: ['user'],       // Optional global role requirement
}));

app.use(router);
app.mount('#app');
```

Whoever is not signed in is sent to One System. The guard keeps the address of the page, and your callback
page gets it from `consumeReturnUrl()`.

The callback page must be public, so that it can show an error. If its route is protected, the guard waits
until the token is validated. After a failed validation it refuses the page, and it does not send the person
to One System again, because that could go on for ever.

> **This decides what the page shows. It does not protect data**, because people can change what their
> own browser stores. Let your backend start a session when it has validated the token, and check that
> session in every API request.
>
> **On a server that renders your app, the guard lets everybody pass**, because only the browser knows who
> is signed in. Do not put confidential data into such a page before your server has checked its own session.

### Guard Options

```ts
interface CasGuardOptions {
  /** Override the CAS login URL. */
  loginUrl?: string;

  /** Global roles required for all guarded routes. */
  roles?: string[];

  /**
   * Redirect to CAS login when unauthenticated.
   * @default true
   */
  redirectToLogin?: boolean;
}
```

---

## Pinia Store

The `useCasStore()` Pinia store is an **optional** alternative for apps
already using Pinia for state management.

### Setup

```ts
// main.ts
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';

const app = createApp(App);
app.use(createPinia());
app.mount('#app');
```

### Usage

```vue
<script setup lang="ts">
import { onMounted } from 'vue';
import { useCasStore } from '@cas-system/vue-cas-client';

const auth = useCasStore();

onMounted(() => {
  auth.init({
    serverUrl: 'https://cas.example.com',
    clientId: 'my-vue-app',
    callbackUrl: 'https://my-app.com/auth/callback',
    backendValidateUrl: '/api/auth/validate',
  });
});
</script>

<template>
  <div v-if="auth.isAuthenticated">
    <p>Hello, {{ auth.currentUser?.username }}</p>
    <p v-if="auth.hasRole('admin')">You are an admin!</p>
    <button @click="auth.logout()">Logout</button>
  </div>
  <div v-else>
    <button @click="auth.login()">Login</button>
  </div>
</template>
```

### Store API

| Type     | Name              | Description                          |
| -------- | ----------------- | ------------------------------------ |
| State    | `user`            | `CasUser \| null`                    |
| State    | `isAuthenticated` | `boolean`                            |
| State    | `isLoading`       | `boolean`                            |
| State    | `error`           | `string \| null`                     |
| Getter   | `currentUser`     | Alias for `user`                     |
| Getter   | `token`           | `string \| null`, always `null` after a page reload |
| Getter   | `hasRole`         | `(role: string) => boolean`          |
| Getter   | `hasAnyRole`      | `(roles: string[]) => boolean`       |
| Action   | `init(config)`    | Initialise with CAS config           |
| Action   | `login(url?)`     | Redirect to CAS login, and keep an address of your app for afterwards |
| Action   | `logout(url?)`    | Sign out, then open a page of your app. See [Sign-out](#sign-out) |
| Action   | `handleCallback()` | Validate the callback token. Without one: the user who is already signed in |
| Action   | `consumeReturnUrl()` | Read the address that `login()` kept, and delete it |
| Action   | `checkAuth`       | Re-check the auth state              |

If your router has a base path or a hash history, and you do not install the plugin, call
`auth.login(route.fullPath)`. The address then fits `router.replace()`.

---

## CasProtectedView Component

A declarative, slot-based component for conditional rendering based on
authentication and role state.

### Basic Usage

```vue
<template>
  <CasProtectedView>
    <p>This is visible only to authenticated users.</p>

    <template #fallback>
      <p>Please log in to continue.</p>
    </template>
  </CasProtectedView>
</template>
```

### With Role Check

```vue
<template>
  <CasProtectedView :roles="['admin']">
    <AdminPanel />

    <template #fallback>
      <p>You do not have permission to view this.</p>
    </template>

    <template #loading>
      <LoadingSpinner />
    </template>
  </CasProtectedView>
</template>
```

### Auto-Redirect

```vue
<!-- Automatically redirects unauthenticated users to CAS login -->
<CasProtectedView redirect>
  <Dashboard />
</CasProtectedView>
```

### Props

| Prop       | Type       | Default | Description                                    |
| ---------- | ---------- | ------- | ---------------------------------------------- |
| `roles`    | `string[]` | `[]`    | Required roles (user must have **all**). One System sends none, see [Backend Setup](#backend-setup) |
| `redirect` | `boolean`  | `false` | Auto-redirect to CAS login if unauthenticated. After a sign-in that failed on the same page, `fallback` is shown instead, because the redirects could go on for ever |

### Slots

| Slot       | Description                                |
| ---------- | ------------------------------------------ |
| `default`  | Rendered when authenticated & authorized   |
| `fallback` | Rendered when NOT authenticated/authorized |
| `loading`  | Rendered during auth operations, and while `redirect` opens the login page |

---

## Backend Setup

Your backend must expose a validation endpoint that the SDK calls. The
backend keeps the `client_secret` safe and forwards the token to CAS. It can
reply with `{ user }`, with the user itself, or with the whole reply of the CAS
server.

Accept only a reply with status 200, with `valid` exactly `true`, and with a `user` that has an `id` and a
`username`. Do not follow redirects, because they would take your client secret to another address. Set a
time limit for the request.

### Example (Node.js / Express)

```ts
// POST /api/auth/validate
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

    // CAS replies: { valid: true, user: { id, username, email }, expires_at }
    const { valid, user } = await response.json();
    if (response.status !== 200 || valid !== true || !user?.id || !user.username) {
      return res.status(401).json({ error: 'Invalid token' });
    }

    // Start a session of your own here. If your app has roles, add them:
    // return res.json({ user: { ...user, roles: await rolesOf(user.id) } });
    return res.json({ user });
  } catch (error) {
    console.error('One System could not be asked:', error.cause?.message ?? error.name);
    return res.status(502).json({ error: 'The sign-in is not available' });
  }
});
```

### Example (Laravel)

```php
// routes/api.php
Route::post('/auth/validate', function (Request $request) {
    $response = Http::withoutRedirecting()
        ->timeout(10)
        ->post(config('cas.server_url') . '/api/validate-token', [
            'token'         => $request->input('token'),
            'client_id'     => config('cas.client_id'),
            'client_secret' => config('cas.client_secret'),
        ]);

    // CAS replies: { valid, user: { id, username, email }, expires_at }
    $user = $response->json('user');

    if ($response->status() !== 200 || $response->json('valid') !== true
        || empty($user['id']) || empty($user['username'])) {
        return response()->json(['error' => 'Invalid token'], 401);
    }

    // If your app has roles, add them: $user['roles'] = [...];
    return response()->json(['user' => $user]);
});
```

**Roles.** One System does not send roles. Add them in the reply of your backend, for example
`{ "user": { "id": 7, "username": "jane", "email": "jane@example.com", "roles": ["admin"] } }`. Without
them, role checks refuse everybody.

**Linked accounts.** People can connect their One System account with an account they already have in your
application. One System then sends the name of that account in both `username` and `email`, together with
`is_linked: true`. So `email` is not always an address. Look for an existing account of your own by name
only if `is_linked` is `true`. Otherwise recognise people by `id`, which never changes.

---

## Sign-out

```vue
<button @click="logout('/bye')">Sign out</button>
```

`logout()` first forgets the user in this browser. Then it tells One System, and opens the address you
give. It also does so when One System does not answer within 10 seconds. The address must belong to your
app. Without an address, or with one of another site, the start page opens. If your backend has a session of
its own, end that too.

**Signing out of your application does not end the session at One System.** To end that too, send the
browser to `{CAS URL}/auth/logout`, where the person confirms it. For example, put a link on the page that
opens after the sign-out:

```html
<a href="https://cas.example.com/auth/logout">Also sign out of One System</a>
```

`logout()` also calls `POST {CAS URL}/api/logout`. From another site that changes nothing, although the
answer is a success, because the browser does not send the cookie of One System along. Between addresses of
the same site, like `app.example.com` and `sso.example.com`, it ends the session at One System, if the
origin of your application is in `CORS_ALLOWED_ORIGINS` of One System.

---

## API Reference

### `CasClient`

| Method                             | Returns         | Description                          |
| ---------------------------------- | --------------- | ------------------------------------ |
| `getLoginUrl()`                    | `string`        | Build the CAS login URL              |
| `login(returnUrl?)`                | `void`          | Redirect to CAS login, and keep an address of your app for afterwards |
| `consumeReturnUrl()`               | `string \| null`| Read the address that `login()` kept, and delete it |
| `extractTokenFromUrl()`            | `string \| null`| Read token from URL query string     |
| `validateTokenViaBackend(token)`   | `Promise<CasUser>` | Validate via your backend        |
| `handleCallback()`                 | `Promise<CasUser>` | Full callback flow. Without a token: the user who is already signed in |
| `getUser()`                        | `CasUser \| null`| Get the signed-in user              |
| `getToken()`                       | `string \| null`| Get the JWT, always `null` after a page reload |
| `isAuthenticated()`                | `boolean`       | Check if there is a signed-in user   |
| `logout(redirectUrl?)`             | `Promise<void>` | Sign out, then open a page of your app |
| `userHasRole(role)`                | `boolean`       | Check single role                    |
| `userHasAnyRole(roles)`            | `boolean`       | Check any of roles                   |
| `userHasAllRoles(roles)`           | `boolean`       | Check all roles                      |
| `clearSession()`                   | `void`          | Forget the user and the token        |

### Interfaces

```ts
interface CasConfig {
  serverUrl: string;
  clientId: string;
  callbackUrl?: string;
  backendValidateUrl?: string;
  persistUser?: boolean;   // default true
  persistToken?: boolean;  // default false
}

interface CasUser {
  id: string | number;   // One System sends a number
  username: string;
  email: string;
  is_linked?: boolean;   // see "Linked accounts"
  roles?: string[];      // only if your backend adds them
}

interface CasAuthState {
  user: CasUser | null;
  isAuthenticated: boolean;
  isLoading: boolean;
  error: string | null;
}
```

---

## Examples

### Protecting Routes with Roles

This works only if your backend adds roles to the user. One System does not send any.

```ts
const routes = [
  {
    path: '/settings',
    component: Settings,
    meta: { requiresAuth: true },
  },
  {
    path: '/admin/users',
    component: UserManagement,
    meta: { requiresAuth: true, roles: ['admin'] },
  },
  {
    path: '/editor',
    component: Editor,
    meta: { requiresAuth: true, roles: ['editor'] },
  },
];
```

### Role-Based UI Rendering

```vue
<script setup lang="ts">
import { useCasUser } from '@cas-system/vue-cas-client';

const { hasRole, hasAnyRole } = useCasUser();

const isAdmin = hasRole('admin');
const canManageContent = hasAnyRole(['admin', 'editor']);
</script>

<template>
  <nav>
    <RouterLink to="/">Home</RouterLink>
    <RouterLink v-if="isAdmin" to="/admin">Admin</RouterLink>
    <RouterLink v-if="canManageContent" to="/editor">Editor</RouterLink>
  </nav>
</template>
```

### Using with Axios Interceptors

```ts
import axios from 'axios';
import { CasClient } from '@cas-system/vue-cas-client';
import { casConfig } from './cas-config'; // the options that you give to CasPlugin

const cas = new CasClient(casConfig);
const api = axios.create({ baseURL: '/api' });

api.interceptors.request.use((config) => {
  const token = cas.getToken();
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});
```

After a page reload `getToken()` returns `null`, unless you set
`persistToken: true`. The CAS server accepts a token only once, and that has
happened by now, so your API has to recognise the token without asking the CAS
server again. A session cookie from your own backend needs none of this.

### Combining Plugin + Pinia Store

You can use both approaches in the same app. The plugin handles the
injection-based composables, and the Pinia store provides a global
reactive store.

```ts
// main.ts
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import { CasPlugin } from '@cas-system/vue-cas-client';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(CasPlugin, {
  serverUrl: 'https://cas.example.com',
  clientId: 'my-app',
  callbackUrl: 'https://my-app.com/auth/callback',
  backendValidateUrl: '/api/auth/validate',
});

app.mount('#app');
```

Give `init()` of the store the same options.

---

## What this SDK stores

| Where | What | How long | How to turn it off |
| ----- | ---- | -------- | ------------------ |
| `sessionStorage`, key `cas_user` | The user that your backend returned, as JSON | Until `logout()` or `clearSession()`, or until the browser tab is closed | `persistUser: false`. The user is then kept in memory, and a page reload signs the user out of your app |
| `sessionStorage`, key `cas_return_url` | The address to open after the sign-in | Until `consumeReturnUrl()`, `logout()` or `clearSession()`, or until the browser tab is closed. The next `login()` replaces it | Not possible |
| Memory of the page | The SSO token, for `getToken()` and the `token` of the store | Until `logout()` or `clearSession()`, or until the page is reloaded or left | Not possible |
| `sessionStorage`, key `cas_token`, only with `persistToken: true` | The SSO token | Until `logout()` or `clearSession()`, or until the browser tab is closed | Off by default |

If the browser blocks `sessionStorage`, the user is kept in memory. The SDK sets no cookies and logs
nothing.

The token works only once, and your backend uses it up when it validates it. It arrives in the callback
URL, so it can still appear in the access log of the server that delivers your callback page.

## Upgrading from 1.0.0

- **The token is no longer in `sessionStorage`.** `getToken()` returns it until the page is reloaded,
  and `null` after that. The SDK deletes a `cas_token` that an older version left. If your app sends the
  SSO token as a `Bearer` credential after a reload, set `persistToken: true`. Any script on your pages
  can then read it. If your code reads `sessionStorage.getItem('cas_token')`, use `getToken()`.
- **`isAuthenticated()` depends only on the user**, so a page reload stays signed in without the token.
  Deleting `cas_token` from `sessionStorage` no longer signs the user out. Call `clearSession()` or
  `logout()`.
- **The token leaves the URL before the validation.** Before, that happened only after a successful one,
  and vue-router wrote the token back into the browser history when the user left the callback page.
- **The callback page sends a token to your backend once.** A second `handleCallback()` returns the
  result of the first one. Before, it failed, because the token was used up. After a failed validation,
  call `login()` to get a new token.
- **`valid` must be `true`** if the reply of your backend contains it. Before, the SDK ignored it.
- **The `token` of the Pinia store is a getter**, no longer part of the state. Plugins that save the
  state of your stores do not see it any more, and you cannot assign to it.
- **`logout()` signs out at once**, and waits for One System for 10 seconds at most. It sends no token. It
  opens only addresses of your own app. For any other address it opens the start page.
- **`<CasProtectedView>` works in Vite's development server.** Before, it stopped there with
  "called outside the CasPlugin provider scope", and the page stayed empty.
- **Error messages contain only the HTTP status**, no longer the reply of your backend.
- **With `callbackUrl`, the SDK handles `?token=` only on that page.** Before, it took the parameter on
  every page. Check that `callbackUrl` is the address that is registered for your client.
- **A refused token no longer signs out** a user who was signed in.
- **A user needs an `id` and a `username`.** A reply without them is a failure.
- **`login()` and the router guard keep the address of the page.** To open it after the sign-in, call
  `consumeReturnUrl()` on your callback page.
- **`handleCallback()` without a token returns the user who is already signed in.** Before, it failed, and
  Back or a reload on the callback page signed the user out.
- **The router guard waits while a token is validated.** From a page where the sign-in failed, it and
  `<CasProtectedView redirect>` start no new login. While `redirect` opens the login page, the `loading` slot
  is shown, no longer `fallback`.
- **The app can be rendered on a server.** Before, `<CasProtectedView redirect>` and the router guard failed
  there with `window is not defined`.
- **Pinia and vue-router are no longer installed as copies of this package.** It uses those of your app.
  Pinia is required. npm and pnpm add it if it is missing. With Yarn, add it yourself.

---

## License

MIT

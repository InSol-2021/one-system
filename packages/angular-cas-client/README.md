# @cas-system/angular-cas-client

Angular SDK for **CAS (Central Authentication System)** SSO integration — guards, interceptors, reactive services.

## Features

- 🔐 **SSO Login / Logout** — one call each
- 🔄 **Token Handling** — automatic extraction from callback URLs
- 🛡️ **Backend Validation** — POST tokens to your server for secure validation
- 🚦 **Route Guard** — protect routes with `CasAuthGuard`, including role-based access
- 📡 **HTTP Interceptor** — auto-attach `Authorization: Bearer` headers to requests to your own origin
- 📦 **Reactive State** — `user$`, `isAuthenticated$`, `isLoading$` observables
- 🧩 **Standalone + NgModule** — works with both Angular patterns
- 💾 **Session Storage** — persists the user, but not the token, across page reloads

> **⚠️ Important:** Never validate tokens in the browser. This SDK sends tokens to your backend for server-side validation.

---

## Installation

```bash
npm install @cas-system/angular-cas-client
```

### Peer dependencies

| Package           | Version |
| ----------------- | ------- |
| `@angular/core`   | ≥ 18    |
| `@angular/common` | ≥ 18    |
| `@angular/router` | ≥ 18    |
| `rxjs`            | ≥ 7     |

### Projects from before Angular CLI 18.2

The package contains TypeScript sources, and your app compiles them. Newer projects need no setting for that.
In an older project `tsconfig.json` has no `"isolatedModules": true`, and `ng build` stops with "not found in
TypeScript compilation". Add the sources to `include` in `tsconfig.app.json`:

```json
"include": [
  "src/**/*.ts",
  "node_modules/@cas-system/angular-cas-client/src/**/*.ts"
]
```

---

## Quick Start

### 1. Import the module

```typescript
// app.module.ts
import { NgModule } from '@angular/core';
import { BrowserModule } from '@angular/platform-browser';
import { HttpClientModule } from '@angular/common/http';
import { CasModule } from '@cas-system/angular-cas-client';

import { AppRoutingModule } from './app-routing.module';
import { AppComponent } from './app.component';

@NgModule({
  declarations: [AppComponent],
  imports: [
    BrowserModule,
    HttpClientModule,
    AppRoutingModule,

    // ─── CAS SSO ───────────────────────────────────────────────
    CasModule.forRoot({
      serverUrl: 'https://cas.example.com',
      clientId: 'my-app-client-id',
      callbackUrl: 'https://my-app.com/cas/callback',    // optional
      backendValidateUrl: '/api/auth/validate',           // needed to sign users in
    }),
  ],
  bootstrap: [AppComponent],
})
export class AppModule {}
```

### 2. Add the callback route

```typescript
// app-routing.module.ts
import { NgModule } from '@angular/core';
import { RouterModule, Routes } from '@angular/router';
import {
  CasCallbackComponent,
  CasAuthGuard,
} from '@cas-system/angular-cas-client';

import { DashboardComponent } from './dashboard/dashboard.component';
import { LoginComponent } from './login/login.component';

const routes: Routes = [
  // CAS callback — handles the redirect from the CAS server. It has no guard.
  { path: 'cas/callback', component: CasCallbackComponent },

  // Protected route
  {
    path: 'dashboard',
    component: DashboardComponent,
    canActivate: [CasAuthGuard],
  },

  // Public. The callback page opens /login after a failure.
  { path: 'login', component: LoginComponent },
  { path: '', redirectTo: 'dashboard', pathMatch: 'full' },
];

@NgModule({
  imports: [RouterModule.forRoot(routes)],
  exports: [RouterModule],
})
export class AppRoutingModule {}
```

### 3. Use the auth service in components

```typescript
import { AsyncPipe } from '@angular/common';
import { Component } from '@angular/core';
import { CasAuthService } from '@cas-system/angular-cas-client';

@Component({
  selector: 'app-navbar',
  standalone: true,
  imports: [AsyncPipe],
  template: `
    <nav>
      @if (auth.user$ | async; as user) {
        <span>Hello, {{ user.username }}</span>
        <button (click)="auth.logout('/')">Logout</button>
      } @else {
        <button (click)="auth.login()">Login with CAS</button>
      }
    </nav>
  `,
})
export class NavbarComponent {
  constructor(public auth: CasAuthService) {}
}
```

---

## Auth Flow

```
┌───────────┐       ┌──────────────┐       ┌──────────────┐
│  Angular   │──1──▶│  CAS Server  │──2──▶│  Angular App  │
│   App      │      │  /sso/login  │      │ /cas/callback │
│ (login())  │      │              │      │  ?token=JWT   │
└───────────┘       └──────────────┘       └──────┬───────┘
                                                   │
                                             3. Extract token
                                             4. POST to backend
                                                   │
                                                   ▼
                                           ┌──────────────┐
                                           │  Your Backend │
                                           │ /api/auth/    │
                                           │  validate     │
                                           └──────┬───────┘
                                                   │
                                             5. Returns CasUser
                                             6. Store the user
                                             7. Navigate to returnUrl
```

1. `CasClientService.login()` redirects the browser to the CAS server.
2. The CAS server authenticates the user and redirects to `callbackUrl?token=JWT`.
3. `CasCallbackComponent` (or `handleCallback()`) takes the token out of the URL.
4. The token is sent to your backend's validation endpoint.
5. The backend validates the token with the CAS server and returns a `CasUser`.
6. The user object is stored in `sessionStorage`. The token, which works only once, is not.
7. The app navigates to the originally-requested URL, or to `/` if nobody asked for a page.

If the token is refused, `CasCallbackComponent` shows a message, and opens `/login` after three seconds. So your app needs a route for `/` and one for `/login`. The login page and the callback page must be open to everybody. A user who was signed in before stays signed in. Without a token, for example after Back or a reload, the component goes on with the user who is signed in.

### Your own callback page

You can use a component of your own instead of `CasCallbackComponent`, and call `CasAuthService.handleCallback()` in it. Only `CasCallbackComponent` returns to the page that asked for the login. The Angular router has its own copy of the address, so on this page `router.url` and `ActivatedRoute` still contain the token. The router also writes that copy back into the address bar if a guard refuses the next page. To prevent this, take the token out of the router's copy as well:

```typescript
this.auth.handleCallback().subscribe(async (user) => {
  await this.router.navigate([], {
    queryParams: { token: null },
    queryParamsHandling: 'merge',
    replaceUrl: true,
  });
  await this.router.navigateByUrl(user ? '/dashboard' : '/login');
});
```

---

## Your Backend

`backendValidateUrl` is an endpoint of your own server. It receives `{ token, client_id }`, and asks One System with the client secret, which must never reach the browser.

Accept only a reply with status 200, with `valid` exactly `true`, and with a `user` that has an `id` and a `username`. Do not follow redirects, because they would take your client secret to another address. Set a time limit for the request.

```ts
// Express
app.post('/api/auth/validate', async (req, res) => {
  try {
    const response = await fetch(`${process.env.CAS_SERVER_URL}/api/validate-token`, {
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

The endpoint may reply with the user, with `{ user }`, or with the CAS server's own reply `{ valid: true, user }`.

**Roles.** One System does not send roles. Role checks refuse everybody unless your application adds a role to the user itself. Your backend can do that in its reply, for example `{ "user": { "id": 7, "username": "jane", "email": "jane@example.com", "roles": ["admin"] } }`.

**Linked accounts.** People can connect their One System account with an account they already have in your application. One System then sends the name of that account in both `username` and `email`, together with `is_linked: true`. So `email` is not always an address. Look for an existing account of your own by name only if `is_linked` is `true`. Otherwise recognise people by `id`, which never changes.

---

## Guards

> **This decides what the page shows. It does not protect data**, because people can change what their
> own browser stores. Let your backend start a session when it has validated the token, and check that
> session in every API request.

### Basic protection

```typescript
{
  path: 'profile',
  component: ProfileComponent,
  canActivate: [CasAuthGuard],
}
```

If the user is not authenticated the guard calls `casClient.login(currentUrl)` so that after login the user returns to the page they originally requested.

### Role-based protection

Add `data.roles` to require specific roles. One System does not send any, so [your backend](#your-backend) has to add them. Otherwise the guard refuses everybody. It then stays on the current page and shows no message.

```typescript
{
  path: 'admin',
  component: AdminPanelComponent,
  canActivate: [CasAuthGuard],
  data: { roles: ['admin'] },
}
```

```typescript
{
  path: 'reports',
  component: ReportsComponent,
  canActivate: [CasAuthGuard],
  data: { roles: ['admin', 'analyst'] },   // any of these roles
}
```

---

## Sign-out

```html
<button (click)="auth.logout('/bye')">Sign out</button>
```

`logout()` forgets the user in this browser, and opens the address you give. The address must belong to your app. Without an address, or with one of another site, the start page (`/`) opens. If your backend has a session of its own, end that too.

**Signing out of your application does not end the session at One System.** To end that too, send the browser to `{CAS URL}/auth/logout`, where the person confirms it. For example, put a link on the page that opens after the sign-out:

```html
<a href="https://cas.example.com/auth/logout">Also sign out of One System</a>
```

`logoutEverywhere()` does the same as `logout()`, and also calls `POST {CAS URL}/api/logout` before it opens the address. It waits for the answer for at most 10 seconds. From another site this call changes nothing, even if the answer is a success, because the browser does not send the cookie of One System along. Between addresses of the same site, like `app.example.com` and `sso.example.com`, it ends the session at One System, if the origin of your application is in `CORS_ALLOWED_ORIGINS` of One System.

---

## Server-side rendering

Only the browser knows the user, so on a server the SDK does nothing: `CasAuthGuard` lets the server render every page, `user$` is `null`, and `CasCallbackComponent` shows "Authenticating…". The browser then runs the guard again, and handles the token.

So a protected page must not contain confidential data when the server renders it. Load such data in the browser from your backend, which checks the session. Or let Angular render the page in the browser only:

```typescript
// app.routes.server.ts
export const serverRoutes: ServerRoute[] = [
  { path: 'dashboard', renderMode: RenderMode.Client },
  { path: '**', renderMode: RenderMode.Prerender },
];
```

If you have [your own callback page](#your-own-callback-page), call `handleCallback()` inside `afterNextRender()`, which runs only in the browser.

---

## Interceptor

The `CasTokenInterceptor` is automatically registered by `CasModule.forRoot()`. It attaches `Authorization: Bearer <token>` to `HttpClient` requests to your app's own origin, which means the same scheme, host and port as the page. Requests to other hosts do not get the header.

After a page reload there is no token, so no request gets the header, unless you set `persistToken: true`. The CAS server accepts a token only once, and that has happened by now, so your API has to recognise the token without asking the CAS server again. A session cookie from your own backend needs none of this.

### Choose the URLs

Pass a second argument to `forRoot()` with the URLs that get the header:

```typescript
CasModule.forRoot(
  {
    serverUrl: 'https://cas.example.com',
    clientId: 'my-app',
    backendValidateUrl: '/api/auth/validate',
  },
  ['/api/', 'https://backend.example.com'],   // only these URLs get the header
),
```

Each entry is a path of your app or an absolute URL. A request matches an entry if the scheme, host and port are the same, and the path is the same or below it: `/api` covers `/api/users`, but not `/apiary`. With a list, your own origin gets the header only for the paths in the list. Use `'/'` for all of them.

The interceptor sees the URL as it is when the request reaches it. If another interceptor changes the URL, for example to add the address of your backend, it must run first. Angular runs interceptors in the order in which they are provided.

Or provide the token manually:

```typescript
import { CAS_INTERCEPT_URLS } from '@cas-system/angular-cas-client';

providers: [
  { provide: CAS_INTERCEPT_URLS, useValue: ['/api/'] },
],
```

---

## Service API Reference

### CasClientService

Low-level service for direct CAS interactions.

| Method                            | Returns                     | Description                                              |
| --------------------------------- | --------------------------- | -------------------------------------------------------- |
| `getLoginUrl(returnUrl?)`         | `string`                    | Build the full CAS SSO login URL                         |
| `login(returnUrl?)`               | `void`                      | Redirect the browser to the CAS login page               |
| `extractTokenFromUrl()`           | `string \| null`            | Extract `?token=…` from the current URL                  |
| `validateTokenViaBackend(token)`  | `Observable<CasUser\|null>` | Remove the token from the URL and POST it to the backend for validation. Fails with an error if `backendValidateUrl` is missing |
| `handleCallback()`               | `Observable<CasUser\|null>` | Extract + validate in one step. Call it once per login. Without a token it gives the signed-in user |
| `getToken()`                      | `string \| null`            | The JWT token of this page's login, always `null` after a page reload |
| `getUser()`                       | `CasUser \| null`           | Retrieve the signed-in user                              |
| `isAuthenticated()`               | `boolean`                   | Check if there is a signed-in user                       |
| `logout(redirectUrl?)`            | `void`                      | Clear only this application's session, then open an address of your app |
| `logoutEverywhere(redirectUrl?)`  | `Promise<void>`             | The same, and ask One System to end its session too. That works only [between addresses of the same site](#sign-out) |
| `userHasRole(role)`               | `boolean`                   | Check a single role. [Your backend](#your-backend) has to add the roles |
| `userHasAnyRole(roles)`           | `boolean`                   | Check if user has any of the listed roles                |
| `userHasAllRoles(roles)`          | `boolean`                   | Check if user has all listed roles                       |

### CasAuthService

High-level reactive wrapper with `Observable` streams.

| Property / Method    | Type                          | Description                                     |
| -------------------- | ----------------------------- | ----------------------------------------------- |
| `user$`              | `Observable<CasUser \| null>` | Reactive stream of the current user              |
| `isAuthenticated$`   | `Observable<boolean>`         | `true` when a user session exists               |
| `isLoading$`         | `Observable<boolean>`         | `true` during async auth operations             |
| `currentUser`        | `CasUser \| null`             | Synchronous snapshot of the current user         |
| `isAuthenticated`    | `boolean`                     | Synchronous auth check                          |
| `login(returnUrl?)`  | `void`                        | Redirect to CAS login                           |
| `logout(redirectUrl?)` | `void`                      | Clear only this application's session, then open an address of your app |
| `logoutEverywhere(redirectUrl?)` | `Promise<void>`   | The same, and ask One System to end its session too. That works only [between addresses of the same site](#sign-out) |
| `checkAuth()`        | `void`                        | Update the streams from the stored user         |
| `handleCallback()`   | `Observable<CasUser \| null>` | Process callback and update reactive state      |

---

## Models

### CasConfig

```typescript
interface CasConfig {
  serverUrl: string;            // CAS server base URL
  clientId: string;             // OAuth client identifier
  callbackUrl?: string;         // redirect URI (default: origin + '/cas/callback')
  backendValidateUrl?: string;  // your backend validation endpoint, needed to sign users in
  persistUser?: boolean;        // keep the user in sessionStorage (default: true)
  persistToken?: boolean;       // keep the SSO token in sessionStorage too (default: false)
}
```

### CasUser

```typescript
interface CasUser {
  id: string | number;   // the CAS server sends a number
  username: string;
  email: string;
  is_linked?: boolean;   // see "Linked accounts"
  roles?: string[];      // only if your backend adds them
}
```

---

## Standalone Usage (without NgModule)

If you prefer Angular's standalone component pattern you can provide the config directly:

```typescript
// main.ts
import { bootstrapApplication } from '@angular/platform-browser';
import { provideRouter } from '@angular/router';
import { provideHttpClient, withInterceptorsFromDi, HTTP_INTERCEPTORS } from '@angular/common/http';
import {
  CAS_CONFIG,
  CasTokenInterceptor,
  CasCallbackComponent,
  CasAuthGuard,
} from '@cas-system/angular-cas-client';

import { AppComponent } from './app/app.component';

bootstrapApplication(AppComponent, {
  providers: [
    provideHttpClient(withInterceptorsFromDi()),
    provideRouter([
      { path: 'cas/callback', component: CasCallbackComponent },
      {
        path: 'dashboard',
        loadComponent: () => import('./app/dashboard.component').then(m => m.DashboardComponent),
        canActivate: [CasAuthGuard],
      },
      // The callback page opens / after a sign-in, and /login after a failure.
      {
        path: 'login',
        loadComponent: () => import('./app/login.component').then(m => m.LoginComponent),
      },
      { path: '', redirectTo: 'dashboard', pathMatch: 'full' },
    ]),
    {
      provide: CAS_CONFIG,
      useValue: {
        serverUrl: 'https://cas.example.com',
        clientId: 'my-app',
        callbackUrl: 'https://my-app.com/cas/callback',
        backendValidateUrl: '/api/auth/validate',
      },
    },
    {
      provide: HTTP_INTERCEPTORS,
      useClass: CasTokenInterceptor,
      multi: true,
    },
  ],
});
```

---

## Role-Based UI Examples

These need roles that [your backend](#your-backend) adds to the user. One System does not send any.

### Show / hide elements based on roles

```typescript
import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { CasClientService } from '@cas-system/angular-cas-client';

@Component({
  selector: 'app-sidebar',
  standalone: true,
  imports: [RouterLink],
  template: `
    <nav>
      <a routerLink="/dashboard">Dashboard</a>
      @if (isAdmin) {
        <a routerLink="/admin">Admin Panel</a>
      }
      @if (canViewReports) {
        <a routerLink="/reports">Reports</a>
      }
    </nav>
  `,
})
export class SidebarComponent {
  get isAdmin(): boolean {
    return this.cas.userHasRole('admin');
  }

  get canViewReports(): boolean {
    return this.cas.userHasAnyRole(['admin', 'analyst']);
  }

  constructor(private cas: CasClientService) {}
}
```

### Guard multiple role combinations

```typescript
const routes: Routes = [
  {
    path: 'admin',
    canActivate: [CasAuthGuard],
    data: { roles: ['admin', 'superadmin'] },
    children: [
      { path: '', component: AdminDashboardComponent },
      { path: 'users', component: UserManagementComponent },
    ],
  },
];
```

---

## What this SDK stores

| Where | What | How long | How to turn it off |
| ----- | ---- | -------- | ------------------ |
| `sessionStorage`, key `cas_user` | The user that your backend returned, as JSON | Until `logout()` or `logoutEverywhere()`, or until the browser tab is closed | `persistUser: false`. The user is then kept in memory, and a page reload signs the user out of your app |
| `sessionStorage`, key `cas_return_url` | The page that asked for the login, such as `/dashboard` | Until `CasCallbackComponent` has read it after the login, until a logout, or until the browser tab is closed | Call `login()` without a return URL. `CasAuthGuard` always passes one |
| Memory of the page | The SSO token, for `getToken()` and the interceptor | Until a logout, or until the page is reloaded or left | Not possible |
| `sessionStorage`, key `cas_token`, only with `persistToken: true` | The SSO token | Until a logout, or until the browser tab is closed | Off by default |

If the browser blocks `sessionStorage`, the user is kept in memory and the return URL is not kept. The SDK sets no cookies. It logs one thing: `CasCallbackComponent` writes the message of a configuration error to the console.

The token works only once, and your backend uses it up when it validates it. It arrives in the callback URL, so it can still appear in the access log of the server that delivers your callback page.

## Upgrading from 1.0.2

- **The interceptor sends the token to your own origin only.** Before, every `HttpClient` request got the header, including requests to other companies' servers. If your API is on another origin, [list it](#choose-the-urls). There is no option that sends the token to every host.
- **The entries of `CAS_INTERCEPT_URLS` are compared as URLs.** Before, they were compared as text, so `https://backend.example.com` also matched `https://backend.example.com.evil.com`. An entry now ends at a `/`: `/api/v` no longer covers `/api/v1`.
- **The token is no longer in `sessionStorage`.** `getToken()` returns it until the page is reloaded, and `null` after that. The SDK deletes a `cas_token` that an older version left. If your app sends the SSO token as a `Bearer` credential after a reload, set `persistToken: true`. Any script on your pages can then read it.
- **`isAuthenticated()` depends only on the user**, so a page reload stays signed in without the token. Deleting `cas_token` from `sessionStorage` no longer signs the user out. Call `logout()`.
- **`backendValidateUrl` is needed to sign users in.** Without it, `handleCallback()` fails with an error that names the option. Before, the browser asked the CAS server itself, which always failed, because that takes the client secret.
- **The SDK removes the token from the URL** before it asks your backend. Before, the token stayed in the address bar and in the browser history.
- **`valid` must be `true`** if the reply of your backend contains it, and the user needs an `id` and a `username`. Before, any other value than `false` was accepted, and a reply such as `{ "error": "..." }` with status 200 counted as the user. The same rule holds for a `cas_user` that your app writes into `sessionStorage` itself.
- **`CasUser.id` has the type `string | number`**, because One System sends a number. A comparison such as `user.id === '7'` was never true. If TypeScript now reports your code, use `String(user.id)`.
- **`CasCallbackComponent` opens pages of your app only.** If the return URL belongs to another origin, it goes to `/`. The callback page no longer stays in the browser history.
- **`handleCallback()` gives the signed-in user when the URL has no token**, for example after Back or a reload. Before, it signed that user out. A refused token no longer signs out either.
- **`logout()` and `logoutEverywhere()` open addresses of your app only.** For any other address the start page opens.
- **`logoutEverywhere()` waits for One System for at most 10 seconds**, and does not fail any more when One System cannot be reached.
- **On a server, `CasAuthGuard` lets every page through**, see [Server-side rendering](#server-side-rendering). Before, it refused, and Angular answered with an error page.

---

## License

MIT

# @cas-system/nextjs-cas-client

Next.js CAS (Central Authentication System) Client SDK for the **One System** CAS server.
Supports the App Router, Server Components, Route Handlers, Middleware, and client-side hooks.

## Install

```bash
npm install @cas-system/nextjs-cas-client
# peer deps: next >= 14, react >= 18, react-dom >= 18
# runtime: Node.js >= 18.17 (App Router). Verified on Node 22.
```

## How the SSO flow works

1. The browser is redirected to `GET {CAS_SERVER_URL}/sso/login?client_id={CLIENT_ID}`.
2. After authenticating, the CAS server redirects to your **registered** callback URL
   with the token appended: `{callbackUrl}?token={JWT}`. It ignores every other parameter of
   the login address.
3. Your callback route handler reads the `token` query parameter and validates it
   **server-to-server** via `POST {CAS_SERVER_URL}/api/validate-token`
   (body: `{ token, client_id, client_secret }`). The token is **single-use**.
4. On success the handler puts the user, not the token, into an encrypted `HttpOnly`
   session cookie, and opens the page that the visitor asked for.

## Configuration

Server-side configuration (`CasServerConfig`):

| Field          | Env var             | Description                                                      |
| -------------- | ------------------- | ---------------------------------------------------------------- |
| `serverUrl`    | `CAS_SERVER_URL`    | Base URL of the CAS server                                       |
| `clientId`     | `CAS_CLIENT_ID`     | Registered client identifier                                     |
| `clientSecret` | `CAS_CLIENT_SECRET` | Secret for server-to-server token validation                     |
| `callbackUrl`  | `CAS_CALLBACK_URL`  | Your callback URL, as registered. Optional in development        |

The route handlers get these values in their `cas` option. The middleware and the session cookie
read the environment variables, so use exactly these names.

- **`CAS_SERVER_URL`** must be the final address, with `https://`. Requests with the token and the
  client secret do not follow redirects. If browsers reach the CAS server at another address than
  your server does, set that one as `CAS_PUBLIC_URL`.
- **`CAS_CALLBACK_URL`**, for example `https://app.example.com/api/cas/callback`, tells the
  middleware the public host name of your app. Set it when the app runs behind a proxy or in a
  container, where Next.js often knows only an internal address such as `https://0.0.0.0:3000`.
- **`CAS_COOKIE_SECRET`** is the secret for the session cookie. Use a random value of at least 32
  characters, for example from `openssl rand -base64 32`. The package reports a shorter one in the
  log, because somebody who has a cookie could guess it. Without this setting, the cookie uses
  `CAS_CLIENT_SECRET`. The key also depends on `CAS_CLIENT_ID`, so apps with the same secret do not
  accept each other's sessions. Changing one of these values signs everybody out.

Every request to the CAS server ends after 10 seconds.

## Route handlers (App Router)

```ts
// app/api/cas/callback/route.ts
import { createCallbackHandler } from '@cas-system/nextjs-cas-client/handlers';

export const GET = createCallbackHandler({
  cas: {
    serverUrl: process.env.CAS_SERVER_URL!,
    clientId: process.env.CAS_CLIENT_ID!,
    clientSecret: process.env.CAS_CLIENT_SECRET!,
  },
  afterLoginUrl: '/dashboard',
  maxAge: 60 * 60 * 8, // optional: how long a login lasts, in seconds (default 8 hours)
});
```

After login the browser goes to the page that the visitor asked for, and to `afterLoginUrl` if
there is none. The CAS server does not send that page back, so the middleware, `login('/page')` and
`CasProtectedRoute` keep it in a cookie for 10 minutes. A `returnUrl` query parameter of the callback
address wins over the cookie. All of them only lead to pages of this app.

After a failed login the browser goes to `/login?error=no_token` or `/login?error=invalid_token`, so
your app needs a page there:

```tsx
// app/login/page.tsx
import { CasLoginButton } from '@cas-system/nextjs-cas-client';

type Props = { searchParams: Promise<{ error?: string }> };

export default async function LoginPage({ searchParams }: Props) {
  const { error } = await searchParams;
  return (
    <main>
      {error && <p>The login did not work. Please try again.</p>}
      <CasLoginButton>Sign in with One System</CasLoginButton>
    </main>
  );
}
```

```ts
// app/api/cas/logout/route.ts
import { createLogoutHandler } from '@cas-system/nextjs-cas-client/handlers';

export const POST = createLogoutHandler({
  cas: {
    serverUrl: process.env.CAS_SERVER_URL!,
    clientId: process.env.CAS_CLIENT_ID!,
    clientSecret: process.env.CAS_CLIENT_SECRET!,
  },
  afterLogoutUrl: '/',
});
```

```ts
// app/api/cas/user/route.ts
import { createUserHandler } from '@cas-system/nextjs-cas-client/handlers';

export const GET = createUserHandler();
```

## Middleware

```ts
// proxy.ts (middleware.ts before Next.js 16)
import { createCasMiddleware } from '@cas-system/nextjs-cas-client/middleware';

export default createCasMiddleware({
  protectedPaths: ['/dashboard', '/admin'],
  publicPaths: ['/dashboard/help'], // optional: exceptions below a protected path
  loginPath: '/login', // optional
});
```

Do not add a `matcher`. The middleware lets the files of Next.js itself through (`/_next/static`,
`/_next/image` and `/favicon.ico`). On an address that a `matcher` leaves out, it can neither ask for
a login nor remove forged headers, and a `matcher` leaves out more than it seems:

- `/dashboard/:path*` leaves out `/Dashboard/…`, which `rewrites()` accepts.
- The usual pattern with `favicon.ico` leaves out `/favicon.icoX`, where Next.js still renders your
  root layout.
- With `i18n` on Next.js 14, both leave out `/_next/data/<build>/dashboard.json`, the content of a
  page in `pages/`.

The middleware reads `CAS_SERVER_URL`, `CAS_CLIENT_ID`, and `CAS_CALLBACK_URL`
from the environment when `loginPath` is not configured. If one of the first two is
missing, protected paths answer with status 500.

Which paths are protected:

- An entry is a plain path without `basePath`. It covers everything below it, including static files
  from `public/`. A pattern such as `/admin/*` is refused: every request gets status 500, and the log
  says which entry to change.
- `protectedPaths` also match in upper case and with percent-encoding, because parts of Next.js accept
  such addresses. `publicPaths` only match as they are written.
- When a path is below entries of both lists, the longer entry decides. A path that is in
  both lists is protected.
- With `rewrites()`, the address that the browser asks for counts: list the `source`, not only the
  `destination`.
- With `i18n` in `next.config.js`, `/admin` covers every language and `/de/admin` only one.
- With `protectedPaths: ['/']`, add your login page, the `/api/cas` routes and the files of the
  login page to `publicPaths`. `/_next/static`, `/_next/image` and `/favicon.ico` stay open.
- `next/image` loads the original without the visitor's cookies, so it cannot show a file
  below a protected path. Add the folder to `publicPaths`, or render the image with `unoptimized`.
- Do not set `skipProxyUrlNormalize` (`skipMiddlewareUrlNormalize` before Next.js 16). With it, the
  middleware sees `/_next/data/…` instead of the page, and lets that request through.

What protected pages get:

- Your app receives the signed-in user in the request header `x-cas-user` (JSON) and
  `x-cas-authenticated: true`. The middleware removes these headers when a caller sends them.
- The response has `Cache-Control: private, no-store`, so that no shared cache gives it to somebody
  else. This replaces a value from `headers()` in `next.config.js`. To send another one, change the
  response in your own function:

```ts
// proxy.ts, with a Cache-Control of your own
import type { NextRequest } from 'next/server';
import { createCasMiddleware } from '@cas-system/nextjs-cas-client/middleware';

const cas = createCasMiddleware({ protectedPaths: ['/dashboard'] });

export default async function proxy(request: NextRequest) {
  const response = await cas(request);
  if (response.ok && request.nextUrl.pathname.startsWith('/dashboard/images/')) {
    response.headers.set('Cache-Control', 'private, max-age=3600');
  }
  return response;
}
```

Treat the middleware as the first check, not the only one: also call `getCasSession()` or
`withCasAuth()` where you load the data, and keep Next.js up to date. Several older versions let a
caller skip any middleware. The oldest ones without such a known gap are 15.5.18 and 16.2.11
(December 2026); the newest release also fixes other gaps. Next.js 14 no longer gets security fixes,
and some of these gaps are open there.

## Client provider + hooks

```tsx
// app/layout.tsx
import { CasProvider } from '@cas-system/nextjs-cas-client';

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html>
      <body>
        {/* casServerUrl / casClientId / casCallbackUrl let login() build the
            CAS SSO redirect. They are NEXT_PUBLIC_* (no secret). */}
        <CasProvider
          casServerUrl={process.env.NEXT_PUBLIC_CAS_SERVER_URL}
          casClientId={process.env.NEXT_PUBLIC_CAS_CLIENT_ID}
          casCallbackUrl={process.env.NEXT_PUBLIC_CAS_CALLBACK_URL}
        >
          {children}
        </CasProvider>
      </body>
    </html>
  );
}
```

```tsx
// app/navbar.tsx
'use client';
import { useCasAuth, CasLoginButton } from '@cas-system/nextjs-cas-client';

export function Navbar() {
  const { user, isAuthenticated, logout } = useCasAuth();
  return isAuthenticated
    ? <button onClick={logout}>Sign out ({user?.username})</button>
    : <CasLoginButton>Sign in with SSO</CasLoginButton>;
}
```

`login('/page')` and `<CasLoginButton returnUrl="/page">` open that page after the login. Without a
page, the button uses the `returnUrl` parameter of the current address, which the middleware adds
when it sends somebody to `loginPath`.

`<CasProtectedRoute>` shows its content only to signed-in people. It decides what the browser shows,
so protect the data on the server, too.

## Server-side session helpers

```tsx
// app/dashboard/page.tsx
import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import { getCasSession } from '@cas-system/nextjs-cas-client/server';

export default async function DashboardPage() {
  const session = await getCasSession(await cookies());
  if (!session) redirect('/login');
  return <h1>Hello {session.user.username}</h1>;
}
```

```ts
// app/api/orders/[id]/route.ts
import { withCasAuth } from '@cas-system/nextjs-cas-client/server';

// Answers with 401 when nobody is signed in.
export const GET = withCasAuth(async (request, context, user) => {
  const { id } = await context.params; // a Promise since Next.js 15
  return Response.json({ id, message: `Hello ${user.username}` });
});
```

`getCasSession()` returns `{ user, createdAt, expiresAt, token }`, or `null` when nobody is
signed in. `token` is always `null`.

## What the CAS server sends

`user` has the fields `id`, `username` and `email`. `id` is a number, although its type here is
`string`, so write `String(user.id)` before you compare it.

**Roles.** One System does not send roles. Role checks such as `<CasProtectedRoute roles={['admin']}>`
refuse everybody unless your application adds `roles` to the user itself. The place for that is a
callback route of your own, instead of `createCallbackHandler()`:

```ts
// app/api/cas/callback/route.ts, with roles
import { cookies } from 'next/headers';
import { redirect } from 'next/navigation';
import type { NextRequest } from 'next/server';
import { CasClient, setCasSession } from '@cas-system/nextjs-cas-client/server';

const cas = new CasClient({
  serverUrl: process.env.CAS_SERVER_URL!,
  clientId: process.env.CAS_CLIENT_ID!,
  clientSecret: process.env.CAS_CLIENT_SECRET!,
});

// In a real application, a query of your database.
const ROLES: Record<string, string[]> = { '7': ['admin'] };

export async function GET(request: NextRequest) {
  const token = request.nextUrl.searchParams.get('token');
  const user = token ? await cas.validateToken(token) : null;
  if (!user) redirect('/login?error=invalid_token');

  await setCasSession(await cookies(), { ...user, roles: ROLES[user.id] ?? [] });
  redirect('/dashboard');
}
```

The roles are part of the session, so a change takes effect at the next login. A callback of your own
also decides itself which page to open.

**Linked accounts.** People can connect their One System account with an account they already have in
your application. One System then sends the name of that account in both `username` and `email`,
together with `is_linked: true`. So `email` is not always an address. Look for an existing account of
your own by name only if `is_linked` is `true`; otherwise recognise people by `id`, which never changes.

## Signing out

The logout route deletes the session cookie and then tells the CAS server, without waiting for the
answer. It answers a form with a redirect to `afterLogoutUrl`, and `logout()` opens `/`.

Signing out of your application does not end the session at One System. To end that too, send the
browser to `{CAS URL}/auth/logout`, where the person confirms it. For example, put a link on the page
that people see after signing out:

```html
<a href="https://cas.example.com/auth/logout">Also sign out of One System</a>
```

## What this SDK stores

| Where | What | How long | How to turn it off |
| ----- | ---- | -------- | ------------------ |
| Browser, cookie `cas_session` (`HttpOnly`, `SameSite=Lax`, `Secure` in production and over https) | The user from the CAS server (`id`, `username`, `email`, and `is_linked` for a linked account), your `roles` if you add them, and two timestamps, encrypted with AES-256-GCM | 8 hours, or `maxAge` | Not possible: it is the login session. The logout handler and `clearCasSession()` delete it |
| Browser, cookie `cas_return_to` (`HttpOnly`, `SameSite=Lax`, `Secure` as above) | The address of the page for which the middleware asked for a login | 10 minutes, or until the login | Not possible |
| Browser, cookie `cas_login_return_to` (`SameSite=Lax`, `Secure` over https) | The page given to `login()` or `CasLoginButton`, or the one that `CasProtectedRoute` did not show | 10 minutes, or until the login | Pass no page, and use the middleware instead of `CasProtectedRoute` |
| Your server | Nothing | | |

The SSO token is checked once, in the callback handler, and is not stored or logged. It is part
of the callback URL, so it can still appear in your access logs. By then it is used up.

Because the server keeps no list of sessions, signing out deletes the cookie in that browser
only. A copy of the cookie made earlier stays valid until it expires. Lower `maxAge` if that is
too long for your app.

## Upgrading from 1.0.1

- **Everybody signs in once more.** Cookies of older versions are no longer accepted.
- **A login lasts 8 hours, not 7 days**, and the server enforces it. To keep 7 days, pass
  `maxAge: 60 * 60 * 24 * 7` to `createCallbackHandler()`, or `{ maxAge }` as the fourth
  argument of `setCasSession()`.
- **`session.token` is `null`**, and `setCasSession()` ignores its `token` argument. The token is
  single use, so a stored copy had no purpose. There is no option to bring it back.
- **Protected paths with a dot in them now need a session.** `/dashboard/report.pdf` or
  `/dashboard/v1.2` used to be open to everybody. List files that must stay open in
  `publicPaths`. This matters most with `protectedPaths: ['/']`.
- **The longer entry decides between the two lists.** Before, `publicPaths` always won, so
  `publicPaths: ['/']` opened the whole site.
- **Protected paths answer with status 500 when the CAS settings are missing.** Before, they were
  served to everybody.
- **`x-cas-user` and `x-cas-authenticated` headers from callers are removed.** Letters outside
  ASCII are written as `\u` escapes in `x-cas-user`; `JSON.parse()` returns the original text.
- **Protected paths match in upper and lower case and with percent-encoding.** `/Dashboard` used to
  get past `protectedPaths: ['/dashboard']` when `rewrites()` served it.
- **Patterns in `protectedPaths` and `publicPaths` are refused.** With one, every request gets status
  500, and the log says which entry to change. `/admin/*` used to match nothing. Write `/admin`.
- **Remove the `matcher`** from your `proxy.ts` or `middleware.ts`. It leaves out addresses that need
  protection. See [Middleware](#middleware).
- **Protected pages are sent with `Cache-Control: private, no-store`.**
- **After login, people return to the page that they asked for.** Before, they always came to
  `afterLoginUrl`.
- **`returnUrl` only leads to pages of the app.** Other addresses are replaced by `afterLoginUrl`.
- **Redirects work behind a proxy, in a container and with a `basePath`.** The route handlers send
  addresses without a host name, and the middleware uses the host name of `CAS_CALLBACK_URL`.
- **Signing out no longer waits for the CAS server.** A form gets status 303 instead of 307, so the
  browser does not repeat the POST.
- **Redirects of the CAS server are refused.** If the log shows one, set `CAS_SERVER_URL` to the
  final address. Before, the client secret was sent on to the new address.
- **Requests to the CAS server end after 10 seconds.** They had no limit.
- **A user without `id` or `username` is refused.**
- **A `CAS_COOKIE_SECRET` with fewer than 32 characters is reported in the log.**
- **`withCasAuth()` no longer turns errors in your handler into a 401.** Next.js reports them. It also
  passes on the route context as Next.js gives it, so `params` is a Promise since Next.js 15.

## License

MIT

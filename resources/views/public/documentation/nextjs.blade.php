@extends('public.documentation.layout')

@section('title', 'Next.js Integration — CAS SSO')
@section('description', 'Complete guide for integrating Next.js App Router applications with CAS Single Sign-On using the @cas-system/nextjs-cas-client SDK.')

@php
    // Highlight palette tuned to the ONE codeblock surface (dark ink background).
    $kw  = 'color:#c7d2fe';        // keywords / accent-tinted
    $str = 'color:#a5b4fc';        // strings
    $fn  = 'color:#e2e8f0';        // functions / identifiers
    $var = 'color:#cbd5e1';        // variables
    $com = 'color:#64748b';        // comments
    $num = 'color:#93c5fd';        // numbers / literals
@endphp

@section('content')
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <div class="flex items-center gap-3 mb-4">
            <span class="os-icon-tile os-icon-tile-ink">
                <i class="fab fa-react"></i>
            </span>
            <div>
                <p class="os-eyebrow">Integration Guide</p>
                <h1 class="text-3xl font-extrabold text-[var(--color-ink)] tracking-tight leading-tight">Next.js (App Router)</h1>
            </div>
        </div>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed mb-4">{{ $nextjsGuide['description'] }}</p>
        <div class="flex flex-wrap gap-4 text-xs text-[var(--color-muted)]">
            <span><i class="fas fa-clock mr-1"></i>5 min setup</span>
            <span><i class="fas fa-signal mr-1"></i>Easy</span>
            <span><i class="fas fa-tag mr-1"></i>Next 14+ · React 18+ · Node 18.17+</span>
            <span><i class="fas fa-cube mr-1"></i>@cas-system/nextjs-cas-client</span>
        </div>
    </div>
</section>

<nav class="mb-12 os-card os-card-pad">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-3">On This Page</h2>
    <ol class="space-y-1.5 text-sm">
        <li><a href="#overview" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">1. Overview</a></li>
        <li><a href="#installation" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">2. Installation</a></li>
        <li><a href="#configuration" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">3. Configuration</a></li>
        <li><a href="#middleware" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">4. Next.js Middleware</a></li>
        <li><a href="#handlers" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">5. API Route Handlers</a></li>
        <li><a href="#server" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">6. Server-Side Auth</a></li>
        <li><a href="#client" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">7. Client Components</a></li>
        <li><a href="#flow" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">8. End-to-End Example</a></li>
        <li><a href="#credential-linking" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">9. Credential Linking (POST /auth/validate)</a></li>
    </ol>
</nav>

<section id="overview" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">1. Overview</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        The <code class="os-code-inline">@cas-system/nextjs-cas-client</code>
        SDK wires a Next.js App Router app into the One System CAS server. It ships everything you need: middleware to guard
        routes, App Router route handlers for the SSO callback / logout / user endpoints, server-side session helpers, and a client
        provider with hooks and components. The SDK depends only on the built-in <code class="os-code-inline">fetch</code>
        API — no external HTTP or crypto libraries.
    </p>
    <div class="os-card os-card-pad mb-2">
        <div class="os-codeblock-head mb-3"><span>Browser SSO flow</span></div>
        <ol class="space-y-3 text-sm text-[var(--color-ink-2)] list-decimal list-inside">
            <li>A <code class="os-code-inline">CasLoginButton</code> (or the middleware) redirects the browser to <code class="os-code-inline">GET {CAS_SERVER_URL}/sso/login?client_id={CLIENT_ID}</code>.</li>
            <li>After authenticating, the CAS server 302-redirects back to your registered callback with the token appended: <code class="os-code-inline">{callbackUrl}?token={JWT}</code>.</li>
            <li>The callback route handler reads <code class="os-code-inline">token</code> and validates it <strong>server-to-server</strong> via <code class="os-code-inline">POST {CAS_SERVER_URL}/api/validate-token</code> using the <code class="os-code-inline">client_secret</code>. The token is <strong>single-use</strong>.</li>
            <li>On success the handler sets an encrypted, <code class="os-code-inline">HttpOnly</code> session cookie and opens the page that the visitor asked for.</li>
        </ol>
    </div>
    <div class="os-alert os-alert-warning">
        <i class="fas fa-exclamation-triangle mt-0.5"></i>
        <div><strong>Never ship the client secret to the browser.</strong> Token validation, logout, and token issuance all happen server-side (middleware, route handlers, server helpers). Only <code class="os-code-inline">serverUrl</code> and <code class="os-code-inline">clientId</code> may reach client components.</div>
    </div>
</section>

<section id="installation" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">2. Installation</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">Install the published package from the npm registry.</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>Terminal — from the npm registry</span></div>
        <pre><code>npm install @cas-system/nextjs-cas-client
<span style="{{ $com }}"># peer deps: next >= 14, react >= 18, react-dom >= 18</span></code></pre>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>package.json</span></div>
        <pre><code>{
  <span style="{{ $str }}">"dependencies"</span>: {
    <span style="{{ $str }}">"@cas-system/nextjs-cas-client"</span>: <span style="{{ $str }}">"^1.0.1"</span>
  }
}</code></pre>
    </div>
</section>

<section id="configuration" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">3. Configuration</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        Set the CAS connection details as environment variables. The middleware and the session cookie read them directly, so use
        exactly these names.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>.env.local</span></div>
        <pre><code><span style="{{ $com }}"># Server-only — never exposed to the browser</span>
<span style="{{ $var }}">CAS_SERVER_URL</span>=<span style="{{ $str }}">https://your-cas-server.com</span>
<span style="{{ $var }}">CAS_CLIENT_ID</span>=<span style="{{ $str }}">your_client_id</span>
<span style="{{ $var }}">CAS_CLIENT_SECRET</span>=<span style="{{ $str }}">your_client_secret</span>
<span style="{{ $var }}">CAS_CALLBACK_URL</span>=<span style="{{ $str }}">https://your-app.com/api/cas/callback</span>
<span style="{{ $var }}">CAS_COOKIE_SECRET</span>=<span style="{{ $str }}">a_random_value</span> <span style="{{ $com }}"># openssl rand -base64 32</span>

<span style="{{ $com }}"># Safe to expose for the client-side login redirect</span>
<span style="{{ $var }}">NEXT_PUBLIC_CAS_SERVER_URL</span>=<span style="{{ $str }}">https://your-cas-server.com</span>
<span style="{{ $var }}">NEXT_PUBLIC_CAS_CLIENT_ID</span>=<span style="{{ $str }}">your_client_id</span>
<span style="{{ $var }}">NEXT_PUBLIC_CAS_CALLBACK_URL</span>=<span style="{{ $str }}">https://your-app.com/api/cas/callback</span></code></pre>
    </div>
    <ul class="space-y-2 text-sm text-[var(--color-ink-2)] list-disc pl-5 mb-6">
        <li><code class="os-code-inline">CAS_SERVER_URL</code> must be the final address, with <code class="os-code-inline">https://</code>. Requests with the token and the client secret do not follow redirects, and end after 10 seconds.</li>
        <li><code class="os-code-inline">CAS_CALLBACK_URL</code> also tells the middleware the public host name of your app. Behind a proxy or in a container, Next.js often knows only an internal address.</li>
        <li><code class="os-code-inline">CAS_COOKIE_SECRET</code> encrypts the session cookie. Use a random value of at least 32 characters. Without it, the cookie uses <code class="os-code-inline">CAS_CLIENT_SECRET</code>. The key also depends on <code class="os-code-inline">CAS_CLIENT_ID</code>, so apps with the same secret do not accept each other's sessions.</li>
    </ul>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>lib/cas.ts — shared server config</span></div>
        <pre><code><span style="{{ $kw }}">import</span> <span style="{{ $kw }}">type</span> { CasServerConfig } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/server'</span>;

<span style="{{ $kw }}">export const</span> casConfig: CasServerConfig = {
  serverUrl:    process.env.<span style="{{ $var }}">CAS_SERVER_URL</span>!,
  clientId:     process.env.<span style="{{ $var }}">CAS_CLIENT_ID</span>!,
  clientSecret: process.env.<span style="{{ $var }}">CAS_CLIENT_SECRET</span>!,
  callbackUrl:  process.env.<span style="{{ $var }}">CAS_CALLBACK_URL</span>,
};</code></pre>
    </div>
</section>

<section id="middleware" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">4. Next.js Middleware</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        <code class="os-code-inline">createCasMiddleware</code> guards the configured
        <code class="os-code-inline">protectedPaths</code>. Unauthenticated requests are redirected to your
        <code class="os-code-inline">loginPath</code> (or straight to the CAS SSO page). The middleware keeps the requested address in a
        cookie for 10 minutes, and the callback handler opens it after the login.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>proxy.ts, or middleware.ts before Next.js 16 (project root)</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { createCasMiddleware } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/middleware'</span>;

<span style="{{ $kw }}">export default</span> <span style="{{ $fn }}">createCasMiddleware</span>({
  protectedPaths: [<span style="{{ $str }}">'/dashboard'</span>, <span style="{{ $str }}">'/admin'</span>, <span style="{{ $str }}">'/settings'</span>],
  publicPaths:    [<span style="{{ $str }}">'/dashboard/help'</span>], <span style="{{ $com }}">// optional: exceptions below a protected path</span>
  loginPath:      <span style="{{ $str }}">'/login'</span>, <span style="{{ $com }}">// optional: omit it to redirect straight to CAS</span>
});</code></pre>
    </div>
    <div class="os-alert os-alert-warning mt-6">
        <i class="fas fa-shield-halved mt-0.5"></i>
        <div>
            <strong>Do not add a <code class="os-code-inline">matcher</code>.</strong> The middleware lets the files of Next.js itself through.
            On an address that a <code class="os-code-inline">matcher</code> leaves out, it can neither ask for a login nor remove a forged
            <code class="os-code-inline">x-cas-user</code> header. For example, <code class="os-code-inline">/dashboard/:path*</code> leaves out
            <code class="os-code-inline">/Dashboard/…</code>, which <code class="os-code-inline">rewrites()</code> accepts.
        </div>
    </div>
    <ul class="space-y-2 text-sm text-[var(--color-ink-2)] list-disc pl-5 mt-6">
        <li>An entry is a plain path and covers everything below it. A pattern such as <code class="os-code-inline">/admin/*</code> is refused: every request gets status 500, and the log says which entry to change.</li>
        <li>With <code class="os-code-inline">rewrites()</code>, list the address that the browser asks for, not only its destination.</li>
        <li>Protected pages are sent with <code class="os-code-inline">Cache-Control: private, no-store</code>, so that no shared cache gives them to somebody else.</li>
        <li>Do not set <code class="os-code-inline">skipProxyUrlNormalize</code> (<code class="os-code-inline">skipMiddlewareUrlNormalize</code> before Next.js 16). With it, the middleware lets requests for the data of protected pages through.</li>
        <li>The middleware is the first check, not the only one. Also call <code class="os-code-inline">getCasSession()</code> or <code class="os-code-inline">withCasAuth()</code> where you load the data.</li>
        <li>Keep Next.js up to date. Several older versions let a caller skip any middleware. The oldest ones without such a known gap are 15.5.18 and 16.2.11 (December 2026). Next.js 14 no longer gets security fixes.</li>
    </ul>
</section>

<section id="handlers" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">5. API Route Handlers</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        Wire up three App Router route handlers. The callback validates the single-use token and creates the session; logout deletes
        the session cookie; the user endpoint hydrates the client provider.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/api/cas/callback/route.ts</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { createCallbackHandler } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/handlers'</span>;
<span style="{{ $kw }}">import</span> { casConfig } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@/lib/cas'</span>;

<span style="{{ $com }}">// Reads ?token=JWT, validates it server-to-server, sets the session cookie,</span>
<span style="{{ $com }}">// then opens the page that the visitor asked for, or afterLoginUrl.</span>
<span style="{{ $kw }}">export const</span> GET = <span style="{{ $fn }}">createCallbackHandler</span>({
  cas: casConfig,
  afterLoginUrl: <span style="{{ $str }}">'/dashboard'</span>,
});</code></pre>
    </div>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/api/cas/logout/route.ts</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { createLogoutHandler } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/handlers'</span>;
<span style="{{ $kw }}">import</span> { casConfig } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@/lib/cas'</span>;

<span style="{{ $kw }}">export const</span> POST = <span style="{{ $fn }}">createLogoutHandler</span>({
  cas: casConfig,
  afterLogoutUrl: <span style="{{ $str }}">'/'</span>,
});</code></pre>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>app/api/cas/user/route.ts</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { createUserHandler } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/handlers'</span>;

<span style="{{ $com }}">// Returns { user } from the encrypted session cookie, or 401 when absent.</span>
<span style="{{ $kw }}">export const</span> GET = <span style="{{ $fn }}">createUserHandler</span>();</code></pre>
    </div>
    <div class="os-alert mt-6">
        <i class="fas fa-right-from-bracket mt-0.5"></i>
        <div>
            <strong>Signing out</strong> of your application does not end the session at One System. To end that too, send the
            browser to <code class="os-code-inline">{CAS URL}/auth/logout</code>, where the person confirms it. For example, put a link to it on the page that
            people see after signing out. Your server keeps no list of sessions: signing out deletes the cookie in that browser, and
            a copy made earlier stays valid until it expires, after 8 hours or the <code class="os-code-inline">maxAge</code> of the callback handler.
        </div>
    </div>
    <div class="os-alert mt-6">
        <i class="fas fa-link mt-0.5"></i>
        <div>
            <strong>Linked accounts.</strong> People can connect their One System account with an account they already have in your
            application. One System then sends the name of that account in both <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, together with
            <code class="os-code-inline">is_linked: true</code>. So <code class="os-code-inline">email</code> is not always an address. Look for an existing account of your own by name only if
            <code class="os-code-inline">is_linked</code> is <code class="os-code-inline">true</code>; otherwise recognise people by <code class="os-code-inline">id</code>, which never changes.
        </div>
    </div>
</section>

<section id="server" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">6. Server-Side Auth</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        Read the session in Server Components with <code class="os-code-inline">getCasSession</code>,
        or protect a route handler with the <code class="os-code-inline">withCasAuth</code> wrapper, which injects the verified
        <code class="os-code-inline">CasUser</code> and returns <code class="os-code-inline">401</code> when there is no valid session.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/dashboard/page.tsx — Server Component</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { cookies } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'next/headers'</span>;
<span style="{{ $kw }}">import</span> { redirect } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'next/navigation'</span>;
<span style="{{ $kw }}">import</span> { getCasSession } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/server'</span>;

<span style="{{ $kw }}">export default async function</span> <span style="{{ $fn }}">DashboardPage</span>() {
  <span style="{{ $kw }}">const</span> session = <span style="{{ $kw }}">await</span> <span style="{{ $fn }}">getCasSession</span>(<span style="{{ $kw }}">await</span> <span style="{{ $fn }}">cookies</span>());
  <span style="{{ $kw }}">if</span> (!session) <span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/login'</span>);

  <span style="{{ $kw }}">return</span> &lt;h1&gt;Welcome {session.user.username}&lt;/h1&gt;;
}</code></pre>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>app/api/profile/route.ts — protected handler</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { withCasAuth } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/server'</span>;

<span style="{{ $kw }}">export const</span> GET = <span style="{{ $fn }}">withCasAuth</span>(<span style="{{ $kw }}">async</span> (req, ctx, user) => {
  <span style="{{ $kw }}">return</span> Response.<span style="{{ $fn }}">json</span>({ message: <span style="{{ $str }}">`Hello ${user.username}`</span>, user });
});</code></pre>
    </div>
</section>

<section id="client" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">7. Client Components</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        Wrap the app in <code class="os-code-inline">CasProvider</code>, then read auth state with the
        <code class="os-code-inline">useCasAuth</code> / <code class="os-code-inline">useCasUser</code> hooks and the
        <code class="os-code-inline">CasLoginButton</code> / <code class="os-code-inline">CasProtectedRoute</code> components.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/layout.tsx</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { CasProvider } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client'</span>;

<span style="{{ $kw }}">export default function</span> <span style="{{ $fn }}">RootLayout</span>({ children }: { children: React.ReactNode }) {
  <span style="{{ $kw }}">return</span> (
    &lt;html&gt;
      &lt;body&gt;
        &lt;CasProvider
          casServerUrl={process.env.<span style="{{ $var }}">NEXT_PUBLIC_CAS_SERVER_URL</span>}
          casClientId={process.env.<span style="{{ $var }}">NEXT_PUBLIC_CAS_CLIENT_ID</span>}
          casCallbackUrl={process.env.<span style="{{ $var }}">NEXT_PUBLIC_CAS_CALLBACK_URL</span>}
        &gt;
          {children}
        &lt;/CasProvider&gt;
      &lt;/body&gt;
    &lt;/html&gt;
  );
}</code></pre>
    </div>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>components/Navbar.tsx</span></div>
        <pre><code><span style="{{ $str }}">'use client'</span>;
<span style="{{ $kw }}">import</span> { useCasAuth, CasLoginButton } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client'</span>;

<span style="{{ $kw }}">export function</span> <span style="{{ $fn }}">Navbar</span>() {
  <span style="{{ $kw }}">const</span> { user, isAuthenticated, logout } = <span style="{{ $fn }}">useCasAuth</span>();

  <span style="{{ $kw }}">return</span> isAuthenticated ? (
    &lt;button onClick={logout}&gt;Sign out ({user?.username})&lt;/button&gt;
  ) : (
    &lt;CasLoginButton&gt;Sign in with SSO&lt;/CasLoginButton&gt;
  );
}</code></pre>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>components/AdminPanel.tsx — role-gated</span></div>
        <pre><code><span style="{{ $str }}">'use client'</span>;
<span style="{{ $kw }}">import</span> { CasProtectedRoute, useCasUser } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client'</span>;

<span style="{{ $kw }}">export function</span> <span style="{{ $fn }}">AdminPanel</span>() {
  <span style="{{ $kw }}">const</span> { hasRole } = <span style="{{ $fn }}">useCasUser</span>();

  <span style="{{ $kw }}">return</span> (
    &lt;CasProtectedRoute roles={[<span style="{{ $str }}">'admin'</span>]}&gt;
      {hasRole(<span style="{{ $str }}">'admin'</span>) &amp;&amp; &lt;h1&gt;Admin tools&lt;/h1&gt;}
    &lt;/CasProtectedRoute&gt;
  );
}</code></pre>
    </div>
    <div class="os-alert mt-6 mb-6">
        <i class="fas fa-user-tag mt-0.5"></i>
        <div>
            <strong>Roles.</strong> One System does not send roles. Role checks refuse everybody unless your application adds a role
            to the user itself. The place for that is a callback route of your own, instead of
            <code class="os-code-inline">createCallbackHandler()</code>. Such a route also decides itself which page to open.
        </div>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>app/api/cas/callback/route.ts — with roles</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { cookies } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'next/headers'</span>;
<span style="{{ $kw }}">import</span> { redirect } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'next/navigation'</span>;
<span style="{{ $kw }}">import</span> <span style="{{ $kw }}">type</span> { NextRequest } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'next/server'</span>;
<span style="{{ $kw }}">import</span> { CasClient, setCasSession } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/server'</span>;
<span style="{{ $kw }}">import</span> { casConfig } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@/lib/cas'</span>;

<span style="{{ $kw }}">const</span> cas = <span style="{{ $kw }}">new</span> <span style="{{ $fn }}">CasClient</span>(casConfig);

<span style="{{ $com }}">// In a real application, a query of your database.</span>
<span style="{{ $kw }}">const</span> ROLES: Record&lt;string, string[]&gt; = { <span style="{{ $str }}">'7'</span>: [<span style="{{ $str }}">'admin'</span>] };

<span style="{{ $kw }}">export async function</span> <span style="{{ $fn }}">GET</span>(request: NextRequest) {
  <span style="{{ $kw }}">const</span> token = request.nextUrl.searchParams.<span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'token'</span>);
  <span style="{{ $kw }}">const</span> user = token ? <span style="{{ $kw }}">await</span> cas.<span style="{{ $fn }}">validateToken</span>(token) : <span style="{{ $kw }}">null</span>;
  <span style="{{ $kw }}">if</span> (!user) <span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/login?error=invalid_token'</span>);

  <span style="{{ $kw }}">await</span> <span style="{{ $fn }}">setCasSession</span>(<span style="{{ $kw }}">await</span> <span style="{{ $fn }}">cookies</span>(), { ...user, roles: ROLES[user.id] ?? [] });
  <span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/dashboard'</span>);
}</code></pre>
    </div>
    <div class="os-alert os-alert-warning mt-6">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <div>
            <code class="os-code-inline">CasProtectedRoute</code> decides what the browser shows. It does not protect data, so also check the user on the server,
            with <code class="os-code-inline">getCasSession()</code> or <code class="os-code-inline">withCasAuth()</code>.
        </div>
    </div>
</section>

<section id="flow" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">8. End-to-End Example</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        A minimal login page that kicks off the SSO flow. The button redirects to the CAS server; after authentication the browser lands
        on <code class="os-code-inline">/api/cas/callback?token=…</code>, the handler validates the token server-to-server and sets the
        session cookie, then the browser opens the page that the visitor asked for, or <code class="os-code-inline">/dashboard</code>.
        After a failed login, the browser comes back to <code class="os-code-inline">/login?error=…</code>.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/login/page.tsx</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { CasLoginButton } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client'</span>;

<span style="{{ $kw }}">type</span> Props = { searchParams: Promise&lt;{ error?: string }&gt; };

<span style="{{ $kw }}">export default async function</span> <span style="{{ $fn }}">LoginPage</span>({ searchParams }: Props) {
  <span style="{{ $kw }}">const</span> { error } = <span style="{{ $kw }}">await</span> searchParams;
  <span style="{{ $kw }}">return</span> (
    &lt;main&gt;
      &lt;h1&gt;Sign in&lt;/h1&gt;
      {error &amp;&amp; &lt;p&gt;The login did not work. Please try again.&lt;/p&gt;}
      &lt;CasLoginButton&gt;Continue with SSO&lt;/CasLoginButton&gt;
    &lt;/main&gt;
  );
}</code></pre>
    </div>

    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        For machine-to-machine flows, the server-side <code class="os-code-inline">CasClient</code> can issue a token for a known username
        (the CAS issuance endpoint is IP-whitelisted) and validate tokens directly:
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>Server-to-server with CasClient</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { CasClient } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@cas-system/nextjs-cas-client/server'</span>;
<span style="{{ $kw }}">import</span> { casConfig } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@/lib/cas'</span>;

<span style="{{ $kw }}">const</span> cas = <span style="{{ $kw }}">new</span> <span style="{{ $fn }}">CasClient</span>(casConfig);

<span style="{{ $com }}">// POST {CAS_SERVER_URL}/api/sso/token { client_id, client_secret, username }</span>
<span style="{{ $kw }}">const</span> token = <span style="{{ $kw }}">await</span> cas.<span style="{{ $fn }}">generateToken</span>(<span style="{{ $str }}">'jdoe'</span>);

<span style="{{ $com }}">// POST {CAS_SERVER_URL}/api/validate-token { token, client_id, client_secret }</span>
<span style="{{ $kw }}">const</span> user = <span style="{{ $kw }}">await</span> cas.<span style="{{ $fn }}">validateToken</span>(token!);
<span style="{{ $kw }}">if</span> (user) {
  <span style="{{ $com }}">// user.id, user.username, user.email</span>
}</code></pre>
    </div>

    <div class="os-alert os-alert-success">
        <i class="fas fa-check-circle mt-0.5"></i>
        <div><strong>Done!</strong> The middleware now guards your protected paths, the callback creates an encrypted session cookie on the single-use token, and client components read the user via <code class="os-code-inline">useCasAuth</code>. Serve over HTTPS in production so the <code class="os-code-inline">Secure</code> session cookie is honoured.</div>
    </div>
</section>

<section id="credential-linking" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">9. Credential Linking (POST /auth/validate)</h2>
    <p class="text-[var(--color-ink-2)] leading-relaxed mb-4">
        When a user links a client account in the CAS dashboard whose username or email differs from their own CAS identity,
        CAS validates their password server-to-server via <code class="os-code-inline">POST /auth/validate</code>
        (<code class="os-code-inline">{"username": "...", "password": "..."}</code> &rarr; <code class="os-code-inline">200 {"valid": true}</code>).
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>app/auth/validate/route.ts</span></div>
        <pre><code><span style="{{ $kw }}">import</span> { NextResponse } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'next/server'</span>;
<span style="{{ $kw }}">import</span> { verifyUserPassword } <span style="{{ $kw }}">from</span> <span style="{{ $str }}">'@/lib/users'</span>;

<span style="{{ $kw }}">export async function</span> <span style="{{ $fn }}">POST</span>(req: Request) {
  <span style="{{ $kw }}">const</span> { username, password } = <span style="{{ $kw }}">await</span> req.<span style="{{ $fn }}">json</span>();
  <span style="{{ $kw }}">if</span> (!username || !password) {
    <span style="{{ $kw }}">return</span> NextResponse.<span style="{{ $fn }}">json</span>({ valid: <span style="{{ $kw }}">false</span> }, { status: 400 });
  }
  <span style="{{ $kw }}">const</span> ok = <span style="{{ $kw }}">await</span> <span style="{{ $fn }}">verifyUserPassword</span>(username, password);
  <span style="{{ $kw }}">return</span> NextResponse.<span style="{{ $fn }}">json</span>({ valid: ok }, { status: ok ? 200 : 401 });
}</code></pre>
    </div>
    @include('public.documentation.partials.credential-check-note')
</section>

<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Next Steps</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('docs.api.overview') }}" class="os-card os-card-hover group flex items-center gap-3 p-4"><i class="fas fa-code text-[var(--color-muted)] group-hover:text-[var(--color-accent)] text-sm"></i><span class="text-sm font-medium text-[var(--color-ink-2)] group-hover:text-[var(--color-ink)]">API Reference</span></a>
        <a href="{{ route('docs.security') }}" class="os-card os-card-hover group flex items-center gap-3 p-4"><i class="fas fa-shield-alt text-[var(--color-muted)] group-hover:text-[var(--color-accent)] text-sm"></i><span class="text-sm font-medium text-[var(--color-ink-2)] group-hover:text-[var(--color-ink)]">Security Guide</span></a>
        <a href="{{ route('docs.sdks') }}" class="os-card os-card-hover group flex items-center gap-3 p-4"><i class="fas fa-cube text-[var(--color-muted)] group-hover:text-[var(--color-accent)] text-sm"></i><span class="text-sm font-medium text-[var(--color-ink-2)] group-hover:text-[var(--color-ink)]">SDKs &amp; Packages</span></a>
    </div>
</section>
@endsection

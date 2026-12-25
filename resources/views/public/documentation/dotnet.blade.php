@extends('public.documentation.layout')

@section('title', '.NET / C# integration — CAS SSO')
@section('description', 'Integrate ASP.NET Core applications with CAS single sign-on using the CasSystem.Client package.')

@section('content')
@php
    // Highlight palette tuned to the ONE codeblock surface (dark ink background).
    $kw  = 'color:#c7d2fe';        // keywords / accent-tinted
    $str = 'color:#a5b4fc';        // strings
    $fn  = 'color:#e2e8f0';        // functions / identifiers
    $var = 'color:#cbd5e1';        // variables
    $com = 'color:#64748b';        // comments
    $num = 'color:#93c5fd';        // numbers / literals
@endphp
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <div class="flex items-center gap-3 mb-4">
            <span class="os-icon-tile os-icon-tile-ink">
                <i class="fab fa-microsoft"></i>
            </span>
            <div>
                <p class="os-eyebrow">Integration guide</p>
                <h1 class="text-3xl font-bold text-[var(--color-ink)] tracking-tight leading-tight">.NET / C#</h1>
            </div>
        </div>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed mb-4">{{ $dotnetGuide['description'] }}</p>
        <div class="flex flex-wrap gap-2">
            <span class="os-badge"><i class="fas fa-clock"></i>10 min setup</span>
            <span class="os-badge"><i class="fas fa-signal"></i>Intermediate</span>
            <span class="os-badge os-badge-accent"><i class="fas fa-tag"></i>CasSystem.Client 2.1 · .NET 8 / .NET Framework 4.8</span>
        </div>
    </div>
</section>

<nav class="mb-12 os-card os-card-pad">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-3">On this page</h2>
    <ol class="space-y-1.5 text-sm">
        <li><a href="#installation" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">1. NuGet installation</a></li>
        <li><a href="#configuration" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">2. Register the client</a></li>
        <li><a href="#flow" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">3. SSO login &amp; callback</a></li>
        <li><a href="#middleware" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">4. Protect routes with middleware</a></li>
        <li><a href="#roles" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">5. Role checks</a></li>
        <li><a href="#credential-linking" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">6. Credential linking (POST /auth/validate)</a></li>
    </ol>
</nav>

<section id="installation" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-2">1. NuGet installation</h2>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mb-4">
        Add the <code class="os-code-inline">CasSystem.Client</code> package (<code class="os-code-inline">2.1.0+</code>).
        It multi-targets <code class="os-code-inline">net8.0</code>, <code class="os-code-inline">netstandard2.0</code>, and
        <code class="os-code-inline">net48</code> (.NET Framework 4.8). All targets include
        <code class="os-code-inline">CasClient</code> and <code class="os-code-inline">CasConfig</code>; ASP.NET Core 8
        projects also get <code class="os-code-inline">CasAuthMiddleware</code>, <code class="os-code-inline">AddCasClient()</code> and
        <code class="os-code-inline">UseCasAuth()</code>.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>.NET CLI</span></div>
        <pre><code>dotnet add package CasSystem.Client</code></pre>
    </div>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mt-4 mb-2">Or via the Package Manager console:</p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Package Manager</span></div>
        <pre><code>Install-Package CasSystem.Client</code></pre>
    </div>
</section>

<section id="configuration" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-2">2. Register the client</h2>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mb-4">
        Configure CAS with a <code class="os-code-inline">CasConfig</code> object and register it in the DI container
        with <code class="os-code-inline">AddCasClient(...)</code>. The client secret is sent server-to-server only, so
        keep it out of any browser-facing code. Pull values from configuration or environment in production.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Program.cs</span></div>
        <pre><code><span style="{{ $kw }}">using</span> System.Text.Json;
<span style="{{ $kw }}">using</span> CasSystem.Client;

<span style="{{ $kw }}">var</span> builder = WebApplication.<span style="{{ $fn }}">CreateBuilder</span>(args);

builder.Services.<span style="{{ $fn }}">AddCasClient</span>(<span style="{{ $kw }}">new</span> <span style="{{ $fn }}">CasConfig</span>
{
    ServerUrl = <span style="{{ $str }}">"https://your-cas-server.com"</span>,
    ClientId = <span style="{{ $str }}">"your_client_id"</span>,
    ClientSecret = <span style="{{ $str }}">"your_client_secret"</span>,
    CallbackUrl = <span style="{{ $str }}">"https://your-app.com/cas/callback"</span>,
});

<span style="{{ $com }}">// Sessions need a cache. This one is in the memory of the process.</span>
builder.Services.<span style="{{ $fn }}">AddDistributedMemoryCache</span>();
builder.Services.<span style="{{ $fn }}">AddSession</span>();
builder.Services.<span style="{{ $fn }}">AddControllers</span>();

<span style="{{ $kw }}">var</span> app = builder.<span style="{{ $fn }}">Build</span>();

<span style="{{ $com }}">// A sign-in must start a new session. Without the old cookie, UseSession() does that.</span>
app.<span style="{{ $fn }}">Use</span>((ctx, next) =&gt;
{
    <span style="{{ $kw }}">if</span> (ctx.Request.Path.<span style="{{ $fn }}">StartsWithSegments</span>(<span style="{{ $str }}">"/cas/callback"</span>)) ctx.Request.Headers.<span style="{{ $fn }}">Remove</span>(<span style="{{ $str }}">"Cookie"</span>);
    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">next</span>(ctx);
});
app.<span style="{{ $fn }}">UseSession</span>();</code></pre>
    </div>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mt-4">
        ASP.NET Core cannot give an existing session a new id. Without the small middleware above, a session id that
        somebody planted in the browser before the sign-in would still work after it. The callback therefore sees no cookies at
        all.
    </p>
    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            One System sends the browser to the callback address that is registered for this client. <code class="os-code-inline">CallbackUrl</code> is
            only a note for yourself: the client does not send it.
        </div>
    </div>
    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            For <code class="os-code-inline">ServerUrl</code>, use the address that answers directly, usually the one with <code class="os-code-inline">https://</code>. The client does
            not follow redirects, because they would hand token and client secret to another server. If there is one, the
            sign-in fails, and the log names the server it leads to.
        </div>
    </div>
</section>

<section id="flow" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-2">3. SSO login &amp; callback</h2>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mb-4">
        Send the browser to the CAS login URL. After authentication the server 302-redirects back to your registered
        callback with <code class="os-code-inline">?token={JWT}</code>. Read that token and validate it
        server-to-server with <code class="os-code-inline">ValidateTokenAsync</code>, which calls
        <code class="os-code-inline">POST /api/validate-token</code>. The token is single-use — validate once, then
        create your own session.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Program.cs (continued)</span></div>
        <pre><code>app.<span style="{{ $fn }}">MapGet</span>(<span style="{{ $str }}">"/cas/login"</span>, (<span style="{{ $fn }}">CasClient</span> cas) =&gt; Results.<span style="{{ $fn }}">Redirect</span>(cas.<span style="{{ $fn }}">GetLoginUrl</span>()));

<span style="{{ $com }}">// The One System ids of your administrators. Read them from your own database.</span>
<span style="{{ $kw }}">var</span> administrators = <span style="{{ $kw }}">new</span> <span style="{{ $fn }}">HashSet</span>&lt;<span style="{{ $kw }}">string</span>&gt; { <span style="{{ $str }}">"7"</span>, <span style="{{ $str }}">"12"</span> };

<span style="{{ $com }}">// The callback address that you registered at One System</span>
app.<span style="{{ $fn }}">MapGet</span>(<span style="{{ $str }}">"/cas/callback"</span>, <span style="{{ $kw }}">async</span> (<span style="{{ $kw }}">string</span> token, <span style="{{ $fn }}">CasClient</span> cas, <span style="{{ $fn }}">HttpContext</span> ctx) =&gt;
{
    <span style="{{ $com }}">// A token works once: store the user, not the token.</span>
    <span style="{{ $kw }}">var</span> user = <span style="{{ $kw }}">await</span> cas.<span style="{{ $fn }}">ValidateTokenAsync</span>(token);
    <span style="{{ $kw }}">if</span> (user == <span style="{{ $kw }}">null</span>) <span style="{{ $kw }}">return</span> Results.<span style="{{ $fn }}">Unauthorized</span>();
    <span style="{{ $kw }}">if</span> (administrators.<span style="{{ $fn }}">Contains</span>(user[<span style="{{ $str }}">"id"</span>].<span style="{{ $fn }}">ToString</span>()!)) user[<span style="{{ $str }}">"roles"</span>] = <span style="{{ $kw }}">new</span>[] { <span style="{{ $str }}">"admin"</span> };

    <span style="{{ $com }}">// The middleware expects the user as JSON under this name.</span>
    ctx.Session.<span style="{{ $fn }}">SetString</span>(<span style="{{ $str }}">"cas_user"</span>, JsonSerializer.<span style="{{ $fn }}">Serialize</span>(user));
    <span style="{{ $kw }}">return</span> Results.<span style="{{ $fn }}">Redirect</span>(<span style="{{ $str }}">"/dashboard"</span>);
});

app.<span style="{{ $fn }}">MapPost</span>(<span style="{{ $str }}">"/cas/logout"</span>, (<span style="{{ $fn }}">HttpContext</span> ctx) =&gt;
{
    ctx.Session.<span style="{{ $fn }}">Clear</span>();
    <span style="{{ $kw }}">return</span> Results.<span style="{{ $fn }}">Redirect</span>(<span style="{{ $str }}">"/"</span>);
});</code></pre>
    </div>
    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            <code class="os-code-inline">ValidateTokenAsync</code> returns a <code class="os-code-inline">Dictionary&lt;string, object&gt;?</code> with the user: <code class="os-code-inline">id</code>,
            <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, and for a linked account <code class="os-code-inline">is_linked</code>. It returns <code class="os-code-inline">null</code> for every reply
            other than a 200 with <code class="os-code-inline">valid: true</code> and a user who has an id and a username.
        </div>
    </div>
    <ul class="text-sm text-[var(--color-ink-2)] leading-relaxed space-y-2 list-disc pl-5 mt-6">
        <li>
            <strong>Linked accounts.</strong> People can connect their One System account with an account they already have in
            your application. One System then sends the name of that account in both <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, together
            with <code class="os-code-inline">is_linked: true</code>. So <code class="os-code-inline">email</code> is not always an address. Look for an existing account of your own by
            name only if <code class="os-code-inline">is_linked</code> is <code class="os-code-inline">true</code>; otherwise recognise people by <code class="os-code-inline">id</code>, which never changes.
        </li>
        <li>
            <strong>Signing out</strong> of your application does not end the session at One System. To end that too, send the
            browser to <code class="os-code-inline">{CAS URL}/auth/logout</code>, where the person confirms it.
        </li>
    </ul>
</section>

<section id="middleware" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-2">4. Protect routes with middleware</h2>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mb-4">
        <code class="os-code-inline">UseCasAuth(protectedPaths, loginUrl, requiredRoles)</code> protects every address that begins with one of the paths,
        in upper or lower case. It reads the user from the session, or checks a <code class="os-code-inline">Bearer</code> token with One System, and puts
        the user into <code class="os-code-inline">HttpContext.Items["cas_user"]</code>. Call it after <code class="os-code-inline">UseSession()</code> and before
        <code class="os-code-inline">UseStaticFiles()</code>, so that it also protects files.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Program.cs (continued)</span></div>
        <pre><code><span style="{{ $com }}">// Everything under these paths needs a signed-in user. Others are sent to /cas/login.</span>
app.<span style="{{ $fn }}">UseCasAuth</span>(<span style="{{ $kw }}">new</span>[] { <span style="{{ $str }}">"/dashboard"</span>, <span style="{{ $str }}">"/api/dashboard"</span> }, <span style="{{ $str }}">"/cas/login"</span>);
<span style="{{ $com }}">// Only for users with the role "admin". The callback above adds the role.</span>
app.<span style="{{ $fn }}">UseCasAuth</span>(<span style="{{ $kw }}">new</span>[] { <span style="{{ $str }}">"/admin"</span> }, <span style="{{ $str }}">"/cas/login"</span>, <span style="{{ $kw }}">new</span>[] { <span style="{{ $str }}">"admin"</span> });

app.<span style="{{ $fn }}">MapGet</span>(<span style="{{ $str }}">"/dashboard"</span>, (<span style="{{ $fn }}">HttpContext</span> ctx) =&gt; Results.<span style="{{ $fn }}">Json</span>(<span style="{{ $kw }}">new</span> { user = ctx.Items[<span style="{{ $str }}">"cas_user"</span>] }));
app.<span style="{{ $fn }}">MapControllers</span>();

app.<span style="{{ $fn }}">Run</span>();</code></pre>
    </div>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mt-4 mb-2">
        In a controller, read the same item. <code class="os-code-inline">"/api/dashboard"</code> is among the protected paths above. Without that,
        <code class="os-code-inline">cas_user</code> is always missing here:
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Controllers/DashboardController.cs</span></div>
        <pre><code><span style="{{ $kw }}">using</span> Microsoft.AspNetCore.Mvc;

[ApiController]
[<span style="{{ $fn }}">Route</span>(<span style="{{ $str }}">"api/[controller]"</span>)]
<span style="{{ $kw }}">public class</span> <span style="{{ $fn }}">DashboardController</span> : <span style="{{ $fn }}">ControllerBase</span>
{
    [HttpGet]
    <span style="{{ $kw }}">public</span> <span style="{{ $fn }}">IActionResult</span> <span style="{{ $fn }}">Index</span>()
    {
        <span style="{{ $kw }}">var</span> user = <span style="{{ $fn }}">HttpContext</span>.Items[<span style="{{ $str }}">"cas_user"</span>] <span style="{{ $kw }}">as</span> <span style="{{ $fn }}">Dictionary</span>&lt;<span style="{{ $kw }}">string</span>, <span style="{{ $kw }}">object</span>&gt;;
        <span style="{{ $kw }}">if</span> (user == <span style="{{ $kw }}">null</span>) <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">Unauthorized</span>();
        <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">Ok</span>(<span style="{{ $kw }}">new</span> { user });
    }
}</code></pre>
    </div>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mt-4">
        One System always returns to the callback address that you registered. The middleware adds the path that somebody asked
        for to your login address, as <code class="os-code-inline">return_url</code>. To go back there, keep it when <code class="os-code-inline">/cas/login</code> is called, for example
        in a cookie that lives for a few minutes, and use it at the end of the callback. <code class="os-code-inline">Program.cs</code> drops the cookies of
        the callback request, so read it before that. Accept only a path that starts with <code class="os-code-inline">/</code> and a letter or digit,
        because anybody can write another address there.
    </p>
</section>

<section id="roles" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-2">5. Role checks</h2>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mb-4">
        One System does not send roles. Role checks refuse everybody unless your application adds a role to the user itself, as
        the callback in section 3 does. That works for people who sign in with the browser. A user who signs in with a
        <code class="os-code-inline">Bearer</code> token gets no role, so a path that needs a role answers <code class="os-code-inline">403</code>. Protect such addresses without
        roles, and check the user in your own code.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Role checks in a page or controller</span></div>
        <pre><code><span style="{{ $kw }}">var</span> user = <span style="{{ $fn }}">HttpContext</span>.Items[<span style="{{ $str }}">"cas_user"</span>] <span style="{{ $kw }}">as</span> <span style="{{ $fn }}">Dictionary</span>&lt;<span style="{{ $kw }}">string</span>, <span style="{{ $kw }}">object</span>&gt;;

<span style="{{ $kw }}">bool</span> isAdmin = <span style="{{ $fn }}">CasClient</span>.<span style="{{ $fn }}">UserHasRole</span>(user, <span style="{{ $str }}">"admin"</span>);
<span style="{{ $kw }}">bool</span> canEdit = <span style="{{ $fn }}">CasClient</span>.<span style="{{ $fn }}">UserHasAnyRole</span>(user, <span style="{{ $str }}">"admin"</span>, <span style="{{ $str }}">"editor"</span>);
<span style="{{ $kw }}">bool</span> full = <span style="{{ $fn }}">CasClient</span>.<span style="{{ $fn }}">UserHasAllRoles</span>(user, <span style="{{ $str }}">"admin"</span>, <span style="{{ $str }}">"billing"</span>);</code></pre>
    </div>

    <p class="text-sm text-[var(--color-muted)] leading-relaxed mt-6 mb-3">
        For service-to-service flows you can mint a token for a user with
        <code class="os-code-inline">GenerateSSOTokenAsync</code> (the CAS server must IP-whitelist the caller):
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Service-to-service issuance</span></div>
        <pre><code><span style="{{ $com }}">// POST /api/sso/token { client_id, client_secret, username }</span>
<span style="{{ $kw }}">var</span> result = <span style="{{ $kw }}">await</span> cas.<span style="{{ $fn }}">GenerateSSOTokenAsync</span>(<span style="{{ $str }}">"jdoe"</span>);
<span style="{{ $kw }}">var</span> token = result?[<span style="{{ $str }}">"token"</span>]?.<span style="{{ $fn }}">ToString</span>();</code></pre>
    </div>

    <div class="os-alert os-alert-success mt-6">
        <i class="fas fa-check-circle mt-0.5"></i>
        <div><strong>Done.</strong> Protected paths now need a signed-in user, who is in
            <code class="os-code-inline">HttpContext.Items["cas_user"]</code>, and <code class="os-code-inline">/admin</code> also needs the role <code class="os-code-inline">admin</code>. Use HTTPS in
            production.</div>
    </div>
</section>

<section class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">CasClient API reference</h2>
    <div class="os-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-[var(--color-line)] bg-[var(--color-surface-2)] text-left">
                    <th class="px-4 py-2.5 font-semibold text-[var(--color-ink-2)]">Method</th>
                    <th class="px-4 py-2.5 font-semibold text-[var(--color-ink-2)]">Description</th>
                </tr>
            </thead>
            <tbody class="text-[var(--color-muted)]">
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">GetLoginUrl()</code></td><td class="px-4 py-2.5">The address that starts a sign-in (<code class="os-code-inline">/sso/login</code>). <code class="os-code-inline">GetLoginUrl(returnUrl)</code> gives the same: the argument is not sent.</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">ValidateTokenAsync(token)</code></td><td class="px-4 py-2.5">Validate a token via <code class="os-code-inline">/api/validate-token</code>; returns the user dictionary or <code class="os-code-inline">null</code>.</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">GenerateSSOTokenAsync(username)</code></td><td class="px-4 py-2.5">Mint an SSO token for a user (service-to-service, IP-whitelisted).</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">GetUserFromToken(token)</code></td><td class="px-4 py-2.5">Return the user of a token from the optional cache; <code class="os-code-inline">null</code> unless <code class="os-code-inline">TokenCacheTtlSeconds</code> is set.</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">LogoutAsync(token?)</code></td><td class="px-4 py-2.5">Remove the token from the optional cache if you pass it, and call <code class="os-code-inline">POST /api/logout</code>. The call comes from your server, so it does not end the session in the browser.</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">UserHasRole(user, role)</code></td><td class="px-4 py-2.5">Static. Does the user have this role? The roles come from your application.</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">UserHasAnyRole(user, ...roles)</code></td><td class="px-4 py-2.5">Static. Does the user have one of these roles?</td></tr>
                <tr class="border-b border-[var(--color-line)]"><td class="px-4 py-2.5"><code class="os-code-inline">UserHasAllRoles(user, ...roles)</code></td><td class="px-4 py-2.5">Static. Does the user have all of these roles?</td></tr>
                <tr><td class="px-4 py-2.5"><code class="os-code-inline">UseCasAuth(paths?, loginUrl?, requiredRoles?)</code></td><td class="px-4 py-2.5">Extension method for <code class="os-code-inline">app</code>. Without paths, it protects <code class="os-code-inline">/dashboard</code> and <code class="os-code-inline">/admin</code>; without a login address, it sends people to <code class="os-code-inline">/auth/login</code>.</td></tr>
            </tbody>
        </table>
    </div>
</section>

<section id="credential-linking" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-2">6. Credential linking (POST /auth/validate)</h2>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed mb-4">
        When a user links a client account in the CAS dashboard whose username or email differs from their own CAS identity,
        CAS requires their password and validates it server-to-server against your application before saving the link.
        Expose <code class="os-code-inline">POST /auth/validate</code> accepting
        <code class="os-code-inline">{"username": "...", "password": "..."}</code> and returning
        <code class="os-code-inline">200 {"valid": true}</code> on valid credentials (or <code class="os-code-inline">401 {"valid": false}</code> otherwise).
    </p>

    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>ASP.NET Core (.NET 8) — Program.cs</span></div>
        <pre><code>app.<span style="{{ $fn }}">MapPost</span>(<span style="{{ $str }}">"/auth/validate"</span>, <span style="{{ $kw }}">async</span> (ValidateRequest req, UserService users) =&gt;
{
    <span style="{{ $kw }}">if</span> (<span style="{{ $kw }}">string</span>.<span style="{{ $fn }}">IsNullOrWhiteSpace</span>(req.Username) || <span style="{{ $kw }}">string</span>.<span style="{{ $fn }}">IsNullOrWhiteSpace</span>(req.Password))
        <span style="{{ $kw }}">return</span> Results.<span style="{{ $fn }}">BadRequest</span>(<span style="{{ $kw }}">new</span> { valid = <span style="{{ $kw }}">false</span> });

    <span style="{{ $kw }}">var</span> ok = <span style="{{ $kw }}">await</span> users.<span style="{{ $fn }}">VerifyPasswordAsync</span>(req.Username, req.Password);
    <span style="{{ $kw }}">return</span> ok
        ? Results.<span style="{{ $fn }}">Ok</span>(<span style="{{ $kw }}">new</span> { valid = <span style="{{ $kw }}">true</span> })
        : Results.<span style="{{ $fn }}">Json</span>(<span style="{{ $kw }}">new</span> { valid = <span style="{{ $kw }}">false</span> }, statusCode: <span style="{{ $num }}">401</span>);
});

<span style="{{ $kw }}">record</span> <span style="{{ $fn }}">ValidateRequest</span>(<span style="{{ $kw }}">string</span> Username, <span style="{{ $kw }}">string</span> Password);</code></pre>
    </div>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>ASP.NET MVC (.NET Framework 4.8) — Controllers/AuthController.cs</span></div>
        <pre><code><span style="{{ $kw }}">public class</span> <span style="{{ $fn }}">AuthController</span> : Controller
{
    [AllowAnonymous]
    [HttpPost]
    <span style="{{ $kw }}">public</span> ActionResult <span style="{{ $fn }}">Validate</span>(<span style="{{ $kw }}">string</span> username, <span style="{{ $kw }}">string</span> password)
    {
        <span style="{{ $kw }}">if</span> (<span style="{{ $kw }}">string</span>.<span style="{{ $fn }}">IsNullOrWhiteSpace</span>(username) || <span style="{{ $kw }}">string</span>.<span style="{{ $fn }}">IsNullOrWhiteSpace</span>(password))
        {
            Response.StatusCode = <span style="{{ $num }}">400</span>;
            <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">Json</span>(<span style="{{ $kw }}">new</span> { valid = <span style="{{ $kw }}">false</span> });
        }

        <span style="{{ $kw }}">var</span> user = _usrRepository.<span style="{{ $fn }}">GetById</span>(x =&gt; x.Usr_UID.<span style="{{ $fn }}">ToLower</span>() == username.<span style="{{ $fn }}">Trim</span>().<span style="{{ $fn }}">ToLower</span>());
        <span style="{{ $kw }}">if</span> (user == <span style="{{ $kw }}">null</span> || user.IsDeleted == <span style="{{ $kw }}">true</span> || user.IsActive != <span style="{{ $kw }}">true</span> ||
            !PasswordHelper.<span style="{{ $fn }}">ValidatePassword</span>(password, user.Usr_Pwd))
        {
            Response.StatusCode = <span style="{{ $num }}">401</span>;
            <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">Json</span>(<span style="{{ $kw }}">new</span> { valid = <span style="{{ $kw }}">false</span> });
        }

        <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">Json</span>(<span style="{{ $kw }}">new</span> { valid = <span style="{{ $kw }}">true</span> });
    }
}</code></pre>
    </div>

    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            CAS calls <code class="os-code-inline">{baseUrl}/auth/validate</code> server-to-server using the host from your registered
            <code class="os-code-inline">callback_url</code> (or <code class="os-code-inline">server_config.validation_url</code> if configured).
            Make sure this endpoint is reachable from the CAS server and exempt from CSRF anti-forgery tokens.
        </div>
    </div>
    @include('public.documentation.partials.credential-check-note')
</section>

<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Next steps</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('docs.api.overview') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-code text-[var(--color-muted)] text-sm"></i><span class="text-sm font-medium text-[var(--color-ink-2)]">API reference</span>
        </a>
        <a href="{{ route('docs.security') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-shield-halved text-[var(--color-muted)] text-sm"></i><span class="text-sm font-medium text-[var(--color-ink-2)]">Security guide</span>
        </a>
        <a href="{{ route('docs.deployment') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-server text-[var(--color-muted)] text-sm"></i><span class="text-sm font-medium text-[var(--color-ink-2)]">Deployment</span>
        </a>
    </div>
</section>
@endsection

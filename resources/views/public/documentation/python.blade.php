@extends('public.documentation.layout')

@section('title', 'Python / Django integration — CAS SSO')
@section('description', 'Integrate Python, Django, Flask, and FastAPI apps with CAS SSO using the cas-system-client package.')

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
{{-- Header --}}
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <div class="flex items-center gap-3 mb-4">
            <span class="os-icon-tile os-icon-tile-ink"><i class="fab fa-python text-lg"></i></span>
            <div>
                <p class="os-eyebrow">Integration guide</p>
                <h1 class="text-3xl font-bold text-[var(--color-ink)] tracking-tight leading-tight">Python / Django</h1>
            </div>
        </div>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed mb-5">{{ $pythonGuide['description'] }}</p>
        <div class="flex flex-wrap items-center gap-2">
            <span class="os-badge"><i class="fas fa-clock"></i>5 min setup</span>
            <span class="os-badge"><i class="fas fa-signal"></i>Intermediate</span>
            <span class="os-badge"><i class="fas fa-tag"></i>Python 3.9+</span>
            <span class="os-badge os-badge-accent"><i class="fas fa-cube"></i>cas-system-client 2.0.0</span>
        </div>
    </div>
</section>

{{-- TOC --}}
<nav class="os-card os-card-pad mb-12">
    <h2 class="os-eyebrow mb-3">On this page</h2>
    <ol class="space-y-1.5 text-sm">
        <li><a href="#installation" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">1. Installation</a></li>
        <li><a href="#settings" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">2. Django settings</a></li>
        <li><a href="#middleware" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">3. Middleware &amp; callback</a></li>
        <li><a href="#views" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">4. Protecting views</a></li>
        <li><a href="#flask" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">5. Flask &amp; manual use</a></li>
        <li><a href="#reference" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">6. Client reference</a></li>
        <li><a href="#credential-linking" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">7. Credential linking (POST /auth/validate)</a></li>
    </ol>
</nav>

{{-- 1. Installation --}}
<section id="installation" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">1. Installation</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        Install the <code class="os-code-inline">cas-system-client</code> package from PyPI. The <code class="os-code-inline">requests</code>
        dependency is installed automatically — token validation is server-to-server, so no local JWT library is required.
    </p>
    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>Terminal</span></div>
        <pre><code>pip install cas-system-client

<span class="text-[var(--color-faint)]"># Django framework helpers</span>
pip install cas-system-client[django]

<span class="text-[var(--color-faint)]"># Flask framework helpers</span>
pip install cas-system-client[flask]</code></pre>
    </div>
    <p class="text-sm text-[var(--color-muted)] leading-relaxed">
        Works with Django, Flask, FastAPI, and any Python framework. Requires Python 3.9 or newer. The optional
        extras pull in Django 4.2+ (<code class="os-code-inline">[django]</code>) and Flask 3.0+
        (<code class="os-code-inline">[flask]</code>); the core client depends only on <code class="os-code-inline">requests&nbsp;&gt;=&nbsp;2.32</code>.
    </p>
</section>

{{-- 2. Django settings --}}
<section id="settings" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">2. Django settings</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        Keep credentials in the environment, then build a single <code class="os-code-inline">CasClient</code> instance in
        <code class="os-code-inline">settings.py</code>. The client secret is used only for server-to-server validation and must never
        reach the browser.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>.env</span></div>
        <pre><code><span style="{{ $var }}">CAS_SERVER_URL</span>=<span style="{{ $str }}">https://your-cas-server.com</span>
<span style="{{ $var }}">CAS_CLIENT_ID</span>=<span style="{{ $str }}">your_client_id</span>
<span style="{{ $var }}">CAS_CLIENT_SECRET</span>=<span style="{{ $str }}">your_client_secret</span>
<span style="{{ $var }}">CAS_CALLBACK_URL</span>=<span style="{{ $str }}">https://your-app.com/cas/callback</span></code></pre>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>settings.py</span></div>
        <pre><code><span style="{{ $kw }}">import</span> os
<span style="{{ $kw }}">from</span> cas_client <span style="{{ $kw }}">import</span> CasClient

CAS_CLIENT = <span style="{{ $fn }}">CasClient</span>(
    server_url=os.environ[<span style="{{ $str }}">'CAS_SERVER_URL'</span>],
    client_id=os.environ[<span style="{{ $str }}">'CAS_CLIENT_ID'</span>],
    client_secret=os.environ[<span style="{{ $str }}">'CAS_CLIENT_SECRET'</span>],
    callback_url=os.environ[<span style="{{ $str }}">'CAS_CALLBACK_URL'</span>],
)
CAS_PROTECTED_PATHS = [<span style="{{ $str }}">'/dashboard'</span>, <span style="{{ $str }}">'/admin'</span>]
CAS_LOGIN_URL = <span style="{{ $str }}">'/auth/login'</span>

MIDDLEWARE = [
    ...
    <span style="{{ $str }}">'django.contrib.sessions.middleware.SessionMiddleware'</span>,
    <span style="{{ $str }}">'cas_client.middleware.DjangoCasMiddleware'</span>,  <span style="{{ $com }}"># after SessionMiddleware</span>
]</code></pre>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mt-4">
        The middleware protects every address that begins with one of the <code class="os-code-inline">CAS_PROTECTED_PATHS</code>. If your application runs
        under a prefix such as <code class="os-code-inline">/app</code>, you can write the paths with or without it. The login address needs it:
        <code class="os-code-inline">CAS_LOGIN_URL = '/app/auth/login'</code>.
    </p>
    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            For <code class="os-code-inline">server_url</code>, use the address that answers directly, usually the one with <code class="os-code-inline">https://</code>. The client does
            not follow redirects, because they would hand token and client secret to another server. If there is one, the
            sign-in fails, and the log names the server it leads to.
        </div>
    </div>
    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            Certificates are checked. If your CAS server uses a private certificate authority, give <code class="os-code-inline">CasClient</code> the path of
            its certificate file: <code class="os-code-inline">verify_ssl='/etc/ssl/my-ca.pem'</code>. With <code class="os-code-inline">verify_ssl=False</code> nothing is checked, so
            another server could receive the client secret.
        </div>
    </div>
</section>

{{-- 3. Middleware & callback --}}
<section id="middleware" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">3. Middleware &amp; callback</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        <code class="os-code-inline">DjangoCasMiddleware</code> ships with the package — you don't write it yourself. It guards every
        path in <code class="os-code-inline">CAS_PROTECTED_PATHS</code>: if there's no session user it accepts a
        <code class="os-code-inline">Bearer</code> token, validates it once against the CAS server, and stores the result in
        <code class="os-code-inline">request.cas_user</code>. Unauthenticated browser requests are redirected to your
        <code class="os-code-inline">CAS_LOGIN_URL</code>.
    </p>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        Add a callback view that completes the SSO redirect. The CAS server appends the single-use token to your registered
        callback URL as <code class="os-code-inline">?token={JWT}</code>; you exchange it for the user and create the Django session.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>views.py</span></div>
        <pre><code><span style="{{ $kw }}">from</span> django.conf <span style="{{ $kw }}">import</span> settings
<span style="{{ $kw }}">from</span> django.http <span style="{{ $kw }}">import</span> HttpResponse
<span style="{{ $kw }}">from</span> django.shortcuts <span style="{{ $kw }}">import</span> redirect
<span style="{{ $kw }}">from</span> django.views.decorators.http <span style="{{ $kw }}">import</span> require_POST

<span style="{{ $com }}"># The One System ids of your administrators. Read them from your own database.</span>
ADMINISTRATORS = {<span style="{{ $num }}">7</span>, <span style="{{ $num }}">12</span>}


<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">login</span>(request):
    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">redirect</span>(settings.CAS_CLIENT.<span style="{{ $fn }}">get_login_url</span>())


<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">callback</span>(request):
    <span style="{{ $com }}"># A token works once: store the user, not the token.</span>
    user = settings.CAS_CLIENT.<span style="{{ $fn }}">validate_token</span>(request.GET.<span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'token'</span>, <span style="{{ $str }}">''</span>))
    <span style="{{ $kw }}">if not</span> user:
        <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">HttpResponse</span>(<span style="{{ $str }}">'Sign-in failed'</span>, status=<span style="{{ $num }}">401</span>)
    <span style="{{ $kw }}">if</span> user[<span style="{{ $str }}">'id'</span>] <span style="{{ $kw }}">in</span> ADMINISTRATORS:
        user[<span style="{{ $str }}">'roles'</span>] = [<span style="{{ $str }}">'admin'</span>]

    <span style="{{ $com }}"># A new session id: one planted in the browser before the sign-in must not work after it.</span>
    request.session.<span style="{{ $fn }}">cycle_key</span>()
    request.session[<span style="{{ $str }}">'cas_user'</span>] = user
    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/dashboard'</span>)


<span style="{{ $fn }}">@require_POST</span>
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">logout</span>(request):
    request.session.<span style="{{ $fn }}">flush</span>()
    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/'</span>)</code></pre>
    </div>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>urls.py</span></div>
        <pre><code><span style="{{ $kw }}">from</span> django.urls <span style="{{ $kw }}">import</span> path
<span style="{{ $kw }}">from</span> . <span style="{{ $kw }}">import</span> views

urlpatterns = [
    <span style="{{ $fn }}">path</span>(<span style="{{ $str }}">'auth/login'</span>, views.login),
    <span style="{{ $fn }}">path</span>(<span style="{{ $str }}">'cas/callback'</span>, views.callback),  <span style="{{ $com }}"># the callback address that you registered at One System</span>
    <span style="{{ $fn }}">path</span>(<span style="{{ $str }}">'auth/logout'</span>, views.logout),
    <span style="{{ $fn }}">path</span>(<span style="{{ $str }}">'dashboard'</span>, views.dashboard),
    <span style="{{ $fn }}">path</span>(<span style="{{ $str }}">'admin'</span>, views.admin_panel),
]</code></pre>
    </div>
</section>

{{-- 4. Protecting views --}}
<section id="views" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">4. Protecting views</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        Any view under a protected path can read <code class="os-code-inline">request.cas_user</code>, a dict with <code class="os-code-inline">id</code>, <code class="os-code-inline">username</code> and
        <code class="os-code-inline">email</code>, and for a linked account <code class="os-code-inline">is_linked</code>. For role checks, wrap the view with
        <code class="os-code-inline">django_role_required</code>. It answers <code class="os-code-inline">403</code> if the user has none of the listed roles.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>views.py (continued)</span></div>
        <pre><code><span style="{{ $kw }}">from</span> django.http <span style="{{ $kw }}">import</span> JsonResponse
<span style="{{ $kw }}">from</span> cas_client.middleware <span style="{{ $kw }}">import</span> django_role_required


<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">dashboard</span>(request):
    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">JsonResponse</span>({<span style="{{ $str }}">'user'</span>: request.cas_user})


<span style="{{ $fn }}">@django_role_required</span>(<span style="{{ $str }}">'admin'</span>)
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">admin_panel</span>(request):
    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">JsonResponse</span>({<span style="{{ $str }}">'administrator'</span>: request.cas_user[<span style="{{ $str }}">'username'</span>]})</code></pre>
    </div>
    <ul class="text-sm text-[var(--color-ink-2)] leading-relaxed space-y-2 list-disc pl-5 mt-6">
        <li>
            <strong>Roles.</strong> One System does not send roles. Role checks refuse everybody unless your application adds a
            role to the user itself, as the callback above does. A user who signs in with a <code class="os-code-inline">Bearer</code> token gets no role, so
            a role check answers <code class="os-code-inline">403</code>.
        </li>
        <li>
            <strong>Linked accounts.</strong> People can connect their One System account with an account they already have in
            your application. One System then sends the name of that account in both <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, together
            with <code class="os-code-inline">is_linked: true</code>. So <code class="os-code-inline">email</code> is not always an address. Look for an existing account of your own by
            name only if <code class="os-code-inline">is_linked</code> is <code class="os-code-inline">True</code>; otherwise recognise people by <code class="os-code-inline">id</code>, which never changes.
        </li>
        <li>
            <strong>The requested page.</strong> One System always returns to the callback address that you registered. The
            middleware adds the path that somebody asked for to your login address, as <code class="os-code-inline">return_url</code>. To go back there, keep
            it in the session when <code class="os-code-inline">/auth/login</code> is called, and use it at the end of the callback. Accept only a path that
            starts with <code class="os-code-inline">/</code> and a letter or digit, because anybody can write another address there.
        </li>
        <li>
            <strong>Signing out</strong> of your application does not end the session at One System. To end that too, send the
            browser to <code class="os-code-inline">{CAS URL}/auth/logout</code>, where the person confirms it.
        </li>
    </ul>
</section>

{{-- 5. Flask & manual --}}
<section id="flask" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">5. Flask &amp; manual use</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        The same client powers Flask through the <code class="os-code-inline">flask_cas_required</code> and
        <code class="os-code-inline">flask_role_required</code> decorators. The authenticated user is available on
        <code class="os-code-inline">flask.g.cas_user</code>.
    </p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app.py (Flask)</span></div>
        <pre><code><span style="{{ $kw }}">import</span> os
<span style="{{ $kw }}">from</span> datetime <span style="{{ $kw }}">import</span> timedelta

<span style="{{ $kw }}">import</span> flask
<span style="{{ $kw }}">from</span> cas_client <span style="{{ $kw }}">import</span> CasClient
<span style="{{ $kw }}">from</span> cas_client.middleware <span style="{{ $kw }}">import</span> flask_cas_required, flask_role_required

app = flask.<span style="{{ $fn }}">Flask</span>(__name__)
app.secret_key = os.environ[<span style="{{ $str }}">'FLASK_SECRET_KEY'</span>]
<span style="{{ $com }}"># How long a session cookie works. The reason is in the text below.</span>
app.config[<span style="{{ $str }}">'PERMANENT_SESSION_LIFETIME'</span>] = <span style="{{ $fn }}">timedelta</span>(hours=<span style="{{ $num }}">8</span>)

cas = <span style="{{ $fn }}">CasClient</span>(
    server_url=os.environ[<span style="{{ $str }}">'CAS_SERVER_URL'</span>],
    client_id=os.environ[<span style="{{ $str }}">'CAS_CLIENT_ID'</span>],
    client_secret=os.environ[<span style="{{ $str }}">'CAS_CLIENT_SECRET'</span>],
)

<span style="{{ $com }}"># The One System ids of your administrators. Read them from your own database.</span>
ADMINISTRATORS = {<span style="{{ $num }}">7</span>, <span style="{{ $num }}">12</span>}


<span style="{{ $com }}"># People who are not signed in are sent here. app.config['CAS_LOGIN_URL'] can name another address.</span>
<span style="{{ $fn }}">@app.get</span>(<span style="{{ $str }}">'/auth/login'</span>)
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">login</span>():
    <span style="{{ $kw }}">return</span> flask.<span style="{{ $fn }}">redirect</span>(cas.<span style="{{ $fn }}">get_login_url</span>())


<span style="{{ $com }}"># The callback address that you registered at One System</span>
<span style="{{ $fn }}">@app.get</span>(<span style="{{ $str }}">'/cas/callback'</span>)
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">callback</span>():
    <span style="{{ $com }}"># A token works once: store the user, not the token.</span>
    user = cas.<span style="{{ $fn }}">validate_token</span>(flask.request.args.<span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'token'</span>, <span style="{{ $str }}">''</span>))
    <span style="{{ $kw }}">if not</span> user:
        <span style="{{ $kw }}">return</span> <span style="{{ $str }}">'Sign-in failed'</span>, <span style="{{ $num }}">401</span>
    <span style="{{ $kw }}">if</span> user[<span style="{{ $str }}">'id'</span>] <span style="{{ $kw }}">in</span> ADMINISTRATORS:
        user[<span style="{{ $str }}">'roles'</span>] = [<span style="{{ $str }}">'admin'</span>]

    <span style="{{ $com }}"># Nothing planted in the session before the sign-in may survive it.</span>
    flask.session.<span style="{{ $fn }}">clear</span>()
    flask.session[<span style="{{ $str }}">'cas_user'</span>] = user
    <span style="{{ $com }}"># Only with Flask-Session: give the session a new id, too.</span>
    <span style="{{ $com }}"># app.session_interface.regenerate(flask.session)</span>
    <span style="{{ $kw }}">return</span> flask.<span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/dashboard'</span>)


<span style="{{ $fn }}">@app.post</span>(<span style="{{ $str }}">'/auth/logout'</span>)
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">logout</span>():
    flask.session.<span style="{{ $fn }}">clear</span>()
    <span style="{{ $kw }}">return</span> flask.<span style="{{ $fn }}">redirect</span>(<span style="{{ $str }}">'/'</span>)


<span style="{{ $fn }}">@app.get</span>(<span style="{{ $str }}">'/dashboard'</span>)
<span style="{{ $fn }}">@flask_cas_required</span>(cas)
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">dashboard</span>():
    <span style="{{ $kw }}">return</span> flask.<span style="{{ $fn }}">jsonify</span>(user=flask.g.cas_user)


<span style="{{ $fn }}">@app.get</span>(<span style="{{ $str }}">'/admin'</span>)
<span style="{{ $fn }}">@flask_cas_required</span>(cas)
<span style="{{ $fn }}">@flask_role_required</span>(cas, <span style="{{ $str }}">'admin'</span>)
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">admin</span>():
    <span style="{{ $kw }}">return</span> <span style="{{ $str }}">'Admin area'</span></code></pre>
    </div>
    <ul class="text-sm text-[var(--color-ink-2)] leading-relaxed space-y-2 list-disc pl-5 mb-8">
        <li>
            <strong>A copy of the cookie.</strong> Flask keeps the session in a signed cookie, not on your server. Signing out
            deletes the cookie in the browser, but a copy of it still works: for 31 days, unless you set
            <code class="os-code-inline">PERMANENT_SESSION_LIFETIME</code> to a shorter time as above. After that time, people sign in again. To end a session
            at once, keep sessions on your server, for example with Flask-Session.
        </li>
        <li>
            <strong>Sessions on your server.</strong> The cookie then holds only a session id, and
            <code class="os-code-inline">flask.session.clear()</code> does not change it. Somebody who planted an id in the browser before the sign-in would
            share the session after it. Flask-Session 0.7 and newer can give the session a new id: use the line with
            <code class="os-code-inline">regenerate</code> in the callback above.
        </li>
        <li>
            Roles, linked accounts, the requested page and signing out work as described for Django. Read the requested page
            before <code class="os-code-inline">flask.session.clear()</code>.
        </li>
    </ul>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        For service-to-service flows you can drive the client directly. <code class="os-code-inline">generate_sso_token</code> calls the
        IP-whitelisted <code class="os-code-inline">/api/sso/token</code> endpoint and returns a dict with
        <code class="os-code-inline">token</code> and <code class="os-code-inline">redirect_url</code>.
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Other calls</span></div>
        <pre><code><span style="{{ $com }}"># Issue a token for a known user (service-to-service)</span>
result = cas.<span style="{{ $fn }}">generate_sso_token</span>(<span style="{{ $str }}">'john_doe'</span>)
redirect_url = result[<span style="{{ $str }}">'redirect_url'</span>]

<span style="{{ $com }}"># Validate a token (single-use)</span>
user = cas.<span style="{{ $fn }}">validate_token</span>(token)

<span style="{{ $com }}"># Check a role that your application added to the user</span>
<span style="{{ $kw }}">if</span> user <span style="{{ $kw }}">and</span> cas.<span style="{{ $fn }}">user_has_role</span>(user, <span style="{{ $str }}">'admin'</span>):
    ...</code></pre>
    </div>
</section>

{{-- 6. Reference --}}
<section id="reference" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">6. Client reference</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        Methods exposed by <code class="os-code-inline">cas_client.CasClient</code>.
    </p>
    <div class="os-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-[var(--color-line)] bg-[var(--color-surface-2)]">
                    <th class="text-left font-medium text-[var(--color-ink-2)] px-4 py-2.5">Method</th>
                    <th class="text-left font-medium text-[var(--color-ink-2)] px-4 py-2.5">Description</th>
                </tr>
            </thead>
            <tbody class="text-[var(--color-muted)]">
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">get_login_url()</code></td>
                    <td class="px-4 py-2.5">The address that starts a sign-in. <code class="os-code-inline">get_login_url(return_url)</code> gives the same: the argument is not sent.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">generate_sso_token(username)</code></td>
                    <td class="px-4 py-2.5">Issue a token via client credentials (service-to-service).</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">validate_token(token)</code></td>
                    <td class="px-4 py-2.5">Validate a single-use token. Returns the user as a dict with at least <code class="os-code-inline">id</code> and <code class="os-code-inline">username</code>, or <code class="os-code-inline">None</code>.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">get_user_from_token(token)</code></td>
                    <td class="px-4 py-2.5">Read a validated user from the optional in-memory cache; <code class="os-code-inline">None</code> unless <code class="os-code-inline">token_cache_ttl</code> is set.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">logout(token=None)</code></td>
                    <td class="px-4 py-2.5">Remove the token from the optional cache if you pass it, and call <code class="os-code-inline">POST /api/logout</code>. The call comes from your server, so it does not end the session in the browser.</td>
                </tr>
                <tr class="border-b border-[var(--color-line)]">
                    <td class="px-4 py-2.5"><code class="os-code-inline">user_has_role(user, role)</code></td>
                    <td class="px-4 py-2.5">Does the user have this role? The roles come from your application.</td>
                </tr>
                <tr>
                    <td class="px-4 py-2.5"><code class="os-code-inline">user_has_any_role / user_has_all_roles</code></td>
                    <td class="px-4 py-2.5">Does the user have one of these roles, or all of them?</td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="os-alert os-alert-warning mt-6">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <div>
            Keep <code class="os-code-inline">CAS_CLIENT_SECRET</code> server-side only and serve your app over HTTPS in production.
            Tokens are single-use — validate once, then rely on the Django/Flask session.
        </div>
    </div>
</section>

{{-- 7. Credential linking --}}
<section id="credential-linking" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-3">7. Credential linking (POST /auth/validate)</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        When a user links a client account in the CAS dashboard whose username or email differs from their own CAS identity,
        CAS validates their password server-to-server via <code class="os-code-inline">POST /auth/validate</code>
        (<code class="os-code-inline">{"username": "...", "password": "..."}</code> &rarr; <code class="os-code-inline">200 {"valid": true}</code>).
    </p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>views.py (Django)</span></div>
        <pre><code><span style="{{ $kw }}">import</span> json
<span style="{{ $kw }}">from</span> django.contrib.auth <span style="{{ $kw }}">import</span> authenticate
<span style="{{ $kw }}">from</span> django.http <span style="{{ $kw }}">import</span> JsonResponse
<span style="{{ $kw }}">from</span> django.views.decorators.csrf <span style="{{ $kw }}">import</span> csrf_exempt
<span style="{{ $kw }}">from</span> django.views.decorators.http <span style="{{ $kw }}">import</span> require_POST

<span style="{{ $fn }}">@csrf_exempt</span>
<span style="{{ $fn }}">@require_POST</span>
<span style="{{ $kw }}">def</span> <span style="{{ $fn }}">cas_validate_credentials</span>(request):
    data = json.loads(request.body <span style="{{ $kw }}">or</span> <span style="{{ $str }}">b'{}'</span>)
    user = authenticate(username=data.get(<span style="{{ $str }}">'username'</span>), password=data.get(<span style="{{ $str }}">'password'</span>))
    <span style="{{ $kw }}">if</span> user <span style="{{ $kw }}">is None or not</span> user.is_active:
        <span style="{{ $kw }}">return</span> JsonResponse({<span style="{{ $str }}">'valid'</span>: <span style="{{ $kw }}">False</span>}, status=401)
    <span style="{{ $kw }}">return</span> JsonResponse({<span style="{{ $str }}">'valid'</span>: <span style="{{ $kw }}">True</span>})</code></pre>
    </div>
    @include('public.documentation.partials.credential-check-note')
</section>

{{-- Next steps --}}
<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="os-eyebrow mb-4">Next steps</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('docs.api.overview') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-code text-[var(--color-muted)] text-sm"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)]">API reference</span>
        </a>
        <a href="{{ route('docs.security') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-shield-halved text-[var(--color-muted)] text-sm"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)]">Security guide</span>
        </a>
        <a href="{{ route('docs.deployment') }}" class="os-card os-card-hover flex items-center gap-3 p-4">
            <i class="fas fa-server text-[var(--color-muted)] text-sm"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)]">Deployment</span>
        </a>
    </div>
</section>
@endsection

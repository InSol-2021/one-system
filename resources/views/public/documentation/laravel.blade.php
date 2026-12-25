@extends('public.documentation.layout')

@section('title', 'Laravel integration — ONE SSO')
@section('description', 'Integrate a Laravel application with ONE single sign-on using the insol-dev/central-authentication-server package.')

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

{{-- Page header --}}
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <div class="flex items-center gap-3 mb-4">
            <span class="os-icon-tile os-icon-tile-ink">
                <i class="fab fa-laravel"></i>
            </span>
            <div>
                <p class="os-eyebrow">Integration guide</p>
                <h1 class="text-3xl font-bold text-[var(--color-ink)] tracking-tight leading-tight">Laravel</h1>
            </div>
        </div>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed mb-5">{{ $laravelGuide['description'] }}</p>
        <div class="flex flex-wrap gap-2">
            <span class="os-badge">Composer package</span>
            <span class="os-badge">Laravel 7 – 13</span>
            <span class="os-badge">PHP 7.3 – 8.x</span>
            <span class="os-badge-accent os-badge">insol-dev/central-authentication-server 2.0.0</span>
        </div>
    </div>
</section>

{{-- On this page --}}
<nav class="mb-12 os-card os-card-pad">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-3">On this page</h2>
    <ol class="space-y-1.5 text-sm">
        <li><a href="#installation" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">1. {{ $laravelGuide['sections']['installation'] }}</a></li>
        <li><a href="#configuration" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">2. {{ $laravelGuide['sections']['configuration'] }}</a></li>
        <li><a href="#model-setup" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">3. Local user handling</a></li>
        <li><a href="#middleware" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">4. {{ $laravelGuide['sections']['middleware'] }} &amp; {{ $laravelGuide['sections']['routes'] }}</a></li>
        <li><a href="#flow" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">5. How the SSO flow works</a></li>
        <li><a href="#api" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">6. {{ $laravelGuide['sections']['examples'] }}</a></li>
        <li><a href="#credential-linking" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">7. Credential linking (POST /auth/validate)</a></li>
    </ol>
</nav>

{{-- 1. Installation --}}
<section id="installation" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">1. {{ $laravelGuide['sections']['installation'] }}</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Install the ONE CAS client via Composer. The package auto-registers its service provider, the <code class="os-code-inline">CasClient</code> facade, routes and middleware aliases through Laravel package discovery.</p>

    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>Terminal</span></div>
        <pre><code>composer require insol-dev/central-authentication-server</code></pre>
    </div>

    <div class="os-alert os-alert-warning mb-6">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <div><strong class="font-semibold">Still on Laravel 9 or older?</strong> These versions no longer get security fixes, so Composer 2.9 and newer refuse to install them. Upgrade Laravel if you can. If you cannot do it yet, allow only the packages that Composer's message names, under <code class="os-code-inline">"config"</code> in <code class="os-code-inline">composer.json</code>. In Composer 2.9, write for example <code class="os-code-inline">"audit": { "ignore": ["laravel/framework", "nesbot/carbon"] }</code>. In Composer 2.10 and newer, write <code class="os-code-inline">"policy": { "advisories": { "ignore": ["laravel/framework", "nesbot/carbon"] } }</code>. Do not turn the check off for the whole project.</div>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Then run the bundled installer. It publishes <code class="os-code-inline">config/cas-client.php</code> and adds missing <code class="os-code-inline">CAS_*</code> keys to <code class="os-code-inline">.env</code>. It asks before it replaces an existing config file and before it changes <code class="os-code-inline">.env</code>. The package adds no tables or columns, so there is no migration to run:</p>

    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>Terminal</span></div>
        <pre><code>php artisan cas:install</code></pre>
    </div>

    <div class="os-alert os-alert-info mb-6">
        <i class="fas fa-circle-info mt-0.5"></i>
        <div><strong class="font-semibold">Upgrading from 1.0.5 or older?</strong> Version 2.0.0 contains security fixes, but <code class="os-code-inline">composer update</code> alone stays on version 1. Read "Upgrading" in the package README first, then run <code class="os-code-inline">composer require insol-dev/central-authentication-server:^2.0</code>. If your application has no <code class="os-code-inline">users</code> table, set <code class="os-code-inline">CAS_LOCAL_LOGIN=false</code> before that, or nobody can sign in. Older versions also added columns to your <code class="os-code-inline">users</code> table that are no longer used. See <a href="#old-columns" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">Columns added by older versions</a>.</div>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Prefer to configure it by hand? Publish the config file with the <code class="os-code-inline">cas-client-config</code> tag and set the environment values shown below:</p>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Terminal</span></div>
        <pre><code>php artisan vendor:publish --tag=cas-client-config</code></pre>
    </div>
</section>

{{-- 2. Configuration --}}
<section id="configuration" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">2. {{ $laravelGuide['sections']['configuration'] }}</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Add your ONE client credentials to <code class="os-code-inline">.env</code>. The <code class="os-code-inline">client_secret</code> is shown once when you register or regenerate the client in ONE — store it server-side only, never in browser code.</p>

    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>.env</span></div>
        <pre><code><span style="{{ $var }}">CAS_SERVER_URL</span>=<span style="{{ $str }}">https://one.example.com</span>
<span style="{{ $var }}">CAS_CLIENT_ID</span>=<span style="{{ $str }}">your_client_id</span>
<span style="{{ $var }}">CAS_CLIENT_SECRET</span>=<span style="{{ $str }}">your_client_secret</span>
<span style="{{ $var }}">CAS_CALLBACK_URL</span>=<span style="{{ $str }}">https://your-app.example.com/cas/callback</span>
<span style="{{ $var }}">CAS_CREATE_LOCAL_USERS</span>=<span style="{{ $num }}">true</span>

<span style="{{ $com }}"># Optional</span>
<span style="{{ $var }}">CAS_VERIFY_SSL</span>=<span style="{{ $num }}">true</span>
<span style="{{ $var }}">CAS_USER_DASHBOARD</span>=<span style="{{ $str }}">/dashboard</span></code></pre>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">The published <code class="os-code-inline">config/cas-client.php</code> reads those variables and exposes the rest of the package options:</p>

    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>config/cas-client.php</span></div>
        <pre><code><span style="{{ $kw }}">return</span> [
    <span style="{{ $com }}">// The address that answers by itself. Redirects are not followed</span>
    <span style="{{ $str }}">'server_url'</span>    => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_SERVER_URL'</span>, <span style="{{ $str }}">'http://127.0.0.1:8001'</span>),

    <span style="{{ $com }}">// Client registered in ONE — id + secret (no username/password)</span>
    <span style="{{ $str }}">'client_id'</span>     => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CLIENT_ID'</span>),
    <span style="{{ $str }}">'client_secret'</span> => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CLIENT_SECRET'</span>),

    <span style="{{ $com }}">// Where ONE redirects the browser after login. No other page accepts a token</span>
    <span style="{{ $str }}">'callback_url'</span>  => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CALLBACK_URL'</span>, <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'APP_URL'</span>) . <span style="{{ $str }}">'/cas/callback'</span>),

    <span style="{{ $com }}">// ONE ignores these two: it checks no request signatures</span>
    <span style="{{ $str }}">'enable_signature_validation'</span> => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_ENABLE_SIGNATURE_VALIDATION'</span>, <span style="{{ $num }}">true</span>),
    <span style="{{ $str }}">'signature_secret'</span> => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_SIGNATURE_SECRET'</span>),

    <span style="{{ $com }}">// Keep verify_ssl on. The timeout is in seconds</span>
    <span style="{{ $str }}">'verify_ssl'</span>    => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_VERIFY_SSL'</span>, <span style="{{ $num }}">true</span>),
    <span style="{{ $str }}">'timeout'</span>       => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_TIMEOUT'</span>, <span style="{{ $num }}">30</span>),

    <span style="{{ $com }}">// Package routes — auto-registered under this prefix</span>
    <span style="{{ $str }}">'routes'</span> => [
        <span style="{{ $str }}">'enabled'</span>        => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_ROUTES_ENABLED'</span>, <span style="{{ $num }}">true</span>),
        <span style="{{ $str }}">'prefix'</span>         => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_ROUTES_PREFIX'</span>, <span style="{{ $str }}">'cas'</span>),
        <span style="{{ $str }}">'middleware'</span>     => [<span style="{{ $str }}">'web'</span>],
        <span style="{{ $str }}">'user_dashboard'</span> => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_USER_DASHBOARD'</span>, <span style="{{ $str }}">'/dashboard'</span>),
    ],

    <span style="{{ $com }}">// Local users, see section 3</span>
    <span style="{{ $str }}">'local_login'</span> => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_LOCAL_LOGIN'</span>, <span style="{{ $num }}">true</span>),
    <span style="{{ $str }}">'user'</span> => [
        <span style="{{ $str }}">'create_local_users'</span> => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CREATE_LOCAL_USERS'</span>, <span style="{{ $num }}">true</span>),
        <span style="{{ $str }}">'model'</span>              => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_USER_MODEL'</span>), <span style="{{ $com }}">// empty: the model of your default guard</span>
        <span style="{{ $str }}">'defaults'</span>           => [<span style="{{ $str }}">'user_type'</span> => <span style="{{ $str }}">'Guest'</span>],
    ],

    <span style="{{ $com }}">// Password check for account linking, see section 7</span>
    <span style="{{ $str }}">'credential_check'</span> => [
        <span style="{{ $str }}">'enabled'</span>                  => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CREDENTIAL_CHECK_ENABLED'</span>, <span style="{{ $num }}">true</span>),
        <span style="{{ $str }}">'max_failures'</span>             => <span style="{{ $num }}">5</span>,
        <span style="{{ $str }}">'max_failures_per_address'</span> => <span style="{{ $num }}">50</span>,
        <span style="{{ $str }}">'max_failures_per_account'</span> => <span style="{{ $num }}">20</span>,
        <span style="{{ $str }}">'decay_seconds'</span>            => <span style="{{ $num }}">900</span>,
    ],

    <span style="{{ $com }}">// For API clients that send the same bearer token more than once</span>
    <span style="{{ $str }}">'cache'</span> => [
        <span style="{{ $str }}">'enabled'</span>     => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CACHE_ENABLED'</span>, <span style="{{ $num }}">false</span>),
        <span style="{{ $str }}">'ttl'</span>         => <span style="{{ $fn }}">env</span>(<span style="{{ $str }}">'CAS_CACHE_TTL'</span>, <span style="{{ $num }}">3600</span>),
        <span style="{{ $str }}">'prefix'</span>      => <span style="{{ $str }}">'cas_'</span>,
        <span style="{{ $str }}">'max_entries'</span> => <span style="{{ $num }}">1000</span>,
    ],
];</code></pre>
    </div>
</section>

{{-- 3. Local user handling --}}
<section id="model-setup" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">3. Local user handling</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">No trait or CAS-specific database columns are required. After ONE validates the callback token, the package keeps the CAS identity in the Laravel session and signs in the local user with the same email address. Capitals do not matter. The local user comes from the model of your default guard in <code class="os-code-inline">config/auth.php</code>. Set <code class="os-code-inline">CAS_USER_MODEL</code> only if you have another model that reads the same table.</p>

    <div class="os-card os-card-pad">
        <ul class="text-sm text-[var(--color-ink-2)] leading-relaxed space-y-2 list-disc pl-5">
            <li><code class="os-code-inline">CAS_CREATE_LOCAL_USERS=true</code> (default): if no matching user exists, a row is stored in your <code class="os-code-inline">users</code> table with <code class="os-code-inline">name</code> (the username in ONE), <code class="os-code-inline">email</code> and <code class="os-code-inline">password</code> (the hash of a random password). It stays there until you delete it.</li>
            <li><code class="os-code-inline">CAS_CREATE_LOCAL_USERS=false</code>: only an existing local user with the same email can sign in.</li>
            <li><code class="os-code-inline">CAS_LOCAL_LOGIN=false</code>: the <code class="os-code-inline">users</code> table is not used at all. Set this if your app has none.</li>
            <li>If the local login fails, nobody is signed in. The visitor sees a page with the reason and a link to try again. To change that page, run <code class="os-code-inline">php artisan vendor:publish --tag=cas-client-views</code>.</li>
            <li>The session holds what ONE sent about the user (id, username, email) until sign-out. The callback token is never stored.</li>
        </ul>
    </div>

    <h3 class="text-sm font-semibold text-[var(--color-ink)] mt-6 mb-3">Linked accounts</h3>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">People can connect their ONE account with an account they already have in your application. ONE then sends the name of that account in both <code class="os-code-inline">username</code> and <code class="os-code-inline">email</code>, together with <code class="os-code-inline">is_linked: true</code>. So <code class="os-code-inline">email</code> is not always an address. The package signs such a person in only if the name is the email address of a local user.</p>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">If you look for users in your own code, look for an existing account by name only if <code class="os-code-inline">is_linked</code> is <code class="os-code-inline">true</code>; otherwise recognise people by <code class="os-code-inline">id</code>, which never changes.</p>

    <h3 class="text-sm font-semibold text-[var(--color-ink)] mt-6 mb-3">Accounts with an unconfirmed address</h3>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">If people can register in your application without confirming their email address, somebody can create an account with the address of another person. That person gets this account at their first sign-in through ONE, and whoever created it still knows its password. To prevent this, let your User model implement Laravel's <code class="os-code-inline">MustVerifyEmail</code>. As long as an address is not confirmed, each sign-in through ONE then gives the account a new random password. The package README says what else happens.</p>

    <h3 id="old-columns" class="text-sm font-semibold text-[var(--color-ink)] mt-6 mb-3">Columns added by older versions</h3>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Versions up to 1.0.5 added <code class="os-code-inline">cas_user</code>, <code class="os-code-inline">cas_username</code>, <code class="os-code-inline">cas_token</code> and <code class="os-code-inline">cas_token_expires_at</code> to your <code class="os-code-inline">users</code> table. The package no longer uses them. It leaves them in place, because something of yours may use them. The package itself only ever wrote <code class="os-code-inline">cas_user</code>, which is 1 for users that it created; it left the other three empty.</p>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Update the package first, because older versions cannot create users without <code class="os-code-inline">cas_user</code>. Then check whether your own code uses the columns. <code class="os-code-inline">session('cas_user')</code> is the session, not the column. <code class="os-code-inline">CasUserTrait</code> in your User model only makes these columns fillable, so remove it when you drop them:</p>
    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>Terminal</span></div>
        <pre><code>grep -rnE "cas_(user|username|token|token_expires_at)|CasUserTrait" app config database resources routes tests</code></pre>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">If this number is not 0, your own code has written to them:</p>
    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>SQL</span></div>
        <pre><code>SELECT COUNT(*) FROM users
WHERE cas_username IS NOT NULL OR cas_token IS NOT NULL OR cas_token_expires_at IS NOT NULL;</code></pre>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">If nothing needs them, back up the table and drop them with a migration of your own (<code class="os-code-inline">php artisan make:migration drop_cas_columns_from_users_table</code>):</p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>..._drop_cas_columns_from_users_table.php</span></div>
        <pre><code><span style="{{ $kw }}">public function</span> <span style="{{ $fn }}">up</span>()
{
    <span style="{{ $com }}">// New databases never had these columns</span>
    <span style="{{ $var }}">$columns</span> = <span style="{{ $fn }}">array_filter</span>(
        [<span style="{{ $str }}">'cas_user'</span>, <span style="{{ $str }}">'cas_username'</span>, <span style="{{ $str }}">'cas_token'</span>, <span style="{{ $str }}">'cas_token_expires_at'</span>],
        <span style="{{ $kw }}">function</span> (<span style="{{ $var }}">$column</span>) {
            <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">Schema</span>::<span style="{{ $fn }}">hasColumn</span>(<span style="{{ $str }}">'users'</span>, <span style="{{ $var }}">$column</span>);
        }
    );

    <span style="{{ $kw }}">if</span> (<span style="{{ $var }}">$columns</span>) {
        <span style="{{ $fn }}">Schema</span>::<span style="{{ $fn }}">table</span>(<span style="{{ $str }}">'users'</span>, <span style="{{ $kw }}">function</span> (<span style="{{ $fn }}">Blueprint</span> <span style="{{ $var }}">$table</span>) <span style="{{ $kw }}">use</span> (<span style="{{ $var }}">$columns</span>) {
            <span style="{{ $var }}">$table</span>-><span style="{{ $fn }}">dropColumn</span>(<span style="{{ $fn }}">array_values</span>(<span style="{{ $var }}">$columns</span>));
        });
    }
}</code></pre>
    </div>
</section>

{{-- 4. Middleware & routes --}}
<section id="middleware" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">4. {{ $laravelGuide['sections']['middleware'] }} &amp; {{ $laravelGuide['sections']['routes'] }}</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">The service provider registers two middleware aliases automatically, so there is no need to wire them up in <code class="os-code-inline">bootstrap/app.php</code>:</p>

    <ul class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-6 space-y-1.5 list-disc pl-5">
        <li><code class="os-code-inline">cas.auth</code> &rarr; <code class="os-code-inline">CasSystem\<wbr>LaravelClient\<wbr>Middleware\<wbr>CasAuthentication</code> — requires an authenticated CAS session.</li>
        <li><code class="os-code-inline">cas.role</code> &rarr; <code class="os-code-inline">CasSystem\<wbr>LaravelClient\<wbr>Middleware\<wbr>CasRole</code> — requires any of the listed roles, which your application has to add.</li>
    </ul>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Apply them to your routes by alias:</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>routes/web.php</span></div>
        <pre><code><span style="{{ $kw }}">use</span> <span style="{{ $fn }}">App\Http\Controllers\DashboardController</span>;

<span style="{{ $com }}">// Any authenticated CAS user</span>
<span style="{{ $fn }}">Route</span>::<span style="{{ $fn }}">middleware</span>([<span style="{{ $str }}">'cas.auth'</span>])-><span style="{{ $fn }}">group</span>(<span style="{{ $kw }}">function</span> () {
    <span style="{{ $fn }}">Route</span>::<span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'/dashboard'</span>, [<span style="{{ $fn }}">DashboardController</span>::<span style="{{ $kw }}">class</span>, <span style="{{ $str }}">'index'</span>]);
});</code></pre>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">ONE does not send roles. Role checks refuse everybody unless your application adds a role to the user itself. Do this in a middleware of your own that runs between <code class="os-code-inline">cas.auth</code> and <code class="os-code-inline">cas.role</code>:</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/Http/Middleware/AddRoles.php</span></div>
        <pre><code><span style="{{ $kw }}">public function</span> <span style="{{ $fn }}">handle</span>(<span style="{{ $fn }}">Request</span> <span style="{{ $var }}">$request</span>, <span style="{{ $fn }}">Closure</span> <span style="{{ $var }}">$next</span>)
{
    <span style="{{ $var }}">$user</span> = <span style="{{ $var }}">$request</span>->attributes-><span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'cas_user'</span>) ?: <span style="{{ $var }}">$request</span>-><span style="{{ $fn }}">session</span>()-><span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'cas_user'</span>);

    <span style="{{ $com }}">// Your own rule. Here: a column "is_admin" of your users table</span>
    <span style="{{ $var }}">$user</span>[<span style="{{ $str }}">'roles'</span>] = <span style="{{ $fn }}">optional</span>(<span style="{{ $var }}">$request</span>-><span style="{{ $fn }}">user</span>())->is_admin ? [<span style="{{ $str }}">'admin'</span>] : [];
    <span style="{{ $var }}">$request</span>->attributes-><span style="{{ $fn }}">set</span>(<span style="{{ $str }}">'cas_user'</span>, <span style="{{ $var }}">$user</span>);

    <span style="{{ $kw }}">return</span> <span style="{{ $var }}">$next</span>(<span style="{{ $var }}">$request</span>);
}</code></pre>
    </div>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>routes/web.php</span></div>
        <pre><code><span style="{{ $kw }}">use</span> <span style="{{ $fn }}">App\Http\Controllers\AdminController</span>;
<span style="{{ $kw }}">use</span> <span style="{{ $fn }}">App\Http\Middleware\AddRoles</span>;

<span style="{{ $com }}">// The user needs one of these roles: admin or manager</span>
<span style="{{ $fn }}">Route</span>::<span style="{{ $fn }}">middleware</span>([<span style="{{ $str }}">'cas.auth'</span>, <span style="{{ $fn }}">AddRoles</span>::<span style="{{ $kw }}">class</span>, <span style="{{ $str }}">'cas.role:admin,manager'</span>])-><span style="{{ $fn }}">group</span>(<span style="{{ $kw }}">function</span> () {
    <span style="{{ $fn }}">Route</span>::<span style="{{ $fn }}">get</span>(<span style="{{ $str }}">'/admin'</span>, [<span style="{{ $fn }}">AdminController</span>::<span style="{{ $kw }}">class</span>, <span style="{{ $str }}">'index'</span>]);
});</code></pre>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">When <code class="os-code-inline">routes.enabled</code> is true (the default), the package registers these named routes under the <code class="os-code-inline">cas</code> prefix — you do not declare them yourself:</p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>Auto-registered routes</span></div>
        <pre><code><span style="{{ $fn }}">GET</span>   /cas/login      <span style="{{ $com }}">// cas.login   → redirects to ONE</span>
<span style="{{ $fn }}">GET</span>   /cas/callback   <span style="{{ $com }}">// cas.callback → validates token, starts session</span>
<span style="{{ $fn }}">POST</span>  /cas/logout     <span style="{{ $com }}">// cas.logout  → ends the session in your application</span>
<span style="{{ $fn }}">GET</span>   /cas/user       <span style="{{ $com }}">// cas.user    → current user as JSON</span></code></pre>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mt-4">Signing out of your application does not end the session at ONE. To end that too, send the browser to <code class="os-code-inline">{CAS_SERVER_URL}/auth/logout</code>, where the person confirms it.</p>
</section>

{{-- 5. How the flow works --}}
<section id="flow" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">5. How the SSO flow works</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-5">Authentication is browser-redirect plus a server-to-server token validation. The package handles every step below; this is what happens under the hood.</p>

    <ol class="space-y-4 mb-2">
        <li class="os-card os-card-pad flex gap-4">
            <span class="os-icon-tile os-icon-tile-ink shrink-0">1</span>
            <div class="min-w-0 break-words">
                <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">Redirect to ONE</p>
                <p class="text-sm text-[var(--color-muted)] leading-relaxed">A request to a <code class="os-code-inline">cas.auth</code> route with no session sends the browser to <code class="os-code-inline">GET {CAS_SERVER_URL}/sso/login?client_id=...</code>. The package keeps the requested page in the Laravel session. A login link can name a page of your site too: <code class="os-code-inline">/cas/login?return_url=/reports</code>.</p>
            </div>
        </li>
        <li class="os-card os-card-pad flex gap-4">
            <span class="os-icon-tile os-icon-tile-ink shrink-0">2</span>
            <div class="min-w-0 break-words">
                <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">Callback with token</p>
                <p class="text-sm text-[var(--color-muted)] leading-relaxed">ONE authenticates the user and redirects back to your registered <code class="os-code-inline">callback_url</code> with the JWT appended as <code class="os-code-inline">?token=...</code>.</p>
            </div>
        </li>
        <li class="os-card os-card-pad flex gap-4">
            <span class="os-icon-tile os-icon-tile-ink shrink-0">3</span>
            <div class="min-w-0 break-words">
                <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">Server-to-server validation</p>
                <p class="text-sm text-[var(--color-muted)] leading-relaxed">The package posts <code class="os-code-inline">{ token, client_id, client_secret }</code> to <code class="os-code-inline">POST {CAS_SERVER_URL}<wbr>/api/sso/validate</code>. On <code class="os-code-inline">200</code> it receives <code class="os-code-inline">{ valid, user, expires_at }</code>. The token is single-use.</p>
            </div>
        </li>
        <li class="os-card os-card-pad flex gap-4">
            <span class="os-icon-tile os-icon-tile-ink shrink-0">4</span>
            <div class="min-w-0 break-words">
                <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">Local session</p>
                <p class="text-sm text-[var(--color-muted)] leading-relaxed">The session gets a new id and holds the validated user as <code class="os-code-inline">cas_user</code>. The token is not stored. The local user with the same email address is logged in via Laravel <code class="os-code-inline">Auth</code>; with <code class="os-code-inline">create_local_users</code> on, a missing one is created. Then the visitor goes to the page they asked for, or else to <code class="os-code-inline">CAS_USER_DASHBOARD</code>.</p>
            </div>
        </li>
    </ol>
</section>

{{-- 6. Code examples --}}
<section id="api" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">6. {{ $laravelGuide['sections']['examples'] }}</h2>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Read the authenticated user from the session:</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>app/Http/Controllers/DashboardController.php</span></div>
        <pre><code><span style="{{ $kw }}">public function</span> <span style="{{ $fn }}">index</span>(<span style="{{ $fn }}">Request</span> <span style="{{ $var }}">$request</span>)
{
    <span style="{{ $var }}">$user</span> = <span style="{{ $fn }}">session</span>(<span style="{{ $str }}">'cas_user'</span>); <span style="{{ $com }}">// ['id' => ..., 'username' => ..., 'email' => ...]</span>

    <span style="{{ $kw }}">return</span> <span style="{{ $fn }}">view</span>(<span style="{{ $str }}">'dashboard'</span>, <span style="{{ $fn }}">compact</span>(<span style="{{ $str }}">'user'</span>));
}</code></pre>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">In Blade, gate UI on the CAS session and post to the named logout route:</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>resources/views/dashboard.blade.php</span></div>
        <pre><code><span style="{{ $kw }}">&#64;if</span>(<span style="{{ $fn }}">session</span>(<span style="{{ $str }}">'authenticated'</span>))
    <span style="{{ $fn }}">&lt;p&gt;</span>Welcome, &#123;&#123; <span style="{{ $fn }}">session</span>(<span style="{{ $str }}">'cas_user.username'</span>) &#125;&#125;<span style="{{ $fn }}">&lt;/p&gt;</span>

    <span style="{{ $fn }}">&lt;form method=</span><span style="{{ $str }}">"POST"</span> <span style="{{ $fn }}">action=</span><span style="{{ $str }}">"&#123;&#123; route('cas.logout') &#125;&#125;"</span><span style="{{ $fn }}">&gt;</span>
        <span style="{{ $kw }}">&#64;csrf</span>
        <span style="{{ $fn }}">&lt;button type=</span><span style="{{ $str }}">"submit"</span><span style="{{ $fn }}">&gt;</span>Log out<span style="{{ $fn }}">&lt;/button&gt;</span>
    <span style="{{ $fn }}">&lt;/form&gt;</span>
<span style="{{ $kw }}">&#64;else</span>
    <span style="{{ $fn }}">&lt;a href=</span><span style="{{ $str }}">"&#123;&#123; route('cas.login') &#125;&#125;"</span><span style="{{ $fn }}">&gt;</span>Sign in with ONE<span style="{{ $fn }}">&lt;/a&gt;</span>
<span style="{{ $kw }}">&#64;endif</span></code></pre>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">For service-to-service issuance, mint a token for a known user with <code class="os-code-inline">generateSSOToken()</code> (if ONE has an IP whitelist, your server's address must be on it):</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head"><span>Service-to-service token</span></div>
        <pre><code><span style="{{ $kw }}">use</span> <span style="{{ $fn }}">CasSystem\LaravelClient\Facades\CasClient</span>;

<span style="{{ $com }}">// POST {CAS_SERVER_URL}/api/sso/token  { client_id, client_secret, username }</span>
<span style="{{ $var }}">$result</span> = <span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">generateSSOToken</span>(<span style="{{ $str }}">'jane.doe'</span>);

<span style="{{ $var }}">$token</span>       = <span style="{{ $var }}">$result</span>[<span style="{{ $str }}">'token'</span>] ?? <span style="{{ $kw }}">null</span>;
<span style="{{ $var }}">$redirectUrl</span> = <span style="{{ $var }}">$result</span>[<span style="{{ $str }}">'redirect_url'</span>] ?? <span style="{{ $kw }}">null</span>;</code></pre>
    </div>

    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">Facade methods available on <code class="os-code-inline">CasClient</code> (backed by <code class="os-code-inline">CasAuthService</code>):</p>
    <div class="os-codeblock">
        <div class="os-codeblock-head"><span>CasClient facade</span></div>
        <pre><code><span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">getLoginUrl</span>();                      <span style="{{ $com }}">// string login URL</span>
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">validateToken</span>(<span style="{{ $var }}">$token</span>);              <span style="{{ $com }}">// ?array user, validates server-side</span>
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">getUserFromToken</span>(<span style="{{ $var }}">$token</span>);           <span style="{{ $com }}">// ?array, null unless the cache is on</span>
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">generateSSOToken</span>(<span style="{{ $var }}">$username</span>);        <span style="{{ $com }}">// ?array service-to-service</span>
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">logout</span>(<span style="{{ $var }}">$token</span>);                     <span style="{{ $com }}">// bool, tells ONE. The session there goes on</span>

<span style="{{ $com }}">// These read $user['roles'], which your application has to add, see section 4</span>
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">userHasRole</span>(<span style="{{ $var }}">$user</span>, <span style="{{ $str }}">'admin'</span>);
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">userHasAnyRole</span>(<span style="{{ $var }}">$user</span>, [<span style="{{ $str }}">'admin'</span>, <span style="{{ $str }}">'manager'</span>]);
<span style="{{ $fn }}">CasClient</span>::<span style="{{ $fn }}">userHasAllRoles</span>(<span style="{{ $var }}">$user</span>, [<span style="{{ $str }}">'user'</span>, <span style="{{ $str }}">'verified'</span>]);</code></pre>
    </div>

    <div class="os-alert os-alert-success mt-6">
        <i class="fas fa-check-circle mt-0.5"></i>
        <div>
            <strong class="font-semibold">Done.</strong> Your Laravel app now authenticates against ONE. Unauthenticated visitors to <code class="os-code-inline">cas.auth</code> routes are redirected to ONE and come back signed in. Serve over HTTPS in production and keep <code class="os-code-inline">CAS_CLIENT_SECRET</code> server-side only.
        </div>
    </div>
</section>

{{-- 7. Credential linking --}}
<section id="credential-linking" class="mb-12">
    <h2 class="text-xl font-bold text-[var(--color-ink)] mb-4">7. Credential linking (POST /auth/validate)</h2>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        When a user links a client account in the CAS dashboard whose username or email differs from their own CAS identity,
        CAS requires their password and validates it server-to-server by calling <code class="os-code-inline">POST /auth/validate</code>
        with <code class="os-code-inline">{"username": "...", "password": "..."}</code>. The reply only says whether the password is right:
        nobody is signed in, and no user data is returned. After 5 wrong passwords for one username, or 50 in total, the calling address has to wait 15 minutes.
        After 20 wrong passwords for one account from all addresses, even the right one is refused during that time.
        If your users do not link accounts, switch the endpoint off with <code class="os-code-inline">CAS_CREDENTIAL_CHECK_ENABLED=false</code>.
    </p>
    <div class="os-alert os-alert-success mb-4">
        <i class="fas fa-check-circle mt-0.5"></i>
        <div>
            <strong class="font-semibold">Auto-registered by the package.</strong>
            <code class="os-code-inline">insol-dev/central-authentication-server</code> already registers
            <code class="os-code-inline">POST /auth/validate</code> under the <code class="os-code-inline">api</code> middleware (CSRF-exempt) — you do <strong>not</strong> need to write this route manually.
        </div>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] leading-relaxed mb-4">
        Just make sure that your <code class="os-code-inline">.env</code> names the base URL of the CAS server. The accounts are those of your default guard in <code class="os-code-inline">config/auth.php</code>:
    </p>
    <div class="os-codeblock mb-4">
        <div class="os-codeblock-head"><span>.env</span></div>
        <pre><code><span style="{{ $com }}"># Base URL only — do NOT append /cas/callback</span>
CAS_SERVER_URL=https://your-cas-server.com
CAS_CALLBACK_URL=https://your-app.com/cas/callback</code></pre>
    </div>
    <div class="os-alert os-alert-info">
        <i class="fas fa-circle-info mt-0.5"></i>
        <div>Ensure <code class="os-code-inline">https://your-app.com/auth/validate</code> is reachable from the CAS server. If your app only runs on <code class="os-code-inline">localhost</code> during development, expose it via a tunnel (e.g. ngrok) to test password-verified linking.</div>
    </div>
</section>

{{-- Next steps --}}
<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Next steps</h2>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <a href="{{ route('docs.api.overview') }}" class="os-card os-card-hover group flex items-center gap-3 p-4">
            <i class="fas fa-code text-[var(--color-muted)] group-hover:text-[var(--color-accent)] text-sm"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)] group-hover:text-[var(--color-ink)]">API reference</span>
        </a>
        <a href="{{ route('docs.security') }}" class="os-card os-card-hover group flex items-center gap-3 p-4">
            <i class="fas fa-shield-alt text-[var(--color-muted)] group-hover:text-[var(--color-accent)] text-sm"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)] group-hover:text-[var(--color-ink)]">Security guide</span>
        </a>
        <a href="{{ route('docs.examples') }}" class="os-card os-card-hover group flex items-center gap-3 p-4">
            <i class="fas fa-book-open text-[var(--color-muted)] group-hover:text-[var(--color-accent)] text-sm"></i>
            <span class="text-sm font-medium text-[var(--color-ink-2)] group-hover:text-[var(--color-ink)]">Code examples</span>
        </a>
    </div>
</section>
@endsection

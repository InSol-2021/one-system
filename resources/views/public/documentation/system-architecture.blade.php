@extends('public.documentation.layout')

@section('title', 'System architecture — One System SSO')
@section('description', 'Technical architecture overview of the One System single sign-on authentication platform.')

@section('content')
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <p class="os-eyebrow mb-3">Advanced topics</p>
        <h1 class="text-4xl font-semibold text-[var(--color-ink)] tracking-tight leading-tight mb-4">System architecture</h1>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed">Technical overview of the One System SSO platform components and data flow.</p>
    </div>
</section>

<section class="mb-12">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-6">Architecture overview</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-8">
        <div class="os-card os-card-pad">
            <div class="os-icon-tile os-icon-tile-ink mb-4"><i class="fas fa-server text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">One System server</h3>
            <p class="text-sm text-[var(--color-muted)]">Laravel-based authentication server. Handles user management, token issuance, 2FA, and the admin panel.</p>
            <div class="mt-3 flex flex-wrap gap-1.5">
                <span class="os-badge">Laravel 12</span>
                <span class="os-badge">PHP 8.2+</span>
            </div>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile os-icon-tile-ink mb-4"><i class="fas fa-database text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">Data layer</h3>
            <p class="text-sm text-[var(--color-muted)]">PostgreSQL for all data, including sessions, cache, and the counters of the sign-in limits. No other data store is needed.</p>
            <div class="mt-3 flex flex-wrap gap-1.5">
                <span class="os-badge">PostgreSQL</span>
            </div>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile os-icon-tile-ink mb-4"><i class="fas fa-plug text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">Client SDKs</h3>
            <p class="text-sm text-[var(--color-muted)]">Eleven official client libraries. They start the sign-in and, on a server, validate the token and keep the user in the application's own session.</p>
            <div class="mt-3 flex flex-wrap gap-1.5">
                <span class="os-badge">Laravel</span>
                <span class="os-badge">Node.js</span>
                <span class="os-badge">Python</span>
            </div>
        </div>
    </div>
</section>

<section class="mb-12">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-4">SSO request flow</h2>
    <div class="os-card os-card-pad">
        <div class="space-y-0">
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">1</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Browser redirect to login</h3><p class="text-xs text-[var(--color-muted)]">The client app redirects the browser to <code class="os-code-inline">GET /sso/login?client_id=…</code></p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">2</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Sign-in form</h3><p class="text-xs text-[var(--color-muted)]">Skipped if the user is already signed in. The form needs a CSRF token and, if configured, a reCAPTCHA v3 score; failures are limited per user name and per address</p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">3</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Authentication</h3><p class="text-xs text-[var(--color-muted)]">Lock check &rarr; password &rarr; two-factor code, if the user has switched it on</p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">4</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Token issuance &amp; redirect</h3><p class="text-xs text-[var(--color-muted)]">A single-use HS256 JWT is signed with the server secret; the browser is 302-redirected to the registered <code class="os-code-inline">callback_url?token=…</code></p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">5</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Server-to-server validation</h3><p class="text-xs text-[var(--color-muted)]">The client backend posts the token, <code class="os-code-inline">client_id</code>, and <code class="os-code-inline">client_secret</code> to <code class="os-code-inline">/api/validate-token</code>. Single-use: it can be validated only once.</p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-accent)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">6</div></div>
                <div class="pb-2"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Audit &amp; session</h3><p class="text-xs text-[var(--color-muted)]">The audit log records the token; the client app creates its own session for the user</p></div>
            </div>
        </div>
    </div>
</section>

<section id="database-schema" class="mb-12">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-4">Database schema</h2>
    <div class="os-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-[var(--color-surface-2)] border-b border-[var(--color-line)]">
                <tr>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Table</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Purpose</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Key fields</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-line)]">
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">users</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">User accounts</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">username, email, password (hashed), role, is_active, two_factor_secret (encrypted)</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">client_systems</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Registered applications</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">name, callback_url, client_id, client_secret (hashed), is_active</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">user_client_links</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Client systems a user has connected</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">user_id, client_system_id, linked_username, verified_username</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">sso_tokens</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Issued single-use tokens</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">user_id, client_system_id, token (only its hash), expires_at, used_at</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">ip_whitelist</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Addresses that may issue and validate tokens</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">ip_address, subnet_mask, is_active, expires_at</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">security_settings</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Settings from the admin panel</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">setting_key, setting_value (passwords encrypted)</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">audit_logs</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Sign-ins, tokens and administrative changes</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">user_id, client_system_id, event_type, success, ip_address, user_agent, created_at</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>

{{-- Technical documentation — how the code functions --}}
<section class="mb-12">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-4">Technical documentation</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-6">How the One System codebase is structured and how each layer functions.</p>

    <div class="space-y-5">
        <div class="os-card os-card-pad">
            <div class="flex items-center gap-3 mb-3">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fas fa-folder-open text-sm"></i></div>
                <h3 class="text-sm font-semibold text-[var(--color-ink)]">Directory structure</h3>
            </div>
            <div class="os-codeblock">
                <pre class="text-xs"><code>app/
├── Http/
│   ├── Controllers/        <span class="text-[#94a3b8]"># Sign-in, SSO, 2FA, password reset, JSON API</span>
│   │   ├── Admin/          <span class="text-[#94a3b8]"># Management API: client systems, IP rules, audit log</span>
│   │   ├── User/           <span class="text-[#94a3b8]"># Linking client systems</span>
│   │   └── Public/         <span class="text-[#94a3b8]"># Documentation</span>
│   └── Middleware/
│       ├── EnsureAuthenticated.php    <span class="text-[#94a3b8]"># Needs a signed-in user</span>
│       ├── EnsureAdmin.php            <span class="text-[#94a3b8]"># Needs an administrator</span>
│       ├── IpWhitelistMiddleware.php  <span class="text-[#94a3b8]"># Who may issue and validate tokens</span>
│       ├── RefuseForeignOrigins.php   <span class="text-[#94a3b8]"># No API changes from pages of other sites</span>
│       └── SecurityHeaders.php        <span class="text-[#94a3b8]"># Content security policy and other headers</span>
├── Livewire/               <span class="text-[#94a3b8]"># The pages of the admin panel and the user portal</span>
├── Models/                 <span class="text-[#94a3b8]"># User, ClientSystem, SsoToken, AuditLog, IpWhitelist, ...</span>
└── Services/
    ├── AuthService.php        <span class="text-[#94a3b8]"># Password check and sign-in limits</span>
    ├── SsoService.php         <span class="text-[#94a3b8]"># Issues and validates tokens</span>
    ├── TwoFactorService.php   <span class="text-[#94a3b8]"># Codes and backup codes</span>
    └── ClientLinkService.php  <span class="text-[#94a3b8]"># Links accounts to client systems</span></code></pre>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            <div class="os-card os-card-pad">
                <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3"><i class="fas fa-gears text-[var(--color-accent)] mr-2"></i>Middleware pipeline</h3>
                <p class="text-xs text-[var(--color-muted)] mb-3">Requests pass through these layers:</p>
                <ol class="space-y-2 text-xs text-[var(--color-ink-2)]">
                    <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-ink)]">1.</span> CSRF token for forms; the JSON API refuses changes from pages of other sites</li>
                    <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-ink)]">2.</span> Authentication — admin and user pages need a signed-in, active account</li>
                    <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-ink)]">3.</span><span class="min-w-0">Role — admin pages and the management API need <code class="os-code-inline">role=admin</code></span></li>
                    <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-ink)]">4.</span> IP whitelist — if in use, for the routes that issue and validate tokens</li>
                </ol>
                <p class="text-xs text-[var(--color-muted)] mt-3">These token routes identify the calling server by its <code class="os-code-inline">client_secret</code> instead of a session.</p>
            </div>
            <div class="os-card os-card-pad">
                <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3"><i class="fas fa-bolt text-[var(--color-accent)] mr-2"></i>Livewire components</h3>
                <p class="text-xs text-[var(--color-muted)] mb-3">The admin panel and the user portal use Livewire. Every action checks the role again on the server:</p>
                <ul class="space-y-2 text-xs text-[var(--color-ink-2)]">
                    <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-0.5"></i><span class="min-w-0"><strong>Dashboard stats</strong> — numbers of users, client systems, sign-ins and tokens</span></li>
                    <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-0.5"></i><span class="min-w-0"><strong>User management</strong> — create, edit, switch off, unlock and delete</span></li>
                    <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-0.5"></i><span class="min-w-0"><strong>Client systems</strong> — create, edit, switch off and regenerate credentials</span></li>
                    <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-0.5"></i><span class="min-w-0"><strong>Audit log viewer</strong> — paginated, filterable event log</span></li>
                    <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-0.5"></i><span class="min-w-0"><strong>IP whitelist</strong> — add, edit and test rules</span></li>
                </ul>
            </div>
        </div>

        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3"><i class="fas fa-database text-[var(--color-accent)] mr-2"></i>Models &amp; relationships</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs text-[var(--color-ink-2)]">
                <div>
                    <p class="font-semibold text-[var(--color-ink)] mb-1">User</p>
                    <ul class="space-y-1 ml-3">
                        <li>&rarr; hasMany <code class="os-code-inline">SsoToken</code></li>
                        <li>&rarr; hasMany <code class="os-code-inline">UserClientLink</code></li>
                    </ul>
                </div>
                <div>
                    <p class="font-semibold text-[var(--color-ink)] mb-1">ClientSystem</p>
                    <ul class="space-y-1 ml-3">
                        <li>&rarr; hasMany <code class="os-code-inline">UserClientLink</code></li>
                        <li>&rarr; belongsToMany <code class="os-code-inline">User</code></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Package documentation — how each SDK functions --}}
<section class="mb-12">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-4">Package documentation</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-6">How each client SDK package works internally to integrate with One System.</p>

    <div class="os-card os-card-pad mb-5">
        <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3"><i class="fas fa-right-left text-[var(--color-accent)] mr-2"></i>Common SDK flow</h3>
        <p class="text-xs text-[var(--color-muted)] mb-4">All SDK packages follow the same core authentication pattern:</p>
        <div class="space-y-0">
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-7 h-7 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">1</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-4"><h4 class="text-xs font-semibold text-[var(--color-ink)]">User visits a protected route</h4><p class="text-xs text-[var(--color-muted)]">SDK middleware intercepts the request and checks for a valid local session</p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-7 h-7 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">2</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-4"><h4 class="text-xs font-semibold text-[var(--color-ink)]">Redirect to One System login</h4><p class="text-xs text-[var(--color-muted)]">If no session exists, the browser is redirected to <code class="os-code-inline">/sso/login?client_id=…</code></p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-7 h-7 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">3</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-4"><h4 class="text-xs font-semibold text-[var(--color-ink)]">One System authenticates &amp; redirects back</h4><p class="text-xs text-[var(--color-muted)]">After login, a single-use JWT is appended to the registered <code class="os-code-inline">callback_url</code></p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-7 h-7 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">4</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
                <div class="pb-4"><h4 class="text-xs font-semibold text-[var(--color-ink)]">SDK validates the token via API</h4><p class="text-xs text-[var(--color-muted)]">The SDK backend posts the token, <code class="os-code-inline">client_id</code>, and <code class="os-code-inline">client_secret</code> to <code class="os-code-inline">/api/validate-token</code></p></div>
            </div>
            <div class="flex gap-4">
                <div class="flex flex-col items-center"><div class="w-7 h-7 bg-[var(--color-accent)] text-white rounded-full flex items-center justify-center text-xs font-semibold flex-shrink-0">5</div></div>
                <div class="pb-2"><h4 class="text-xs font-semibold text-[var(--color-ink)]">Session created</h4><p class="text-xs text-[var(--color-muted)]">The SDK stores user data in the local session. The user is now authenticated.</p></div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <a href="{{ route('docs.laravel') }}" class="os-card os-card-pad os-card-hover group">
            <div class="flex items-center gap-2 mb-2"><i class="fab fa-laravel text-[var(--color-ink-2)]"></i><span class="text-sm font-semibold text-[var(--color-ink)]">Laravel</span></div>
            <p class="text-xs text-[var(--color-muted)]">Composer package with auto-discovery. Provides the <code class="os-code-inline">cas.auth</code> and <code class="os-code-inline">cas.role</code> middleware and the callback routes.</p>
        </a>
        <a href="{{ route('docs.nodejs') }}" class="os-card os-card-pad os-card-hover group">
            <div class="flex items-center gap-2 mb-2"><i class="fab fa-node-js text-[var(--color-ink-2)]"></i><span class="text-sm font-semibold text-[var(--color-ink)]">Node.js</span></div>
            <p class="text-xs text-[var(--color-muted)]">Express middleware via npm. Provides <code class="os-code-inline">casAuth()</code> middleware and a <code class="os-code-inline">CasClient</code> class.</p>
        </a>
        <a href="{{ route('docs.python') }}" class="os-card os-card-pad os-card-hover group">
            <div class="flex items-center gap-2 mb-2"><i class="fab fa-python text-[var(--color-ink-2)]"></i><span class="text-sm font-semibold text-[var(--color-ink)]">Python</span></div>
            <p class="text-xs text-[var(--color-muted)]">Django and Flask support via pip. Provides <code class="os-code-inline">DjangoCasMiddleware</code> and a <code class="os-code-inline">flask_cas_required</code> decorator.</p>
        </a>
        <a href="{{ route('docs.java') }}" class="os-card os-card-pad os-card-hover group">
            <div class="flex items-center gap-2 mb-2"><i class="fab fa-java text-[var(--color-ink-2)]"></i><span class="text-sm font-semibold text-[var(--color-ink)]">Java</span></div>
            <p class="text-xs text-[var(--color-muted)]">Servlet filter via Maven/Gradle. Provides <code class="os-code-inline">CasAuthFilter</code> and a <code class="os-code-inline">CasClient</code> class.</p>
        </a>
        <a href="{{ route('docs.dotnet') }}" class="os-card os-card-pad os-card-hover group">
            <div class="flex items-center gap-2 mb-2"><i class="fab fa-microsoft text-[var(--color-ink-2)]"></i><span class="text-sm font-semibold text-[var(--color-ink)]">.NET / C#</span></div>
            <p class="text-xs text-[var(--color-muted)]">NuGet package with <code class="os-code-inline">CasAuthMiddleware</code> and <code class="os-code-inline">AddCasClient()</code> for dependency injection.</p>
        </a>
        <a href="{{ route('docs.javascript') }}" class="os-card os-card-pad os-card-hover group">
            <div class="flex items-center gap-2 mb-2"><i class="fab fa-js text-[var(--color-ink-2)]"></i><span class="text-sm font-semibold text-[var(--color-ink)]">JavaScript</span></div>
            <p class="text-xs text-[var(--color-muted)]">Browser SDK via npm. Provides a <code class="os-code-inline">CasClient</code> class that starts the redirect flow; token validation stays on your backend.</p>
        </a>
    </div>
</section>

{{-- API documentation — how the API functions --}}
<section class="mb-12">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-4">API documentation</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-6">Summary of the One System API endpoints. <a href="{{ route('docs.api.overview') }}" class="text-[var(--color-accent)] font-medium hover:text-[var(--color-accent-strong)]">View full API reference &rarr;</a></p>

    <div class="os-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-[var(--color-surface-2)] border-b border-[var(--color-line)]">
                <tr>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Method</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Endpoint</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Purpose</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Auth</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-line)]">
                <tr>
                    <td class="px-5 py-3"><span class="os-badge os-badge-accent">GET</span></td>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">/sso/login</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Browser SSO entry; redirects to callback with token</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">client_id (public)</td>
                </tr>
                <tr>
                    <td class="px-5 py-3"><span class="os-badge os-badge-accent">POST</span></td>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">/api/validate-token</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Validate a single-use token (server to server)</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">client_id + client_secret</td>
                </tr>
                <tr>
                    <td class="px-5 py-3"><span class="os-badge os-badge-accent">POST</span></td>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">/api/sso/token</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Service-to-service token issuance</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">client_id + client_secret; IP whitelist, if in use</td>
                </tr>
                <tr>
                    <td class="px-5 py-3"><span class="os-badge os-badge-accent">POST</span></td>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">/api/login</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Direct login with username/password</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">Credentials</td>
                </tr>
                <tr>
                    <td class="px-5 py-3"><span class="os-badge os-badge-accent">POST</span></td>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">/api/logout</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">End the browser's session at One System</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">Session cookie</td>
                </tr>
                <tr>
                    <td class="px-5 py-3"><span class="os-badge">GET</span></td>
                    <td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">/api/user</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Get authenticated user details</td>
                    <td class="px-5 py-3 text-xs text-[var(--color-muted)]">Session cookie</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="os-alert mt-4">
        <i class="fas fa-info-circle text-[var(--color-accent)] mt-0.5"></i>
        <span>Tokens are HS256 JWTs signed with the server's <code class="os-code-inline">JWT_SECRET</code> and are single-use &mdash; validate once via <code class="os-code-inline">/api/validate-token</code>, then create your app's own session. See the <a href="{{ route('docs.security') }}" class="font-semibold underline">security features</a> page for details.</span>
    </div>
</section>

<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-4">Technology stack</h2>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="os-card os-card-pad text-center">
            <i class="fab fa-laravel text-[var(--color-ink-2)] text-2xl mb-2"></i>
            <p class="text-xs font-semibold text-[var(--color-ink)]">Laravel 12</p>
            <p class="text-xs text-[var(--color-faint)]">Backend</p>
        </div>
        <div class="os-card os-card-pad text-center">
            <i class="fas fa-database text-[var(--color-ink-2)] text-2xl mb-2"></i>
            <p class="text-xs font-semibold text-[var(--color-ink)]">PostgreSQL</p>
            <p class="text-xs text-[var(--color-faint)]">Database</p>
        </div>
        <div class="os-card os-card-pad text-center">
            <i class="fas fa-bolt text-[var(--color-ink-2)] text-2xl mb-2"></i>
            <p class="text-xs font-semibold text-[var(--color-ink)]">Livewire 3</p>
            <p class="text-xs text-[var(--color-faint)]">Admin panel, user portal</p>
        </div>
        <div class="os-card os-card-pad text-center">
            <i class="fab fa-docker text-[var(--color-ink-2)] text-2xl mb-2"></i>
            <p class="text-xs font-semibold text-[var(--color-ink)]">Docker</p>
            <p class="text-xs text-[var(--color-faint)]">Deployment</p>
        </div>
    </div>
</section>
@endsection

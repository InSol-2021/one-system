@extends('public.documentation.layout')

@section('title', 'Changelog — One System SSO')
@section('description', 'Version history and release notes for the One System single sign-on platform.')

@section('content')
<div class="os-container !px-0 !max-w-none">

{{-- Hero --}}
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <p class="os-eyebrow mb-3">Reference</p>
    <h1 class="text-4xl font-semibold text-[var(--color-ink)] tracking-tight leading-tight mb-4">Changelog</h1>
    <p class="text-lg text-[var(--color-muted)] leading-relaxed">All notable changes to the One System platform, newest first.</p>
</section>

{{-- v2.2.0 --}}
<section class="mb-12">
    <div class="flex items-start gap-4 mb-6">
        <span class="os-badge os-badge-accent flex-shrink-0">v2.2.0</span>
        <div>
            <h2 class="text-xl font-semibold text-[var(--color-ink)]">Security release</h2>
            <p class="text-sm text-[var(--color-faint)] mt-1">December 2026</p>
        </div>
    </div>
    <div class="md:ml-16 space-y-6">
        <div class="os-alert os-alert-danger">
            <i class="fas fa-circle-exclamation mt-0.5"></i>
            <div>This version closes security gaps in sign-in, token handling, client linking and the IP whitelist. Please update the server and the SDKs in your applications.</div>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Added</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span><code class="os-code-inline">php artisan cas:security-check</code> reports unsafe settings and data. <code class="os-code-inline">php artisan cas:remove-old-secrets</code> removes secrets that earlier versions stored. <code class="os-code-inline">php artisan cas:sign-out-everyone</code> ends all sessions.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span>Administrators can switch an account off, end a lock, and reset two-factor authentication.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span>New backup codes can be created in the profile.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span>A sign-out page for client systems: send the browser to <code class="os-code-inline">/auth/logout</code>.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span>Optional time limits for stored tokens and the audit log: <code class="os-code-inline">RETAIN_SSO_TOKENS_DAYS</code> and <code class="os-code-inline">RETAIN_AUDIT_LOGS_DAYS</code>.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span>Encrypted database backups with <code class="os-code-inline">scripts/backup-database.sh</code>, and an encrypted and checked connection to the database (<code class="os-code-inline">DB_SSL_ROOT_CERT</code>).</span></li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Improved</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Tokens contain no personal data any more, and only their hash is stored. A token has to be redeemed within five minutes.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Changing the password, email address or two-factor authentication needs the current password. A new password, or switching on two-factor authentication, signs out all other devices.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>A new email address counts only after its owner has confirmed it, unless an administrator enters it.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Connecting a client account with another name than your own needs the password of that account. The password is checked, but never stored.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Failed sign-ins are limited per address as well as per user name, and wrong codes of two-factor authentication per account.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Common words and names are refused as passwords, also with a few characters added. Existing passwords keep working.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>A session ends 24 hours after the sign-in at the latest, and &ldquo;Remember me&rdquo; lasts 30 days.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Sessions are stored encrypted by default, and pages load no fonts, styles or scripts from other sites (except reCAPTCHA, if configured).</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>The audit log also covers refused addresses, locks and changes by administrators. Repeated refusals are recorded once in ten minutes.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>By default, the SDKs keep no token in the browser any more, and always ask the server whether a token is valid.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i><span>Dependencies with known vulnerabilities have been updated or removed.</span></li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Upgrade notes</h3>
            <div class="os-alert os-alert-warning">
                <i class="fas fa-triangle-exclamation mt-0.5"></i>
                <div class="min-w-0">
                    <p class="mb-2"><strong>Before the update</strong>, look at these settings:</p>
                    <ul class="space-y-1.5 ml-4 mb-4 list-disc">
                        <li><strong>IP whitelist:</strong> if it has active entries, only those addresses can issue and validate tokens from now on. Make sure that the servers of all client systems are on it.</li>
                        <li><strong>Proxies:</strong> leave <code class="os-code-inline">TRUSTED_PROXIES</code> empty if your proxy runs on the same server. If it runs on another computer, name its address; private networks are not trusted any more by default. Never use <code class="os-code-inline">*</code>.</li>
                        <li><strong>HTTPS:</strong> with <code class="os-code-inline">FORCE_HTTPS=true</code>, client systems that still call <code class="os-code-inline">http://</code> are refused. Before, they were redirected.</li>
                        <li><strong>Email:</strong> mail servers without encryption are refused. <code class="os-code-inline">MAIL_REQUIRE_TLS=false</code> accepts one that is set in <code class="os-code-inline">.env</code>.</li>
                        <li><strong>Sessions:</strong> remove <code class="os-code-inline">SESSION_ENCRYPT=false</code> from an old <code class="os-code-inline">.env</code>.</li>
                        <li><strong>Registration:</strong> <code class="os-code-inline">/api/register</code> is closed unless <code class="os-code-inline">ALLOW_SELF_REGISTRATION=true</code> is set, and new accounts wait for approval.</li>
                        <li><strong>Other sites:</strong> no origin is allowed by default. Set <code class="os-code-inline">CORS_ALLOWED_ORIGINS</code> if pages of your applications call the API.</li>
                        <li><strong>API:</strong> <code class="os-code-inline">/api/auth/login</code>, <code class="os-code-inline">/api/auth/logout</code> and <code class="os-code-inline">/api/auth/user</code> are gone; use <code class="os-code-inline">/api/login</code>, <code class="os-code-inline">/api/logout</code> and <code class="os-code-inline">/api/user</code>. Read the user from the validation reply, not from the token.</li>
                    </ul>
                    <p class="mb-2"><strong>After the update</strong>, run <code class="os-code-inline">php artisan migrate</code> (the Docker image does it itself) and <code class="os-code-inline">php artisan cas:security-check</code>. Tell your users what to expect:</p>
                    <ul class="space-y-1.5 ml-4 list-disc">
                        <li><strong>Sign-in:</strong> most people have to sign in once more.</li>
                        <li><strong>Connected systems:</strong> whoever connected a client account under another name without its password sees it as not connected, and connects it again with the password.</li>
                        <li><strong>Names in different capitals:</strong> if two active accounts differ only in capitals, such as &ldquo;Anna&rdquo; and &ldquo;anna&rdquo;, neither gets tokens until an administrator has renamed one. The security check names them.</li>
                        <li><strong>Email addresses:</strong> earlier versions accepted a new address without asking its owner. This query shows who saved the profile page there and so may have changed the address. Check that these addresses belong to the people:</li>
                    </ul>
                    <div class="os-codeblock mt-3">
                        <div class="os-codeblock-head"><span>PostgreSQL</span><span>SQL</span></div>
                        <pre><code>SELECT u.username, u.email, max(l.created_at) AS last_saved
FROM cas_audit.audit_logs l
JOIN cas_user.users u ON u.id = l.user_id
WHERE l.action = 'update_profile' AND l.details->'updated_fields' IS NOT NULL
GROUP BY u.username, u.email
ORDER BY last_saved DESC;</code></pre>
                    </div>
                </div>
            </div>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Upgrade notes for the SDKs</h3>
            <p class="text-sm text-[var(--color-muted)] mb-2">These changes can need your attention. The README of each package lists all of them under &ldquo;Upgrading&rdquo;.</p>
            <ul class="space-y-1.5 ml-4 list-disc text-sm text-[var(--color-muted)]">
                <li><strong>Server-side SDKs:</strong> they no longer follow redirects of One System, because their requests contain the client secret. Enter the address that answers directly, usually the one with <code class="os-code-inline">https://</code>.</li>
                <li><strong>Bearer tokens:</strong> a token signs in once. Before, most SDKs accepted it again for 60 minutes. Each README names the setting that brings this back.</li>
                <li><strong>Browser SDKs:</strong> the token is gone after a reload, and <code class="os-code-inline">getToken()</code> then returns <code class="os-code-inline">null</code>. With <code class="os-code-inline">callbackUrl</code>, <code class="os-code-inline">?token=</code> is read only on that page, so it has to be the address that is registered for your client.</li>
                <li><strong>Angular:</strong> the interceptor sends the token to your own origin only. List other servers in <code class="os-code-inline">CAS_INTERCEPT_URLS</code>.</li>
                <li><strong>Java:</strong> give every <code class="os-code-inline">FilterRegistrationBean</code> a name with <code class="os-code-inline">setName</code>. Without names, Spring Boot uses only the first one, and the paths of the others are open to everybody. Earlier versions of our guide left this out. The user&rsquo;s <code class="os-code-inline">id</code> is now a <code class="os-code-inline">Long</code>.</li>
                <li><strong>.NET:</strong> <code class="os-code-inline">UseMiddleware&lt;CasAuthMiddleware&gt;(new[] { &quot;/reports&quot; })</code> now protects these paths. Before, it took the path for the login address, and <code class="os-code-inline">/reports</code> was open to everybody. Add <code class="os-code-inline">/dashboard</code> and <code class="os-code-inline">/admin</code> if you need them.</li>
                <li><strong>Next.js:</strong> everybody signs in once more, and a login lasts 8 hours instead of 7 days. Entries in <code class="os-code-inline">protectedPaths</code> are plain paths: write <code class="os-code-inline">/admin</code>, not <code class="os-code-inline">/admin/*</code>, which never matched anything. Remove the <code class="os-code-inline">matcher</code> from your middleware file. A narrow one such as <code class="os-code-inline">/dashboard/:path*</code> leaves out <code class="os-code-inline">/Dashboard</code>, which <code class="os-code-inline">rewrites()</code> can still serve.</li>
                <li><strong>Laravel:</strong> the sign-in fails if the local login fails. Applications without a <code class="os-code-inline">users</code> table need <code class="os-code-inline">CAS_LOCAL_LOGIN=false</code>. Leave <code class="os-code-inline">CAS_USER_MODEL</code> empty unless the model reads the same accounts as your default guard. An account that is closed or marked as deleted no longer gets in, neither through One System nor with a token.</li>
                <li><strong>Rust:</strong> <code class="os-code-inline">CasUser</code> has a new field, <code class="os-code-inline">is_linked</code>.</li>
            </ul>
        </div>
    </div>
</section>

{{-- v2.1.0 --}}
<section class="mb-12">
    <div class="flex items-start gap-4 mb-6">
        <span class="os-badge flex-shrink-0">v2.1.0</span>
        <div>
            <h2 class="text-xl font-semibold text-[var(--color-ink)]">Security hardening</h2>
            <p class="text-sm text-[var(--color-faint)] mt-1">March 2026</p>
        </div>
    </div>
    <div class="md:ml-16 space-y-6">
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Added</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span class="min-w-0">reCAPTCHA v3 on login endpoints, configured via <code class="os-code-inline">RECAPTCHAV3_SITEKEY</code> / <code class="os-code-inline">RECAPTCHAV3_SECRET</code>.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Account lockout — five failed attempts triggers a 30-minute cooldown.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i><span class="min-w-0"><code class="os-code-inline">CORS_ALLOWED_ORIGINS</code> environment variable to control cross-origin access.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>SDK download page.</li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Improved</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i>Authentication is now required on all admin and user management routes — they are no longer publicly reachable.</li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i>Client secrets are stored hashed and shown in full only once, at creation or regeneration.</li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i>Per-endpoint rate-limit granularity for authentication, validation, and management.</li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i>Documentation site rebuilt on the One System design system.</li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Upgrade notes</h3>
            <div class="os-alert os-alert-warning">
                <i class="fas fa-triangle-exclamation mt-0.5"></i>
                <div>Run the new migrations (<code class="os-code-inline">php artisan migrate</code>), set <code class="os-code-inline">JWT_SECRET</code>, <code class="os-code-inline">RECAPTCHAV3_*</code>, and <code class="os-code-inline">CORS_ALLOWED_ORIGINS</code> in your environment, and serve over HTTPS in production. Existing client secrets must be regenerated, since plaintext secrets can no longer be read back.</div>
            </div>
        </div>
    </div>
</section>

{{-- v2.0.0 --}}
<section class="mb-12">
    <div class="flex items-start gap-4 mb-6">
        <span class="os-badge flex-shrink-0">v2.0.0</span>
        <div>
            <h2 class="text-xl font-semibold text-[var(--color-ink)]">Enterprise release</h2>
            <p class="text-sm text-[var(--color-faint)] mt-1">January 2026</p>
        </div>
    </div>
    <div class="md:ml-16 space-y-6">
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Added</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Multi-platform SSO with Laravel, .NET, Node.js, Java, Python, and JavaScript integrations.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Admin dashboard with user management and audit logs.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>User self-service portal for profile management and 2FA setup.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Client application registration with IP whitelisting for service-to-service token issuance.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>PostgreSQL multi-schema database architecture.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Docker-based deployment.</li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Breaking changes</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-circle-exclamation text-[var(--color-danger)] text-xs mt-1"></i><span class="min-w-0">Service-to-service token issuance moved to <code class="os-code-inline">POST /api/sso/token</code> and is now IP-whitelisted.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-circle-exclamation text-[var(--color-danger)] text-xs mt-1"></i><span class="min-w-0">Token validation requires both <code class="os-code-inline">client_id</code> and <code class="os-code-inline">client_secret</code> in the request body of <code class="os-code-inline">POST /api/validate-token</code>.</span></li>
                <li class="flex items-start gap-2"><i class="fas fa-circle-exclamation text-[var(--color-danger)] text-xs mt-1"></i><span class="min-w-0">Browser logins now flow through <code class="os-code-inline">GET /sso/login?client_id=...</code> and redirect to the registered <code class="os-code-inline">callback_url</code> with a single-use token.</span></li>
            </ul>
        </div>
    </div>
</section>

{{-- v1.5.0 --}}
<section class="mb-12">
    <div class="flex items-start gap-4 mb-6">
        <span class="os-badge flex-shrink-0">v1.5.0</span>
        <div>
            <h2 class="text-xl font-semibold text-[var(--color-ink)]">Two-factor authentication</h2>
            <p class="text-sm text-[var(--color-faint)] mt-1">October 2025</p>
        </div>
    </div>
    <div class="md:ml-16 space-y-6">
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Added</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>TOTP-based two-factor authentication with QR-code setup.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Backup recovery codes for 2FA.</li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Improved</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i>Password hashing upgraded to bcrypt with 12 rounds.</li>
                <li class="flex items-start gap-2"><i class="fas fa-arrow-up text-[var(--color-ink-2)] text-xs mt-1"></i>Login audit log now captures the user agent.</li>
            </ul>
        </div>
    </div>
</section>

{{-- v1.0.0 --}}
<section class="mb-12">
    <div class="flex items-start gap-4 mb-6">
        <span class="os-badge flex-shrink-0">v1.0.0</span>
        <div>
            <h2 class="text-xl font-semibold text-[var(--color-ink)]">Initial release</h2>
            <p class="text-sm text-[var(--color-faint)] mt-1">August 2025</p>
        </div>
    </div>
    <div class="md:ml-16 space-y-6">
        <div>
            <h3 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-2">Added</h3>
            <ul class="space-y-1.5 text-sm text-[var(--color-muted)]">
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Core SSO authentication via HS256 JWT tokens.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>User registration and login.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Laravel client package.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Basic admin panel for user management.</li>
                <li class="flex items-start gap-2"><i class="fas fa-plus text-[var(--color-accent)] text-xs mt-1"></i>Token issuance and validation endpoints.</li>
            </ul>
        </div>
    </div>
</section>

</div>
@endsection

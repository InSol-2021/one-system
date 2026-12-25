@extends('public.documentation.layout')

@section('title', 'Security — One System SSO')
@section('description', 'How One System protects authentication: single-use SSO tokens, server-to-server validation, two-factor authentication, sign-in limits, and audit logging.')

@section('content')
<div class="os-container !px-0 !max-w-none">

{{-- Hero --}}
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <p class="os-eyebrow mb-3">Reference</p>
    <h1 class="text-4xl font-semibold text-[var(--color-ink)] tracking-tight leading-tight mb-4">Security</h1>
    <p class="text-lg text-[var(--color-muted)] leading-relaxed">Multiple layers of defense protect your authentication infrastructure. Tokens are short-lived and single-use, validation happens server to server, and sign-ins and administrative changes are recorded.</p>
</section>

{{-- Defense layers --}}
<section class="mb-12">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-6">Defense layers</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div class="os-card os-card-pad">
            <div class="os-icon-tile mb-4"><i class="fas fa-key text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">Single-use SSO tokens</h3>
            <p class="text-sm text-[var(--color-muted)] leading-relaxed">The token returned to a client callback is validated exactly once. After a successful <code class="os-code-inline">POST /api/validate-token</code> the token is consumed, and the client creates its own session.</p>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile mb-4"><i class="fas fa-server text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">Server-to-server validation</h3>
            <p class="text-sm text-[var(--color-muted)] leading-relaxed">Token validation requires the <code class="os-code-inline">client_secret</code> and must never run in a browser. One System verifies the token and returns the authenticated user only over a back-channel request.</p>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile mb-4"><i class="fas fa-mobile-alt text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">Two-factor authentication</h3>
            <p class="text-sm text-[var(--color-muted)] leading-relaxed">Optional for every account: TOTP codes with QR-code setup, and single-use backup codes. Compatible with Google Authenticator, Authy, and similar apps.</p>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile mb-4"><i class="fas fa-gauge-high text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">Rate limiting</h3>
            <p class="text-sm text-[var(--color-muted)] leading-relaxed">Five wrong passwords lock a user name, for 30 minutes by default. One address can fail only a limited number of times over all accounts, and wrong client secrets are limited too. Refused requests return <code class="os-code-inline">423</code> or <code class="os-code-inline">429</code>.</p>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile mb-4"><i class="fas fa-robot text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">reCAPTCHA v3</h3>
            <p class="text-sm text-[var(--color-muted)] leading-relaxed">Optional Google reCAPTCHA v3 on the sign-in form. It is in use as soon as <code class="os-code-inline">RECAPTCHAV3_SITEKEY</code> and <code class="os-code-inline">RECAPTCHAV3_SECRET</code> are set.</p>
        </div>
        <div class="os-card os-card-pad">
            <div class="os-icon-tile mb-4"><i class="fas fa-network-wired text-sm"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1.5">IP whitelisting</h3>
            <p class="text-sm text-[var(--color-muted)] leading-relaxed">Administrators can limit the token endpoints to the addresses of their client servers. With at least one active rule, requests from any other address are refused before the client secret is checked. Without a rule, every address is accepted.</p>
        </div>
    </div>
</section>

{{-- Built in --}}
<section class="mb-12">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Also built in</h2>
    <div class="os-card os-card-pad">
        <ul class="space-y-3 text-sm text-[var(--color-ink-2)]">
            <li class="flex items-start gap-3">
                <i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i>
                <div><strong class="text-[var(--color-ink)]">Administration needs an administrator.</strong> Every request to a management page or its API checks the account and its role. An account that is switched off is signed out with its next request.</div>
            </li>
            <li class="flex items-start gap-3">
                <i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i>
                <div><strong class="text-[var(--color-ink)]">Passwords and client secrets are stored hashed.</strong> A client secret is shown in full only once, at creation or regeneration. Store it then — it cannot be retrieved later.</div>
            </li>
            <li class="flex items-start gap-3">
                <i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i>
                <div><strong class="text-[var(--color-ink)]">Sensitive changes need the current password.</strong> This applies to the password, the email address and two-factor authentication. A new password, or switching on two-factor authentication, signs out all other devices. A new email address counts only after its owner has confirmed it. Only administrators can enter an address without confirmation.</div>
            </li>
            <li class="flex items-start gap-3">
                <i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i>
                <div><strong class="text-[var(--color-ink)]">Sessions end.</strong> A session ends after two hours without activity (<code class="os-code-inline">SESSION_LIFETIME</code>) and 24 hours after the sign-in at the latest (<code class="os-code-inline">SESSION_MAX_AGE</code>). &ldquo;Remember me&rdquo; signs in again on the same device for up to 30 days.</div>
            </li>
            <li class="flex items-start gap-3">
                <i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i>
                <div><strong class="text-[var(--color-ink)]">Requests from other sites are refused.</strong> Forms carry a CSRF token, the JSON API refuses browser requests that come from pages of other sites, and a content security policy allows only scripts from One System itself.</div>
            </li>
        </ul>
    </div>
</section>

{{-- JWT structure --}}
<section class="mb-12">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">JWT token structure</h2>
    <p class="text-sm text-[var(--color-muted)] mb-4">SSO tokens are JSON Web Tokens signed with <strong class="text-[var(--color-ink-2)]">HS256</strong> using the server secret (<code class="os-code-inline">JWT_SECRET</code>). A decoded payload looks like this:</p>
    <div class="os-codeblock">
        <div class="os-codeblock-head">
            <span>token payload</span>
            <span>JSON</span>
        </div>
        <pre><code>{
  "iss": "https://your-one-system.com",
  "aud": "customer-portal",
  "iat": 1797494400,
  "exp": 1797494700,
  "jti": "5f0c4e0e6d1b4c7f9a3d2b1c8e7f6a5d"
}</code></pre>
    </div>
    <p class="text-sm text-[var(--color-muted)] mt-4">The token contains no personal data: One System hands over the user only when your server validates the token. A token works once and expires after five minutes (<code class="os-code-inline">SSO_TOKEN_TTL</code>). Validate it, read the returned user, then create your application's own session.</p>
</section>

{{-- Validating a token --}}
<section class="mb-12">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Validating a token</h2>
    <p class="text-sm text-[var(--color-muted)] mb-4">At your registered callback, read the <code class="os-code-inline">token</code> query parameter, then validate it from your server with the client secret:</p>
    <div class="os-codeblock">
        <div class="os-codeblock-head">
            <span>php · server-to-server</span>
            <span>PHP</span>
        </div>
        <pre><code>// POST {CAS_BASE}/api/validate-token  (never from the browser)
$response = Http::post($casBase.'/api/validate-token', [
    'token'         =&gt; $request-&gt;query('token'),
    'client_id'     =&gt; config('one_system.client_id'),
    'client_secret' =&gt; config('one_system.client_secret'),
]);

if ($response-&gt;status() === 200 &amp;&amp; $response['valid']) {
    $user = $response['user']; // { id, username, email }
    // create the app's own session, then redirect
}</code></pre>
    </div>
    <div class="os-alert mt-4">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>A successful response returns <code class="os-code-inline">200 &#123; valid:true, user:&#123;id,username,email&#125;, expires_at &#125;</code>. An invalid or already-consumed token returns <code class="os-code-inline">401 &#123; error &#125;</code>.</div>
    </div>
</section>

{{-- Audit logging --}}
<section class="mb-12">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Audit logging</h2>
    <p class="text-sm text-[var(--color-muted)] mb-4">Sign-ins, failed sign-ins, tokens, password resets, changes to an account's security and changes by administrators are recorded with:</p>
    <div class="os-card overflow-hidden !p-0">
        <table class="w-full text-sm">
            <thead class="bg-[var(--color-surface-2)] border-b border-[var(--color-line)]">
                <tr>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Field</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Description</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-line)]">
                <tr><td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">user_id</td><td class="px-5 py-3 text-[var(--color-muted)]">User, if known</td></tr>
                <tr><td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">ip_address</td><td class="px-5 py-3 text-[var(--color-muted)]">Address the request came from</td></tr>
                <tr><td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">user_agent</td><td class="px-5 py-3 text-[var(--color-muted)]">Browser or program, as it names itself</td></tr>
                <tr><td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">event_type, action</td><td class="px-5 py-3 text-[var(--color-muted)]">What happened, for example user_login or user_login_failed</td></tr>
                <tr><td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">client_system_id</td><td class="px-5 py-3 text-[var(--color-muted)]">Client system, if one is involved</td></tr>
                <tr><td class="px-5 py-3 font-mono text-xs text-[var(--color-ink-2)]">success, created_at</td><td class="px-5 py-3 text-[var(--color-muted)]">Whether it worked, and when it happened</td></tr>
            </tbody>
        </table>
    </div>
</section>

{{-- Best practices --}}
<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">Security best practices</h2>
    <div class="space-y-3">
        <div class="os-card flex items-start gap-3 p-4">
            <i class="fas fa-check-circle text-[var(--color-accent)] mt-0.5"></i>
            <div class="text-sm text-[var(--color-muted)]"><strong class="text-[var(--color-ink)]">Enforce HTTPS</strong> — never transmit tokens over plain HTTP in production.</div>
        </div>
        <div class="os-card flex items-start gap-3 p-4">
            <i class="fas fa-check-circle text-[var(--color-accent)] mt-0.5"></i>
            <div class="text-sm text-[var(--color-muted)]"><strong class="text-[var(--color-ink)]">Keep secrets server side</strong> — the <code class="os-code-inline">client_secret</code> and <code class="os-code-inline">JWT_SECRET</code> belong in environment variables, never in client-side code.</div>
        </div>
        <div class="os-card flex items-start gap-3 p-4">
            <i class="fas fa-check-circle text-[var(--color-accent)] mt-0.5"></i>
            <div class="text-sm text-[var(--color-muted)]"><strong class="text-[var(--color-ink)]">Rotate secrets</strong> — regenerate client secrets periodically; the new value is shown only once.</div>
        </div>
        <div class="os-card flex items-start gap-3 p-4">
            <i class="fas fa-check-circle text-[var(--color-accent)] mt-0.5"></i>
            <div class="text-sm text-[var(--color-muted)]"><strong class="text-[var(--color-ink)]">Enable 2FA</strong> — at least for all admin accounts. <code class="os-code-inline">php artisan cas:security-check</code> names administrators without it.</div>
        </div>
        <div class="os-card flex items-start gap-3 p-4">
            <i class="fas fa-check-circle text-[var(--color-accent)] mt-0.5"></i>
            <div class="text-sm text-[var(--color-muted)]"><strong class="text-[var(--color-ink)]">Validate once, server side</strong> — treat every SSO token as single-use and never trust browser-side claims.</div>
        </div>
        <div class="os-card flex items-start gap-3 p-4">
            <i class="fas fa-check-circle text-[var(--color-accent)] mt-0.5"></i>
            <div class="text-sm text-[var(--color-muted)]"><strong class="text-[var(--color-ink)]">Monitor audit logs</strong> — look for unusual sign-in patterns and repeated failures.</div>
        </div>
    </div>
</section>

</div>
@endsection

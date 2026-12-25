@extends('public.documentation.layout')

@section('title', 'Two-factor authentication setup — One System')
@section('description', 'How to enable and use TOTP-based two-factor authentication in One System.')

@section('content')
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <p class="os-eyebrow mb-3">How to use</p>
        <h1 class="text-4xl font-bold text-[var(--color-ink)] tracking-tight leading-tight mb-4">Two-factor authentication</h1>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed">Enable TOTP-based 2FA to add an extra layer of security to your One System accounts.</p>
    </div>
</section>

<nav class="os-card os-card-pad mb-12">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-3">On this page</h2>
    <ol class="space-y-1.5 text-sm">
        <li><a href="#overview" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">1. How 2FA works</a></li>
        <li><a href="#enable" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">2. Enabling 2FA</a></li>
        <li><a href="#login" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">3. Logging in with 2FA</a></li>
        <li><a href="#recovery" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">4. Backup codes</a></li>
        <li><a href="#api" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">5. Client applications</a></li>
    </ol>
</nav>

<section id="overview" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-4">1. How 2FA works</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">One System uses time-based one-time passwords (TOTP) for two-factor authentication. After entering your password, you provide a 6-digit code from your authenticator app.</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
        <div class="os-card p-5 text-center">
            <div class="os-icon-tile mx-auto mb-3"><i class="fas fa-lock"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1">Password</h3>
            <p class="text-xs text-[var(--color-muted)]">Something you know</p>
        </div>
        <div class="p-5 text-center">
            <i class="fas fa-plus text-[var(--color-faint)] text-xl mb-2"></i>
            <p class="text-xs text-[var(--color-faint)] font-semibold uppercase tracking-widest">Combined with</p>
        </div>
        <div class="os-card p-5 text-center">
            <div class="os-icon-tile mx-auto mb-3"><i class="fas fa-mobile-screen"></i></div>
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-1">TOTP code</h3>
            <p class="text-xs text-[var(--color-muted)]">Something you have</p>
        </div>
    </div>
    <p class="text-xs text-[var(--color-muted)] mt-4"><strong>Compatible apps:</strong> Google Authenticator, Authy, Microsoft Authenticator, 1Password.</p>
</section>

<section id="enable" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-4">2. Enabling 2FA</h2>
    <div class="space-y-0 mb-6">
        <div class="flex gap-4">
            <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold">1</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
            <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Open security settings</h3><p class="text-xs text-[var(--color-muted)]">Open your profile, go to the security settings and choose <strong>Enable 2FA</strong>.</p></div>
        </div>
        <div class="flex gap-4">
            <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold">2</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
            <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Scan the QR code</h3><p class="text-xs text-[var(--color-muted)]">Open your authenticator app and scan the displayed QR code. If you can't scan, use the manual secret key.</p></div>
        </div>
        <div class="flex gap-4">
            <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-ink)] text-white rounded-full flex items-center justify-center text-xs font-semibold">3</div><div class="w-px h-full bg-[var(--color-line)]"></div></div>
            <div class="pb-6"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Confirm</h3><p class="text-xs text-[var(--color-muted)]">Enter the 6-digit code from the app and your current password.</p></div>
        </div>
        <div class="flex gap-4">
            <div class="flex flex-col items-center"><div class="w-8 h-8 bg-[var(--color-accent)] text-white rounded-full flex items-center justify-center text-xs font-semibold">4</div></div>
            <div class="pb-4"><h3 class="text-sm font-semibold text-[var(--color-ink)]">Save the backup codes</h3><p class="text-xs text-[var(--color-muted)]">You get eight backup codes. They are your fallback if you lose your phone.</p></div>
        </div>
    </div>
    <div class="os-alert os-alert-warning">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <span><strong>Important:</strong> backup codes are shown only once. Store them in a safe place such as a password manager. You can create new ones in your profile at any time; the old ones then stop working.</span>
    </div>
</section>

<section id="login" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-4">3. Logging in with 2FA</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">When 2FA is enabled, the login flow adds an extra step:</p>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="os-card p-4">
            <div class="os-eyebrow mb-2">Step 1</div>
            <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">Enter credentials</p>
            <p class="text-xs text-[var(--color-muted)]">User name or email address, and password.</p>
        </div>
        <div class="os-card p-4 border-[var(--color-accent-line)] bg-[var(--color-accent-soft)]">
            <div class="os-eyebrow mb-2">Step 2</div>
            <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">2FA challenge</p>
            <p class="text-xs text-[var(--color-muted)]">Enter the 6-digit TOTP code.</p>
        </div>
        <div class="os-card p-4">
            <div class="os-eyebrow mb-2">Step 3</div>
            <p class="text-sm font-semibold text-[var(--color-ink)] mb-1">Access granted</p>
            <p class="text-xs text-[var(--color-muted)]">You are signed in.</p>
        </div>
    </div>
</section>

<section id="recovery" class="mb-12">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-4">4. Backup codes</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">Each backup code works once. If you have lost your phone:</p>
    <ol class="space-y-2 text-sm text-[var(--color-ink-2)] mb-4">
        <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-accent)]">1.</span> Sign in with your password as usual.</li>
        <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-accent)]">2.</span> Enter a backup code instead of the 6-digit code.</li>
        <li class="flex items-start gap-2"><span class="font-semibold text-[var(--color-accent)]">3.</span> In your profile, switch 2FA off and on again to set up the new phone.</li>
    </ol>
    <p class="text-sm text-[var(--color-muted)]">If you have lost the backup codes too, ask an administrator: <strong>Admin &rarr; Users &rarr; Reset 2FA</strong> switches it off for your account.</p>
</section>

<section id="api" class="border-t border-[var(--color-line)] pt-10">
    <h2 class="text-xl font-semibold text-[var(--color-ink)] mb-4">5. Client applications</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">Your application needs no code for 2FA. <code class="os-code-inline">GET /sso/login</code> shows One System's own sign-in pages, which ask for the code before the browser returns to you with a token.</p>
    <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
        <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i><span><code class="os-code-inline">POST /api/login</code> does not sign in accounts with 2FA. It answers <code class="os-code-inline">403</code> with <code class="os-code-inline">"two_factor_required": true</code> and the address to continue at in the browser.</span></li>
        <li class="flex items-start gap-2"><i class="fas fa-check text-[var(--color-accent)] mt-1 text-xs"></i><span><code class="os-code-inline">POST /api/sso/token</code> asks nobody for a code: the server that calls it vouches for the user. Every active client system can do this for every active user, so register only applications you trust, keep their secrets safe, and limit the endpoint to your servers with the IP whitelist.</span></li>
    </ul>
</section>
@endsection

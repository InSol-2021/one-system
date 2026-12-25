@extends('public.documentation.layout')

@section('title', 'Deployment guide — One System SSO')
@section('description', 'Run One System SSO on a Linux server with Docker.')

@section('content')
<div class="os-container !px-0 !max-w-none">

{{-- Hero --}}
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <p class="os-eyebrow mb-3">Advanced topics</p>
    <h1 class="text-4xl font-semibold text-[var(--color-ink)] tracking-tight leading-tight mb-4">Deployment guide</h1>
    <p class="text-lg text-[var(--color-muted)] leading-relaxed">Run One System on your own server with Docker. The complete guide, with backups and solutions to common problems, is <a href="https://github.com/InSol-2021/one-system/blob/master/DEPLOYMENT.md" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">DEPLOYMENT.md</a>.</p>
</section>

<section class="mb-12" id="requirements">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">What you need</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3">Server</h3>
            <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>Linux with Docker and its Compose plugin</span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>A domain name that points to the server</span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>2 GB of memory and 20 GB of disk space as a starting point</span></li>
            </ul>
        </div>
        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3">Services</h3>
            <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>A PostgreSQL database, and a user that owns it</span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>A mail server (SMTP) for password resets and address changes</span></li>
            </ul>
        </div>
    </div>
</section>

<section class="mb-12" id="settings">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">1. Settings</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">Copy <code class="os-code-inline">.env.example</code> to <code class="os-code-inline">.env</code>. It explains the settings. Put values that contain a blank, <code class="os-code-inline">#</code> or <code class="os-code-inline">$</code> in single quotes. Fill in at least these:</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head">
            <span>.env</span>
            <span>env</span>
        </div>
        <pre><code>APP_URL=https://sso.example.com
APP_KEY=              <span class="text-[#94a3b8]"># echo "base64:$(openssl rand -base64 32)"</span>
JWT_SECRET=           <span class="text-[#94a3b8]"># openssl rand -hex 48</span>
FORCE_HTTPS=true

DB_HOST=your_db_host
DB_DATABASE=one_system
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_password

<span class="text-[#94a3b8]"># Only if the database is on another server</span>
DB_SSLMODE=verify-full
DB_SSL_ROOT_CERT=/certs/ca.crt

<span class="text-[#94a3b8]"># Only for the included certificate from Let's Encrypt, see step 2</span>
DOMAIN=sso.example.com</code></pre>
    </div>
    <div class="os-alert os-alert-warning mb-6">
        <i class="fas fa-triangle-exclamation mt-0.5"></i>
        <div>Keep a copy of <code class="os-code-inline">APP_KEY</code> in a safe place, but not with the backups. Without it, nobody can read the two-factor secrets in the database.</div>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] mt-4"><code class="os-code-inline">verify-full</code> makes sure that One System talks to the right database server. It needs the certificate of the authority (CA) that signed the server's certificate: save it as <code class="os-code-inline">docker/certs/ca.crt</code>. Without that file, use <code class="os-code-inline">DB_SSLMODE=require</code>: the connection is then encrypted, but the server is not checked.</p>
</section>

<section class="mb-12" id="docker">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">2. Start</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">One container runs nginx, PHP, the queue worker and the scheduler. At every start it also updates the database tables.</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head">
            <span>terminal · with a certificate from Let's Encrypt</span>
            <span>bash</span>
        </div>
        <pre><code>docker compose -f docker-production.yml --profile https up -d --build</code></pre>
    </div>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head">
            <span>terminal · behind your own HTTPS proxy, on 127.0.0.1:8000</span>
            <span>bash</span>
        </div>
        <pre><code>docker compose -f docker-production.yml up -d --build</code></pre>
    </div>
    <div class="os-alert mb-6">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <div>
            <p class="mb-2"><strong>The first way</strong> needs a domain with an IPv4 address (A record) that leads to this server and no IPv6 address (AAAA record), and the free ports 80 and 443.</p>
            <p class="mb-2"><strong>Your own proxy</strong> has to send <code class="os-code-inline">X-Forwarded-For</code> with the visitor's address and <code class="os-code-inline">X-Forwarded-Proto</code>. If it runs on this server, leave <code class="os-code-inline">TRUSTED_PROXIES</code> empty.</p>
            <p>If it runs on another computer, name its address in <code class="os-code-inline">TRUSTED_PROXIES</code>, and set <code class="os-code-inline">HTTP_BIND</code> to an address of this server that only the proxy can reach. Never trust <code class="os-code-inline">*</code> or a whole network: everybody there could pretend to have another address.</p>
        </div>
    </div>
</section>

<section class="mb-12" id="administrator">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">3. First administrator</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">This creates the account <strong>admin</strong> and prints its random password once. It does nothing if there already is an administrator.</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head">
            <span>terminal</span>
            <span>bash</span>
        </div>
        <pre><code>docker compose -f docker-production.yml exec -u www one-system php artisan db:seed --force</code></pre>
    </div>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">Sign in, set your own email address and password, and switch on two-factor authentication.</p>
</section>

<section class="mb-12" id="check">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">4. Check</h2>
    <p class="text-sm text-[var(--color-ink-2)] mb-4">The security check looks for unsafe settings, published passwords, old secrets, and client servers that the IP whitelist would refuse. It changes nothing.</p>
    <div class="os-codeblock mb-6">
        <div class="os-codeblock-head">
            <span>terminal</span>
            <span>bash</span>
        </div>
        <pre><code>docker compose -f docker-production.yml exec -u www one-system php artisan cas:security-check</code></pre>
    </div>
</section>

<section class="border-t border-[var(--color-line)] pt-10" id="operation">
    <h2 class="text-xs font-semibold text-[var(--color-faint)] uppercase tracking-widest mb-4">In operation</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3">Monitoring</h3>
            <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span><code class="os-code-inline">/health</code> answers if the application runs</span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span><code class="os-code-inline">/health/database</code> answers if it also reaches the database. Let a monitoring service watch this address</span></li>
            </ul>
        </div>
        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3">Backups</h3>
            <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span><code class="os-code-inline">scripts/backup-database.sh</code> writes an encrypted copy of the database</span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>Run it every day, copy the files to another place, and test a restore from time to time</span></li>
            </ul>
        </div>
        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3">Updates</h3>
            <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>Read the <a href="{{ route('docs.changelog') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">changelog</a> and make a backup</span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span><code class="os-code-inline">git pull</code>, start again as in step 2, and repeat the check</span></li>
            </ul>
        </div>
        <div class="os-card os-card-pad">
            <h3 class="text-sm font-semibold text-[var(--color-ink)] mb-3">Security</h3>
            <ul class="space-y-2 text-sm text-[var(--color-ink-2)]">
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>Follow the <a href="{{ route('docs.security-guide') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)]">security guide</a></span></li>
                <li class="flex items-start gap-2.5"><i class="fas fa-check text-[var(--color-accent)] text-xs mt-1"></i><span>Limit token requests to your client servers with the IP whitelist</span></li>
            </ul>
        </div>
    </div>
</section>

</div>
@endsection

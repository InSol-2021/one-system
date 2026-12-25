@extends('public.documentation.layout')

@section('title', 'SDKs & packages — One System SSO')
@section('description', 'Official SDKs and client packages for integrating with the One System single sign-on service.')

@section('content')
<section class="border-b border-[var(--color-line)] pb-10 mb-12">
    <div class="">
        <p class="os-eyebrow mb-3">Technical reference</p>
        <h1 class="text-4xl font-semibold text-[var(--color-ink)] tracking-tight leading-tight mb-4">SDKs &amp; packages</h1>
        <p class="text-lg text-[var(--color-muted)] leading-relaxed">Official client libraries maintained by the One System team. Each SDK handles the SSO redirect, server-to-server token validation, and session management.</p>
    </div>
</section>

{{-- SDK grid --}}
<section class="mb-16">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-6">Official SDKs</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">

        {{-- Laravel --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-laravel"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Laravel client</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">insol-dev/central-authentication-server</p>
                </div>
                <span class="os-badge ml-auto">v1.0.5</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>composer require insol-dev/central-authentication-server</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Laravel 7–13</span>
                <span>&middot;</span>
                <span>PHP 7.3–8.x</span>
                <span>&middot;</span>
                <a href="{{ route('docs.laravel') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="https://packagist.org/packages/insol-dev/central-authentication-server" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View on Packagist &rarr;</a>
            </div>
        </div>

        {{-- Node.js --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-node-js"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Node.js SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">@cas-system/node-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>npm install @cas-system/node-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Node 18+</span>
                <span>&middot;</span>
                <span>Express</span>
                <span>&middot;</span>
                <a href="{{ route('docs.nodejs') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="/downloads/nodejs-cas-client.zip" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">Download .zip &darr;</a>
            </div>
        </div>

        {{-- Python --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-python"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Python SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">cas-system-client</p>
                </div>
                <span class="os-badge ml-auto">v2.0.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>pip install cas-system-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Python 3.9+</span>
                <span>&middot;</span>
                <span>Django / Flask</span>
                <span>&middot;</span>
                <a href="{{ route('docs.python') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="/downloads/python-cas-client.zip" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">Download .zip &darr;</a>
            </div>
        </div>

        {{-- .NET --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-microsoft"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">.NET client</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">CasSystem.Client</p>
                </div>
                <span class="os-badge ml-auto">v2.1.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>dotnet add package CasSystem.Client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>.NET 8 / .NET Framework 4.8</span>
                <span>&middot;</span>
                <span>ASP.NET MVC</span>
                <span>&middot;</span>
                <a href="{{ route('docs.dotnet') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="/downloads/dotnet-cas-client.zip" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">Download .zip &darr;</a>
            </div>
        </div>

        {{-- Java --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-java"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Java SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">io.github.insol-dev:cas-client</p>
                </div>
                <span class="os-badge ml-auto">v2.0.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>&lt;dependency&gt;
    &lt;groupId&gt;io.github.insol-dev&lt;/groupId&gt;
    &lt;artifactId&gt;cas-client&lt;/artifactId&gt;
    &lt;version&gt;2.0.0&lt;/version&gt;
&lt;/dependency&gt;</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Java 17+</span>
                <span>&middot;</span>
                <span>Spring Boot</span>
                <span>&middot;</span>
                <a href="{{ route('docs.java') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="/downloads/java-cas-client.zip" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">Download .zip &darr;</a>
            </div>
        </div>

        {{-- JavaScript --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-js"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">JavaScript SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">@cas-system/js-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>npm install @cas-system/js-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Browser / SPA</span>
                <span>&middot;</span>
                <a href="{{ route('docs.javascript') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="/downloads/javascript-cas-client.zip" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">Download .zip &darr;</a>
            </div>
        </div>

        {{-- Angular --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-angular"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Angular SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">@cas-system/angular-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.2</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>npm install @cas-system/angular-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Angular 18+</span>
                <span>&middot;</span>
                <span>Guard / interceptor / services</span>
                <span>&middot;</span>
                <a href="{{ route('docs.angular') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
            </div>
        </div>

        {{-- React --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-react"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">React SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">@cas-system/react-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.1</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>npm install @cas-system/react-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>React 18+</span>
                <span>&middot;</span>
                <span>Provider / hooks / components</span>
                <span>&middot;</span>
                <a href="{{ route('docs.react') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="https://www.npmjs.com/package/@cas-system/react-cas-client" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View on npm &rarr;</a>
            </div>
        </div>

        {{-- Next.js --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fas fa-n"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Next.js SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">@cas-system/nextjs-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.1</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>npm install @cas-system/nextjs-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Next.js 14+ (App Router)</span>
                <span>&middot;</span>
                <span>Middleware / handlers / hooks</span>
                <span>&middot;</span>
                <a href="{{ route('docs.nextjs') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="https://www.npmjs.com/package/@cas-system/nextjs-cas-client" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View on npm &rarr;</a>
            </div>
        </div>

        {{-- Vue --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-vuejs"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Vue SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">@cas-system/vue-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>npm install @cas-system/vue-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Vue 3.4+</span>
                <span>&middot;</span>
                <span>Plugin / composables / router guard</span>
                <span>&middot;</span>
                <a href="{{ route('docs.vue') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="https://www.npmjs.com/package/@cas-system/vue-cas-client" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View on npm &rarr;</a>
            </div>
        </div>

        {{-- Rust --}}
        <div class="os-card os-card-pad os-card-hover">
            <div class="flex items-center gap-3 mb-4">
                <div class="os-icon-tile os-icon-tile-ink"><i class="fab fa-rust"></i></div>
                <div>
                    <h3 class="text-sm font-semibold text-[var(--color-ink)]">Rust SDK</h3>
                    <p class="text-xs text-[var(--color-faint)] font-mono">rust-cas-client</p>
                </div>
                <span class="os-badge ml-auto">v1.0.0</span>
            </div>
            <div class="os-codeblock mb-3">
                <pre><code>cargo add rust-cas-client</code></pre>
            </div>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[var(--color-muted)]">
                <span>Rust 2021 edition</span>
                <span>&middot;</span>
                <span>Async (reqwest / tokio)</span>
                <span>&middot;</span>
                <a href="{{ route('docs.rust') }}" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View guide &rarr;</a>
                <span>&middot;</span>
                <a href="https://crates.io/crates/rust-cas-client" class="text-[var(--color-accent)] hover:text-[var(--color-accent-strong)] font-medium">View on crates.io &rarr;</a>
            </div>
        </div>
    </div>

    <div class="os-alert mt-5">
        <i class="fas fa-circle-info text-[var(--color-accent)] mt-0.5"></i>
        <span>The browser SDK only starts the redirect flow. Token validation requires the <code class="os-code-inline">client_secret</code> and must always run on your server &mdash; never embed the secret in client-side code.</span>
    </div>
</section>

{{-- Compatibility matrix --}}
<section class="border-t border-[var(--color-line)] pt-10">
    <h2 class="os-eyebrow text-[var(--color-muted)] mb-6">Compatibility matrix</h2>
    <div class="os-card overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-[var(--color-surface-2)] border-b border-[var(--color-line)]">
                <tr>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">SDK</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Min runtime</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">Package manager</th>
                    <th class="text-left px-5 py-3 font-semibold text-[var(--color-ink-2)]">One System server</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-line)]">
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Laravel</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">PHP 7.3 / Laravel 7</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">Composer</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Node.js</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Node 18</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">npm / yarn</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Python</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Python 3.9</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">pip</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">.NET</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">.NET 8</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">NuGet</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Java</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Java 17 / Spring Boot 2.7</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">Maven / Gradle</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">JavaScript</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">ES2020+</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">npm</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Angular</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Angular 18</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">npm</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">React</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">React 18.2</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">npm</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Next.js</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Next.js 14 / Node 18.17</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">npm</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Vue</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Vue 3.4</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">npm</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
                <tr>
                    <td class="px-5 py-3 font-medium text-[var(--color-ink)]">Rust</td>
                    <td class="px-5 py-3 text-[var(--color-ink-2)]">Rust 2021 edition</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">Cargo</td>
                    <td class="px-5 py-3 text-[var(--color-muted)]">v2.0+</td>
                </tr>
            </tbody>
        </table>
    </div>
</section>
@endsection

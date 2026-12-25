<div>
    <div class="mb-8">
        <p class="os-eyebrow mb-2">SSO</p>
        <h2 class="text-2xl font-semibold tracking-tight">Single sign-on</h2>
        <p class="mt-1.5 text-sm text-[var(--color-muted)]">
            How sign-ins to client systems work on this server. The values are part of the server configuration and can only be changed there.
        </p>
    </div>

    @if($allowsHttp)
        <div class="os-alert os-alert-warning mb-6">
            <i class="fa-solid fa-triangle-exclamation mt-0.5"></i>
            <span>Client systems without HTTPS are allowed. Once all of them use HTTPS, set <code class="os-code-inline">CAS_ALLOW_HTTP_CALLBACKS=false</code>.</span>
        </div>
    @endif

    <div class="os-card overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-[var(--color-line)] bg-[var(--color-surface-2)] text-xs text-[var(--color-muted)]">
                <tr>
                    <th scope="col" class="px-6 py-3 font-medium">Setting</th>
                    <th scope="col" class="px-6 py-3 font-medium">In force</th>
                    <th scope="col" class="px-6 py-3 font-medium">Set by</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[var(--color-line)]">
                @foreach($settings as $setting)
                    <tr>
                        <th scope="row" class="px-6 py-4 align-top font-normal">
                            <span class="font-medium text-[var(--color-ink)]">{{ $setting['name'] }}</span>
                            <span class="mt-0.5 block max-w-xl text-xs text-[var(--color-muted)]">{{ $setting['meaning'] }}</span>
                        </th>
                        <td class="px-6 py-4 align-top font-medium text-[var(--color-ink)]">{{ $setting['value'] }}</td>
                        <td class="px-6 py-4 align-top font-mono text-xs text-[var(--color-muted)]">{{ $setting['source'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="mt-6 text-sm text-[var(--color-muted)]">
        Limits for wrong passwords are on the <a href="{{ url('/admin/security-settings') }}" class="text-[var(--color-accent)] hover:underline">security settings</a> page.
    </p>
</div>

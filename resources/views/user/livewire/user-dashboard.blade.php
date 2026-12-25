<div class="min-h-screen bg-[var(--color-canvas)]">
    @if(session('success'))
        <div class="os-container pt-6">
            <div class="os-alert os-alert-success" role="alert">
                <x-icon name="shield" class="w-5 h-5 mt-0.5 flex-shrink-0" />
                <span class="font-medium">{{ session('success') }}</span>
            </div>
        </div>
    @endif

    {{-- Page header --}}
    <div class="border-b border-[var(--color-line)] bg-[var(--color-surface)]">
        <div class="os-container py-10">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <span class="os-eyebrow">SSO dashboard</span>
                    <h1 class="mt-3 text-3xl font-semibold tracking-tight text-[var(--color-ink)]">
                        Welcome back, {{ $user->first_name ?? 'User' }}
                    </h1>
                    <p class="mt-2 text-[15px] text-[var(--color-muted)]">
                        Your secure gateway to all connected applications.
                    </p>
                    <div class="mt-5 flex flex-wrap gap-2">
                        <span class="os-badge">
                            <x-icon name="shield" class="w-3.5 h-3.5" />
                            Secure access
                        </span>
                        <span class="os-badge">
                            <x-icon name="clock" class="w-3.5 h-3.5" />
                            One-click login
                        </span>
                    </div>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row">
                    <button wire:click="$refresh" wire:loading.attr="disabled"
                            class="os-btn os-btn-secondary group">
                        <div wire:loading.remove class="flex items-center gap-2">
                            <x-icon name="refresh" class="w-4 h-4 transition-transform duration-300 group-hover:rotate-180" />
                            Refresh
                        </div>
                        <div wire:loading class="flex items-center gap-2">
                            <div class="h-4 w-4 animate-spin rounded-full border-2 border-[var(--color-line-strong)] border-t-[var(--color-accent)]"></div>
                            Loading...
                        </div>
                    </button>

                    <a href="{{ route('user.profile.livewire') }}" class="os-btn os-btn-primary">
                        <x-icon name="settings" class="w-4 h-4" />
                        Profile
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="os-container py-10">

        {{-- Stat cards --}}
        <div class="grid grid-cols-1 gap-5 md:grid-cols-4">
            <div class="os-card os-card-pad">
                <div class="mb-4 flex items-center justify-between">
                    <span class="os-icon-tile">
                        <x-icon name="link" class="w-5 h-5" />
                    </span>
                    <span class="os-badge os-badge-accent">Active</span>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-[var(--color-ink)]">{{ $systems->whereNotNull('link')->count() }}</p>
                <p class="mt-1 text-sm font-medium text-[var(--color-ink-2)]">Connected systems</p>
                <p class="mt-1 text-xs text-[var(--color-faint)]">Active and ready to use</p>
            </div>

            <div class="os-card os-card-pad">
                <div class="mb-4 flex items-center justify-between">
                    <span class="os-icon-tile os-icon-tile-ink">
                        <x-icon name="desktop" class="w-5 h-5" />
                    </span>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-[var(--color-ink)]">{{ $systems->count() }}</p>
                <p class="mt-1 text-sm font-medium text-[var(--color-ink-2)]">Total available</p>
                <p class="mt-1 text-xs text-[var(--color-faint)]">Applications you can access</p>
            </div>

            <div class="os-card os-card-pad">
                <div class="mb-4 flex items-center justify-between">
                    <span class="os-icon-tile os-icon-tile-ink">
                        <x-icon name="shield" class="w-5 h-5" />
                    </span>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-[var(--color-ink)]">{{ $user->two_factor_enabled ? 'On' : 'Off' }}</p>
                <p class="mt-1 text-sm font-medium text-[var(--color-ink-2)]">Two-factor sign-in</p>
                <p class="mt-1 text-xs text-[var(--color-faint)]">
                    @if($user->two_factor_enabled)
                        A code protects your account
                    @else
                        <a href="{{ route('user.profile.livewire') }}" class="text-[var(--color-accent)] hover:underline">Set it up in your profile</a>
                    @endif
                </p>
            </div>

            <div class="os-card os-card-pad">
                <div class="mb-4 flex items-center justify-between">
                    <span class="os-icon-tile os-icon-tile-ink">
                        <x-icon name="clock" class="w-5 h-5" />
                    </span>
                </div>
                <p class="text-3xl font-semibold tracking-tight text-[var(--color-ink)]">{{ now()->format('H:i') }}</p>
                <p class="mt-1 text-sm font-medium text-[var(--color-ink-2)]">Last activity</p>
                <p class="mt-1 text-xs text-[var(--color-faint)]">{{ now()->format('M j, Y') }}</p>
            </div>
        </div>

            <div class="os-card mt-10 overflow-hidden">
                <div class="flex flex-col items-start justify-between gap-4 border-b border-[var(--color-line)] bg-[var(--color-surface-2)] px-6 py-5 sm:flex-row sm:items-center">
                    <div>
                        <h2 class="flex items-center gap-2.5 text-xl font-semibold tracking-tight text-[var(--color-ink)]">
                            <x-icon name="apps" class="w-5 h-5 text-[var(--color-accent)]" />
                            Your applications
                        </h2>
                        <p class="mt-1 text-sm text-[var(--color-muted)]">Click any application to access it instantly with single sign-on.</p>
                    </div>
                    <span class="os-badge">
                        {{ $systems->whereNotNull('link')->count() }} of {{ $systems->count() }} connected
                    </span>
                </div>

                <div class="p-6">
                    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2 xl:grid-cols-3">
                        @forelse($systems as ['client' => $client, 'link' => $link])
                            <div wire:key="system-{{ $client->id }}"
                                 class="os-card os-card-hover overflow-hidden">

                                <div class="p-5">
                                    <div class="mb-5 flex items-start justify-between gap-3">
                                        <div class="flex min-w-0 items-center gap-3.5">
                                            <span class="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-[var(--radius-md)] border text-base font-semibold {{ $link ? 'border-[var(--color-accent-line)] bg-[var(--color-accent)] text-white' : 'border-[var(--color-line)] bg-[var(--color-surface-2)] text-[var(--color-faint)]' }}">
                                                @if($link)
                                                    {{ strtoupper(substr($client->name, 0, 2)) }}
                                                @else
                                                    <x-icon name="desktop" class="w-5 h-5" />
                                                @endif
                                            </span>
                                            <div class="min-w-0">
                                                <h3 class="text-[15px] font-semibold tracking-tight text-[var(--color-ink)]">
                                                    {{ $client->name }}
                                                </h3>
                                                <p class="max-w-[180px] truncate text-sm text-[var(--color-muted)]">
                                                    {{ $client->description ?? 'Application system' }}
                                                </p>
                                            </div>
                                        </div>

                                        @if($link)
                                            <span class="os-badge os-badge-accent flex-shrink-0">
                                                <span class="inline-flex h-1.5 w-1.5 rounded-full bg-[var(--color-accent)]"></span>
                                                Live
                                            </span>
                                        @else
                                            <span class="os-badge flex-shrink-0">
                                                Not linked
                                            </span>
                                        @endif
                                    </div>

                                    <div class="space-y-3">
                                        @if($link)
                                            <button wire:click="loginToSystem({{ $client->id }})"
                                                    wire:loading.attr="disabled"
                                                    class="os-btn os-btn-primary os-btn-block">
                                                <div wire:loading.remove wire:target="loginToSystem({{ $client->id }})" class="flex items-center gap-2 whitespace-nowrap">
                                                    <x-icon name="login" class="w-4 h-4" />
                                                    <span>Launch application</span>
                                                </div>
                                                <div wire:loading wire:target="loginToSystem({{ $client->id }})" class="flex items-center gap-2">
                                                    <div class="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent"></div>
                                                    <span>Launching...</span>
                                                </div>
                                            </button>

                                            <div class="grid grid-cols-2 gap-2">
                                                <button wire:click="openEditModal({{ $client->id }})"
                                                        class="os-btn os-btn-secondary os-btn-block">
                                                    <x-icon name="settings" class="w-4 h-4" />
                                                    Settings
                                                </button>

                                                <button type="button"
                                                        wire:click="unlinkClientSystem({{ $client->id }})"
                                                        wire:confirm="Disconnect from {{ $client->name }}? You will need to link your credentials again to launch it."
                                                        wire:loading.attr="disabled"
                                                        wire:target="unlinkClientSystem({{ $client->id }})"
                                                        class="os-btn os-btn-secondary os-btn-block hover:text-[var(--color-danger)] hover:border-[var(--color-danger)]/40">
                                                    <x-icon name="times" class="w-3.5 h-3.5" />
                                                    Disconnect
                                                </button>
                                            </div>
                                        @else
                                            <button wire:click="openEditModal({{ $client->id }})"
                                                    class="os-btn os-btn-primary os-btn-block">
                                                <x-icon name="plus" class="w-4 h-4" />
                                                <span>Connect system</span>
                                            </button>
                                            <p class="mt-2 text-center text-xs text-[var(--color-faint)]">
                                                Setup required to access this application
                                            </p>
                                        @endif
                                    </div>
                                </div>

                                <div class="flex items-center justify-between border-t border-[var(--color-line)] bg-[var(--color-surface-2)] px-5 py-3">
                                    <div class="flex items-center gap-2 text-xs text-[var(--color-muted)]">
                                        <span class="font-medium text-[var(--color-ink-2)]">ID:</span>
                                        <span class="rounded border border-[var(--color-line)] bg-[var(--color-surface)] px-1.5 py-0.5 font-mono">{{ substr($client->client_id, 0, 8) }}</span>
                                    </div>
                                    <div class="text-xs text-[var(--color-faint)]">
                                        {{ $link?->last_used ? 'Last used ' . $link->last_used->diffForHumans() : 'Never used' }}
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="col-span-full os-card os-card-pad py-16 text-center">
                                <span class="os-icon-tile os-icon-tile-ink mx-auto mb-5 h-16 w-16">
                                    <x-icon name="desktop" class="w-7 h-7" />
                                </span>
                                <h3 class="text-xl font-semibold tracking-tight text-[var(--color-ink)]">No applications available</h3>
                                <p class="mx-auto mt-2 mb-6 max-w-md text-sm text-[var(--color-muted)]">
                                    It looks like no client systems have been configured yet. Contact your administrator to set up applications.
                                </p>
                                <button wire:click="$refresh" class="os-btn os-btn-primary">
                                    <x-icon name="refresh" class="w-4 h-4" />
                                    Refresh
                                </button>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

        {{-- Help panel --}}
        <div class="os-card os-card-pad mt-10 text-center">
            <span class="os-icon-tile mx-auto mb-4">
                <x-icon name="question" class="w-5 h-5" />
            </span>
            <h3 class="text-lg font-semibold tracking-tight text-[var(--color-ink)]">Need help?</h3>
            <p class="mx-auto mt-2 mb-6 max-w-md text-sm text-[var(--color-muted)]">
                Having trouble connecting to an application or need assistance with your account?
            </p>
            <div class="flex flex-wrap justify-center gap-3">
                <a href="{{ route('user.profile.livewire') }}" class="os-btn os-btn-secondary">
                    <x-icon name="user" class="w-4 h-4" />
                    Profile settings
                </a>
                <a href="/docs" class="os-btn os-btn-primary">
                    <x-icon name="book" class="w-4 h-4" />
                    Documentation
                </a>
            </div>
        </div>

        @include('user.livewire.partials.edit-credentials-modal')

    </div>
</div>

@push('scripts')
<script nonce="{{ Vite::cspNonce() }}">
    document.addEventListener('livewire:initialized', () => {
        Livewire.on('openInNewTab', ([url]) => {
            // Opened empty first, so that the application gets no handle on this page.
            const tab = window.open('', '_blank');

            if (! tab) {
                window.osToast('Your browser blocked the new tab. Please allow pop-ups for this site and try again.', 'error');

                return;
            }

            tab.opener = null;
            tab.location.replace(url);
        });

        Livewire.on('show-message', ({ message, type }) => window.osToast(message, type));
    });
</script>
@endpush

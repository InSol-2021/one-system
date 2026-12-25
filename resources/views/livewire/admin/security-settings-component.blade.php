<div class="relative">

    @if (session()->has('message'))
        <div class="os-alert os-alert-success mb-6">
            <svg class="w-5 h-5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
            </svg>
            <p class="text-sm font-medium">{{ session('message') }}</p>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="os-alert os-alert-danger mb-6">
            <svg class="w-5 h-5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L10 10.586l2.293-2.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
            </svg>
            <p class="text-sm font-medium">{{ session('error') }}</p>
        </div>
    @endif

    <div class="mb-8">
        <div class="os-eyebrow mb-2">Account security</div>
        <h2 class="text-2xl font-semibold tracking-tight text-[var(--color-ink)]">Security settings</h2>
        <p class="mt-1.5 text-sm text-[var(--color-muted)]">Configure sign-in protection, password recovery, two-factor authentication, and email settings.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
        <div class="lg:col-span-2 space-y-8">
            <div class="os-card">
                <div class="px-6 py-5 border-b border-[var(--color-line)]">
                    <h3 class="text-base font-semibold text-[var(--color-ink)] flex items-center gap-2.5">
                        <span class="os-icon-tile os-icon-tile-ink !h-9 !w-9 !text-base">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M18 8a6 6 0 01-7.743 5.743L10 14l-4 2 1-4a6 6 0 1111-4z" clip-rule="evenodd"></path>
                            </svg>
                        </span>
                        Sign-in and password recovery
                    </h3>
                    <p class="text-sm text-[var(--color-muted)] mt-1.5">Configure the lock after wrong passwords and the forgot password function</p>
                </div>

                <form wire:submit.prevent="saveSettings" class="p-6 space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="os-label" for="lockout-duration">Lockout duration (minutes)</label>
                            <input id="lockout-duration" type="number" wire:model="lockout_duration" min="5" max="1440"
                                   class="os-input">
                            <p class="text-xs text-[var(--color-muted)] mt-1.5">How long a user name stays locked after five wrong passwords (5-1440 minutes)</p>
                            @error('lockout_duration') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <label class="flex items-center gap-2.5 text-sm text-[var(--color-ink-2)]">
                        <input type="checkbox" wire:model="enable_forgot_password"
                               class="h-4 w-4 rounded border-[var(--color-line-strong)] text-[var(--color-accent)] focus:ring-[var(--color-accent)]">
                        Enable forgot password functionality
                    </label>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="os-label">Reset link expiry (minutes)</label>
                            <input type="number" wire:model="password_reset_expiry" min="15" max="1440"
                                   class="os-input">
                            <p class="text-xs text-[var(--color-muted)] mt-1.5">How long reset links remain valid (15-1440 minutes)</p>
                            @error('password_reset_expiry') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">Reset emails per hour</label>
                            <input type="number" wire:model="max_reset_attempts" min="1" max="10"
                                   class="os-input">
                            <p class="text-xs text-[var(--color-muted)] mt-1.5">How many reset emails one account can request within an hour</p>
                            @error('max_reset_attempts') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </form>
            </div>

            <div class="os-card">
                <div class="px-6 py-5 border-b border-[var(--color-line)]">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <h3 class="text-base font-semibold text-[var(--color-ink)] flex items-center gap-2.5">
                                <span class="os-icon-tile os-icon-tile-ink !h-9 !w-9 !text-base">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"></path>
                                        <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"></path>
                                    </svg>
                                </span>
                                Email configuration
                            </h3>
                            <p class="text-sm text-[var(--color-muted)] mt-1.5">The server for all messages: reset links, confirmations of new email addresses and warnings. Without a host, the mail settings from the .env file are used.</p>
                        </div>
                        <button wire:click="testEmailConfiguration" type="button"
                                wire:loading.attr="disabled" wire:target="testEmailConfiguration"
                                class="os-btn os-btn-ghost !px-3 !py-1.5 !text-sm text-[var(--color-accent)] disabled:opacity-50 disabled:cursor-not-allowed">
                            <span wire:loading.remove wire:target="testEmailConfiguration">Test configuration</span>
                            <span wire:loading wire:target="testEmailConfiguration" class="flex items-center">
                                <svg class="animate-spin -ml-1 mr-1.5 h-3 w-3" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                Testing...
                            </span>
                        </button>
                    </div>
                </div>

                <div class="p-6 space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="os-label">SMTP host</label>
                            <input type="text" wire:model="smtp_host" placeholder="smtp.gmail.com"
                                   class="os-input">
                            @error('smtp_host') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">SMTP port</label>
                            <input type="number" wire:model="smtp_port" placeholder="587"
                                   class="os-input">
                            @error('smtp_port') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">SMTP username</label>
                            <input type="text" wire:model="smtp_username" placeholder="your-email@gmail.com"
                                   class="os-input">
                            @error('smtp_username') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">SMTP password</label>
                            <input type="password" wire:model="smtp_password" placeholder="Leave blank to keep the stored password"
                                   autocomplete="new-password" class="os-input">
                            @error('smtp_password') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">Encryption</label>
                            <select wire:model="smtp_encryption" class="os-input">
                                <option value="tls">STARTTLS (usually port 587)</option>
                                <option value="ssl">TLS from the start (usually port 465)</option>
                            </select>
                            @error('smtp_encryption') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">From email</label>
                            <input type="email" wire:model="from_email" placeholder="noreply@yourcompany.com"
                                   class="os-input">
                            @error('from_email') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="os-label">From name</label>
                            <input type="text" wire:model="from_name" placeholder="CAS System"
                                   class="os-input">
                            @error('from_name') <span class="text-[var(--color-danger)] text-xs">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button wire:click="saveSettings" type="button"
                        wire:loading.attr="disabled" wire:target="saveSettings"
                        class="os-btn os-btn-primary disabled:opacity-50 disabled:cursor-not-allowed">
                    <span wire:loading.remove wire:target="saveSettings">Save security settings</span>
                    <span wire:loading wire:target="saveSettings" class="flex items-center">
                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Saving...
                    </span>
                </button>
            </div>
        </div>

        <div class="lg:col-span-1">
            @include('livewire.partials.two-factor')
        </div>
    </div>
</div>

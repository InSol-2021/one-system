{{-- Two-factor settings of the signed-in user, for components that use ManagesTwoFactor. --}}
@php($twoFactorEnabled = (bool) auth()->user()?->two_factor_enabled)

<div class="os-card os-card-pad space-y-6">
    <div class="flex items-start justify-between gap-4">
        <div class="flex items-start gap-3">
            <span class="os-icon-tile os-icon-tile-ink"><i class="fa-solid fa-shield-halved"></i></span>
            <div>
                <h3 class="text-base font-semibold text-[var(--color-ink)]">Two-factor authentication</h3>
                <p class="text-sm text-[var(--color-muted)]">Ask for a code from your phone when you sign in.</p>
            </div>
        </div>
        <span class="os-badge">
            <span class="h-1.5 w-1.5 rounded-full {{ $twoFactorEnabled ? 'bg-[var(--color-success)]' : 'bg-[var(--color-faint)]' }}"></span>{{ $twoFactorEnabled ? 'Enabled' : 'Disabled' }}
        </span>
    </div>

    @if ($backupCodes)
        <div class="os-alert os-alert-warning flex-col items-stretch gap-2">
            <h4 class="text-sm font-semibold">Your backup codes</h4>
            <p class="text-xs">Each code signs you in once if you lose your phone. Save them now: they will not be shown again.</p>
            <div class="grid grid-cols-2 gap-1 font-mono text-xs">
                @foreach ($backupCodes as $backupCode)
                    <div class="rounded-[var(--radius-xs)] border border-[var(--color-line)] bg-[var(--color-surface)] px-2 py-1 text-center text-[var(--color-ink-2)]">{{ $backupCode }}</div>
                @endforeach
            </div>
        </div>
    @endif

    @if (! $twoFactorEnabled && ! $twoFactorSecret)
        <button type="button" wire:click="setup2FA" wire:loading.attr="disabled" wire:target="setup2FA" class="os-btn os-btn-primary disabled:cursor-not-allowed disabled:opacity-50">
            <i class="fa-solid fa-plus"></i>
            Enable 2FA
        </button>
    @else
        <form wire:submit.prevent="{{ $twoFactorEnabled ? 'regenerateBackupCodes' : 'enable2FA' }}" class="space-y-4">
            @unless ($twoFactorEnabled)
                <ol class="list-inside list-decimal space-y-1 text-sm text-[var(--color-ink-2)]">
                    <li>Open Google Authenticator or a similar app on your phone.</li>
                    <li>Scan this image or type in the key below it.</li>
                    <li>Enter the 6-digit code that the app shows.</li>
                </ol>

                <div class="rounded-[var(--radius-md)] border border-dashed border-[var(--color-line-strong)] bg-[var(--color-surface)] p-6 text-center">
                    <img src="{{ $this->twoFactorQrCode }}" alt="QR code for your authenticator app" class="mx-auto mb-4">
                    <p class="break-all rounded-[var(--radius-xs)] bg-[var(--color-surface-2)] p-2 font-mono text-xs text-[var(--color-muted)]">{{ $twoFactorSecret }}</p>
                </div>

                <div>
                    <label class="os-label" for="two-factor-code">Verification code</label>
                    <input id="two-factor-code" type="text" wire:model="twoFactorCode" class="os-input text-center font-mono text-lg tracking-[0.3em]"
                           placeholder="000000" maxlength="6" inputmode="numeric" autocomplete="one-time-code">
                    @error('twoFactorCode') <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span> @enderror
                </div>
            @endunless

            <div>
                <label class="os-label" for="two-factor-password">Current password</label>
                <input id="two-factor-password" type="password" wire:model="passwordCheck" class="os-input" autocomplete="current-password">
                @error('passwordCheck') <span class="mt-1 block text-sm text-[var(--color-danger)]">{{ $message }}</span> @enderror
            </div>

            <div class="flex flex-wrap gap-3">
                @if ($twoFactorEnabled)
                    <button type="submit" wire:loading.attr="disabled" class="os-btn os-btn-secondary disabled:cursor-not-allowed disabled:opacity-50">New backup codes</button>
                    <button type="button" wire:click="disable2FA" wire:confirm="Turn off two-factor authentication? Your password alone will then be enough to sign in."
                            wire:loading.attr="disabled" class="os-btn os-btn-secondary text-[var(--color-danger)] disabled:cursor-not-allowed disabled:opacity-50">Disable 2FA</button>
                @else
                    <button type="submit" wire:loading.attr="disabled" class="os-btn os-btn-primary disabled:cursor-not-allowed disabled:opacity-50">Enable 2FA</button>
                    <button type="button" wire:click="cancel2FASetup" class="os-btn os-btn-secondary">Cancel</button>
                @endif
            </div>

            @unless ($twoFactorEnabled)
                <p class="text-xs text-[var(--color-muted)]">This signs you out on all other devices.</p>
            @endunless
        </form>
    @endif
</div>

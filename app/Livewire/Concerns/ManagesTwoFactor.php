<?php

namespace App\Livewire\Concerns;

use App\Services\AuthService;
use App\Services\TwoFactorService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * Two-factor settings of the signed-in user, for any page that offers them.
 */
trait ManagesTwoFactor
{
    use RequiresCurrentPassword;

    /** The secret being set up. An active secret is never loaded into a page. */
    #[Locked]
    public $twoFactorSecret = '';

    public $twoFactorCode = '';

    /** New backup codes, shown once right after they were created. */
    #[Locked]
    public $backupCodes = [];

    public function setup2FA(TwoFactorService $twoFactor): void
    {
        $this->cancel2FASetup();
        $this->backupCodes = [];
        $this->twoFactorSecret = $twoFactor->newSecret();
    }

    #[Computed]
    public function twoFactorQrCode(): string
    {
        return app(TwoFactorService::class)->qrCode(Auth::user(), $this->twoFactorSecret);
    }

    public function cancel2FASetup(): void
    {
        $this->reset('twoFactorSecret', 'twoFactorCode', 'passwordCheck');
        $this->resetErrorBag();
    }

    public function enable2FA(TwoFactorService $twoFactor): void
    {
        $this->validate(['twoFactorCode' => 'required|digits:6']);
        $password = $this->requireCurrentPassword(Auth::user());

        $codes = $twoFactor->enable(Auth::user(), $this->twoFactorSecret, $this->twoFactorCode);

        if ($codes === null) {
            $this->addError('twoFactorCode', 'That code is not valid. Wait for the next one in your app and try again.');

            return;
        }

        // Somebody who knows the password may have signed in without a code before.
        app(AuthService::class)->signOutOtherDevices(Auth::user(), $password);

        $this->cancel2FASetup();
        $this->backupCodes = $codes;
    }

    public function disable2FA(TwoFactorService $twoFactor): void
    {
        $this->requireCurrentPassword(Auth::user());
        $twoFactor->disable(Auth::user());
        $this->backupCodes = [];
    }

    public function regenerateBackupCodes(TwoFactorService $twoFactor): void
    {
        $this->requireCurrentPassword(Auth::user());
        $this->backupCodes = $twoFactor->newBackupCodes(Auth::user());
    }
}

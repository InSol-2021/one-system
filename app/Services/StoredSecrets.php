<?php

namespace App\Services;

use App\Models\SecuritySetting;
use App\Models\SsoToken;
use App\Models\UserClientLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Secrets that earlier versions stored in readable form. Nothing uses them any
 * more, but they stay in the database, and in its backups, until removed.
 */
class StoredSecrets
{
    /** @return array<string, int> How many of each kind there are; empty when there are none. */
    public function found(): array
    {
        return array_filter([
            'passwords of linked client accounts' => $this->clientPasswords()->count(),
            'readable sign-in tokens' => $this->readableTokens()->count(),
            'unencrypted SMTP password' => SecuritySetting::unencrypted()->count(),
            'QR code files that contain a two-factor secret' => count($this->qrCodeFiles()),
        ]);
    }

    /**
     * Accounts, links, the sign-in history and the mail settings stay.
     *
     * @return list<string> Files that could not be deleted.
     */
    public function remove(): array
    {
        DB::transaction(function () {
            $this->clientPasswords()->update(['encrypted_password' => null]);
            $this->readableTokens()->update([
                'token' => DB::raw("'sha256:' || encode(sha256(convert_to(token, 'UTF8')), 'hex')"),
            ]);
            SecuritySetting::unencrypted()->each(
                fn (SecuritySetting $setting) => SecuritySetting::updateSetting($setting->setting_key, $setting->setting_value)
            );
        });

        return array_values(array_filter($this->qrCodeFiles(), fn (string $file) => ! @unlink($file)));
    }

    private function clientPasswords(): Builder
    {
        return UserClientLink::whereNotNull('encrypted_password');
    }

    private function readableTokens(): Builder
    {
        return SsoToken::where('token', 'not like', 'sha256:%');
    }

    /** @return list<string> */
    private function qrCodeFiles(): array
    {
        return glob(public_path('assets/qr-codes/qr_2fa_*')) ?: [];
    }
}

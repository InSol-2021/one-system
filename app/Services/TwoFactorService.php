<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserSecurity;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Exceptions\Google2FAException;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-factor authentication for every account.
 *
 * The secret and the backup codes are stored encrypted in cas_user.users. Older
 * versions of the admin page saved backup codes in cas_user.user_security
 * instead, where sign-in never looked. Those codes are still accepted.
 */
class TwoFactorService
{
    private const BACKUP_CODE_COUNT = 8;

    public function __construct(private readonly Google2FA $google2fa)
    {
    }

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * The QR code for an authenticator app, as an image inside the page. It
     * contains the secret, so it is never written to disk or sent elsewhere.
     */
    public function qrCode(User $user, #[\SensitiveParameter] string $secret): string
    {
        $contents = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200), new SvgImageBackEnd()));

        return 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($contents));
    }

    /**
     * @return list<string>|null The backup codes, or null when the code is wrong.
     */
    public function enable(User $user, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): ?array
    {
        if (! $this->acceptTotp($user, $secret, $code)) {
            return null;
        }

        $user->update([
            'two_factor_secret' => $secret,
            'two_factor_enabled' => true,
        ]);
        $this->audit($user, '2fa_enabled', 'Two-factor authentication enabled');

        return $this->newBackupCodes($user);
    }

    public function disable(User $user): void
    {
        $user->update([
            'two_factor_secret' => null,
            'two_factor_enabled' => false,
            'two_factor_backup_codes' => null,
        ]);
        $this->forgetOldCopy($user);
        $this->audit($user, '2fa_disabled', 'Two-factor authentication disabled');
    }

    /**
     * Replace all backup codes. Show the result to the user now: the codes are
     * not displayed again.
     *
     * @return list<string>
     */
    public function newBackupCodes(User $user): array
    {
        $codes = array_map(
            fn () => strtoupper(bin2hex(random_bytes(4))),
            range(1, self::BACKUP_CODE_COUNT)
        );

        $user->update(['two_factor_backup_codes' => $codes]);
        $this->forgetOldCopy($user);
        $this->audit($user, '2fa_backup_codes_created', 'New two-factor backup codes created');

        return $codes;
    }

    /**
     * Check what the user typed at sign-in: a code from the authenticator app
     * or a backup code. Either works only once.
     */
    public function verify(User $user, #[\SensitiveParameter] string $code): bool
    {
        $code = strtoupper(preg_replace('/[\s-]+/', '', $code));

        return preg_match('/^\d{6}$/', $code)
            ? $this->acceptTotp($user, (string) $user->two_factor_secret, $code)
            : $this->acceptBackupCode($user, $code);
    }

    private function acceptTotp(User $user, #[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): bool
    {
        try {
            // With 0 as the "old timestamp" the library returns the time step
            // that matched instead of only true.
            $step = $this->google2fa->verifyKeyNewer($secret, $code, 0);
        } catch (Google2FAException $e) {
            report($e);

            return false;
        }

        // A code stays valid for about 90 seconds. add() succeeds once per time
        // step, so a code somebody else saw cannot be used again.
        return $step !== false && Cache::add("2fa-used:{$user->id}:{$step}", true, 300);
    }

    private function acceptBackupCode(User $user, #[\SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            // Locked, so that two requests cannot both spend the same code.
            $account = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $codes = array_merge(
                $account->two_factor_backup_codes ?? [],
                UserSecurity::where('user_id', $user->id)->first()?->two_factor_backup_codes ?? []
            );

            $match = collect($codes)->search(fn ($stored) => hash_equals((string) $stored, $code));

            if ($match === false) {
                return false;
            }

            unset($codes[$match]);
            $account->update(['two_factor_backup_codes' => array_values($codes)]);
            $this->forgetOldCopy($user);
            $this->audit($user, '2fa_backup_code_used', 'Signed in with a backup code, ' . count($codes) . ' left');

            return true;
        });
    }

    private function forgetOldCopy(User $user): void
    {
        UserSecurity::where('user_id', $user->id)->update([
            'two_factor_secret' => null,
            'two_factor_enabled' => false,
            'two_factor_backup_codes' => null,
        ]);
    }

    private function audit(User $user, string $action, string $description): void
    {
        AuditLog::record([
            'user_id' => $user->id,
            'event_type' => 'security_action',
            'action' => $action,
            'description' => $description,
            'success' => true,
        ]);
    }
}

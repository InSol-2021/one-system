<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\IpWhitelist;
use Carbon\CarbonInterval;
use Livewire\Component;

/**
 * Shows how single sign-on works on this server. The values come from the
 * environment, so a stolen administrator session cannot weaken them.
 */
class SsoSettingsComponent extends Component
{
    use AuthorizesAdmin;

    public function mount()
    {
        $this->authorizeAdmin();
    }

    public function render()
    {
        $rules = IpWhitelist::where('is_active', true)->count();
        $allowsHttp = (bool) config('app.allow_http_callbacks');

        return view('livewire.admin.sso-settings-component', [
            'allowsHttp' => $allowsHttp,
            'settings' => [
                [
                    'name' => 'Time to redeem a token',
                    'value' => $this->duration(config('jwt.redeem_ttl')),
                    'meaning' => 'After a sign-in, the client system has this long to exchange the token for the user\'s details. Each token works once.',
                    'source' => 'SSO_TOKEN_TTL',
                ],
                [
                    'name' => 'Session length for client systems',
                    'value' => $this->duration(config('jwt.ttl')),
                    'meaning' => 'Sent to the client system as expires_at. The client system itself ends its session.',
                    'source' => 'JWT_TTL',
                ],
                [
                    'name' => 'Addresses that may use the token endpoints',
                    'value' => $rules ? trans_choice('{1} 1 active rule|[2,*] :count active rules', $rules) : 'Any address',
                    'meaning' => 'A valid client ID and client secret are needed in any case.',
                    'source' => 'IP whitelist page',
                ],
                [
                    'name' => 'Client systems without HTTPS',
                    'value' => $allowsHttp ? 'Allowed' : 'Refused',
                    'meaning' => 'Without HTTPS, others on the network can read tokens and passwords.',
                    'source' => 'CAS_ALLOW_HTTP_CALLBACKS',
                ],
                [
                    'name' => 'Token signature',
                    'value' => 'HS256',
                    'meaning' => 'Only this server can create a valid token. It contains no personal data.',
                    'source' => 'JWT_SECRET',
                ],
                [
                    'name' => 'Token issuer',
                    'value' => config('app.url'),
                    'meaning' => 'The iss claim. The audience (aud) is the client ID of the client system.',
                    'source' => 'APP_URL',
                ],
            ],
        ]);
    }

    private function duration($seconds): string
    {
        return CarbonInterval::seconds((int) $seconds)->cascade()->forHumans();
    }
}

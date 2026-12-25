<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use App\Services\SsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait ResumesSso
{
    /** On to the application or the page the user wanted before signing in, otherwise to the dashboard. */
    protected function afterSignIn(User $user, Request $request): RedirectResponse
    {
        if ($application = $this->resumeSso($user, $request)) {
            return $application;
        }

        $dashboard = route($user->isAdmin() ? 'admin.dashboard' : 'user.dashboard');
        $page = $request->session()->pull('url.intended', $dashboard);

        // Somebody else would only see "Forbidden", and the audit log would report an attempt.
        $isForAdmins = Request::create($page)->is('admin', 'admin/*');

        return redirect()->to($isForAdmins && ! $user->isAdmin() ? $dashboard : $page);
    }

    /**
     * Continue to the client application that sent the user here. Returns null
     * when the user came directly.
     */
    private function resumeSso(User $user, Request $request): ?RedirectResponse
    {
        $clientId = $request->session()->pull('sso_client_id');

        if ($clientId === null) {
            return null;
        }

        $result = app(SsoService::class)->generateWebSsoToken($user, $clientId, $request);

        return $result['status'] === 'success'
            ? redirect()->away($result['redirect_url'])
            : redirect()->route('user.dashboard')->withErrors(['error' => 'SSO Error: ' . $result['message']]);
    }
}

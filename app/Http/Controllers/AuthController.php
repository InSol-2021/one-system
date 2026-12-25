<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\SsoException;
use App\Http\Controllers\Concerns\ResumesSso;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Services\AuthService;
use App\Services\SsoService;

class AuthController extends Controller
{
    use ResumesSso;

    private $authService;
    private $ssoService;

    public function __construct(AuthService $authService, SsoService $ssoService)
    {
        $this->authService = $authService;
        $this->ssoService = $ssoService;
    }

    public function showLogin()
    {
        if (Auth::check()) {
            return $this->redirectToDashboard();
        }

        return view('auth.login');
    }

    private function redirectToDashboard()
    {
        return redirect()->route(Auth::user()->isAdmin() ? 'admin.dashboard' : 'user.dashboard');
    }

    public function login(LoginRequest $request)
    {
        session()->forget(AuthService::PENDING_2FA);

        $result = $this->authService->login(
            $request->input('login'),
            $request->input('password'),
            $request,
            $request->boolean('remember')
        );

        if ($result['status'] === 'locked') {
            return $this->refuse(
                $request,
                423,
                "Too many failed sign-in attempts. Please try again in {$result['minutes']} minute(s).",
                ['remaining_minutes' => $result['minutes']]
            );
        }

        if ($result['status'] === 'throttled') {
            return $this->refuse(
                $request,
                429,
                "Too many sign-in attempts. Please try again in {$result['seconds']} seconds.",
                ['retry_after' => $result['seconds']]
            );
        }

        if ($result['status'] === '2fa_required') {
            return $this->wantsJson($request)
                ? response()->json([
                    'error' => 'This account needs a two-factor code. Continue in the browser.',
                    'two_factor_required' => true,
                    'two_factor_url' => route('auth.2fa'),
                ], 403)
                : redirect()->route('auth.2fa')->with('message', '2FA verification required');
        }

        if ($result['status'] === 'success') {
             $user = $result['user'];
             
             if ($this->wantsJson($request)) {
                return response()->json([
                    'success' => true,
                    'user' => [
                        'id' => $user->id,
                        'username' => $user->username,
                        'email' => $user->email,
                        'role' => $user->role,
                        'full_name' => $user->full_name,
                    ]
                ]);
            }

            return $this->afterSignIn($user, $request);
        }

        // One generic message for every credential failure (unknown user,
        // wrong password, inactive account) so accounts cannot be enumerated.
        return $this->wantsJson($request)
            ? response()->json(['error' => 'Invalid credentials'], 401)
            : $this->backToLogin($request, 'Invalid username or password.');
    }

    private function refuse(Request $request, int $status, string $message, array $details): JsonResponse|RedirectResponse
    {
        return $this->wantsJson($request)
            ? response()->json(['error' => $message] + $details, $status)
            : $this->backToLogin($request, $message);
    }

    private function backToLogin(Request $request, string $message): RedirectResponse
    {
        return redirect()->route('login')
            ->withErrors(['error' => $message])
            ->withInput($request->only('login', 'remember'));
    }

    private function wantsJson(Request $request): bool
    {
        return $request->expectsJson() || $request->is('api/*');
    }

    public function register(RegisterRequest $request)
    {
        // Validated fields only: role and status are never the visitor's choice.
        $data = $request->validated();
        $this->authService->register($data);

        // The same reply when the address is already known, see register().
        return response()->json([
            'success' => true,
            'pending_approval' => true,
            'message' => 'An administrator has to approve this account before it can be used.',
            'user' => [
                'username' => $data['username'],
                'email' => mb_strtolower($data['email']),
            ],
        ], 201);
    }

    /** Applications on other domains send people here. A mere link must not sign anybody out. */
    public function showLogout()
    {
        return Auth::check() ? view('auth.logout') : redirect()->route('login');
    }

    public function logout(Request $request)
    {
        $this->authService->logout($request);

        if ($this->wantsJson($request)) {
            return response()->json(['success' => true]);
        }

        return redirect('/auth/login')->with('message', 'You have been logged out successfully.');
    }

    public function user()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return response()->json([
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email
        ]);
    }

    /**
     * Generate SSO Token using Client Credentials (client_id + client_secret + username)
     */
    public function generateSSOToken(Request $request)
    {
        $request->validate([
            'client_id' => 'required|string|max:255',
            'client_secret' => 'required|string|max:255',
            'username' => 'required|string|max:255',
        ]);

        $result = $this->ssoService->generateToken($request->client_id, $request->client_secret, $request->username, $request);

        if ($result['status'] === 'error') {
            return response()->json(['error' => $result['message']], $result['code']);
        }

        return response()->json([
            'redirect_url' => $result['redirect_url'],
            'token' => $result['token']
        ]);
    }

    /**
     * Validate SSO Token using Client Credentials (client_id + client_secret)
     */
    public function validateSsoToken(Request $request)
    {
        $request->validate([
            'token' => 'required|string|max:4096',
            'client_id' => 'required|string|max:255',
            'client_secret' => 'required|string|max:255',
        ]);

        try {
            $result = $this->ssoService->validateToken($request->token, $request->client_id, $request->client_secret, $request);
            return response()->json($result);
        } catch (SsoException $e) {
            return response()->json(['error' => $e->getMessage()], $e->status);
        }
    }

    public function ssoLogin(Request $request)
    {
        $request->validate([
            'client_id' => 'required|string|max:255',
        ]);

        $clientId = $request->client_id;

        if ($user = Auth::user()) {
            $result = $this->ssoService->generateWebSsoToken($user, $clientId, $request);

            if ($result['status'] === 'success') {
                return redirect($result['redirect_url']);
            }

            return $this->redirectToDashboard()->withErrors(['error' => $result['message']]);
        }

        session(['sso_client_id' => $clientId]);
        return redirect()->route('login');
    }
}

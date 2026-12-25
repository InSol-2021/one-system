<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\ClientLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The dashboard page and its JSON API, for the signed-in user. The page itself
 * is the Livewire component UserDashboard.
 */
class UserDashboardController extends Controller
{
    public function __construct(private readonly ClientLinkService $links)
    {
    }

    public function index()
    {
        return view('user.dashboard');
    }

    /**
     * Get user's dashboard with available client systems and their links
     */
    public function dashboard(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'success' => true,
            'user' => $user->only(['id', 'username', 'email', 'role']),
            'client_systems' => $this->links->systemsFor($user)->map(fn (array $system) => [
                'client_system' => $system['client']->only(['id', 'name', 'callback_url', 'created_at']),
                'is_linked' => $system['link'] !== null,
                'linked_username' => $system['link']?->linked_username,
                'last_login' => $system['link']?->last_used,
                'show_in_dashboard' => true,
            ]),
        ]);
    }

    /**
     * Link the user to an account in a client system. Any name but the user's
     * own needs the password of that account.
     */
    public function linkClientSystem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_system_id' => 'required|integer',
            'linked_username' => 'required|string|max:255',
            'password' => 'nullable|string|max:255',
        ]);

        $this->links->link(Auth::user(), (int) $data['client_system_id'], $data['linked_username'], $data['password'] ?? '');

        return response()->json([
            'success' => true,
            'message' => 'Successfully linked to client system',
        ]);
    }

    /**
     * Login to a linked client system
     */
    public function loginToClientSystem(Request $request, int $clientSystemId): JsonResponse
    {
        return response()->json([
            'success' => true,
            'redirect_url' => $this->links->signInUrl(Auth::user(), $clientSystemId, $request),
        ]);
    }

    /**
     * Unlink user from a client system
     */
    public function unlinkClientSystem(int $clientSystemId): JsonResponse
    {
        abort_unless($this->links->unlink(Auth::user(), $clientSystemId), 404, 'No link found to remove');

        return response()->json([
            'success' => true,
            'message' => 'Successfully unlinked from client system',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClientSystem;
use App\Models\SsoToken;
use App\Rules\CallbackUrlPolicy;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * JSON API for client systems. The routes admit active administrators only.
 */
class ClientSystemController extends Controller
{
    public function index(): JsonResponse
    {
        $lastAccessed = SsoToken::query()
            ->groupBy('client_system_id')
            ->selectRaw('client_system_id, MAX(created_at) AS last_accessed')
            ->pluck('last_accessed', 'client_system_id');

        return response()->json([
            'success' => true,
            'client_systems' => ClientSystem::orderByDesc('created_at')->get()->map(
                fn (ClientSystem $client) => $this->present($client) + [
                    'last_accessed' => $lastAccessed[$client->id] ?? null,
                    'security_status' => [
                        'credentials_shown' => (bool) $client->credentials_shown,
                        'credentials_viewed_at' => $client->credentials_viewed_at,
                        'credentials_regenerated_at' => $client->credentials_regenerated_at,
                        'can_view_credentials' => ! $client->credentials_shown,
                    ],
                ]
            ),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', $this->nameNotTaken()],
            'description' => ['nullable', 'string', 'max:500'],
            'callback_url' => ['required', 'url', new CallbackUrlPolicy()],
        ]);

        $secret = ClientSystem::newSecret();
        $client = ClientSystem::create($data + [
            'client_secret' => $secret,
            'client_id' => 'client_' . bin2hex(random_bytes(8)),
            'allowed_scopes' => ['read', 'write'],
            'is_active' => true,
            'credentials_viewed' => false,
            'credentials_shown' => false,
            'server_config' => [],
        ]);

        $client->audit('client_system_created', 'create_client_system', "Created client system: {$client->name}", [
            'callback_url' => $client->callback_url,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Client system created successfully',
            'client_system' => $this->present($client),
            'sensitive_credentials' => [
                'client_secret' => $secret,
                'show_once' => true,
                'warning' => 'These credentials will only be shown once. Copy them now!',
            ],
        ], 201);
    }

    /**
     * Mark credentials as viewed (security measure)
     */
    public function markCredentialsViewed(int $id): JsonResponse
    {
        $client = $this->find($id);
        $client->update([
            'credentials_shown' => true,
            'credentials_viewed' => true,
            'credentials_viewed_at' => now(),
            'credentials_viewed_by' => Auth::id(),
        ]);

        $client->audit('security_event', 'credentials_viewed', 'Client system credentials marked as viewed');

        return response()->json([
            'success' => true,
            'message' => 'Credentials marked as viewed',
        ]);
    }

    /**
     * Regenerate client credentials (emergency use only)
     */
    public function regenerateCredentials(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'confirm_regeneration' => 'required|boolean|accepted',
            'reason' => 'required|string|max:500',
        ]);

        $client = $this->find($id);
        $secret = $client->renewSecret();

        $client->audit('critical_security_event', 'credentials_regenerated', "Client system credentials regenerated: {$client->name}", [
            'reason' => $data['reason'],
            'all_tokens_invalidated' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Credentials regenerated successfully',
            'warning' => 'All existing SSO tokens have been invalidated',
            'client_system' => $this->present($client),
            'sensitive_credentials' => [
                'client_secret' => $secret,
                'show_once' => true,
                'warning' => 'These new credentials will only be shown once. Copy them now!',
            ],
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255', $this->nameNotTaken($id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'callback_url' => ['sometimes', 'required', 'url', new CallbackUrlPolicy()],
            'status' => ['sometimes', 'required', 'in:active,inactive'],
        ]);

        if (isset($data['status'])) {
            $data['is_active'] = $data['status'] === 'active';
        }

        $client = $this->find($id);
        $client->fill($data);
        $changes = $client->getDirty();
        $client->save();

        $client->audit('client_system_updated', 'update_client_system', "Updated client system: {$client->name}", $changes);

        return response()->json($this->present($client));
    }

    public function destroy(int $id): Response
    {
        $client = $this->find($id);

        DB::transaction(function () use ($client) {
            // Before deleting: the entry refers to the client, and keeps its
            // name in the details when the reference is cleared.
            $client->audit('client_system_deleted', 'delete_client_system', "Deleted client system: {$client->name} ({$client->client_id})", [
                'callback_url' => $client->callback_url,
                'was_active' => $client->is_active,
            ]);

            $client->delete();
        });

        return response()->noContent();
    }

    private function find(int $id): ClientSystem
    {
        return ClientSystem::find($id) ?? abort(404, 'Client system not found');
    }

    private function nameNotTaken(?int $exceptId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($exceptId) {
            if (is_string($value) && ClientSystem::nameIsTaken($value, $exceptId)) {
                $fail('A client system with this name already exists.');
            }
        };
    }

    private function present(ClientSystem $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'description' => $client->description,
            'callback_url' => $client->callback_url,
            'client_id' => $client->client_id,
            'status' => $client->is_active ? 'active' : 'inactive',
            'created_at' => $client->created_at,
        ];
    }
}

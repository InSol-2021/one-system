<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IpWhitelist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * JSON API for the IP rules. The routes admit active administrators only, and
 * the model writes the audit entries.
 */
class IpWhitelistController extends Controller
{
    public function list(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'ip_whitelist' => IpWhitelist::with('createdBy:id,username')->orderByDesc('created_at')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, ['required', 'ip'], $request->input('ip_address'));

        $entry = IpWhitelist::create($data + [
            'subnet_mask' => 'full',
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        return response()->json(['success' => true, 'entry' => $entry], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $entry = $this->find($id);
        $data = $this->validated($request, ['sometimes', 'required', 'ip'], $request->input('ip_address', $entry->ip_address));

        // The mask was entered for the old address.
        if (isset($data['ip_address']) && $data['ip_address'] !== $entry->ip_address) {
            $data += ['subnet_mask' => 'full'];
        }

        $entry->update($data + ['updated_by' => Auth::id()]);

        return response()->json(['success' => true, 'entry' => $entry]);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->find($id)->delete();

        return response()->json([
            'success' => true,
            'message' => 'IP whitelist entry deleted successfully',
        ]);
    }

    private function validated(Request $request, array $addressRules, mixed $address): array
    {
        $data = $request->validate([
            'ip_address' => $addressRules,
            'subnet_mask' => IpWhitelist::maskRules(is_string($address) ? $address : null),
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', 'in:active,inactive'],
        ]);

        if (array_key_exists('subnet_mask', $data)) {
            $data['subnet_mask'] ??= 'full';
        }

        if (isset($data['status'])) {
            $data['is_active'] = $data['status'] === 'active';
        }

        return $data;
    }

    private function find(int $id): IpWhitelist
    {
        return IpWhitelist::find($id) ?? abort(404, 'IP whitelist entry not found');
    }
}

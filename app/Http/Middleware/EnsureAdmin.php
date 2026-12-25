<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdmin
{
    /** Let only signed-in admins through. Everybody else gets a 403. */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user?->isAdmin()) {
            $this->record($user, $request);
            abort(403);
        }

        return $next($request);
    }

    private function record(?User $user, Request $request): void
    {
        if ($user) {
            AuditLog::recordOnce("admin access refused {$user->id}", [
                'user_id' => $user->id,
                'event_type' => 'security_violation',
                'action' => 'admin_access_refused',
                'description' => "{$user->username} tried to use a function for administrators",
                'details' => ['address' => $request->path()],
                'success' => false,
            ]);
        }
    }
}

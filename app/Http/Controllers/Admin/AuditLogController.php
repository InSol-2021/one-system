<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * JSON API for the audit log. The routes admit active administrators only.
 */
class AuditLogController extends Controller
{
    private const FILTERS = [
        'event_type' => ['nullable', 'string', 'max:255'],
        'user_id' => ['nullable', 'integer'],
        'date_from' => ['nullable', 'date'],
        'date_to' => ['nullable', 'date'],
        'search' => ['nullable', 'string', 'max:255'],
    ];

    public function index(Request $request): JsonResponse
    {
        $input = $request->validate(self::FILTERS + ['per_page' => ['nullable', 'integer', 'min:1', 'max:200']]);

        $logs = $this->filtered($input)->paginate($input['per_page'] ?? 50);

        return response()->json([
            'success' => true,
            'logs' => $logs->getCollection()->map($this->present(...)),
            'pagination' => [
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'total_pages' => $logs->lastPage(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $log = AuditLog::with('user')->find($id) ?? abort(404, 'Audit log not found');

        return response()->json([
            'success' => true,
            'log' => $this->present($log) + ['email' => $log->user?->email],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $input = $request->validate(self::FILTERS);
        $logs = $this->filtered($input);

        AuditLog::record([
            'user_id' => Auth::id(),
            'event_type' => 'audit_logs_exported',
            'action' => 'export_audit_logs',
            'description' => 'Audit logs exported',
            'details' => ['exported_count' => $logs->count(), 'filters' => array_filter($input)],
            'success' => true,
        ]);

        return response()->streamDownload(function () use ($logs) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID', 'Event Type', 'Description', 'Username', 'IP Address', 'User Agent', 'Created At'], escape: '');

            // By id: new entries during the export must not shift the pages.
            foreach ($logs->lazyByIdDesc(500) as $log) {
                fputcsv($file, array_map($this->withoutFormula(...), [
                    $log->id,
                    $log->event_type,
                    $log->description,
                    $log->user?->username ?? 'N/A',
                    $log->ip_address,
                    $log->user_agent,
                    $log->created_at,
                ]), escape: '');
            }
        }, 'audit_logs_' . date('Y-m-d_H-i-s') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function stats(): JsonResponse
    {
        $lastMonth = AuditLog::where((new AuditLog())->qualifyColumn('created_at'), '>=', now()->subDays(30));

        return response()->json([
            'success' => true,
            'stats' => [
                'total_events' => AuditLog::count(),
                'today_events' => AuditLog::where('created_at', '>=', today())->count(),
                'week_events' => AuditLog::where('created_at', '>=', now()->subWeek())->count(),
                'top_events' => $lastMonth->clone()
                    ->toBase()
                    ->selectRaw('event_type, COUNT(*) AS count')
                    ->groupBy('event_type')
                    ->orderByDesc('count')
                    ->limit(10)
                    ->get(),
                'top_users' => $lastMonth->clone()
                    ->toBase()
                    ->join('cas_user.users AS u', 'u.id', '=', 'user_id')
                    ->selectRaw('u.username, COUNT(*) AS count')
                    ->groupBy('u.username')
                    ->orderByDesc('count')
                    ->limit(10)
                    ->get(),
                'recent_activity' => AuditLog::with('user')->orderByDesc('id')->limit(10)->get()->map(
                    fn (AuditLog $log) => $log->only(['event_type', 'description', 'created_at']) + ['username' => $log->user?->username]
                ),
            ],
        ]);
    }

    private function filtered(array $input): Builder
    {
        return AuditLog::with('user')
            ->when($input['event_type'] ?? null, fn ($query, $type) => $query->where('event_type', $type))
            ->when($input['user_id'] ?? null, fn ($query, $id) => $query->where('user_id', $id))
            ->when($input['date_from'] ?? null, fn ($query, $date) => $query->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
            ->when($input['date_to'] ?? null, fn ($query, $date) => $query->where('created_at', '<=', Carbon::parse($date)->endOfDay()))
            ->when($input['search'] ?? null, function ($query, $search) {
                // "%" and "_" are ordinary characters in a search.
                $like = '%' . addcslashes($search, '%_\\') . '%';

                $query->where(fn ($query) => $query
                    ->where('description', 'ILIKE', $like)
                    ->orWhere('ip_address', 'ILIKE', $like)
                    ->orWhereHas('user', fn ($user) => $user->where('username', 'ILIKE', $like)));
            })
            ->orderByDesc('id');
    }

    private function present(AuditLog $log): array
    {
        return $log->withoutRelations()->toArray() + ['username' => $log->user?->username];
    }

    /**
     * Spreadsheets run a cell that starts like a formula. Several columns
     * contain what visitors typed, so there an apostrophe goes first. The same
     * after a semicolon, tab or new line: depending on the country and the
     * program, a new cell starts there.
     */
    private function withoutFormula(mixed $value): string
    {
        return preg_replace('/(^|[;\t\r\n])([\s"]*)(?=[=+\-@])/', "$1$2'", (string) $value);
    }
}

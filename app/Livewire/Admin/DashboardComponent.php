<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use App\Models\User;
use App\Models\ClientSystem;
use App\Models\AuditLog;
use App\Models\IpWhitelist;
use App\Livewire\Concerns\AuthorizesAdmin;
use Carbon\Carbon;

class DashboardComponent extends Component
{
    use AuthorizesAdmin;

    public $selectedPeriod = '7days';

    public function mount()
    {
        $this->authorizeAdmin();
    }

    public function render()
    {
        $stats = $this->getSystemStats();

        $activityData = $this->getActivityData();

        $recentActivity = $this->getRecentActivity();

        return view('livewire.admin.dashboard-component', [
            'stats' => $stats,
            'activityData' => $activityData,
            'recentActivity' => $recentActivity
        ]);
    }

    private function getSystemStats()
    {
        try {
            $totalUsers = User::count();
            $adminUsers = User::where('role', 'admin')->count();
            $regularUsers = User::where('role', 'user')->count();

            $totalClientSystems = ClientSystem::count();
            $activeClientSystems = ClientSystem::where('is_active', true)->count();

            $totalLogins24h = AuditLog::where('event_type', 'login')
                ->where('created_at', '>=', now()->subDay())
                ->count();

            $successfulLogins24h = AuditLog::where('event_type', 'login')
                ->where('success', true)
                ->where('created_at', '>=', now()->subDay())
                ->count();

            $failedLogins24h = AuditLog::where('event_type', 'login')
                ->where('success', false)
                ->where('created_at', '>=', now()->subDay())
                ->count();

            $ssoTokens24h = AuditLog::where('event_type', 'sso_token_generated')
                ->where('created_at', '>=', now()->subDay())
                ->count();

            $ipWhitelistEntries = IpWhitelist::count();

            return [
                'users' => [
                    'total' => $totalUsers,
                    'admin' => $adminUsers,
                    'regular' => $regularUsers,
                ],
                'client_systems' => [
                    'total' => $totalClientSystems,
                    'active' => $activeClientSystems,
                    'inactive' => $totalClientSystems - $activeClientSystems,
                ],
                'authentication' => [
                    'total_logins_24h' => $totalLogins24h,
                    'successful_logins_24h' => $successfulLogins24h,
                    'failed_logins_24h' => $failedLogins24h,
                    'success_rate' => $totalLogins24h > 0 ? round(($successfulLogins24h / $totalLogins24h) * 100, 1) : 0,
                ],
                'sso' => [
                    'tokens_24h' => $ssoTokens24h,
                ],
                'security' => [
                    'ip_whitelist_entries' => $ipWhitelistEntries,
                ]
            ];
        } catch (\Exception $e) {
            report($e);

            return [
                'users' => ['total' => 0, 'admin' => 0, 'regular' => 0],
                'client_systems' => ['total' => 0, 'active' => 0, 'inactive' => 0],
                'authentication' => ['total_logins_24h' => 0, 'successful_logins_24h' => 0, 'failed_logins_24h' => 0, 'success_rate' => 0],
                'sso' => ['tokens_24h' => 0],
                'security' => ['ip_whitelist_entries' => 0]
            ];
        }
    }

    public const PERIODS = ['7days' => 7, '30days' => 30];

    public function periodDays(): int
    {
        return self::PERIODS[$this->selectedPeriod] ?? 7;
    }

    private function getActivityData()
    {
        try {
            $days = $this->periodDays();
            $from = now()->subDays($days - 1)->startOfDay();

            // One grouped query instead of two queries per day.
            $counts = AuditLog::query()
                ->whereIn('event_type', ['login', 'sso_token_generated'])
                ->where('created_at', '>=', $from)
                ->selectRaw('DATE(created_at) as day, event_type, success, COUNT(*) as total')
                ->groupBy('day', 'event_type', 'success')
                ->get();

            $activityData = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $date = now()->subDays($i);
                $dateStr = $date->format('Y-m-d');
                $forDay = $counts->filter(fn ($row) => substr((string) $row->day, 0, 10) === $dateStr);
                $logins = $forDay->where('event_type', 'login');

                $activityData[] = [
                    'date' => $dateStr,
                    'label' => $date->format('M d'),
                    'logins' => (int) $logins->sum('total'),
                    'failed_logins' => (int) $logins->filter(fn ($row) => ! $row->success)->sum('total'),
                    'sso_tokens' => (int) $forDay->where('event_type', 'sso_token_generated')->sum('total'),
                ];
            }

            return $activityData;
        } catch (\Exception $e) {
            report($e);

            return [];
        }
    }

    private function getRecentActivity()
    {
        try {
            return AuditLog::with(['user:id,username', 'clientSystem:id,name'])
                ->orderBy('created_at', 'desc')
                ->limit(10)
                ->get()
                ->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'event_type' => $log->event_type,
                        'action' => $log->action,
                        'description' => $log->description,
                        'success' => $log->success,
                        'ip_address' => $log->ip_address,
                        'created_at' => $log->created_at,
                        'username' => $log->user?->username
                            ?? ($log->user_id ? 'Deleted user #' . $log->user_id : 'System'),
                        'client_system_name' => self::clientLabel($log),
                    ];
                });
        } catch (\Exception $e) {
            report($e);

            return collect([]);
        }
    }

    /**
     * Client name for an audit row, preserved after the client is deleted:
     * live name, else the name captured in the event details, else the
     * immutable client_id / numeric id.
     */
    public static function clientLabel(AuditLog $log): ?string
    {
        if ($log->clientSystem) {
            return $log->clientSystem->name;
        }

        $details = is_array($log->details) ? $log->details : [];
        $name = $details['client_name'] ?? $details['name'] ?? null;
        $clientId = $details['client_id'] ?? null;

        if ($name) {
            return $name . ($clientId ? " ({$clientId})" : '') . ' — deleted';
        }

        if ($clientId) {
            return $clientId . ' — deleted';
        }

        return $log->client_system_id ? 'Deleted client #' . $log->client_system_id : null;
    }

    public function updatedSelectedPeriod($value)
    {
        // Only accept known ranges; anything else falls back to 7 days.
        if (! array_key_exists($value, self::PERIODS)) {
            $this->selectedPeriod = '7days';
        }
    }
}
<?php

namespace App\Models;

use App\Models\Concerns\ExpiresByAge;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AuditLog extends Model
{
    use ExpiresByAge, HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'cas_audit.audit_logs';

    protected $fillable = [
        'user_id',
        'client_system_id',
        'event_type',
        'action',
        'description',
        'details',
        'success',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'success' => 'boolean',
        'details' => 'array',
    ];

    /**
     * Guarantee the NOT NULL columns are always populated so an audit write
     * can never turn a normal request (e.g. a failed login) into a 500.
     */
    protected static function booted(): void
    {
        static::creating(function (AuditLog $log) {
            if (blank($log->action)) {
                $log->action = $log->event_type ?: 'event';
            }
            if (blank($log->event_type)) {
                $log->event_type = $log->action;
            }
            if (blank($log->description)) {
                $log->description = ucfirst(str_replace('_', ' ', $log->action));
            }
            // The sender chooses this text and could fill the log with it.
            if ($log->user_agent !== null) {
                $log->user_agent = mb_substr($log->user_agent, 0, 500);
            }
        });
    }

    /**
     * Write an audit entry without ever letting a logging failure break the
     * calling request. Returns null when the write fails. The address and
     * browser of the current request are added unless given.
     */
    public static function record(array $attributes): ?self
    {
        try {
            // Inside the transaction of a caller this sets a savepoint. Without
            // it, PostgreSQL would undo everything the caller did as well.
            return DB::transaction(fn () => static::create($attributes + [
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Audit log write failed', [
                'action' => $attributes['action'] ?? $attributes['event_type'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * The same for what strangers can repeat as often as they like: one entry in
     * ten minutes for each key, so that nobody can fill the log.
     */
    public static function recordOnce(string $key, array $attributes): void
    {
        if (Cache::add('audited:' . sha1($key), true, 600)) {
            self::record($attributes);
        }
    }

    /**
     * User relationship
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Client system relationship
     */
    public function clientSystem()
    {
        return $this->belongsTo(ClientSystem::class, 'client_system_id');
    }

    /**
     * Scope for successful events
     */
    public function scopeSuccessful($query)
    {
        return $query->where('success', true);
    }

    /**
     * Scope for failed events
     */
    public function scopeFailed($query)
    {
        return $query->where('success', false);
    }

    /**
     * Scope for specific event type
     */
    public function scopeEventType($query, $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    /**
     * Scope for recent events
     */
    public function scopeRecent($query, $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }

    protected static function retentionDays(): ?int
    {
        return config('retention.audit_logs');
    }
}

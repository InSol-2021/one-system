<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * An address or network that may use the SSO endpoints for client servers.
 */
class IpWhitelist extends Model
{
    /**
     * The table associated with the model.
     */
    protected $table = 'cas_admin.ip_whitelist';

    protected $fillable = [
        'ip_address',
        'subnet_mask',
        'description',
        'is_active',
        'created_by',
        'updated_by',
        'expires_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Recorded here, so that no way of changing the list can forget it.
        static::created(fn (self $rule) => $rule->audit('add_ip_whitelist', 'Added IP to whitelist'));
        static::updated(fn (self $rule) => $rule->audit('update_ip_whitelist', 'Updated IP whitelist entry'));
        static::deleted(fn (self $rule) => $rule->audit('delete_ip_whitelist', 'Removed IP from whitelist'));
    }

    /**
     * Whether an address may use the SSO endpoints. Without an active entry the
     * list is not in use, and everybody may. An expired entry still counts as
     * active: the list must not open for all addresses on the day it expires.
     *
     * @return array{allowed: bool, rule: self|null, rules: int}
     */
    public static function check(string $ip): array
    {
        $rules = self::where('is_active', true)->get();
        $match = $rules->first(fn (self $rule) => $rule->matches($ip));

        return ['allowed' => $match !== null || $rules->isEmpty(), 'rule' => $match, 'rules' => $rules->count()];
    }

    /** Validation for the mask that belongs to an address. */
    public static function maskRules(?string $ip): array
    {
        return ['nullable', 'integer', 'min:1', 'max:' . (str_contains((string) $ip, ':') ? 128 : 32)];
    }

    public function matches(string $ip): bool
    {
        return ! $this->expires_at?->isPast() && IpUtils::checkIp($ip, $this->rule());
    }

    /** One address ("192.0.2.10") or a network ("192.0.2.0/24"). */
    public function rule(): string
    {
        return is_numeric($this->subnet_mask) ? "{$this->ip_address}/{$this->subnet_mask}" : $this->ip_address;
    }

    /**
     * User who added this entry
     */
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    private function audit(string $action, string $description): void
    {
        AuditLog::record([
            'user_id' => Auth::id(),
            'event_type' => 'ip_whitelist',
            'action' => $action,
            'description' => "{$description}: {$this->rule()}",
            'details' => $this->only(['ip_address', 'subnet_mask', 'description', 'is_active']),
            'success' => true,
        ]);
    }
}

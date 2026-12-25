<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;

/**
 * Rows that "php artisan model:prune" deletes after the number of days in
 * config/retention.php. Without a number it deletes none.
 */
trait ExpiresByAge
{
    use MassPrunable;

    abstract protected static function retentionDays(): ?int;

    public function prunable(): Builder
    {
        $days = static::retentionDays();

        return $days > 0
            ? static::where('created_at', '<', now()->subDays($days))
            : static::whereRaw('1 = 0');
    }
}

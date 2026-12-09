<?php

namespace App\Support;

use App\Models\User;
use App\Services\PlanningBoard;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * A heavy page's numbers kept while nothing they come from has changed (2026-12-02: the dashboard's สัปดาห์นี้ and
 * สรุปงานรายโครงการ took ~1 s each on the shared host, the latter asked again every 15 s). Whether anything changed is
 * Planning's stamp (PlanningBoard::stamp: one cheap query of counts / latest updated_at / sums of every table the work lives
 * in, the board version every save bumps, the day, and a 2-minute safety net), so a page shows a tick the moment it is
 * made - this never serves numbers older than the data.
 *
 * One cache entry per person and what they asked for, overwritten in place (not a new key per change: the database
 * cache keeps an expired row until it is read again).
 */
class StampedCache
{
    /** How long an entry is kept at most (the stamp decides whether it is still right) */
    public const TTL = 600;

    /**
     * @template T
     *
     * @param  array<mixed>  $what  everything the result depends on besides the person and the data (the range, a filter, a week)
     * @param  Closure(): T  $build
     * @return T
     */
    public static function remember(string $name, User $user, array $what, Closure $build): mixed
    {
        $key = 'stamped:'.$name.':'.$user->id.':'.md5(json_encode($what));
        $stamp = app(PlanningBoard::class)->stamp($user, 'stamped:'.$name);

        $kept = Cache::get($key);
        if (is_array($kept) && ($kept['stamp'] ?? null) === $stamp) {
            return $kept['value'];
        }

        $value = $build();
        Cache::put($key, ['stamp' => $stamp, 'value' => $value], self::TTL);

        return $value;
    }
}
